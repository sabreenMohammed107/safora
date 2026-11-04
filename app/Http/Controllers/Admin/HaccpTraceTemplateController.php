<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ProgramStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TraceTemplateRequest;
use App\Models\HaccpTraceTemplate;
use App\Models\Sector;
use App\Services\Haccp\LibrarySchema;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Traceability & recall library (Sprint 6, prototype 6_TraceabilityRecall.html): products with sample
 * rows for each of the eleven tabs.
 */
class HaccpTraceTemplateController extends Controller
{
    public function index(): View
    {
        return view('admin.haccp.trace.index', [
            'templates' => HaccpTraceTemplate::query()->orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new HaccpTraceTemplate(['status' => ProgramStatus::Draft, 'sample_records' => []]));
    }

    public function store(TraceTemplateRequest $request): RedirectResponse
    {
        $template = HaccpTraceTemplate::create([...$request->templateData(), 'code' => $request->string('code')->value()]);

        return redirect()->route('admin.haccp.trace.edit', $template)->with('status', __('library.trace.flash.created', ['code' => $template->code]));
    }

    public function edit(HaccpTraceTemplate $trace): View
    {
        return $this->form($trace);
    }

    public function update(TraceTemplateRequest $request, HaccpTraceTemplate $trace): RedirectResponse
    {
        $trace->update($request->templateData());

        return redirect()->route('admin.haccp.trace.edit', $trace)->with('status', __('library.trace.flash.saved', ['code' => $trace->code]));
    }

    public function destroy(HaccpTraceTemplate $trace): RedirectResponse
    {
        $trace->delete();

        return redirect()->route('admin.haccp.trace.index')->with('status', __('library.trace.flash.deleted', ['code' => $trace->code]));
    }

    private function form(HaccpTraceTemplate $template): View
    {
        return view('admin.haccp.trace.form', [
            'template' => $template,
            'tabs' => LibrarySchema::traceTabs(),
            'sectors' => Sector::query()->where('active', true)->get()->sortBy(fn (Sector $sector): string => $sector->name)->values(),
        ]);
    }
}
