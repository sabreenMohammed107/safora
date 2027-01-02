<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RequestStatus;
use App\Models\ClientRequest;
use App\Models\HaccpProgram;
use App\Models\Product;
use App\Services\Haccp\BranchPlanRows;
use App\Services\Haccp\ProductPlans;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers the portal shows beside its menu items and on its home page (11_ClientCenter portalMenu
 * badges and portalStats), for the products in view: the open branch's, or every accessible branch's.
 * Computed once per request (bound as a scoped singleton).
 */
final class PortalCounts
{
    /** @var Collection<int, Product>|null */
    private ?Collection $products = null;

    /** @var array{limits: list<array<string, mixed>>, points: list<array<string, mixed>>, hazards: int}|null */
    private ?array $planRows = null;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductPlans $plans,
        private readonly BranchPlanRows $rows,
    ) {}

    /**
     * Branch ids whose products are in view.
     *
     * @return list<int>
     */
    public function branchIds(): array
    {
        $branch = $this->portal->currentBranch();

        return $branch ? [$branch->id] : $this->portal->branches()->pluck('id')->all();
    }

    /**
     * The products in view, with their sector and storage type.
     *
     * @return Collection<int, Product>
     */
    public function products(): Collection
    {
        return $this->products ??= Product::query()
            ->active()
            ->visibleTo($this->portal->user()->client)
            ->whereIn('id', DB::table('branch_products')->whereIn('branch_id', $this->branchIds())->select('product_id'))
            ->with(['sector', 'storageType'])
            ->orderBy('code')
            ->get();
    }

    /**
     * Active PRP programs of the groups linked to the company's sector.
     */
    public function programs(): int
    {
        return HaccpProgram::query()->active()->visibleTo($this->portal->user()->client)->count();
    }

    public function pendingRequests(): int
    {
        return ClientRequest::query()->products()
            ->where('client_id', $this->portal->user()->client_id)
            ->whereIn('branch_id', $this->branchIds())
            ->where('status', RequestStatus::Pending)
            ->count();
    }

    /**
     * Critical limits, control points and hazard cards drawn from the HACCP plans of the products in view.
     *
     * @return array{limits: list<array<string, mixed>>, points: list<array<string, mixed>>, hazards: int}
     */
    public function planRows(): array
    {
        if ($this->planRows !== null) {
            return $this->planRows;
        }

        $products = $this->products();
        $plans = $this->plans->plansFor($this->portal->currentBranch(), $products);

        return $this->planRows = [
            'limits' => $this->rows->limits($products, $plans),
            'points' => $this->rows->controlPoints($products, $plans),
            'hazards' => count($this->rows->hazardCards($products, $plans)),
        ];
    }

    /**
     * "بيانات سلامة الغذاء": limits, temperature limits, CCPs and OPRPs, and the limits per sector.
     *
     * @return array{limits: int, temperature: int, ccp: int, oprp: int, sectors: list<array{name: string, count: int}>}
     */
    public function safety(): array
    {
        $limits = collect($this->planRows()['limits']);
        $points = collect($this->planRows()['points']);

        return [
            'limits' => $limits->count(),
            'temperature' => $limits->filter(fn (array $row): bool => $row['limit']['unit'] === '°C')->count(),
            'ccp' => $points->where('cls', 'CCP')->count(),
            'oprp' => $points->where('cls', 'OPRP')->count(),
            'sectors' => $limits->groupBy(fn (array $row): string => (string) $row['product']->sector?->name)
                ->map(fn ($group, string $name): array => ['name' => $name, 'count' => $group->count()])
                ->filter(fn (array $sector): bool => $sector['name'] !== '')
                ->values()->all(),
        ];
    }
}
