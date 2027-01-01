{{-- Share of due readings taken (last 7 days) as a bar. Expects $completion from MonitoringBoard::completion(). Shared with the admin and agent pages. --}}
@php
    $percent = $completion['percent'];
@endphp
@if ($percent === null)
    <span class="text-[12px] text-ink/40">—</span>
@else
    <div class="flex items-center gap-2">
        <div class="h-2 w-24 overflow-hidden rounded-full bg-canvas">
            <div @class(['h-full rounded-full', 'bg-emerald' => $percent >= 90, 'bg-amber' => $percent >= 60 && $percent < 90, 'bg-rose' => $percent < 60]) style="width: {{ $percent }}%"></div>
        </div>
        <span class="font-mono text-[12px] font-bold" dir="ltr">{{ $percent }}%</span>
    </div>
@endif
