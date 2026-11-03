{{-- A bilingual text bound to an Alpine path. Expects $model (JS path to {ar, en}), $label; optional $long, $required. --}}
@php
    $long ??= false;
    $required ??= false;
@endphp

<div class="block">
    <span class="lbl">{{ $label }} @if ($required) * @endif</span>
    <div class="grid sm:grid-cols-2 gap-2 mt-1">
        @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $code => $dir)
            @if ($long)
                <textarea x-model="{{ $model }}.{{ $code }}" rows="2" dir="{{ $dir }}" lang="{{ $code }}" class="fld mt-0! leading-relaxed"
                          aria-label="{{ $label }} — {{ __('forms.editor.'.($code === 'ar' ? 'arabic' : 'english')) }}"
                          placeholder="{{ __('forms.editor.'.($code === 'ar' ? 'arabic' : 'english')) }}" @if ($required && $code === 'ar') required @endif></textarea>
            @else
                <input x-model="{{ $model }}.{{ $code }}" dir="{{ $dir }}" lang="{{ $code }}" class="fld mt-0!"
                       aria-label="{{ $label }} — {{ __('forms.editor.'.($code === 'ar' ? 'arabic' : 'english')) }}"
                       placeholder="{{ __('forms.editor.'.($code === 'ar' ? 'arabic' : 'english')) }}" @if ($required && $code === 'ar') required @endif>
            @endif
        @endforeach
    </div>
</div>
