<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\StageCriticalLimit;

/**
 * How a stage critical limit reads on the critical-limits board (9_CriticalLimits.html): the standard
 * range, the critical deviation, the time condition, the short tolerance and a gauge, in °C or °F.
 * A range with a time condition is a cooling profile: from the upper value down to the lower one.
 */
final class LimitDisplay
{
    /** Gauge scales per unit. */
    private const array SCALES = ['°C' => [-25, 85], 'pH' => [0, 14]];

    private const array ZONES = ['ok' => '#0FA968', 'warn' => '#C58B00', 'bad' => '#E11D48'];

    private const array TIME_OPERATORS = ['>=' => '≥', '<=' => '≤', '<' => '<', '>' => '>'];

    private readonly string $operator;

    private readonly ?float $first;

    private readonly ?float $second;

    private readonly string $unit;

    public function __construct(private readonly StageCriticalLimit $limit)
    {
        $profile = $limit->operator === 'range' && $limit->time_operator;
        $this->operator = $profile ? 'profile' : (string) $limit->operator;
        $this->first = $profile ? $limit->value2 : $limit->target_value;
        $this->second = $profile ? $limit->target_value : $limit->value2;
        $this->unit = (string) $limit->unit;
    }

    /**
     * A limit with no number, no validated process and no text: the factory sets it by a study.
     */
    public function isBlank(): bool
    {
        return ! $this->limit->operator && $this->limit->target_value === null && trim((string) $this->limit->limit_text) === '';
    }

    public function isTemperature(): bool
    {
        return $this->unit === '°C';
    }

    /**
     * The short tolerance above a maximum limit (≤ 5 °C, briefly up to 8 °C).
     */
    public function tolerance(): ?float
    {
        return $this->operator === '<=' && $this->second !== null ? $this->second : null;
    }

    /**
     * @return array{standard: string, critical: string}
     */
    public function describe(string $mode = 'C'): array
    {
        $value = fn (?float $number): string => $this->value($number, $mode);
        $prefix = $this->isTemperature() ? 'Temp ' : '';

        return match (true) {
            $this->isBlank() => ['standard' => __('critical_limits.card.blank'), 'critical' => '—'],
            $this->operator === 'Validated' => ['standard' => __('critical_limits.card.validated'), 'critical' => __('critical_limits.card.validated_deviation')],
            $this->operator === '' || $this->first === null => ['standard' => __('critical_limits.card.text_only'), 'critical' => __('critical_limits.card.any_deviation')],
            $this->operator === 'profile' => ['standard' => $value($this->first).' → '.$value($this->second), 'critical' => 'Core > '.$value($this->second).' '.__('critical_limits.card.after_time')],
            $this->operator === 'range' => ['standard' => $prefix.$value($this->first).' – '.$value($this->second), 'critical' => '< '.$value($this->first).' '.__('critical_limits.card.or').' > '.$value($this->second)],
            $this->operator === '>=' => ['standard' => $prefix.'≥ '.$value($this->first), 'critical' => 'Critical < '.$value($this->first)],
            default => ['standard' => $prefix.'≤ '.$value($this->first), 'critical' => 'Critical > '.$value($this->tolerance() ?? $this->first)],
        };
    }

    /**
     * "Hold ≥ 15 s" or "within ≤ 2 h"; empty without a time condition.
     */
    public function timeLabel(): string
    {
        if ($this->limit->time_value === null || ! $this->limit->time_operator) {
            return '';
        }

        $unit = __('critical_limits.time_units.'.$this->limit->time_unit);
        $time = self::number($this->limit->time_value).' '.(str_starts_with($unit, 'critical_limits.') ? $this->limit->time_unit : $unit);
        $operator = self::TIME_OPERATORS[$this->limit->time_operator] ?? $this->limit->time_operator;

        return in_array($this->limit->time_operator, ['>=', '>'], true)
            ? __('critical_limits.card.hold', ['time' => $operator.' '.$time])
            : __('critical_limits.card.within', ['time' => $operator.' '.$time]);
    }

    /**
     * The generated limit text (the "auto" button of the dialog), always in °C.
     */
    public function autoText(): string
    {
        $text = (string) preg_replace('/^Temp /', '', $this->describe()['standard']);

        if ($this->timeLabel() !== '') {
            $text .= ' — '.$this->timeLabel();
        }

        if ($this->tolerance() !== null) {
            $text .= __('common.clause_separator').__('critical_limits.card.tolerance', ['value' => $this->value($this->tolerance(), 'C')]);
        }

        return $text.'.';
    }

    /**
     * Coloured zones and value marks along the unit's scale, or null when the unit has no scale.
     *
     * @return array{zones: list<array{left: float, width: float, color: string, opacity: float}>, marks: list<array{position: ?float, edge: ?string, label: string}>}|null
     */
    public function gauge(string $mode = 'C'): ?array
    {
        $scale = self::SCALES[$this->unit] ?? null;

        if ($scale === null || $this->isBlank() || $this->operator === 'Validated' || $this->first === null) {
            return null;
        }

        [$low, $high] = $scale;
        $position = fn (float $value): float => min(100, max(0, ($value - $low) / ($high - $low) * 100));
        $zone = fn (float $from, float $to, string $kind): array => [
            'left' => $position($from), 'width' => max(0, $position($to) - $position($from)),
            'color' => self::ZONES[$kind], 'opacity' => $kind === 'ok' ? .85 : .55,
        ];
        $tolerance = $this->tolerance();

        if (in_array($this->operator, ['profile', 'range'], true) && $this->second === null) {
            return null;
        }

        [$zones, $points] = match ($this->operator) {
            '>=' => [[$zone($low, $this->first, 'bad'), $zone($this->first, $high, 'ok')], [$this->first]],
            'profile' => [[$zone($low, $this->second, 'ok'), $zone($this->second, $this->first, 'warn'), $zone($this->first, $high, 'bad')], [$this->first, $this->second]],
            'range' => [[$zone($low, $this->first, 'bad'), $zone($this->first, $this->second, 'ok'), $zone($this->second, $high, 'bad')], [$this->first, $this->second]],
            default => [array_values(array_filter([
                $zone($low, $this->first, 'ok'),
                $tolerance !== null ? $zone($this->first, $tolerance, 'warn') : null,
                $zone($tolerance ?? $this->first, $high, 'bad'),
            ])), array_values(array_filter([$this->first, $tolerance], fn (?float $point): bool => $point !== null))],
        };

        $label = fn (float $value): string => $this->unit === 'pH' ? self::number($value) : (string) preg_replace('/°[CF]$/u', '°', $this->value($value, $mode));
        $near = fn (float $edge): bool => collect($points)->contains(fn (float $point): bool => abs($point - $edge) / ($high - $low) < .12);

        $marks = array_map(fn (float $point): array => ['position' => $position($point), 'edge' => null, 'label' => $label($point)], $points);

        if (! $near($low)) {
            $marks[] = ['position' => null, 'edge' => 'l', 'label' => $label($low)];
        }

        if (! $near($high)) {
            $marks[] = ['position' => null, 'edge' => 'r', 'label' => $label($high)];
        }

        return ['zones' => $zones, 'marks' => $marks];
    }

    /**
     * A value with its unit; temperatures convert to °F in F mode.
     */
    public function value(?float $number, string $mode = 'C'): string
    {
        if ($number === null) {
            return '—';
        }

        return match ($this->unit) {
            '°C' => $mode === 'F' ? self::number(round(($number * 9 / 5 + 32) * 10) / 10).'°F' : self::number($number).'°C',
            'pH' => 'pH '.self::number($number),
            default => trim(self::number($number).' '.$this->unit),
        };
    }

    public static function number(float $number): string
    {
        return rtrim(rtrim(number_format($number, 3, '.', ','), '0'), '.');
    }
}
