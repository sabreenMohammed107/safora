{{-- A deviation's decisions: the officer's immediate action and product decision, the later release, the manager's note and corrections. Expects $reading. --}}
@php
    $tz = \App\Services\Monitoring\MonitoringBoard::class;
@endphp
@if (! $reading->within_limit)
    <div class="mt-1.5 space-y-1 text-[12px]">
        @if ($reading->immediate_action)
            <p><span class="font-bold text-ink/55">{{ __('monitoring.round.immediate_action') }}:</span> {{ $reading->immediate_action }}</p>
        @endif
        <p class="flex flex-wrap items-center gap-1.5">
            @if ($reading->disposition)
                <span class="pill {{ $reading->disposition->tone() }} text-[11px]"><i class="fa-solid {{ $reading->disposition->icon() }}"></i> {{ $reading->disposition->label() }}</span>
            @endif
            @if ($reading->quantity)<span class="text-ink/60">{{ __('monitoring.round.quantity') }}: {{ $reading->quantity }}</span>@endif
            @if ($reading->released_at)
                <span class="text-ink/60"><i class="fa-solid fa-arrow-left rtl:rotate-180"></i></span>
                <span class="pill {{ $reading->release_disposition?->tone() }} text-[11px]">{{ $reading->release_disposition?->label() }}</span>
                <span class="text-[11px] text-ink/50">{{ $tz::local($reading->released_at)->format('m-d H:i') }} · {{ $reading->releaser?->name }}</span>
                @if ($reading->release_note)<span class="text-ink/60">— {{ $reading->release_note }}</span>@endif
            @endif
        </p>
    </div>
@endif
@if ($reading->note)
    <p class="mt-1 text-[12px] text-ink/60"><i class="fa-regular fa-note-sticky"></i> {{ $reading->note }}</p>
@endif
@if ($reading->manager_note)
    <p class="mt-1 rounded-lg bg-teal-soft/50 px-2 py-1 text-[12px]"><span class="font-bold">{{ __('monitoring.review.manager_note') }} ({{ $reading->noter?->name }}):</span> {{ $reading->manager_note }}</p>
@endif
@if ($reading->corrections)
    <details class="mt-1 text-[11.5px] text-ink/60">
        <summary class="cursor-pointer font-bold">{{ trans_choice('monitoring.corrections.count', count($reading->corrections), ['count' => count($reading->corrections)]) }}</summary>
        <ul class="mt-1 space-y-0.5 ps-4 list-disc">
            @foreach ($reading->corrections as $correction)
                <li>{{ \Carbon\CarbonImmutable::parse($correction['at'])->setTimezone($tz::timezone())->format('Y-m-d H:i') }} · {{ \App\Services\Translation\NameText::in($correction['name']) }} — {{ $correction['reason'] }}
                    ({{ __('monitoring.corrections.before') }}: <span dir="ltr">{{ $correction['before']['value'] ?? ($correction['before']['conforms'] === null ? '—' : ($correction['before']['conforms'] ? '✓' : '✗')) }}</span>)</li>
            @endforeach
        </ul>
    </details>
@endif
