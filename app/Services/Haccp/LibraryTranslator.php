<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\HaccpControlPoint;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanRef;
use App\Models\HaccpPlanTemplate;
use App\Models\HaccpTraceTemplate;
use App\Services\Forms\FormTranslator;
use Illuminate\Database\Eloquent\Model;

/**
 * Fills missing English across the HACCP libraries (Sprint 6) from an Arabic → English glossary
 * (data/library_translations.csv): translatable attributes and every `{ar, en}` cell of their JSON
 * tables. Only empty English is filled — an admin's own translation is never overwritten.
 * Traceability sample rows are demo data entered as plain text, so they are not translated.
 */
class LibraryTranslator
{
    public const string DEFAULT_GLOSSARY = 'database/seeders/data/library_translations.csv';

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
