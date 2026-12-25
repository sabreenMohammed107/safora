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
    $en = fn ($model, string $field): string => (string) $model->getTranslation($field, 'en', false);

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
            'texts' => [...__('critical_limits.card'), 'separator' => __('common.clause_separator')],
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
                                    <span @class(['block font-mono text-[10px] leading-snug whitespace-normal break-words', 'text-white/40' => $active, 'text-ink/35' => ! $active])>{{ $sector['code'] }}@if ($sector['name_en'] && app()->getLocale() !== 'en') · <span dir="ltr">{{ $sector['name_en'] }}</span>@endif</span>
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

                    @include('admin.haccp.critical-limits.partials.products')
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
                                    <h3 class="text-[15px] font-extrabold">{{ __('critical_limits.flow.steps.'.$number) }}</h3>
                                    @if ($here)<span class="px-2 py-0.5 rounded-md bg-brand text-ink text-[10px] font-bold">{{ __('critical_limits.flow.here') }}</span>@endif
                                </div>
                                @if (app()->getLocale() !== 'en')
                                    <p class="font-mono text-[11px] text-ink/40 mt-0.5" dir="ltr" style="text-align: start">{{ trans('critical_limits.flow.steps.'.$number, [], 'en') }}</p>
                                @endif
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
                view: config.view, mode: 'C', formOpen: false, loadingEdit: false, draft: {}, draftAuto: '', formError: '', deleting: null,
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
                /** ✏️: the edit data is loaded on demand (critical-limits.show) instead of living in every card. */
                async openEditFrom(url) {
                    if (this.loadingEdit) return;
                    this.loadingEdit = true;
                    try {
                        const response = await fetch(url, { headers: { Accept: 'application/json' } });
                        if (response.ok) this.openEdit(await response.json());
                    } finally {
                        this.loadingEdit = false;
                    }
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
                    if (r.operator === '<=' && r.v2 !== null) text += config.texts.separator + config.texts.tolerance.replace(':value', this.val(r.v2, r.unit, 'C'));
                    return text + '.';
                },
            });
        </script>
    @endonce
</x-layouts.admin>
