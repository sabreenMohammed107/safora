@php
    use App\Enums\EmployeeCategory;

    $editing = $employee->exists;
    $title = $editing ? __('employees.form.edit_title', ['name' => $employee->name]) : __('employees.form.new_title');
@endphp

{{-- Add or edit an employee of the open branch; on creation the first health certificate may be entered too. --}}
<x-layouts.portal :title="$title">
    <form method="POST" action="{{ $editing ? route('portal.employees.update', $employee) : route('portal.employees.store') }}" enctype="multipart/form-data"
          class="card p-5 space-y-5" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-teal-soft text-teal-deep"><i class="fa-solid fa-user-plus text-lg"></i></span>
                <div>
                    <h1 class="font-extrabold text-lg">{{ $title }}</h1>
                    <p class="text-[12.5px] text-ink/65 mt-0.5 max-w-2xl">{{ __('employees.form.intro') }}</p>
                </div>
            </div>
            <span class="pill bg-canvas text-ink/70"><i class="fa-solid fa-code-branch"></i> {{ $branch->name }}</span>
        </div>

        <fieldset class="space-y-4">
            <legend class="font-extrabold text-[14px]">{{ __('employees.form.basics') }}</legend>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block lg:col-span-2">
                    <span class="lbl">{{ __('employees.fields.name') }} <span class="text-rose-deep">*</span></span>
                    <input name="name" value="{{ old('name', $employee->name) }}" maxlength="150" required class="fld">
                    @error('name')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.job_title') }}</span>
                    <input name="job_title" value="{{ old('job_title', $employee->job_title) }}" maxlength="120" class="fld">
                    @error('job_title')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.category') }} <span class="text-rose-deep">*</span></span>
                    <select name="category" class="fld" required>
                        @foreach (EmployeeCategory::cases() as $category)
                            <option value="{{ $category->value }}" @selected(old('category', $employee->category?->value) === $category->value)>{{ $category->label() }}</option>
                        @endforeach
                    </select>
                    @error('category')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="flex items-center gap-2 pt-6 text-[13px] font-bold cursor-pointer select-none">
                    <input type="hidden" name="handles_food" value="0">
                    <input type="checkbox" name="handles_food" value="1" class="w-4 h-4 accent-brand" @checked(old('handles_food', $employee->handles_food))>
                    <i class="fa-solid fa-utensils text-brand"></i> {{ __('employees.fields.handles_food') }}
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.hired_on') }}</span>
                    <input type="date" name="hired_on" value="{{ old('hired_on', $employee->hired_on?->toDateString()) }}" max="{{ today()->toDateString() }}" class="fld" dir="ltr">
                    @error('hired_on')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.nationality') }}</span>
                    <input name="nationality" value="{{ old('nationality', $employee->nationality) }}" maxlength="80" class="fld">
                    @error('nationality')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.phone') }}</span>
                    <input name="phone" value="{{ old('phone', $employee->phone) }}" maxlength="32" class="fld" dir="ltr" inputmode="tel">
                    @error('phone')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.national_id') }}</span>
                    <input name="national_id" value="" maxlength="20" class="fld font-mono" dir="ltr" autocomplete="off">
                    <span class="block text-[11.5px] text-ink/55 mt-1">
                        {{ $editing && $employee->maskedNationalId() ? __('employees.fields.national_id_keep', ['masked' => $employee->maskedNationalId()]) : __('employees.fields.national_id_hint') }}
                    </span>
                    @error('national_id')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block sm:col-span-2 lg:col-span-1">
                    <span class="lbl">{{ __('employees.fields.user') }}</span>
                    <select name="client_user_id" class="fld">
                        <option value="">{{ __('employees.fields.user_none') }}</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected((int) old('client_user_id', $employee->client_user_id) === $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                    @error('client_user_id')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block sm:col-span-2 lg:col-span-3">
                    <span class="lbl">{{ __('employees.fields.notes') }}</span>
                    <textarea name="notes" rows="2" maxlength="2000" class="fld">{{ old('notes', $employee->notes) }}</textarea>
                    @error('notes')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
            </div>
        </fieldset>

        @unless ($editing)
            <fieldset class="space-y-3 border-t border-black/5 pt-4">
                <legend class="font-extrabold text-[14px]"><i class="fa-solid fa-notes-medical text-teal"></i> {{ __('employees.form.first_certificate') }}</legend>
                <p class="text-[12px] text-ink/60">{{ __('employees.form.first_certificate_hint') }} {{ __('employees.form.no_medical') }}</p>
                @include('portal.employees.partials.certificate-fields', ['prefix' => 'certificate', 'fileName' => 'certificate_file', 'required' => false])
            </fieldset>
        @endunless

        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-black/5 pt-4">
            <a href="{{ $editing ? route('portal.employees.show', $employee) : route('portal.employees.index') }}" class="btn-ghost px-4 py-2 text-xs font-bold">{{ __('employees.actions.cancel') }}</a>
            <button type="submit" class="btn-primary px-4 py-2 text-xs font-bold" :disabled="busy">
                <i class="fa-solid" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ __('employees.actions.save') }}
            </button>
        </div>
    </form>
</x-layouts.portal>
