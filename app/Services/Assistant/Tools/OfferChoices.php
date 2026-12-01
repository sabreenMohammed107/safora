<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Admin;

/**
 * Buttons in the chat: one choice, or several (checkboxes, some ticked). The turn ends here (AgentLoop stops after
 * this tool): the admin's click comes back as their next message.
 */
class OfferChoices extends Tool
{
    public function name(): string
    {
        return 'offer_choices';
    }

    public function description(): string
    {
        return 'Show the admin clickable buttons instead of making them type: a short question with 2-8 short options. '
            .'multiple=true shows checkboxes (use "selected" for those ticked by default) and a confirm button. Your turn '
            .'ends after this call; their choice arrives as their next message.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'question' => ['type' => 'string', 'description' => 'Short question, in the admin\'s language.'],
                'options' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 2, 'maxItems' => 8],
                'multiple' => ['type' => 'boolean'],
                'selected' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['question', 'options'],
        ];
    }

    public function stopsTurn(): bool
    {
        return true;
    }

    public function handle(array $input, Admin $admin): array
    {
        $clean = fn (mixed $list): array => array_values(array_unique(array_filter(array_map(
            fn (mixed $option): string => is_scalar($option) ? mb_substr(trim((string) $option), 0, 80) : '',
            (array) $list,
        ), fn (string $option): bool => $option !== '')));

        $options = array_slice($clean($input['options'] ?? []), 0, 8);

        if (count($options) < 2) {
            return ['error' => 'Give at least two options.'];
        }

        $multiple = (bool) ($input['multiple'] ?? false);

        return [
            'shown' => true,
            'note' => 'The admin sees the buttons. Wait for their answer.',
            '_ui' => [
                'type' => 'choices',
                'question' => mb_substr(trim((string) ($input['question'] ?? '')), 0, 200),
                'options' => $options,
                'multiple' => $multiple,
                'selected' => $multiple ? array_values(array_intersect($clean($input['selected'] ?? []), $options)) : [],
            ],
        ];
    }
}
