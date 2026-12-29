{{-- Course card fields inside an Alpine `edit` dialog (admin library, portal company courses): description,
     topics, hours and the cover (icon + colour) with a live preview. --}}
@php
    use App\Models\TrainingCourse;
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <label class="block">
        <span class="lbl">{{ __('employees.fields.course_description') }} (ع)</span>
        <textarea name="description[ar]" x-model="edit.description.ar" maxlength="1000" rows="3" class="fld" dir="rtl" lang="ar"></textarea>
    </label>
    <label class="block">
        <span class="lbl">{{ __('employees.fields.course_description') }} (EN)</span>
        <textarea name="description[en]" x-model="edit.description.en" maxlength="1000" rows="3" class="fld" dir="ltr" lang="en"></textarea>
    </label>
    <label class="block">
        <span class="lbl">{{ __('employees.fields.course_topics') }} (ع) <span class="font-normal text-ink/45">— {{ __('employees.fields.course_topics_hint') }}</span></span>
        <textarea name="topics[ar]" x-model="edit.topics.ar" maxlength="2000" rows="4" class="fld" dir="rtl" lang="ar"></textarea>
    </label>
    <label class="block">
        <span class="lbl">{{ __('employees.fields.course_topics') }} (EN)</span>
        <textarea name="topics[en]" x-model="edit.topics.en" maxlength="2000" rows="4" class="fld" dir="ltr" lang="en"></textarea>
    </label>
    <label class="block">
        <span class="lbl">{{ __('employees.fields.course_hours') }}</span>
        <input type="number" name="hours" x-model="edit.hours" min="1" max="500" class="fld font-mono" dir="ltr">
    </label>
    <div>
        <span class="lbl">{{ __('employees.fields.course_color') }}</span>
        <input type="hidden" name="color" :value="edit.color">
        <div class="flex flex-wrap gap-2 pt-1">
            @foreach (TrainingCourse::COVERS as $key => $classes)
                <button type="button" class="size-8 rounded-full bg-linear-to-br {{ $classes }} ring-offset-2 transition" :class="edit.color === @js($key) ? 'ring-2 ring-ink' : 'hover:scale-110'" @click="edit.color = @js($key)" aria-label="{{ $key }}"></button>
            @endforeach
        </div>
    </div>
    <div class="sm:col-span-2">
        <span class="lbl">{{ __('employees.fields.course_icon') }}</span>
        <input type="hidden" name="icon" :value="edit.icon">
        <div class="flex flex-wrap gap-1.5 pt-1">
            @foreach (TrainingCourse::ICONS as $icon)
                <button type="button" class="grid size-9 place-items-center rounded-lg border text-[15px] transition"
                        :class="edit.icon === @js($icon) ? 'border-brand bg-brand-soft text-brand-deep' : 'border-black/10 text-ink/60 hover:bg-canvas'"
                        @click="edit.icon = @js($icon)" aria-label="{{ $icon }}"><i class="fa-solid {{ $icon }}"></i></button>
            @endforeach
        </div>
    </div>
</div>
