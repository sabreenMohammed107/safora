@php
    use App\Models\EmployeeTraining;

    $initialCourse = (string) old('training_course_id', $selectedCourse ?? '');
    $missing = [];

    foreach ($courses as $course) {
        $missing[$course->id] = $summaries->reject(fn ($row) => $row->holdsValid($course))->map(fn ($row) => $row->employee->id)->values()->all();
    }
@endphp

{{-- Group training session in the open branch: one course for many employees; one training record per attendee. --}}
<x-layouts.portal :title="__('employees.session.title')">
    <form method="POST" action="{{ route('portal.employees.session.store') }}" enctype="multipart/form-data" class="space-y-5"
          x-data="{
              course: @js($initialCourse),
              missingOnly: false,
              missing: @js($missing),
              picked: @js(array_map('intval', array_keys((array) old('attendees', [])))),
              busy: false,
              shown(id) { return ! this.missingOnly || ! this.course || (this.missing[this.course] ?? []).includes(id); },
              toggleAll(on) { this.picked = on ? @js($summaries->map(fn ($row) => $row->employee->id)->values()).filter((id) => this.shown(id)) : []; },
          }" @submit="busy = true">
        @csrf
        <section class="card p-5 space-y-4">
            <div class="flex items-start gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-teal-soft text-teal-deep"><i class="fa-solid fa-chalkboard-user text-lg"></i></span>
                <div>
                    <h1 class="font-extrabold text-lg">{{ __('employees.session.title') }}</h1>
                    <p class="text-[12.5px] text-ink/65 mt-0.5 max-w-2xl">{{ __('employees.session.intro') }}</p>
                    <p class="text-[11.5px] text-ink/50 mt-1"><i class="fa-solid fa-code-branch"></i> {{ $branch->name }}</p>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block sm:col-span-2">
                    <span class="lbl">{{ __('employees.fields.course') }} <span class="text-rose-deep">*</span></span>
                    <select name="training_course_id" class="fld" required x-model="course">
                        <option value="">{{ __('employees.session.pick_course') }}</option>
                        @foreach ($courses as $course)
                            <option value="{{ $course->id }}">{{ $course->code }} · {{ $course->name }}</option>
                        @endforeach
                    </select>
                    @error('training_course_id')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.trained_on') }} <span class="text-rose-deep">*</span></span>
                    <input type="date" name="trained_on" value="{{ old('trained_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required class="fld" dir="ltr">
                    @error('trained_on')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.expires_on') }}</span>
                    <input type="date" name="expires_on" value="{{ old('expires_on') }}" class="fld" dir="ltr">
                    <span class="block text-[11px] text-ink/55 mt-1">{{ __('employees.fields.expires_hint') }}</span>
                    @error('expires_on')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.provider') }}</span>
                    <input name="provider" value="{{ old('provider') }}" maxlength="150" class="fld">
                </label>
                <label class="block">
                    <span class="lbl">{{ __('employees.fields.trainer') }}</span>
                    <input name="trainer" value="{{ old('trainer') }}" maxlength="120" class="fld">
                </label>
                <label class="block sm:col-span-2">
                    <span class="lbl">{{ __('employees.session.attendance_file') }}</span>
                    <input type="file" name="file" accept=".pdf,image/*" class="fld py-1.5 text-[12px]">
                    @error('file')<p class="fld-error">{{ $message }}</p>@enderror
                </label>
            </div>
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4 pb-3">
                <h2 class="font-extrabold">{{ __('employees.session.attendees') }} <span class="text-[12px] text-ink/50" x-text="@js(__('employees.session.selected', ['count' => '#'])).replace('#', picked.length)"></span></h2>
                <div class="flex flex-wrap items-center gap-2 text-[12px]">
                    <label class="flex items-center gap-1.5 font-bold cursor-pointer"><input type="checkbox" x-model="missingOnly" class="accent-brand"> {{ __('employees.session.missing_only') }}</label>
                    <button type="button" class="btn-ghost px-2.5 py-1 text-[11.5px] font-bold" @click="toggleAll(true)">{{ __('employees.session.select_all') }}</button>
                    <button type="button" class="btn-ghost px-2.5 py-1 text-[11.5px] font-bold" @click="toggleAll(false)">{{ __('employees.session.clear') }}</button>
                </div>
            </div>
            @error('attendees')<p class="fld-error px-5">{{ $message }}</p>@enderror
            @if ($summaries->isEmpty())
                <p class="px-5 pb-5 text-[13px] text-ink/55">{{ __('employees.session.no_employees') }}</p>
            @else
                <ul class="divide-y divide-black/5 border-t border-black/5">
                    @foreach ($summaries as $row)
                        @php
                            $id = $row->employee->id;
                        @endphp
                        <li class="flex flex-wrap items-center gap-3 px-5 py-2.5" x-show="shown({{ $id }})">
                            <label class="flex min-w-0 flex-1 items-center gap-3 cursor-pointer">
                                <input type="checkbox" value="{{ $id }}" x-model.number="picked" class="w-4 h-4 accent-brand">
                                <span class="min-w-0">
                                    <span class="font-bold text-[13px]">{{ $row->employee->name }}</span>
                                    <span class="block text-[11px] text-ink/50"><span class="font-mono" dir="ltr">{{ $row->employee->code }}</span> · {{ collect([$row->employee->job_title, $row->employee->category->label()])->filter()->join(' · ') }}</span>
                                </span>
                            </label>
                            <template x-if="picked.includes({{ $id }})">
                                <select name="attendees[{{ $id }}]" class="fld w-32 py-1 text-[12px]">
                                    @foreach (EmployeeTraining::RESULTS as $result)
                                        <option value="{{ $result }}" @selected(old('attendees.'.$id, 'passed') === $result)>{{ __('employees.results.'.$result) }}</option>
                                    @endforeach
                                </select>
                            </template>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <a href="{{ route('portal.employees.matrix') }}" class="btn-ghost px-4 py-2 text-xs font-bold">{{ __('employees.actions.cancel') }}</a>
            <button type="submit" class="btn-primary px-4 py-2 text-xs font-bold" :disabled="busy || picked.length === 0 || ! course">
                <i class="fa-solid" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ __('employees.session.submit') }}
            </button>
        </div>
    </form>
</x-layouts.portal>
