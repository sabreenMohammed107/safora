<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\StageHazardClass;
use App\Models\RiskClassRule;
use Illuminate\Database\Seeder;

/**
 * Default S×L bands, in line with the seed workbook and the significance threshold (8) of the decision
 * tree: 1–2 none, 3–7 PRP, 8–14 OPRP, 15–25 CCP. Admins edit them under Reference data. Only seeded
 * when no bands exist yet, so a re-seed never overwrites edited bands.
 */
class RiskClassRuleSeeder extends Seeder
{
    /** @var list<array{0: int, 1: int, 2: ?StageHazardClass}> */
    public const array DEFAULTS = [
        [1, 2, null],
        [3, 7, StageHazardClass::Prp],
        [8, 14, StageHazardClass::Oprp],
        [15, 25, StageHazardClass::Ccp],
    ];

    public function run(): void
    {
        if (RiskClassRule::query()->exists()) {
            return;
        }

        foreach (self::DEFAULTS as [$min, $max, $class]) {
            RiskClassRule::create(['min_score' => $min, 'max_score' => $max, 'plan_class' => $class]);
        }
    }
}
