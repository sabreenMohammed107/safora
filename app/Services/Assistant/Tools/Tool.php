<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Admin;
use App\Models\AssistantConversation;

/**
 * A tool Claude can call. Claude sends the input (checked against inputSchema() by the API, and again here:
 * never trust it), Laravel runs handle() and sends the array back as JSON. Tools read the reference library and
 * write only drafts (App\Models\PlanDraft); none of them changes the library itself.
 *
 * A result's "_ui" key is never sent to Claude: it goes to the chat widget (buttons, a draft card).
 */
abstract class Tool
{
    /** The chat this call belongs to (set by ToolRegistry::run()). */
    public ?AssistantConversation $conversation = null;

    abstract public function name(): string;

    /** What the tool does and when to use it: Claude picks tools by this text. */
    abstract public function description(): string;

    /**
     * JSON schema of the input.
     *
     * @return array<string, mixed>
     */
    abstract public function inputSchema(): array;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    abstract public function handle(array $input, Admin $admin): array;

    /** The turn ends after this tool (OfferChoices): the admin answers next. */
    public function stopsTurn(): bool
    {
        return false;
    }

    /**
     * @return array{name: string, description: string, input_schema: array<string, mixed>}
     */
    public function definition(): array
    {
        return [
            'name' => $this->name(),
            'description' => $this->description(),
            'input_schema' => $this->inputSchema(),
        ];
    }

    protected function limit(): int
    {
        return (int) config('assistant.max_results');
    }

    /**
     * A trimmed string input, or null when missing or empty.
     *
     * @param  array<string, mixed>  $input
     */
    protected function str(array $input, string $key, int $max = 200): ?string
    {
        $value = $input[$key] ?? null;

        return is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, $max) : null;
    }

    /**
     * Text in the current language, falling back to Arabic.
     *
     * @param  array<string, string>|string|null  $value
     */
    protected function text(array|string|null $value): string
    {
        if (! is_array($value)) {
            return (string) $value;
        }

        return (string) (($value[app()->getLocale()] ?? null) ?: ($value['ar'] ?? '') ?: (reset($value) ?: ''));
    }
}
