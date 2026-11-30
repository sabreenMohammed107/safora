{{--
    The product cards of the critical-limits board, grouped per stage, and the «عرض المزيد» button.
    Rendered inside index.blade.php and alone for «عرض المزيد» (?offset=…&partial=1), so it builds its own
    helpers when the page didn't. Edit data is not in the page: ✏️ fetches it (critical-limits.show).
--}}
@php
    use App\Enums\StageHazardClass;
    use App\Services\Haccp\CriticalLimitBoard;
    use App\Services\Haccp\LimitDisplay;

    $url ??= (function () use ($filters): \Closure {
        $current = array_filter([
            'sector' => $filters['sector'],
            'q' => $filters['q'] ?: null,
            'class' => $filters['class'] !== CriticalLimitBoard::ALL ? $filters['class'] : null,
            'temp' => $filters['temp'] ? 1 : null,
            'blank' => $filters['blank'] ? 1 : null,
        ], fn ($value): bool => $value !== null);

        return fn (array $changes = []): string => route('admin.haccp.critical-limits.index', array_filter([...$current, ...$changes], fn ($value): bool => $value !== null && $value !== false));
    })();
    $classMeta ??= fn (?string $class): string => StageHazardClass::tryFrom((string) $class)?->badgeClasses() ?? 'bg-canvas text-ink/55';
    $ar ??= fn ($model, string $field): string => (string) $model->getTranslation($field, 'ar', false);
    $en ??= fn ($model, string $field): string => (string) $model->getTranslation($field, 'en', false);
    $limitUrl = route('admin.haccp.critical-limits.update', '__ID__');
    // Up to hundreds of cards: their deep Blade indentation is stripped from the output (no <pre>/<textarea> here).
    ob_start();
@endphp
@foreach ($products as $entry)
    @php
        $product = $entry['product'];
        $planUrl = route('admin.reference.products.show', $product);
    @endphp
    <section class="card p-5" id="product-{{ $product->code }}">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <div class="min-w-0">
                <h2 class="text-lg font-extrabold">{{ $product->name }}</h2>
                <p class="text-xs text-ink/40 mt-0.5">
                    <span class="font-mono font-bold text-ink/55" dir="ltr">{{ $product->code }}</span>
                    @if ($en($product, 'name')) · <span class="font-mono" dir="ltr">{{ $en($product, 'name') }}</span>@endif
                    @if ($filters['sector'] === CriticalLimitBoard::ALL) — {{ $product->sector?->name }}@endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="pill bg-canvas text-ink/55">{{ trans_choice('critical_limits.product.counts', $entry['limits']->count(), ['count' => $entry['limits']->count()]) }} · {{ trans_choice('critical_limits.product.stages', $entry['stages'], ['count' => $entry['stages']]) }}</span>
                <a href="{{ route('admin.reference.products.show', $product) }}" class="px-3 py-1.5 rounded-lg border border-black/10 text-ink/60 hover:bg-canvas text-[11px] font-bold transition"><i class="fa-regular fa-file-lines"></i> {{ __('critical_limits.product.plan') }}</a>
                <button type="button" @click="openAdd(@js(['sector' => (string) $product->sector_id, 'product' => $product->code]))" class="px-3 py-1.5 rounded-lg border border-brand/40 text-brand-deep hover:bg-brand-soft text-[11px] font-bold transition"><i class="fa-solid fa-plus"></i> {{ __('critical_limits.product.add') }}</button>
            </div>
        </div>

        <div class="space-y-4">
        @foreach ($entry['limits']->groupBy(fn ($item): int => $item->stageHazard->stage_id) as $stageLimits)
            @php
                $groupStage = $stageLimits->first()->stageHazard->stage;
                $groupClasses = $stageLimits->map(fn ($item): ?string => $item->control_class?->value ?? $item->stageHazard->plan_class?->value)
                    ->filter()->unique()->sortBy(fn (string $class): int|false => array_search($class, ['CCP', 'OPRP', 'PRP'], true))->values();
                $groupTemperature = $stageLimits->contains(fn ($item): bool => $item->unit === '°C');
                $groupHazards = $stageLimits->pluck('stage_hazard_id')->unique()->count();
            @endphp
            <div id="limits-{{ $groupStage->code }}" class="rounded-2xl border border-black/10 bg-canvas/50 scroll-mt-24">
                <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-black/5">
                    <div class="min-w-0 flex items-center gap-2.5">
                        <span class="w-8 h-8 shrink-0 rounded-lg bg-white border border-black/10 flex items-center justify-center font-mono text-[11px] font-bold text-ink/60">{{ $groupStage->sequence }}</span>
                        <div class="min-w-0">
                            <h3 class="text-[14px] font-extrabold leading-snug">
                                <a href="{{ $planUrl }}#stage-card-{{ $groupStage->id }}" class="hover:text-brand-deep hover:underline underline-offset-4" title="{{ __('critical_limits.stage.open') }}"><span class="font-mono text-ink/55" dir="ltr">{{ $groupStage->code }}</span> · {{ $groupStage->name }}</a>@if ($groupTemperature) · <span class="text-amber"><i class="fa-solid fa-temperature-half text-[11px]"></i> {{ __('critical_limits.card.temp') }}</span>@endif
                            </h3>
                            <p class="text-[11px] text-ink/55 mt-0.5">{{ __('critical_limits.stage.counts', ['limits' => $stageLimits->count(), 'hazards' => $groupHazards]) }}</p>
                        </div>
                    </div>
                    <div class="shrink-0 flex items-center gap-1">
                        @foreach ($groupClasses as $groupClass)
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ $classMeta($groupClass) }}">{{ $groupClass }}</span>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2 2xl:grid-cols-3 gap-3 p-3">
            @foreach ($stageLimits as $limit)
                @php
                    $display = new LimitDisplay($limit);
                    $stageHazard = $limit->stageHazard;
                    $stage = $stageHazard->stage;
                    $hazard = $stageHazard->generalHazard;
                    $class = $limit->control_class?->value ?? $stageHazard->plan_class?->value;
                    $title = $ar($limit, 'option_label') ?: $stage->name;
                    $blank = $display->isBlank();
                    $tolerance = $display->tolerance();
                    $describe = ['C' => $display->describe('C'), 'F' => $display->describe('F')];
                    $gauges = ['C' => $display->gauge('C'), 'F' => $display->gauge('F')];
                    $dual = $display->isTemperature();
                    $facts = array_filter([
                        __('critical_limits.facts.code') => $limit->code,
                        __('critical_limits.facts.card') => $limit->card.($limit->alt_count > 1 ? ' · '.__('critical_limits.card.alternative', ['index' => $limit->alt_index, 'count' => $limit->alt_count]).($limit->is_default ? ' ('.__('critical_limits.card.default').')' : '') : ''),
                        __('critical_limits.facts.stage') => $stage->sequence.'. '.$stage->name.' · '.$stage->code,
                        __('critical_limits.facts.hazard') => implode(' · ', array_filter([$hazard->group ? $hazard->groupLabel() : null, $hazard->code, $hazard->name])),
                        __('critical_limits.facts.score') => $stageHazard->score() !== null ? $stageHazard->severity.' × '.$stageHazard->likelihood.' = '.$stageHazard->score() : '',
                        __('critical_limits.facts.measure') => (string) $stageHazard->control_measure,
                        __('critical_limits.facts.monitoring') => (string) $limit->monitoring,
                        __('critical_limits.facts.responsible') => (string) $limit->responsible,
                        __('critical_limits.facts.correction') => (string) $limit->correction,
                        __('critical_limits.facts.verification') => (string) $limit->verification,
                    ], fn (string $value): bool => trim($value) !== '');
                @endphp
                <article @class(['flex flex-col rounded-xl border border-black/5 bg-white p-4', 'shadow-card' => $class !== 'CCP']) @if ($class === 'CCP') style="box-shadow: inset -3px 0 0 #E11D48, 0 1px 2px rgba(7,26,42,.06), 0 8px 24px -12px rgba(7,26,42,.12)" @endif>
                    <header class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="text-[15px] font-extrabold leading-snug">
                                <a href="{{ $planUrl }}#row-{{ $stageHazard->id }}" class="hover:text-brand-deep hover:underline underline-offset-4" title="{{ __('critical_limits.stage.open_row') }}">{{ $title }}</a>
                            </h3>
                            <p class="text-[11px] text-ink/45 mt-0.5 leading-snug">
                                <span class="font-mono" dir="ltr">{{ $hazard->code }}</span> · {{ $hazard->name }}@if ($dual) · {{ __('critical_limits.card.temp') }}@endif
                            </p>
                        </div>
                        <div class="shrink-0 flex items-center gap-1">
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ $classMeta($class) }}">{{ $class ?: '—' }}</span>
                            <button type="button" @click="openEditFrom(@js(str_replace('__ID__', (string) $limit->id, $limitUrl)))" class="w-7 h-7 rounded-md text-ink/35 hover:text-teal-deep hover:bg-teal-soft transition" aria-label="{{ __('critical_limits.card.edit', ['name' => $title]) }}"><i class="fa-solid fa-pen text-[11px]"></i></button>
                            <button type="button" @click="deleting = @js(['delete' => str_replace('__ID__', (string) $limit->id, $limitUrl), 'name' => $title, 'code' => $limit->code, 'product' => $product->name])" class="w-7 h-7 rounded-md text-ink/35 hover:text-rose hover:bg-rose-soft transition" aria-label="{{ __('critical_limits.card.delete', ['name' => $title]) }}"><i class="fa-solid fa-trash-can text-[11px]"></i></button>
                        </div>
                    </header>

                    <dl class="grid grid-cols-2 gap-2.5 mt-4">
                        @foreach (['standard' => ['bg-emerald-soft', 'text-emerald-deep'], 'critical' => ['bg-rose-soft', 'text-rose-deep']] as $side => [$background, $tone])
                            <div @class(['rounded-lg px-3 py-2.5', 'bg-canvas' => $blank, $background => ! $blank])>
                                <dt @class(['text-[11px] font-bold', 'text-ink/50' => $blank, $tone => ! $blank])>{{ __('critical_limits.card.'.$side) }}</dt>
                                @foreach ($dual ? ['C', 'F'] : ['C'] as $mode)
                                    @php
                                        $text = $describe[$mode][$side];
                                        $words = preg_match('/\p{Arabic}/u', $text) === 1;
                                    @endphp
                                    <dd @if ($dual) x-show="mode === '{{ $mode }}'" @if ($mode === 'F') x-cloak @endif @endif
                                        @class(['text-sm font-bold mt-1 break-words', 'font-mono' => ! $words]) dir="{{ $words ? 'rtl' : 'ltr' }}" style="text-align: start">{{ $text }}</dd>
                                @endforeach
                            </div>
                        @endforeach
                    </dl>

                    @if ($limit->time_value !== null || $tolerance !== null || $limit->alt_count > 1)
                        <div class="flex flex-wrap gap-2 mt-3 text-[11px] font-bold">
                            @if ($display->timeLabel() !== '')
                                <span class="px-2 py-1 rounded-md bg-canvas text-ink/70"><i class="fa-regular fa-clock"></i> {{ $display->timeLabel() }}</span>
                            @endif
                            @if ($tolerance !== null)
                                <span class="px-2 py-1 rounded-md bg-amber-soft text-amber-deep">{{ __('critical_limits.card.tolerance_chip') }}
                                    @foreach ($dual ? ['C', 'F'] : ['C'] as $mode)
                                        <span class="font-mono" dir="ltr" @if ($dual) x-show="mode === '{{ $mode }}'" @if ($mode === 'F') x-cloak @endif @endif>{{ $display->value($tolerance, $mode) }}</span>
                                    @endforeach
                                </span>
                            @endif
                            @if ($limit->alt_count > 1)
                                <span class="px-2 py-1 rounded-md bg-teal-soft text-teal-deep">{{ __('critical_limits.card.alternative', ['index' => $limit->alt_index, 'count' => $limit->alt_count]) }}@if ($limit->is_default) · {{ __('critical_limits.card.default') }}@endif</span>
                            @endif
                        </div>
                    @endif

                    @foreach ($dual ? ['C', 'F'] : ['C'] as $mode)
                        @if ($gauges[$mode])
                            <div dir="ltr" class="mt-4 select-none" aria-hidden="true" @if ($dual) x-show="mode === '{{ $mode }}'" @if ($mode === 'F') x-cloak @endif @endif>
                                <div class="relative h-2 rounded-full overflow-hidden bg-canvas">
                                    @foreach ($gauges[$mode]['zones'] as $zone)
                                        <div class="absolute top-0 h-full" style="left: {{ $zone['left'] }}%; width: {{ $zone['width'] }}%; background: {{ $zone['color'] }}; opacity: {{ $zone['opacity'] }}"></div>
                                    @endforeach
                                </div>
                                <div class="relative h-5 mt-1 font-mono text-[10.5px]">
                                    @foreach ($gauges[$mode]['marks'] as $mark)
                                        <span @class(['absolute', 'text-ink/30' => $mark['edge'], 'text-ink font-bold' => ! $mark['edge']])
                                              style="{{ $mark['edge'] === 'l' ? 'left: 0' : ($mark['edge'] === 'r' ? 'right: 0' : 'left: '.$mark['position'].'%; transform: translateX(-50%)') }}">{{ $mark['label'] }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach

                    @if ((string) $limit->limit_text !== '' || $blank)
                        <p class="text-[13px] text-ink/65 leading-relaxed mt-3">{{ (string) $limit->limit_text ?: (string) $stageHazard->control_measure }}</p>
                    @endif

                    <details class="mt-2 text-xs group">
                        <summary class="cursor-pointer py-1 font-bold text-teal-deep flex items-center gap-1 list-none">{{ __('critical_limits.card.details') }} <i class="fa-solid fa-chevron-down text-[9px] transition group-open:rotate-180"></i></summary>
                        <dl class="mt-2 rounded-lg bg-canvas p-3 space-y-1.5">
                            @foreach ($facts as $label => $value)
                                <div class="grid grid-cols-[96px_1fr] gap-2">
                                    <dt class="text-[11px] font-bold text-ink/45">{{ $label }}</dt>
                                    <dd class="text-[12px] text-ink/80 break-words" dir="auto">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>

                    <footer class="mt-auto pt-3 border-t border-black/5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-ink/40" style="margin-top: 12px">
                        <span class="font-mono font-bold text-ink/80" dir="ltr">{{ $limit->code }}</span>
                        @if ($hazard->group)<span class="px-1.5 rounded bg-canvas font-mono font-bold">{{ $hazard->group->codePrefix() }}</span>@endif
                        <span class="font-mono" dir="ltr">{{ $hazard->code }}</span>
                        <span class="truncate max-w-[220px]" title="{{ $hazard->name }}">{{ $hazard->name }}</span>
                        @if ($stageHazard->score() !== null)<span class="font-mono">S×L {{ $stageHazard->score() }}</span>@endif
                    </footer>
                </article>
            @endforeach
                </div>
            </div>
        @endforeach
        </div>
    </section>
@endforeach

@if ($productTotal > $visibleProducts)
    <div class="flex flex-col items-center gap-2" data-more x-data="{ loading: false, failed: false }">
        <a href="{{ $url(['limit' => $visibleProducts + $pageSize]) }}#product-{{ $products->last()['product']->code }}"
           @click.prevent="if (! loading) { loading = true; failed = ! await window.loadMoreLimits($el, @js($url(['offset' => $visibleProducts, 'partial' => 1]))); loading = false }"
           :aria-busy="loading.toString()" class="px-5 py-2.5 rounded-xl bg-white border border-black/10 shadow-card text-sm font-bold hover:bg-canvas transition">
            <i class="fa-solid text-[11px]" :class="loading ? 'fa-spinner fa-spin' : 'fa-chevron-down'"></i> {{ __('critical_limits.show_more') }}
            <span class="text-ink/45 font-semibold">{{ __('critical_limits.remaining', ['count' => $productTotal - $visibleProducts]) }}</span>
        </a>
        <p x-show="failed" x-cloak class="text-[12px] font-bold text-rose-deep" role="alert">{{ __('critical_limits.load_failed') }}</p>
    </div>
@endif
@php
    echo preg_replace('/^[ \t]+/m', '', (string) ob_get_clean());
@endphp
