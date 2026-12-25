<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\GeneralHazard;
use App\Models\HaccpControlPoint;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanRef;
use App\Models\HaccpPlanTemplate;
use App\Models\HaccpProgram;
use App\Models\HaccpTraceTemplate;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Services\Forms\FormTranslator;
use Illuminate\Database\Eloquent\Model;

/**
 * Fills missing English across the HACCP libraries (Sprint 6) from an Arabic → English glossary
 * (data/library_translations.csv, plus the reference names in data/reference/translations_en.csv):
 * translatable attributes and every `{ar, en}` cell of their JSON tables. The reference plans (products,
 * stages, general hazards, stage hazards, limit cards) and the PRP programs' content are covered too, so a
 * database seeded before a translation was added gets it without re-seeding. Only empty English is
 * filled — an admin's own translation is never overwritten.
 * Traceability sample rows are demo data entered as plain text, so they are not translated.
 */
class LibraryTranslator
{
    public const string DEFAULT_GLOSSARY = 'database/seeders/data/library_translations.csv';

    /** Arabic → English of the reference data (also read by the reference seeders). */
    public const string REFERENCE_GLOSSARY = 'database/seeders/data/reference/translations_en.csv';

    /**
     * Each library model with its translatable attributes and JSON columns.
     *
     * @var array<class-string<Model>, array{attributes: list<string>, json: list<string>}>
     */
    private const array TARGETS = [
        HaccpCriticalLimit::class => ['attributes' => ['product', 'step', 'parameter', 'hazard_name', 'critical_text', 'note'], 'json' => []],
        HaccpControlPoint::class => ['attributes' => ['step'], 'json' => ['monitoring']],
        HaccpPlanTemplate::class => ['attributes' => ['name', 'review_cycle', 'scope', 'doc_status'], 'json' => ['product', 'flow', 'hazards', 'ccps', 'oprps']],
        HaccpPlanRef::class => ['attributes' => [], 'json' => ['data']],
        HaccpTraceTemplate::class => ['attributes' => ['name', 'category', 'notes'], 'json' => []],
        HaccpProgram::class => ['attributes' => HaccpProgram::CONTENT_FIELDS, 'json' => []],
        Product::class => ['attributes' => ['name', 'activity', 'recall_example'], 'json' => []],
        ProductStage::class => ['attributes' => ['name'], 'json' => []],
        GeneralHazard::class => ['attributes' => ['name'], 'json' => []],
        StageHazard::class => ['attributes' => ['control_measure', 'justification'], 'json' => []],
        StageCriticalLimit::class => ['attributes' => [
            'option_label', 'parameter', 'limit_text', 'ref_product_scope', 'reference_note', 'eib_reference',
            'monitoring', 'responsible', 'correction', 'verification', 'status',
        ], 'json' => []],
    ];

    public function __construct(private readonly FormTranslator $translator) {}

    /**
     * @param  array<string, string>  $glossary
     * @return array{texts: int, rows: int}
     */
    public function translateAll(array $glossary): array
    {
        $texts = 0;
        $rows = 0;

        foreach (self::TARGETS as $model => $target) {
            $model::query()->lazyById()->each(function (Model $row) use ($target, $glossary, &$texts, &$rows): void {
                $filled = $target['attributes'] !== [] ? $this->translator->translateAttributes($row, $target['attributes'], $glossary) : 0;

                foreach ($target['json'] as $column) {
                    $value = $row->getAttribute($column);

                    if (is_array($value)) {
                        $row->setAttribute($column, $this->translator->walk($value, $glossary, $filled));
                    }
                }

                if ($filled > 0) {
                    $row->save();
                    $texts += $filled;
                    $rows++;
                }
            });
        }

        return ['texts' => $texts, 'rows' => $rows];
    }
}
