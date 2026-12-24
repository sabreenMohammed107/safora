{{-- HACCP plans (docs/html-assets/5_HACCPPlans.html): one product's HACCP plan as a 14-section document. --}}
@php
    use App\Services\Forms\FormText;
    use App\Services\Haccp\LibrarySchema;
    use App\Services\Haccp\RawMaterialLibrary;

    $docNo = collect($picker)->firstWhere('code', $product->code)['doc'] ?? '';
    $locale = app()->getLocale();
    $refTables = LibrarySchema::refTables();
    $cell = fn (array $row, string $key): string => FormText::in(is_array($row[$key] ?? null) ? $row[$key] : (string) ($row[$key] ?? ''), $locale);
    $sections = [
        'doc' => 'fa-file-shield', 'team' => 'fa-people-group', 'product' => 'fa-box-open', 'raw' => 'fa-wheat-awn', 'flow' => 'fa-diagram-project',
        'method' => 'fa-scale-balanced', 'hazards' => 'fa-biohazard', 'decision' => 'fa-code-branch', 'ccp' => 'fa-crosshairs', 'oprp' => 'fa-gears',
        'prp' => 'fa-list-check', 'monitor' => 'fa-clipboard-list', 'verify' => 'fa-stamp', 'deviation' => 'fa-triangle-exclamation',
    ];
    $config = [
        'plan' => $plan,
        'docNo' => $docNo,
        'hazards' => $generalHazards,
        'library' => $library,
        'sections' => array_keys($sections),
        'saveUrl' => route('admin.haccp.product-plans.update', $product->code),
        'materialUrl' => route('admin.haccp.product-plans.material', '__KEY__'),
        'suggestedUrl' => route('admin.haccp.product-plans.suggested', $product->code),
        'roles' => __('plans.raw.roles'),
        'allergens' => __('plans.allergens'),
        'items' => __('plans.product.items'),
        't' => [
            'rows' => __('plans.product.rows'),
            'errors' => __('plans.errors'),
            'cancelled' => __('plans.flash.cancelled'),
            'removeStage' => __('plans.flow.remove_confirm'),
            'restoreRaw' => __('plans.raw.restore_confirm'),
            'noNumber' => __('plans.flow.no_number'),
            'validated' => __('reference.limits.validated'),
        ],
    ];
@endphp

<x-layouts.admin :title="__('plans.title')" eyebrow="HACCP PLANS · ISO 22000:2018 / Amd 1:2024" :heading="__('plans.heading')" :intro="__('plans.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('plans.title') }}</span>
        <span class="font-mono text-[11px] text-ink/40">{{ $docNo }}</span>
    </x-slot:breadcrumbs>

    @include('admin.haccp.partials.document-styles')

    <div x-data="haccpPlanPage(@js($config))" class="space-y-5">
        {{-- Toolbar --}}
        <div class="flex flex-wrap items-center gap-2">
            <span class="pill bg-white border border-black/5 text-ink/60"><i class="fa-solid fa-file-lines text-teal"></i> {{ __('plans.count', ['count' => count($picker)]) }}</span>
            <div class="ms-auto flex flex-wrap items-center gap-2">
                <button type="button" x-show="!editMode" @click="startEdit()" class="btn-dark text-xs"><i class="fa-solid fa-pen"></i> {{ __('plans.edit') }}</button>
                <button type="button" x-show="editMode" x-cloak @click="cancelEdit()" class="btn-ghost text-xs"><i class="fa-solid fa-rotate-left"></i> {{ __('plans.cancel') }}</button>
                <button type="button" x-show="editMode" x-cloak @click="saveEdit()" :disabled="saving" class="px-4 py-2 rounded-lg bg-amber hover:bg-amber-deep text-white text-xs font-bold transition disabled:opacity-60"><i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-check'"></i> {{ __('plans.save') }}</button>
                <a href="{{ route('admin.reference.products.index') }}" x-show="!editMode" title="{{ __('plans.add_product_hint') }}" class="btn-primary text-xs"><i class="fa-solid fa-plus"></i> {{ __('plans.add_product') }}</a>
            </div>
        </div>

        @include('admin.haccp.partials.product-picker', ['current' => $product->code, 'route' => 'admin.haccp.product-plans.show', 'title' => __('plans.picker.title')])

        {{-- Active product header --}}
        <div class="card overflow-hidden">
            <div class="grid grid-cols-1 xl:grid-cols-3">
                <div class="xl:col-span-2 p-6 border-b xl:border-b-0 xl:border-e border-black/[0.06]">
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <span class="w-11 h-11 rounded-xl bg-emerald-soft text-emerald flex items-center justify-center text-lg"><i class="fa-solid {{ $plan['icon'] }}"></i></span>
                        <div>
                            <p class="font-mono text-[11px] text-teal-deep font-bold tracking-widest">{{ $docNo }} <span class="text-ink/30">· {{ $plan['id'] }}</span></p>
                            <h2 class="text-xl font-extrabold">{{ $plan['nameAr'] }}@if ($plan['nameEn']) · <span dir="ltr">{{ $plan['nameEn'] }}</span>@endif</h2>
                        </div>
                        <span class="ms-auto sm:ms-3 badge bg-amber-soft text-amber-deep">{{ __('plans.header.draft') }}</span>
                        <span class="badge bg-teal-soft text-teal-deep font-mono">Codex CXC 1-1969 · ISO 22000</span>
                        <a href="{{ route('admin.reference.products.show', $product) }}" class="badge bg-canvas text-ink/60 border border-black/10 hover:border-brand/50 hover:text-brand-deep"><i class="fa-solid fa-arrow-up-right-from-square text-[9px] me-1"></i> {{ __('plans.header.stages_link') }}</a>
                        <a href="{{ route('admin.haccp.product-trace.show', $product->code) }}" class="badge bg-canvas text-ink/60 border border-black/10 hover:border-brand/50 hover:text-brand-deep"><i class="fa-solid fa-route text-[9px] me-1"></i> {{ __('admin.nav.traceability') }}</a>
                    </div>
                    <p class="text-sm text-ink/60 leading-relaxed" x-text="plan.docStatus"></p>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <span class="badge bg-canvas text-ink/60 border border-black/10"><i class="fa-solid fa-sitemap text-[9px] me-1"></i> {{ $plan['sectorName'] ?: '—' }}</span>
                        <span class="badge bg-canvas text-ink/60 border border-black/10"><i class="fa-solid fa-warehouse text-[9px] me-1"></i> {{ $plan['storageName'] ?: '—' }}</span>
                        <span class="badge bg-canvas text-ink/60 border border-black/10 font-mono">BATCH {{ $plan['batch'] }}</span>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-5">
                        @foreach (['version' => 'version', 'issueDate' => 'issue_date', 'reviewCycle' => 'review_cycle', 'scope' => 'scope'] as $field => $label)
                            <div class="px-3 py-2.5 rounded-lg bg-canvas">
                                <p class="text-[10px] font-bold text-ink/40 mb-0.5">{{ __('plans.header.'.$label) }}</p>
                                <p @class(['text-sm font-bold', 'font-mono' => $field === 'issueDate']) x-text="plan.{{ $field }} || '—'"></p>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="p-6 flex flex-col justify-center gap-3">
                    @foreach ([['fa-biohazard text-rose', 'hazards', 'plan.hazards.length'], ['fa-crosshairs text-rose', 'ccp', 'ccpRows.length'], ['fa-gears text-amber', 'oprp', 'oprpRows.length'], ['fa-diagram-project text-teal', 'flow', 'plan.flow.length']] as [$icon, $label, $expression])
                        <div class="flex items-center justify-between px-3 py-2.5 rounded-lg bg-canvas">
                            <span class="text-xs font-semibold text-ink/60"><i class="fa-solid {{ $icon }} w-4"></i> {{ __('plans.header.'.$label) }}</span>
                            <span class="font-mono font-extrabold text-sm" x-text="{{ $expression }}"></span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        @include('partials.plan-document.sections', ['portal' => false])
    </div>

    @include('admin.haccp.product-plans.script')
</x-layouts.admin>
