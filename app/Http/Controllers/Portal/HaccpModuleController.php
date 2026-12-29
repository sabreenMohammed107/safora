<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\HaccpModule;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Models\HaccpBranchLink;
use App\Models\HaccpRecord;
use App\Models\Sector;
use App\Services\Forms\RecordValidator;
use App\Services\Haccp\BranchLinks;
use App\Services\Haccp\ModuleForms;
use App\Services\PortalSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * HACCP plans, control points, critical limits and traceability for a branch (Sprint 8,
 * 02_CLIENT_PORTAL.md): the library rows of the company's sectors with "link to branch", and each
 * linked item's section workspaces. Linking needs products.manage and an open branch; a plan is filled
 * from its template the first time it is linked. Only linked items open, and only the open branch's
 * records show — two branches never see each other's plans or records.
 */
class HaccpModuleController extends Controller
{
    use RequiresBranch;

    public const array FILTERS = ['all', 'incomplete', 'open'];

    public function __construct(
        private readonly PortalSession $portal,
        private readonly BranchLinks $links,
        private readonly ModuleForms $forms,
    ) {}

    public function index(Request $request, HaccpModule $module): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'string', 'max:64'],
            'linked' => ['nullable', 'boolean'],
        ]);

        $client = $this->portal->user()->client;
        $branch = $this->portal->currentBranch();
        $items = $this->links->available($client, $module);
        $linkedIds = $branch ? $this->links->linkedIds($branch, $module)->all() : [];
        $search = mb_strtolower(trim($filters['q'] ?? ''));

        $visible = $items
            ->filter(fn (Model $item): bool => ! ($filters['linked'] ?? false) || in_array($item->getKey(), $linkedIds, true))
            ->filter(fn (Model $item): bool => blank($filters['sector'] ?? null) || in_array($filters['sector'], $module->sectorsOf($item), true))
            ->filter(fn (Model $item): bool => $search === '' || str_contains(mb_strtolower($this->forms->code($module, $item).' '.$this->forms->title($module, $item)), $search))
            ->values();

        $productSectors = $branch ? $this->links->branchProductSectors($branch) : [];
        $sectors = $client->allowedSectors()->whereIn('key', $items->flatMap(fn (Model $item): array => $module->sectorsOf($item))->unique())->get();

        return view('portal.haccp.index', [
            'module' => $module,
            'branch' => $branch,
            'items' => $visible->sortByDesc(fn (Model $item): int => (int) in_array($item->getKey(), $linkedIds, true) * 2
                + (int) (array_intersect($module->sectorsOf($item), $productSectors) !== []))->values(),
            'linkedIds' => $linkedIds,
            'productSectors' => $productSectors,
            'sectors' => $sectors,
            'sectorNames' => $sectors->mapWithKeys(fn (Sector $sector): array => [$sector->key => $sector->name]),
            'filters' => $filters,
            'recordCounts' => $branch ? $this->recordCounts($branch->id, $module) : collect(),
            'branchLinks' => $branch ? collect() : $this->branchLinkCounts($module),
            'forms' => $this->forms,
        ]);
    }

    public function link(HaccpModule $module, Model $moduleItem): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        abort_unless($this->links->isAvailable($this->portal->user()->client, $module, $moduleItem), 404);

        $seeded = $this->links->link($branch, $module, $moduleItem, $this->portal->user());

        return back()->with('status', __($seeded > 0 ? 'modules.flash.linked_seeded' : 'modules.flash.linked', [
            'name' => $this->forms->title($module, $moduleItem),
            'branch' => $branch->name,
            'count' => $seeded,
        ]));
    }

    public function unlink(HaccpModule $module, Model $moduleItem): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);

        $this->links->unlink($branch, $module, $moduleItem);

        return back()->with('status', __('modules.flash.unlinked', ['name' => $this->forms->title($module, $moduleItem), 'branch' => $branch->name]));
    }

    public function show(Request $request, HaccpModule $module, Model $moduleItem, ?string $section = null): View|RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);
        $section ??= $module->sections()[0];
        abort_unless(in_array($section, $module->sections(), true), 404);

        if (! $this->links->isLinked($branch, $module, $moduleItem)) {
            return redirect()->route('portal.haccp.index', $module)->with('error', __('modules.not_linked', ['branch' => $branch->name]));
        }

        $filters = $request->validate([
            'filter' => ['nullable', Rule::in(self::FILTERS)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $records = HaccpRecord::query()
            ->where('client_id', $branch->client_id)
            ->where('branch_id', $branch->id)
            ->where('module', $module)
            ->where('ref_id', $moduleItem->getKey())
            ->where('section', $section)
            ->with('author:id,name,name_en')
            ->when(($filters['filter'] ?? 'all') === 'incomplete', fn ($query) => $query->where('status', RecordValidator::DRAFT))
            ->when(($filters['filter'] ?? 'all') === 'open', fn ($query) => $query->where('open_nc', true))
            ->when($filters['q'] ?? null, fn ($query, string $search) => $query->where('data', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
            ->orderBy('record_date')
            ->orderBy('id')
            ->paginate(100)
            ->withQueryString();

        return view('portal.haccp.workspace', [
            'module' => $module,
            'item' => $moduleItem,
            'section' => $section,
            'sections' => collect($module->sections())->map(fn (string $key): array => [
                'key' => $key,
                'label' => $this->forms->sectionLabel($module, $key),
                'icon' => $this->forms->sectionIcon($module, $key),
            ]),
            'sectionCounts' => HaccpRecord::query()->where('branch_id', $branch->id)->where('module', $module)->where('ref_id', $moduleItem->getKey())
                ->toBase()->selectRaw('section, count(*) as total')->groupBy('section')->pluck('total', 'section'),
            'fields' => $this->forms->fields($module, $moduleItem, $section),
            'records' => $records,
            'filters' => $filters,
            'branch' => $branch,
            'limit' => $this->forms->limitOf($module, $moduleItem),
            'forms' => $this->forms,
            'flowSteps' => $this->isFlowDiagram($module, $section) && $request->query('view') !== 'table'
                ? $this->flowSteps($branch->id, $module, $moduleItem)
                : null,
        ]);
    }

    private function isFlowDiagram(HaccpModule $module, string $section): bool
    {
        return $module === HaccpModule::Plan && $section === ModuleRecordController::FLOW_SECTION;
    }

    /**
     * Every flow step of the plan in this branch, in step order, for the infographic editor.
     *
     * @return Collection<int, HaccpRecord>
     */
    private function flowSteps(int $branchId, HaccpModule $module, Model $item): Collection
    {
        return HaccpRecord::query()
            ->where('branch_id', $branchId)->where('module', $module)->where('ref_id', $item->getKey())->where('section', ModuleRecordController::FLOW_SECTION)
            ->get()
            ->sortBy([fn (HaccpRecord $a, HaccpRecord $b): int => ($a->data['no'] ?? PHP_INT_MAX) <=> ($b->data['no'] ?? PHP_INT_MAX), ['id', 'asc']])
            ->values();
    }

    /**
     * Records per linked item in the open branch.
     *
     * @return Collection<int, int>
     */
    private function recordCounts(int $branchId, HaccpModule $module): Collection
    {
        return HaccpRecord::query()->where('branch_id', $branchId)->where('module', $module)
            ->toBase()->selectRaw('ref_id, count(*) as total')->groupBy('ref_id')->pluck('total', 'ref_id');
    }

    /**
     * "All branches" view: how many of the company's branches link each item.
     *
     * @return Collection<int, int>
     */
    private function branchLinkCounts(HaccpModule $module): Collection
    {
        return HaccpBranchLink::query()->whereIn('branch_id', $this->portal->branches()->pluck('id'))->where('type', $module)
            ->toBase()->selectRaw('ref_id, count(*) as total')->groupBy('ref_id')->pluck('total', 'ref_id');
    }
}
