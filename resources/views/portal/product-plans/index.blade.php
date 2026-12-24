@php
    use App\Services\Haccp\PlanSlice;

    $scope = $branch?->name ?? __('product_plans.all_branches');
    $stepTone = fn (PlanSlice $plan, string $stage): string => match ($plan->topClass($stage)) {
        'CCP' => 'bg-rose-soft text-rose-deep font-bold',
        'OPRP' => 'bg-amber-soft text-amber-deep font-bold',
        default => 'bg-canvas text-ink/75',
    };
@endphp

<x-layouts.portal :title="__('product_plans.title')">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest" dir="ltr">{{ __('product_plans.eyebrow') }}</p>
            <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-diagram-project text-brand-deep"></i> {{ __('product_plans.title') }}</h1>
            <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('product_plans.intro', ['branch' => $scope]) }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('portal.plan-controls.index') }}" class="btn-ghost"><i class="fa-solid fa-crosshairs"></i> {{ __('product_plans.plan_controls.title') }}</a>
            <span class="pill bg-emerald-soft text-emerald-deep px-3! py-1.5!"><i class="fa-solid fa-boxes-stacked text-[10px]"></i> {{ __($branch ? 'product_plans.count_branch' : 'product_plans.count_all') }} <span class="font-mono">{{ $total }}</span></span>
        </div>
    </div>

    <form method="GET" class="card p-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('common.search') }}" class="fld mt-0! w-full sm:w-64" aria-label="{{ __('common.search') }}">
        @if ($sectors->count() > 1)
            <nav class="flex flex-wrap gap-1.5" aria-label="{{ __('reference.fields.sector') }}">
                <a href="{{ route('portal.product-plans.index', array_filter(['q' => $filters['q'] ?? null])) }}" @class(['pill px-3! py-1.5!', 'bg-ink text-white' => blank($filters['sector'] ?? null), 'bg-canvas text-ink/70 hover:bg-black/5' => filled($filters['sector'] ?? null)])>{{ __('product_plans.all_sectors') }}</a>
                @foreach ($sectors as $sector)
                    <a href="{{ route('portal.product-plans.index', array_filter(['q' => $filters['q'] ?? null, 'sector' => $sector->key])) }}"
                       @class(['pill px-3! py-1.5!', 'bg-ink text-white' => ($filters['sector'] ?? null) === $sector->key, 'bg-canvas text-ink/70 hover:bg-black/5' => ($filters['sector'] ?? null) !== $sector->key])>{{ $sector->name }}</a>
                @endforeach
            </nav>
        @endif
        @if (filled($filters['sector'] ?? null))<input type="hidden" name="sector" value="{{ $filters['sector'] }}">@endif
        <button type="submit" class="btn-dark ms-auto">{{ __('common.search') }}</button>
    </form>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @foreach ($products as $product)
            @php
                $plan = $plans[$product->id];
                $summary = $plan->summary();
                $stages = $plan->stages();
                $copy = $copies->get($product->id);
                $points = collect($stages)->flatMap(fn (array $stage): array => collect($plan->hazards($stage['code']))
                    ->filter(fn (array $hazard): bool => in_array($hazard['cls'], ['CCP', 'OPRP'], true))
                    ->map(fn (array $hazard): array => ['cls' => $hazard['cls'], 'stage' => PlanSlice::text($stage['name']), 'hazard' => $hazard['hazard']])
                    ->all());
            @endphp
            <article class="card p-5" x-data="{ open: false }">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-mono text-[11px] font-bold text-brand-deep" dir="ltr">{{ $documents[$product->code] }} <span class="text-ink/40">· {{ $product->code }}</span></p>
                        <h2 class="text-[16px] font-extrabold"><a href="{{ route('portal.product-plans.show', $product->code) }}" class="hover:underline hover:text-brand-deep">{{ $product->name }}</a></h2>
                        @if (app()->getLocale() !== 'en' && $product->getTranslation('name', 'en', false))
                            <p class="text-[11.5px] text-ink/60" dir="ltr">{{ $product->getTranslation('name', 'en', false) }}</p>
                        @endif
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    @if ($product->sector)<span class="pill bg-teal-soft text-teal-deep">{{ $product->sector->name }}</span>@endif
                    <span class="pill bg-rose-soft text-rose-deep">{{ $summary['ccp'] }} CCP</span>
                    <span class="pill bg-amber-soft text-amber-deep">{{ $summary['oprp'] }} OPRP</span>
                    <span class="pill bg-canvas text-ink/70">{{ __('product_plans.steps', ['count' => $summary['stages']]) }}</span>
                    @if ($copy)
                        <span class="pill bg-brand-soft text-brand-deep"><i class="fa-solid fa-code-branch text-[9px]"></i> {{ __('product_plans.custom', ['branch' => $branch->name]) }}</span>
                        @if ($outdated->get($product->id))<span class="pill bg-amber-soft text-amber-deep"><i class="fa-solid fa-bell text-[9px]"></i> {{ __('product_plans.outdated_badge') }}</span>@endif
                    @endif
                </div>
                <a href="{{ route('portal.product-plans.show', $product->code) }}" class="mt-3 w-full flex flex-wrap items-center justify-center gap-1 px-3 py-2 rounded-lg bg-brand-soft text-brand-deep hover:bg-brand hover:text-ink text-[12.5px] font-extrabold transition">
                    <i class="fa-solid fa-diagram-project"></i> {{ __('product_plans.open') }} <span class="font-bold text-[11px]">{{ __('product_plans.open_hint') }}</span>
                </a>
                <a href="{{ route('portal.product-plans.document', $product->code) }}" class="mt-2 w-full flex flex-wrap items-center justify-center gap-1 px-3 py-2 rounded-lg bg-ink text-white hover:bg-ink-elev text-[12.5px] font-extrabold transition">
                    <i class="fa-solid fa-table-cells text-[11px]"></i> {{ __('product_plans.document.open') }} <span class="font-bold text-[11px] text-white/70">{{ __('product_plans.document.open_hint') }}</span>
                </a>
                <button type="button" @click="open = !open" :aria-expanded="open.toString()" class="mt-3 text-[12px] font-bold text-teal-deep">
                    <i class="fa-solid fa-chevron-down text-[9px] transition" :class="open && 'rotate-180'"></i>
                    <span x-text="open ? @js(__('product_plans.flow_hide')) : @js(__('product_plans.flow_toggle'))">{{ __('product_plans.flow_toggle') }}</span>
                </button>
                <div x-show="open" x-cloak class="mt-3 space-y-3">
                    <ol class="flex flex-wrap gap-1.5 text-[11.5px]">
                        @foreach ($stages as $stage)
                            <li class="flex items-center gap-1">
                                <span class="px-2 py-1 rounded-md {{ $stepTone($plan, $stage['code']) }}"><span class="font-mono text-[10px] opacity-60">{{ $stage['seq'] }}.</span> {{ PlanSlice::text($stage['name']) }}</span>
                                @unless ($loop->last)<i class="fa-solid fa-arrow-left ltr:rotate-180 text-[9px] text-ink/30"></i>@endunless
                            </li>
                        @endforeach
                    </ol>
                    @if ($points->isNotEmpty())
                        <ul class="space-y-1 text-[12.5px]">
                            @foreach ($points as $index => $point)
                                <li class="flex items-center gap-2">
                                    <span @class(['px-1.5 py-0.5 rounded text-[10.5px] font-bold font-mono', 'bg-rose-soft text-rose-deep' => $point['cls'] === 'CCP', 'bg-amber-soft text-amber-deep' => $point['cls'] === 'OPRP'])>{{ $point['cls'] }}</span>
                                    <span>{{ $point['stage'] }}</span>
                                    <span class="font-mono text-[10.5px] text-ink/45" dir="ltr">{{ $point['hazard'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="text-[11.5px] text-ink/55">{{ __('product_plans.pending_validation') }}</p>
                </div>
            </article>
        @endforeach
    </div>

    @if ($products->isEmpty())
        <div class="card border-dashed! p-10 text-center text-[13px] text-ink/65 space-y-2">
            <p>{{ $total > 0 ? __('product_plans.empty_search') : __('product_plans.empty_products') }}</p>
            @if ($total === 0)
                <a href="{{ route('portal.products.index') }}" class="font-bold text-brand-deep underline">{{ __('product_plans.choose_products') }}</a>
            @endif
        </div>
    @endif
</x-layouts.portal>
