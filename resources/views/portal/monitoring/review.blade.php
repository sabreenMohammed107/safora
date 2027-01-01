@php
    use App\Enums\MonitoringApproval as ApprovalMode;
    use App\Services\Monitoring\MonitoringBoard;
@endphp

{{-- «متابعة المراقبة» (C11): the deviations of the last 30 days with the quality officer's decisions (the
     manager adds a note), and, when the company chose a sign-off, the periods waiting for it. --}}
<x-layouts.portal :title="__('monitoring.review.title')">
    <div class="space-y-5">
        <section class="card p-5">
            @include('portal.monitoring.partials.header', ['heading' => __('monitoring.review.title'), 'intro' => __('monitoring.review.intro'), 'active' => 'review'])
        </section>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('portal.monitoring.review') }}" @class(['rounded-full border px-4 py-1.5 text-[12.5px] font-bold', 'border-ink bg-ink text-white' => $tab === 'deviations', 'border-black/10 bg-white text-ink/70' => $tab !== 'deviations'])>
                {{ __('monitoring.review.deviations') }} <span class="font-mono">{{ $deviations->count() }}</span>
            </a>
            @if ($mode !== ApprovalMode::None)
                <a href="{{ route('portal.monitoring.review', ['tab' => 'approval']) }}" @class(['rounded-full border px-4 py-1.5 text-[12.5px] font-bold', 'border-ink bg-ink text-white' => $tab === 'approval', 'border-black/10 bg-white text-ink/70' => $tab !== 'approval'])>
                    {{ __('monitoring.review.approval') }} @if (count($pending) > 0)<span class="pill bg-amber text-white text-[11px]">{{ count($pending) }}</span>@endif
                </a>
            @endif
            <span class="ms-auto text-[12px] text-ink/55"><i class="fa-solid fa-file-signature"></i> {{ __('monitoring.review.mode', ['mode' => $mode->label()]) }}</span>
        </div>

        @if ($tab === 'deviations')
            @forelse ($deviations as $reading)
                <article class="card p-4" x-data="{ note: false }">
                    <div class="flex flex-wrap items-center gap-2 text-[13px]">
                        <span @class(['pill text-[11px] font-extrabold', 'bg-rose-soft text-rose-deep' => $reading->cls === 'CCP', 'bg-amber-soft text-amber-deep' => $reading->cls !== 'CCP'])>{{ $reading->cls }}</span>
                        <span class="font-mono text-[11.5px] text-ink/50">{{ $reading->code }}</span>
                        <a href="{{ route('portal.monitoring.show', ['planProduct' => $reading->product->code, 'stage' => $reading->stage_code, 'hazard' => $reading->hazard_code]) }}" class="font-bold hover:underline">{{ $reading->product->name }} · {{ \App\Services\Haccp\PlanSlice::text($reading->limit['stage'] ?? []) }}</a>
                        <span class="pill bg-rose-soft text-rose-deep text-[12px] font-extrabold"><bdi dir="ltr">{{ $reading->valueText() }}</bdi></span>
                        <span class="text-[12px] text-ink/55" dir="auto">{{ \App\Services\Monitoring\MonitoringEvaluator::summary($reading->limit) }}</span>
                        @if ($reading->isOnHold())<span class="pill bg-amber-soft text-amber-deep text-[11px]"><i class="fa-solid fa-hand"></i> {{ __('monitoring.hold.badge') }}</span>@endif
                        <span class="ms-auto text-[11.5px] text-ink/50">{{ MonitoringBoard::local($reading->recorded_at)->format('Y-m-d H:i') }} · {{ $reading->recorder?->name }}</span>
                    </div>
                    @include('portal.monitoring.partials.reading-details', ['reading' => $reading])
                    <button type="button" class="mt-2 text-[12px] font-bold text-teal-deep hover:underline" @click="note = ! note"><i class="fa-regular fa-comment"></i> {{ $reading->manager_note ? __('monitoring.review.edit_note') : __('monitoring.review.add_note') }}</button>
                    <form x-show="note" x-cloak method="POST" action="{{ route('portal.monitoring.readings.note', $reading) }}" class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        @method('PUT')
                        <label class="block grow"><span class="lbl">{{ __('monitoring.review.manager_note') }}</span><input name="manager_note" value="{{ $reading->manager_note }}" required maxlength="1000" class="fld"></label>
                        <button type="submit" class="btn-dark px-3 py-2 text-xs font-bold">{{ __('monitoring.review.save_note') }}</button>
                    </form>
                </article>
            @empty
                <section class="card p-8 text-center">
                    <i class="fa-solid fa-circle-check text-3xl text-emerald"></i>
                    <p class="mt-3 font-extrabold">{{ __('monitoring.review.no_deviations') }}</p>
                </section>
            @endforelse
        @else
            <section class="card">
                <header class="border-b border-black/5 px-5 py-3">
                    <h2 class="font-extrabold">{{ __('monitoring.review.pending') }}</h2>
                    <p class="text-[11.5px] text-ink/55">{{ __('monitoring.review.pending_hint') }}</p>
                </header>
                @forelse ($pending as $period)
                    <form method="POST" action="{{ route('portal.monitoring.review.approve') }}" class="flex flex-wrap items-center gap-4 border-t border-black/5 px-5 py-4 first:border-t-0">
                        @csrf
                        <input type="hidden" name="starts_on" value="{{ $period['starts']->toDateString() }}">
                        <input type="hidden" name="ends_on" value="{{ $period['ends']->toDateString() }}">
                        <div class="min-w-40">
                            <p class="font-mono font-extrabold">{{ $period['starts']->isSameDay($period['ends']) ? $period['starts']->toDateString() : $period['starts']->format('m-d').' – '.$period['ends']->format('m-d') }}</p>
                            <p class="text-[11.5px] text-ink/55">{{ $period['starts']->isSameDay($period['ends']) ? __('monitoring.weekdays.'.$period['starts']->dayOfWeek) : __('monitoring.review.week') }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2 text-[12px] font-bold">
                            <span class="pill bg-canvas text-ink/70">{{ __('monitoring.review.summary.done', ['done' => $period['summary']['done'], 'due' => $period['summary']['due']]) }}</span>
                            <span @class(['pill', 'bg-ink text-white' => $period['summary']['missed'] > 0, 'bg-canvas text-ink/60' => $period['summary']['missed'] === 0])>{{ __('monitoring.review.summary.missed', ['count' => $period['summary']['missed']]) }}</span>
                            <span @class(['pill', 'bg-rose-soft text-rose-deep' => $period['summary']['deviations'] > 0, 'bg-canvas text-ink/60' => $period['summary']['deviations'] === 0])>{{ __('monitoring.review.summary.deviations', ['count' => $period['summary']['deviations']]) }}</span>
                            @if ($period['summary']['holds'] > 0)<span class="pill bg-amber-soft text-amber-deep">{{ __('monitoring.review.summary.holds', ['count' => $period['summary']['holds']]) }}</span>@endif
                        </div>
                        <input name="note" maxlength="1000" class="fld mt-0! grow py-1.5! text-[12.5px]" placeholder="{{ __('monitoring.review.approval_note') }}">
                        <button type="submit" class="btn-primary px-4 py-2 text-xs font-extrabold"><i class="fa-solid fa-file-signature"></i> {{ __('monitoring.review.approve') }}</button>
                    </form>
                @empty
                    <p class="px-5 py-6 text-[13px] text-ink/55">{{ __('monitoring.review.nothing_pending') }}</p>
                @endforelse
            </section>

            @if ($approved->isNotEmpty())
                <section class="card">
                    <header class="border-b border-black/5 px-5 py-3"><h2 class="font-extrabold">{{ __('monitoring.review.approved') }}</h2></header>
                    <ul class="divide-y divide-black/5 text-[12.5px]">
                        @foreach ($approved as $approval)
                            <li class="flex flex-wrap items-center gap-3 px-5 py-2.5">
                                <i class="fa-solid fa-lock text-emerald-deep"></i>
                                <span class="font-mono font-bold">{{ $approval->starts_on->isSameDay($approval->ends_on) ? $approval->starts_on->toDateString() : $approval->starts_on->format('m-d').' – '.$approval->ends_on->format('m-d') }}</span>
                                <span class="text-ink/60">{{ __('monitoring.review.summary.done', ['done' => $approval->summary['done'] ?? 0, 'due' => $approval->summary['due'] ?? 0]) }} · {{ __('monitoring.review.summary.deviations', ['count' => $approval->summary['deviations'] ?? 0]) }}</span>
                                @if ($approval->note)<span class="text-ink/60">— {{ $approval->note }}</span>@endif
                                <span class="ms-auto text-[11.5px] text-ink/50">{{ $approval->approver?->name }} · {{ MonitoringBoard::local($approval->approved_at)->format('Y-m-d H:i') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif
    </div>
</x-layouts.portal>
