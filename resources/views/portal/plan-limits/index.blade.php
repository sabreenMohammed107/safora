{{-- Critical limits & temperature (11_ClientCenter.html, limits): sector panel, filters, limit cards per product. --}}
@php
    use App\Enums\StageHazardClass;
    use App\Services\Haccp\PlanSlice;

    $scope = $branch?->name ?? __('product_plans.all_branches');
    $link = fn (array $changes): string => route('portal.plan-limits.index', array_filter(array_merge($filters, $changes), fn ($value): bool => $value !== null && $value !== '' && $value !== false));
    $chip = fn (bool $active, string $on = 'bg-ink text-white border-ink'): string => 'px-3 py-1.5 rounded-full text-[11px] font-bold border transition '.($active ? $on : 'border-black/10 text-ink/60 hover:border-black/20');
@endphp

<x-layouts.portal :title="__('product_plans.plan_limits.title')">
    <div>
        <p class="font-mono text-[11px] text-teal font-semibold tracking-widest" dir="ltr">CRITICAL LIMITS · {{ $scope }} · {{ $productCount }} PRODUCTS</p>
        <h1 class="text-xl font-extrabold mt-1">{{ __('product_plans.plan_limits.title') }}</h1>
        <p class="text-[12.5px] text-ink/65 mt-0.5 max-w-3xl">{{ __('product_plans.plan_limits.lead', ['branch' => $scope, 'count' => $productCount]) }}@if ($canEdit) {{ __('product_plans.plan_limits.lead_edit') }}@endif</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="card px-4 py-3"><p class="text-[11px] font-bold text-ink/55">{{ __('product_plans.plan_limits.shown') }}</p><p class="font-mono text-2xl font-bold mt-0.5">{{ $stats['shown'] }}</p></div>
        <div class="card px-4 py-3"><p class="text-[11px] font-bold text-ink/55">{{ __('product_plans.plan_limits.ccp') }}</p><p class="font-mono text-2xl font-bold mt-0.5 text-rose">{{ $stats['ccp'] }}</p></div>
        <div class="card px-4 py-3"><p class="text-[11px] font-bold text-ink/55">{{ __('product_plans.plan_limits.temperature') }}</p><p class="font-mono text-2xl font-bold mt-0.5 text-amber">{{ $stats['temperature'] }}</p></div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[230px_1fr] gap-5 items-start">
        <nav class="card p-3 space-y-1 xl:sticky xl:top-4" aria-label="{{ __('reference.fields.sector') }}" x-data="listSearch()">
            <div class="flex items-center justify-between gap-2 px-1 pb-1">
                <p class="text-xs font-extrabold text-ink/60">{{ __('product_plans.plan_limits.sector_summary', ['sectors' => $sectors->count(), 'count' => $sectorTotal['count']]) }}</p>
                <span class="shrink-0 text-[10px] font-bold text-amber"><i class="fa-solid fa-temperature-half"></i> {{ __('product_plans.plan_limits.temp_short') }}</span>
            </div>
            @if ($sectors->count() > 1)
                <x-search-input :placeholder="__('product_plans.plan_limits.sector_search')" class="mb-1" />
            @endif
            @foreach ([['key' => null, 'name' => __('product_plans.all_sectors'), 'count' => $sectorTotal['count'], 'temperature' => $sectorTotal['temperature']], ...$sectors] as $sector)
                @php
                    $active = ($filters['sector'] ?? null) === $sector['key'];
                @endphp
                <a href="{{ $link(['sector' => $sector['key']]) }}" @if ($sector['key']) data-search="{{ $sector['name'] }} {{ $sector['key'] }}" @endif @if ($active) aria-current="page" @endif
                   @class(['w-full flex items-start justify-between gap-2 p-2.5 rounded-xl border transition', 'bg-ink text-white border-ink' => $active, 'border-transparent hover:border-black/10' => ! $active])>
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-bold leading-snug whitespace-normal break-words">{{ $sector['name'] }}</span>
                        @if ($sector['key'])<span @class(['block font-mono text-[10px] mt-0.5', 'text-white/50' => $active, 'text-ink/40' => ! $active]) dir="ltr" style="text-align: start">{{ $sector['key'] }}</span>@endif
                    </span>
                    <span class="shrink-0 flex items-center gap-2 font-mono text-[11px] pt-px">
                        @if ($sector['temperature'] > 0)<span class="text-amber font-bold whitespace-nowrap"><i class="fa-solid fa-temperature-half text-[9px]"></i> {{ $sector['temperature'] }}</span>@endif
                        <span @class(['whitespace-nowrap', 'text-white/60' => $active, 'text-ink/45' => ! $active])>{{ $sector['count'] }}</span>
                    </span>
                </a>
            @endforeach
            <x-search-empty class="py-3" />
        </nav>

        <div class="space-y-4 min-w-0">
            <div class="card p-3 flex flex-wrap items-center gap-2">
                <form method="GET" class="w-full sm:w-72">
                    @foreach (array_filter($filters, fn ($value, $key) => $key !== 'q' && $value, ARRAY_FILTER_USE_BOTH) as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2">
                        <i class="fa-solid fa-magnifying-glass text-ink/40 text-xs"></i>
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('product_plans.plan_limits.search') }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/40" aria-label="{{ __('common.search') }}">
                    </label>
                </form>
                <a href="{{ $link(['class' => null]) }}" class="{{ $chip(blank($filters['class'] ?? null)) }}">{{ __('product_plans.plan_controls.all') }}</a>
                <a href="{{ $link(['class' => 'CCP']) }}" class="{{ $chip(($filters['class'] ?? null) === 'CCP') }}">CCP</a>
                <a href="{{ $link(['class' => 'OPRP']) }}" class="{{ $chip(($filters['class'] ?? null) === 'OPRP') }}">OPRP</a>
                <a href="{{ $link(['temperature' => ($filters['temperature'] ?? false) ? null : 1]) }}" class="{{ $chip((bool) ($filters['temperature'] ?? false), 'bg-amber-soft text-amber-deep border-amber/40') }}"><i class="fa-solid fa-temperature-half"></i> {{ __('product_plans.plan_limits.temperature_only') }}</a>
                <a href="{{ $link(['blank' => ($filters['blank'] ?? false) ? null : 1]) }}" class="{{ $chip((bool) ($filters['blank'] ?? false), 'bg-teal-soft text-teal-deep border-teal/40') }}"><i class="fa-regular fa-square-minus"></i> {{ __('product_plans.plan_limits.blank') }} <span class="font-mono">{{ $blankCount }}</span></a>
            </div>

            @if ($groups->isEmpty())
                <div class="card border-dashed! p-10 text-center">
                    <i class="fa-solid fa-layer-group text-2xl text-ink/20"></i>
                    <p class="font-bold mt-3">{{ $productCount ? __('product_plans.plan_limits.empty') : __('product_plans.plan_limits.no_products') }}</p>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        @if ($productCount)
                            <a href="{{ route('portal.plan-limits.index') }}" class="px-4 py-2 rounded-lg bg-canvas border border-black/10 text-xs font-bold hover:bg-white">{{ __('product_plans.plan_limits.clear') }}</a>
                            @if (! ($filters['blank'] ?? false) && $blankCount > 0)
                                <a href="{{ $link(['blank' => 1]) }}" class="px-4 py-2 rounded-lg bg-canvas border border-black/10 text-xs font-bold hover:bg-white">{{ __('product_plans.plan_limits.show_blank') }}</a>
                            @endif
                        @else
                            <a href="{{ route('portal.products.index') }}" class="px-4 py-2 rounded-lg bg-brand text-ink text-xs font-bold">{{ __('product_plans.choose_products') }}</a>
                        @endif
                    </div>
                </div>
            @endif

            @foreach ($groups as $code => $items)
                @php
                    $product = $items->first()['product'];
                    $stages = $items->groupBy(fn (array $row): string => $row['stage']['code']);
                @endphp
                <section class="card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                        <div class="min-w-0">
                            <h2 class="text-lg font-extrabold">{{ $product->name }}</h2>
                            <p class="text-xs text-ink/50 mt-0.5"><span class="font-mono font-bold text-ink/60" dir="ltr">{{ $code }}</span>@if (app()->getLocale() !== 'en' && $product->getTranslation('name', 'en', false)) · <span class="font-mono" dir="ltr">{{ $product->getTranslation('name', 'en', false) }}</span>@endif @if (blank($filters['sector'] ?? null) && $product->sector) — {{ $product->sector->name }}@endif</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-1 rounded-full bg-canvas text-[11px] font-bold text-ink/60">{{ __('product_plans.plan_limits.product_counts', ['limits' => $items->count(), 'stages' => $stages->count()]) }}</span>
                            <a href="{{ route('portal.product-plans.show', $code) }}" class="px-3 py-1.5 rounded-lg border border-black/10 text-ink/60 hover:bg-canvas text-[11px] font-bold transition"><i class="fa-regular fa-file-lines"></i> {{ __('product_plans.plan_limits.product_plan') }}</a>
                        </div>
                    </div>

                    <div class="space-y-4">
                        @foreach ($stages as $stageCode => $stageRows)
                            @php
                                $stage = $stageRows->first()['stage'];
                                $stageName = PlanSlice::text($stage['name']);
                                $stageClasses = $stageRows->pluck('cls')->filter()->unique()->sortBy(fn (string $class): int|false => array_search($class, ['CCP', 'OPRP', 'PRP'], true))->values();
                                $hasTemperature = $stageRows->contains(fn (array $row): bool => $row['limit']['unit'] === '°C');
                                $hazardCount = $stageRows->pluck('hazardCode')->unique()->count();
                            @endphp
                            <div id="limits-{{ $stageCode }}" class="rounded-2xl border border-black/10 bg-canvas/50">
                                <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-black/5">
                                    <div class="min-w-0 flex items-center gap-2.5">
                                        <span class="w-8 h-8 shrink-0 rounded-lg bg-white border border-black/10 flex items-center justify-center font-mono text-[11px] font-bold text-ink/60">{{ $stage['seq'] }}</span>
                                        <div class="min-w-0">
                                            <h3 class="text-[14px] font-extrabold leading-snug"><span class="font-mono text-ink/55" dir="ltr">{{ $stageCode }}</span> · {{ $stageName }}@if ($hasTemperature) · <span class="text-amber"><i class="fa-solid fa-temperature-half text-[11px]"></i> {{ __('product_plans.plan_limits.temp_short') }}</span>@endif</h3>
                                            <p class="text-[11px] text-ink/55 mt-0.5">{{ __('product_plans.plan_limits.stage_counts', ['limits' => $stageRows->count(), 'hazards' => $hazardCount]) }}</p>
                                        </div>
                                    </div>
                                    <div class="shrink-0 flex items-center gap-1">
                                        @foreach ($stageClasses as $class)
                                            <span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ StageHazardClass::from($class)->badgeClasses() }}">{{ $class }}</span>
                                        @endforeach
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 p-3">
                                    @foreach ($stageRows as $row)
                                        @php
                                            $limit = $row['limit'];
                                            $check = PlanSlice::standardAndDeviation($limit);
                                            $hasValue = PlanSlice::hasValue($limit);
                                            $label = PlanSlice::text($limit['label']);
                                        @endphp
                                        <article @class(['flex flex-col rounded-xl border bg-white p-4', 'border-rose/30 shadow-card' => $row['cls'] === 'CCP', 'border-black/5 shadow-card' => $row['cls'] !== 'CCP'])>
                                            <header class="flex items-start justify-between gap-3">
                                                <div class="min-w-0">
                                                    <h4 class="text-[14px] font-extrabold leading-snug">
                                                        <a href="{{ route('portal.product-plans.show', $code).'#row-'.$stageCode.'-'.$row['hazardCode'] }}" title="{{ __('product_plans.plan_limits.open_in_plan') }}"
                                                           class="hover:text-teal-deep hover:underline decoration-teal/40 underline-offset-4 transition">{{ $label ?: ($row['hazardName'] ?: $stageName) }}</a>
                                                    </h4>
                                                    <p class="text-[11px] text-ink/50 mt-0.5"><span class="font-mono" dir="ltr">{{ $row['hazardCode'] }}</span>@if ($label && $row['hazardName']) · {{ $row['hazardName'] }}@endif @if ($limit['unit'] === '°C') · {{ __('product_plans.plan_limits.temp_short') }}@endif</p>
                                                </div>
                                                <div class="shrink-0 flex items-center gap-1">
                                                    @if ($row['cls'])<span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ StageHazardClass::from($row['cls'])->badgeClasses() }}">{{ $row['cls'] }}</span>@endif
                                                    @if ($canEdit)
                                                        <a href="{{ route('portal.product-plans.show', $code).'#stage-'.$stageCode }}" class="w-7 h-7 rounded-md text-ink/40 hover:text-teal-deep hover:bg-teal-soft transition flex items-center justify-center" aria-label="{{ __('product_plans.plan_limits.edit_in_plan') }}" title="{{ __('product_plans.plan_limits.edit_in_plan') }}"><i class="fa-solid fa-pen text-[11px]"></i></a>
                                                    @endif
                                                </div>
                                            </header>

                                            <dl class="grid grid-cols-2 gap-2.5 mt-3">
                                                <div @class(['rounded-lg px-3 py-2.5', 'bg-emerald-soft' => $hasValue, 'bg-canvas' => ! $hasValue])>
                                                    <dt @class(['text-[11px] font-bold', 'text-emerald-deep' => $hasValue, 'text-ink/55' => ! $hasValue])>{{ __('product_plans.plan_limits.standard') }}</dt>
                                                    <dd @class(['text-sm font-bold mt-1 break-words', 'font-mono' => $hasValue]) dir="auto">{{ $check['standard'] }}</dd>
                                                </div>
                                                <div @class(['rounded-lg px-3 py-2.5', 'bg-rose-soft' => $hasValue, 'bg-canvas' => ! $hasValue])>
                                                    <dt @class(['text-[11px] font-bold', 'text-rose-deep' => $hasValue, 'text-ink/55' => ! $hasValue])>{{ __('product_plans.plan_limits.deviation') }}</dt>
                                                    <dd class="text-sm font-bold mt-1 break-words font-mono" dir="auto">{{ $check['deviation'] }}</dd>
                                                </div>
                                            </dl>

                                            @if ($row['options'] > 1)
                                                <div class="flex flex-wrap gap-2 mt-3 text-[11px] font-bold">
                                                    <span class="px-2 py-1 rounded-md bg-teal-soft text-teal-deep">{{ __('product_plans.plan_limits.option', ['index' => $row['option'], 'count' => $row['options']]) }}@if ($limit['def']) · {{ __('reference.limits.default') }}@endif</span>
                                                </div>
                                            @endif

                                            @if (PlanSlice::text($limit['text']))
                                                <p class="text-[13px] text-ink/70 leading-relaxed mt-3">{{ PlanSlice::text($limit['text']) }}</p>
                                            @endif

                                            @php
                                                $facts = array_filter([
                                                    __('product_plans.plan_limits.facts.monitoring') => PlanSlice::text($limit['mon']),
                                                    __('product_plans.plan_limits.facts.responsible') => PlanSlice::text($limit['resp']),
                                                    __('product_plans.plan_limits.facts.correction') => PlanSlice::text($limit['corr']),
                                                    __('product_plans.plan_limits.facts.verification') => PlanSlice::text($limit['ver']),
                                                ]);
                                            @endphp
                                            @if ($facts)
                                                <details class="mt-2 text-xs">
                                                    <summary class="cursor-pointer py-1 font-bold text-teal-deep">{{ __('product_plans.plan_limits.details') }}</summary>
                                                    <dl class="mt-2 rounded-lg bg-canvas p-3 space-y-1.5">
                                                        @foreach ($facts as $key => $value)
                                                            <div class="grid grid-cols-[96px_1fr] gap-2"><dt class="text-[11px] font-bold text-ink/50">{{ $key }}</dt><dd class="text-[12px] text-ink/80 break-words" dir="auto">{{ $value }}</dd></div>
                                                        @endforeach
                                                    </dl>
                                                </details>
                                            @endif

                                            <footer class="mt-auto pt-3 border-t border-black/5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-ink/50" style="margin-top: 12px">
                                                <span class="font-mono font-bold text-ink/80" dir="ltr">{{ $limit['code'] }}</span>
                                                @if ($row['group'])<span class="px-1.5 rounded bg-canvas font-mono font-bold">{{ is_object($row['group']) ? $row['group']->value : $row['group'] }}</span>@endif
                                                @if (($row['hazard']['s'] ?? null) && ($row['hazard']['l'] ?? null))<span class="font-mono">S×L {{ $row['hazard']['s'] * $row['hazard']['l'] }}</span>@endif
                                            </footer>
                                        </article>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</x-layouts.portal>
