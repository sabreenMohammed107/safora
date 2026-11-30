{{-- Branch products (11_ClientCenter.html, products): «كل قطاعاتي» + sector tabs, the products to tick, and the branch's chosen products. --}}
@php
    $user = auth('client')->user();
    $canViewPlans = $user->can('haccp.plans.view');
    $canManage = $branch !== null && $user->can('products.manage');
    $total = $branchProducts->flatten()->count();
    $canAddSectors = $canManage && $user->isOwner();
    $allMode = $sector === null;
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

        <div x-data="{ addOpen: {{ $errors->has('sectors') || $errors->has('sectors.*') ? 'true' : 'false' }} }">
            <nav class="mt-3 flex gap-1.5 overflow-x-auto pb-1" aria-label="{{ __('products.sectors') }}">
                @if ($sectors->isNotEmpty())
                    <a href="{{ route('portal.products.index') }}" @if ($allMode) aria-current="page" @endif
                       @class(['shrink-0 px-3 py-2 rounded-xl border text-[12.5px] font-bold transition', 'bg-ink text-white border-ink' => $allMode, 'border-black/10 hover:border-black/25' => ! $allMode])>
                        <i class="fa-solid fa-layer-group text-[11px] {{ $allMode ? 'text-brand' : 'text-ink/45' }}"></i>
                        {{ __('products.all_sectors') }}
                        <span @class(['font-mono text-[10.5px] ms-1', 'text-white/60' => $allMode, 'text-ink/55' => ! $allMode])>{{ $allCounts['chosen'] }}/{{ $allCounts['total'] }}</span>
                    </a>
                @endif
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
                @if ($canAddSectors)
                    <button type="button" @click="addOpen = true" class="shrink-0 px-3 py-2 rounded-xl border-2 border-dashed border-black/20 text-[12.5px] font-bold text-ink/70 hover:border-brand hover:text-brand-deep"><i class="fa-solid fa-plus text-[10px]"></i> {{ __('products.add_sector') }}</button>
                @endif
            </nav>

            @if ($canAddSectors && $sector && ($sectorSources[$sector->id] ?? null) === 'added')
                <form method="POST" action="{{ route('portal.sectors.destroy') }}" class="mt-2 text-[12px] text-ink/65" onsubmit="return confirm(@js(__('products.remove_sector_confirm', ['name' => $sector->name])))">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="sector" value="{{ $sector->key }}">
                    {{ __('products.added_by_you') }}
                    <button type="submit" class="font-bold text-rose-deep underline">{{ __('products.remove_sector') }}</button>
                </form>
            @endif

            @if ($canAddSectors)
                {{-- Add sectors (11_ClientCenter "إضافة قطاعات لحسابك"): instant, no approval. The search also matches the
                     sectors' product names through the catalogue search, and says which products matched. --}}
                <div x-show="addOpen" x-cloak class="fixed inset-0 z-[75] flex items-center justify-center p-4 bg-black/50" @keydown.escape.window="addOpen = false">
                    <form method="POST" action="{{ route('portal.sectors.store') }}" @click.outside="addOpen = false" x-data="sectorPicker(@js(route('portal.products.catalog')))"
                          class="bg-white rounded-2xl w-full max-w-2xl max-h-[90vh] flex flex-col">
                        @csrf
                        <div class="px-5 pt-5 pb-3 border-b border-black/5">
                            <p class="font-extrabold text-lg">{{ __('products.add_sectors_title') }}</p>
                            <p class="text-[12.5px] text-ink/65">{{ __('products.add_sectors_intro') }}</p>
                            @error('sectors')<p class="fld-error">{{ $message }}</p>@enderror
                            @error('sectors.*')<p class="fld-error">{{ $message }}</p>@enderror
                            @if ($addableSectors->isNotEmpty())
                                <x-search-input :placeholder="__('products.search_sectors')" class="mt-3" />
                                <p x-show="loading" x-cloak class="mt-1.5 text-[11.5px] text-ink/55"><i class="fa-solid fa-spinner fa-spin"></i> {{ __('products.searching') }}</p>
                            @endif
                        </div>
                        <div class="overflow-y-auto px-5 py-4">
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                @foreach ($addableSectors as $candidate)
                                    <label class="text-start rounded-xl border p-3 transition cursor-pointer" data-sector="{{ $candidate->key }}" data-search="{{ implode(' ', [$candidate->key, ...array_values($candidate->getTranslations('name'))]) }}"
                                           :style="hits[@js($candidate->key)] ? 'order: -1' : ''"
                                           :class="picked.includes(@js($candidate->key)) ? 'border-ink bg-ink text-white' : (hits[@js($candidate->key)] ? 'border-emerald/50 bg-emerald-soft/50 hover:border-emerald' : 'border-black/10 hover:border-black/25')">
                                        <input type="checkbox" name="sectors[]" value="{{ $candidate->key }}" x-model="picked" class="sr-only">
                                        <span class="text-[13px] font-bold flex items-center gap-1.5"><i class="fa-solid text-[11px]" :class="picked.includes(@js($candidate->key)) ? 'fa-square-check text-brand' : 'fa-square text-ink/25'"></i>{{ $candidate->name }}</span>
                                        <span class="block text-[11px]" :class="picked.includes(@js($candidate->key)) ? 'text-white/60' : 'text-ink/60'">{{ trans_choice('products.product_count', $candidate->products_count, ['count' => $candidate->products_count]) }}</span>
                                        <span x-show="hits[@js($candidate->key)]" x-cloak class="mt-1 block text-[11px] leading-snug font-bold"
                                              :class="picked.includes(@js($candidate->key)) ? 'text-brand' : 'text-emerald-deep'" x-text="matchText(@js($candidate->key))"></span>
                                    </label>
                                @endforeach
                            </div>
                            <x-search-empty />
                            @if ($addableSectors->isEmpty())
                                <p class="text-[13px] text-ink/65 text-center py-6">{{ __('products.all_sectors_added') }}</p>
                            @endif
                        </div>
                        <div class="px-5 py-3 border-t border-black/5 flex gap-2">
                            <button type="button" @click="addOpen = false" class="flex-1 py-2.5 rounded-lg border border-black/10 text-sm font-bold">{{ __('common.cancel') }}</button>
                            <button type="submit" :disabled="!picked.length" class="flex-1 py-2.5 rounded-lg bg-brand text-ink hover:bg-brand-deep hover:text-white text-sm font-bold disabled:opacity-40"
                                    x-text="picked.length ? @js(__('products.add_n_sectors')).replace(':count', picked.length) : @js(__('products.pick_sector'))">{{ __('products.pick_sector') }}</button>
                        </div>
                    </form>
                </div>

                @once
                    <script>
                        /**
                         * The add-sector dialog: a sector shows when the query is in its name, or when the catalogue search
                         * (portal.products.catalog) finds products of it; those sectors come first with «يطابق: …».
                         */
                        window.sectorPicker = (catalogUrl) => ({
                            picked: [],
                            q: '',
                            hits: {},
                            loading: false,
                            noMatch: false,
                            timer: null,
                            seq: 0,
                            matchLabel: @js(__('products.matches')),

                            init() {
                                this.$watch('q', () => { this.filter(); this.lookup(); });
                            },

                            filter() {
                                const needle = window.normalizeSearch(this.q);
                                let shown = 0;

                                this.$root.querySelectorAll('[data-sector]').forEach((card) => {
                                    card.searchText ??= window.normalizeSearch(card.dataset.search);
                                    const key = card.dataset.sector;
                                    const match = needle === '' || card.searchText.includes(needle) || key in this.hits || this.picked.includes(key);
                                    card.hidden = !match;
                                    shown += match ? 1 : 0;
                                });

                                this.noMatch = needle !== '' && shown === 0 && !this.loading;
                            },

                            lookup() {
                                clearTimeout(this.timer);
                                const query = this.q.trim();
                                const id = ++this.seq;

                                if (window.normalizeSearch(query).length < 2) {
                                    this.hits = {};
                                    this.loading = false;
                                    this.filter();
                                    return;
                                }

                                this.loading = true;
                                this.timer = setTimeout(async () => {
                                    let hits = {};

                                    try {
                                        const response = await fetch(catalogUrl + '?' + new URLSearchParams({ q: query, limit: 60 }), { headers: { Accept: 'application/json' } });
                                        const data = response.ok ? await response.json() : { results: [] };
                                        data.results.filter((item) => item.status === 'addable').forEach((item) => (hits[item.sector.key] ??= []).push(item.name));
                                    } catch (error) {
                                        hits = {};
                                    }

                                    if (id === this.seq) {
                                        this.hits = hits;
                                        this.loading = false;
                                        this.filter();
                                    }
                                }, 250);
                            },

                            matchText(key) {
                                const names = this.hits[key] ?? [];

                                return names.length ? this.matchLabel + ' ' + names.slice(0, 3).join('، ') + (names.length > 3 ? ' +' + (names.length - 3) : '') : '';
                            },
                        });
                    </script>
                @endonce
            @endif
        </div>

        @if ($sectors->isEmpty())
            <p class="mt-4 text-center text-ink/60 py-6">{{ __('products.no_sectors') }}</p>
        @else
            <div class="mt-4 grid grid-cols-1 lg:grid-cols-[1fr_300px] gap-4 items-start">
                <form method="POST" action="{{ route('portal.products.update') }}" x-data="{ dirty: false, ...listSearch(@js($filters['q'] ?? '')) }" @change="dirty = true">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="sector" value="{{ $sector?->key ?? \App\Http\Controllers\Portal\ProductController::ALL_SECTORS }}">
                    @foreach ($hiddenChosen as $productId)
                        <input type="hidden" name="products[]" value="{{ $productId }}">
                    @endforeach

                    <div class="flex flex-wrap items-center gap-2">
                        <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2 flex-1 min-w-[200px]">
                            <i class="fa-solid fa-magnifying-glass text-ink/50 text-xs"></i>
                            <input type="search" x-model="q" placeholder="{{ $allMode ? __('products.search_all') : __('products.search_in', ['sector' => $sector->name]) }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/45" aria-label="{{ __('common.search') }}">
                        </label>
                        @if ($canManage)
                            <button type="button" @click="$root.querySelectorAll('[data-product]').forEach(box => { if (box.closest('label').offsetParent) box.checked = true }); dirty = true" class="px-2.5 py-2 rounded-lg hover:bg-canvas text-[12px] font-bold text-ink/70">{{ __('products.select_all') }}</button>
                            <button type="button" @click="$root.querySelectorAll('[data-product]').forEach(box => { if (box.closest('label').offsetParent) box.checked = false }); dirty = true" class="px-2.5 py-2 rounded-lg hover:bg-canvas text-[12px] font-bold text-ink/70">{{ __('products.select_none') }}</button>
                        @endif
                    </div>

                    <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-[420px] overflow-y-auto pe-1">
                        @foreach ($products as $product)
                            @php
                                $search = implode(' ', [$product->code, ...array_values($product->getTranslations('name')), ...($allMode ? array_values($product->sector->getTranslations('name')) : [])]);
                            @endphp
                            <label data-search="{{ $search }}"
                                   @class(['flex items-center gap-2.5 rounded-lg border px-3 py-2 transition', 'cursor-pointer' => $canManage, 'border-black/10 hover:bg-canvas has-checked:border-emerald/40 has-checked:bg-emerald-soft/60'])>
                                <input type="checkbox" @if ($canManage) name="products[]" @endif value="{{ $product->id }}" data-product @checked($chosen->has($product->id)) @disabled(! $canManage) class="w-4 h-4 accent-emerald-600 shrink-0">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-[13px] font-bold truncate">{{ $product->getTranslation('name', 'ar', false) ?: $product->name }}</span>
                                    @if ($english = $product->getTranslation('name', 'en', false))
                                        <span class="block text-[11px] text-ink/60 truncate" dir="ltr" style="text-align: start">{{ $english }}</span>
                                    @endif
                                    @if ($allMode)
                                        <span class="mt-0.5 inline-block max-w-full truncate px-1.5 rounded bg-canvas border border-black/5 text-[10px] font-bold text-ink/60">{{ $product->sector->name }}</span>
                                    @endif
                                </span>
                                @if ($product->client_id)<span class="shrink-0 px-1.5 py-0.5 rounded text-[10px] font-bold bg-brand-soft text-brand-deep">{{ __('products.private') }}</span>@endif
                            </label>
                        @endforeach
                    </div>
                    <x-search-empty />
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

                <aside class="rounded-xl border border-black/10 p-3 lg:sticky lg:top-4" x-data="listSearch()">
                    <p class="font-extrabold text-[14px]">{{ $branch ? __('products.branch_list') : __('products.all_list') }} <span class="font-mono text-[12px] text-ink/55">({{ $total }})</span></p>
                    @if ($total === 0)
                        <p class="text-[12px] text-ink/60 mt-2">{{ __('products.none_yet') }}</p>
                    @elseif ($total > 1)
                        <x-search-input :placeholder="__('products.search_branch_list')" class="mt-2 py-1.5!" />
                    @endif
                    <div class="mt-2 space-y-2 max-h-[420px] overflow-y-auto pe-1">
                        @foreach ($branchProducts as $sectorName => $items)
                            <div data-search-group>
                                <p class="text-[11px] font-extrabold text-ink/60">{{ $sectorName ?: '—' }}</p>
                                <ul class="mt-1 space-y-0.5">
                                    @foreach ($items as $product)
                                        <li class="flex items-center justify-between gap-2 text-[12.5px] rounded-md bg-canvas px-2 py-1" data-search="{{ implode(' ', [$product->code, $sectorName, ...array_values($product->getTranslations('name'))]) }}">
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
                        <x-search-empty class="py-3" />
                    </div>
                </aside>
            </div>
        @endif
    </section>
</x-layouts.portal>
