{{-- 03 flow diagram: start → stages → end. Each stage opens its hazards and critical limits; edit mode renames, inserts, moves and deletes stages. --}}
<div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.flow.title') }}</h3><span class="badge bg-rose-soft text-rose-deep">HACCP-03 · {{ __('plans.specific') }}</span></div>
<p class="text-xs text-ink/50">{{ __('plans.flow.intro') }}</p>
<div class="flex flex-wrap items-center gap-3">
    <span class="badge bg-brand-soft text-brand-deep"><i class="fa-solid fa-diagram-project text-[9px] me-1"></i> <span class="font-mono me-1" x-text="plan.flow.length"></span> {{ __('plans.flow.stages') }}</span>
    <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-ink/60"><span class="w-2.5 h-2.5 rounded-full bg-rose"></span> CCP</span>
    <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-ink/60"><span class="w-2.5 h-2.5 rounded-full bg-amber"></span> OPRP</span>
    <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-ink/60"><span class="w-2.5 h-2.5 rounded-full bg-brand"></span> {{ __('plans.flow.normal') }}</span>
    <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-ink/60"><span class="w-3 h-2.5 rounded border-2 border-dashed border-ink/40"></span> {{ __('plans.flow.conditional') }}</span>
    <button type="button" @click="openSteps = allStepsOpen ? [] : plan.flow.map(s => s.code)" class="ms-auto px-3 py-1.5 rounded-lg bg-canvas border border-black/10 text-[11.5px] font-bold text-ink/70 hover:border-brand/50 hover:text-brand-deep">
        <i class="fa-solid text-[10px]" :class="allStepsOpen ? 'fa-compress' : 'fa-expand'"></i> <span x-text="allStepsOpen ? @js(__('plans.flow.close_all')) : @js(__('plans.flow.open_all'))"></span>
    </button>
    <span x-show="structEdit" x-cloak class="w-full text-[11px] text-ink/50"><i class="fa-regular fa-lightbulb text-brand-deep"></i> {{ __('plans.flow.edit_hint') }}</span>
</div>

<div class="rounded-2xl border border-black/5 px-4 py-8" style="background: radial-gradient(rgba(7,26,42,.09) 1px, transparent 1px) 0 0 / 18px 18px, #F8F9FB;">
    <ol class="mx-auto max-w-3xl flex flex-col items-center">
        <li><span class="inline-flex items-center gap-2 rounded-full bg-ink text-white px-5 py-2 text-[12.5px] font-extrabold shadow-md"><i class="fa-solid fa-play text-[10px] text-brand rtl:rotate-180"></i> {{ __('plans.flow.start') }}</span></li>
        <template x-for="(step, i) in plan.flow" :key="step.code">
            <li class="w-full flex flex-col items-center">
                <div class="group relative h-12 w-full flex justify-center">
                    <span class="absolute inset-y-0 w-0.5 bg-gradient-to-b from-ink/25 to-brand/60"></span>
                    <i class="fa-solid fa-caret-down absolute -bottom-1.5 text-brand text-[14px]"></i>
                    <button type="button" x-show="structEdit" x-cloak @click="insertStep(i)" title="{{ __('plans.flow.insert') }}" aria-label="{{ __('plans.flow.insert') }}"
                            class="relative self-center w-7 h-7 rounded-full bg-white border border-brand/40 text-brand-deep shadow-sm opacity-0 scale-75 group-hover:opacity-100 group-hover:scale-100 focus:opacity-100 focus:scale-100 transition"><i class="fa-solid fa-plus text-[11px]"></i></button>
                </div>
                <div class="w-full rounded-2xl bg-white border-2 shadow-sm transition hover:shadow-md focus-within:shadow-md"
                     :class="[tone(step).node, step.cond && 'border-dashed', openSteps.includes(step.code) && 'ring-2 ring-brand/30']">
                    <div class="flex items-center gap-3 p-3" :class="!structEdit && 'cursor-pointer'" @click="!structEdit && toggle(openSteps, step.code)">
                        <span class="shrink-0 w-10 h-10 rounded-xl flex items-center justify-center font-mono font-extrabold text-[14px] text-white shadow-inner" :class="tone(step).badge" x-text="i + 1"></span>
                        <div class="flex-1 min-w-0">
                            <input x-model="step.name" :disabled="!structEdit" placeholder="{{ __('plans.flow.stage_name') }}" data-flow-step maxlength="255"
                                   @keydown.enter.prevent="insertStep(i + 1)"
                                   class="w-full bg-transparent rounded-lg px-2 py-1.5 text-[14.5px] font-extrabold text-ink placeholder:text-ink/30 outline-none disabled:cursor-pointer disabled:pointer-events-none"
                                   :class="structEdit && 'hover:bg-canvas focus:bg-canvas'">
                            <div class="flex flex-wrap items-center gap-1.5 px-2">
                                <span class="font-mono text-[10px] font-bold text-ink/35" x-text="step.code"></span>
                                <span x-show="tone(step).label" class="badge text-white" :class="tone(step).chip" x-text="tone(step).label"></span>
                                <span x-show="step.cond" class="badge bg-canvas text-ink/55 border border-dashed border-ink/25">{{ __('plans.flow.conditional') }}</span>
                                <template x-for="h in hazardsAt(step.code)" :key="h.id">
                                    <span class="badge" :class="clsPill(h.cls)" :title="hazardName(h.hazard)" x-text="h.hazard + (h.cls ? ' · ' + h.cls : '')"></span>
                                </template>
                                <span x-show="!hazardsAt(step.code).length" class="text-[10.5px] text-ink/40">{{ __('plans.flow.no_hazards') }}</span>
                            </div>
                        </div>
                        <span x-show="structEdit" x-cloak class="shrink-0 flex">
                            <button type="button" @click="step.cond = !step.cond" class="w-8 h-8 rounded-lg hover:bg-canvas" :class="step.cond ? 'text-brand-deep' : 'text-ink/35'" title="{{ __('plans.flow.toggle_conditional') }}"><i class="fa-solid fa-code-branch text-[11px]"></i></button>
                            <button type="button" @click="moveStep(i, -1)" :disabled="i === 0" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas disabled:opacity-25" title="{{ __('plans.flow.up') }}"><i class="fa-solid fa-arrow-up text-[11px]"></i></button>
                            <button type="button" @click="moveStep(i, 1)" :disabled="i === plan.flow.length - 1" class="w-8 h-8 rounded-lg text-ink/60 hover:bg-canvas disabled:opacity-25" title="{{ __('plans.flow.down') }}"><i class="fa-solid fa-arrow-down text-[11px]"></i></button>
                            <button type="button" @click="removeStep(i)" class="w-8 h-8 rounded-lg text-rose/70 hover:bg-rose-soft" title="{{ __('plans.flow.remove') }}"><i class="fa-regular fa-trash-can text-[12px]"></i></button>
                        </span>
                        <button type="button" @click.stop="toggle(openSteps, step.code)" class="shrink-0 w-8 h-8 rounded-lg text-ink/50 hover:bg-canvas" :title="openSteps.includes(step.code) ? @js(__('plans.flow.hide')) : @js(__('plans.flow.show'))">
                            <i class="fa-solid fa-chevron-down text-[11px] transition" :class="openSteps.includes(step.code) && 'rotate-180'"></i>
                        </button>
                    </div>

                    <div x-show="openSteps.includes(step.code)" x-cloak class="border-t border-black/5 p-3 sm:p-4 text-start">
                        <h4 class="font-extrabold text-[13px] mb-2"><i class="fa-solid fa-triangle-exclamation text-brand-deep"></i> {{ __('plans.flow.hazards_title') }}</h4>
                        <div class="rounded-xl border border-black/10 divide-y divide-black/5">
                            <template x-for="h in hazardsAt(step.code)" :key="h.id">
                                <div class="px-3 py-2.5 text-[13px]">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-[11.5px] font-bold text-ink/50" dir="ltr" x-text="h.hazard"></span>
                                        <span x-show="!structEdit" class="font-bold flex-1 min-w-[140px]" x-text="hazardName(h.hazard)"></span>
                                        <select x-show="structEdit" x-cloak x-model="h.hazard" @change="ensureLimit(h)" class="flex-1 min-w-[160px] border border-black/10 rounded-md px-1.5 py-1 bg-white text-[12px] outline-none">
                                            <template x-for="g in hazards" :key="g.code"><option :value="g.code" :selected="g.code === h.hazard" x-text="g.code + ' · ' + g.ar"></option></template>
                                        </select>
                                        <span class="badge bg-canvas text-ink/60" x-text="hazardType(h.hazard)"></span>
                                        <span x-show="!structEdit" class="font-mono text-[11.5px] text-ink/60" dir="ltr" x-text="'S×L = ' + score(h)"></span>
                                        <span x-show="structEdit" x-cloak class="flex items-center gap-1 font-mono text-[11.5px] text-ink/60">S <input x-model.number="h.s" type="number" min="1" max="5" class="w-10 text-center border border-black/10 rounded-md py-0.5 bg-white"> L <input x-model.number="h.l" type="number" min="1" max="5" class="w-10 text-center border border-black/10 rounded-md py-0.5 bg-white"></span>
                                        <span x-show="!structEdit" class="badge" :class="clsPill(h.cls)" x-text="h.cls || '—'"></span>
                                        <select x-show="structEdit" x-cloak x-model="h.cls" @change="ensureLimit(h)" class="badge border-0 outline-none" :class="clsPill(h.cls)">
                                            <option value="">—</option><option value="PRP">PRP</option><option value="OPRP">OPRP</option><option value="CCP">CCP</option>
                                        </select>
                                        <span x-show="h.cand" class="badge bg-rose-soft text-rose-deep"><i class="fa-solid fa-star text-[8px] me-1"></i> CCP?</span>
                                        <button type="button" x-show="structEdit" x-cloak @click="removeHazard(h)" class="w-7 h-7 rounded-lg text-rose/60 hover:bg-rose-soft" title="{{ __('plans.flow.remove_hazard') }}"><i class="fa-regular fa-trash-can text-[11px]"></i></button>
                                    </div>
                                    <p x-show="!structEdit && h.measure" class="text-[12px] text-ink/60 mt-1"><span class="font-bold text-ink/45">{{ __('plans.flow.measure') }}</span><span x-text="h.measure"></span></p>
                                    <textarea x-show="structEdit" x-cloak x-model="h.measure" rows="1" maxlength="2000" placeholder="{{ __('plans.ccp.measure') }}" class="mt-1.5 w-full text-[12px] border border-black/10 rounded-md px-2 py-1 bg-white resize-none outline-none"></textarea>
                                    <div class="mt-2 rounded-lg bg-canvas/70 p-2.5">
                                        <p class="text-[11.5px] font-extrabold text-ink/60"><i class="fa-solid fa-temperature-half text-brand-deep"></i> {{ __('plans.flow.limits') }} <span x-show="limitsFor(h).length > 1" class="font-bold text-ink/40">{{ __('plans.flow.alternatives') }}</span></p>
                                        <template x-for="lim in limitsFor(h)" :key="lim.code || ('new-' + lim.stage + lim.hazard)">
                                            <div class="mt-1.5 rounded-lg bg-white border px-2.5 py-1.5 text-[12px]" :class="lim.def ? 'border-emerald/40' : 'border-black/10'">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="font-mono text-[10.5px] text-ink/50" dir="ltr" x-text="lim.code || @js(__('plans.flow.new_limit'))"></span>
                                                    <span x-show="lim.label" class="font-bold" x-text="lim.label"></span>
                                                    <bdi dir="ltr" :class="lim.summary ? 'font-mono font-bold text-ink' : 'hidden'" x-text="lim.summary"></bdi>
                                                    <span x-show="!lim.summary && !lim.text" class="text-ink/45">{{ __('plans.flow.no_number') }}</span>
                                                    <span x-show="lim.def" class="badge bg-emerald-soft text-emerald-deep">{{ __('plans.flow.default') }}</span>
                                                </div>
                                                <p x-show="lim.text && lim.text !== lim.summary" class="mt-0.5 text-ink/70" x-text="lim.text"></p>
                                                <dl class="mt-1 grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-0.5 text-[11.5px] text-ink/60">
                                                    @foreach (['mon' => 'monitoring', 'resp' => 'responsible', 'corr' => 'correction', 'ver' => 'verification'] as $key => $label)
                                                        <div x-show="lim.{{ $key }}"><dt class="inline font-bold text-ink/45">{{ __('critical_limits.facts.'.$label) }}: </dt><dd class="inline" x-text="lim.{{ $key }}"></dd></div>
                                                    @endforeach
                                                </dl>
                                            </div>
                                        </template>
                                        <p x-show="!limitsFor(h).length" class="text-[11.5px] text-ink/45 mt-1">{{ __('plans.flow.no_limits') }}</p>
                                    </div>
                                </div>
                            </template>
                            <p x-show="!hazardsAt(step.code).length" class="px-3 py-4 text-center text-[12.5px] text-ink/50">{{ __('plans.flow.empty_stage') }}</p>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-3">
                            <button type="button" x-show="structEdit" x-cloak @click="addHazard(step.code)" class="px-3 py-1.5 rounded-xl border-2 border-dashed border-brand/40 text-brand-deep text-[12.5px] font-extrabold hover:bg-brand-soft"><i class="fa-solid fa-plus"></i> {{ __('plans.flow.add_hazard') }}</button>
                            <p class="text-[11px] text-ink/45">{{ __('plans.flow.limits_hint') }} <a href="{{ route('admin.reference.products.show', $product) }}" class="font-bold text-brand-deep hover:underline">{{ __('plans.flow.product_page') }}</a></p>
                        </div>
                    </div>
                </div>
            </li>
        </template>
        <li x-show="!plan.flow.length" class="w-full flex flex-col items-center">
            <span class="h-8 w-0.5 bg-ink/20"></span>
            <p class="w-full rounded-2xl border-2 border-dashed border-black/10 bg-white/70 px-4 py-6 text-center text-[12.5px] text-ink/50">{{ __('plans.flow.empty') }}</p>
        </li>
        <li class="flex flex-col items-center">
            <span class="h-8 w-0.5 bg-gradient-to-b from-brand/60 to-ink/25"></span>
            <template x-if="structEdit">
                <div class="flex flex-col items-center">
                    <button type="button" @click="insertStep(plan.flow.length)" class="inline-flex items-center gap-2 rounded-2xl border-2 border-dashed border-brand/50 bg-white px-5 py-2.5 text-[12.5px] font-extrabold text-brand-deep hover:bg-brand-soft hover:border-brand transition"><i class="fa-solid fa-plus"></i> {{ __('plans.flow.add_stage') }}</button>
                    <span class="h-8 w-0.5 bg-ink/25"></span>
                </div>
            </template>
        </li>
        <li><span class="inline-flex items-center gap-2 rounded-full bg-emerald text-white px-5 py-2 text-[12.5px] font-extrabold shadow-md"><i class="fa-solid fa-flag-checkered text-[11px]"></i> {{ __('plans.flow.end') }}</span></li>
    </ol>
</div>
<div class="rounded-xl bg-teal-soft/60 border border-teal/15 p-4">
    <p class="text-xs text-teal-deep leading-relaxed"><i class="fa-solid fa-circle-check"></i> {{ __('plans.flow.team_check') }}</p>
</div>
