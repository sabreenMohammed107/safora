@php
    use App\Enums\MonitoringTaskState;
    use App\Services\Monitoring\MonitoringBoard;
@endphp

{{-- «المراقبة اليومية» (C1): every CCP / OPRP control point of the branch plans with today's standing,
     its limit, frequency and last reading; held products waiting for a decision on top. --}}
<x-layouts.portal :title="__('monitoring.title')">
    <div class="space-y-5" x-data="{ filter: @js($filter), ...listSearch() }">
        <section class="card p-5">
            @include('portal.monitoring.partials.header', ['heading' => __('monitoring.title'), 'intro' => __('monitoring.intro'), 'active' => 'index'])
        </section>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['fa-crosshairs', 'bg-ink text-white', count($cards), __('monitoring.counters.points')],
                ['fa-circle-check', 'bg-emerald-soft text-emerald-deep', $stats['done'].' / '.$stats['due'], __('monitoring.counters.done_today')],
                ['fa-temperature-arrow-up', 'bg-rose-soft text-rose-deep', $stats['deviation'], __('monitoring.counters.deviations_today')],
                ['fa-clock', 'bg-amber-soft text-amber-deep', $stats['open'], __('monitoring.counters.open_now')],
            ] as [$icon, $tone, $value, $label])
                <div class="flex items-center gap-3 rounded-2xl bg-white p-4 shadow-card ring-1 ring-black/5">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $tone }}"><i class="fa-solid {{ $icon }} text-lg"></i></span>
                    <span>
                        <span class="block whitespace-nowrap font-mono text-2xl font-extrabold leading-none" dir="ltr">{{ $value }}</span>
                        <span class="mt-1 block text-[12px] font-bold text-ink/60">{{ $label }}</span>
                    </span>
                </div>
            @endforeach
        </div>

        @if ($holds->isNotEmpty())
            <section class="card border-s-4 border-amber p-5" id="holds">
                <h2 class="font-extrabold"><i class="fa-solid fa-hand text-amber-deep"></i> {{ __('monitoring.hold.title') }} <span class="pill bg-amber-soft text-amber-deep text-[11px]">{{ $holds->count() }}</span></h2>
                <p class="text-[12px] text-ink/60">{{ __('monitoring.hold.intro') }}</p>
                <div class="mt-3 space-y-3">
                    @foreach ($holds as $reading)
                        <div class="rounded-xl border border-black/10 p-3">
                            <div class="flex flex-wrap items-center gap-2 text-[12.5px]">
                                <span class="font-mono font-bold">{{ $reading->code }}</span>
                                <span class="font-bold">{{ $reading->product->code }} · {{ $reading->product->name }}</span>
                                <span class="text-ink/55">{{ \App\Services\Haccp\PlanSlice::text($reading->limit['stage'] ?? []) }}</span>
                                <span class="pill bg-rose-soft text-rose-deep text-[11px]"><bdi dir="ltr">{{ $reading->valueText() }}</bdi></span>
                                @if ($reading->quantity)<span class="text-ink/60">{{ __('monitoring.round.quantity') }}: {{ $reading->quantity }}</span>@endif
                                <span class="ms-auto text-[11.5px] text-ink/50">{{ MonitoringBoard::local($reading->recorded_at)->format('Y-m-d H:i') }} · {{ $reading->recorder?->name }}</span>
                            </div>
                            @if ($canRecord)
                                <div class="mt-2">@include('portal.monitoring.partials.release-form', ['reading' => $reading])</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($cards === [])
            <section class="card p-8 text-center">
                <i class="fa-solid fa-crosshairs text-3xl text-ink/25"></i>
                <p class="mt-3 font-extrabold">{{ __('monitoring.empty.title') }}</p>
                <p class="mt-1 text-[12.5px] text-ink/60">{{ __('monitoring.empty.hint') }}</p>
                <a href="{{ route('portal.products.index') }}" class="btn-ghost mt-4 inline-flex px-4 py-2 text-xs font-bold"><i class="fa-solid fa-boxes-stacked"></i> {{ __('monitoring.empty.products') }}</a>
            </section>
        @else
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (['all', 'CCP', 'OPRP', 'late', 'deviation', 'hold'] as $key)
                        <button type="button" class="rounded-full border px-4 py-1.5 text-[12.5px] font-bold transition"
                                :class="filter === @js($key) ? 'border-ink bg-ink text-white' : 'border-black/10 bg-white text-ink/70 hover:border-ink/40'" @click="filter = @js($key)">
                            {{ __('monitoring.filters.'.$key) }}
                        </button>
                    @endforeach
                </div>
                <x-search-input :placeholder="__('monitoring.search')" class="w-full sm:w-64" />
            </div>

            @if ($inactive > 0)
                <p class="text-[12px] text-ink/55"><i class="fa-solid fa-circle-info"></i> {{ trans_choice('monitoring.inactive_points', $inactive, ['count' => $inactive]) }}</p>
            @endif

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3" data-search-group>
                @foreach ($cards as $card)
                    @php
                        $point = $card['point'];
                        $state = $card['today'];
                        $kinds = array_values(array_filter([
                            $point->cls,
                            in_array($state, [MonitoringTaskState::Late, MonitoringTaskState::Due], true) ? 'late' : null,
                            $state === MonitoringTaskState::Deviation ? 'deviation' : null,
                            $card['held'] ? 'hold' : null,
                        ]));
                    @endphp
                    <article class="card flex flex-col p-4" data-search="{{ $point->searchText() }}" x-show="filter === 'all' || @js($kinds).includes(filter)">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span @class(['pill text-[11px] font-extrabold', 'bg-rose-soft text-rose-deep' => $point->cls === 'CCP', 'bg-amber-soft text-amber-deep' => $point->cls !== 'CCP'])>{{ $point->number }}</span>
                                    <span class="font-mono text-[11px] text-ink/50">{{ $point->product->code }}</span>
                                    @if ($card['held'])<span class="pill bg-amber-soft text-amber-deep text-[11px]"><i class="fa-solid fa-hand"></i> {{ __('monitoring.hold.badge') }}</span>@endif
                                </div>
                                <h3 class="mt-1.5 font-extrabold leading-snug">{{ $point->product->name }}</h3>
                                <p class="text-[12.5px] text-ink/65">{{ $point->stageName() }} · {{ $point->hazardName }}</p>
                            </div>
                            @include('portal.monitoring.partials.state-pill', ['state' => $state])
                        </div>

                        <div class="mt-3 rounded-xl bg-canvas px-3 py-2.5">
                            <p class="text-[11px] font-bold text-ink/50">{{ __('monitoring.limit') }}</p>
                            <p class="text-[15px] font-extrabold" dir="auto">{{ $point->summary() }}</p>
                        </div>

                        <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-1.5 text-[12px]">
                            <dt class="text-ink/50">{{ __('monitoring.frequency_label') }}</dt>
                            <dd class="font-bold">{{ $point->frequencyLabel() }}</dd>
                            @if ($point->location)
                                <dt class="text-ink/50">{{ __('monitoring.location') }}</dt>
                                <dd class="font-bold"><bdi>{{ $point->location }}</bdi></dd>
                            @endif
                            <dt class="text-ink/50">{{ __('monitoring.last_reading') }}</dt>
                            <dd class="font-bold">
                                @if ($card['last'])
                                    <span @class(['font-mono', 'text-rose-deep' => ! $card['last']->within_limit])><bdi dir="ltr">{{ $card['last']->valueText() }}</bdi></span>
                                    <span class="block text-[11px] font-normal text-ink/50">{{ MonitoringBoard::local($card['last']->recorded_at)->format('m-d H:i') }} · {{ $card['last']->recorder?->name }}</span>
                                @else
                                    <span class="text-ink/40">—</span>
                                @endif
                            </dd>
                            @if ($card['next'])
                                <dt class="text-ink/50">{{ __('monitoring.next_due') }}</dt>
                                <dd class="font-mono font-bold">{{ $card['next']->time() }}</dd>
                            @endif
                        </dl>

                        <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                            <a href="{{ route('portal.monitoring.show', $point->routeParams()) }}" class="text-[12.5px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-chart-line"></i> {{ __('monitoring.actions.record') }}</a>
                            @if ($canRecord)
                                <a href="{{ route('portal.monitoring.round', ['point' => $point->key]) }}" class="btn-primary px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-pen"></i> {{ __('monitoring.actions.add_reading') }}</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <x-search-empty />
        @endif
    </div>
</x-layouts.portal>
