<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The Claude Messages API (POST /v1/messages), through Laravel's HTTP client so tests can Http::fake() it.
 * A connection that does not open in assistant.connect_timeout seconds (nothing was sent yet), rate limits and
 * overloaded / server errors are retried assistant.retries times. `$options` adds or overrides request fields
 * (model, max_tokens, output_config …); its `betas` key becomes the anthropic-beta header.
 */
class ClaudeClient
{
    /**
     * @param  list<array<string, mixed>>  $system
     * @param  list<array<string, mixed>>  $tools
     * @param  list<array{role: string, content: mixed}>  $messages
     * @param  array<string, mixed>  $options
     * @return array<string, mixed> the API response: content blocks, stop_reason, usage
     *
     * @throws RequestException|ConnectionException
     */
    public function send(array $system, array $tools, array $messages, array $options = []): array
    {
        $betas = (array) ($options['betas'] ?? []);
        unset($options['betas']);

        $payload = [
            'model' => config('assistant.model'),
            'max_tokens' => (int) config('assistant.max_tokens'),
            'system' => $system,
            'messages' => $messages,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
        }

        $payload = [...$payload, ...$options];

        return Http::baseUrl(rtrim((string) config('assistant.base_url'), '/'))
            ->withHeaders(array_filter([
                'x-api-key' => (string) config('assistant.api_key'),
                'anthropic-version' => (string) config('assistant.api_version'),
                'anthropic-beta' => implode(',', $betas),
            ]))
            ->acceptJson()
            ->connectTimeout((int) config('assistant.connect_timeout'))
            ->timeout((int) config('assistant.timeout'))
            ->retry((int) config('assistant.retries'), 500, fn (Throwable $exception): bool => $exception instanceof ConnectionException
                || ($exception instanceof RequestException && in_array($exception->response->status(), [429, 500, 502, 503, 529], true)))
            ->post('/v1/messages', $payload)
            ->throw()
            ->json();
    }
}
