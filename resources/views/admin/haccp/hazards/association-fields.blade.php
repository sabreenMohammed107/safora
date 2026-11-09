{{-- Fields of one hazard association. Expects $association, $sectors, $products, $stepTypes; optional $useOld (refill from the last submission). --}}
@php
    $useOld ??= false;
    $value = fn (string $key) => $useOld ? old($key, $association->{$key}) : $association->{$key};
    $productsBySector = $products->groupBy('sector_id');
@endphp

<div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3">
    <label class="block">
        <span class="lbl">{{ __('hazards.fields.sector') }} *</span>
        <select name="sector_id" required class="fld">
            <option value="">—</option>
            @foreach ($sectors as $sector)<option value="{{ $sector->id }}" @selected((string) $value('sector_id') === (string) $sector->id)>{{ $sector->name }}</option>@endforeach
        </select>
    </label>
    <label class="block">
        <span class="lbl">{{ __('hazards.fields.product') }}</span>
        <select name="product_id" class="fld">
            <option value="">{{ __('hazards.associations.all_products') }}</option>
            @foreach ($sectors as $sector)
                @if ($productsBySector->has($sector->id))
                    <optgroup label="{{ $sector->name }}">
                        @foreach ($productsBySector[$sector->id] as $product)<option value="{{ $product->id }}" @selected((string) $value('product_id') === (string) $product->id)>{{ $product->name }}</option>@endforeach
                    </optgroup>
                @endif
            @endforeach
        </select>
    </label>
    <label class="block">
        <span class="lbl">{{ __('hazards.fields.step_type') }}</span>
        <select name="step_type_id" class="fld">
            <option value="">{{ __('hazards.associations.whole_process') }}</option>
            @foreach ($stepTypes as $stepType)<option value="{{ $stepType->id }}" @selected((string) $value('step_type_id') === (string) $stepType->id)>{{ $stepType->name }}</option>@endforeach
        </select>
    </label>
    <label class="block">
        <span class="lbl">{{ __('hazards.fields.severity') }}</span>
        <input type="number" min="1" max="5" name="default_severity" value="{{ $value('default_severity') }}" class="fld font-mono" dir="ltr">
    </label>
    <label class="block">
        <span class="lbl">{{ __('hazards.fields.likelihood') }}</span>
        <input type="number" min="1" max="5" name="default_likelihood" value="{{ $value('default_likelihood') }}" class="fld font-mono" dir="ltr">
    </label>
</div>
<div class="grid sm:grid-cols-2 gap-2 mt-3">
    @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
        <textarea name="typical_controls[{{ $locale }}]" rows="2" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="1000" class="fld mt-0! leading-relaxed"
                  aria-label="{{ __('hazards.fields.typical_controls') }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                  placeholder="{{ __('hazards.fields.typical_controls') }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}">{{ $useOld ? old('typical_controls.'.$locale, $association->getTranslation('typical_controls', $locale, false)) : $association->getTranslation('typical_controls', $locale, false) }}</textarea>
    @endforeach
</div>
<label class="block mt-3">
    <span class="lbl">{{ __('hazards.fields.reference') }}</span>
    <input name="reference" value="{{ $value('reference') }}" maxlength="500" class="fld" dir="ltr">
</label>
