{{--
    Infographic editor for the plan's flow table: a vertical flowchart (start → steps → end) whose step names
    are edited in place, one language at a time. Reuses libraryTable() from table-editor and posts the same JSON.
    Expects $name, $columns, $rows; optional $badges (list of {ar, en, label, class}) marking CCP/OPRP steps.
--}}
@php
    $badges ??= [];
@endphp

<div x-data="{
        ...libraryTable(@js(array_values($rows)), @js($columns)),
        badges: @js($badges),
        badgesFor(row) {
            const names = [row.step.ar, row.step.en].map(name => (name ?? '').trim()).filter(Boolean);
            return this.badges.filter(badge => names.includes((badge.ar ?? '').trim()) || names.includes((badge.en ?? '').trim()));
        },
        insert(index) {
            this.rows.splice(index, 0, this.blank());
            this.$nextTick(() => this.$root.querySelectorAll('[data-step-input]')[index]?.focus());
        },
     }" class="space-y-5">
    <input type="hidden" name="{{ $name }}" :value="JSON.stringify(rows)">

    {{-- Toolbar --}}
    <div class="flex flex-wrap items-center gap-3">
        <span class="pill bg-brand-soft text-brand-deep font-bold"><i class="fa-solid fa-diagram-project text-[10px]"></i> <span class="font-mono" x-text="rows.length"></span> {{ __('library.plans.flow_editor.steps') }}</span>
        <p class="text-[12px] text-ink/55">{{ __('library.plans.flow_editor.intro') }}</p>
        <div class="ms-auto inline-flex p-1 rounded-lg bg-canvas" role="tablist" aria-label="{{ __('library.common.language') }}">
            @foreach (['ar', 'en'] as $code)
                <button type="button" role="tab" @click="lang = '{{ $code }}'" :aria-selected="(lang === '{{ $code }}').toString()"
                        class="px-3 py-1 rounded-md text-[11.5px] font-bold" :class="lang === '{{ $code }}' ? 'bg-white shadow-sm' : 'text-ink/60'">
                    {{ __('library.common.'.($code === 'ar' ? 'arabic' : 'english')) }}
                    @if ($code === 'en')<span x-show="missingEnglish()" class="text-amber-deep" title="{{ __('library.common.untranslated') }}">•</span>@endif
                </button>
            @endforeach
        </div>
    </div>

    {{-- Flowchart --}}
    <div class="rounded-2xl border border-black/5 px-4 py-8" style="background: radial-gradient(rgb(7 26 42 / 0.09) 1px, transparent 1px) 0 0 / 18px 18px, #f8f9fb;">
        <ol class="mx-auto max-w-xl flex flex-col items-center">
            {{-- Start --}}
            <li class="flex flex-col items-center">
                <span class="inline-flex items-center gap-2 rounded-full bg-ink text-white px-5 py-2 text-[12.5px] font-extrabold shadow-md">
                    <i class="fa-solid fa-play text-[10px] text-brand"></i> {{ __('library.plans.flow_editor.start') }}
                </span>
            </li>

            <template x-for="(row, ri) in rows" :key="ri">
                <li class="w-full flex flex-col items-center">
                    {{-- Connector with insert button --}}
                    <div class="group/link relative h-12 w-full flex justify-center">
                        <span class="absolute inset-y-0 w-0.5 bg-linear-to-b from-ink/25 to-brand/60"></span>
                        <i class="fa-solid fa-caret-down absolute -bottom-1.5 text-brand text-[14px]"></i>
                        <button type="button" @click="insert(ri)"
                                class="relative self-center w-7 h-7 rounded-full bg-white border border-brand/40 text-brand-deep shadow-sm opacity-0 scale-75 group-hover/link:opacity-100 group-hover/link:scale-100 focus:opacity-100 focus:scale-100 transition"
                                title="{{ __('library.plans.flow_editor.insert') }}" aria-label="{{ __('library.plans.flow_editor.insert') }}">
                            <i class="fa-solid fa-plus text-[11px]"></i>
                        </button>
                    </div>

                    {{-- Step node --}}
                    <div class="group/step relative w-full rounded-2xl bg-white border-2 shadow-sm transition hover:shadow-md focus-within:shadow-md"
                         :class="badgesFor(row).some(b => b.class === 'CCP') ? 'border-rose/60' : (badgesFor(row).length ? 'border-amber/60' : 'border-transparent focus-within:border-brand/50')">
                        <div class="flex items-center gap-3 p-3">
                            <span class="shrink-0 w-10 h-10 rounded-xl flex items-center justify-center font-mono font-extrabold text-[14px] text-white shadow-inner"
                                  :class="badgesFor(row).some(b => b.class === 'CCP') ? 'bg-rose' : (badgesFor(row).length ? 'bg-amber' : 'bg-linear-to-br from-brand to-brand-red')"
                                  x-text="ri + 1"></span>

                            <div class="flex-1 min-w-0">
                                <input data-step-input x-model="row.step[lang]" maxlength="2000"
                                       :dir="lang === 'ar' ? 'rtl' : 'ltr'" :lang="lang"
                                       :placeholder="lang === 'en' && row.step.ar ? row.step.ar : @js(__('library.plans.flow_editor.placeholder'))"
                                       @keydown.enter.prevent="insert(ri + 1)"
                                       class="w-full bg-transparent rounded-lg px-2 py-1.5 text-[14.5px] font-extrabold text-ink placeholder:text-ink/30 placeholder:font-bold outline-none hover:bg-canvas focus:bg-canvas"
                                       aria-label="{{ __('library.columns.step') }}">
                                <div class="flex flex-wrap gap-1 px-2" x-show="badgesFor(row).length || (lang === 'ar' && row.step.ar && ! row.step.en)">
                                    <template x-for="badge in badgesFor(row)" :key="badge.label">
                                        <span class="pill text-[10px] font-extrabold text-white" :class="badge.class === 'CCP' ? 'bg-rose-deep' : 'bg-amber-deep'" x-text="badge.label"></span>
                                    </template>
                                    <span x-show="lang === 'ar' && row.step.ar && ! row.step.en" class="pill bg-amber-soft text-amber-deep text-[10px]" title="{{ __('library.common.untranslated') }}">EN •</span>
                                </div>
                            </div>

                            <span class="shrink-0 flex opacity-40 group-hover/step:opacity-100 group-focus-within/step:opacity-100 transition">
                                <button type="button" @click="move(ri, -1)" :disabled="ri === 0" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas disabled:opacity-25" aria-label="{{ __('library.common.move_up') }}"><i class="fa-solid fa-arrow-up text-[11px]"></i></button>
                                <button type="button" @click="move(ri, 1)" :disabled="ri === rows.length - 1" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas disabled:opacity-25" aria-label="{{ __('library.common.move_down') }}"><i class="fa-solid fa-arrow-down text-[11px]"></i></button>
                                <button type="button" @click="rows.splice(ri, 1)" class="w-8 h-8 rounded-lg text-rose-deep/70 hover:bg-rose-soft" aria-label="{{ __('library.common.remove_row') }}"><i class="fa-regular fa-trash-can text-[12px]"></i></button>
                            </span>
                        </div>
                    </div>
                </li>
            </template>

            {{-- Empty state --}}
            <li x-show="! rows.length" class="w-full flex flex-col items-center">
                <span class="h-8 w-0.5 bg-ink/20"></span>
                <p class="w-full rounded-2xl border-2 border-dashed border-black/10 bg-white/70 px-4 py-6 text-center text-[12.5px] text-ink/50">{{ __('library.plans.flow_editor.empty') }}</p>
            </li>

            {{-- Add at end --}}
            <li class="flex flex-col items-center">
                <span class="h-8 w-0.5 bg-linear-to-b from-brand/60 to-ink/25"></span>
                <button type="button" @click="insert(rows.length)"
                        class="inline-flex items-center gap-2 rounded-2xl border-2 border-dashed border-brand/50 bg-white px-5 py-2.5 text-[12.5px] font-extrabold text-brand-deep hover:bg-brand-soft hover:border-brand transition">
                    <i class="fa-solid fa-plus"></i> {{ __('library.plans.flow_editor.add') }}
                </button>
                <span class="h-8 w-0.5 bg-ink/25"></span>
            </li>

            {{-- End --}}
            <li>
                <span class="inline-flex items-center gap-2 rounded-full bg-emerald text-white px-5 py-2 text-[12.5px] font-extrabold shadow-md">
                    <i class="fa-solid fa-flag-checkered text-[11px]"></i> {{ __('library.plans.flow_editor.end') }}
                </span>
            </li>
        </ol>
    </div>
</div>
