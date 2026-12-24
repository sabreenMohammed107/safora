{{-- 08 OPRP plan: a row per stage hazard classed OPRP, with its default limit as the action criterion. --}}
<div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.oprp.title') }}</h3><span class="badge bg-rose-soft text-rose-deep">HACCP-08 · {{ __('plans.specific') }}</span></div>
<p class="text-xs text-ink/50">{{ __('plans.oprp.intro') }}</p>
<div class="overflow-x-auto rounded-xl border border-black/[0.06]">
    <table class="plan-table">
        <thead><tr>@foreach (__('plans.oprp.columns') as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
        <tbody>
            <template x-for="(o, i) in oprpRows" :key="o.h.id">
                <tr>
                    <td><span class="badge bg-amber-soft text-amber-deep" x-text="'OPRP-' + (i + 1)"></span></td>
                    <td class="font-semibold min-w-[130px]" x-text="stageName(o.h.stage)"></td>
                    <td class="min-w-[180px]" x-text="hazardName(o.h.hazard)"></td>
                    <td class="min-w-[200px]">
                        <p x-show="o.lim && o.lim.summary && o.lim.summary !== o.lim.text" class="font-bold text-amber-deep"><bdi dir="ltr" x-text="o.lim && o.lim.summary"></bdi></p>
                        <template x-if="o.lim"><textarea x-model="o.lim.text" :disabled="!structEdit" rows="1" maxlength="2000" :placeholder="structEdit ? @js(__('plans.oprp.criteria')) : '—'" class="w-full resize-none bg-transparent outline-none disabled:cursor-default placeholder:text-ink/30" :class="structEdit && 'border border-black/10 rounded-md px-1.5 py-1 bg-white'"></textarea></template>
                        <span x-show="!o.lim" class="text-ink/30">—</span>
                    </td>
                    <td class="min-w-[160px]"><template x-if="o.lim"><textarea x-model="o.lim.mon" :disabled="!structEdit" rows="1" maxlength="2000" placeholder="—" class="w-full resize-none bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-1.5 py-1 bg-white'"></textarea></template></td>
                    <td class="min-w-[130px]"><template x-if="o.lim"><input x-model="o.lim.resp" :disabled="!structEdit" maxlength="2000" placeholder="—" class="w-full bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-1.5 py-1 bg-white'"></template></td>
                    <td class="min-w-[200px]"><template x-if="o.lim"><textarea x-model="o.lim.corr" :disabled="!structEdit" rows="1" maxlength="2000" placeholder="—" class="w-full resize-none bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-1.5 py-1 bg-white'"></textarea></template></td>
                    <td class="font-mono text-[11px]" x-text="docNo + '-OPRP' + (i + 1)"></td>
                </tr>
            </template>
            <tr x-show="!oprpRows.length"><td colspan="8" class="text-center text-ink/40 py-6">{{ __('plans.oprp.empty') }}</td></tr>
        </tbody>
    </table>
</div>
<p x-show="structEdit" x-cloak class="text-[11px] text-ink/45"><i class="fa-regular fa-lightbulb text-brand-deep"></i> {{ __('plans.oprp.hint') }}</p>
