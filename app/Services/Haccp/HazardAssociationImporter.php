<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Enums\ProgramStatus;
use App\Models\HaccpCriticalLimit;
use App\Models\Hazard;
use App\Models\HazardAssociation;
use App\Models\ProcessStepType;
use App\Models\Sector;

/**
 * Builds the initial hazard associations from data the platform already holds, without inventing risk
 * ratings (default S and L stay empty until a food-safety specialist sets them):
 *
 *  1. Critical limits — each active limit names a sector, a step and the hazard it controls, so that
 *     hazard is expected at that step type in that sector (limit statement → typical control).
 *  2. A whole-process baseline — foreign bodies, allergens and cleaning residues apply to every food
 *     sector that an active sector category grants.
 *
 * Only missing rows are created, so running it again never overwrites what an admin edited.
 */
class HazardAssociationImporter
{
    /** @var array<string, array{ar: string, en: string}> */
    public const array STEP_TYPES = [
        'receiving' => ['ar' => 'استلام وقبول المواد', 'en' => 'Receiving & material acceptance'],
        'dry_storage' => ['ar' => 'التخزين الجاف', 'en' => 'Dry storage'],
        'chilled_storage' => ['ar' => 'التخزين المبرد', 'en' => 'Chilled storage'],
        'frozen_storage' => ['ar' => 'التخزين المجمد', 'en' => 'Frozen storage'],
        'thawing' => ['ar' => 'إذابة التجميد', 'en' => 'Thawing'],
        'preparation' => ['ar' => 'التحضير', 'en' => 'Preparation'],
        'acidification' => ['ar' => 'التحميض وضبط الحموضة', 'en' => 'Acidification & acidity control'],
        'heat_treatment' => ['ar' => 'المعالجة الحرارية والطهي', 'en' => 'Heat treatment & cooking'],
        'pasteurization' => ['ar' => 'البسترة', 'en' => 'Pasteurization'],
        'cooling' => ['ar' => 'التبريد السريع', 'en' => 'Rapid cooling'],
        'reheating' => ['ar' => 'إعادة التسخين', 'en' => 'Reheating'],
        'hot_holding' => ['ar' => 'الحفظ الساخن', 'en' => 'Hot holding'],
        'service' => ['ar' => 'التقديم', 'en' => 'Service'],
        'packaging' => ['ar' => 'التعبئة والتغليف', 'en' => 'Packaging'],
        'foreign_body_detection' => ['ar' => 'كشف الأجسام الغريبة', 'en' => 'Foreign-body detection'],
        'transport' => ['ar' => 'النقل والتوزيع', 'en' => 'Transport & distribution'],
    ];

    /**
     * A critical limit's English step → step type. Steps not listed (e.g. "Histamine control",
     * "Performance benchmark") describe no single step, so their hazard applies to the whole process.
     *
     * @var array<string, string>
     */
    public const array LIMIT_STEPS = [
        'raw material / product release' => 'receiving',
        'htst pasteurization' => 'pasteurization',
        'batch pasteurization' => 'pasteurization',
        'pasteurization' => 'pasteurization',
        'pasteurization verification' => 'pasteurization',
        'rapid chilling' => 'cooling',
        'chilled storage' => 'chilled_storage',
        'storage duration' => 'chilled_storage',
        'frozen storage' => 'frozen_storage',
        'hot transport' => 'transport',
        'chilled transport' => 'transport',
        'frozen transport' => 'transport',
        'reheating' => 'reheating',
        'hot holding/service' => 'hot_holding',
        'service' => 'service',
        'acidity control' => 'acidification',
        'acidification' => 'acidification',
        'thermal processing' => 'heat_treatment',
    ];

    /**
     * Whole-process hazards of every food sector, with their typical controls.
     *
     * @var array<string, array{ar: string, en: string}>
     */
    public const array BASELINE = [
        'HZ-P-001' => ['ar' => 'صيانة المعدات، المغناطيس والمناخل، وكشف المعادن عند الانطباق', 'en' => 'Equipment maintenance, magnets and sieves, metal detection where applicable'],
        'HZ-P-002' => ['ar' => 'سياسة وسجل الزجاج والمواد القابلة للكسر', 'en' => 'Glass and brittle materials policy and register'],
        'HZ-P-003' => ['ar' => 'ضبط البلاستيك الصلب وسلامة الأدوات والعبوات', 'en' => 'Hard plastics control, intact utensils and packaging'],
        'HZ-A-001' => ['ar' => 'إدارة مسببات الحساسية: الفصل، التحقق من التنظيف، والتحقق من الملصق', 'en' => 'Allergen management: segregation, cleaning validation, label verification'],
        'HZ-C-016' => ['ar' => 'مواد تنظيف معتمدة، تخفيف صحيح، شطف وتحقق', 'en' => 'Approved cleaning chemicals, correct dilution, rinsing and verification'],
    ];

    /**
     * Creates or renames the standard step types (their order follows STEP_TYPES).
     */
    public function seedStepTypes(): void
    {
        foreach (array_keys(self::STEP_TYPES) as $index => $code) {
            ProcessStepType::updateOrCreate(['code' => $code], ['name' => self::STEP_TYPES[$code], 'sort_order' => $index + 1]);
        }
    }

    /**
     * @return array{limits: int, baseline: int}
     */
    public function import(): array
    {
        $this->seedStepTypes();

        $hazards = Hazard::query()->pluck('id', 'code');
        $sectors = Sector::query()->pluck('id', 'key');
        $stepTypes = ProcessStepType::query()->pluck('id', 'code');

        return [
            'limits' => $this->fromCriticalLimits($hazards->all(), $sectors->all(), $stepTypes->all()),
            'baseline' => $this->baseline($hazards->all()),
        ];
    }

    /**
     * @param  array<string, int>  $hazards
     * @param  array<string, int>  $sectors
     * @param  array<string, int>  $stepTypes
     */
    private function fromCriticalLimits(array $hazards, array $sectors, array $stepTypes): int
    {
        $created = 0;

        $limits = HaccpCriticalLimit::query()
            ->where('status', ProgramStatus::Active)
            ->whereNotNull('hazard_code')
            ->orderBy('code')
            ->get();

        foreach ($limits as $limit) {
            $hazardId = $hazards[$limit->hazard_code] ?? null;
            $sectorId = $sectors[$limit->sector] ?? null;

            if ($hazardId === null || $sectorId === null) {
                continue;
            }

            $stepCode = self::LIMIT_STEPS[mb_strtolower(trim($limit->getTranslation('step', 'en', false)))] ?? null;

            $created += (int) $this->createMissing($hazardId, $sectorId, $stepCode ? ($stepTypes[$stepCode] ?? null) : null, [
                'typical_controls' => $limit->getTranslations('critical_text'),
                'reference' => $limit->reference,
            ]);
        }

        return $created;
    }

    /**
     * @param  array<string, int>  $hazards
     */
    private function baseline(array $hazards): int
    {
        $created = 0;

        $sectorIds = Sector::query()
            ->whereHas('categories', fn ($category) => $category->where('active', true))
            ->orderBy('id')
            ->pluck('id');

        foreach ($sectorIds as $sectorId) {
            foreach (self::BASELINE as $code => $controls) {
                if (isset($hazards[$code])) {
                    $created += (int) $this->createMissing($hazards[$code], $sectorId, null, ['typical_controls' => $controls]);
                }
            }
        }

        return $created;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function createMissing(int $hazardId, int $sectorId, ?int $stepTypeId, array $values): bool
    {
        return HazardAssociation::query()->firstOrCreate(
            ['hazard_id' => $hazardId, 'sector_id' => $sectorId, 'product_id' => null, 'step_type_id' => $stepTypeId],
            $values,
        )->wasRecentlyCreated;
    }
}
