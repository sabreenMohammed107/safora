{{-- Course table (portal courses screen). Expects $courses, $used (course id => records), $editable. --}}
<div class="overflow-x-auto">
    <table class="w-full min-w-[640px] text-[12.5px]">
        <thead><tr class="bg-canvas/60 text-[11px] font-extrabold text-ink/60">
            <th class="px-4 py-2 text-start">{{ __('employees.fields.code') }}</th>
            <th class="px-4 py-2 text-start">{{ __('employees.fields.course_name') }}</th>
            <th class="px-4 py-2 text-start">{{ __('employees.fields.validity_months') }}</th>
            <th class="px-4 py-2 text-start">{{ __('employees.fields.audience') }}</th>
            <th class="px-4 py-2 text-start">{{ __('employees.admin.used') }}</th>
            <th class="px-4 py-2"></th>
        </tr></thead>
        <tbody>
            @foreach ($courses as $course)
                <tr @class(['border-t border-black/5', 'opacity-60' => ! $course->active])>
                    <td class="px-4 py-2 font-mono font-bold" dir="ltr">{{ $course->code }}</td>
                    <td class="px-4 py-2 font-bold">{{ $course->name }} @unless ($course->active)<span class="pill bg-canvas text-ink/55">{{ __('employees.courses.inactive') }}</span>@endunless</td>
                    <td class="px-4 py-2">{{ $course->expires() ? __('employees.courses.months', ['count' => $course->validity_months]) : __('employees.fields.validity_none') }}</td>
                    <td class="px-4 py-2"><span @class(['pill', 'bg-teal-soft text-teal-deep' => $course->audience->value !== 'optional', 'bg-canvas text-ink/60' => $course->audience->value === 'optional'])>{{ $course->audience->label() }}</span></td>
                    <td class="px-4 py-2 font-mono">{{ $used[$course->id] ?? 0 }}</td>
                    <td class="px-4 py-2 text-end">
                        @if ($editable)
                            <button type="button" class="btn-ghost px-2.5 py-1 text-[11px] font-bold"
                                    @click="edit = @js(['id' => $course->id, 'code' => $course->code, 'name' => ['ar' => $course->getTranslation('name', 'ar', false), 'en' => $course->getTranslation('name', 'en', false)], 'validity_months' => $course->validity_months, 'audience' => $course->audience->value, 'active' => $course->active])">
                                <i class="fa-solid fa-pen"></i> {{ __('employees.actions.edit') }}
                            </button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
