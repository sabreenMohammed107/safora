<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Admin;
use App\Services\Haccp\Drafts\PlanDrafts;

/** Compares a draft with similar library products again and adds what they have and it lacks, as suggestions. */
class FindDraftGaps extends Tool
{
    use DescribesDrafts;

    public function __construct(private PlanDrafts $drafts) {}

    public function name(): string
    {
        return 'find_draft_gaps';
    }

    public function description(): string
    {
        return 'Compare a draft with the closest library products (counts over the library, no guessing) and add as '
            .'suggestions: stages most of them have, hazards most similar stages have, S×L for unrated hazards (median '
            .'of the same hazard), and limits to copy for CCP/OPRP hazards without one. A suggestion is never repeated '
            .'once made. Run it after changing the draft\'s name, sector, storage or stages.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'draft' => ['type' => 'string', 'description' => 'Draft code, e.g. DRF-0003.'],
            ],
            'required' => ['draft'],
        ];
    }

    public function handle(array $input, Admin $admin): array
    {
        $draft = $this->draft($this->str($input, 'draft', 16));
        $gaps = $this->drafts->findGaps($draft);
        $draft->refresh();

        return [
            'suggestions_added' => $gaps['added'],
            'compared_with' => $gaps['compared'],
            'issues' => $this->describe($draft)['issues'],
            '_ui' => $this->card($draft),
        ];
    }
}
