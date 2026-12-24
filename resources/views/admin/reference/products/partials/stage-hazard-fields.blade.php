{{--
    Fields of a stage hazard. Expects $stageHazard (may be new), $generalHazards and $formKey; old input is
    used only when it came from this same form, since a stage page holds many of these forms.
--}}
@php
    use App\Enums\StageHazardClass;

    $useOld = old('_form') === $formKey;
    $value = fn (string $field, mixed $current): mixed => $useOld ? old($field) : $current;
@endphp

<input type="hidden" name="_form" value="{{ $formKey }}">
<div class="grid sm:grid-cols-2 lg:grid-cols-[minmax(0,3fr)_repeat(4,minmax(0,1fr))] gap-3 items-end"
     x-data="{
         s: @js((string) $value('severity', $stageHazard->severity)),
         l: @js((string) $value('likelihood', $stageHazard->likelihood)),
         riskMap: @js((object) $riskClasses['map']),
         riskOptions: @js($riskClasses['options']),
         autoClass() { return this.s && this.l ? (this.riskMap[this.s * this.l] ?? null) : null; },
     }">
    <label class="block">
        <span class="lbl">{{ __('reference.fields.hazard') }} *</span>
        <x-hazard-picker name="general_hazard_id" required :value="$value('general_hazard_id', $stageHazard->general_hazard_id)"
                         :items="$generalHazards->map(fn ($generalHazard): array => ['value' => $generalHazard->id, 'code' => $generalHazard->code, 'name' => $generalHazard->name, 'en' => $generalHazard->getTranslation('name', 'en', false), 'type' => $generalHazard->groupLabel()])->values()" />
    </label>
    <label class="block">
        <span class="lbl">{{ __('reference.fields.severity') }}</span>
        <input type="number" name="severity" min="1" max="5" x-model="s" class="fld font-mono" dir="ltr">
    </label>
    <label class="block">
        <span class="lbl">{{ __('reference.fields.likelihood') }}</span>
        <input type="number" name="likelihood" min="1" max="5" x-model="l" class="fld font-mono" dir="ltr">
    </label>
    <div class="block">
        <span class="lbl">{{ __('reference.fields.score') }}</span>
        <p class="fld font-mono font-extrabold bg-canvas/60 text-center" dir="ltr" x-text="s && l ? s * l : '—'" aria-live="polite">{{ $stageHazard->score() ?? '—' }}</p>
    </div>
    <div class="block">
        <span class="lbl">{{ __('reference.fields.plan_class') }}</span>
        {{-- Classified from S×L by the bands when one covers the score (saved server-side), else by hand --}}
        <p x-show="autoClass() !== null" x-cloak class="fld bg-canvas/60 text-center" title="{{ __('reference.risk_classes.auto_hint') }} {{ __('reference.risk_classes.rules_link') }}">
            <span class="pill" :class="autoClass() && riskOptions[autoClass()].style" x-text="autoClass() && riskOptions[autoClass()].label"></span>
        </p>
        <select name="plan_class" class="fld" x-show="autoClass() === null" :disabled="autoClass() !== null" aria-label="{{ __('reference.fields.plan_class') }}">
            <option value="">—</option>
            @foreach (StageHazardClass::cases() as $class)
                <option value="{{ $class->value }}" @selected($value('plan_class', $stageHazard->plan_class?->value) === $class->value)>{{ $class->label() }}</option>
            @endforeach
        </select>
    </div>
</div>

@foreach (['control_measure', 'justification'] as $field)
    <div class="mt-3">
        <span class="lbl">{{ __('reference.fields.'.$field) }}</span>
        <div class="grid sm:grid-cols-2 gap-2 mt-1">
            @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                <textarea name="{{ $field }}[{{ $locale }}]" rows="2" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="1000" class="fld mt-0! leading-relaxed text-[13px]"
                          placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                          aria-label="{{ __('reference.fields.'.$field) }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}">{{ $value($field.'.'.$locale, $stageHazard->getTranslation($field, $locale, false)) }}</textarea>
            @endforeach
        </div>
    </div>
@endforeach

<label class="mt-3 inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none">
    <input type="hidden" name="ccp_candidate" value="0">
    <input type="checkbox" name="ccp_candidate" value="1" class="w-4 h-4 accent-brand" @checked($value('ccp_candidate', $stageHazard->ccp_candidate))>
    {{ __('reference.fields.ccp_candidate') }}
</label>

@if ($useOld && $errors->any())
    <ul class="mt-3 text-[12.5px] text-rose-deep list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif
