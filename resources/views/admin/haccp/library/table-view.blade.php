{{-- Read-only rendering of a library JSON table. Expects $columns, $rows, $locale; optional $score (adds S×L after "l"). --}}
@php
    use App\Services\Forms\FormText;

    $score ??= false;
    $cell = function (array $column, mixed $value) use ($locale): string {
        return match (true) {
            $column['translatable'] => FormText::in(is_array($value) ? $value : null, $locale),
            $column['type'] === 'select' && filled($value) => __('library.options.'.$value),
            default => (string) $value,
        };
    };
@endphp

<table>
    <thead><tr>
        <th class="w-8">#</th>
        @foreach ($columns as $column)
            <th>{{ __('library.columns.'.$column['key']) }}</th>
            @if ($score && $column['key'] === 'l')<th>S×L</th>@endif
        @endforeach
    </tr></thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td class="text-center font-mono">{{ $loop->iteration }}</td>
                @foreach ($columns as $column)
                    <td>{{ $cell($column, $row[$column['key']] ?? null) }}</td>
                    @if ($score && $column['key'] === 'l')
                        @php($product = (float) ($row['s'] ?? 0) * (float) ($row['l'] ?? 0))
                        <td @class(['text-center font-mono font-bold', 'text-rose-deep' => $product >= 8])>{{ $product ?: '' }}</td>
                    @endif
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($columns) + 1 + ($score ? 1 : 0) }}" class="text-center text-ink/50">—</td></tr>
        @endforelse
    </tbody>
</table>
