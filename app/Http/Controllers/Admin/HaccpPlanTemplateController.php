<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProgramStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanTemplateRequest;
use App\Models\HaccpPlanRef;
use App\Models\HaccpPlanTemplate;
use App\Models\Sector;
use App\Services\Haccp\LibrarySchema;
use App\Services\Haccp\TableNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * HACCP plan templates (Sprint 6, prototype 5_HACCPPlans.html): one ready-made plan per product in
 * 13 sections — per-product sections on the template, shared sections (haccp_plan_refs) edited once
 * for all — plus a printable 13-section preview in either language.
 */
class HaccpPlanTemplateController extends Controller
{
    public function index(): View
    {
        return view('admin.haccp.plans.index', [
            'templates' => HaccpPlanTemplate::query()->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new HaccpPlanTemplate([
            'icon' => 'fa-box-open', 'version' => '01', 'status' => ProgramStatus::Draft,
            'product' => [], 'flow' => [], 'hazards' => [], 'ccps' => [], 'oprps' => [],
        ]));
    }

    public function store(PlanTemplateRequest $request): RedirectResponse
    {
        $template = HaccpPlanTemplate::create([...$request->templateData(), 'key' => $request->string('key')->value()]);

        return redirect()->route('admin.haccp.plans.edit', $template)->with('status', __('library.plans.flash.created', ['name' => $template->name]));
    }

    public function edit(HaccpPlanTemplate $template): View
    {
        return $this->form($template);
    }

    public function update(PlanTemplateRequest $request, HaccpPlanTemplate $template): RedirectResponse
    {
        $template->update($request->templateData());

        return redirect()->route('admin.haccp.plans.edit', $template)->with('status', __('library.plans.flash.saved', ['name' => $template->name]));
    }

    public function destroy(HaccpPlanTemplate $template): RedirectResponse
    {
        $template->delete();

        return redirect()->route('admin.haccp.plans.index')->with('status', __('library.plans.flash.deleted', ['name' => $template->name]));
    }

    /**
     * The full 13-section plan, printable, in the chosen language.
     */
    public function show(Request $request, HaccpPlanTemplate $template): View
    {
        $locale = $request->validate(['lang' => ['nullable', Rule::in(array_keys(config('safora.locales')))]])['lang'] ?? app()->getLocale();
        app()->setLocale($locale);

        return view('admin.haccp.plans.show', [
            'template' => $template,
            'refs' => HaccpPlanRef::query()->pluck('data', 'key')->all(),
            'locale' => $locale,
        ]);
    }

    public function editShared(): View
    {
        return view('admin.haccp.plans.shared', [
            'refs' => HaccpPlanRef::query()->pluck('data', 'key')->all(),
            'tables' => $this->sharedTables(),
        ]);
    }

    public function updateShared(Request $request, TableNormalizer $normalizer): RedirectResponse
    {
        $rows = [];

        foreach ($this->sharedTables() as $key => $columns) {
            $request->validate([$key => ['required', 'json', 'max:500000']]);

            try {
                $rows[$key] = $normalizer->normalize($columns, json_decode($request->string($key)->value(), true), $key);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages([$key => __('library.plans.sections.'.$key).': '.collect($exception->errors())->flatten()->first()]);
            }
        }

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $key => $data) {
                HaccpPlanRef::query()->updateOrCreate(['key' => $key], ['data' => $data]);
            }
        });

        return redirect()->route('admin.haccp.plans.shared')->with('status', __('library.plans.flash.shared_saved'));
    }

    private function form(HaccpPlanTemplate $template): View
    {
        return view('admin.haccp.plans.form', [
            'template' => $template,
            'tables' => LibrarySchema::planTables(),
            'sectors' => Sector::query()->where('active', true)->get()->sortBy(fn (Sector $sector): string => $sector->name)->values(),
        ]);
    }

    /**
     * Shared plan sections editable here (the hazard bank belongs to the CCP/OPRP library).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function sharedTables(): array
    {
        return collect(LibrarySchema::refTables())->except('hazards')->all();
    }
}
