<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProgramStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CriticalLimitRequest;
use App\Models\HaccpCriticalLimit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Critical limits library (Sprint 6, prototype 9_CriticalLimits.html): filter, add, edit, delete (soft —
 * control points keep showing the limit they were linked to).
 */
class HaccpCriticalLimitController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'sector' => ['nullable', 'string', 'max:64'],
            'class' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', Rule::enum(ProgramStatus::class)],
        ]);

        $limits = HaccpCriticalLimit::query()
            ->withCount('controlPoints')
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $query->where(fn ($inner) => $inner->where('code', 'like', $like)
                    ->orWhere('product->ar', 'like', $like)->orWhere('product->en', 'like', $like)
                    ->orWhere('step->ar', 'like', $like)->orWhere('step->en', 'like', $like));
            })
            ->when($filters['sector'] ?? null, fn ($query, string $sector) => $query->where('sector', $sector))
            ->when($filters['class'] ?? null, fn ($query, string $class) => $query->where('control_class', $class))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderBy('code')
            ->paginate(25)
            ->withQueryString();

        return view('admin.haccp.limits.index', [
            'limits' => $limits,
            'filters' => $filters,
            ...$this->choices(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new HaccpCriticalLimit(['code' => HaccpCriticalLimit::nextCode(), 'operator' => '<=', 'status' => ProgramStatus::Draft]));
    }

    public function store(CriticalLimitRequest $request): RedirectResponse
    {
        $limit = DB::transaction(function () use ($request): HaccpCriticalLimit {
            // Serialise code generation so two admins cannot get the same code.
            HaccpCriticalLimit::withTrashed()->lockForUpdate()->count();

            return HaccpCriticalLimit::create([...$request->limitData(), 'code' => HaccpCriticalLimit::nextCode()]);
        });

        return redirect()->route('admin.haccp.limits.edit', $limit)->with('status', __('library.limits.flash.created', ['code' => $limit->code]));
    }

    public function edit(HaccpCriticalLimit $limit): View
    {
        return $this->form($limit->loadCount('controlPoints'));
    }

    public function update(CriticalLimitRequest $request, HaccpCriticalLimit $limit): RedirectResponse
    {
        $limit->update($request->limitData());

        return redirect()->route('admin.haccp.limits.edit', $limit)->with('status', __('library.limits.flash.saved', ['code' => $limit->code]));
    }

    public function destroy(HaccpCriticalLimit $limit): RedirectResponse
    {
        $limit->delete();

        return redirect()->route('admin.haccp.limits.index')->with('status', __('library.limits.flash.deleted', ['code' => $limit->code]));
    }

    private function form(HaccpCriticalLimit $limit): View
    {
        return view('admin.haccp.limits.form', ['limit' => $limit, ...$this->choices()]);
    }

    /**
     * Sectors and control classes already in use, offered as suggestions.
     *
     * @return array{sectors: list<string>, classes: list<string>}
     */
    private function choices(): array
    {
        return [
            'sectors' => HaccpCriticalLimit::query()->distinct()->orderBy('sector')->pluck('sector')->all(),
            'classes' => HaccpCriticalLimit::query()->distinct()->orderBy('control_class')->pluck('control_class')->all(),
        ];
    }
}
