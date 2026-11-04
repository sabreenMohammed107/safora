{{-- Trend report chart (TrendChart): one 2px line per type, totals over all areas, legend + end labels, hover tooltips, table view. Expects $trend. --}}
@php
    $bottomY = $trend['height'] - $trend['bottom'];
    $number = fn (float $value): string => rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
@endphp

<section class="card p-5" aria-labelledby="trend-title">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 id="trend-title" class="font-extrabold"><i class="fa-solid fa-chart-line text-brand-deep"></i> {{ __('prp.trend.title') }}</h2>
            <p class="text-[12px] text-ink/60">{{ __('prp.trend.hint', ['count' => count($trend['labels'])]) }}</p>
        </div>
        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-[12px]" aria-label="{{ __('prp.trend.legend') }}">
            @foreach ($trend['series'] as $series)
                <li class="inline-flex items-center gap-1.5">
                    <span class="inline-block w-4 h-[3px] rounded-full" style="background: {{ $series['color'] }}" aria-hidden="true"></span>
                    <span class="text-ink/80">{{ $series['label'] }}</span>
                    <b class="font-mono">{{ $number($series['last']) }}</b>
                    @if ($series['change'] !== null && $series['change'] != 0)
                        <span @class(['text-[11px] font-bold', 'text-rose-deep' => $series['change'] > 0, 'text-emerald-deep' => $series['change'] < 0])>
                            <i class="fa-solid {{ $series['change'] > 0 ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down' }}" aria-hidden="true"></i>
                            {{ $series['change'] > 0 ? '+' : '' }}{{ $number($series['change']) }}
                            <span class="sr-only">{{ __($series['change'] > 0 ? 'prp.trend.up' : 'prp.trend.down') }}</span>
                        </span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>

    <div class="mt-3 overflow-x-auto" dir="ltr">
        <svg viewBox="0 0 {{ $trend['width'] }} {{ $trend['height'] }}" class="w-full min-w-[480px]" style="max-width: {{ $trend['width'] }}px" role="img" aria-label="{{ __('prp.trend.title') }}">
            @foreach ($trend['ticks'] as $tick)
                <line x1="{{ $trend['left'] }}" x2="{{ $trend['width'] - $trend['right'] }}" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" stroke="{{ $loop->first ? '#C9D1DA' : '#EEF2F6' }}" stroke-width="1"/>
                <text x="{{ $trend['left'] - 8 }}" y="{{ $tick['y'] + 3 }}" font-size="10" fill="#6B7785" text-anchor="end">{{ $number($tick['value']) }}</text>
            @endforeach
            @foreach ($trend['labels'] as $index => $label)
                <text x="{{ $trend['xs'][$index] }}" y="{{ $bottomY + 18 }}" font-size="10" fill="#6B7785" text-anchor="middle">{{ \Illuminate\Support\Str::limit($label, 14) }}</text>
            @endforeach
            @foreach ($trend['series'] as $series)
                @php($points = collect($series['points']))
                <polyline fill="none" stroke="{{ $series['color'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="{{ $points->map(fn ($p) => $p['x'].','.$p['y'])->implode(' ') }}"/>
                @foreach ($series['points'] as $index => $point)
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="4" fill="{{ $series['color'] }}" stroke="#fff" stroke-width="2"/>
                    <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="12" fill="transparent" class="cursor-pointer"><title>{{ $trend['labels'][$index] }} · {{ $series['label'] }}: {{ $number($series['values'][$index]) }}</title></circle>
                @endforeach
                @if (count($trend['series']) <= 4 && $points->isNotEmpty())
                    <text x="{{ $points->last()['x'] + 10 }}" y="{{ $points->last()['y'] + 4 }}" font-size="10.5" fill="#3A4652">{{ \Illuminate\Support\Str::limit($series['label'], 12) }}</text>
                @endif
            @endforeach
        </svg>
    </div>

    <div class="mt-3 grid sm:grid-cols-[1fr_auto] gap-3 items-start">
        <details class="text-[12px]">
            <summary class="cursor-pointer font-bold text-teal-deep">{{ __('prp.trend.table') }}</summary>
            <div class="overflow-x-auto mt-2">
                <table class="w-full">
                    <thead><tr class="text-[11px] text-ink/60 bg-canvas/60">
                        <th class="px-2 py-1 text-start">{{ __('prp.trend.period') }}</th>
                        @foreach ($trend['series'] as $series)<th class="px-2 py-1 text-end">{{ $series['label'] }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($trend['labels'] as $index => $label)
                            <tr class="border-t border-black/5">
                                <td class="px-2 py-1">{{ $label }}</td>
                                @foreach ($trend['series'] as $series)<td class="px-2 py-1 text-end font-mono">{{ $number($series['values'][$index]) }}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
        <ul class="text-[12px] space-y-0.5" aria-label="{{ __('prp.trend.by_area') }}">
            <li class="text-[11px] font-bold text-ink/55">{{ __('prp.trend.by_area') }}</li>
            @foreach ($trend['areas'] as $area)
                <li class="flex justify-between gap-6"><span class="text-ink/75">{{ $area['label'] }}</span><b class="font-mono">{{ $number($area['total']) }}</b></li>
            @endforeach
        </ul>
    </div>
</section>
