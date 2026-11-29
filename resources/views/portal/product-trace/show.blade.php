{{-- One product's trace & recall file in a branch (forms TR-F01 … TR-F11): SAFORA's file until the branch saves its own copy. --}}
@php
    $config = [
        'trace' => $trace,
        'tabs' => $tabs,
        'saveUrl' => route('portal.product-trace.update', $product->code),
        't' => ['cancelled' => __('trace.flash.cancelled'), 'failed' => __('trace.flash.failed')],
    ];
    $planUrl = auth('client')->user()->can('haccp.plans.view') ? route('portal.product-plans.show', $product->code) : null;
@endphp

<x-layouts.portal :title="$trace['name'].' · '.__('trace.portal.title')">
    @include('admin.haccp.partials.document-styles')

    <div class="flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ route('portal.product-trace.index') }}" class="text-ink/60 hover:text-ink"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[11px]"></i> {{ __('trace.portal.back') }}</a>
    </div>

    <div x-data="productTracePage(@js($config))" class="space-y-5">
        <div class="card p-5 lg:p-6">
            <div class="flex flex-wrap items-start gap-3">
                <span class="w-11 h-11 rounded-xl bg-emerald-soft text-emerald flex items-center justify-center text-lg"><i class="fa-solid {{ $trace['icon'] }}"></i></span>
                <div class="min-w-0">
                    <p class="font-mono text-[11px] text-teal-deep font-bold tracking-widest" dir="ltr">TR-{{ $product->code }} <span class="text-ink/30">· BATCH {{ $trace['batch'] }}</span></p>
                    <h1 class="text-xl font-extrabold">{{ $trace['name'] }}@if ($trace['nameEn'] && app()->getLocale() !== 'en') · <span dir="ltr">{{ $trace['nameEn'] }}</span>@endif</h1>
                </div>
                <div class="ms-auto flex flex-wrap items-center gap-2">
                    @if ($canEdit)
                        <form method="POST" action="{{ route('portal.product-trace.destroy', $product->code) }}" x-show="!editMode && trace.branchCopy" @unless ($copy) x-cloak @endunless onsubmit="return confirm(@js(__('trace.portal.restore_confirm', ['name' => $trace['name']])))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-ghost text-xs"><i class="fa-solid fa-arrows-rotate"></i> {{ __('trace.portal.restore') }}</button>
                        </form>
                        <button type="button" x-show="!editMode" @click="startEdit()" class="btn-dark text-xs"><i class="fa-solid fa-pen"></i> {{ __('trace.edit') }}</button>
                        <button type="button" x-show="editMode" x-cloak @click="cancelEdit()" class="btn-ghost text-xs"><i class="fa-solid fa-rotate-left"></i> {{ __('trace.cancel') }}</button>
                        <button type="button" x-show="editMode" x-cloak @click="saveEdit()" :disabled="saving" class="px-4 py-2 rounded-lg bg-amber hover:bg-amber-deep text-white text-xs font-bold transition disabled:opacity-60"><i class="fa-solid" :class="saving ? 'fa-spinner fa-spin' : 'fa-check'"></i> {{ __('trace.save') }}</button>
                    @endif
                </div>
            </div>

            <div class="flex flex-wrap gap-2 mt-3">
                @if ($branch)
                    <span x-show="trace.branchCopy" @unless ($copy) x-cloak @endunless class="badge bg-brand-soft text-brand-deep">{{ __('trace.portal.copy_by', ['branch' => $branch->name, 'name' => $copy?->editor?->name ?? auth('client')->user()->name]) }}</span>
                @endif
                <span x-show="!trace.branchCopy" @if ($copy) x-cloak @endif class="badge bg-canvas text-ink/55 border border-black/10">{{ __('trace.portal.from_safora') }}</span>
                <span class="badge bg-canvas text-ink/60 border border-black/10"><i class="fa-solid fa-sitemap text-[9px] me-1"></i> {{ $trace['sectorName'] ?: '—' }}</span>
                <span class="badge bg-canvas text-ink/60 border border-black/10"><i class="fa-solid fa-warehouse text-[9px] me-1"></i> {{ $trace['storageName'] ?: '—' }}</span>
                @if ($planUrl)
                    <a href="{{ $planUrl }}" class="badge bg-canvas text-ink/60 border border-black/10 hover:border-brand/50 hover:text-brand-deep"><i class="fa-solid fa-arrow-up-right-from-square text-[9px] me-1"></i> {{ __('trace.plan_link') }}</a>
                @endif
            </div>

            <p x-show="!editMode" class="mt-3 text-sm text-ink/60 leading-relaxed" x-text="trace.notes || @js(__('trace.no_notes'))"></p>
            <textarea x-show="editMode" x-cloak x-model="trace.notes" rows="2" maxlength="5000" placeholder="{{ __('trace.notes_placeholder') }}" class="mt-3 w-full text-sm text-ink/70 leading-relaxed resize-none bg-white border border-black/10 rounded-md px-2.5 py-1.5 outline-none focus:border-amber"></textarea>

            @if ($trace['recall'])
                <div class="mt-3 flex items-start gap-2 px-3 py-2.5 rounded-lg bg-rose-soft/60 border border-rose/10 text-[12.5px] text-rose-deep leading-relaxed">
                    <i class="fa-solid fa-triangle-exclamation mt-1 text-[11px]"></i>
                    <span><b>{{ __('trace.recall_example') }}</b> {{ $trace['recall'] }}</span>
                </div>
            @endif

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-4">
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
                <div class="px-3 py-2.5 rounded-lg bg-canvas">
                    <p class="text-[10px] font-bold text-ink/40 mb-0.5">{{ __('trace.stats.mock_recalls') }}</p>
                    <p class="text-sm font-bold" x-text="trace.records.tr09.length"></p>
                </div>
            </div>

            @if ($canEdit)
                <p class="mt-3 text-[11.5px] text-ink/50"><i class="fa-solid fa-code-branch text-[10px]"></i> {{ __('trace.portal.copy_note', ['branch' => $branch->name]) }}</p>
            @else
                <p class="mt-3 text-[12px] font-semibold text-amber-deep"><i class="fa-solid fa-eye text-[10px]"></i> {{ __('trace.portal.read_only') }}</p>
            @endif
        </div>

        @include('partials.trace-file.body', ['planUrl' => $planUrl])
    </div>

    @include('partials.trace-file.script')
</x-layouts.portal>
