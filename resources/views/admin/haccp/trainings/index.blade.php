@php
    use App\Enums\TrainingAudience;
@endphp

{{-- HACCP center «الدورات التدريبية»: SAFORA's course library for the portal's employees register, and the expiry alert window. --}}
<x-layouts.admin :title="__('employees.admin.title')" eyebrow="HACCP · TRAINING" :heading="__('employees.admin.title')" :intro="__('employees.admin.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.haccp.programs.index') }}" class="hover:text-ink">{{ __('admin.nav.haccp_center') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('admin.nav.trainings') }}</span>
    </x-slot:breadcrumbs>

    <div class="space-y-5" x-data="{ edit: null, blank: { id: null, code: '', name: { ar: '', en: '' }, validity_months: 12, audience: 'everyone', sort_order: {{ (int) $courses->max('sort_order') + 1 }}, active: true } }">
        <form method="POST" action="{{ route('admin.haccp.trainings.settings') }}" class="card p-5 flex flex-wrap items-end gap-4">
            @csrf @method('PUT')
            <label class="block">
                <span class="lbl">{{ __('employees.admin.alert_days') }}</span>
                <input type="number" name="alert_days" min="1" max="180" value="{{ old('alert_days', $alertDays) }}" required class="fld w-32 font-mono" dir="ltr">
                @error('alert_days')<p class="fld-error">{{ $message }}</p>@enderror
            </label>
            <p class="flex-1 min-w-[240px] text-[12px] text-ink/60 pb-2">{{ __('employees.admin.alert_days_hint') }}</p>
            <button class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('employees.actions.save') }}</button>
        </form>

        <section class="card">
            <div class="flex items-center justify-between gap-2 px-4 pt-4 pb-3">
                <h2 class="font-extrabold">{{ __('employees.courses.library') }} <span class="font-mono text-[12px] text-ink/50">{{ $courses->count() }}</span></h2>
                <button type="button" class="btn-primary" @click="edit = JSON.parse(JSON.stringify(blank))"><i class="fa-solid fa-plus"></i> {{ __('employees.actions.new_course') }}</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-[13px] min-w-[720px]">
                    <thead><tr class="text-[11px] font-extrabold text-ink/60 bg-canvas/60">
                        <th class="px-4 py-2 text-start">{{ __('reference.fields.sort_order') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('employees.fields.code') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('employees.fields.course_name') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('employees.fields.validity_months') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('employees.fields.audience') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('employees.admin.used') }}</th>
                        <th class="px-4 py-2 text-start">{{ __('library.common.status') }}</th>
                        <th class="px-4 py-2"></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($courses as $course)
                            <tr class="border-t border-black/5">
                                <td class="px-4 py-2.5 font-mono text-ink/60">{{ $course->sort_order }}</td>
                                <td class="px-4 py-2.5 font-mono text-[12px] font-bold whitespace-nowrap" dir="ltr">{{ $course->code }}</td>
                                <td class="px-4 py-2.5">
                                    <span class="font-bold">{{ $course->getTranslation('name', 'ar', false) }}</span>
                                    <span class="block text-[11.5px] text-ink/55" dir="ltr">{{ $course->getTranslation('name', 'en', false) }}</span>
                                </td>
                                <td class="px-4 py-2.5">{{ $course->expires() ? __('employees.courses.months', ['count' => $course->validity_months]) : __('employees.fields.validity_none') }}</td>
                                <td class="px-4 py-2.5"><span @class(['pill', 'bg-teal-soft text-teal-deep' => $course->audience !== TrainingAudience::Optional, 'bg-canvas text-ink/60' => $course->audience === TrainingAudience::Optional])>{{ $course->audience->label() }}</span></td>
                                <td class="px-4 py-2.5 font-mono">{{ $used[$course->id] ?? 0 }}</td>
                                <td class="px-4 py-2.5"><span @class(['pill', 'bg-emerald-soft text-emerald-deep' => $course->active, 'bg-canvas text-ink/55' => ! $course->active])>{{ $course->active ? __('common.active') : __('common.inactive') }}</span></td>
                                <td class="px-4 py-2.5 text-end">
                                    <button type="button" class="btn-ghost px-2.5!" aria-label="{{ __('employees.admin.edit', ['code' => $course->code]) }}"
                                            @click="edit = @js(['id' => $course->id, 'code' => $course->code, 'name' => ['ar' => $course->getTranslation('name', 'ar', false), 'en' => $course->getTranslation('name', 'en', false)], 'validity_months' => $course->validity_months, 'audience' => $course->audience->value, 'sort_order' => $course->sort_order, 'active' => $course->active])">
                                        <i class="fa-solid fa-pen"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @if ($errors->any() && ! $errors->has('alert_days'))
            <div class="card p-4 text-[12.5px] text-rose-deep">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
        @endif

        <div x-show="edit" x-cloak class="fixed inset-0 z-[75] flex items-center justify-center p-4 bg-black/50" @keydown.escape.window="edit = null" role="dialog" aria-modal="true">
            <template x-if="edit">
                <form method="POST" :action="edit.id ? @js(route('admin.haccp.trainings.update', 999999999)).replace('999999999', edit.id) : @js(route('admin.haccp.trainings.store'))"
                      @click.outside="edit = null" class="bg-white rounded-2xl w-full max-w-2xl p-5 space-y-4">
                    @csrf
                    <template x-if="edit.id"><input type="hidden" name="_method" value="PUT"></template>
                    <h2 class="font-extrabold" x-text="edit.id ? edit.code : @js(__('employees.actions.new_course'))"></h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.course_name') }} — {{ __('library.common.arabic') }} *</span>
                            <input name="name[ar]" x-model="edit.name.ar" maxlength="150" required class="fld" dir="rtl" lang="ar">
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.course_name') }} — {{ __('library.common.english') }}</span>
                            <input name="name[en]" x-model="edit.name.en" maxlength="150" class="fld" dir="ltr" lang="en">
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.validity_months') }}</span>
                            <input type="number" name="validity_months" x-model="edit.validity_months" min="1" max="120" class="fld font-mono" dir="ltr" placeholder="{{ __('employees.fields.validity_none') }}">
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('employees.fields.audience') }}</span>
                            <select name="audience" x-model="edit.audience" class="fld">
                                @foreach (TrainingAudience::cases() as $audience)
                                    <option value="{{ $audience->value }}">{{ $audience->label() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="lbl">{{ __('reference.fields.sort_order') }}</span>
                            <input type="number" name="sort_order" x-model="edit.sort_order" min="0" max="999" class="fld font-mono" dir="ltr">
                        </label>
                        <label class="inline-flex items-center gap-2 pt-6 text-[13px] font-bold cursor-pointer select-none">
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" name="active" value="1" x-model="edit.active" class="w-4 h-4 accent-brand"> {{ __('reference.fields.active') }}
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 border-t border-black/5 pt-3">
                        <button type="button" class="btn-ghost" @click="edit = null">{{ __('library.common.cancel') }}</button>
                        <button class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('library.common.save') }}</button>
                    </div>
                </form>
            </template>
        </div>
    </div>
</x-layouts.admin>
