<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Haccp\DecisionTree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Codex / ISO 22000 decision tree: significance first, then Q1–Q4.
 */
class DecisionTreeTest extends TestCase
{
    /**
     * @return array<string, array{0: ?int, 1: array<string, string>, 2: ?string, 3: string}>
     */
    public static function paths(): array
    {
        return [
            'not rated' => [null, [], null, 'not_rated'],
            'below significance' => [6, ['q1' => 'yes', 'q2' => 'yes'], 'PRP', 'not_significant'],
            'at significance, nothing answered' => [8, [], null, 'incomplete'],
            'no control measure' => [12, ['q1' => 'no'], null, 'modify'],
            'step designed to control' => [12, ['q1' => 'yes', 'q2' => 'yes'], 'CCP', 'designed_to_control'],
            'q3 still open' => [12, ['q1' => 'yes', 'q2' => 'no'], null, 'incomplete'],
            'hazard not introduced here' => [12, ['q1' => 'yes', 'q2' => 'no', 'q3' => 'no'], 'PRP', 'no_increase'],
            'q4 still open' => [12, ['q1' => 'yes', 'q2' => 'no', 'q3' => 'yes'], null, 'incomplete'],
            'controlled later' => [12, ['q1' => 'yes', 'q2' => 'no', 'q3' => 'yes', 'q4' => 'yes'], 'OPRP', 'later_step'],
            'nothing later controls it' => [20, ['q1' => 'yes', 'q2' => 'no', 'q3' => 'yes', 'q4' => 'no'], 'CCP', 'no_later_step'],
        ];
    }

    /**
     * @param  array<string, string>  $answers
     */
    #[DataProvider('paths')]
    public function test_the_tree_reaches_the_expected_decision(?int $score, array $answers, ?string $decision, string $reason): void
    {
        $this->assertSame(['decision' => $decision, 'reason' => $reason], (new DecisionTree)->decide($score, $answers));
    }

    public function test_the_questions_apply_only_to_significant_hazards(): void
    {
        $tree = new DecisionTree;

        $this->assertSame([false, false, true], [$tree->applies(null), $tree->applies(7), $tree->applies(8)]);
    }
}
