{{-- 05 hazard analysis: one row per hazard at a stage (S × L, control measures, class, justification). --}}
<div class="flex items-center gap-2 flex-wrap">
    <h3 class="text-lg font-extrabold">{{ __('plans.hazards.title') }}</h3>
    <span class="badge bg-rose-soft text-rose-deep">HACCP-05 · {{ __('plans.specific') }}</span>
    <span class="ms-auto font-mono text-[11px] text-ink/40">{{ __('plans.hazards.legend') }}</span>
</div>
<div class="overflow-x-auto rounded-xl border border-black/[0.06]">
    <table class="plan-table">
        <thead><tr>@foreach (__('plans.hazards.columns') as $label)<th>{{ $label }}</th>@endforeach<th x-show="structEdit"></th></tr></thead>
        <tbody>
            <template x-for="(h, i) in sortedHazards" :key="h.id">
                <tr>
                    <td class="font-mono text-ink/40" x-text="i + 1"></td>
                    <td class="min-w-[150px]">
                        <span x-show="!structEdit" class="font-semibold" x-text="stageName(h.stage)"></span>
                        <select x-show="structEdit" x-cloak x-model="h.stage" @change="ensureLimit(h)" class="w-40 border border-black/10 rounded-md px-1.5 py-1 bg-white outline-none">
                            <template x-for="(st, si) in plan.flow" :key="st.code"><option :value="st.code" :selected="st.code === h.stage" x-text="(si + 1) + '. ' + (st.name || st.code)"></option></template>
                        </select>
                    </td>
                    <td class="whitespace-nowrap" x-text="hazardType(h.hazard)"></td>
                    <td class="min-w-[220px]">
                        <span x-show="!structEdit"><span class="font-mono text-[10px] font-bold text-ink/35 me-1" x-text="h.hazard"></span><span x-text="hazardName(h.hazard)"></span></span>
                        <select x-show="structEdit" x-cloak x-model="h.hazard" @change="ensureLimit(h)" class="w-full border border-black/10 rounded-md px-1.5 py-1 bg-white outline-none">
                            <template x-for="g in hazards" :key="g.code"><option :value="g.code" :selected="g.code === h.hazard" x-text="g.code + ' · ' + g.ar"></option></template>
                        </select>
                    </td>
                    <td><input x-model.number="h.s" :disabled="!structEdit" type="number" min="1" max="5" class="w-10 font-mono text-center bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md py-1 bg-white'"></td>
                    <td><input x-model.number="h.l" :disabled="!structEdit" type="number" min="1" max="5" class="w-10 font-mono text-center bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md py-1 bg-white'"></td>
                    <td class="font-mono text-center font-bold" x-text="score(h)"></td>
                    <td class="min-w-[220px]"><textarea x-model="h.measure" :disabled="!structEdit" rows="1" maxlength="2000" class="w-full resize-none bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-1.5 py-1 bg-white'"></textarea></td>
                    <td>
                        <select x-model="h.cls" @change="ensureLimit(h)" :disabled="!structEdit" class="badge border-0 outline-none disabled:cursor-default disabled:opacity-100" :class="clsPill(h.cls)">
                            <option value="">—</option><option value="PRP">PRP</option><option value="OPRP">OPRP</option><option value="CCP">CCP</option>
                        </select>
                    </td>
                    <td class="min-w-[200px]"><textarea x-model="h.just" :disabled="!structEdit" rows="1" maxlength="2000" class="w-full text-ink/60 resize-none bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-1.5 py-1 bg-white'"></textarea></td>
                    <td x-show="structEdit" x-cloak><button type="button" @click="removeHazard(h)" class="text-rose/50 hover:text-rose" aria-label="{{ __('plans.flow.remove_hazard') }}"><i class="fa-solid fa-trash text-xs"></i></button></td>
                </tr>
            </template>
            <tr x-show="!plan.hazards.length"><td colspan="11" class="text-center text-ink/40 py-6">{{ __('plans.hazards.empty') }}</td></tr>
        </tbody>
    </table>
</div>
<button type="button" x-show="structEdit" x-cloak @click="plan.flow.length && addHazard(plan.flow[0].code)" :disabled="!plan.flow.length" class="text-xs font-bold text-brand-deep hover:text-ink disabled:opacity-40"><i class="fa-solid fa-plus"></i> {{ __('plans.hazards.add') }}</button>
