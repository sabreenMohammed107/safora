{{-- 07 CCP plan: a card per stage hazard classed CCP; the critical limit is the card's default option. --}}
<div class="flex items-center gap-2"><h3 class="text-lg font-extrabold">{{ __('plans.ccp.title') }}</h3><span class="badge bg-rose-soft text-rose-deep">HACCP-07 · {{ __('plans.specific') }}</span></div>
<div class="rounded-xl bg-rose-soft border border-rose/15 p-3.5">
    <p class="text-xs text-rose-deep leading-relaxed"><i class="fa-solid fa-circle-info"></i> {{ __('plans.ccp.info') }}</p>
</div>
<template x-for="(c, i) in ccpRows" :key="c.h.id">
    <div class="rounded-xl border border-black/[0.06] overflow-hidden">
        <div class="flex flex-wrap items-center gap-2 px-4 py-3 bg-rose-soft/50 border-b border-black/[0.06]">
            <span class="badge bg-rose text-white" x-text="'CCP-' + (i + 1)"></span>
            <span class="font-extrabold text-sm" x-text="stageName(c.h.stage)"></span>
            <span class="font-mono text-[10px] font-bold text-ink/35" x-text="c.h.stage"></span>
            <span class="ms-auto font-mono text-[11px] text-ink/40" x-text="docNo + '-CCP' + (i + 1)"></span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x md:rtl:divide-x-reverse divide-black/[0.05]">
            <div class="p-4 space-y-3">
                <div><p class="text-[10px] font-extrabold text-ink/40 mb-1">{{ __('plans.ccp.hazard') }}</p><p class="text-xs text-ink/70"><span class="font-mono text-[10px] font-bold text-ink/35 me-1" x-text="c.h.hazard"></span><span x-text="hazardName(c.h.hazard)"></span></p></div>
                <div>
                    <p class="text-[10px] font-extrabold text-ink/40 mb-1">{{ __('plans.ccp.limit') }} <span class="font-mono text-ink/30" x-show="c.lim && c.lim.code" x-text="c.lim && c.lim.code"></span></p>
                    <p x-show="c.lim && c.lim.summary" class="text-sm font-extrabold text-rose-deep mb-1"><bdi dir="ltr" x-text="c.lim && c.lim.summary"></bdi></p>
                    <template x-if="c.lim"><textarea x-model="c.lim.text" :disabled="!structEdit" rows="2" maxlength="2000" :placeholder="structEdit ? @js(__('plans.ccp.limit_text')) : @js(__('plans.ccp.no_limit'))" class="w-full text-xs text-ink/70 leading-relaxed resize-none bg-transparent outline-none disabled:cursor-default placeholder:text-ink/30" :class="structEdit && 'border border-black/10 rounded-md px-2 py-1.5 bg-white'"></textarea></template>
                    <p x-show="!c.lim" class="text-xs text-ink/30">{{ __('plans.ccp.no_limit') }}</p>
                    <div x-show="c.alts.length" class="flex flex-wrap gap-1.5 mt-1.5">
                        <span class="text-[10px] font-bold text-ink/40">{{ __('plans.ccp.alternatives') }}</span>
                        <template x-for="a in c.alts" :key="a.code"><span class="badge bg-canvas text-ink/60 border border-black/10" :title="a.text"><span x-show="a.label" class="me-1" x-text="a.label + ':'"></span><bdi dir="ltr" x-text="a.summary || a.code"></bdi></span></template>
                    </div>
                </div>
                <template x-if="c.lim">
                    <div class="space-y-3">
                        <div><p class="text-[10px] font-extrabold text-ink/40 mb-1">{{ __('plans.ccp.monitoring') }}</p><textarea x-model="c.lim.mon" :disabled="!structEdit" rows="1" maxlength="2000" placeholder="—" class="w-full text-xs text-ink/70 resize-none bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-2 py-1.5 bg-white'"></textarea></div>
                        <div><p class="text-[10px] font-extrabold text-ink/40 mb-1">{{ __('plans.ccp.responsible') }}</p><input x-model="c.lim.resp" :disabled="!structEdit" maxlength="2000" placeholder="—" class="w-full text-xs text-ink/70 bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-2 py-1.5 bg-white'"></div>
                    </div>
                </template>
            </div>
            <div class="p-4 space-y-3">
                <div><p class="text-[10px] font-extrabold text-ink/40 mb-1">{{ __('plans.ccp.measure') }}</p><p class="text-xs text-ink/70" x-text="c.h.measure || '—'"></p></div>
                <template x-if="c.lim">
                    <div class="space-y-3">
                        <div><p class="text-[10px] font-extrabold text-ink/40 mb-1">{{ __('plans.ccp.correction') }}</p><textarea x-model="c.lim.corr" :disabled="!structEdit" rows="2" maxlength="2000" placeholder="—" class="w-full text-xs text-ink/70 resize-none bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-2 py-1.5 bg-white'"></textarea></div>
                        <div><p class="text-[10px] font-extrabold text-ink/40 mb-1">{{ __('plans.ccp.verification') }}</p><textarea x-model="c.lim.ver" :disabled="!structEdit" rows="1" maxlength="2000" placeholder="—" class="w-full text-xs text-ink/70 resize-none bg-transparent outline-none disabled:cursor-default" :class="structEdit && 'border border-black/10 rounded-md px-2 py-1.5 bg-white'"></textarea></div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>
<p x-show="!ccpRows.length" class="rounded-xl border-2 border-dashed border-black/10 px-4 py-6 text-center text-xs text-ink/45">{{ __('plans.ccp.empty') }}</p>
