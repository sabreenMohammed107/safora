<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanDraftItemRequest;
use App\Http\Requests\Admin\PlanDraftRequest;
use App\Models\GeneralHazard;
use App\Models\PlanDraft;
use App\Models\Sector;
use App\Models\StorageType;
use App\Services\Haccp\Drafts\DraftException;
use App\Services\Haccp\Drafts\DraftSummary;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use App\Services\Haccp\Drafts\PlanDraftCommitter;
use App\Services\Haccp\Drafts\PlanDrafts;
use App\Services\Haccp\RiskClassifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Draft HACCP plans made by the admin assistant: the list, the review page (every item with where it came from,
 * accept / reject for each suggestion, the product details) and «إنشاء المنتج», which creates the library product
 * (PlanDraftCommitter). Nothing here changes the library until that click.
 */
class PlanDraftController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([PlanDraft::STATUS_DRAFT, PlanDraft::STATUS_CREATED, PlanDraft::STATUS_DISCARDED])],
        ]);

        return view('admin.reference.plan-drafts.index', [
            'drafts' => PlanDraft::query()
                ->with(['admin', 'product'])
                ->where('status', $filters['status'] ?? PlanDraft::STATUS_DRAFT)
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'status' => $filters['status'] ?? PlanDraft::STATUS_DRAFT,
        ]);
    }

    public function show(PlanDraft $planDraft, RiskClassifier $classifier, PlanDraftCommitter $committer): View
    {
        $data = $planDraft->data;
        $codes = collect($data['stages'])->flatMap(fn (array $stage): array => array_filter(array_column($stage['hazards'], 'hazard')))->unique()->values();

        return view('admin.reference.plan-drafts.show', [
            'draft' => $planDraft->load(['admin', 'product']),
            'data' => $data,
            'summary' => $planDraft->summary(),
            'issues' => DraftSummary::issues($data),
            'problems' => $planDraft->isOpen() ? $committer->problems($data) : [],
            'classifier' => $classifier,
            'hazardNames' => GeneralHazard::query()->whereIn('code', $codes)->get()->mapWithKeys(fn (GeneralHazard $hazard): array => [$hazard->code => $hazard->name]),
            'sectors' => Sector::query()->where('active', true)->orderBy('key')->get(),
            'storageTypes' => StorageType::query()->orderBy('sort_order')->orderBy('code')->get(),
        ]);
    }

    public function update(PlanDraftRequest $request, PlanDraft $planDraft, PlanDrafts $drafts): RedirectResponse
    {
        return $this->changing($planDraft, function () use ($request, $planDraft, $drafts): void {
            $drafts->edit($planDraft, fn (PlanDraftBuilder $builder) => $builder->setProduct($request->productData()));
        }, __('assistant.drafts.saved'));
    }

    /**
     * Accepts or rejects one suggestion (an item, or a suggested S×L: k12:sl), or every pending suggestion.
     */
    public function decide(Request $request, PlanDraft $planDraft, PlanDrafts $drafts): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:24', 'regex:/^(all|k\d+(:sl)?)$/'],
            'decision' => ['required', Rule::in(['accept', 'reject'])],
        ]);

        return $this->changing($planDraft, function () use ($data, $planDraft, $drafts): void {
            $drafts->edit($planDraft, function (PlanDraftBuilder $builder) use ($data, $planDraft): void {
                $keys = $data['key'] === 'all' ? $this->pendingKeys($planDraft->data) : [$data['key']];

                foreach ($keys as $key) {
                    $builder->decide($key, $data['decision'] === 'accept');
                }
            });
        }, __('assistant.drafts.decided'), $data['key'] === 'all' ? null : $data['key']);
    }

    /**
     * Removes an item from the draft (a stage, a hazard or a limit).
     */
    public function remove(Request $request, PlanDraft $planDraft, PlanDrafts $drafts): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'regex:/^k\d+$/']]);

        return $this->changing($planDraft, function () use ($data, $planDraft, $drafts): void {
            $drafts->edit($planDraft, fn (PlanDraftBuilder $builder) => $builder->remove($data['key']));
        }, __('assistant.drafts.removed'));
    }

    public function commit(PlanDraft $planDraft, PlanDraftCommitter $committer): RedirectResponse
    {
        try {
            $product = $committer->commit($planDraft);
        } catch (DraftException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('admin.reference.products.show', $product)
            ->with('status', __('assistant.drafts.created', ['code' => $product->code, 'draft' => $planDraft->code]));
    }

    /**
     * Discards an open draft (it stays in the list of discarded drafts).
     */
    public function destroy(PlanDraft $planDraft): RedirectResponse
    {
        if (! $planDraft->isOpen()) {
            return back()->with('error', __('assistant.drafts.not_open'));
        }

        $planDraft->update(['status' => PlanDraft::STATUS_DISCARDED]);

        return redirect()->route('admin.reference.plan-drafts.index')->with('status', __('assistant.drafts.discarded', ['code' => $planDraft->code]));
    }

    /**
     * Edits one item of the draft by hand: a stage (name, conditional), a hazard (S, L, class, control measure) or a
     * limit (operator, values, unit, time, text, monitoring). The admin's edit is recorded as the item's origin.
     */
    public function updateItem(PlanDraftItemRequest $request, PlanDraft $planDraft, string $key, PlanDrafts $drafts): RedirectResponse
    {
        return $this->changing($planDraft, function () use ($request, $planDraft, $key, $drafts): void {
            $drafts->edit($planDraft, fn (PlanDraftBuilder $builder) => match ($builder->kindOf($key)) {
                'stage' => $builder->updateStage($key, $request->stageName(), $request->boolean('is_conditional')),
                'hazard' => $builder->updateHazard($key, ...$request->hazardData()),
                'limit' => $builder->updateLimit($key, $request->limitData()),
            });
        }, __('assistant.drafts.item_saved'), $key);
    }

    private function changing(PlanDraft $draft, callable $change, string $message, ?string $anchor = null): RedirectResponse
    {
        try {
            $change();
        } catch (DraftException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $url = route('admin.reference.plan-drafts.show', $draft).($anchor !== null ? '#item-'.explode(':', $anchor)[0] : '');

        return redirect()->to($url)->with('status', $message);
    }

    /**
     * Every pending suggestion of a draft.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function pendingKeys(array $data): array
    {
        $keys = [];

        foreach ($data['stages'] as $stage) {
            if ($stage['status'] === PlanDraftBuilder::SUGGESTED) {
                $keys[] = $stage['key'];
            }

            foreach ($stage['hazards'] as $hazard) {
                if ($hazard['status'] === PlanDraftBuilder::SUGGESTED) {
                    $keys[] = $hazard['key'];
                }

                if (($hazard['sl_status'] ?? null) === PlanDraftBuilder::SUGGESTED) {
                    $keys[] = $hazard['key'].':sl';
                }

                foreach ($hazard['limits'] as $limit) {
                    if ($limit['status'] === PlanDraftBuilder::SUGGESTED) {
                        $keys[] = $limit['key'];
                    }
                }
            }
        }

        return $keys;
    }
}
