{{-- Fields of one process step. Expects $step (null when adding), $steps (the flow's steps) and $stepTypes. --}}
@php($isNew = $step === null)

<label class="block"><span class="lbl">{{ __('flows.fields.name') }} *</span>
    <input name="name" value="{{ $isNew ? old('name') : $step->name }}" required maxlength="150" class="fld"></label>
<label class="block"><span class="lbl">{{ __('flows.fields.step_type') }}</span>
    <select name="step_type_id" class="fld">
        <option value="">{{ __('flows.fields.none') }}</option>
        @foreach ($stepTypes as $stepType)<option value="{{ $stepType->id }}" @selected((string) ($isNew ? old('step_type_id') : $step->step_type_id) === (string) $stepType->id)>{{ $stepType->name }}</option>@endforeach
    </select></label>
<label class="block"><span class="lbl">{{ __('flows.fields.description') }}</span>
    <textarea name="description" rows="2" maxlength="1000" class="fld">{{ $isNew ? old('description') : $step->description }}</textarea></label>
<label class="block"><span class="lbl">{{ __('flows.fields.inputs') }}</span>
    <input name="inputs" value="{{ $isNew ? old('inputs') : $step->inputs }}" maxlength="1000" class="fld"></label>
<label class="block"><span class="lbl">{{ __('flows.fields.outputs') }}</span>
    <input name="outputs" value="{{ $isNew ? old('outputs') : $step->outputs }}" maxlength="1000" class="fld"></label>
<label class="block"><span class="lbl">{{ __('flows.fields.rework_to') }}</span>
    <select name="rework_to_step_id" class="fld">
        <option value="">{{ __('flows.fields.none') }}</option>
        @foreach ($steps as $other)
            @continue(! $isNew && $other->is($step))
            <option value="{{ $other->id }}" @selected((string) ($isNew ? old('rework_to_step_id') : $step->rework_to_step_id) === (string) $other->id)>{{ $other->sequence }} · {{ $other->name }}</option>
        @endforeach
    </select></label>
