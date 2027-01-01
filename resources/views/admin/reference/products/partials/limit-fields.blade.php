{{--
    Fields of a stage critical limit. Expects $limit (may be new) and $formKey; old input is used only when it
    came from this same form, since a template page holds many of these forms.
--}}
@php
    use App\Enums\MonitoringFrequency;
    use App\Enums\StageHazardClass;
    use App\Models\StageCriticalLimit;

    $useOld = old('_form') === $formKey;
    $value = fn (string $field, mixed $current): mixed => $useOld ? old($field) : $current;
    $number = fn (?float $current): string => $current === null ? '' : rtrim(rtrim(number_format($current, 3, '.', ''), '0'), '.');
@endphp

<input type="hidden" name="_form" value="{{ $formKey }}">
<div x-data="{ operator: @js((string) $value('operator', $limit->operator)), timed: @js((string) $value('time_operator', $limit->time_operator) !== '') }" class="space-y-3">
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
        <label class="block">
            <span class="lbl">{{ __('reference.limits.fields.operator') }}</span>
            <select name="operator" x-model="operator" class="fld">
                <option value="">{{ __('reference.limits.operators.none') }}</option>
                @foreach (StageCriticalLimit::OPERATORS as $operator)<option value="{{ $operator }}">{{ __('reference.limits.operators.'.$operator) }}</option>@endforeach
            </select>
        </label>
        <label class="block" x-show="['>=', '<=', 'range'].includes(operator)">
            <span class="lbl">{{ __('reference.limits.fields.target_value') }}</span>
            <input type="number" step="any" name="target_value" value="{{ $useOld ? old('target_value') : $number($limit->target_value) }}" class="fld font-mono" dir="ltr">
        </label>
        <label class="block" x-show="operator === 'range'">
            <span class="lbl">{{ __('reference.limits.fields.value2') }}</span>
            <input type="number" step="any" name="value2" value="{{ $useOld ? old('value2') : $number($limit->value2) }}" class="fld font-mono" dir="ltr">
        </label>
        <label class="block" x-show="['>=', '<=', 'range'].includes(operator)">
            <span class="lbl">{{ __('reference.limits.fields.unit') }}</span>
            <input name="unit" value="{{ $value('unit', $limit->unit) }}" maxlength="32" class="fld font-mono" dir="ltr" placeholder="°C">
        </label>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
        <label class="block">
            <span class="lbl">{{ __('reference.limits.fields.time_operator') }}</span>
            <select name="time_operator" class="fld" @change="timed = $event.target.value !== ''">
                <option value="">—</option>
                @foreach (['>=' => '≥', '<=' => '≤', '<' => '<', '>' => '>'] as $operator => $symbol)
                    <option value="{{ $operator }}" @selected($value('time_operator', $limit->time_operator) === $operator)>{{ $symbol }}</option>
                @endforeach
            </select>
        </label>
        <label class="block" x-show="timed">
            <span class="lbl">{{ __('reference.limits.fields.time_value') }}</span>
            <input type="number" step="any" min="0" name="time_value" value="{{ $useOld ? old('time_value') : $number($limit->time_value) }}" class="fld font-mono" dir="ltr">
        </label>
        <label class="block" x-show="timed">
            <span class="lbl">{{ __('reference.limits.fields.time_unit') }}</span>
            <input name="time_unit" value="{{ $value('time_unit', $limit->time_unit) }}" maxlength="16" class="fld font-mono" dir="ltr" placeholder="s">
        </label>
        <label class="block">
            <span class="lbl">{{ __('reference.fields.plan_class') }}</span>
            <select name="control_class" class="fld">
                <option value="">—</option>
                @foreach (StageHazardClass::cases() as $class)
                    <option value="{{ $class->value }}" @selected($value('control_class', $limit->control_class?->value) === $class->value)>{{ $class->label() }}</option>
                @endforeach
            </select>
        </label>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end" x-data="{ frequency: @js((string) $value('monitoring_frequency', $limit->monitoring_frequency)) }">
        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('monitoring.library.frequency') }}</span>
            <select name="monitoring_frequency" x-model="frequency" class="fld">
                <option value="">{{ __('monitoring.library.none') }}</option>
                @foreach (MonitoringFrequency::cases() as $frequency)
                    <option value="{{ $frequency->value }}">{{ __('monitoring.frequency_short.'.$frequency->value) }}</option>
                @endforeach
            </select>
            <span class="mt-1 block text-[11px] text-ink/50">{{ __('monitoring.library.frequency_hint') }}</span>
        </label>
        <label class="block" x-show="frequency === 'hours'">
            <span class="lbl">{{ __('monitoring.library.hours') }}</span>
            <input type="number" min="1" max="12" name="monitoring_hours" value="{{ $value('monitoring_hours', $limit->monitoring_hours ?? 2) }}" class="fld font-mono" dir="ltr">
        </label>
    </div>

    @foreach (['option_label', 'parameter', 'limit_text', 'monitoring', 'responsible', 'correction', 'verification'] as $field)
        <div>
            <span class="lbl">{{ __('reference.limits.fields.'.$field) }}</span>
            <div class="grid sm:grid-cols-2 gap-2 mt-1">
                @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                    <input name="{{ $field }}[{{ $locale }}]" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="1000" class="fld mt-0! text-[13px]"
                           value="{{ $value($field.'.'.$locale, $limit->getTranslation($field, $locale, false)) }}"
                           placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                           aria-label="{{ __('reference.limits.fields.'.$field) }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}">
                @endforeach
            </div>
        </div>
    @endforeach

    <div class="grid sm:grid-cols-2 gap-3 items-end">
        <label class="block">
            <span class="lbl">{{ __('reference.limits.fields.deviation_rule') }}</span>
            <input name="deviation_rule" value="{{ $value('deviation_rule', $limit->deviation_rule) }}" maxlength="120" class="fld" dir="ltr" placeholder="< 72 °C">
        </label>
        <label class="block">
            <span class="lbl">{{ __('reference.limits.fields.ref_code') }}</span>
            <input name="ref_code" value="{{ $value('ref_code', $limit->ref_code) }}" maxlength="32" class="fld font-mono" dir="ltr" placeholder="CL-0001">
        </label>
    </div>

    <label class="inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none">
        <input type="hidden" name="is_default" value="0">
        <input type="checkbox" name="is_default" value="1" class="w-4 h-4 accent-brand" @checked($value('is_default', $limit->is_default))>
        {{ __('reference.limits.fields.is_default') }}
    </label>

    @if ($useOld && $errors->any())
        <ul class="text-[12.5px] text-rose-deep list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
</div>
