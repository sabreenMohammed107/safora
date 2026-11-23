<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ControlClass;
use App\Enums\ProgramStatus;
use App\Models\HaccpControlPoint;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanRef;
use App\Models\HaccpPlanTemplate;
use App\Models\HaccpTraceTemplate;
use App\Services\Forms\FormTranslator;
use App\Services\Haccp\LibrarySchema;
use App\Services\Haccp\LibraryTranslator;
use App\Services\Haccp\TableNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Seeds the HACCP libraries (Sprint 6) from data extracted from the prototypes: 86 critical limits,
 * 16 CCP/OPRP points, 4 HACCP plan templates with the shared plan sections and hazard bank, and 11
 * traceability products. Arabic text is seeded with empty English (falls back to Arabic until
 * translated). Choice texts become stored values. Idempotent: existing rows — including ones an admin
 * edited or deleted — are left untouched.
 */
class HaccpLibrarySeeder extends Seeder
{
    private const string DATA = __DIR__.'/data/';

    /**
     * Arabic choice texts of the prototypes → stored values.
     *
     * @var array<string, string>
     */
    private const array CHOICES = [
        'بيولوجي' => 'biological', 'كيميائي' => 'chemical', 'فيزيائي' => 'physical', 'حساسية' => 'allergen',
        'مقبول' => 'accepted', 'مرفوض' => 'rejected', 'قيد الفحص' => 'under_inspection',
        'نعم' => 'yes', 'لا' => 'no',
        'منخفض' => 'low', 'متوسط' => 'medium', 'مرتفع' => 'high', 'شديد' => 'severe',
        'معزولة' => 'held', 'قيد المراجعة' => 'under_review', 'مفرج عنها' => 'released',
        'إنتاج التشغيلة' => 'batch_production', 'مخزون المنشأة' => 'site_stock', 'موزع' => 'distributed',
        'مسترجع/موقوف' => 'recovered', 'وصل للمستهلك/غير مسترجع' => 'consumed', 'أخرى' => 'other',
        'ناجح' => 'passed', 'يحتاج متابعة' => 'follow_up', 'غير مكتمل' => 'incomplete',
        'مفتوح' => 'open', 'قيد التنفيذ' => 'in_progress', 'مغلق' => 'closed',
        'ناجح مع فرص تحسين' => 'passed_with_improvements',
    ];

    /**
     * Sectors of each plan template and traceability product (prototype LINK.plans / LINK.kits), which
     * decide the clients that see them (Sprint 8).
     *
     * @var array<string, list<string>>
     */
    private const array PLAN_SECTORS = [
        'legumes' => ['Legumes'],
        'cake' => ['Bakery/Pasta'],
        'poultry' => ['Meat/Poultry', 'Frozen/RTE'],
        'potato' => ['Frozen/RTE', 'Vegetables'],
    ];

    /** @var array<string, string> */
    private const array TRACE_SECTORS = [
        'TR-WTR-001' => 'Water/Ice', 'TR-ICE-001' => 'Water/Ice', 'TR-JCE-001' => 'Beverages', 'TR-NCT-001' => 'Beverages',
        'TR-SFT-001' => 'Beverages', 'TR-ENG-001' => 'Beverages', 'TR-SRP-001' => 'Beverages', 'TR-MLT-001' => 'Beverages',
        'TR-RDC-001' => 'Beverages', 'TR-ICT-001' => 'Beverages', 'TR-PMK-001' => 'Dairy',
    ];

    public function __construct(private readonly TableNormalizer $tables) {}

    public function run(): void
    {
        $this->seedLimits();
        $this->seedControlPoints();
        $this->seedPlans();
        $this->seedTrace();
        $this->seedSectors();

        // English from the glossary — fills only what is still untranslated.
        app(LibraryTranslator::class)->translateAll(FormTranslator::load(base_path(LibraryTranslator::DEFAULT_GLOSSARY)));
    }

    private function seedLimits(): void
    {
        foreach ($this->json('haccp_critical_limits.json') as $limit) {
            if (HaccpCriticalLimit::withTrashed()->where('code', $limit['id'])->exists()) {
                continue;
            }

            $operator = match ($limit['operator']) {
                '60→10' => 'transition',
                'Validated' => 'validated',
                default => $limit['operator'],
            };

            HaccpCriticalLimit::create([
                'code' => $limit['id'],
                // Some sectors carry an Arabic suffix ("Dairy ألبان"); the key is the English part.
                'sector' => SectorSeeder::key(trim((string) preg_replace('/\s*\p{Arabic}.*$/u', '', $limit['sector']))),
                'product' => $this->attr($limit['productAr'], $limit['productEn'] ?? ''),
                'step' => $this->attr($limit['stepAr'], $limit['stepEn'] ?? ''),
                'control_class' => $this->limitClass($limit['controlClass']),
                'parameter' => ['ar' => $limit['parameter'], 'en' => $limit['parameter']],
                'operator' => $operator,
                'value_min' => $operator === 'transition' ? 60 : ($limit['v1'] ?? null),
                'value_max' => $operator === 'transition' ? 10 : ($limit['v2'] ?? null),
                'unit' => $limit['unit'] ?? null,
                'time_value' => $limit['timeValue'] ?? null,
                'time_unit' => $limit['timeUnit'] ?? null,
                'hazard_class' => $limit['hazardClass'] ?? null,
                'hazard_code' => $limit['hazardId'] ?? null,
                'hazard_name' => $this->attr($limit['hazardName'] ?? ''),
                'critical_text' => $this->attr($limit['criticalText']),
                'note' => $this->attr($limit['note'] ?? ''),
                'reference' => $limit['reference'] ?? null,
                'effective' => $limit['effective'] ?? null,
                'validation_required' => (bool) ($limit['validationRequired'] ?? false),
                'auto_use' => $limit['autoUse'] ?? null,
                'source_url' => $limit['sourceUrl'] ?? null,
                'status' => ProgramStatus::Active,
            ]);
        }
    }

    private function seedControlPoints(): void
    {
        $data = $this->json('haccp_control_points.json');

        if (! HaccpPlanRef::query()->where('key', 'hazards')->exists()) {
            $hazards = collect($data['hazards'])->map(fn (array $hazard, string $code): array => [
                'code' => $code,
                'group' => strtolower($hazard['group']),
                'name' => ['ar' => $hazard['ar'], 'en' => $hazard['en']],
                'subtype' => ['ar' => $hazard['subtype'], 'en' => $hazard['subtype']],
            ])->values()->all();

            HaccpPlanRef::create(['key' => 'hazards', 'data' => $this->tables->normalize(LibrarySchema::refTables()['hazards'], $hazards)]);
        }

        if (HaccpControlPoint::withTrashed()->exists()) {
            return;
        }

        $limits = HaccpCriticalLimit::query()->get()->keyBy('code');

        foreach ($data['points'] as $index => $point) {
            $limit = $limits->get($point['limitId']);
            $class = ControlClass::tryFrom($point['cls']) ?? ControlClass::Pending;
            $template = $data['templates'][$class === ControlClass::Ccp ? 'CCP' : 'OPRP'];

            HaccpControlPoint::create([
                'code' => sprintf('CP-%04d', $index + 1),
                'control_class' => $class,
                'critical_limit_id' => $limit?->id,
                'step' => $limit?->getTranslations('step') ?? ['ar' => ''],
                'hazard_code' => $limit?->hazard_code,
                'decision' => [],
                'monitoring' => collect(HaccpControlPoint::MONITORING_KEYS)->mapWithKeys(fn (string $key): array => [$key => $this->ar($template[$key] ?? '')])->all(),
                'status' => $class === ControlClass::Pending ? ProgramStatus::Draft : ProgramStatus::Active,
            ]);
        }
    }

    private function seedPlans(): void
    {
        $data = $this->json('haccp_plan_templates.json');
        $schemas = LibrarySchema::planTables();

        foreach ($data['templates'] as $plan) {
            if (HaccpPlanTemplate::withTrashed()->where('key', $plan['id'])->exists()) {
                continue;
            }

            HaccpPlanTemplate::create([
                'key' => $plan['id'],
                'name' => ['ar' => $plan['nameAr'], 'en' => $plan['nameEn']],
                'icon' => str_replace('fa-solid ', '', $plan['icon']),
                'doc_no' => $plan['docNo'],
                'version' => $plan['version'],
                'issue_date' => CarbonImmutable::createFromFormat('d/m/Y', $plan['issueDate'])->startOfDay(),
                'review_cycle' => $this->attr($plan['reviewCycle']),
                'scope' => $this->attr($plan['scope']),
                'doc_status' => $this->attr($plan['docStatus']),
                'product' => $this->rows($schemas['product'], $plan['product']),
                'flow' => $this->rows($schemas['flow'], array_map(fn (string $step): array => ['step' => $step], $plan['flow'])),
                'hazards' => $this->rows($schemas['hazards'], $plan['hazards']),
                'ccps' => $this->rows($schemas['ccps'], $plan['ccps']),
                'oprps' => $this->rows($schemas['oprps'], $plan['oprps']),
                'status' => ProgramStatus::Active,
            ]);
        }

        $refs = $data['refs'];
        $refRows = [
            'team' => $refs['team'],
            'method' => $refs['method'],
            'decision' => $refs['decision'],
            'prp' => array_map(fn (string $name): array => ['name' => $name, 'controls' => $refs['prp']['controls'], 'frequency' => $refs['prp']['frequency']], $refs['prp']['names']),
            'monitor' => array_map(fn (string $label): array => ['label' => $label], $refs['monitor']),
            'verify' => $refs['verify'],
            'deviation' => array_map(fn (string $label): array => ['label' => $label], $refs['deviation']),
        ];

        foreach ($refRows as $key => $rows) {
            if (! HaccpPlanRef::query()->where('key', $key)->exists()) {
                HaccpPlanRef::create(['key' => $key, 'data' => $this->rows(LibrarySchema::refTables()[$key], $rows)]);
            }
        }
    }

    private function seedTrace(): void
    {
        $tabs = LibrarySchema::traceTabs();

        foreach ($this->json('haccp_trace_templates.json') as $product) {
            if (HaccpTraceTemplate::withTrashed()->where('code', $product['code'])->exists()) {
                continue;
            }

            $records = [];

            foreach ($tabs as $tab => $definition) {
                $rows = array_map(fn (array $row): array => collect($row)->map(fn (mixed $value, string $key): mixed => $this->traceCell($definition['fields'], $key, $value))->all(), $product['records'][$tab] ?? []);
                $records[$tab] = $this->tables->normalize($definition['fields'], $rows);
            }

            HaccpTraceTemplate::create([
                'code' => $product['code'],
                'name' => $this->attr($product['name']),
                'category' => $this->attr($product['category'] ?? ''),
                'notes' => $this->attr($product['notes'] ?? ''),
                'sample_records' => $records,
                'status' => ProgramStatus::Active,
            ]);
        }
    }

    /**
     * Fills the sectors of plan templates and traceability products that have none yet (also on
     * databases seeded before Sprint 8); sectors an admin set are kept.
     */
    private function seedSectors(): void
    {
        foreach (self::PLAN_SECTORS as $key => $sectors) {
            HaccpPlanTemplate::withTrashed()->where('key', $key)->whereNull('sectors')->get()
                ->each(fn (HaccpPlanTemplate $plan) => $plan->update(['sectors' => array_values(array_unique(array_map(SectorSeeder::key(...), $sectors)))]));
        }

        foreach (self::TRACE_SECTORS as $code => $sector) {
            HaccpTraceTemplate::withTrashed()->where('code', $code)->whereNull('sector')->update(['sector' => SectorSeeder::key($sector)]);
        }
    }

    /**
     * Prototype rows (Arabic strings) → normalized rows: translatable cells get `{ar, en}`, choices their value.
     *
     * @param  list<array{key: string, type: string, translatable: bool, options?: list<string>}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function rows(array $columns, array $rows): array
    {
        $prepared = array_map(function (array $row) use ($columns): array {
            $cells = [];

            foreach ($columns as $column) {
                $value = $row[$column['key']] ?? null;
                $cells[$column['key']] = match (true) {
                    is_array($value) => $value,
                    $column['translatable'] => $this->ar((string) $value),
                    $column['type'] === 'select' => self::CHOICES[$value] ?? $value,
                    default => $value,
                };
            }

            return $cells;
        }, $rows);

        return $this->tables->normalize($columns, $prepared);
    }

    /**
     * @param  list<array{key: string, type: string}>  $fields
     */
    private function traceCell(array $fields, string $key, mixed $value): mixed
    {
        $type = collect($fields)->firstWhere('key', $key)['type'] ?? null;

        return match ($type) {
            'select' => self::CHOICES[$value] ?? null,
            'date' => preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', (string) $value, $date) ? "{$date[3]}-{$date[2]}-{$date[1]}" : $value,
            'number' => is_numeric($value) ? $value : null,
            default => $value,
        };
    }

    private function limitClass(string $class): string
    {
        return str_starts_with($class, 'CCP (') ? 'CCP' : $class;
    }

    /**
     * A translatable model attribute: only filled locales are stored, so blank English falls back to Arabic.
     *
     * @return array<string, string>
     */
    private function attr(string $ar, string $en = ''): array
    {
        return array_filter(['ar' => $ar, 'en' => $en], fn (string $text): bool => $text !== '');
    }

    /**
     * A translatable cell inside a JSON table or config (always both keys).
     *
     * @return array{ar: string, en: string}
     */
    private function ar(string $text): array
    {
        return ['ar' => $text, 'en' => ''];
    }

    /**
     * @return array<mixed>
     */
    private function json(string $file): array
    {
        return json_decode((string) file_get_contents(self::DATA.$file), true, flags: JSON_THROW_ON_ERROR);
    }
}
