<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use App\Enums\StageHazardClass;
use App\Models\StageCriticalLimit;
use App\Services\Forms\FormText;
use App\Services\Haccp\RiskClassifier;

/**
 * Reads a draft's data the way it will be created: only accepted stages, accepted hazards of those stages and
 * accepted limits; an S×L counts once it is not a pending or rejected suggestion; the class comes from the S×L bands
 * (RiskClassifier) like everywhere else.
 */
final class DraftSummary
{
    /**
     * The S and L the product would get, or nulls.
     *
     * @param  array<string, mixed>  $hazard
     * @return array{0: ?int, 1: ?int}
     */
    public static function rating(array $hazard): array
    {
        if (in_array($hazard['sl_status'] ?? null, [PlanDraftBuilder::SUGGESTED, PlanDraftBuilder::REJECTED], true)) {
            return [null, null];
        }

        return [$hazard['severity'] ?? null, $hazard['likelihood'] ?? null];
    }

    /**
     * @param  array<string, mixed>  $hazard
     */
    public static function planClass(array $hazard, RiskClassifier $classifier): ?StageHazardClass
    {
        [$severity, $likelihood] = self::rating($hazard);

        return $classifier->resolve($severity, $likelihood, StageHazardClass::tryFrom((string) ($hazard['plan_class'] ?? '')));
    }

    /**
     * The class the S×L would give with its suggestion accepted (for the draft page).
     *
     * @param  array<string, mixed>  $hazard
     */
    public static function suggestedClass(array $hazard, RiskClassifier $classifier): ?StageHazardClass
    {
        return $classifier->resolve($hazard['severity'] ?? null, $hazard['likelihood'] ?? null, StageHazardClass::tryFrom((string) ($hazard['plan_class'] ?? '')));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{stages: int, hazards: int, ccp: int, oprp: int, limits: int, ccp_without_limit: int, suggestions: int, unrated: int}
     */
    public static function counts(array $data): array
    {
        $classifier = app(RiskClassifier::class);
        $counts = ['stages' => 0, 'hazards' => 0, 'ccp' => 0, 'oprp' => 0, 'limits' => 0, 'ccp_without_limit' => 0, 'suggestions' => 0, 'unrated' => 0];

        foreach ($data['stages'] ?? [] as $stage) {
            $stageAccepted = $stage['status'] === PlanDraftBuilder::ACCEPTED;
            $counts['suggestions'] += (int) ($stage['status'] === PlanDraftBuilder::SUGGESTED);
            $counts['stages'] += (int) $stageAccepted;

            foreach ($stage['hazards'] as $hazard) {
                $counts['suggestions'] += (int) ($hazard['status'] === PlanDraftBuilder::SUGGESTED)
                    + (int) (($hazard['sl_status'] ?? null) === PlanDraftBuilder::SUGGESTED);
                $limits = array_filter($hazard['limits'], fn (array $limit): bool => $limit['status'] === PlanDraftBuilder::SUGGESTED);
                $counts['suggestions'] += count($limits);

                if (! $stageAccepted || $hazard['status'] !== PlanDraftBuilder::ACCEPTED) {
                    continue;
                }

                $counts['hazards']++;
                [$severity, $likelihood] = self::rating($hazard);
                $counts['unrated'] += (int) ($severity === null || $likelihood === null);
                $class = self::planClass($hazard, $classifier);
                $valued = self::acceptedLimits($hazard);
                $counts['limits'] += count($valued);

                if ($class === StageHazardClass::Ccp || $class === StageHazardClass::Oprp) {
                    $counts[$class === StageHazardClass::Ccp ? 'ccp' : 'oprp']++;
                    $counts['ccp_without_limit'] += (int) ($valued === []);
                }
            }
        }

        return $counts;
    }

    /**
     * The accepted limits with a value.
     *
     * @param  array<string, mixed>  $hazard
     * @return list<array<string, mixed>>
     */
    public static function acceptedLimits(array $hazard): array
    {
        return array_values(array_filter($hazard['limits'] ?? [], fn (array $limit): bool => $limit['status'] === PlanDraftBuilder::ACCEPTED
            && PlanDraftBuilder::limitHasValue($limit['fields'] ?? [])));
    }

    /**
     * A draft limit as one short line, the way the library shows limits ("≥ 72 °C · ≥ 15 s").
     *
     * @param  array<string, mixed>  $fields
     */
    public static function limitSummary(array $fields): string
    {
        $limit = new StageCriticalLimit;

        foreach (['operator', 'target_value', 'value2', 'unit', 'time_operator', 'time_value', 'time_unit'] as $field) {
            $limit->setAttribute($field, $fields[$field] ?? null);
        }

        $text = $fields['limit_text'] ?? [];
        $limit->setAttribute('limit_text', is_array($text) ? (($text[app()->getLocale()] ?? null) ?: ($text['ar'] ?? '')) : (string) $text);

        return $limit->summary();
    }

    /**
     * What still needs the admin before the product can be created or completed, as short sentences.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function issues(array $data): array
    {
        $issues = [];
        $product = $data['product'] ?? [];

        if (trim($product['name']['ar'] ?? '') === '') {
            $issues[] = __('assistant.issues.name');
        }

        if (($product['sector'] ?? null) === null) {
            $issues[] = __('assistant.issues.sector');
        }

        if (($product['storage'] ?? null) === null) {
            $issues[] = __('assistant.issues.storage');
        }

        $counts = self::counts($data);

        if ($counts['stages'] === 0) {
            $issues[] = __('assistant.issues.no_stages');
        }

        foreach ($data['stages'] ?? [] as $stage) {
            if ($stage['status'] === PlanDraftBuilder::ACCEPTED
                && array_filter($stage['hazards'], fn (array $hazard): bool => $hazard['status'] === PlanDraftBuilder::ACCEPTED) === []) {
                $issues[] = __('assistant.issues.stage_without_hazards', ['stage' => FormText::in($stage['name'] ?? null) ?: $stage['key']]);
            }
        }

        if ($counts['ccp_without_limit'] > 0) {
            $issues[] = __('assistant.issues.ccp_without_limit', ['count' => $counts['ccp_without_limit']]);
        }

        if ($counts['unrated'] > 0) {
            $issues[] = __('assistant.issues.unrated', ['count' => $counts['unrated']]);
        }

        if ($counts['suggestions'] > 0) {
            $issues[] = __('assistant.issues.suggestions', ['count' => $counts['suggestions']]);
        }

        return $issues;
    }
}
