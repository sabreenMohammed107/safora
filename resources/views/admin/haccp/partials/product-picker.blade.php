{{--
    Product switcher of the plan and trace documents: every SAFORA product, searchable and filterable by
    sector and storage type; a chip opens that product's document. Expects $picker (ProductPlanDocument::picker),
    $sectors, $storageTypes, $current (product code), $route (route name taking the product code), $title,
    and optional $edited (codes with a saved edit). Locked while the parent's `editMode` is on.
--}}
@php
    $edited ??= [];
@endphp

<div class="card p-4" x-data="{
        products: @js($picker), q: '', sector: '', storage: '', edited: @js($edited),
        get list() {
            const q = this.q.trim().toLowerCase();
            return this.products.filter(p => (!this.sector || String(p.sector) === this.sector) && (!this.storage || String(p.storage) === this.storage)
                && (!q || (p.code + ' ' + p.name + ' ' + p.en + ' ' + p.batch + ' ' + p.doc).toLowerCase().includes(q)));
        },
        url(code) { return @js(route($route, '__CODE__')).replace('__CODE__', encodeURIComponent(code)); },
     }" x-init="$nextTick(() => { const el = $el.querySelector('.prod-chip.active'), box = el && el.parentElement; if (box) box.scrollTop = el.offsetTop - box.offsetTop - 8; })">
    <div class="flex flex-wrap items-center gap-2 mb-3">
        <p class="text-xs font-extrabold text-ink/60">{{ $title }}</p>
        <span x-show="editMode" x-cloak class="text-[10px] font-bold text-amber-deep bg-amber-soft px-2 py-0.5 rounded-full"><i class="fa-solid fa-lock text-[9px]"></i> {{ __('plans.picker.locked') }}</span>
        @if ($edited !== [])
            <span class="text-[10px] font-bold text-teal-deep bg-teal-soft px-2 py-0.5 rounded-full"><i class="fa-solid fa-floppy-disk text-[9px]"></i> {{ trans_choice('trace.edited_count', count($edited), ['count' => count($edited)]) }}</span>
        @endif
        <span class="ms-auto font-mono text-[11px] text-teal-deep font-bold"
              x-text="list.length === products.length ? @js(__('plans.picker.count')).replace(':count', products.length) : @js(__('plans.picker.filtered')).replace(':shown', list.length).replace(':count', products.length)"></span>
    </div>
    <div :class="editMode && 'opacity-50 pointer-events-none select-none'">
        <div class="flex flex-wrap items-center gap-2 mb-3">
            <label class="relative flex-1 min-w-[220px]">
                <i class="fa-solid fa-magnifying-glass absolute top-1/2 -translate-y-1/2 start-3 text-ink/30 text-xs"></i>
                <input x-model="q" type="search" placeholder="{{ __('plans.picker.search') }}" class="w-full ps-8 pe-3 py-2 rounded-lg border border-black/10 bg-canvas text-xs outline-none focus:border-brand focus:bg-white">
            </label>
            <select x-model="sector" class="px-3 py-2 rounded-lg border border-black/10 bg-canvas text-xs font-semibold outline-none focus:border-brand" aria-label="{{ __('plans.picker.all_sectors') }}">
                <option value="">{{ __('plans.picker.all_sectors') }}</option>
                @foreach ($sectors as $sector)<option value="{{ $sector->id }}">{{ $sector->name }}</option>@endforeach
            </select>
            <select x-model="storage" class="px-3 py-2 rounded-lg border border-black/10 bg-canvas text-xs font-semibold outline-none focus:border-brand" aria-label="{{ __('plans.picker.all_storage') }}">
                <option value="">{{ __('plans.picker.all_storage') }}</option>
                @foreach ($storageTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach
            </select>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4 gap-2 max-h-[212px] overflow-y-auto pe-1 relative">
            <template x-for="p in list" :key="p.code">
                <a :href="url(p.code)" :class="p.code === @js($current) && 'active'" :aria-current="p.code === @js($current) ? 'page' : null"
                   class="prod-chip flex items-center gap-2.5 px-3 py-2 rounded-xl border border-black/10 bg-canvas text-start transition hover:border-brand/40">
                    <span class="w-8 h-8 rounded-lg bg-emerald-soft text-emerald flex items-center justify-center text-sm shrink-0"><i class="fa-solid" :class="p.icon"></i></span>
                    <span class="min-w-0 flex-1">
                        <span class="prod-code block font-mono text-[10px] font-bold text-teal-deep" x-text="p.doc"></span>
                        <span class="prod-name block text-xs font-semibold truncate" x-text="p.name"></span>
                    </span>
                    <i x-show="edited.includes(p.code)" class="fa-solid fa-circle text-[6px] text-amber shrink-0"></i>
                </a>
            </template>
            <p x-show="!list.length" class="col-span-full py-6 text-center text-xs text-ink/40">{{ __('plans.picker.empty') }}</p>
        </div>
    </div>
</div>
