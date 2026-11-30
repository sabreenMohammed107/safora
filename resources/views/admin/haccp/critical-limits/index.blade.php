{{-- Critical limits & temperatures (docs/html-assets/9_CriticalLimits.html): every product plan's stage limits by sector. --}}
@php
    use App\Enums\StageHazardClass;
    use App\Services\Haccp\CriticalLimitBoard;
    use App\Services\Haccp\LimitDisplay;

    $current = array_filter([
        'sector' => $filters['sector'],
        'q' => $filters['q'] ?: null,
        'class' => $filters['class'] !== CriticalLimitBoard::ALL ? $filters['class'] : null,
        'temp' => $filters['temp'] ? 1 : null,
        'blank' => $filters['blank'] ? 1 : null,
    ], fn ($value): bool => $value !== null);
    $url = fn (array $changes = []): string => route('admin.haccp.critical-limits.index', array_filter([...$current, ...$changes], fn ($value): bool => $value !== null && $value !== false));

    $classMeta = fn (?string $class): string => StageHazardClass::tryFrom((string) $class)?->badgeClasses() ?? 'bg-canvas text-ink/55';
    $ar = fn ($model, string $field): string => (string) $model->getTranslation($field, 'ar', false);
    $en = fn ($model, string $field): string => (string) $model->getTranslation($field, 'en', false);
    $num = fn (?float $value): string => $value === null ? '' : LimitDisplay::number($value);

    $flow = [
        ['out' => 'jurisdiction_code=SA', 'module' => 'Jurisdiction Engine'],
        ['out' => 'product_id', 'module' => 'Product Engine', 'link' => route('admin.reference.products.index'), 'label' => 'products'],
        ['out' => 'regulation_ids', 'module' => 'Saudi Regulatory Engine'],
        ['out' => 'flow_step_id', 'module' => 'HACCP Flow Builder', 'link' => route('admin.reference.products.index'), 'label' => 'stages'],
        ['out' => 'hazard_id', 'module' => 'Hazard Engine', 'link' => route('admin.reference.general-hazards.index'), 'label' => 'hazards'],
        ['out' => 'control_class', 'module' => 'HACCP Decision Logic', 'link' => route('admin.haccp.points.index'), 'label' => 'points'],
        ['out' => 'limit_ids', 'module' => 'Limits Engine', 'link' => '#limits', 'label' => 'limits'],
        ['out' => 'Saudi > adopted GSO > Codex > validated company', 'module' => 'Legal Gate'],
        ['out' => 'current/future/superseded', 'module' => 'Effective-Date Engine'],
        ['out' => 'validation_record', 'module' => 'Validation Module'],
        ['out' => 'approved_rule_id', 'module' => 'Approval Workflow'],
        ['out' => 'monitoring/capa ids', 'module' => 'HACCP Operations'],
        ['out' => 'source_revision', 'module' => 'Regulatory Watch'],
    ];
    $sectorCount = count($sectors) - 1;
@endphp

<x-layouts.admin :title="__('critical_limits.title')" eyebrow="CRITICAL LIMITS · SAFORA SEED v7 · {{ $productCount }} PRODUCTS" :heading="__('critical_limits.heading')" :intro="__('critical_limits.intro', ['count' => $productCount])">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('critical_limits.title') }}</span>
    </x-slot:breadcrumbs>

    <div x-data="criticalLimitsPage(@js([
            'view' => $view,
            'sector' => $filters['sector'] !== CriticalLimitBoard::ALL ? $filters['sector'] : (string) $sectorOptions->first()?->id,
            'optionsUrl' => route('admin.haccp.critical-limits.options'),
            'storeUrl' => route('admin.haccp.critical-limits.store'),
            'texts' => __('critical_limits.card'),
            'form' => __('critical_limits.form'),
            'timeUnits' => __('critical_limits.time_units'),
            'classes' => collect(StageHazardClass::cases())->mapWithKeys(fn ($class) => [$class->value => $class->badgeClasses()]),
        ]))" class="space-y-5">

        {{-- Toolbar: links, °C/°F, add --}}
        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex p-1 rounded-xl bg-white border border-black/5 shadow-card" role="tablist" aria-label="{{ __('critical_limits.views.label') }}">
                <button type="button" role="tab" :aria-selected="view === 'limits'" @click="view = 'limits'" class="flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition"
                        :class="view === 'limits' ? 'bg-ink text-white' : 'text-ink/55 hover:bg-canvas'">
                    <i class="fa-solid fa-temperature-half" :class="view === 'limits' ? 'text-brand' : 'text-ink/30'"></i> {{ __('critical_limits.views.limits') }}
                    <span class="font-mono text-[10px]" :class="view === 'limits' ? 'text-white/45' : 'text-ink/30'">{{ $totals['valued'] }}</span>
                </button>
                <button type="button" role="tab" :aria-selected="view === 'flow'" @click="view = 'flow'" class="flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition"
                        :class="view === 'flow' ? 'bg-ink text-white' : 'text-ink/55 hover:bg-canvas'">
                    <i class="fa-solid fa-diagram-project" :class="view === 'flow' ? 'text-brand' : 'text-ink/30'"></i> {{ __('critical_limits.views.flow') }}
                    <span class="font-mono text-[10px]" :class="view === 'flow' ? 'text-white/45' : 'text-ink/30'">{{ count($flow) }}</span>
                </button>
            </div>

            <div class="ms-auto flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.reference.products.index') }}" class="btn-ghost text-xs"><i class="fa-solid fa-boxes-stacked text-brand"></i> {{ __('critical_limits.products_link') }}</a>
                <a href="{{ route('admin.haccp.points.index') }}" class="btn-ghost text-xs"><i class="fa-solid fa-crosshairs text-brand"></i> {{ __('critical_limits.flow.links.points') }}</a>
                <div class="flex rounded-lg overflow-hidden border border-black/10 bg-white text-[11px] font-bold" role="group" aria-label="{{ __('critical_limits.unit_toggle') }}">
                    <button type="button" @click="setMode('C')" :aria-pressed="mode === 'C'" class="px-3 py-2 transition" :class="mode === 'C' ? 'bg-ink text-white' : 'text-ink/60 hover:text-ink'">°C</button>
                    <button type="button" @click="setMode('F')" :aria-pressed="mode === 'F'" class="px-3 py-2 transition" :class="mode === 'F' ? 'bg-ink text-white' : 'text-ink/60 hover:text-ink'">°F</button>
                </div>
                <button type="button" @click="openAdd(null)" class="btn-primary text-xs"><i class="fa-solid fa-plus"></i> {{ __('critical_limits.add') }}</button>
            </div>
        </div>

        @if ($errors->any())
            <div class="card p-4 border-rose/40 bg-rose-soft/40 text-[12.5px] text-rose-deep" role="alert">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        {{-- ═══════════ Limits ═══════════ --}}
        <div x-show="view === 'limits'" id="limits" class="space-y-5">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="card px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/45">{{ __('critical_limits.counters.shown') }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5">{{ $stats['shown'] }}</p>
                </div>
                <div class="card px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/45">{{ __('critical_limits.counters.ccp') }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5 text-rose">{{ $stats['ccp'] }}</p>
                </div>
                <div class="card px-4 py-3">
                    <p class="text-[11px] font-bold text-ink/45">{{ __('critical_limits.counters.temp') }}</p>
                    <p class="font-mono text-2xl font-bold mt-0.5 text-amber">{{ $stats['temp'] }}</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-[290px_1fr] gap-5 items-start">
                {{-- Sectors --}}
                <nav class="card p-3 space-y-1 lg:sticky lg:top-20 max-h-[calc(100vh-110px)] overflow-y-auto" aria-label="{{ __('critical_limits.form.sector') }}" x-data="listSearch()">
                    <div class="flex items-center justify-between px-1 pb-1">
                        <p class="text-xs font-extrabold text-ink/60">{{ __('critical_limits.sectors_summary', ['sectors' => $sectorCount, 'count' => $sectors[0]['count']]) }}</p>
                        <span class="text-[10px] font-bold text-amber"><i class="fa-solid fa-temperature-half"></i> {{ __('critical_limits.temp') }}</span>
                    </div>
                    <x-search-input :placeholder="__('product_plans.plan_limits.sector_search')" class="mb-1 py-1.5!" />
                    @foreach ($sectors as $sector)
                        @php
                            $active = $filters['sector'] === $sector['key'];
                        @endphp
                        <a href="{{ $url(['sector' => $sector['key']]) }}" @if ($active) aria-current="page" @endif data-search="{{ implode(' ', [$sector['code'], $sector['name_ar'], $sector['name_en']]) }}"
                           @class(['w-full flex items-start justify-between gap-2 p-2.5 rounded-xl border transition', 'bg-ink border-ink' => $active, 'border-transparent hover:border-black/10' => ! $active])>
                            <span class="min-w-0 flex-1">
                                <span @class(['block text-xs font-bold leading-snug whitespace-normal break-words', 'text-white' => $active])>{{ $sector['name'] }}</span>
                                @if ($sector['code'])
                                    <span @class(['block font-mono text-[10px] leading-snug whitespace-normal break-words', 'text-white/40' => $active, 'text-ink/35' => ! $active])>{{ $sector['code'] }}@if ($sector['name_en']) · <span dir="ltr">{{ $sector['name_en'] }}</span>@endif</span>
                                @endif
                            </span>
                            <span class="shrink-0 flex items-center gap-2 font-mono text-[11px]">
                                @if ($sector['temp'] > 0)
                                    <span @class(['font-bold', 'text-[#FBBF24]' => $active, 'text-amber' => ! $active])><i class="fa-solid fa-temperature-half text-[9px]"></i> {{ $sector['temp'] }}</span>
                                @endif
                                <span @class(['text-white/55' => $active, 'text-ink/40' => ! $active])>{{ $sector['count'] }}</span>
                            </span>
                        </a>
                    @endforeach
                    <x-search-empty class="py-3" />
                </nav>

                <div class="space-y-4 min-w-0">
                    {{-- Filters --}}
                    <form method="GET" action="{{ route('admin.haccp.critical-limits.index') }}" class="card p-3 flex flex-wrap items-center gap-2">
                        @foreach (array_diff_key($current, ['q' => true]) as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2 w-full sm:w-72">
                            <i class="fa-solid fa-magnifying-glass text-ink/30 text-xs"></i>
                            <input name="q" value="{{ $filters['q'] }}" placeholder="{{ __('critical_limits.search') }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/30">
                        </label>
                        @foreach ([CriticalLimitBoard::ALL => __('critical_limits.filters.all'), 'CCP' => 'CCP', 'OPRP' => 'OPRP'] as $class => $label)
                            <a href="{{ $url(['class' => $class === CriticalLimitBoard::ALL ? null : $class]) }}"
                               @class(['px-3 py-1.5 rounded-full text-[11px] font-bold border transition', 'bg-ink text-white border-ink' => $filters['class'] === $class, 'border-black/10 text-ink/55 hover:border-black/20' => $filters['class'] !== $class])>{{ $label }}</a>
                        @endforeach
                        <a href="{{ $url(['temp' => $filters['temp'] ? null : 1]) }}" aria-pressed="{{ $filters['temp'] ? 'true' : 'false' }}"
                           @class(['px-3 py-1.5 rounded-full text-[11px] font-bold border transition', 'bg-amber-soft text-amber-deep border-amber/40' => $filters['temp'], 'border-black/10 text-ink/55 hover:border-black/20' => ! $filters['temp']])>
                            <i class="fa-solid fa-temperature-half"></i> {{ __('critical_limits.filters.temp_only') }}
                        </a>
                        <a href="{{ $url(['blank' => $filters['blank'] ? null : 1]) }}" aria-pressed="{{ $filters['blank'] ? 'true' : 'false' }}"
                           @class(['px-3 py-1.5 rounded-full text-[11px] font-bold border transition', 'bg-teal-soft text-teal-deep border-teal/40' => $filters['blank'], 'border-black/10 text-ink/55 hover:border-black/20' => ! $filters['blank']])>
                            <i class="fa-regular fa-square-minus"></i> {{ __('critical_limits.filters.blank') }} <span class="font-mono">{{ $totals['blank'] }}</span>
                        </a>
                    </form>

                    @if ($products->isEmpty())
                        <div class="card border-dashed p-10 text-center">
                            <i class="fa-solid fa-layer-group text-2xl text-ink/20"></i>
                            <p class="font-bold mt-3">{{ __('critical_limits.empty.title') }}</p>
                            <p class="text-sm text-ink/45 mt-1">{{ $filters['temp'] ? __('critical_limits.empty.temp') : ($filters['blank'] ? __('critical_limits.empty.blank') : __('critical_limits.empty.valued')) }}</p>
                            <div class="mt-4 flex flex-wrap justify-center gap-2">
                                <a href="{{ route('admin.haccp.critical-limits.index', array_filter(['sector' => $filters['sector'], 'blank' => $filters['blank'] ? 1 : null])) }}" class="btn-ghost text-xs">{{ __('critical_limits.filters.clear') }}</a>
                                @unless ($filters['blank'])
                                    <a href="{{ $url(['blank' => 1]) }}" class="btn-ghost text-xs">{{ __('critical_limits.filters.show_blank') }}</a>
                                @endunless
                                <button type="button" @click="openAdd(null)" class="btn-primary text-xs"><i class="fa-solid fa-plus"></i> {{ __('critical_limits.add') }}</button>
                            </div>
                        </div>
                    @endif

                    {{-- «عرض المزيد» fetches only this fragment for the next products (?offset=…&partial=1) and swaps it in. --}}
                    @fragment('products')
                    @foreach ($products as $entry)
                        @php
                            $product = $entry['product'];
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
                                                    <a href="{{ route('admin.reference.products.show', $product) }}#stage-card-{{ $groupStage->id }}" class="hover:text-brand-deep hover:underline underline-offset-4" title="{{ __('critical_limits.stage.open') }}"><span class="font-mono text-ink/55" dir="ltr">{{ $groupStage->code }}</span> · {{ $groupStage->name }}</a>@if ($groupTemperature) · <span class="text-amber"><i class="fa-solid fa-temperature-half text-[11px]"></i> {{ __('critical_limits.card.temp') }}</span>@endif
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
                                        $payload = [
                                            'action' => route('admin.haccp.critical-limits.update', $limit),
                                            'code' => $limit->code,
                                            'productLabel' => $product->code.' · '.$product->name,
                                            'stageLabel' => $stage->sequence.'. '.$stage->name.' ('.$stage->code.')',
                                            'hazardLabel' => $hazard->code.' · '.$hazard->name,
                                            'cls' => $class,
                                            'op' => (string) $limit->operator,
                                            'v1' => $num($limit->target_value), 'v2' => $num($limit->value2), 'unit' => (string) $limit->unit,
                                            'top' => (string) $limit->time_operator, 'tv' => $num($limit->time_value), 'tu' => $limit->time_unit ?: 's',
                                            'label' => $ar($limit, 'option_label'), 'text' => $ar($limit, 'limit_text'),
                                            'mon' => $ar($limit, 'monitoring'), 'resp' => $ar($limit, 'responsible'), 'corr' => $ar($limit, 'correction'), 'ver' => $ar($limit, 'verification'),
                                            'def' => $limit->is_default,
                                            'keep' => [
                                                'parameter[ar]' => $ar($limit, 'parameter'), 'parameter[en]' => $en($limit, 'parameter'),
                                                'option_label[en]' => $en($limit, 'option_label'), 'limit_text[en]' => $en($limit, 'limit_text'),
                                                'monitoring[en]' => $en($limit, 'monitoring'), 'responsible[en]' => $en($limit, 'responsible'),
                                                'correction[en]' => $en($limit, 'correction'), 'verification[en]' => $en($limit, 'verification'),
                                                'deviation_rule' => (string) $limit->deviation_rule, 'ref_code' => (string) $limit->ref_code,
                                            ],
                                            'delete' => route('admin.haccp.critical-limits.destroy', $limit),
                                            'name' => $title,
                                            'product' => $product->name,
                                        ];
                                    @endphp
                                    <article @class(['flex flex-col rounded-xl border border-black/5 bg-white p-4', 'shadow-card' => $class !== 'CCP']) @if ($class === 'CCP') style="box-shadow: inset -3px 0 0 #E11D48, 0 1px 2px rgba(7,26,42,.06), 0 8px 24px -12px rgba(7,26,42,.12)" @endif>
                                        <header class="flex items-start justify-between gap-3">
                                            <div class="min-w-0">
                                                <h3 class="text-[15px] font-extrabold leading-snug">
                                                    <a href="{{ route('admin.reference.products.show', $product) }}#row-{{ $stageHazard->id }}" class="hover:text-brand-deep hover:underline underline-offset-4" title="{{ __('critical_limits.stage.open_row') }}">{{ $title }}</a>
                                                </h3>
                                                <p class="text-[11px] text-ink/45 mt-0.5 leading-snug">
                                                    <span class="font-mono" dir="ltr">{{ $hazard->code }}</span> · {{ $hazard->name }}@if ($dual) · {{ __('critical_limits.card.temp') }}@endif
                                                </p>
                                            </div>
                                            <div class="shrink-0 flex items-center gap-1">
                                                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ $classMeta($class) }}">{{ $class ?: '—' }}</span>
                                                <button type="button" @click="openEdit(@js($payload))" class="w-7 h-7 rounded-md text-ink/35 hover:text-teal-deep hover:bg-teal-soft transition" aria-label="{{ __('critical_limits.card.edit', ['name' => $title]) }}"><i class="fa-solid fa-pen text-[11px]"></i></button>
                                                <button type="button" @click="deleting = @js($payload)" class="w-7 h-7 rounded-md text-ink/35 hover:text-rose hover:bg-rose-soft transition" aria-label="{{ __('critical_limits.card.delete', ['name' => $title]) }}"><i class="fa-solid fa-trash-can text-[11px]"></i></button>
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

                    @if ($stats['products'] > $visibleProducts)
                        <div class="flex flex-col items-center gap-2" data-more x-data="{ loading: false, failed: false }">
                            <a href="{{ $url(['limit' => $visibleProducts + $pageSize]) }}#product-{{ $products->last()['product']->code }}"
                               @click.prevent="if (! loading) { loading = true; failed = ! await window.loadMoreLimits($el, @js($url(['offset' => $visibleProducts, 'limit' => $pageSize, 'partial' => 1]))); loading = false }"
                               :aria-busy="loading.toString()" class="px-5 py-2.5 rounded-xl bg-white border border-black/10 shadow-card text-sm font-bold hover:bg-canvas transition">
                                <i class="fa-solid text-[11px]" :class="loading ? 'fa-spinner fa-spin' : 'fa-chevron-down'"></i> {{ __('critical_limits.show_more') }}
                                <span class="text-ink/45 font-semibold">{{ __('critical_limits.remaining', ['count' => $stats['products'] - $visibleProducts]) }}</span>
                            </a>
                            <p x-show="failed" x-cloak class="text-[12px] font-bold text-rose-deep" role="alert">{{ __('critical_limits.load_failed') }}</p>
                        </div>
                    @endif
                    @endfragment
                </div>
            </div>
        </div>

        {{-- ═══════════ Rule engine flow (sheet 09) ═══════════ --}}
        <section x-show="view === 'flow'" x-cloak class="card">
            <div class="px-5 lg:px-6 py-5 border-b border-black/5 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="font-mono text-[11px] text-teal font-semibold tracking-widest">{{ __('critical_limits.flow.eyebrow') }}</p>
                    <h2 class="text-xl font-extrabold mt-1">{{ __('critical_limits.flow.title') }}</h2>
                    <p class="text-sm text-ink/45 mt-1 max-w-2xl">{{ __('critical_limits.flow.intro') }}</p>
                </div>
                <span class="pill bg-brand-soft text-brand-deep"><i class="fa-solid fa-location-dot"></i> {{ __('critical_limits.flow.this_page') }}</span>
            </div>

            <ol class="px-5 lg:px-6 py-5">
                @foreach ($flow as $index => $step)
                    @php
                        $number = $index + 1;
                        $here = $number === 7;
                    @endphp
                    <li @class(['relative flex gap-4', 'pb-4' => ! $loop->last])>
                        @unless ($loop->last)
                            <span class="absolute top-9 bottom-0 start-[17px] w-0.5 bg-black/[0.07]" aria-hidden="true"></span>
                        @endunless
                        <span @class(['relative z-[1] w-9 h-9 shrink-0 rounded-full font-mono text-sm font-bold flex items-center justify-center', 'bg-brand text-ink' => $here, 'bg-ink text-white' => ! $here])>{{ $number }}</span>
                        <div @class(['flex-1 min-w-0 rounded-xl border p-4 grid grid-cols-1 md:grid-cols-[1fr_auto] gap-x-6 gap-y-3', 'border-brand/50 bg-brand-soft/60' => $here, 'border-black/5' => ! $here])>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-[15px] font-extrabold">{{ trans('critical_limits.flow.steps.'.$number, [], 'ar') }}</h3>
                                    @if ($here)<span class="px-2 py-0.5 rounded-md bg-brand text-ink text-[10px] font-bold">{{ __('critical_limits.flow.here') }}</span>@endif
                                </div>
                                <p class="font-mono text-[11px] text-ink/40 mt-0.5" dir="ltr" style="text-align: start">{{ trans('critical_limits.flow.steps.'.$number, [], 'en') }}</p>
                                <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                    <span class="text-[11px] font-bold text-ink/45 me-1">{{ __('critical_limits.flow.output') }}</span>
                                    @if ($number === 8)
                                        @foreach (array_map('trim', explode('>', $step['out'])) as $level)
                                            @if (! $loop->first)<span class="text-ink/30 text-xs" aria-hidden="true">‹</span>@endif
                                            <span @class(['px-2 py-0.5 rounded-md font-mono text-[11px] font-bold', 'bg-ink text-white' => $loop->first, 'bg-canvas text-ink/70' => ! $loop->first])>{{ $level }}</span>
                                        @endforeach
                                    @elseif ($number === 9)
                                        <span dir="ltr" class="flex flex-wrap gap-1">
                                            @foreach (explode('/', $step['out']) as $value)
                                                <span class="px-2 py-0.5 rounded-md font-mono text-[11px] font-bold {{ ['bg-emerald-soft text-emerald-deep', 'bg-amber-soft text-amber-deep', 'bg-rose-soft text-rose-deep'][$loop->index] ?? 'bg-canvas' }}">{{ $value }}</span>
                                            @endforeach
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-md bg-canvas font-mono text-[11px] font-bold text-ink/75" dir="ltr">{{ $step['out'] }}</span>
                                    @endif
                                </div>
                                @if ($number === 8)
                                    <p class="text-[11.5px] text-ink/45 mt-1.5">{{ __('critical_limits.flow.precedence') }}</p>
                                @endif
                            </div>
                            <div class="flex md:flex-col items-start md:items-end gap-2">
                                <span class="px-2.5 py-1 rounded-md bg-teal-soft text-teal-deep text-[11px] font-bold font-mono whitespace-nowrap" dir="ltr">{{ $step['module'] }}</span>
                                @isset($step['link'])
                                    @if ($step['link'] === '#limits')
                                        <button type="button" @click="view = 'limits'" class="text-[11px] font-bold text-brand-deep hover:text-ink underline underline-offset-2">{{ __('critical_limits.flow.links.'.$step['label']) }} <i class="fa-solid fa-arrow-left text-[9px] ltr:rotate-180"></i></button>
                                    @else
                                        <a href="{{ $step['link'] }}" class="text-[11px] font-bold text-brand-deep hover:text-ink underline underline-offset-2">{{ __('critical_limits.flow.links.'.$step['label']) }} <i class="fa-solid fa-arrow-left text-[9px] ltr:rotate-180"></i></a>
                                    @endif
                                @endisset
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- ═══════════ Add / edit dialog ═══════════ --}}
        <div x-show="formOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @keydown.escape.window="formOpen = false">
            <form method="POST" :action="draft.action" @submit="submit($event)" class="bg-white rounded-2xl w-full max-w-3xl max-h-[92vh] flex flex-col" @click.outside="formOpen = false">
                @csrf
                <template x-if="!draft.isNew"><input type="hidden" name="_method" value="PUT"></template>
                <template x-if="draft.isNew"><input type="hidden" name="stage_hazard_id" :value="draft.hazard"></template>
                <input type="hidden" name="control_class" :value="draft.cls || ''">
                <template x-for="(value, name) in (draft.keep || {})" :key="name"><input type="hidden" :name="name" :value="value"></template>

                <div class="px-5 pt-5 pb-3 flex items-start justify-between gap-3 border-b border-black/5">
                    <div>
                        <p class="font-extrabold"><i class="fa-solid text-emerald" :class="draft.isNew ? 'fa-plus' : 'fa-pen'"></i> <span x-text="draft.isNew ? form.add : form.edit"></span></p>
                        <p class="font-mono text-[11px] text-ink/40 mt-0.5" x-text="draft.isNew ? form.saves_to_plan : draft.code"></p>
                    </div>
                    <button type="button" @click="formOpen = false" class="text-ink/40 hover:text-ink" aria-label="{{ __('common.close') }}"><i class="fa-solid fa-xmark"></i></button>
                </div>

                <div class="overflow-y-auto px-5 py-4 space-y-5">
                    <fieldset class="space-y-3">
                        <legend class="text-[13px] font-extrabold mb-2">{{ __('critical_limits.form.where') }}</legend>
                        <template x-if="draft.isNew">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <label class="block"><span class="lbl">{{ __('critical_limits.form.sector') }} *</span>
                                    <select class="fld" x-model="draft.sector" @change="loadProducts()">
                                        @foreach ($sectorOptions as $option)
                                            <option value="{{ $option->id }}">{{ $option->key }} · {{ $option->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="block"><span class="lbl">{{ __('critical_limits.form.product') }} *</span>
                                    <select class="fld" x-model="draft.product" @change="loadStages()">
                                        <option value="">{{ __('critical_limits.form.choose_product') }}</option>
                                        <template x-for="p in productOptions" :key="p.code"><option :value="p.code" :selected="p.code === draft.product" x-text="p.label"></option></template>
                                    </select>
                                </label>
                                <label class="block"><span class="lbl">{{ __('critical_limits.form.stage') }} *</span>
                                    <select class="fld" x-model="draft.stage" @change="draft.hazard = ''" :disabled="!draft.product">
                                        <option value="">{{ __('critical_limits.form.choose_stage') }}</option>
                                        <template x-for="s in stageOptions" :key="s.code"><option :value="s.code" x-text="s.label"></option></template>
                                    </select>
                                </label>
                                <label class="block"><span class="lbl">{{ __('critical_limits.form.hazard') }} *</span>
                                    <select class="fld" x-model="draft.hazard" @change="pickHazard()" :disabled="!draft.stage">
                                        <option value="">{{ __('critical_limits.form.choose_hazard') }}</option>
                                        <template x-for="h in hazardOptions" :key="h.id"><option :value="h.id" x-text="h.label"></option></template>
                                    </select>
                                    <span x-show="draft.stage && !hazardOptions.length" class="block text-[11px] text-amber-deep mt-1">{{ __('critical_limits.form.no_hazards') }}</span>
                                </label>
                            </div>
                        </template>
                        <template x-if="!draft.isNew">
                            <div class="rounded-lg bg-canvas px-3 py-2.5 text-[12.5px] space-y-1">
                                <p><span class="font-bold text-ink/45">{{ __('critical_limits.form.product') }}: </span><span class="font-bold" x-text="draft.productLabel"></span></p>
                                <p><span class="font-bold text-ink/45">{{ __('critical_limits.form.stage') }}: </span><span x-text="draft.stageLabel"></span></p>
                                <p><span class="font-bold text-ink/45">{{ __('critical_limits.facts.hazard') }}: </span><span x-text="draft.hazardLabel"></span></p>
                            </div>
                        </template>
                        <p x-show="draft.cls" class="text-[12px] text-ink/55">{{ __('critical_limits.form.control_class') }}
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-bold" :class="classes[draft.cls] || 'bg-canvas'" x-text="draft.cls"></span>
                        </p>
                    </fieldset>

                    <fieldset class="space-y-3">
                        <legend class="text-[13px] font-extrabold mb-2">{{ __('critical_limits.form.limit') }}</legend>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <label class="block col-span-2 sm:col-span-1"><span class="lbl">{{ __('critical_limits.form.operator') }}</span>
                                <select name="operator" class="fld" x-model="draft.op">
                                    @foreach (__('critical_limits.form.operators') as $operator => $label)
                                        <option value="{{ $operator }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="block" x-show="['>=', '<=', 'range'].includes(draft.op)"><span class="lbl" x-text="draft.op === 'range' ? form.value_low + ' *' : form.value + ' *'"></span>
                                <input name="target_value" class="fld font-mono" type="number" step="any" x-model="draft.v1" dir="ltr">
                            </label>
                            <label class="block" x-show="draft.op === 'range' || draft.op === '<='"><span class="lbl" x-text="draft.op === 'range' ? form.value_high + ' *' : form.tolerance"></span>
                                <input name="value2" class="fld font-mono" type="number" step="any" x-model="draft.v2" dir="ltr">
                            </label>
                            <label class="block" x-show="['>=', '<=', 'range'].includes(draft.op)"><span class="lbl">{{ __('critical_limits.form.unit') }}</span>
                                <input name="unit" class="fld" x-model="draft.unit" list="unit-list" dir="ltr" placeholder="°C" maxlength="32">
                                <datalist id="unit-list"><option value="°C"></option><option value="pH"></option><option value="aw"></option><option value="mg/kg"></option><option value="ppm"></option></datalist>
                            </label>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <label class="block"><span class="lbl">{{ __('critical_limits.form.time_condition') }}</span>
                                <select name="time_operator" class="fld" x-model="draft.top">
                                    <option value="">—</option>
                                    @foreach (__('critical_limits.form.time_operators') as $operator => $label)
                                        <option value="{{ $operator }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="block" x-show="draft.top"><span class="lbl">{{ __('critical_limits.form.time') }} *</span>
                                <input name="time_value" class="fld font-mono" type="number" step="any" min="0" x-model="draft.tv" dir="ltr">
                            </label>
                            <label class="block" x-show="draft.top"><span class="lbl">{{ __('critical_limits.form.time_unit') }}</span>
                                <select name="time_unit" class="fld" x-model="draft.tu">
                                    @foreach (__('critical_limits.form.time_unit_names') as $unit => $label)
                                        <option value="{{ $unit }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <p x-show="draft.op === 'range' && draft.top" class="text-[11.5px] text-ink/45">{{ __('critical_limits.form.profile_hint') }}</p>
                        <div class="rounded-lg bg-canvas px-3 py-2.5 flex flex-wrap items-center gap-x-6 gap-y-1 text-[12px]">
                            <span class="font-bold text-ink/45">{{ __('critical_limits.form.preview') }}</span>
                            <span><span class="font-bold text-emerald-deep">{{ __('critical_limits.card.standard') }} </span><span class="font-bold" dir="auto" x-text="preview().standard"></span></span>
                            <span><span class="font-bold text-rose-deep">{{ __('critical_limits.card.critical') }} </span><span class="font-bold" dir="auto" x-text="preview().critical"></span></span>
                            <span x-show="preview().time" class="text-ink/60" x-text="preview().time"></span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-[1fr_2fr] gap-3">
                            <label class="block"><span class="lbl">{{ __('critical_limits.form.label') }}</span><input name="option_label[ar]" class="fld" x-model="draft.label" maxlength="1000" placeholder="{{ __('critical_limits.form.label_hint') }}"></label>
                            <label class="block"><span class="lbl">{{ __('critical_limits.form.text') }}</span>
                                <div class="flex gap-2">
                                    <input name="limit_text[ar]" class="fld" x-model="draft.text" maxlength="1000" placeholder="{{ __('critical_limits.form.text_hint') }}">
                                    <button type="button" @click="draft.text = autoText()" class="mt-1 shrink-0 px-3 rounded-lg border border-black/10 text-[11px] font-bold hover:bg-canvas">{{ __('critical_limits.form.auto') }}</button>
                                </div>
                            </label>
                        </div>
                    </fieldset>

                    <fieldset class="space-y-3">
                        <legend class="text-[13px] font-extrabold mb-2">{{ __('critical_limits.form.monitoring_group') }}</legend>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label class="block"><span class="lbl">{{ __('critical_limits.facts.monitoring') }}</span><textarea name="monitoring[ar]" class="fld" rows="2" maxlength="1000" x-model="draft.mon"></textarea></label>
                            <label class="block"><span class="lbl">{{ __('critical_limits.facts.responsible') }}</span><textarea name="responsible[ar]" class="fld" rows="2" maxlength="1000" x-model="draft.resp"></textarea></label>
                            <label class="block"><span class="lbl">{{ __('critical_limits.facts.correction') }}</span><textarea name="correction[ar]" class="fld" rows="2" maxlength="1000" x-model="draft.corr"></textarea></label>
                            <label class="block"><span class="lbl">{{ __('critical_limits.facts.verification') }}</span><textarea name="verification[ar]" class="fld" rows="2" maxlength="1000" x-model="draft.ver"></textarea></label>
                        </div>
                        <label class="inline-flex items-center gap-2 text-[13px] font-bold">
                            <input type="hidden" name="is_default" value="0">
                            <input type="checkbox" name="is_default" value="1" x-model="draft.def" class="w-4 h-4 accent-brand"> {{ __('critical_limits.form.default') }}
                        </label>
                    </fieldset>
                </div>

                <div class="px-5 py-3 border-t border-black/5 flex items-center gap-2">
                    <p x-show="formError" class="text-[12px] font-bold text-rose flex-1" x-text="formError"></p>
                    <div class="ms-auto flex gap-2">
                        <button type="button" @click="formOpen = false" class="btn-ghost">{{ __('common.cancel') }}</button>
                        <button type="submit" class="btn-primary" x-text="draft.isNew ? form.submit_add : form.submit_edit"></button>
                    </div>
                </div>
            </form>
        </div>

        {{-- Delete confirm --}}
        <div x-show="deleting" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" @keydown.escape.window="deleting = null">
            <template x-if="deleting">
                <form method="POST" :action="deleting.delete" class="bg-white rounded-2xl w-full max-w-sm p-5 space-y-3" @click.outside="deleting = null">
                    @csrf
                    @method('DELETE')
                    <p class="font-extrabold"><i class="fa-solid fa-trash-can text-rose"></i> {{ __('critical_limits.delete.title') }}</p>
                    <p class="text-sm text-ink/60 leading-relaxed" x-text="@js(__('critical_limits.delete.text')).replace(':name', deleting.name).replace(':code', deleting.code).replace(':product', deleting.product)"></p>
                    <div class="flex gap-2 pt-2">
                        <button type="button" @click="deleting = null" class="flex-1 btn-ghost justify-center">{{ __('common.cancel') }}</button>
                        <button type="submit" class="flex-1 btn-danger justify-center">{{ __('critical_limits.delete.submit') }}</button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    @once
        <script>
            /* Critical-limits board: °C/°F, the add/edit dialog (cascading choices, preview, generated text). Mirrors App\Services\Haccp\LimitDisplay. */
            /** «عرض المزيد»: loads the next products' fragment and puts it where the button was (Alpine starts the new cards). */
            window.loadMoreLimits = async (link, url) => {
                try {
                    const response = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });

                    if (! response.ok) {
                        return false;
                    }

                    const template = document.createElement('template');
                    template.innerHTML = await response.text();
                    link.closest('[data-more]').replaceWith(template.content);

                    return true;
                } catch (error) {
                    return false;
                }
            };

            window.criticalLimitsPage = (config) => ({
                view: config.view, mode: 'C', formOpen: false, draft: {}, draftAuto: '', formError: '', deleting: null,
                productOptions: [], stageOptions: [], form: config.form, classes: config.classes,
                init() {
                    try { this.mode = localStorage.getItem('safora.limits.unit') === 'F' ? 'F' : 'C'; } catch (e) {}
                },
                setMode(mode) { this.mode = mode; try { localStorage.setItem('safora.limits.unit', mode); } catch (e) {} },
                get hazardOptions() { return (this.stageOptions.find(s => s.code === this.draft.stage) || { hazards: [] }).hazards; },

                async fetchOptions(params) {
                    const response = await fetch(config.optionsUrl + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' } });
                    return response.ok ? response.json() : {};
                },
                async loadProducts(keep = '') {
                    this.draft.product = keep; this.draft.stage = ''; this.draft.hazard = ''; this.stageOptions = [];
                    this.productOptions = (await this.fetchOptions({ sector: this.draft.sector })).products || [];
                    if (keep) this.loadStages();
                },
                async loadStages() {
                    this.draft.stage = ''; this.draft.hazard = ''; this.stageOptions = [];
                    if (this.draft.product) this.stageOptions = (await this.fetchOptions({ product: this.draft.product })).stages || [];
                },
                pickHazard() {
                    const hazard = this.hazardOptions.find(h => String(h.id) === String(this.draft.hazard));
                    this.draft.cls = hazard ? (hazard.class || '') : '';
                    const texts = hazard && hazard.texts;
                    if (texts) { [['mon', 'monitoring'], ['resp', 'responsible'], ['corr', 'correction'], ['ver', 'verification']].forEach(([key, field]) => { if (!String(this.draft[key] || '').trim()) this.draft[key] = texts[field] || ''; }); }
                    this.draft.def = hazard ? hazard.first : true;
                },
                openAdd(preset) {
                    this.formError = '';
                    this.draft = { isNew: true, action: config.storeUrl, sector: preset ? preset.sector : config.sector, product: '', stage: '', hazard: '', cls: '',
                        op: '>=', v1: '', v2: '', unit: '°C', top: '', tv: '', tu: 's', label: '', text: '', mon: '', resp: '', corr: '', ver: '', def: true, keep: {} };
                    this.draftAuto = ''; this.formOpen = true;
                    this.loadProducts(preset ? preset.product : '');
                },
                openEdit(payload) {
                    this.formError = '';
                    this.draft = { ...payload, isNew: false, origText: payload.text };
                    this.draft.origSig = this.signature(this.draft);
                    this.draftAuto = this.autoText(); this.formOpen = true;
                },
                signature(d) { return JSON.stringify([d.op || '', this.num(d.v1), this.num(d.v2), d.unit || '', d.top || '', this.num(d.tv), d.top ? d.tu : '']); },
                submit(event) {
                    const d = this.draft, n = v => this.num(v);
                    const fail = message => { this.formError = message; event.preventDefault(); return false; };
                    if (d.isNew && (!d.product || !d.stage || !d.hazard)) return fail(this.form.choose_all);
                    if (['>=', '<=', 'range'].includes(d.op) && n(d.v1) === null) return fail(this.form.need_value);
                    if (d.op === 'range' && (n(d.v2) === null || n(d.v2) < n(d.v1))) return fail(this.form.need_range);
                    if (d.op === '<=' && n(d.v2) !== null && n(d.v2) <= n(d.v1)) return fail(this.form.need_tolerance);
                    if (d.top && n(d.tv) === null) return fail(this.form.need_time);
                    if (!d.op && !String(d.text || '').trim()) return fail(this.form.need_text);
                    // Generated (or untouched seed) text follows the values; text the user wrote stays.
                    const valuesChanged = !d.isNew && this.signature(d) !== d.origSig;
                    const keepText = String(d.text || '').trim() && d.text !== this.draftAuto && !(valuesChanged && d.text === d.origText);
                    if (!keepText) d.text = d.op ? this.autoText() : '';
                    event.target.querySelector('[name="limit_text[ar]"]').value = d.text;
                },

                num(v) { return (v === null || v === undefined || v === '' || isNaN(Number(v))) ? null : Number(v); },
                fmt(n) { return Number(n).toLocaleString('en-US', { maximumFractionDigits: 3 }); },
                val(n, unit, mode = this.mode) {
                    if (n === null) return '—';
                    if (unit === '°C') return mode === 'F' ? this.fmt(Math.round((n * 9 / 5 + 32) * 10) / 10) + '°F' : this.fmt(n) + '°C';
                    if (unit === 'pH') return 'pH ' + this.fmt(n);
                    return (this.fmt(n) + ' ' + (unit || '')).trim();
                },
                shape(d) {
                    const profile = d.op === 'range' && !!d.top;
                    return { operator: profile ? 'profile' : (d.op || ''), v1: this.num(profile ? d.v2 : d.v1), v2: this.num(profile ? d.v1 : d.v2), unit: d.unit || '',
                             top: d.top || '', tv: d.top ? this.num(d.tv) : null, tu: d.tu || '' };
                },
                describe(r, mode) {
                    const t = config.texts, u = r.unit, pre = u === '°C' ? 'Temp ' : '', v = x => this.val(x, u, mode);
                    if (r.operator === 'Validated') return { standard: t.validated, critical: t.validated_deviation };
                    if (!r.operator || r.v1 === null) return { standard: t.text_only, critical: t.any_deviation };
                    if (r.operator === 'profile') return { standard: v(r.v1) + ' → ' + v(r.v2), critical: 'Core > ' + v(r.v2) + ' ' + t.after_time };
                    if (r.operator === 'range') return { standard: pre + v(r.v1) + ' – ' + v(r.v2), critical: '< ' + v(r.v1) + ' ' + t.or + ' > ' + v(r.v2) };
                    if (r.operator === '>=') return { standard: pre + '≥ ' + v(r.v1), critical: 'Critical < ' + v(r.v1) };
                    const tol = r.operator === '<=' && r.v2 !== null ? r.v2 : null;
                    return { standard: pre + '≤ ' + v(r.v1), critical: 'Critical > ' + v(tol !== null ? tol : r.v1) };
                },
                timeLabel(r) {
                    if (r.tv === null || !r.top) return '';
                    const ops = { '>=': '≥', '<=': '≤', '<': '<', '>': '>' }, time = ops[r.top] + ' ' + this.fmt(r.tv) + ' ' + (config.timeUnits[r.tu] || r.tu);
                    return (['>=', '>'].includes(r.top) ? config.texts.hold : config.texts.within).replace(':time', time);
                },
                preview() { const r = this.shape(this.draft); return { ...this.describe(r, this.mode), time: this.timeLabel(r) }; },
                autoText() {
                    const r = this.shape(this.draft);
                    let text = this.describe(r, 'C').standard.replace(/^Temp /, '');
                    if (this.timeLabel(r)) text += ' — ' + this.timeLabel(r);
                    if (r.operator === '<=' && r.v2 !== null) text += '؛ ' + config.texts.tolerance.replace(':value', this.val(r.v2, r.unit, 'C'));
                    return text + '.';
                },
            });
        </script>
    @endonce
</x-layouts.admin>
