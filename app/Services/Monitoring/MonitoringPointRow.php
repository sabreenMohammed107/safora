<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\MonitoringFrequency;
use App\Models\MonitoringPoint;
use App\Models\Product;
use App\Services\Haccp\PlanSlice;

/**
 * One control point of a branch (a CCP or OPRP hazard of a product stage in the branch plan) with its
 * default limit and the branch's settings for it.
 */
final class MonitoringPointRow
{
    /**
     * @param  array<string, mixed>  $stage
     * @param  array<string, mixed>  $hazard
     * @param  array<string, mixed>|null  $limit
     */
    public function __construct(
        public readonly string $key,
        public readonly Product $product,
        public readonly array $stage,
        public readonly array $hazard,
        public readonly string $hazardName,
        public readonly string $number,
        public readonly string $cls,
        public readonly ?array $limit,
        public readonly bool $active,
        public readonly MonitoringFrequency $frequency,
        public readonly ?int $hours,
        public readonly int $weekday,
        public readonly ?int $officerId,
        public readonly ?string $location,
        public readonly int $sort,
        public readonly ?MonitoringPoint $setting,
        public readonly MonitoringFrequency $libraryFrequency = MonitoringFrequency::Round,
        public readonly ?int $libraryHours = null,
    ) {}

    /**
     * True while the branch keeps SAFORA's frequency for the point (it never chose its own).
     */
    public function followsLibrary(): bool
    {
        return $this->setting?->frequency === null;
    }

    /**
     * SAFORA's frequency for the point, from its library limit.
     */
    public function libraryFrequencyLabel(): string
    {
        return $this->libraryFrequency->label($this->libraryHours);
    }

    public function stageName(): string
    {
        return PlanSlice::text($this->stage['name']);
    }

    public function stageCode(): string
    {
        return $this->stage['code'];
    }

    public function hazardCode(): string
    {
        return $this->hazard['hazard'];
    }

    public function summary(): string
    {
        return MonitoringEvaluator::summary($this->limit);
    }

    public function frequencyLabel(): string
    {
        $label = $this->frequency->label($this->hours);

        return $this->frequency === MonitoringFrequency::Weekly
            ? $label.' · '.__('monitoring.weekdays.'.$this->weekday)
            : $label;
    }

    /**
     * Route parameters of the point's page.
     *
     * @return array{planProduct: string, stage: string, hazard: string}
     */
    public function routeParams(): array
    {
        return ['planProduct' => $this->product->code, 'stage' => $this->stageCode(), 'hazard' => $this->hazardCode()];
    }

    public function searchText(): string
    {
        return implode(' ', [$this->number, $this->product->code, $this->product->name, $this->stageName(), $this->hazardName, $this->location]);
    }
}
