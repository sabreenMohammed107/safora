<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Enums\FormLayout;
use App\Models\HaccpForm;
use App\Models\HaccpRecord;
use Illuminate\Support\Collection;

/**
 * The automatic trend chart of a `trend_report` form (Sprint 8, prototype trendSvg()): one point per
 * record in date order, one line per type (pest) whose value is the record's count summed over every
 * area. Also returns the per-area totals and how the last period compares with the one before, so the
 * view only draws. Geometry is in SVG user units.
 *
 * @phpstan-type Series array{label: string, color: string, values: list<float>, points: list<array{x: float, y: float}>, last: float, change: ?float}
 * @phpstan-type Chart array{labels: list<string>, series: list<Series>, areas: list<array{label: string, total: float}>, ticks: list<array{value: float, y: float}>, xs: list<float>, width: int, height: int, left: int, right: int, top: int, bottom: int}
 */
class TrendChart
{
    /**
     * Categorical series colors in fixed order (dataviz reference palette, validated for CVD).
     *
     * @var list<string>
     */
    public const array COLORS = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6', '#e34948'];

    private const int HEIGHT = 220;

    private const int LEFT = 40;

    private const int RIGHT = 90;

    private const int TOP = 14;

    private const int BOTTOM = 34;

    /**
     * @param  Collection<int, HaccpRecord>  $records  in chart order (oldest first)
     * @return Chart|null null when the form is not a trend report or has no types / areas
     */
    public function build(HaccpForm $form, Collection $records): ?array
    {
        $config = $form->config;
        $areas = $config['areas'] ?? [];
        $pests = array_slice($config['pests'] ?? [], 0, count(self::COLORS));

        if ($form->layout_type !== FormLayout::TrendReport || $areas === [] || $pests === []) {
            return null;
        }

        $rows = $records->values();
        $count = fn (HaccpRecord $record, int $area, int $pest): float => (float) ($record->data['x'.($area + 1).'_'.($pest + 1)] ?? 0);

        $values = array_map(fn (int $pest): array => $rows->map(
            fn (HaccpRecord $record): float => array_sum(array_map(fn (int $area): float => $count($record, $area, $pest), array_keys($areas))),
        )->all(), array_keys($pests));

        $max = max(1.0, ...array_merge([0.0], ...$values));
        $width = max(560, $rows->count() * 80 + self::LEFT + self::RIGHT);
        $plotWidth = $width - self::LEFT - self::RIGHT;
        $plotHeight = self::HEIGHT - self::TOP - self::BOTTOM;
        $xs = $rows->keys()->map(fn (int $index): float => $rows->count() === 1
            ? self::LEFT + $plotWidth / 2
            : self::LEFT + $index * $plotWidth / ($rows->count() - 1))->all();
        $y = fn (float $value): float => round(self::TOP + $plotHeight * (1 - $value / $max), 1);

        return [
            'labels' => $rows->map(fn (HaccpRecord $record): string => (string) (($record->data['label'] ?? null) ?: $record->record_date?->toDateString()))->all(),
            'series' => array_map(fn (int $pest): array => [
                'label' => FormText::in($pests[$pest]),
                'color' => self::COLORS[$pest],
                'values' => $values[$pest],
                'points' => array_map(fn (float $x, float $value): array => ['x' => round($x, 1), 'y' => $y($value)], $xs, $values[$pest]),
                'last' => $values[$pest] === [] ? 0.0 : $values[$pest][array_key_last($values[$pest])],
                'change' => count($values[$pest]) > 1 ? $values[$pest][count($values[$pest]) - 1] - $values[$pest][count($values[$pest]) - 2] : null,
            ], array_keys($pests)),
            'areas' => array_map(fn (int $area): array => [
                'label' => FormText::in($areas[$area]),
                'total' => $rows->sum(fn (HaccpRecord $record): float => array_sum(array_map(fn (int $pest): float => $count($record, $area, $pest), array_keys($pests)))),
            ], array_keys($areas)),
            'ticks' => array_map(fn (int $step): array => ['value' => round($max * $step / 4, 1), 'y' => $y($max * $step / 4)], range(0, 4)),
            'xs' => array_map(fn (float $x): float => round($x, 1), $xs),
            'width' => $width,
            'height' => self::HEIGHT,
            'left' => self::LEFT,
            'right' => self::RIGHT,
            'top' => self::TOP,
            'bottom' => self::BOTTOM,
        ];
    }
}
