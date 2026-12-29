@php
    use App\Models\EmployeeTraining;

    $certificateErrors = $errors->getBag('certificate')->any();
    $trainingErrors = $errors->getBag('training')->any();
    $oldTraining = fn (string $field, mixed $default = null): mixed => $trainingErrors ? old($field, $default) : $default;
    $daysLeft = fn ($date): int => (int) today()->diffInDays($date, absolute: false);
@endphp

{{-- Employee profile: details, current health certificate (+ renew), required courses, training record, certificate history. --}}
<x-layouts.portal :title="$employee->name">
    <div class="space-y-5" x-data="{ certOpen: @js($certificateErrors), trainOpen: @js($trainingErrors || ($canManage && $openCourse !== null)), course: @js((string) $oldTraining('training_course_id', $openCourse)) }">
        <section class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-teal-soft text-teal-deep"><i class="fa-solid fa-user text-xl"></i></span>
                    <div>
                        <a href="{{ route('portal.employees.index') }}" class="text-[11.5px] font-bold text-ink/50 hover:text-ink"><i class="fa-solid fa-arrow-right rtl:rotate-0 ltr:rotate-180"></i> {{ __('employees.actions.back') }}</a>
                        <h1 class="font-extrabold text-lg flex flex-wrap items-center gap-2">
                            <span class="font-mono text-[12px] text-ink/45" dir="ltr">{{ $employee->code }}</span> {{ $employee->name }}
                        </h1>
                        <p class="text-[12.5px] text-ink/65">{{ collect([$employee->job_title, $employee->category->label(), $employee->branch->name])->filter()->join(' · ') }}</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @include('portal.employees.partials.standing', ['standing' => $summary->standing])
                            @if ($employee->is_food_safety_officer)<span class="pill bg-teal-soft text-teal-deep"><i class="fa-solid fa-user-shield"></i> {{ __('employees.show.officer') }}</span>@endif
                            @unless ($employee->active)<span class="pill bg-canvas text-ink/60">{{ __('employees.show.inactive') }}</span>@endunless
                            @if ($summary->foodBlocked())<span class="pill bg-rose-soft text-rose-deep" title="{{ __('employees.flag.food_blocked_hint') }}"><i class="fa-solid fa-ban"></i> {{ __('employees.flag.food_blocked') }}</span>@endif
                            @if ($employee->user)<span class="pill bg-canvas text-ink/60"><i class="fa-solid fa-link"></i> {{ __('employees.show.linked_user', ['name' => $employee->user->name]) }}</span>@endif
                        </div>
                    </div>
                </div>
                @if ($canManage)
                    <div class="flex flex-wrap items-center gap-1.5">
                        @if ($employee->active)
                            <a href="{{ route('portal.employees.edit', $employee) }}" class="btn-ghost px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-pen"></i> {{ __('employees.actions.edit') }}</a>
                            <form method="POST" action="{{ route('portal.employees.officer', $employee) }}">
                                @csrf @method('PATCH')
                                <button class="btn-ghost px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-user-shield"></i> {{ $employee->is_food_safety_officer ? __('employees.actions.unset_officer') : __('employees.actions.set_officer') }}</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('portal.employees.status', $employee) }}" @if ($employee->active) onsubmit="return confirm(@js(__('employees.actions.confirm_deactivate')))" @endif>
                            @csrf @method('PATCH')
                            <button @class(['px-3 py-1.5 text-xs font-bold', 'btn-danger' => $employee->active, 'btn-primary' => ! $employee->active])>
                                <i class="fa-solid {{ $employee->active ? 'fa-user-slash' : 'fa-user-check' }}"></i> {{ $employee->active ? __('employees.actions.deactivate') : __('employees.actions.reactivate') }}
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        </section>

        <div class="grid gap-5 lg:grid-cols-3">
            <section class="card p-5">
                <h2 class="font-extrabold">{{ __('employees.show.basics') }}</h2>
                <dl class="mt-3 space-y-2 text-[13px]">
                    @foreach ([
                        'category' => $employee->category->label(),
                        'handles_food' => $employee->handles_food ? __('employees.yes') : __('employees.no'),
                        'hired_on' => $employee->hired_on?->toDateString(),
                        'nationality' => $employee->nationality,
                        'phone' => $employee->phone,
                        'national_id' => $employee->maskedNationalId(),
                    ] as $field => $value)
                        <div class="flex justify-between gap-3 border-b border-black/5 pb-1.5">
                            <dt class="text-ink/55">{{ __('employees.fields.'.$field) }}</dt>
                            <dd class="font-bold text-end" @if (in_array($field, ['phone', 'national_id', 'hired_on'], true)) dir="ltr" @endif>{{ $value ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($employee->notes)<p class="mt-3 text-[12px] text-ink/65 whitespace-pre-line">{{ $employee->notes }}</p>@endif
            </section>

            <section class="card p-5 lg:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-extrabold"><i class="fa-solid fa-notes-medical text-teal"></i> {{ __('employees.show.certificate') }}</h2>
                    @if ($canManage && $employee->active)
                        <button type="button" class="btn-primary px-3 py-1.5 text-xs font-bold" @click="certOpen = true"><i class="fa-solid fa-rotate"></i> {{ $summary->certificate ? __('employees.actions.renew') : __('employees.actions.add_certificate') }}</button>
                    @endif
                </div>
                @if ($summary->certificate)
                    @php
                        $certificate = $summary->certificate;
                        $left = $daysLeft($certificate->expires_on);
                    @endphp
                    <div class="mt-3 grid gap-3 sm:grid-cols-4">
                        <div class="rounded-xl bg-canvas px-4 py-3"><p class="text-[11px] font-bold text-ink/60">{{ __('employees.fields.certificate_number') }}</p><p class="font-mono font-bold mt-0.5" dir="ltr">{{ $certificate->number }}</p></div>
                        <div class="rounded-xl bg-canvas px-4 py-3"><p class="text-[11px] font-bold text-ink/60">{{ __('employees.fields.issuer') }}</p><p class="font-bold mt-0.5">{{ $certificate->issuer ?: '—' }}</p></div>
                        <div class="rounded-xl bg-canvas px-4 py-3"><p class="text-[11px] font-bold text-ink/60">{{ __('employees.fields.expires_on') }}</p><p class="font-mono font-bold mt-0.5" dir="ltr">{{ $certificate->expires_on->toDateString() }}</p></div>
                        <div class="rounded-xl bg-canvas px-4 py-3">
                            <p class="text-[11px] font-bold text-ink/60">{{ __('employees.columns.status') }}</p>
                            <p class="mt-1">@include('portal.employees.partials.standing', ['standing' => $summary->certificateStanding, 'text' => $left >= 0 ? __('employees.show.days_left', ['days' => $left]) : __('employees.show.days_ago', ['days' => -$left])])</p>
                        </div>
                    </div>
                @else
                    <p class="mt-3 rounded-xl bg-rose-soft px-4 py-3 text-[13px] font-bold text-rose-deep"><i class="fa-solid fa-circle-exclamation"></i> {{ __('employees.empty.certificates') }}</p>
                @endif

                <h3 class="mt-5 font-extrabold text-[14px]">{{ __('employees.show.required') }} <span class="text-[11.5px] font-bold text-ink/50">· {{ __('employees.show.held', ['held' => $summary->heldCount(), 'required' => $summary->requiredCount()]) }}</span></h3>
                <p class="text-[11.5px] text-ink/55">{{ __('employees.show.required_hint') }}</p>
                <ul class="mt-2 grid gap-2 sm:grid-cols-2">
                    @foreach ($summary->courses as $courseId => $row)
                        <li class="flex items-center gap-2 rounded-lg border border-black/5 px-3 py-2">
                            <i class="fa-solid {{ $row['standing']->icon() }} {{ $row['standing']->isProblem() ? 'text-rose' : ($row['standing']->value === 'expiring' ? 'text-amber-deep' : 'text-emerald') }}"></i>
                            <div class="min-w-0 flex-1">
                                <p class="font-bold text-[12.5px] truncate">{{ $row['course']->name }} @unless ($row['required'])<span class="text-[10.5px] text-ink/45">({{ __('employees.audiences.optional') }})</span>@endunless</p>
                                <p class="text-[11px] text-ink/55">{{ $row['training'] ? $row['training']->trained_on->toDateString().($row['training']->expires_on ? ' → '.$row['training']->expires_on->toDateString() : '') : $row['standing']->label() }}</p>
                            </div>
                            @if ($canManage && $employee->active)
                                <button type="button" class="btn-ghost px-2 py-1 text-[11px] font-bold" @click="course = '{{ $courseId }}'; trainOpen = true"><i class="fa-solid fa-plus"></i> {{ __('employees.actions.record') }}</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4 pb-3">
                <h2 class="font-extrabold"><i class="fa-solid fa-graduation-cap text-teal"></i> {{ __('employees.show.trainings') }}</h2>
                @if ($canManage && $employee->active)
                    <button type="button" class="btn-primary px-3 py-1.5 text-xs font-bold" @click="course = ''; trainOpen = true"><i class="fa-solid fa-plus"></i> {{ __('employees.actions.add_training') }}</button>
                @endif
            </div>
            @if ($trainings->isEmpty())
                <p class="px-5 pb-5 text-[13px] text-ink/55">{{ __('employees.empty.trainings') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-[12.5px]">
                        <thead><tr class="bg-canvas/60 text-[11px] font-extrabold text-ink/60">
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.course') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.trained_on') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.provider') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.training_certificate') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.result') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.expires_on') }}</th>
                            <th class="px-4 py-2"></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($trainings as $training)
                                <tr class="border-t border-black/5">
                                    <td class="px-4 py-2 font-bold">{{ $training->course->name }} @if ($training->session_code)<span class="block text-[10.5px] font-mono text-ink/45" dir="ltr">{{ $training->session_code }}</span>@endif</td>
                                    <td class="px-4 py-2 font-mono" dir="ltr">{{ $training->trained_on->toDateString() }}</td>
                                    <td class="px-4 py-2">{{ collect([$training->provider, $training->trainer])->filter()->join(' · ') ?: '—' }}</td>
                                    <td class="px-4 py-2 font-mono" dir="ltr">{{ $training->certificate_number ?: '—' }}</td>
                                    <td class="px-4 py-2">
                                        <span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $training->result === 'passed', 'bg-rose-soft text-rose-deep' => $training->result === 'failed', 'bg-canvas text-ink/65' => $training->result === 'attended'])>{{ __('employees.results.'.$training->result) }}</span>
                                        @if ($training->score)<span class="text-[11px] text-ink/55">{{ $training->score }}</span>@endif
                                    </td>
                                    <td class="px-4 py-2 font-mono" dir="ltr">{{ $training->expires_on?->toDateString() ?? '∞' }}</td>
                                    <td class="px-4 py-2 text-end whitespace-nowrap">
                                        @if ($training->file_path)
                                            <a href="{{ route('portal.employees.trainings.file', [$employee, $training]) }}" target="_blank" class="btn-ghost px-2 py-1 text-[11px] font-bold"><i class="fa-solid fa-paperclip"></i> {{ __('employees.actions.open_file') }}</a>
                                        @endif
                                        @if ($canManage && $employee->active)
                                            <form method="POST" action="{{ route('portal.employees.trainings.destroy', [$employee, $training]) }}" class="inline" onsubmit="return confirm(@js(__('employees.actions.confirm_delete')))">
                                                @csrf @method('DELETE')
                                                <button class="btn-ghost px-2 py-1 text-[11px] text-rose-deep" aria-label="{{ __('employees.actions.delete') }}"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($certificates->count() > 0)
            <section class="card overflow-hidden">
                <h2 class="font-extrabold px-5 pt-4 pb-3">{{ __('employees.show.history') }}</h2>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-[12.5px]">
                        <thead><tr class="bg-canvas/60 text-[11px] font-extrabold text-ink/60">
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.certificate_number') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.issuer') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.issued_on') }}</th>
                            <th class="px-4 py-2 text-start">{{ __('employees.fields.expires_on') }}</th>
                            <th class="px-4 py-2"></th>
                        </tr></thead>
                        <tbody>
                            @foreach ($certificates as $item)
                                <tr class="border-t border-black/5">
                                    <td class="px-4 py-2 font-mono font-bold" dir="ltr">{{ $item->number }}</td>
                                    <td class="px-4 py-2">{{ $item->issuer ?: '—' }}</td>
                                    <td class="px-4 py-2 font-mono" dir="ltr">{{ $item->issued_on?->toDateString() ?? '—' }}</td>
                                    <td class="px-4 py-2 font-mono" dir="ltr">{{ $item->expires_on->toDateString() }}</td>
                                    <td class="px-4 py-2 text-end whitespace-nowrap">
                                        @if ($item->file_path)
                                            <a href="{{ route('portal.employees.certificates.file', [$employee, $item]) }}" target="_blank" class="btn-ghost px-2 py-1 text-[11px] font-bold"><i class="fa-solid fa-paperclip"></i> {{ __('employees.actions.open_file') }}</a>
                                        @endif
                                        @if ($canManage && $employee->active)
                                            <form method="POST" action="{{ route('portal.employees.certificates.destroy', [$employee, $item]) }}" class="inline" onsubmit="return confirm(@js(__('employees.actions.confirm_delete')))">
                                                @csrf @method('DELETE')
                                                <button class="btn-ghost px-2 py-1 text-[11px] text-rose-deep" aria-label="{{ __('employees.actions.delete') }}"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($canManage && $employee->active)
            {{-- Health certificate dialog (add or renew). --}}
            <div x-show="certOpen" x-cloak class="fixed inset-0 z-[75] flex items-center justify-center p-4 bg-black/50" @keydown.escape.window="certOpen = false" role="dialog" aria-modal="true" aria-labelledby="cert-title">
                <form method="POST" action="{{ route('portal.employees.certificates.store', $employee) }}" enctype="multipart/form-data" @click.outside="certOpen = false"
                      class="bg-white rounded-2xl w-full max-w-3xl max-h-[90vh] overflow-y-auto p-5 space-y-4" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <div>
                        <h2 id="cert-title" class="font-extrabold">{{ $summary->certificate ? __('employees.actions.renew') : __('employees.actions.add_certificate') }} — {{ $employee->name }}</h2>
                        <p class="text-[12px] text-ink/60">{{ __('employees.form.no_medical') }}</p>
                    </div>
                    @include('portal.employees.partials.certificate-fields', ['prefix' => null, 'fileName' => 'file', 'required' => true, 'bag' => 'certificate'])
                    <div class="flex justify-end gap-2 border-t border-black/5 pt-3">
                        <button type="button" class="btn-ghost px-4 py-2 text-xs font-bold" @click="certOpen = false">{{ __('employees.actions.cancel') }}</button>
                        <button class="btn-primary px-4 py-2 text-xs font-bold" :disabled="busy"><i class="fa-solid" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ __('employees.actions.save') }}</button>
                    </div>
                </form>
            </div>

            {{-- Training dialog (course preselected from the checklist or the matrix). --}}
            <div x-show="trainOpen" x-cloak class="fixed inset-0 z-[75] flex items-center justify-center p-4 bg-black/50" @keydown.escape.window="trainOpen = false" role="dialog" aria-modal="true" aria-labelledby="training-title">
                <form method="POST" action="{{ route('portal.employees.trainings.store', $employee) }}" enctype="multipart/form-data" @click.outside="trainOpen = false"
                      class="bg-white rounded-2xl w-full max-w-3xl max-h-[90vh] overflow-y-auto p-5 space-y-4" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <h2 id="training-title" class="font-extrabold">{{ __('employees.actions.add_training') }} — {{ $employee->name }}</h2>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="block sm:col-span-2 lg:col-span-3">
                            <span class="lbl">{{ __('employees.fields.course') }} <span class="text-rose-deep">*</span></span>
                            <select name="training_course_id" class="fld" required x-model="course">
                                <option value="">—</option>
                                @foreach ($courses as $course)
                                    <option value="{{ $course->id }}">{{ $course->code }} · {{ $course->name }} ({{ $course->expires() ? __('employees.courses.months', ['count' => $course->validity_months]) : __('employees.fields.validity_none') }})</option>
                                @endforeach
                            </select>
                            @error('training_course_id', 'training')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.trained_on') }} <span class="text-rose-deep">*</span></span>
                            <input type="date" name="trained_on" value="{{ $oldTraining('trained_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required class="fld" dir="ltr">
                            @error('trained_on', 'training')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.result') }} <span class="text-rose-deep">*</span></span>
                            <select name="result" class="fld">
                                @foreach (EmployeeTraining::RESULTS as $result)
                                    <option value="{{ $result }}" @selected($oldTraining('result', 'passed') === $result)>{{ __('employees.results.'.$result) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.score') }}</span>
                            <input name="score" value="{{ $oldTraining('score') }}" maxlength="32" class="fld">
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.provider') }}</span>
                            <input name="provider" value="{{ $oldTraining('provider') }}" maxlength="150" class="fld">
                            @error('provider', 'training')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.trainer') }}</span>
                            <input name="trainer" value="{{ $oldTraining('trainer') }}" maxlength="120" class="fld">
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.training_certificate') }}</span>
                            <input name="certificate_number" value="{{ $oldTraining('certificate_number') }}" maxlength="64" class="fld font-mono" dir="ltr">
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.expires_on') }}</span>
                            <input type="date" name="expires_on" value="{{ $oldTraining('expires_on') }}" class="fld" dir="ltr">
                            <span class="block text-[11px] text-ink/55 mt-1">{{ __('employees.fields.expires_hint') }}</span>
                            @error('expires_on', 'training')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                        <label class="block sm:col-span-2">
                            <span class="lbl">{{ __('employees.fields.file') }}</span>
                            <input type="file" name="file" accept=".pdf,image/*" class="fld py-1.5 text-[12px]">
                            @error('file', 'training')<p class="fld-error">{{ $message }}</p>@enderror
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 border-t border-black/5 pt-3">
                        <button type="button" class="btn-ghost px-4 py-2 text-xs font-bold" @click="trainOpen = false">{{ __('employees.actions.cancel') }}</button>
                        <button class="btn-primary px-4 py-2 text-xs font-bold" :disabled="busy"><i class="fa-solid" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ __('employees.actions.save') }}</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</x-layouts.portal>
