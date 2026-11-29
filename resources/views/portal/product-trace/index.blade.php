{{-- Traceability & recall (11_ClientCenter "التتبع والاستدعاء"): a trace file per branch product. --}}
@php($scope = $branch?->name ?? __('trace.portal.all_branches'))

<x-layouts.portal :title="__('trace.portal.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest" dir="ltr">{{ __('trace.portal.eyebrow') }}</p>
            <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-route text-brand-deep"></i> {{ __('trace.portal.title') }}</h1>
            <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('trace.portal.intro', ['branch' => $scope]) }}</p>
        </div>
        <span class="pill bg-emerald-soft text-emerald-deep px-3! py-1.5!"><i class="fa-solid fa-boxes-stacked text-[10px]"></i> {{ trans_choice('trace.portal.count', $total, ['count' => $total]) }}</span>
    </div>

    <form method="GET" class="card p-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! w-full sm:w-64" aria-label="{{ __('common.search') }}">
        @if ($sectors->count() > 1)
            <nav class="flex flex-wrap gap-1.5" aria-label="{{ __('reference.fields.sector') }}">
                <a href="{{ route('portal.product-trace.index', array_filter(['q' => $filters['q'] ?? null])) }}" @class(['pill px-3! py-1.5!', 'bg-ink text-white' => blank($filters['sector'] ?? null), 'bg-canvas text-ink/70 hover:bg-black/5' => filled($filters['sector'] ?? null)])>{{ __('trace.portal.all_sectors') }}</a>
                @foreach ($sectors as $sector)
                    <a href="{{ route('portal.product-trace.index', array_filter(['q' => $filters['q'] ?? null, 'sector' => $sector->key])) }}"
                       @class(['pill px-3! py-1.5!', 'bg-ink text-white' => ($filters['sector'] ?? null) === $sector->key, 'bg-canvas text-ink/70 hover:bg-black/5' => ($filters['sector'] ?? null) !== $sector->key])>{{ $sector->name }}</a>
                @endforeach
            </nav>
        @endif
        @if (filled($filters['sector'] ?? null))<input type="hidden" name="sector" value="{{ $filters['sector'] }}">@endif
        <button type="submit" class="btn-dark ms-auto">{{ __('common.search') }}</button>
    </form>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach ($products as $product)
            <article class="card p-4 flex flex-col" x-data="{ open: false }">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-mono text-[11px] font-bold text-brand-deep" dir="ltr">TR-{{ $product->code }} @if ($product->batch_code)<span class="text-ink/40">· {{ $product->batch_code }}</span>@endif</p>
                        <h2 class="text-[15px] font-extrabold"><a href="{{ route('portal.product-trace.show', $product->code) }}" class="hover:underline hover:text-brand-deep">{{ $product->name }}</a></h2>
                        <div class="mt-1 flex flex-wrap gap-1">
                            @if ($product->sector)<span class="inline-block px-2 py-0.5 rounded-md bg-teal-soft text-teal-deep text-[11px] font-bold">{{ $product->sector->name }}</span>@endif
                            @if ($copies->has($product->id))<span class="inline-block px-2 py-0.5 rounded-md bg-brand-soft text-brand-deep text-[11px] font-bold"><i class="fa-solid fa-code-branch text-[9px]"></i> {{ __('trace.portal.custom', ['branch' => $branch->name]) }}</span>@endif
                        </div>
                    </div>
                    <a href="{{ route('portal.product-trace.show', $product->code) }}" class="shrink-0 px-3 py-1.5 rounded-lg bg-ink text-white hover:bg-ink-elev text-[12px] font-bold"><i class="fa-solid fa-table-cells text-[10px]"></i> {{ __('trace.portal.records') }}</a>
                </div>
                <button type="button" @click="open = !open" :aria-expanded="open.toString()" class="mt-3 text-start text-[12px] font-bold text-teal-deep">
                    <i class="fa-solid fa-chevron-down text-[9px] transition" :class="open && 'rotate-180'"></i> {{ __('trace.portal.forms_count', ['count' => $forms->count()]) }}
                </button>
                <ul x-show="open" x-cloak class="mt-2 space-y-1 text-[12px]">
                    @foreach ($forms as $form)
                        <li class="flex items-center gap-2 rounded-md bg-canvas px-2 py-1.5"><span class="font-mono text-[10.5px] text-ink/55 w-[52px]" dir="ltr">{{ $form['code'] }}</span><span>{{ $form['label'] }}</span></li>
                    @endforeach
                </ul>
            </article>
        @endforeach
    </div>

    @if ($products->isEmpty())
        <div class="card border-dashed! p-10 text-center text-[13px] text-ink/65 space-y-2">
            <p>{{ $total > 0 ? __('trace.portal.empty_search') : __('trace.portal.empty_products') }}</p>
            @if ($total === 0)
                <a href="{{ route('portal.products.index') }}" class="font-bold text-brand-deep underline">{{ __('trace.portal.choose_products') }}</a>
            @endif
        </div>
    @endif
</x-layouts.portal>
