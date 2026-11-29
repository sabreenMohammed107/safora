{{-- Branch products (11_ClientCenter.html, products): sector tabs, the sector's products to tick, and the branch's chosen products. --}}
@php
    $user = auth('client')->user();
    $canViewPlans = $user->can('haccp.plans.view');
    $canManage = $branch !== null && $user->can('products.manage');
    $total = $branchProducts->flatten()->count();
@endphp

<x-layouts.portal :title="__('products.title')">
    <section class="card p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h1 class="font-extrabold">{{ __('products.heading') }} @if ($branch)<span class="text-brand-deep">— {{ $branch->name }}</span>@endif</h1>
                <p class="text-[12px] text-ink/65 mt-0.5">{{ __('products.card_intro') }}</p>
            </div>
            @can('product_requests.create')
                <a href="{{ route('portal.product-requests.index') }}#new" class="px-3 py-2 rounded-lg border border-brand/40 text-brand-deep hover:bg-brand-soft text-[12px] font-bold"><i class="fa-solid fa-plus text-[10px]"></i> {{ __('products.request_new') }}</a>
            @endcan
        </div>

        @unless ($branch)
            <p class="mt-3 rounded-lg bg-teal-soft px-3 py-2 text-[12.5px] font-bold text-teal-deep"><i class="fa-solid fa-layer-group"></i> {{ __('products.all_notice') }}</p>
        @endunless

        @if ($sectors->isEmpty())
            <p class="mt-4 text-center text-ink/60 py-6">{{ __('products.no_sectors') }}</p>
        @else
            <nav class="mt-3 flex gap-1.5 overflow-x-auto pb-1" aria-label="{{ __('products.sectors') }}">
                @foreach ($sectors as $item)
                    @php
                        $active = $sector?->is($item);
                    @endphp
                    <a href="{{ route('portal.products.index', ['sector' => $item->key]) }}" @if ($active) aria-current="page" @endif
                       @class(['shrink-0 px-3 py-2 rounded-xl border text-[12.5px] font-bold transition', 'bg-ink text-white border-ink' => $active, 'border-black/10 hover:border-black/25' => ! $active])>
                        {{ $item->name }}
                        <span @class(['font-mono text-[10.5px] ms-1', 'text-white/60' => $active, 'text-ink/55' => ! $active])>{{ $sectorCounts[$item->id] ?? 0 }}/{{ $item->products_count }}</span>
                        @if (isset($sectorSources[$item->id]))
                            <span @class(['ms-1 px-1 rounded text-[9.5px]', 'bg-white/15' => $active, 'bg-teal-soft text-teal-deep' => ! $active])>{{ __('products.source.'.$sectorSources[$item->id]) }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="mt-4 grid grid-cols-1 lg:grid-cols-[1fr_300px] gap-4 items-start">
                <form method="POST" action="{{ route('portal.products.update') }}" x-data="{ dirty: false, q: @js($filters['q'] ?? '') }" @change="dirty = true">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="sector" value="{{ $sector?->key }}">
                    @foreach ($hiddenChosen as $productId)
                        <input type="hidden" name="products[]" value="{{ $productId }}">
                    @endforeach

                    <div class="flex flex-wrap items-center gap-2">
                        <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2 flex-1 min-w-[200px]">
                            <i class="fa-solid fa-magnifying-glass text-ink/50 text-xs"></i>
                            <input type="search" x-model="q" placeholder="{{ __('products.search_in', ['sector' => $sector?->name]) }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/45" aria-label="{{ __('common.search') }}">
                        </label>
                        @if ($canManage)
                            <button type="button" @click="$root.querySelectorAll('[data-product]').forEach(box => { if (box.closest('label').offsetParent) box.checked = true }); dirty = true" class="px-2.5 py-2 rounded-lg hover:bg-canvas text-[12px] font-bold text-ink/70">{{ __('products.select_all') }}</button>
                            <button type="button" @click="$root.querySelectorAll('[data-product]').forEach(box => { if (box.closest('label').offsetParent) box.checked = false }); dirty = true" class="px-2.5 py-2 rounded-lg hover:bg-canvas text-[12px] font-bold text-ink/70">{{ __('products.select_none') }}</button>
                        @endif
                    </div>

                    <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-[420px] overflow-y-auto pe-1">
                        @foreach ($products as $product)
                            @php
                                $search = mb_strtolower(implode(' ', [$product->code, ...array_values($product->getTranslations('name'))]));
                            @endphp
                            <label x-show="!q || @js($search).includes(q.toLowerCase())"
                                   @class(['flex items-center gap-2.5 rounded-lg border px-3 py-2 transition', 'cursor-pointer' => $canManage, 'border-black/10 hover:bg-canvas has-checked:border-emerald/40 has-checked:bg-emerald-soft/60'])>
                                <input type="checkbox" @if ($canManage) name="products[]" @endif value="{{ $product->id }}" data-product @checked($chosen->has($product->id)) @disabled(! $canManage) class="w-4 h-4 accent-emerald-600 shrink-0">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-[13px] font-bold truncate">{{ $product->getTranslation('name', 'ar', false) ?: $product->name }}</span>
                                    @if ($english = $product->getTranslation('name', 'en', false))
                                        <span class="block text-[11px] text-ink/60 truncate" dir="ltr" style="text-align: start">{{ $english }}</span>
                                    @endif
                                </span>
                                @if ($product->client_id)<span class="shrink-0 px-1.5 py-0.5 rounded text-[10px] font-bold bg-brand-soft text-brand-deep">{{ __('products.private') }}</span>@endif
                            </label>
                        @endforeach
                    </div>
                    @if ($products->isEmpty())
                        <p class="text-sm text-ink/60 py-6 text-center">{{ __('products.no_match') }}</p>
                    @endif

                    @if ($canManage && $products->isNotEmpty())
                        <div class="mt-3 flex items-center justify-end gap-3">
                            <span x-show="dirty" x-cloak class="text-[12px] text-amber-deep font-bold">{{ __('library.common.unsaved') }}</span>
                            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('products.save', ['branch' => $branch->name]) }}</button>
                        </div>
                    @endif
                </form>

                <aside class="rounded-xl border border-black/10 p-3 lg:sticky lg:top-4">
                    <p class="font-extrabold text-[14px]">{{ $branch ? __('products.branch_list') : __('products.all_list') }} <span class="font-mono text-[12px] text-ink/55">({{ $total }})</span></p>
                    @if ($total === 0)
                        <p class="text-[12px] text-ink/60 mt-2">{{ __('products.none_yet') }}</p>
                    @endif
                    <div class="mt-2 space-y-2 max-h-[420px] overflow-y-auto">
                        @foreach ($branchProducts as $sectorName => $items)
                            <div>
                                <p class="text-[11px] font-extrabold text-ink/60">{{ $sectorName ?: '—' }}</p>
                                <ul class="mt-1 space-y-0.5">
                                    @foreach ($items as $product)
                                        <li class="flex items-center justify-between gap-2 text-[12.5px] rounded-md bg-canvas px-2 py-1">
                                            <span class="truncate flex-1">{{ $product->name }}</span>
                                            @if ($canViewPlans)
                                                <a href="{{ route('portal.product-plans.show', $product->code) }}" class="text-ink/45 hover:text-brand-deep shrink-0" title="{{ __('products.open_plan', ['name' => $product->name]) }}" aria-label="{{ __('products.open_plan', ['name' => $product->name]) }}"><i class="fa-solid fa-diagram-project text-[11px]"></i></a>
                                            @endif
                                            @if ($canManage)
                                                <form method="POST" action="{{ route('portal.products.destroy', $product->code) }}" class="shrink-0">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-ink/45 hover:text-rose" aria-label="{{ __('products.remove', ['name' => $product->name]) }}"><i class="fa-solid fa-xmark text-[11px]"></i></button>
                                                </form>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </aside>
            </div>
        @endif
    </section>
</x-layouts.portal>
