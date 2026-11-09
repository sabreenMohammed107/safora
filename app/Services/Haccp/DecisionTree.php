<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\HaccpControlPoint;

/**
 * The CCP decision tree (Codex CXC 1-1969, Annex), combined with ISO 22000's split of significant
 * hazards into CCPs and OPRPs:
 *
 *  - not yet rated                 → no decision
 *  - S × L below the significance  → PRP (general prerequisite programmes are enough)
 *  - Q1 no control measure exists  → no decision: the step or process must be modified first
 *  - Q2 step designed to control   → CCP
 *  - Q3 hazard cannot occur here   → PRP
 *  - Q4 a later step controls it   → OPRP (controlled operationally here, eliminated later)
 *  - Q4 no later step controls it  → CCP
 *
 * A missing answer on the path stops the tree (no decision yet).
 */
class DecisionTree
{
    /** @var list<string> */
    public const array QUESTIONS = ['q1', 'q2', 'q3', 'q4'];

    /**
     * @param  array<string, string|null>  $answers  question key → 'yes' / 'no'
     * @return array{decision: ?string, reason: string}
     */
    public function decide(?int $score, array $answers): array
    {
        $answer = fn (string $key): ?bool => match ($answers[$key] ?? null) {
            'yes' => true,
            'no' => false,
            default => null,
        };

        return match (true) {
            $score === null => $this->result(null, 'not_rated'),
            $score < HaccpControlPoint::SIGNIFICANT_SCORE => $this->result('PRP', 'not_significant'),
            $answer('q1') === null => $this->result(null, 'incomplete'),
            $answer('q1') === false => $this->result(null, 'modify'),
            $answer('q2') === null => $this->result(null, 'incomplete'),
            $answer('q2') === true => $this->result('CCP', 'designed_to_control'),
            $answer('q3') === null => $this->result(null, 'incomplete'),
            $answer('q3') === false => $this->result('PRP', 'no_increase'),
            $answer('q4') === null => $this->result(null, 'incomplete'),
            $answer('q4') === true => $this->result('OPRP', 'later_step'),
            default => $this->result('CCP', 'no_later_step'),
        };
    }

    /**
     * Whether the answers lead past the significance check, i.e. the questions apply.
     */
    public function applies(?int $score): bool
    {
        return $score !== null && $score >= HaccpControlPoint::SIGNIFICANT_SCORE;
    }

    /**
     * @return array{decision: ?string, reason: string}
     */
    private function result(?string $decision, string $reason): array
    {
        return ['decision' => $decision, 'reason' => $reason];
    }
}
