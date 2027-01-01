@php
    use App\Enums\MonitoringTaskState;
    use App\Services\Monitoring\MonitoringBoard;
@endphp

{{-- «مهام اليوم» (C5): the readings due in the branch on a day, grouped by round time, with where each
     stands; «مهامي» keeps the quality officer's own points (and those with nobody assigned). --}}
<x-layouts.portal :title="__('monitoring.tasks.title')">
    <div class="space-y-5" x-data="{ mine: false, mineKeys: @js($mineKeys) }">
        <section class="card p-5">
            @include('portal.monitoring.partials.header', ['heading' => __('monitoring.tasks.title'), 'intro' => __('monitoring.tasks.intro'), 'active' => 'tasks'])
        </section>

        <div class="flex flex-wrap items-center gap-1.5">
            @foreach ($days as $item)
                <a href="{{ route('portal.monitoring.tasks', ['date' => $item->toDateString()]) }}"
                   @class(['rounded-xl border px-3 py-1.5 text-center text-[12px] font-bold transition', 'border-ink bg-ink text-white' => $item->isSameDay($day), 'border-black/10 bg-white text-ink/70 hover:border-ink/40' => ! $item->isSameDay($day)])>
                    <span class="block">{{ __('monitoring.weekdays.'.$item->dayOfWeek) }}</span>
                    <span class="block font-mono text-[11px] opacity-75">{{ $item->format('m-d') }}</span>
                </a>
            @endforeach
        </div>

        <section class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-[12px] font-bold text-ink/55">{{ $isToday ? __('monitoring.tasks.progress_today') : __('monitoring.tasks.progress_day', ['date' => $day->toDateString()]) }}</p>
                    <p class="mt-1 font-mono text-3xl font-extrabold">{{ $stats['done'] }} <span class="text-ink/40 text-xl">/ {{ $stats['due'] }}</span>
                        @if ($stats['percent'] !== null)<span class="ms-2 text-lg text-teal-deep">{{ $stats['percent'] }}%</span>@endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-2 text-[12px] font-bold">
                    <span class="pill bg-emerald-soft text-emerald-deep">{{ MonitoringTaskState::Done->label() }} {{ $stats['done'] - $stats['deviation'] }}</span>
                    <span class="pill bg-rose-soft text-rose-deep">{{ MonitoringTaskState::Deviation->label() }} {{ $stats['deviation'] }}</span>
                    <span class="pill bg-amber-soft text-amber-deep">{{ __('monitoring.counters.open_now') }} {{ $stats['open'] }}</span>
                    <span class="pill bg-ink text-white">{{ MonitoringTaskState::Missed->label() }} {{ $stats['missed'] }}</span>
                    <span class="pill bg-canvas text-ink/60">{{ MonitoringTaskState::Upcoming->label() }} {{ $stats['upcoming'] }}</span>
                </div>
            </div>
            @if ($stats['percent'] !== null)
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-canvas"><div class="h-full rounded-full bg-teal" style="width: {{ $stats['percent'] }}%"></div></div>
            @endif
        </section>

        <div class="flex items-center gap-2">
            <button type="button" class="rounded-full border px-4 py-1.5 text-[12.5px] font-bold" :class="! mine ? 'border-ink bg-ink text-white' : 'border-black/10 bg-white text-ink/70'" @click="mine = false">{{ __('monitoring.tasks.all') }} <span class="font-mono">{{ $stats['total'] }}</span></button>
            <button type="button" class="rounded-full border px-4 py-1.5 text-[12.5px] font-bold" :class="mine ? 'border-ink bg-ink text-white' : 'border-black/10 bg-white text-ink/70'" @click="mine = true">{{ __('monitoring.tasks.mine') }} <span class="font-mono">{{ $mineCount }}</span></button>
        </div>

        @forelse ($rounds as $time => $tasks)
            @php
                $open = collect($tasks)->filter(fn ($task) => ! $task->state->isDone() && $task->state !== MonitoringTaskState::Missed)->count();
                $done = collect($tasks)->filter(fn ($task) => $task->state->isDone())->count();
            @endphp
            <section class="card">
                <header class="flex flex-wrap items-center justify-between gap-2 border-b border-black/5 px-5 py-3">
                    <h2 class="font-extrabold"><i class="fa-regular fa-clock text-teal"></i> {{ __('monitoring.tasks.round_at', ['time' => $time]) }}
                        <span class="ms-2 font-mono text-[12px] text-ink/55">{{ $done }} / {{ count($tasks) }}</span>
                    </h2>
                    @if ($isToday && $canRecord && $open > 0)
                        <a href="{{ route('portal.monitoring.round', ['slot' => $time]) }}" class="btn-primary px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-person-walking"></i> {{ __('monitoring.actions.start_round') }}</a>
                    @endif
                </header>
                <ul class="divide-y divide-black/5">
                    @foreach ($tasks as $task)
                        <li class="flex flex-wrap items-center gap-3 px-5 py-2.5 text-[13px]" x-show="! mine || mineKeys.includes(@js($task->point->key.'@'.$task->time()))">
                            @include('portal.monitoring.partials.state-pill', ['state' => $task->state])
                            <span @class(['pill text-[11px] font-extrabold', 'bg-rose-soft text-rose-deep' => $task->point->cls === 'CCP', 'bg-amber-soft text-amber-deep' => $task->point->cls !== 'CCP'])>{{ $task->point->number }}</span>
                            <a href="{{ route('portal.monitoring.show', $task->point->routeParams()) }}" class="min-w-0 grow hover:underline">
                                <span class="font-bold">{{ $task->point->product->name }}</span>
                                <span class="text-ink/55">· {{ $task->point->stageName() }}</span>
                                @if ($task->point->location)<span class="text-ink/45">· <bdi>{{ $task->point->location }}</bdi></span>@endif
                            </a>
                            <span class="text-[12px] text-ink/60" dir="auto">{{ $task->point->summary() }}</span>
                            @if ($task->reading)
                                <span @class(['font-mono text-[12.5px] font-bold', 'text-rose-deep' => ! $task->reading->within_limit, 'text-emerald-deep' => $task->reading->within_limit])><bdi dir="ltr">{{ $task->reading->valueText() }}</bdi></span>
                                <span class="text-[11.5px] text-ink/50">{{ MonitoringBoard::local($task->reading->recorded_at)->format('H:i') }} · {{ $task->reading->recorder?->name }}</span>
                            @elseif ($isToday && $canRecord && $task->state !== MonitoringTaskState::Missed)
                                <a href="{{ route('portal.monitoring.round', ['point' => $task->point->key]) }}" class="text-[12px] font-bold text-brand-deep hover:underline">{{ __('monitoring.actions.add_reading') }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <section class="card p-8 text-center">
                <i class="fa-solid fa-list-check text-3xl text-ink/25"></i>
                <p class="mt-3 font-extrabold">{{ __('monitoring.tasks.empty') }}</p>
                <p class="mt-1 text-[12.5px] text-ink/60">{{ __('monitoring.tasks.empty_hint') }}</p>
            </section>
        @endforelse
    </div>
</x-layouts.portal>
