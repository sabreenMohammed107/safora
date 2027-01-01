{{-- One client's monitoring activity in a client list (agent «عملائي», admin follow-up). Expects $activity from MonitoringBoard::clientActivity() or null. --}}
@if ($activity === null)
    <span class="text-ink/40">—</span>
@else
    @php
        $daysAgo = $activity['last'] ? (int) $activity['last']->startOfDay()->diffInDays(\App\Services\Monitoring\MonitoringBoard::today()) : null;
    @endphp
    <div class="text-[12px] whitespace-nowrap">
        @if ($activity['last'] === null)
            <span class="font-bold text-ink/50">{{ __('monitoring.overview.never') }}</span>
        @elseif ($daysAgo === 0)
            <span class="font-bold text-emerald-deep"><i class="fa-solid fa-circle-check"></i> {{ __('monitoring.overview.today') }}</span>
        @else
            <span @class(['font-bold', 'text-rose-deep' => $daysAgo >= 3, 'text-amber-deep' => $daysAgo < 3])><i class="fa-solid fa-clock"></i> {{ __('monitoring.overview.days_ago', ['days' => $daysAgo]) }}</span>
        @endif
        @if ($activity['deviations'] > 0 || $activity['holds'] > 0)
            <p class="mt-0.5 text-[11px] text-ink/60">
                @if ($activity['deviations'] > 0)<span class="font-bold text-rose-deep">{{ __('monitoring.review.summary.deviations', ['count' => $activity['deviations']]) }}</span>@endif
                @if ($activity['holds'] > 0) · <span class="font-bold text-amber-deep">{{ __('monitoring.review.summary.holds', ['count' => $activity['holds']]) }}</span>@endif
            </p>
        @endif
    </div>
@endif
