{{--
    Fields of a critical limit in a branch plan. Expects $limit (a plan limit; blank for a new one) and $formKey;
    old input is used only when it came from this same form.
--}}
@php
    use App\Enums\StageHazardClass;
    use App\Models\StageCriticalLimit;
    use App\Services\Haccp\PlanSlice;

    $useOld = old('_form') === $formKey;
    $value = fn (string $field, mixed $current): mixed => $useOld ? old($field) : $current;
    $texts = ['option_label' => 'label', 'limit_text' => 'text', 'monitoring' => 'mon', 'responsible' => 'resp', 'correction' => 'corr', 'verification' => 'ver'];
@endphp

<input type="hidden" name="_form" value="{{ $formKey }}">
<div x-data="{ operator: @js((string) $value('operator', $limit['op'])), timed: @js((string) $value('time_operator', $limit['top']) !== '') }" class="space-y-3">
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
            <input type="number" step="any" name="target_value" value="{{ $value('target_value', PlanSlice::number($limit['v1'])) }}" class="fld font-mono" dir="ltr">
        </label>
        <label class="block" x-show="operator === 'range'">
            <span class="lbl">{{ __('reference.limits.fields.value2') }}</span>
            <input type="number" step="any" name="value2" value="{{ $value('value2', PlanSlice::number($limit['v2'])) }}" class="fld font-mono" dir="ltr">
        </label>
        <label class="block" x-show="['>=', '<=', 'range'].includes(operator)">
            <span class="lbl">{{ __('reference.limits.fields.unit') }}</span>
            <input name="unit" value="{{ $value('unit', $limit['unit']) }}" maxlength="32" class="fld font-mono" dir="ltr" placeholder="°C">
        </label>
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
        <label class="block">
            <span class="lbl">{{ __('reference.limits.fields.time_operator') }}</span>
            <select name="time_operator" class="fld" @change="timed = $event.target.value !== ''">
                <option value="">—</option>
                @foreach (['>=' => '≥', '<=' => '≤', '<' => '<', '>' => '>'] as $operator => $symbol)
                    <option value="{{ $operator }}" @selected($value('time_operator', $limit['top']) === $operator)>{{ $symbol }}</option>
                @endforeach
            </select>
        </label>
        <label class="block" x-show="timed">
            <span class="lbl">{{ __('reference.limits.fields.time_value') }}</span>
            <input type="number" step="any" min="0" name="time_value" value="{{ $value('time_value', PlanSlice::number($limit['tv'])) }}" class="fld font-mono" dir="ltr">
        </label>
        <label class="block" x-show="timed">
            <span class="lbl">{{ __('reference.limits.fields.time_unit') }}</span>
            <input name="time_unit" value="{{ $value('time_unit', $limit['tu']) }}" maxlength="16" class="fld font-mono" dir="ltr" placeholder="s">
        </label>
        <label class="block">
            <span class="lbl">{{ __('reference.fields.plan_class') }}</span>
            <select name="control_class" class="fld">
                <option value="">—</option>
                @foreach (StageHazardClass::cases() as $class)
                    <option value="{{ $class->value }}" @selected($value('control_class', $limit['cls']) === $class->value)>{{ $class->label() }}</option>
                @endforeach
            </select>
        </label>
    </div>

    @foreach ($texts as $field => $key)
        <div>
            <span class="lbl">{{ __('reference.limits.fields.'.$field) }}</span>
            <div class="grid sm:grid-cols-2 gap-2 mt-1">
                @foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir)
                    <input name="{{ $field }}[{{ $locale }}]" dir="{{ $dir }}" lang="{{ $locale }}" maxlength="1000" class="fld mt-0! text-[13px]"
                           value="{{ $value($field.'.'.$locale, $limit[$key][$locale] ?? '') }}"
                           placeholder="{{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}"
                           aria-label="{{ __('reference.limits.fields.'.$field) }} — {{ __('library.common.'.($locale === 'ar' ? 'arabic' : 'english')) }}">
                @endforeach
            </div>
        </div>
    @endforeach

    <label class="inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none">
        <input type="hidden" name="is_default" value="0">
        <input type="checkbox" name="is_default" value="1" class="w-4 h-4 accent-brand" @checked($value('is_default', $limit['def']))>
        {{ __('reference.limits.fields.is_default') }}
    </label>

    @if ($useOld && $errors->any())
        <ul class="text-[12.5px] text-rose-deep list-disc ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
</div>
