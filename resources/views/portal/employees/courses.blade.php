@php
    use App\Enums\TrainingAudience;

    $allCourses = $library->concat($own);
    $requiredTotals = collect($stats)->reduce(fn (array $carry, array $row): array => [$carry[0] + $row['covered'], $carry[1] + $row['required']], [0, 0]);
    $overall = $requiredTotals[1] > 0 ? (int) round($requiredTotals[0] * 100 / $requiredTotals[1]) : null;
    $kindsOf = fn ($course): array => array_values(array_filter([
        $course->audience === TrainingAudience::Optional ? 'optional' : 'required',
        $course->isSafora() ? null : 'own',
    ]));
    $blank = ['id' => null, 'code' => '', 'name' => ['ar' => '', 'en' => ''], 'description' => ['ar' => '', 'en' => ''], 'topics' => ['ar' => '', 'en' => ''],
        'validity_months' => 12, 'hours' => null, 'icon' => 'fa-graduation-cap', 'color' => 'teal', 'audience' => 'optional', 'active' => true];
@endphp

{{-- The company's courses as a catalogue: SAFORA's library (read-only) and its own (CT-01…), added and
     edited by owners. Filter chips + live search; each card opens the course page. --}}
<x-layouts.portal :title="__('employees.courses.title')">
    <div class="space-y-5" x-data="{ edit: null, filter: 'all', blank: @js($blank), ...listSearch() }">
        <section class="card p-5">
            @include('portal.employees.partials.header', ['heading' => __('employees.courses.title'), 'intro' => __('employees.courses.intro'), 'active' => 'courses'])
        </section>

        {{-- Hero strip --}}
        <section class="relative overflow-hidden rounded-2xl bg-ink p-5 text-white sm:p-6">
            <span class="absolute -top-16 -end-10 size-56 rounded-full bg-brand/20 blur-2xl"></span>
            <span class="absolute -bottom-20 start-1/3 size-56 rounded-full bg-teal/25 blur-2xl"></span>
            <div class="relative grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['fa-graduation-cap', $allCourses->where('active', true)->count(), __('employees.courses.stat_courses')],
                    ['fa-users', $employeeCount, __('employees.courses.stat_employees')],
                    ['fa-hourglass-half', number_format($hoursDone), __('employees.courses.stat_hours')],
                    ['fa-chart-pie', $overall === null ? '—' : $overall.'%', __('employees.courses.stat_coverage')],
                ] as [$icon, $value, $label])
                    <div class="flex items-center gap-3">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-white/10 text-brand"><i class="fa-solid {{ $icon }} text-lg"></i></span>
                        <div>
                            <p class="font-mono text-2xl font-extrabold leading-none">{{ $value }}</p>
                            <p class="mt-1 text-[11.5px] text-white/60">{{ $label }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Filter chips + search --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-2" role="tablist">
                @foreach (['all' => 'filter_all', 'required' => 'filter_required', 'optional' => 'filter_optional', 'own' => 'filter_own'] as $key => $label)
                    <button type="button" role="tab" class="rounded-full border px-4 py-1.5 text-[12.5px] font-bold transition"
                            :class="filter === @js($key) ? 'border-ink bg-ink text-white' : 'border-black/10 bg-white text-ink/70 hover:border-ink/40'"
                            :aria-selected="filter === @js($key)" @click="filter = @js($key)">{{ __('employees.courses.'.$label) }}</button>
                @endforeach
            </div>
            <x-search-input class="w-full bg-white! sm:w-72" :placeholder="__('employees.courses.search')" />
        </div>

        {{-- SAFORA library --}}
        <section class="space-y-3" data-search-group x-show="filter !== 'own'">
            <h2 class="flex items-center gap-2 font-extrabold"><i class="fa-solid fa-shield-heart text-brand"></i> {{ __('employees.courses.library') }} <span class="font-mono text-[12px] text-ink/45">{{ $library->count() }}</span></h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                @foreach ($library as $course)
                    @include('partials.training-course-card', [
                        'course' => $course,
                        'stats' => $stats[$course->id] ?? null,
                        'href' => route('portal.employees.courses.show', $course->code),
                        'popular' => $popular === $course->id,
                        'kinds' => $kindsOf($course),
                    ])
                @endforeach
            </div>
        </section>

        {{-- Company courses --}}
        <section class="space-y-3" data-search-group>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="flex items-center gap-2 font-extrabold"><i class="fa-solid fa-building text-teal"></i> {{ __('employees.courses.own') }} <span class="font-mono text-[12px] text-ink/45">{{ $own->count() }}</span></h2>
                @unless ($canEdit)
                    <span class="text-[11.5px] text-ink/50"><i class="fa-solid fa-lock"></i> {{ __('employees.courses.owner_only') }}</span>
                @endunless
            </div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
                @foreach ($own as $course)
                    @include('partials.training-course-card', [
                        'course' => $course,
                        'stats' => $stats[$course->id] ?? null,
                        'href' => route('portal.employees.courses.show', $course->code),
                        'popular' => $popular === $course->id,
                        'kinds' => $kindsOf($course),
                        'edit' => $canEdit ? $course->editPayload() : null,
                    ])
                @endforeach
                @if ($canEdit)
                    <button type="button" x-show="filter === 'all' || filter === 'own'" @click="edit = JSON.parse(JSON.stringify(blank))"
                            class="group grid min-h-64 place-items-center rounded-2xl border-2 border-dashed border-black/15 p-6 text-center transition hover:border-brand hover:bg-brand-soft/40">
                        <span>
                            <span class="mx-auto grid size-14 place-items-center rounded-full bg-brand-soft text-brand-deep transition group-hover:scale-110"><i class="fa-solid fa-plus text-xl"></i></span>
                            <span class="mt-3 block font-extrabold">{{ __('employees.courses.add_card') }}</span>
                            <span class="mt-1 block text-[12px] text-ink/55">{{ __('employees.courses.add_card_hint') }}</span>
                        </span>
                    </button>
                @elseif ($own->isEmpty())
                    <p class="text-[13px] text-ink/55">{{ __('employees.empty.courses') }}</p>
                @endif
            </div>
        </section>

        <x-search-empty />

        @if ($canEdit)
            <div x-show="edit" x-cloak class="fixed inset-0 z-[75] flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="edit = null" role="dialog" aria-modal="true">
                <template x-if="edit">
                    <form method="POST" :action="edit.id ? @js(route('portal.employees.courses.update', '__ID__')).replace('__ID__', edit.id) : @js(route('portal.employees.courses.store'))"
                          @click.outside="edit = null" class="max-h-[90vh] w-full max-w-3xl space-y-4 overflow-y-auto rounded-2xl bg-white p-5">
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
                        </div>
                        @include('partials.training-course-fields')
                        <label class="inline-flex cursor-pointer select-none items-center gap-2 text-[13px] font-bold">
                            <input type="hidden" name="active" value="0">
                            <input type="checkbox" name="active" value="1" x-model="edit.active" class="size-4 accent-brand"> {{ __('reference.fields.active') }}
                        </label>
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
