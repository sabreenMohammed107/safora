<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProgramStatus;
use Database\Factories\HaccpCriticalLimitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * A critical limit / action criterion (prototype 9_CriticalLimits.html, `CL-0001`…): the measurable
 * value a CCP or OPRP is held to, with its scientific or regulatory reference. The CCP/OPRP library
 * reads the number from here instead of re-typing it.
 */
#[Fillable([
    'code', 'sector', 'product', 'step', 'control_class', 'parameter', 'operator', 'value_min', 'value_max', 'unit',
    'time_value', 'time_unit', 'hazard_class', 'hazard_code', 'hazard_name', 'critical_text', 'note', 'reference',
    'effective', 'validation_required', 'auto_use', 'source_url', 'status',
])]
class HaccpCriticalLimit extends Model
{
    /** @use HasFactory<HaccpCriticalLimitFactory> */
    use HasFactory, HasTranslations, SoftDeletes;

    /**
     * Operators a limit may use: comparisons on value_min; `range` = value_min…value_max; `transition`
     * = from value_min to value_max (e.g. cooling 60 → 10 °C within the time); `validated` = a validated
     * process with no single number (the text says what).
     *
     * @var list<string>
     */
    public const array OPERATORS = ['>=', '<=', '>', '<', '=', 'range', 'transition', 'validated'];

    /** @var list<string> */
    public array $translatable = ['product', 'step', 'parameter', 'hazard_name', 'critical_text', 'note'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value_min' => 'float',
            'value_max' => 'float',
            'time_value' => 'float',
            'validation_required' => 'boolean',
            'status' => ProgramStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * @return HasMany<HaccpControlPoint, $this>
     */
    public function controlPoints(): HasMany
    {
        return $this->hasMany(HaccpControlPoint::class, 'critical_limit_id');
    }

    /**
     * The limit as a compact expression, e.g. "≥ 72 °C · 15 s" or "2 – 8 °C".
     */
    public function expression(): string
    {
        $number = fn (?float $value): string => $value === null ? '' : rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
        $symbol = ['>=' => '≥', '<=' => '≤', '>' => '>', '<' => '<', '=' => '='][$this->operator] ?? '';

        $value = match ($this->operator) {
            'range' => $number($this->value_min).' – '.$number($this->value_max),
            'transition' => $number($this->value_min).' → '.$number($this->value_max),
            'validated' => __('library.limits.validated_process'),
            default => trim($symbol.' '.$number($this->value_min)),
        };

        $time = $this->time_value !== null ? ' · '.$number($this->time_value).' '.$this->time_unit : '';

        return trim($value.' '.$this->unit).$time;
    }

    /**
     * Whether a reading meets the limit, for the one-sided operators the portal checks automatically
     * (≥ > ≤ < and range); null when the limit has no single comparable value.
     */
    public function conforms(float $reading): ?bool
    {
        $min = $this->value_min === null ? null : (float) $this->value_min;
        $max = $this->value_max === null ? null : (float) $this->value_max;

        return match (true) {
            $min === null => null,
            $this->operator === '>=' => $reading >= $min,
            $this->operator === '>' => $reading > $min,
            $this->operator === '<=' => $reading <= $min,
            $this->operator === '<' => $reading < $min,
            $this->operator === 'range' && $max !== null => $reading >= $min && $reading <= $max,
            default => null,
        };
    }

    /**
     * Whether portal readings against this limit get their "within limit" result computed.
     */
    public function isAutoChecked(): bool
    {
        return $this->conforms(0.0) !== null;
    }

    public static function nextCode(): string
    {
        $highest = static::withTrashed()->pluck('code')->map(fn (string $code): int => (int) substr($code, 3))->max() ?? 0;

        return sprintf('CL-%04d', $highest + 1);
    }
}
