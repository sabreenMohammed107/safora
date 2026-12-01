<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Models\Admin;
use App\Models\AssistantConversation;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

/**
 * One admin message → one assistant answer:
 *
 *   send the conversation + tools to Claude
 *   while Claude answers with tool_use: run each tool (ToolRegistry), send the results back
 *   the final text is the answer
 *
 * A tool that ends the turn (offer_choices: buttons) stops the loop without calling Claude again; its results
 * wait as the last message, and the admin's next message (their click) is added to it. What the tools give
 * the widget (buttons, draft cards) comes back as "ui".
 *
 * Ported from the Safer Cruise website chat, with its fixes: thinking blocks go back only within the current
 * turn, the history window is fixed for the whole turn, a 400 is retried without thinking and then with the
 * last message alone, and a tool call that won't be run is never saved without its result.
 */
class AgentLoop
{
    public function __construct(
        private ClaudeClient $claude,
        private ToolRegistry $registry,
        private SystemPrompt $prompt,
    ) {}

    /**
     * @return array{text: string, ui: list<array<string, mixed>>} the answer and what the widget shows with it
     */
    public function reply(AssistantConversation $conversation, string $message, Admin $admin): array
    {
        $messages = $conversation->messages ?? [];
        $last = $messages === [] ? null : $messages[array_key_last($messages)];
        $at = now()->toIso8601String();

        if ($last !== null && $last['role'] === 'user' && is_array($last['content'])) {
            // Answer to buttons: the tool results of the last turn are waiting, the click joins them.
            $messages[array_key_last($messages)]['content'][] = ['type' => 'text', 'text' => $message, 'at' => $at];
        } else {
            $messages[] = ['role' => 'user', 'content' => $message, 'at' => $at];
        }

        $turnStart = count($messages);
        // Fixed for the whole turn: moving it between tool rounds would change what came before this turn's
        // thinking, and the API rejects that.
        $from = $this->windowStart($messages);

        $tools = $this->registry->tools();
        $definitions = $this->registry->definitions($tools);
        $system = $this->prompt->blocks($admin);
        $usage = ['input' => 0, 'output' => 0];
        $answer = null;
        $ui = [];

        for ($round = 0; $round <= (int) config('assistant.max_tool_rounds'); $round++) {
            $response = $this->ask($system, $definitions, $this->window($messages, $turnStart, $from), $conversation);
            $usage['input'] += (int) ($response['usage']['input_tokens'] ?? 0)
                + (int) ($response['usage']['cache_read_input_tokens'] ?? 0)
                + (int) ($response['usage']['cache_creation_input_tokens'] ?? 0);
            $usage['output'] += (int) ($response['usage']['output_tokens'] ?? 0);

            $content = array_values((array) ($response['content'] ?? []));
            $calls = array_values(array_filter($content, fn (array $block): bool => ($block['type'] ?? null) === 'tool_use'));

            if (($response['stop_reason'] ?? null) !== 'tool_use' || $calls === []) {
                // The answer (or a cut-off one). A tool call that won't be run is not kept: without its result
                // the next request would be invalid.
                $content = array_values(array_filter($content, fn (array $block): bool => ($block['type'] ?? null) !== 'tool_use'));

                if ($content !== []) {
                    $messages[] = ['role' => 'assistant', 'content' => $content, 'at' => now()->toIso8601String()];
                    $answer = $this->text($content);
                }

                break;
            }

            $messages[] = ['role' => 'assistant', 'content' => $content, 'at' => now()->toIso8601String()];

            $results = [];
            $stop = false;

            foreach ($calls as $call) {
                [$result, $isError, $widget, $stops] = $this->registry->run($tools, (string) $call['name'], $call['input'] ?? [], $admin, $conversation);

                if ($widget !== null) {
                    $ui[] = $widget;
                }

                $stop = $stop || $stops;
                $results[] = [
                    'type' => 'tool_result',
                    'tool_use_id' => $call['id'],
                    'content' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ] + ($isError ? ['is_error' => true] : []);
            }

            $messages[] = ['role' => 'user', 'content' => $results, 'at' => now()->toIso8601String()];

            if ($stop) {
                $answer = $this->text($content);

                break;
            }
        }

        if ($answer === null || (trim($answer) === '' && $ui === [])) {
            // Out of rounds or an empty answer: close the turn so the history stays valid.
            $answer = __('assistant.fallback');

            if (end($messages)['role'] === 'assistant') {
                array_pop($messages);
            }

            $messages[] = ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => $answer]], 'at' => now()->toIso8601String()];
        }

        $conversation->forceFill([
            'messages' => $messages,
            'user_messages' => $conversation->user_messages + 1,
            'input_tokens' => $conversation->input_tokens + $usage['input'],
            'output_tokens' => $conversation->output_tokens + $usage['output'],
        ])->save();

        return ['text' => trim($answer), 'ui' => $ui];
    }

    /**
     * Sends to Claude. A 400 (a thinking block it no longer accepts, or a history that went wrong) is retried
     * without any thinking blocks, then with the admin's last message alone.
     *
     * @param  list<array<string, mixed>>  $system
     * @param  list<array<string, mixed>>  $tools
     * @param  list<array<string, mixed>>  $sent
     * @return array<string, mixed>
     */
    private function ask(array $system, array $tools, array $sent, AssistantConversation $conversation): array
    {
        try {
            return $this->claude->send($system, $tools, $sent);
        } catch (RequestException $exception) {
            if ($exception->response->status() !== 400) {
                throw $exception;
            }

            Log::warning('Assistant request refused, trying without thinking', ['conversation' => $conversation->id, 'error' => mb_substr($exception->getMessage(), 0, 500)]);
        }

        $plain = array_map(function (array $message): array {
            if ($message['role'] === 'assistant' && is_array($message['content'])) {
                $message['content'] = $this->withoutThinking($message['content']);
            }

            return $message;
        }, $sent);

        try {
            return $this->claude->send($system, $tools, $plain);
        } catch (RequestException $exception) {
            if ($exception->response->status() !== 400) {
                throw $exception;
            }

            Log::warning('Assistant request refused again, sending the last message alone', ['conversation' => $conversation->id, 'error' => mb_substr($exception->getMessage(), 0, 500)]);
        }

        $text = '';

        foreach (array_reverse($sent) as $message) {
            if ($message['role'] !== 'user') {
                continue;
            }

            $text = is_string($message['content'])
                ? $message['content']
                : collect($message['content'])->where('type', 'text')->pluck('text')->implode("\n");

            if ($text !== '') {
                break;
            }
        }

        return $this->claude->send($system, $tools, [['role' => 'user', 'content' => $text !== '' ? $text : '…']]);
    }

    /**
     * Index of the first message to send: the last history_messages messages, moved on to an admin's own message
     * (never tool results, whose tool call would be missing). Null when there is none in reach.
     *
     * @param  list<array<string, mixed>>  $messages
     */
    private function windowStart(array $messages): ?int
    {
        $from = max(0, count($messages) - max(2, (int) config('assistant.history_messages')));

        for ($index = $from; $index < count($messages); $index++) {
            if ($messages[$index]['role'] === 'user' && ! $this->hasToolResults($messages[$index])) {
                return $index;
            }
        }

        return null;
    }

    /**
     * The messages sent to Claude, from $from on, in the API's shape (our "at" times left out). Thinking blocks
     * go back only for this turn's tool rounds.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function window(array $messages, int $turnStart, ?int $from): array
    {
        foreach ($messages as $index => $message) {
            if ($index < $turnStart && $message['role'] === 'assistant' && is_array($message['content'])) {
                $messages[$index]['content'] = $this->withoutThinking($message['content']);
            }
        }

        if ($from === null) {
            // Only tool results in reach: send the admin's last words alone, then this turn's tool rounds.
            $text = collect((array) $messages[$turnStart - 1]['content'])->where('type', 'text')->pluck('text')->implode("\n");
            $sent = [['role' => 'user', 'content' => $text !== '' ? $text : '…'], ...array_slice($messages, $turnStart)];
        } else {
            $sent = array_slice($messages, $from);
        }

        return array_map(function (array $message): array {
            unset($message['at']);

            if (is_array($message['content'])) {
                $message['content'] = array_map(function (array $block): array {
                    unset($block['at']);

                    // Saved as JSON, an empty tool input {} comes back as []; the API wants an object.
                    return ($block['type'] ?? null) === 'tool_use' && ($block['input'] ?? []) === []
                        ? ['input' => (object) []] + $block
                        : $block;
                }, $message['content']);
            }

            return $message;
        }, array_values($sent));
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @return list<array<string, mixed>>
     */
    private function withoutThinking(array $content): array
    {
        $kept = array_values(array_filter($content, fn (array $block): bool => ! in_array($block['type'] ?? null, ['thinking', 'redacted_thinking'], true)));

        return $kept !== [] ? $kept : [['type' => 'text', 'text' => '…']];
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function hasToolResults(array $message): bool
    {
        return is_array($message['content']) && collect($message['content'])->contains('type', 'tool_result');
    }

    /**
     * @param  list<array<string, mixed>>  $content
     */
    private function text(array $content): string
    {
        return implode("\n\n", array_map(
            fn (array $block): string => (string) $block['text'],
            array_filter($content, fn (array $block): bool => ($block['type'] ?? null) === 'text' && isset($block['text'])),
        ));
    }
}
