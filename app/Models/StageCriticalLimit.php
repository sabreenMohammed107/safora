<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StageHazardClass;
use Database\Factories\StageCriticalLimitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * A critical (or operational) limit for one hazard at one product stage — e.g. pasteurisation ≥72 °C
 * for ≥15 s against pathogen survival — with how it is monitored, who is responsible, the correction and
 * the verification. Options sharing a card are alternatives; the factory picks one.
 */
#[Fillable([
    'stage_hazard_id', 'code', 'card', 'option_no', 'control_class', 'option_label', 'parameter', 'operator',
    'target_value', 'value2', 'unit', 'time_operator', 'time_value', 'time_unit', 'deviation_rule', 'operating_limit',
    'gauge_min', 'gauge_max', 'limit_text', 'ref_code', 'ref_product_scope', 'source', 'is_default', 'reference_note',
    'eib_reference', 'monitoring', 'responsible', 'correction', 'verification', 'record_code_pattern', 'status',
    'monitoring_frequency', 'monitoring_hours',
])]
class StageCriticalLimit extends Model
{
    /** @use HasFactory<StageCriticalLimitFactory> */
    use HasFactory, HasTranslations;

    /** Operators a limit can use (empty: a written limit with no number yet). */
    public const array OPERATORS = ['>=', '<=', 'range', 'Validated'];

    /** @var list<string> */
    public array $translatable = [
        'option_label', 'parameter', 'limit_text', 'ref_product_scope', 'reference_note', 'eib_reference',
        'monitoring', 'responsible', 'correction', 'verification', 'status',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'option_no' => 'integer',
            'control_class' => StageHazardClass::class,
            'target_value' => 'float',
            'value2' => 'float',
            'time_value' => 'float',
            'gauge_min' => 'float',
            'gauge_max' => 'float',
            'is_default' => 'boolean',
            'monitoring_hours' => 'integer',
        ];
    }

    /**
     * The hazard at a stage this limit controls.
     *
     * @return BelongsTo<StageHazard, $this>
     */
    public function stageHazard(): BelongsTo
    {
        return $this->belongsTo(StageHazard::class);
    }

    /**
     * The next free card code for a product, in the workbook's form: 001-LC-6476 for PRD-0001.
     */
    public static function nextCard(Product $product): string
    {
        return static::cardCode($product->code, static::highestCardNumber() + 1);
    }

    /**
     * The highest card number in use (the 6476 of 001-LC-6476).
     */
    public static function highestCardNumber(): int
    {
        return static::query()->pluck('card')
            ->map(fn (string $card): int => (int) substr((string) strrchr($card, '-'), 1))
            ->max() ?? 0;
    }

    /**
     * A card code for a product code and card number: PRD-0001, 6476 → 001-LC-6476.
     */
    public static function cardCode(string $productCode, int $number): string
    {
        return sprintf('%03d-LC-%04d', (int) substr($productCode, 4), $number);
    }

    /**
     * Whether a numeric limit is set (otherwise the factory still has to fix it by a study).
     */
    public function hasValue(): bool
    {
        return $this->target_value !== null || $this->operator === 'Validated';
    }

    /**
     * The limit as one short line, e.g. "≥ 72 °C · ≥ 15 s" or "2 – 8 °C"; falls back to the written text.
     */
    public function summary(): string
    {
        $number = fn (?float $value): string => $value === null ? '' : rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
        $symbol = ['>=' => '≥', '<=' => '≤', '<' => '<', '>' => '>'];

        $main = match (true) {
            $this->operator === 'range' => $number($this->target_value).' – '.$number($this->value2).' '.$this->unit,
            $this->operator === 'Validated' => __('reference.limits.validated'),
            $this->target_value !== null => ($symbol[$this->operator] ?? $this->operator).' '.$number($this->target_value).' '.$this->unit,
            default => '',
        };

        if ($this->time_value !== null) {
            $main .= ' · '.($symbol[$this->time_operator] ?? $this->time_operator).' '.$number($this->time_value).' '.$this->time_unit;
        }

        return trim($main) !== '' ? trim($main) : (string) $this->limit_text;
    }
}
