@php
    use App\Enums\TrainingAudience;

    $branch = app(\App\Services\PortalSession::class)->currentBranch();
@endphp

{{-- The company's courses: SAFORA's library (read-only) and its own (CT-01…), added and edited by owners. --}}
<x-layouts.portal :title="__('employees.courses.title')">
    <div class="space-y-5" x-data="{ edit: null, blank: { id: null, name: { ar: '', en: '' }, validity_months: 12, audience: 'optional', active: true } }">
        <section class="card p-5">
            @include('portal.employees.partials.header', ['heading' => __('employees.courses.title'), 'intro' => __('employees.courses.intro'), 'active' => 'courses'])
        </section>

        <section class="card overflow-hidden">
            <h2 class="font-extrabold px-5 pt-4 pb-3"><i class="fa-solid fa-shield-heart text-brand"></i> {{ __('employees.courses.library') }}</h2>
            @include('portal.employees.partials.course-table', ['courses' => $library, 'editable' => false])
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4 pb-3">
                <h2 class="font-extrabold"><i class="fa-solid fa-building text-teal"></i> {{ __('employees.courses.own') }}</h2>
                @if ($canEdit)
                    <button type="button" class="btn-primary px-3 py-1.5 text-xs font-bold" @click="edit = JSON.parse(JSON.stringify(blank))"><i class="fa-solid fa-plus"></i> {{ __('employees.actions.new_course') }}</button>
                @else
                    <span class="text-[11.5px] text-ink/50"><i class="fa-solid fa-lock"></i> {{ __('employees.courses.owner_only') }}</span>
                @endif
            </div>
            @if ($own->isEmpty())
                <p class="px-5 pb-5 text-[13px] text-ink/55">{{ __('employees.empty.courses') }}</p>
            @else
                @include('portal.employees.partials.course-table', ['courses' => $own, 'editable' => $canEdit])
            @endif
        </section>

        @if ($canEdit)
            <div x-show="edit" x-cloak class="fixed inset-0 z-[75] flex items-center justify-center p-4 bg-black/50" @keydown.escape.window="edit = null" role="dialog" aria-modal="true">
                <template x-if="edit">
                    <form method="POST" :action="edit.id ? @js(route('portal.employees.courses.update', '__ID__')).replace('__ID__', edit.id) : @js(route('portal.employees.courses.store'))"
                          @click.outside="edit = null" class="bg-white rounded-2xl w-full max-w-xl p-5 space-y-4">
                        @csrf
                        <template x-if="edit.id"><input type="hidden" name="_method" value="PUT"></template>
                        <h2 class="font-extrabold" x-text="edit.id ? edit.code : @js(__('employees.actions.new_course'))"></h2>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="block">
                                <span class="lbl">{{ __('employees.fields.course_name') }} (ع) <span class="text-rose-deep">*</span></span>
                                <input name="name[ar]" x-model="edit.name.ar" maxlength="150" required class="fld" dir="rtl">
                            </label>
                            <label class="block">
                                <span class="lbl">{{ __('employees.fields.course_name') }} (EN)</span>
                                <input name="name[en]" x-model="edit.name.en" maxlength="150" class="fld" dir="ltr">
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
                            <label class="inline-flex items-center gap-2 text-[13px] font-bold cursor-pointer select-none">
                                <input type="hidden" name="active" value="0">
                                <input type="checkbox" name="active" value="1" x-model="edit.active" class="w-4 h-4 accent-brand"> {{ __('reference.fields.active') }}
                            </label>
                        </div>
                        <div class="flex justify-end gap-2 border-t border-black/5 pt-3">
                            <button type="button" class="btn-ghost px-4 py-2 text-xs font-bold" @click="edit = null">{{ __('employees.actions.cancel') }}</button>
                            <button class="btn-primary px-4 py-2 text-xs font-bold"><i class="fa-solid fa-floppy-disk"></i> {{ __('employees.actions.save') }}</button>
                        </div>
                    </form>
                </template>
            </div>
        @endif
        @if ($errors->any())
            <div class="card p-4 text-[12.5px] text-rose-deep">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
        @endif
    </div>
</x-layouts.portal>
