{{-- One record field input (types from LayoutConverter). Expects $field, $value. Choices post option values. --}}
@php
    use App\Services\Forms\FormText;

    $name = 'data['.$field['key'].']';
    $id = 'field-'.$field['key'];
    $value = old('data.'.$field['key'], $value);
@endphp

<div @class(['block', 'sm:col-span-2' => $field['type'] === 'textarea'])>
    @isset($field['section'])<span class="block text-[10.5px] font-bold text-teal-deep">{{ FormText::in($field['section']) }}</span>@endisset
    <label for="{{ $id }}" id="{{ $id }}-label" class="lbl">
        {{ FormText::in($field['label']) }}
        @isset($field['unit'])<span class="text-ink/45" dir="ltr">({{ $field['unit'] }})</span>@endisset
        @if ($field['required'])<span class="text-rose-deep">*</span>@endif
    </label>

    @switch($field['type'])
        @case('passfail')
            <div id="{{ $id }}" class="mt-1 flex flex-wrap gap-2" role="radiogroup" aria-labelledby="{{ $id }}-label">
                @foreach ($field['options'] as $option)
                    <label @class(['inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-[12.5px] font-bold cursor-pointer',
                                   'has-checked:bg-emerald-soft has-checked:border-emerald/40' => $option['value'] === 'pass',
                                   'has-checked:bg-rose-soft has-checked:border-rose/40' => $option['value'] === 'fail',
                                   'has-checked:bg-canvas' => $option['value'] === 'na', 'border-black/10'])>
                        <input type="radio" name="{{ $name }}" value="{{ $option['value'] }}" @checked($value === $option['value']) class="sr-only">
                        {{ FormText::in($option) }}
                    </label>
                @endforeach
                <label class="inline-flex items-center gap-1.5 px-2 text-[11px] text-ink/50 cursor-pointer">
                    <input type="radio" name="{{ $name }}" value="" @checked($value === null || $value === '') class="accent-ink"> —
                </label>
            </div>
            @break
        @case('select')
            <select id="{{ $id }}" name="{{ $name }}" class="fld">
                <option value="">—</option>
                @foreach ($field['options'] as $option)
                    <option value="{{ $option['value'] }}" @selected($value === $option['value'])>{{ FormText::in($option) }}</option>
                @endforeach
            </select>
            @break
        @case('textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" rows="3" maxlength="5000" class="fld">{{ $value }}</textarea>
            @break
        @case('number')
            <input id="{{ $id }}" type="number" step="any" name="{{ $name }}" value="{{ $value }}" class="fld font-mono" dir="ltr">
            @break
        @case('date')
            <input id="{{ $id }}" type="date" name="{{ $name }}" value="{{ $value }}" class="fld font-mono" dir="ltr">
            @break
        @case('time')
            <input id="{{ $id }}" type="time" name="{{ $name }}" value="{{ $value }}" class="fld font-mono" dir="ltr">
            @break
        @case('datetime')
            <input id="{{ $id }}" type="datetime-local" name="{{ $name }}" value="{{ $value }}" class="fld font-mono" dir="ltr">
            @break
        @case('sign')
            <input id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" maxlength="1000" class="fld italic" placeholder="✍">
            @break
        @default
            <input id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" maxlength="1000" class="fld">
    @endswitch

    @error('data.'.$field['key'])<p class="fld-error">{{ $message }}</p>@enderror
</div>
