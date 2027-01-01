{{-- Page header of the monitoring screens: icon, title, intro, open branch and the toolbar. Expects $heading, $intro, $branch; optional $active (toolbar key). --}}
@php
    $monitoringUser = app(\App\Services\PortalSession::class)->user();
    $monitoringRecord = $monitoringUser->hasPermission(\App\Enums\ClientPermission::MonitoringRecord);
    $monitoringManage = $monitoringUser->hasPermission(\App\Enums\ClientPermission::MonitoringManage);
@endphp
<div class="flex flex-wrap items-start justify-between gap-3">
    <div class="flex items-start gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-rose-soft text-rose-deep"><i class="fa-solid fa-temperature-half text-lg"></i></span>
        <div>
            <h1 class="font-extrabold text-lg">{{ $heading }}</h1>
            <p class="text-[12.5px] text-ink/65 mt-0.5 max-w-2xl">{{ $intro }}</p>
            <p class="text-[11.5px] text-ink/50 mt-1"><i class="fa-solid fa-code-branch"></i> {{ $branch?->name ?? __('monitoring.all_branches') }}
                @if ($branch === null) · {{ __('monitoring.read_only') }} @endif
            </p>
        </div>
    </div>
    @if ($branch)
        <div class="flex flex-wrap items-center gap-1.5 print:hidden">
            @foreach (array_filter([
                'index' => ['portal.monitoring.index', 'fa-crosshairs', 'points'],
                'tasks' => ['portal.monitoring.tasks', 'fa-list-check', 'tasks'],
                'review' => $monitoringManage ? ['portal.monitoring.review', 'fa-clipboard-check', 'review'] : null,
                'settings' => $monitoringManage ? ['portal.monitoring.settings', 'fa-sliders', 'settings'] : null,
            ]) as $key => [$target, $icon, $label])
                <a href="{{ route($target) }}" @class(['btn-ghost px-3 py-1.5 text-xs font-bold', 'bg-canvas' => ($active ?? null) === $key])><i class="fa-solid {{ $icon }}"></i> {{ __('monitoring.actions.'.$label) }}</a>
            @endforeach
            @if ($monitoringRecord)
                <a href="{{ route('portal.monitoring.round') }}" class="btn-primary px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-person-walking"></i> {{ __('monitoring.actions.start_round') }}</a>
            @endif
        </div>
    @endif
</div>
