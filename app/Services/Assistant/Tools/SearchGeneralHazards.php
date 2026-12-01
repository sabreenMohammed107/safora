<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Enums\HazardGroup;
use App\Models\Admin;
use App\Models\GeneralHazard;
use App\Services\Haccp\Drafts\TextMatch;

/** The general hazard library (LH-xx), searched by words. */
class SearchGeneralHazards extends Tool
{
    public function name(): string
    {
        return 'search_general_hazards';
    }

    public function description(): string
    {
        return 'Search the general hazard library (LH-01…) by words in Arabic or English, optionally by group. Returns '
            .'codes, names, groups and how many product stages use each. Hazards in drafts must be these codes.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => 'Words, e.g. "ليستيريا" or "زيت القلي". Empty lists the most used.'],
                'group' => ['type' => 'string', 'enum' => array_column(HazardGroup::cases(), 'value')],
            ],
        ];
    }

    public function handle(array $input, Admin $admin): array
    {
        $query = (string) $this->str($input, 'query');
        $group = HazardGroup::tryFrom((string) $this->str($input, 'group', 20));

        $hazards = GeneralHazard::query()
            ->where('active', true)
            ->when($group, fn ($builder) => $builder->where('group', $group))
            ->withCount('stageHazards')
            ->get()
            ->map(fn (GeneralHazard $hazard): array => [
                'hazard' => $hazard,
                'score' => $query === '' ? 0 : max(array_map(fn (string $name): float => TextMatch::similarity($query, $name) + (str_contains(TextMatch::fold($name), TextMatch::fold($query)) ? 1 : 0), array_values($hazard->getTranslations('name')) ?: [''])),
            ])
            ->filter(fn (array $match): bool => $query === '' || $match['score'] > 0)
            ->sortBy([['score', 'desc'], [fn (array $a, array $b): int => $b['hazard']->stage_hazards_count <=> $a['hazard']->stage_hazards_count]])
            ->take($this->limit() * 2)
            ->values();

        return [
            'count' => $hazards->count(),
            'hazards' => $hazards->map(fn (array $match): array => [
                'code' => $match['hazard']->code,
                'name' => $this->text($match['hazard']->getTranslations('name')),
                'group' => $match['hazard']->group?->value ?? 'mixed',
                'used_at_stages' => $match['hazard']->stage_hazards_count,
            ])->all(),
            'note' => $hazards->isEmpty() ? 'No library hazard matches: you may propose a new_hazard in edit_draft.' : null,
        ];
    }
}
