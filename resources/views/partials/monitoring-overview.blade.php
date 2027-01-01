{{-- Read-only daily monitoring card for SAFORA staff and agents (admin / agent client page). Expects $overview from MonitoringBoard::overview(). --}}
@php
    use App\Services\Monitoring\MonitoringBoard;

    $today = MonitoringBoard::today();
@endphp
<section class="card">
    <header class="flex flex-wrap items-start justify-between gap-2 border-b border-black/5 px-5 py-4">
        <div>
            <h2 class="font-extrabold"><i class="fa-solid fa-temperature-arrow-up text-rose"></i> {{ __('monitoring.overview.title') }}</h2>
            <p class="text-[11.5px] text-ink/55">{{ __('monitoring.overview.intro') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-[12px] font-bold">
            <span class="pill bg-canvas text-ink/70">{{ __('monitoring.overview.approval') }}: {{ $overview['mode']->label() }}</span>
            @if ($overview['percent'] !== null)
                @include('portal.monitoring.partials.completion', ['completion' => ['percent' => $overview['percent']]])
            @endif
        </div>
    </header>
    @if ($overview['points'] === 0)
        <p class="px-5 py-4 text-[13px] text-ink/55">{{ __('monitoring.overview.empty') }}</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-[13px]">
                <thead><tr class="bg-canvas/60 text-[11px] font-extrabold text-ink/60">
                    <th class="px-4 py-2 text-start">{{ __('monitoring.overview.branch') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.overview.points') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.overview.week') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.overview.deviations') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.overview.holds') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.overview.last') }}</th>
                    <th class="px-4 py-2 text-start">{{ __('monitoring.overview.officer') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($overview['rows'] as $row)
                        @php
                            $daysAgo = $row['last'] ? (int) $row['last']->startOfDay()->diffInDays($today) : null;
                        @endphp
                        <tr class="border-t border-black/5">
                            <td class="px-4 py-2.5 font-bold">{{ $row['branch']->name }}</td>
                            <td class="px-4 py-2.5 font-mono">{{ $row['points'] }}</td>
                            <td class="px-4 py-2.5">@include('portal.monitoring.partials.completion', ['completion' => $row['completion']])</td>
                            <td @class(['px-4 py-2.5 font-mono', 'font-bold text-rose-deep' => $row['completion']['deviations'] > 0])>{{ $row['completion']['deviations'] }}</td>
                            <td @class(['px-4 py-2.5 font-mono', 'font-bold text-amber-deep' => $row['holds'] > 0])>{{ $row['holds'] }}</td>
                            <td @class(['px-4 py-2.5 text-[12px]', 'font-bold text-rose-deep' => $row['points'] > 0 && ($daysAgo === null || $daysAgo >= 3)])>
                                @if ($row['last'])
                                    <span class="whitespace-nowrap font-mono">{{ $row['last']->format('Y-m-d H:i') }}</span>
                                    @if ($daysAgo > 0)<span class="block text-[11px]">{{ __('monitoring.overview.days_ago', ['days' => $daysAgo]) }}</span>@endif
                                @else
                                    {{ __('monitoring.overview.never') }}
                                @endif
                            </td>
                            <td class="px-4 py-2.5">{{ $row['officer']?->name ?? __('monitoring.overview.none') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
