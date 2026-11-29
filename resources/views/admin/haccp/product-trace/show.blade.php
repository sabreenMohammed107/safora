{{-- Traceability & recall (docs/html-assets/6_TraceabilityRecall.html): one product's trace file, forms TR-F01 … TR-F11. --}}
@php
    $docNo = collect($picker)->firstWhere('code', $product->code)['doc'] ?? '';
    $config = [
        'trace' => $trace,
        'tabs' => $tabs,
        'saveUrl' => route('admin.haccp.product-trace.update', $product->code),
        't' => ['cancelled' => __('trace.flash.cancelled'), 'failed' => __('trace.flash.failed')],
    ];
@endphp

<x-layouts.admin :title="__('trace.title')" eyebrow="TRACEABILITY & RECALL · ISO 22000:2018" :heading="__('trace.heading')" :intro="__('trace.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('trace.title') }}</span>
        <span class="font-mono text-[11px] text-ink/40">{{ $docNo }}</span>
    </x-slot:breadcrumbs>

    @include('admin.haccp.partials.document-styles')

    <div x-data="productTracePage(@js($config))" class="space-y-5">
        <div class="flex flex-wrap items-center gap-2">
            <span class="pill bg-white border border-black/5 text-ink/60"><i class="fa-solid fa-boxes-stacked text-teal"></i> {{ __('trace.count', ['count' => count($picker)]) }}</span>
            <div class="ms-auto flex flex-wrap items-center gap-2">
                @if ($trace['edited'])
                    <form method="POST" action="{{ route('admin.haccp.product-trace.destroy', $product->code) }}" x-show="!editMode" onsubmit="return confirm(@js(__('trace.reset_confirm', ['name' => $trace['name']])))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" title="{{ __('trace.reset_hint') }}" class="btn-ghost text-xs"><i class="fa-solid fa-arrows-rotate"></i> {{ __('trace.reset') }}</button>
                    </form>
                @endif
                <button type="button" x-show="!editMode" @click="startEdit()" class="btn-dark text-xs"><i class="fa-solid fa-pen"></i> {{ __('trace.edit') }}</button>
                <button type="button" x-show="editMode" x-cloak @click="cancelEdit()" class="btn-ghost text-xs"><i class="fa-solid fa-rotate-left"></i> {{ __('trace.cancel') }}</button>
                <button type="button" x-show="editMode" x-cloak @click="saveEdit()" :disabled="saving" class="px-4 py-2 rounded-lg bg-amber hover:bg-amber-deep text-white text-xs font-bold transition disabled:opacity-60"><i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-check'"></i> {{ __('trace.save') }}</button>
                <a href="{{ route('admin.reference.products.index') }}" x-show="!editMode" class="btn-primary text-xs"><i class="fa-solid fa-plus"></i> {{ __('plans.add_product') }}</a>
            </div>
        </div>

        @include('admin.haccp.partials.product-picker', ['current' => $product->code, 'route' => 'admin.haccp.product-trace.show', 'title' => __('trace.picker'), 'edited' => $edited])

        {{-- Active product header --}}
        <div class="card overflow-hidden">
            <div class="grid grid-cols-1 xl:grid-cols-3">
                <div class="xl:col-span-2 p-6 border-b xl:border-b-0 xl:border-e border-black/[0.06]">
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <span class="w-11 h-11 rounded-xl bg-emerald-soft text-emerald flex items-center justify-center text-lg"><i class="fa-solid {{ $trace['icon'] }}"></i></span>
                        <div>
                            <p class="font-mono text-[11px] text-teal-deep font-bold tracking-widest">{{ $docNo }} <span class="text-ink/30">· {{ $trace['id'] }}</span></p>
                            <h2 class="text-xl font-extrabold">{{ $trace['name'] }}@if ($trace['nameEn']) · <span dir="ltr">{{ $trace['nameEn'] }}</span>@endif</h2>
                        </div>
                        <span class="ms-auto sm:ms-3 badge bg-teal-soft text-teal-deep">{{ $trace['category'] ?: __('trace.product') }}</span>
                        <span @class(['badge', 'bg-amber-soft text-amber-deep' => $trace['edited'], 'bg-canvas text-ink/55 border border-black/10' => ! $trace['edited']])>{{ $trace['edited'] ? __('trace.edited') : __('trace.from_template') }}</span>
                        <a href="{{ route('admin.haccp.product-plans.show', $product->code) }}" class="badge bg-canvas text-ink/60 border border-black/10 hover:border-brand/50 hover:text-brand-deep"><i class="fa-solid fa-arrow-up-right-from-square text-[9px] me-1"></i> {{ __('trace.plan_link') }}</a>
                        <a href="{{ route('admin.reference.products.show', $product) }}" class="badge bg-canvas text-ink/60 border border-black/10 hover:border-brand/50 hover:text-brand-deep"><i class="fa-solid fa-arrow-up-right-from-square text-[9px] me-1"></i> {{ __('trace.product_link') }}</a>
                    </div>
                    <p x-show="!editMode" class="text-sm text-ink/60 leading-relaxed" x-text="trace.notes || @js(__('trace.no_notes'))"></p>
                    <textarea x-show="editMode" x-cloak x-model="trace.notes" rows="2" maxlength="5000" placeholder="{{ __('trace.notes_placeholder') }}" class="w-full text-sm text-ink/70 leading-relaxed resize-none bg-white border border-black/10 rounded-md px-2.5 py-1.5 outline-none focus:border-amber"></textarea>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <span class="badge bg-canvas text-ink/60 border border-black/10"><i class="fa-solid fa-sitemap text-[9px] me-1"></i> {{ $trace['sectorName'] ?: '—' }}</span>
                        <span class="badge bg-canvas text-ink/60 border border-black/10"><i class="fa-solid fa-warehouse text-[9px] me-1"></i> {{ $trace['storageName'] ?: '—' }}</span>
                        <span class="badge bg-canvas text-ink/60 border border-black/10 font-mono">BATCH {{ $trace['batch'] }}</span>
                    </div>
                    <div class="mt-3 flex items-start gap-2 px-3 py-2.5 rounded-lg bg-rose-soft/60 border border-rose/10 text-[12.5px] text-rose-deep leading-relaxed">
                        <i class="fa-solid fa-triangle-exclamation mt-1 text-[11px]"></i>
                        <span><b>{{ __('trace.recall_example') }}</b> {{ $trace['recall'] ?: '—' }}</span>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-5">
                        <div class="px-3 py-2.5 rounded-lg bg-canvas">
                            <p class="text-[10px] font-bold text-ink/40 mb-0.5">{{ __('trace.stats.saved_at') }}</p>
                            <p class="text-sm font-bold font-mono">{{ $trace['savedAt'] ? \Illuminate\Support\Carbon::parse($trace['savedAt'])->translatedFormat('j M Y') : __('trace.stats.not_saved') }}</p>
                        </div>
                        <div class="px-3 py-2.5 rounded-lg bg-canvas">
                            <p class="text-[10px] font-bold text-ink/40 mb-0.5">{{ __('trace.stats.readiness') }}</p>
                            <p class="text-sm font-bold" :class="readiness() >= 80 ? 'text-emerald' : 'text-amber-deep'" x-text="readiness() + '%'"></p>
                        </div>
                        <div class="px-3 py-2.5 rounded-lg bg-canvas">
                            <p class="text-[10px] font-bold text-ink/40 mb-0.5">{{ __('trace.stats.open_capa') }}</p>
                            <p class="text-sm font-bold text-rose" x-text="trace.records.tr08.filter(r => r.status && r.status !== 'closed').length"></p>
                        </div>
                        <div class="px-3 py-2.5 rounded-lg bg-canvas">
                            <p class="text-[10px] font-bold text-ink/40 mb-0.5">{{ __('trace.stats.incidents') }}</p>
                            <p class="text-sm font-bold" x-text="trace.records.tr03.length"></p>
                        </div>
                    </div>
                </div>
                <div class="p-6 flex flex-col justify-center gap-3">
                    @foreach ([['fa-wheat-awn text-emerald', 'materials', 'trace.materials.length'], ['fa-diagram-project text-teal', 'supplier_batches', 'trace.records.tr01.length'], ['fa-truck-fast text-teal', 'distribution', 'trace.records.tr02.length'], ['fa-vial-circle-check text-amber', 'mock_recalls', 'trace.records.tr09.length'], ['fa-envelope text-rose', 'letters', 'trace.records.tr10.length']] as [$icon, $label, $expression])
                        <div class="flex items-center justify-between px-3 py-2.5 rounded-lg bg-canvas">
                            <span class="text-xs font-semibold text-ink/60"><i class="fa-solid {{ $icon }} w-4"></i> {{ __('trace.stats.'.$label) }}</span>
                            <span class="font-mono font-extrabold text-sm" x-text="{{ $expression }}"></span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        @include('partials.trace-file.body', ['planUrl' => route('admin.haccp.product-plans.show', $product->code).'#raw'])
    </div>

    @include('partials.trace-file.script')
</x-layouts.admin>
