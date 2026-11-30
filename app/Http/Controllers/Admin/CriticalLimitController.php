<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\StageHazardClass;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StageCriticalLimitRequest;
use App\Models\Product;
use App\Models\Sector;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Services\Haccp\CriticalLimitBoard;
use App\Services\Haccp\StageLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Critical limits & temperatures (9_CriticalLimits.html): the limits of every product's HACCP plan, by
 * sector and product. Adding, editing and deleting here changes the product's plan itself.
 */
class CriticalLimitController extends Controller
{
    private const int PAGE_SIZE = 12;

    private const int CARD_BUDGET = 60;

    public function __construct(
        private readonly CriticalLimitBoard $board,
        private readonly StageLimits $limits,
    ) {}

    public function index(Request $request): View|Response
    {
        $input = $request->validate([
            'sector' => ['nullable', 'string', 'max:16'],
            'q' => ['nullable', 'string', 'max:100'],
            'class' => ['nullable', Rule::in([CriticalLimitBoard::ALL, StageHazardClass::Ccp->value, StageHazardClass::Oprp->value])],
            'temp' => ['nullable', 'boolean'],
            'blank' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:400'],
            'offset' => ['nullable', 'integer', 'min:0', 'max:400'],
            'partial' => ['nullable', 'boolean'],
            'view' => ['nullable', Rule::in(['limits', 'flow'])],
        ]);

        $search = trim((string) ($input['q'] ?? ''));
        $sector = $input['sector'] ?? ($search !== '' ? CriticalLimitBoard::ALL : (string) Sector::query()->where('key', 'SEC-02')->value('id'));

        $filters = [
            'sector' => $sector === '' ? CriticalLimitBoard::ALL : $sector,
            'q' => $search,
            'class' => $input['class'] ?? CriticalLimitBoard::ALL,
            'temp' => (bool) ($input['temp'] ?? false),
            'blank' => (bool) ($input['blank'] ?? false),
        ];
        $offset = (int) ($input['offset'] ?? 0);
        // A page holds up to PAGE_SIZE products but stops at CARD_BUDGET limit cards, so a sector with long
        // plans doesn't render hundreds of cards at once. An explicit ?limit= (the no-JavaScript link) is kept as is.
        $products = isset($input['limit'])
            ? $this->board->products($filters, (int) $input['limit'], $offset)
            : $this->board->products($filters, self::PAGE_SIZE, $offset, self::CARD_BUDGET);
        $list = [
            'filters' => $filters,
            'products' => $products,
            'visibleProducts' => $offset + $products->count(),
            'pageSize' => self::PAGE_SIZE,
        ];

        // «عرض المزيد» (AJAX): only the next products and the next button — none of the page's counters.
        if ($input['partial'] ?? false) {
            return response(view('admin.haccp.critical-limits.partials.products', [...$list, 'productTotal' => $this->board->productTotal($filters)]));
        }

        $stats = $this->board->stats($filters);

        return view('admin.haccp.critical-limits.index', [
            ...$list,
            'productTotal' => $stats['products'],
            'view' => $input['view'] ?? 'limits',
            'stats' => $stats,
            'totals' => $this->board->totals(),
            'sectors' => $this->board->sectors($filters),
            'productCount' => Product::query()->whereNull('client_id')->count(),
            'sectorOptions' => Sector::query()->orderBy('key')->get(),
        ]);
    }

    /**
     * The edit dialog's data for one limit (✏️ loads it, so the cards don't carry it).
     */
    public function show(StageCriticalLimit $criticalLimit): JsonResponse
    {
        return response()->json($this->board->editPayload($criticalLimit));
    }

    /**
     * Choices for the "add limit" dialog: the products of a sector, or the stages and stage hazards of a product.
     */
    public function options(Request $request): JsonResponse
    {
        $input = $request->validate([
            'sector' => ['nullable', 'integer'],
            'product' => ['nullable', 'string', 'max:16'],
        ]);

        if (isset($input['product'])) {
            $product = Product::query()->whereNull('client_id')->where('code', $input['product'])->firstOrFail();
            $product->load(['stages.hazards.generalHazard', 'stages.hazards.criticalLimits']);

            return response()->json(['stages' => $product->stages->map(fn ($stage): array => [
                'code' => $stage->code,
                'label' => $stage->sequence.'. '.$stage->name.' ('.$stage->code.')',
                'hazards' => $stage->hazards->map(fn (StageHazard $hazard): array => [
                    'id' => $hazard->id,
                    'label' => $hazard->generalHazard->code.' · '.$hazard->generalHazard->name.($hazard->plan_class ? ' — '.$hazard->plan_class->value : ''),
                    'class' => $hazard->plan_class?->value,
                    'texts' => ($sibling = $hazard->criticalLimits->first()) ? [
                        'monitoring' => $sibling->getTranslation('monitoring', 'ar', false),
                        'responsible' => $sibling->getTranslation('responsible', 'ar', false),
                        'correction' => $sibling->getTranslation('correction', 'ar', false),
                        'verification' => $sibling->getTranslation('verification', 'ar', false),
                    ] : null,
                    'first' => $hazard->criticalLimits->every(fn (StageCriticalLimit $option): bool => ! $option->operator && $option->target_value === null),
                ])->values(),
            ])->values()]);
        }

        return response()->json(['products' => Product::query()->whereNull('client_id')
            ->where('sector_id', $input['sector'] ?? 0)->orderBy('code')->get()
            ->map(fn (Product $product): array => ['code' => $product->code, 'label' => $product->code.' · '.$product->name])->values()]);
    }

    public function store(StageCriticalLimitRequest $request): RedirectResponse
    {
        $request->validate(['stage_hazard_id' => ['required', 'integer', Rule::exists('stage_hazards', 'id')]]);
        $hazard = StageHazard::query()->with('stage.product')->findOrFail($request->integer('stage_hazard_id'));

        $limit = $this->limits->add($hazard, $request->limitData());

        return back()->with('status', __('critical_limits.flash.created', ['code' => $limit->code, 'product' => $hazard->stage->product->code]));
    }

    public function update(StageCriticalLimitRequest $request, StageCriticalLimit $criticalLimit): RedirectResponse
    {
        $this->limits->update($criticalLimit, $request->limitData());

        return back()->with('status', __('critical_limits.flash.saved', ['code' => $criticalLimit->code, 'product' => $criticalLimit->stageHazard->stage->product->code]));
    }

    public function destroy(StageCriticalLimit $criticalLimit): RedirectResponse
    {
        $product = $criticalLimit->stageHazard->stage->product->code;
        $this->limits->delete($criticalLimit);

        return back()->with('status', __('critical_limits.flash.deleted', ['code' => $criticalLimit->code, 'product' => $product]));
    }
}
