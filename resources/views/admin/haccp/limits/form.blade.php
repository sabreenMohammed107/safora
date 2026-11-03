@php
    use App\Enums\ProgramStatus;
    use App\Models\HaccpCriticalLimit;

    $editing = $limit->exists;
@endphp

<x-layouts.admin :title="$limit->code" :eyebrow="'CRITICAL LIMITS · '.$limit->code" :heading="$editing ? $limit->product : __('library.limits.new')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.limits.index') }}" class="hover:text-ink">{{ __('admin.nav.critical_limits') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink font-mono">{{ $limit->code }}</span>
    </x-slot:breadcrumbs>

    <form method="POST" action="{{ $editing ? route('admin.haccp.limits.update', $limit) : route('admin.haccp.limits.store') }}" class="space-y-5 max-w-5xl"
          x-data="{ operator: @js(old('operator', $limit->operator)) }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <section class="card p-5 space-y-4">
            <div class="grid sm:grid-cols-3 gap-4">
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.sector') }} *</span>
                    <input name="sector" list="limit-sectors" value="{{ old('sector', $limit->sector) }}" required maxlength="64" class="fld" dir="ltr">
                    <datalist id="limit-sectors">@foreach ($sectors as $sector)<option value="{{ $sector }}">@endforeach</datalist>
                    @error('sector')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.control_class') }} *</span>
                    <input name="control_class" list="limit-classes" value="{{ old('control_class', $limit->control_class) }}" required maxlength="32" class="fld" dir="ltr">
                    <datalist id="limit-classes">@foreach ($classes as $class)<option value="{{ $class }}">@endforeach</datalist>
                    @error('control_class')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.common.status') }} *</span>
                    <select name="status" class="fld">
                        @foreach (ProgramStatus::cases() as $status)<option value="{{ $status->value }}" @selected(old('status', $limit->status?->value) === $status->value)>{{ $status->label() }}</option>@endforeach
                    </select>
                </label>
            </div>
            @include('admin.haccp.library.translated-field', ['name' => 'product', 'label' => __('library.limits.fields.product'), 'model' => $limit, 'required' => true])
            @include('admin.haccp.library.translated-field', ['name' => 'step', 'label' => __('library.limits.fields.step'), 'model' => $limit, 'required' => true])
        </section>

        <section class="card p-5 space-y-4">
            @include('admin.haccp.library.translated-field', ['name' => 'parameter', 'label' => __('library.limits.fields.parameter'), 'model' => $limit, 'required' => true, 'max' => 120])
            <div class="grid sm:grid-cols-3 lg:grid-cols-6 gap-4">
                <label class="block sm:col-span-2">
                    <span class="lbl">{{ __('library.limits.fields.operator') }} *</span>
                    <select name="operator" x-model="operator" class="fld">
                        @foreach (HaccpCriticalLimit::OPERATORS as $operator)<option value="{{ $operator }}">{{ __('library.limits.operators.'.$operator) }}</option>@endforeach
                    </select>
                </label>
                <label class="block" x-show="operator !== 'validated'">
                    <span class="lbl">{{ __('library.limits.fields.value_min') }} *</span>
                    <input type="number" step="any" name="value_min" value="{{ old('value_min', $limit->value_min) }}" class="fld font-mono" dir="ltr">
                    @error('value_min')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block" x-show="['range', 'transition', '<=', '>='].includes(operator)">
                    <span class="lbl">{{ __('library.limits.fields.value_max') }}</span>
                    <input type="number" step="any" name="value_max" value="{{ old('value_max', $limit->value_max) }}" class="fld font-mono" dir="ltr">
                    @error('value_max')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.unit') }}</span>
                    <input name="unit" value="{{ old('unit', $limit->unit) }}" maxlength="32" class="fld font-mono" dir="ltr">
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.time_value') }}</span>
                    <div class="flex gap-1">
                        <input type="number" step="any" min="0" name="time_value" value="{{ old('time_value', $limit->time_value) }}" class="fld font-mono" dir="ltr">
                        <select name="time_unit" class="fld w-20" aria-label="{{ __('library.limits.fields.time_unit') }}">
                            <option value="">—</option>
                            @foreach (['s', 'min', 'h', 'day'] as $unit)<option value="{{ $unit }}" @selected(old('time_unit', $limit->time_unit) === $unit)>{{ $unit }}</option>@endforeach
                        </select>
                    </div>
                    @error('time_unit')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
            </div>
            @include('admin.haccp.library.translated-field', ['name' => 'critical_text', 'label' => __('library.limits.fields.critical_text'), 'model' => $limit, 'required' => true, 'long' => true, 'max' => 1000])
            @include('admin.haccp.library.translated-field', ['name' => 'note', 'label' => __('library.limits.fields.note'), 'model' => $limit, 'long' => true, 'max' => 1000])
        </section>

        <section class="card p-5 space-y-4">
            <div class="grid sm:grid-cols-3 gap-4">
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.hazard_class') }}</span>
                    <select name="hazard_class" class="fld">
                        <option value="">—</option>
                        @foreach (__('library.limits.hazard_classes') as $class => $classLabel)<option value="{{ $class }}" @selected(old('hazard_class', $limit->hazard_class) === $class)>{{ $classLabel }}</option>@endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.hazard_code') }}</span>
                    <input name="hazard_code" value="{{ old('hazard_code', $limit->hazard_code) }}" maxlength="16" class="fld font-mono" dir="ltr">
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.auto_use') }}</span>
                    <input name="auto_use" value="{{ old('auto_use', $limit->auto_use) }}" maxlength="100" class="fld" dir="ltr">
                </label>
            </div>
            @include('admin.haccp.library.translated-field', ['name' => 'hazard_name', 'label' => __('library.limits.fields.hazard_name'), 'model' => $limit, 'max' => 120])
            <div class="grid sm:grid-cols-2 gap-4">
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.reference') }}</span>
                    <input name="reference" value="{{ old('reference', $limit->reference) }}" maxlength="500" class="fld" dir="ltr">
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.effective') }}</span>
                    <input name="effective" value="{{ old('effective', $limit->effective) }}" maxlength="255" class="fld" dir="ltr">
                </label>
                <label class="block">
                    <span class="lbl">{{ __('library.limits.fields.source_url') }}</span>
                    <input type="url" name="source_url" value="{{ old('source_url', $limit->source_url) }}" maxlength="500" class="fld" dir="ltr">
                    @error('source_url')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="flex items-center gap-2 text-[13px] font-bold self-end pb-2">
                    <input type="hidden" name="validation_required" value="0">
                    <input type="checkbox" name="validation_required" value="1" @checked(old('validation_required', $limit->validation_required)) class="accent-brand">
                    {{ __('library.limits.fields.validation_required') }}
                </label>
            </div>
        </section>

        <div class="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 px-5 py-3 rounded-2xl border border-black/5 bg-white/95 backdrop-blur shadow-sm">
            @if ($editing && $limit->control_points_count)
                <p class="text-[12px] text-teal-deep font-bold">{{ trans_choice('library.limits.linked_points', $limit->control_points_count, ['count' => $limit->control_points_count]) }}</p>
            @endif
            <div class="ms-auto flex gap-2">
                <a href="{{ route('admin.haccp.limits.index') }}" class="btn-ghost">{{ __('library.common.cancel') }}</a>
                <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
            </div>
        </div>
    </form>

    @if ($editing)
        <form method="POST" action="{{ route('admin.haccp.limits.destroy', $limit) }}" class="max-w-5xl flex justify-end" onsubmit="return confirm(@js(__('library.common.delete_confirm', ['name' => $limit->code])))">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
        </form>
    @endif
</x-layouts.admin>
