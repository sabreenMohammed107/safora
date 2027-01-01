@php
    use App\Enums\ProductDisposition;
    use App\Services\Haccp\PlanSlice;
    use App\Services\Monitoring\MonitoringBoard;
    use App\Services\Monitoring\MonitoringEvaluator;

    $limit = $point->limit ?? [];
@endphp

{{-- «سجل نقطة المراقبة» (C3): the point's limit and how it is monitored, the month's readings as a chart
     and a printable table, with the deviation decisions; corrections (with a reason), release and notes. --}}
<x-layouts.portal :title="__('monitoring.point.title').' · '.$point->number">
    <div class="space-y-5">
        <section class="card p-5">
            <nav class="mb-2 text-[12px] text-ink/50 print:hidden">
                <a href="{{ route('portal.monitoring.index') }}" class="hover:underline">{{ __('monitoring.title') }}</a>
                <i class="fa-solid fa-chevron-left mx-1 text-[9px] ltr:rotate-180"></i>
                <span>{{ $point->number }}</span>
            </nav>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span @class(['pill text-[11px] font-extrabold', 'bg-rose-soft text-rose-deep' => $point->cls === 'CCP', 'bg-amber-soft text-amber-deep' => $point->cls !== 'CCP'])>{{ $point->number }}</span>
                        <span class="font-mono text-[11.5px] text-ink/50">{{ $point->product->code }} · {{ $point->stageCode() }} · {{ $point->hazardCode() }}</span>
                        @unless ($point->active)<span class="pill bg-canvas text-ink/55 text-[11px]">{{ __('monitoring.point.inactive') }}</span>@endunless
                    </div>
                    <h1 class="mt-1 text-lg font-extrabold">{{ $point->product->name }} · {{ $point->stageName() }}</h1>
                    <p class="text-[12.5px] text-ink/60">{{ $point->hazardName }} · {{ $branch->name }}</p>
                </div>
                <div class="flex flex-wrap gap-1.5 print:hidden">
                    <button type="button" onclick="window.print()" class="btn-ghost px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-print"></i> {{ __('monitoring.point.print') }}</button>
                    @if ($canRecord && $point->active)
                        <a href="{{ route('portal.monitoring.round', ['point' => $point->key]) }}" class="btn-primary px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-pen"></i> {{ __('monitoring.actions.add_reading') }}</a>
                    @endif
                </div>
            </div>

            <dl class="mt-4 grid gap-3 text-[12.5px] sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl bg-canvas p-3">
                    <dt class="text-[11px] font-bold text-ink/50">{{ __('monitoring.limit') }}</dt>
                    <dd class="text-[15px] font-extrabold" dir="auto">{{ $point->summary() }}</dd>
                    <dd class="mt-0.5 text-[11.5px] text-rose-deep">{{ __('monitoring.point.deviation_is') }} <span dir="ltr">{{ PlanSlice::standardAndDeviation($point->limit)['deviation'] }}</span></dd>
                </div>
                <div class="rounded-xl bg-canvas p-3">
                    <dt class="text-[11px] font-bold text-ink/50">{{ __('monitoring.frequency_label') }}</dt>
                    <dd class="font-bold">{{ $point->frequencyLabel() }}</dd>
                    <dd class="mt-0.5 text-[11.5px] text-ink/55">{{ __('monitoring.point.officer') }}: {{ $officer?->name ?? __('monitoring.point.any_officer') }}</dd>
                </div>
                <div class="rounded-xl bg-canvas p-3 sm:col-span-2">
                    <dt class="text-[11px] font-bold text-ink/50">{{ __('monitoring.point.how') }}</dt>
                    <dd>{{ PlanSlice::text($limit['mon'] ?? []) ?: '—' }}</dd>
                    @if (PlanSlice::text($limit['resp'] ?? []))<dd class="mt-0.5 text-[11.5px] text-ink/55">{{ __('monitoring.point.responsible') }}: {{ PlanSlice::text($limit['resp'] ?? []) }}</dd>@endif
                </div>
                <div class="rounded-xl bg-canvas p-3 sm:col-span-2">
                    <dt class="text-[11px] font-bold text-ink/50">{{ __('monitoring.point.correction') }}</dt>
                    <dd>{{ PlanSlice::text($limit['corr'] ?? []) ?: '—' }}</dd>
                </div>
                <div class="rounded-xl bg-canvas p-3 sm:col-span-2">
                    <dt class="text-[11px] font-bold text-ink/50">{{ __('monitoring.point.verification') }}</dt>
                    <dd>{{ PlanSlice::text($limit['ver'] ?? []) ?: '—' }}</dd>
                </div>
            </dl>
        </section>

        <div class="flex flex-wrap items-center gap-1.5 print:hidden">
            @foreach ($months as $item)
                <a href="{{ route('portal.monitoring.show', [...$point->routeParams(), 'month' => $item->format('Y-m')]) }}"
                   @class(['rounded-full border px-3 py-1 text-[12px] font-bold', 'border-ink bg-ink text-white' => $item->isSameMonth($month), 'border-black/10 bg-white text-ink/70' => ! $item->isSameMonth($month)])>{{ $item->format('Y-m') }}</a>
            @endforeach
        </div>

        @if ($chart)
            <section class="card p-5">
                <h2 class="font-extrabold"><i class="fa-solid fa-chart-line text-teal"></i> {{ __('monitoring.point.chart') }}</h2>
                <svg viewBox="-2 -4 104 108" preserveAspectRatio="none" class="mt-3 h-48 w-full" role="img" aria-label="{{ __('monitoring.point.chart') }}">
                    @foreach ($chart['lines'] as $line)
                        <line x1="0" x2="100" y1="{{ $line['y'] }}" y2="{{ $line['y'] }}" stroke="currentColor" class="text-rose" stroke-width="0.5" stroke-dasharray="2 1.5" vector-effect="non-scaling-stroke" />
                    @endforeach
                    <polyline fill="none" stroke="currentColor" class="text-teal" stroke-width="1.5" vector-effect="non-scaling-stroke"
                              points="{{ collect($chart['points'])->map(fn ($p) => $p['x'].','.$p['y'])->implode(' ') }}" />
                    @foreach ($chart['points'] as $p)
                        <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="1.4" @class(['text-emerald' => $p['ok'], 'text-rose' => ! $p['ok']]) fill="currentColor"><title>{{ $p['label'] }}</title></circle>
                    @endforeach
                </svg>
                <p class="mt-1 text-[11.5px] text-ink/50">
                    @foreach ($chart['lines'] as $line)<span class="me-3"><span class="inline-block h-0.5 w-4 align-middle bg-rose"></span> <span dir="ltr">{{ $line['label'] }}</span></span>@endforeach
                </p>
            </section>
        @endif

        <section class="card">
            <header class="border-b border-black/5 px-5 py-3">
                <h2 class="font-extrabold">{{ __('monitoring.point.readings', ['month' => $month->format('Y-m')]) }} <span class="font-mono text-[12px] text-ink/55">{{ $readings->count() }}</span></h2>
            </header>
            @if ($readings->isEmpty())
                <p class="px-5 py-6 text-[13px] text-ink/55">{{ __('monitoring.point.no_readings') }}</p>
            @else
                <ul class="divide-y divide-black/5">
                    @foreach ($readings as $reading)
                        @php
                            $isLocked = $locked[$reading->id];
                        @endphp
                        <li class="px-5 py-3" x-data="{ edit: false, note: false }">
                            <div class="flex flex-wrap items-center gap-2 text-[13px]">
                                <span class="font-mono text-[11.5px] text-ink/50">{{ $reading->code }}</span>
                                <span class="font-mono font-bold">{{ MonitoringBoard::local($reading->recorded_at)->format('m-d H:i') }}</span>
                                <span @class(['pill text-[12px] font-extrabold', 'bg-emerald-soft text-emerald-deep' => $reading->within_limit, 'bg-rose-soft text-rose-deep' => ! $reading->within_limit])><bdi dir="ltr">{{ $reading->valueText() }}</bdi></span>
                                @if ($reading->batch)<span class="text-ink/60">{{ __('monitoring.round.batch') }} <span class="font-mono" dir="ltr">{{ $reading->batch }}</span></span>@endif
                                @if ($reading->employee)<span class="text-ink/60"><i class="fa-solid fa-user"></i> {{ $reading->employee->name }}</span>@endif
                                <span class="text-[11.5px] text-ink/50">{{ $reading->recorder?->name }}</span>
                                @if ($isLocked)<span class="text-[11px] text-ink/40" title="{{ __('monitoring.point.locked') }}"><i class="fa-solid fa-lock"></i></span>@endif
                                <span class="ms-auto flex gap-2 print:hidden">
                                    @if (($isLocked && $canManage) || (! $isLocked && ($canRecord || $canManage)))
                                        <button type="button" class="text-[12px] font-bold text-ink/60 hover:text-ink" @click="edit = ! edit"><i class="fa-solid fa-pen-to-square"></i> {{ __('monitoring.corrections.action') }}</button>
                                    @endif
                                    @if ($canManage && ! $reading->within_limit)
                                        <button type="button" class="text-[12px] font-bold text-teal-deep hover:underline" @click="note = ! note"><i class="fa-regular fa-comment"></i> {{ __('monitoring.review.add_note') }}</button>
                                    @endif
                                </span>
                            </div>
                            @include('portal.monitoring.partials.reading-details', ['reading' => $reading])
                            @if ($reading->isOnHold() && $canRecord)
                                <div class="mt-2 print:hidden">@include('portal.monitoring.partials.release-form', ['reading' => $reading])</div>
                            @endif

                            <form x-show="edit" x-cloak method="POST" action="{{ route('portal.monitoring.readings.correct', $reading) }}" class="mt-3 grid gap-2 rounded-xl border border-black/10 p-3 sm:grid-cols-4 print:hidden">
                                @csrf
                                @method('PUT')
                                @if (MonitoringEvaluator::isNumeric($reading->limit))
                                    <label class="block"><span class="lbl">{{ __('monitoring.round.value') }}</span><input type="number" step="any" name="value" value="{{ $reading->value }}" dir="ltr" class="fld font-mono" required></label>
                                @else
                                    <label class="block"><span class="lbl">{{ __('monitoring.round.result') }}</span>
                                        <select name="conforms" class="fld" required>
                                            <option value="1" @selected($reading->conforms)>{{ __('monitoring.round.conforms') }}</option>
                                            <option value="0" @selected($reading->conforms === false)>{{ __('monitoring.round.not_conforms') }}</option>
                                        </select>
                                    </label>
                                @endif
                                @if (MonitoringEvaluator::needsTime($reading->limit))
                                    <label class="block"><span class="lbl">{{ __('monitoring.round.time') }}</span><input type="number" step="any" name="time_value" value="{{ $reading->time_value }}" dir="ltr" class="fld font-mono"></label>
                                @endif
                                <label class="block"><span class="lbl">{{ __('monitoring.round.batch') }}</span><input name="batch" value="{{ $reading->batch }}" maxlength="64" dir="ltr" class="fld font-mono"></label>
                                <label class="block"><span class="lbl">{{ __('monitoring.round.disposition') }}</span>
                                    <select name="disposition" class="fld">
                                        <option value="">—</option>
                                        @foreach (ProductDisposition::cases() as $disposition)
                                            <option value="{{ $disposition->value }}" @selected($reading->disposition === $disposition)>{{ $disposition->label() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="block sm:col-span-2"><span class="lbl">{{ __('monitoring.round.immediate_action') }}</span><input name="immediate_action" value="{{ $reading->immediate_action }}" maxlength="2000" class="fld"></label>
                                <label class="block sm:col-span-2"><span class="lbl">{{ __('monitoring.corrections.reason') }} *</span><input name="reason" required maxlength="500" class="fld"></label>
                                <div class="flex items-end sm:col-span-4"><button type="submit" class="btn-dark px-3 py-2 text-xs font-bold">{{ __('monitoring.corrections.save') }}</button></div>
                            </form>

                            @if ($canManage && ! $reading->within_limit)
                                <form x-show="note" x-cloak method="POST" action="{{ route('portal.monitoring.readings.note', $reading) }}" class="mt-3 flex flex-wrap items-end gap-2 print:hidden">
                                    @csrf
                                    @method('PUT')
                                    <label class="block grow"><span class="lbl">{{ __('monitoring.review.manager_note') }}</span><input name="manager_note" value="{{ $reading->manager_note }}" required maxlength="1000" class="fld"></label>
                                    <button type="submit" class="btn-dark px-3 py-2 text-xs font-bold">{{ __('monitoring.review.save_note') }}</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.portal>
