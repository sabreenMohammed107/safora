<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Services\Haccp\PlanSlice;

/**
 * Judges a reading against a limit as the plan holds it (PlanSlice limit shape): a number against ≥ / ≤ /
 * a range, a time against its own operator, and a written (or "validated") limit by the officer's
 * conforms / does not conform. The same rules run in the browser (monitoringRound in round.blade.php).
 *
 * @phpstan-import-type Limit from PlanSlice
 */
final class MonitoringEvaluator
{
    /**
     * The fields of a limit a reading keeps, so it stays judged against the limit of its day.
     *
     * @param  array<string, mixed>  $limit
     * @return array<string, mixed>
     */
    public static function snapshot(array $limit, array $stageName): array
    {
        return [
            'code' => $limit['code'] ?? null,
            'op' => $limit['op'] ?? null,
            'v1' => $limit['v1'] ?? null,
            'v2' => $limit['v2'] ?? null,
            'unit' => $limit['unit'] ?? null,
            'top' => $limit['top'] ?? null,
            'tv' => $limit['tv'] ?? null,
            'tu' => $limit['tu'] ?? null,
            'text' => $limit['text'] ?? [],
            'mon' => $limit['mon'] ?? [],
            'corr' => $limit['corr'] ?? [],
            'stage' => $stageName,
        ];
    }

    /**
     * Whether the limit is read as a number (else as conforms / does not conform).
     *
     * @param  array<string, mixed>|null  $limit
     */
    public static function isNumeric(?array $limit): bool
    {
        return $limit !== null && in_array($limit['op'] ?? null, ['>=', '<=', 'range'], true) && ($limit['v1'] ?? null) !== null;
    }

    /**
     * @param  array<string, mixed>|null  $limit
     */
    public static function needsTime(?array $limit): bool
    {
        return $limit !== null && ($limit['tv'] ?? null) !== null && in_array($limit['top'] ?? null, ['>=', '<=', '<', '>'], true);
    }

    /**
     * The field a reading is missing for this limit ('value', 'time_value', 'conforms'), or null.
     *
     * @param  array<string, mixed>|null  $limit
     */
    public static function missing(?array $limit, ?float $value, ?float $time, ?bool $conforms): ?string
    {
        return match (true) {
            self::isNumeric($limit) && $value === null => 'value',
            self::needsTime($limit) && $time === null => 'time_value',
            ! self::isNumeric($limit) && $conforms === null => 'conforms',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>|null  $limit
     */
    public static function within(?array $limit, ?float $value, ?float $time, ?bool $conforms): bool
    {
        if (! self::isNumeric($limit)) {
            return $conforms === true;
        }

        $v1 = (float) $limit['v1'];
        $main = match ($limit['op']) {
            '>=' => $value !== null && $value >= $v1,
            '<=' => $value !== null && $value <= $v1,
            'range' => $value !== null && $value >= $v1 && $value <= (float) ($limit['v2'] ?? $v1),
            default => false,
        };

        if (! $main || ! self::needsTime($limit)) {
            return $main;
        }

        $tv = (float) $limit['tv'];

        return match ($limit['top']) {
            '>=' => $time !== null && $time >= $tv,
            '<=' => $time !== null && $time <= $tv,
            '>' => $time !== null && $time > $tv,
            '<' => $time !== null && $time < $tv,
            default => true,
        };
    }

    /**
     * The limit in one line, e.g. "≥ 75 °C · ≥ 15 s".
     *
     * @param  array<string, mixed>|null  $limit
     */
    public static function summary(?array $limit): string
    {
        if ($limit === null) {
            return __('monitoring.no_limit');
        }

        return PlanSlice::summarize([...PlanSlice::blankLimit(), ...$limit]) ?: __('monitoring.no_limit');
    }
}
