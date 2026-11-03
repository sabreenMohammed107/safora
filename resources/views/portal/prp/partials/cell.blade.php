{{-- A record value as text: choices show their label in the current language. Expects $field, $value. --}}
@php
    use App\Services\Forms\FormText;

    $option = isset($field['options']) && $value !== null ? collect($field['options'])->firstWhere('value', $value) : null;
@endphp

@if ($option)
    <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $value === 'pass', 'bg-rose-soft text-rose-deep' => $value === 'fail', 'bg-canvas text-ink/70' => ! in_array($value, ['pass', 'fail'], true)])>{{ FormText::in($option) }}</span>
@else
    {{ $value ?? '' }}
@endif
