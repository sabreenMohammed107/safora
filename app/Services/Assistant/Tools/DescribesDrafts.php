<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\PlanDraft;
use App\Services\Haccp\Drafts\DraftException;
use App\Services\Haccp\Drafts\DraftSummary;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use App\Services\Haccp\RiskClassifier;

/** A draft as the assistant reads it, and as the chat card shows it. */
trait DescribesDrafts
{
    protected function draft(?string $code): PlanDraft
    {
        $draft = $code === null ? null : PlanDraft::query()->where('code', strtoupper($code))->first();

        if ($draft === null) {
            throw new DraftException('No draft '.($code ?? '').'.');
        }

        return $draft;
    }

    /**
     * The chat card: counts and the link to the draft page.
     *
     * @return array<string, mixed>
     */
    protected function card(PlanDraft $draft): array
    {
        return [
            'type' => 'draft',
            'code' => $draft->code,
            'name' => $draft->productName(),
            'url' => route('admin.reference.plan-drafts.show', $draft),
            'status' => $draft->status,
            'counts' => $draft->summary(),
        ];
    }

    /**
     * The whole draft, compact, with the keys edit_draft takes.
     *
     * @return array<string, mixed>
     */
    protected function describe(PlanDraft $draft): array
    {
        $classifier = app(RiskClassifier::class);
        $data = $draft->data;
        $origin = fn (array $origin): string => $origin['type'].($origin['ref'] !== '' ? ': '.$origin['ref'] : '').(($origin['reason'] ?? null) ? ' ('.PlanDraftBuilder::say($origin['reason']).')' : '');

        return [
            'code' => $draft->code,
            'status' => $draft->status,
            'source' => $draft->source.($draft->source_file ? ': '.$draft->source_file : ''),
            'product' => array_diff_key($data['product'], ['origin' => true]),
            'summary' => $draft->summary(),
            'issues' => DraftSummary::issues($data),
            'workbook_notes' => array_map(PlanDraftBuilder::say(...), array_slice($data['notes'], 0, 30)),
            'stages' => array_map(fn (array $stage): array => [
                'key' => $stage['key'],
                'name' => $stage['name']['ar'] ?? '',
                'status' => $stage['status'],
                'origin' => $origin($stage['origin']),
                'hazards' => array_map(fn (array $hazard): array => array_filter([
                    'key' => $hazard['key'],
                    'hazard' => $hazard['hazard'] ?? 'NEW: '.($hazard['new_hazard']['name']['ar'] ?? ''),
                    'status' => $hazard['status'],
                    'S×L' => ($hazard['severity'] ?? '?').'×'.($hazard['likelihood'] ?? '?').(($hazard['sl_status'] ?? null) ? ' ('.$hazard['sl_status'].')' : ''),
                    'class' => DraftSummary::suggestedClass($hazard, $classifier)?->value,
                    'origin' => $origin($hazard['origin']),
                    'limits' => array_map(fn (array $limit): string => $limit['key'].' '.$limit['status'].' · '.$origin($limit['origin']), $hazard['limits']),
                ], fn (mixed $value): bool => $value !== null && $value !== []), $stage['hazards']),
            ], $data['stages']),
        ];
    }
}
