{{-- An Arabic + English input pair for a translatable attribute. Expects $name, $label, $model; optional $long, $required, $max. --}}
@php
    $long ??= false;
    $required ??= false;
    $max ??= 255;
@endphp

<div class="block">
    <span class="lbl">{{ $label }} @if ($required) * @endif</span>
    <div class="grid sm:grid-cols-2 gap-2 mt-1">
        @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
            @php($value = old($name.'.'.$locale, $model->getTranslation($name, $locale, false)))
            @php($aria = $label.' — '.__('library.common.'.($locale === 'ar' ? 'arabic' : 'english')))
            @if ($long)
                <textarea name="{{ $name }}[{{ $locale }}]" rows="2" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="{{ $max }}" class="fld mt-0! leading-relaxed" aria-label="{{ $aria }}"
                          placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}" @if ($required && $locale === 'ar') required @endif>{{ $value }}</textarea>
            @else
                <input name="{{ $name }}[{{ $locale }}]" value="{{ $value }}" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="{{ $max }}" class="fld mt-0!" aria-label="{{ $aria }}"
                       placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}" @if ($required && $locale === 'ar') required @endif>
            @endif
        @endforeach
    </div>
    @error($name.'.ar')<p class="fld-error">{{ $message }}</p>@enderror
    @error($name.'.en')<p class="fld-error">{{ $message }}</p>@enderror
</div>
