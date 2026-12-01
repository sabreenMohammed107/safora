{{-- Edit form of a draft item, shown under it while editing: $draft, $kind (stage | hazard | limit), $item. --}}
@php
    $key = $item['key'];
    $mine = old('_key') === $key;
    $value = fn (string $field, mixed $default = null) => $mine ? old($field, $default) : $default;
    $fields = $item['fields'] ?? [];
@endphp
@if ($draft->isOpen())
    <form method="POST" action="{{ route('admin.reference.plan-drafts.items.update', [$draft, $key]) }}" x-show="editing" x-cloak
          class="mt-2 rounded-xl border border-brand/30 bg-brand-soft/30 p-3 grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-[12.5px]">
        @csrf @method('PUT')
        <input type="hidden" name="_key" value="{{ $key }}">

        @if ($kind === 'stage')
            <label class="block sm:col-span-2"><span class="lbl">{{ __('reference.fields.stage_name') }} (AR)</span>
                <input name="name[ar]" value="{{ $value('name.ar', $item['name']['ar'] ?? '') }}" required class="fld" dir="rtl">
                @if ($mine) @error('name.ar')<span class="fld-error">{{ $message }}</span>@enderror @endif
            </label>
            <label class="block"><span class="lbl">{{ __('reference.fields.stage_name') }} (EN)</span>
                <input name="name[en]" value="{{ $value('name.en', $item['name']['en'] ?? '') }}" class="fld" dir="ltr">
            </label>
            <label class="flex items-center gap-2 self-end pb-2">
                <input type="hidden" name="is_conditional" value="0">
                <input type="checkbox" name="is_conditional" value="1" @checked($value('is_conditional', $item['is_conditional']))>
                {{ __('reference.stages.conditional') }}
            </label>
        @elseif ($kind === 'hazard')
            <label class="block"><span class="lbl">S</span>
                <select name="severity" class="fld">
                    <option value="">—</option>
                    @foreach (range(1, 5) as $n)<option value="{{ $n }}" @selected((int) $value('severity', $item['severity']) === $n)>{{ $n }}</option>@endforeach
                </select>
            </label>
            <label class="block"><span class="lbl">L</span>
                <select name="likelihood" class="fld">
                    <option value="">—</option>
                    @foreach (range(1, 5) as $n)<option value="{{ $n }}" @selected((int) $value('likelihood', $item['likelihood']) === $n)>{{ $n }}</option>@endforeach
                </select>
            </label>
            <label class="block sm:col-span-2"><span class="lbl">{{ __('assistant.drafts.fields.class') }}</span>
                <select name="plan_class" class="fld">
                    <option value="">{{ __('assistant.drafts.fields.class_auto') }}</option>
                    @foreach (['CCP', 'OPRP', 'PRP'] as $option)<option value="{{ $option }}" @selected($value('plan_class', $item['plan_class']) === $option)>{{ $option }}</option>@endforeach
                </select>
                <span class="block text-[11px] text-ink/55 mt-1">{{ __('assistant.drafts.fields.class_hint', ['class' => $class?->value ?? '—']) }}</span>
            </label>
            <label class="block sm:col-span-2 lg:col-span-4"><span class="lbl">{{ __('assistant.drafts.fields.control_measure') }}</span>
                <textarea name="control_measure[ar]" rows="2" class="fld">{{ $value('control_measure.ar', $item['control_measure']['ar'] ?? '') }}</textarea>
            </label>
        @else
            <label class="block"><span class="lbl">{{ __('assistant.drafts.fields.operator') }}</span>
                <select name="operator" class="fld" dir="ltr">
                    <option value="">—</option>
                    @foreach (\App\Models\StageCriticalLimit::OPERATORS as $operator)<option value="{{ $operator }}" @selected($value('operator', $fields['operator'] ?? null) === $operator)>{{ $operator }}</option>@endforeach
                </select>
            </label>
            <label class="block"><span class="lbl">{{ __('assistant.drafts.fields.value') }}</span>
                <input name="target_value" type="number" step="any" value="{{ $value('target_value', $fields['target_value'] ?? null) }}" class="fld" dir="ltr">
                @if ($mine) @error('target_value')<span class="fld-error">{{ $message }}</span>@enderror @endif
            </label>
            <label class="block"><span class="lbl">{{ __('assistant.drafts.fields.value2') }}</span>
                <input name="value2" type="number" step="any" value="{{ $value('value2', $fields['value2'] ?? null) }}" class="fld" dir="ltr">
                @if ($mine) @error('value2')<span class="fld-error">{{ $message }}</span>@enderror @endif
            </label>
            <label class="block"><span class="lbl">{{ __('assistant.drafts.fields.unit') }}</span>
                <input name="unit" value="{{ $value('unit', $fields['unit'] ?? null) }}" maxlength="20" class="fld" dir="ltr" placeholder="°C">
            </label>
            <label class="block"><span class="lbl">{{ __('assistant.drafts.fields.time') }}</span>
                <select name="time_operator" class="fld" dir="ltr">
                    <option value="">—</option>
                    @foreach (['>=', '<=', '>', '<'] as $operator)<option value="{{ $operator }}" @selected($value('time_operator', $fields['time_operator'] ?? null) === $operator)>{{ $operator }}</option>@endforeach
                </select>
            </label>
            <label class="block"><span class="lbl">{{ __('assistant.drafts.fields.time_value') }}</span>
                <input name="time_value" type="number" step="any" value="{{ $value('time_value', $fields['time_value'] ?? null) }}" class="fld" dir="ltr">
            </label>
            <label class="block sm:col-span-2"><span class="lbl">{{ __('assistant.drafts.fields.time_unit') }}</span>
                <input name="time_unit" value="{{ $value('time_unit', $fields['time_unit'] ?? null) }}" maxlength="20" class="fld" dir="ltr" placeholder="s / min">
            </label>
            <label class="block sm:col-span-2"><span class="lbl">{{ __('assistant.drafts.fields.limit_text') }}</span>
                <textarea name="limit_text[ar]" rows="2" class="fld">{{ $value('limit_text.ar', $fields['limit_text']['ar'] ?? '') }}</textarea>
            </label>
            <label class="block sm:col-span-2"><span class="lbl">{{ __('assistant.drafts.fields.monitoring') }}</span>
                <textarea name="monitoring[ar]" rows="2" class="fld">{{ $value('monitoring.ar', $fields['monitoring']['ar'] ?? '') }}</textarea>
            </label>
        @endif

        <div class="sm:col-span-2 lg:col-span-4 flex gap-2">
            <button type="submit" class="btn-primary px-3! py-1.5!"><i class="fa-solid fa-floppy-disk"></i> {{ __('assistant.drafts.save_item') }}</button>
            <button type="button" @click="editing = false" class="btn-ghost px-3! py-1.5!">{{ __('common.cancel') }}</button>
        </div>
    </form>
@endif
