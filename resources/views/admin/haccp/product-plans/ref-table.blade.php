{{-- A fixed plan section (HaccpPlanRef rows: team, method, decision, verify) as a plan table. Expects $key, $refs, $refTables, $cell. --}}
<div class="overflow-x-auto rounded-xl border border-black/[0.06]">
    <table class="plan-table">
        <thead><tr>
            @foreach ($refTables[$key] as $column)<th>{{ __('library.columns.'.$column['key']) }}</th>@endforeach
        </tr></thead>
        <tbody>
            @forelse ($refs[$key] ?? [] as $row)
                <tr>
                    @foreach ($refTables[$key] as $column)
                        @php
                            $value = $cell($row, $column['key']);
                            $badge = match (true) {
                                $key === 'decision' && $column['key'] === 'outcome' => str_contains($value, 'CCP') ? 'bg-rose-soft text-rose-deep' : (str_contains($value, 'OPRP') ? 'bg-amber-soft text-amber-deep' : ($value === 'PRP' ? 'bg-teal-soft text-teal-deep' : 'bg-black/5 text-ink/50')),
                                $key === 'verify' && $column['key'] === 'type' => str_contains($value, 'تثبت') || stripos($value, 'valid') !== false ? 'bg-rose-soft text-rose-deep' : (str_contains($value, 'مراجعة') || stripos($value, 'review') !== false ? 'bg-amber-soft text-amber-deep' : 'bg-teal-soft text-teal-deep'),
                                default => null,
                            };
                        @endphp
                        <td @class(['font-bold' => $loop->first && in_array($key, ['team', 'method'], true), 'font-mono text-[11px]' => $column['key'] === 'record', 'min-w-[180px]' => in_array($column['key'], ['activity', 'onFail', 'responsibilities'], true)])>
                            @if ($badge)<span class="badge {{ $badge }}">{{ $value }}</span>@else{{ $value }}@endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($refTables[$key]) }}" class="text-center text-ink/40 py-6">—</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
