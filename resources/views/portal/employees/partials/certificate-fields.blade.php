{{-- Health certificate fields. $prefix: null (plain names, the certificate dialog) or 'certificate' (certificate[number]… on the add-employee form); $fileName; $required; $bag (error bag, default 'default'). --}}
@php
    $name = fn (string $field): string => $prefix ? $prefix.'['.$field.']' : $field;
    $key = fn (string $field): string => $prefix ? $prefix.'.'.$field : $field;
    $bag ??= 'default';
    $old = fn (string $field): mixed => $bag === 'default' || $errors->getBag($bag)->any() ? old($key($field)) : null;
@endphp
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <label class="block">
        <span class="lbl">{{ __('employees.fields.certificate_number') }} @if ($required)<span class="text-rose-deep">*</span>@endif</span>
        <input name="{{ $name('number') }}" value="{{ $old('number') }}" maxlength="64" @required($required) class="fld font-mono" dir="ltr">
        @error($key('number'), $bag)<p class="fld-error">{{ $message }}</p>@enderror
    </label>
    <label class="block">
        <span class="lbl">{{ __('employees.fields.issuer') }}</span>
        <input name="{{ $name('issuer') }}" value="{{ $old('issuer') }}" maxlength="120" class="fld">
        @error($key('issuer'), $bag)<p class="fld-error">{{ $message }}</p>@enderror
    </label>
    <label class="block">
        <span class="lbl">{{ __('employees.fields.issued_on') }}</span>
        <input type="date" name="{{ $name('issued_on') }}" value="{{ $old('issued_on') }}" max="{{ today()->toDateString() }}" class="fld" dir="ltr">
        @error($key('issued_on'), $bag)<p class="fld-error">{{ $message }}</p>@enderror
    </label>
    <label class="block">
        <span class="lbl">{{ __('employees.fields.expires_on') }} @if ($required)<span class="text-rose-deep">*</span>@endif</span>
        <input type="date" name="{{ $name('expires_on') }}" value="{{ $old('expires_on') }}" @required($required) class="fld" dir="ltr">
        @error($key('expires_on'), $bag)<p class="fld-error">{{ $message }}</p>@enderror
    </label>
    <label class="block sm:col-span-2 lg:col-span-4">
        <span class="lbl">{{ __('employees.fields.file') }}</span>
        <input type="file" name="{{ $fileName }}" accept=".pdf,image/*" class="fld py-1.5 text-[12px]">
        @error($fileName, $bag)<p class="fld-error">{{ $message }}</p>@enderror
    </label>
</div>
