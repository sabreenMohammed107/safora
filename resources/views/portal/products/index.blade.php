@php
    $canViewPlans = auth('client')->user()->can('haccp.plans.view');
@endphp

<x-layouts.portal :title="__('products.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">PRODUCTS</p>
            <h1 class="text-2xl font-extrabold mt-1">{{ __('products.title') }}</h1>
            <p class="text-sm text-ink/65 mt-1 max-w-2xl">
                {{ $branch ? __('products.intro', ['branch' => $branch->name]) : __('products.intro_all') }}
            </p>
        </div>
        @can('product_requests.create')
            <a href="{{ route('portal.product-requests.index') }}#new" class="btn-ghost"><i class="fa-solid fa-inbox"></i> {{ __('products.request_missing') }}</a>
        @endcan
    </div>

    @if ($sectors->isEmpty())
        <p class="card p-8 text-center text-ink/60">{{ __('products.no_sectors') }}</p>
    @else
        <div class="grid lg:grid-cols-[260px_1fr] gap-5 items-start">
            {{-- Allowed sectors --}}
            <nav class="card p-2 space-y-0.5" aria-label="{{ __('products.sectors') }}">
                <p class="px-3 pt-1 pb-2 text-[11px] font-bold text-ink/55">{{ __('products.sectors') }}</p>
                @foreach ($sectors as $item)
                    <a href="{{ route('portal.products.index', ['sector' => $item->key]) }}" @if ($sector?->is($item)) aria-current="page" @endif
                       @class(['flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-[13px]', 'bg-ink text-white' => $sector?->is($item), 'hover:bg-canvas' => ! $sector?->is($item)])>
                        <span class="truncate">{{ $item->name }}</span>
                        <span class="font-mono text-[11px] opacity-70 shrink-0">{{ $sectorCounts[$item->id] ?? 0 }}/{{ $item->products_count }}</span>
                    </a>
                @endforeach
            </nav>

            <section class="card">
                <header class="px-5 py-3 border-b border-black/5 flex flex-wrap items-center gap-3">
                    <h2 class="font-extrabold flex-1">{{ $sector?->name }}</h2>
                    <form method="GET" class="flex gap-2">
                        <input type="hidden" name="sector" value="{{ $sector?->key }}">
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! w-56" aria-label="{{ __('common.search') }}">
                    </form>
                </header>

                @if ($branch)
                    @php($canManage = auth('client')->user()->can('products.manage'))
                    <form method="POST" action="{{ route('portal.products.update') }}" x-data="{ dirty: false }" @change="dirty = true">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="sector" value="{{ $sector?->key }}">
                        {{-- Products hidden by the search stay chosen: they are re-posted as hidden inputs. --}}
                        @foreach ($hiddenChosen as $productId)
                            <input type="hidden" name="products[]" value="{{ $productId }}">
                        @endforeach
                        <ul class="grid sm:grid-cols-2 xl:grid-cols-3 gap-2 p-4">
                            @forelse ($products as $product)
                                <li>
                                    <label @class(['flex items-start gap-2.5 rounded-xl border px-3 py-2.5 text-[13px] h-full', 'cursor-pointer has-checked:bg-teal-soft has-checked:border-teal/40' => $canManage, 'border-black/10'])>
                                        <input type="checkbox" name="products[]" value="{{ $product->id }}" @checked($chosen->has($product->id)) @disabled(! $canManage) class="mt-0.5 accent-teal-deep">
                                        <span class="min-w-0">
                                            <span class="font-bold block">{{ $product->name }}</span>
                                            <span class="font-mono text-[10.5px] text-ink/50">{{ $product->code }}</span>
                                            @if ($product->client_id)<span class="pill bg-brand-soft text-brand-deep ms-1">{{ __('products.private') }}</span>@endif
                                            @if ($canViewPlans && $chosen->has($product->id))
                                                <a href="{{ route('portal.product-plans.show', $product->code) }}" class="ms-1 text-[11px] font-bold text-ink/45 hover:text-brand-deep" title="{{ __('products.open_plan', ['name' => $product->name]) }}">
                                                    <i class="fa-solid fa-diagram-project text-[10px]"></i> {{ __('products.plan') }}
                                                </a>
                                            @endif
                                        </span>
                                    </label>
                                </li>
                            @empty
                                <li class="sm:col-span-2 xl:col-span-3 py-8 text-center text-ink/55">{{ __('library.common.empty') }}</li>
                            @endforelse
                        </ul>
                        @if ($canManage && $products->isNotEmpty())
                            <div class="px-4 py-3 border-t border-black/5 flex items-center justify-end gap-3">
                                <span x-show="dirty" x-cloak class="text-[12px] text-amber-deep font-bold">{{ __('library.common.unsaved') }}</span>
                                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('products.save', ['branch' => $branch->name]) }}</button>
                            </div>
                        @endif
                    </form>
                @else
                    {{-- All branches: union, read-only, with the branches that chose each product --}}
                    <ul class="divide-y divide-black/5">
                        @forelse ($products->filter(fn ($product) => $chosen->has($product->id)) as $product)
                            <li class="px-5 py-2.5 flex flex-wrap items-center gap-3 text-[13px]">
                                <span class="font-mono text-[11px] text-ink/50 w-20">{{ $product->code }}</span>
                                <span class="font-bold flex-1 min-w-0">{{ $product->name }}</span>
                                @if ($canViewPlans)
                                    <a href="{{ route('portal.product-plans.show', $product->code) }}" class="text-ink/45 hover:text-brand-deep" title="{{ __('products.open_plan', ['name' => $product->name]) }}" aria-label="{{ __('products.open_plan', ['name' => $product->name]) }}"><i class="fa-solid fa-diagram-project text-[12px]"></i></a>
                                @endif
                                <span class="flex flex-wrap gap-1">
                                    @foreach ($chosen[$product->id] as $branchId)
                                        <span class="pill bg-canvas text-ink/70">{{ $branches[$branchId]?->name }}</span>
                                    @endforeach
                                </span>
                            </li>
                        @empty
                            <li class="px-5 py-8 text-center text-ink/55">{{ __('products.none_chosen') }}</li>
                        @endforelse
                    </ul>
                    <p class="px-5 py-3 border-t border-black/5 text-[12px] text-ink/60"><i class="fa-solid fa-circle-info"></i> {{ __('products.choose_branch') }}</p>
                @endif
            </section>
        </div>
    @endif
</x-layouts.portal>
