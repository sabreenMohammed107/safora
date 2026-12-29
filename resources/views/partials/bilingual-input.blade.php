{{--
    A name or short text typed in one language with its English version under it (HasEnglishText):
    the typed value goes to `$name`, the English to `{$name}_en`. Never fills the typed field from `$model->$name`,
    which reads the English version in the English interface.
    Needs: $name, $label. Optional: $model (null for a new record), $required, $max, $class (wrapper classes),
    $type (input type, default text), $dir.
--}}
@php
    $fieldId = 'f-'.$name.'-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(6));
    $attributes = isset($model) && $model ? $model->getAttributes() : [];
    $typedValue = old($name, $attributes[$name] ?? ($value ?? ''));
    $englishValue = old($name.'_en', $attributes[$name.'_en'] ?? '');
    $required = $required ?? false;
    $max = $max ?? 255;
@endphp
<div class="block {{ $class ?? '' }}">
    <label for="{{ $fieldId }}" class="lbl">{{ $label }}{{ $required ? ' *' : '' }}</label>
    <input id="{{ $fieldId }}" name="{{ $name }}" value="{{ $typedValue }}" @required($required) maxlength="{{ $max }}" class="fld" @isset($dir) dir="{{ $dir }}" @endisset>
    @error($name)<p class="fld-error">{{ $message }}</p>@enderror
    <div class="mt-1.5 flex items-center gap-2">
        <label for="{{ $fieldId }}-en" class="shrink-0 rounded-md bg-canvas px-1.5 py-1 font-mono text-[10.5px] font-extrabold text-ink/55" title="{{ __('common.english_version.label') }}">EN</label>
        <input id="{{ $fieldId }}-en" name="{{ $name }}_en" value="{{ $englishValue }}" maxlength="{{ $max }}" dir="ltr" lang="en"
               aria-label="{{ $label }} — {{ __('common.english_version.label') }}"
               placeholder="{{ \App\Services\Translation\EnglishTranslator::enabled() ? __('common.english_version.auto') : __('common.english_version.optional') }}"
               class="fld mt-0! py-1.5! text-[12.5px]!">
    </div>
    @error($name.'_en')<p class="fld-error">{{ $message }}</p>@enderror
</div>
