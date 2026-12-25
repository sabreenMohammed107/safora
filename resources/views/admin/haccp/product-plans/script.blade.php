{{-- Alpine state of the HACCP plan document (5_HACCPPlans.html): edits change a copy; Save sends it, Cancel restores the saved plan. --}}
@once
    <script>
        window.haccpPlanPage = (c) => ({
            plan: JSON.parse(JSON.stringify(c.plan)), saved: c.plan, docNo: c.docNo,
            hazards: c.hazards, library: c.library, roles: c.roles, allergens: c.allergens, items: c.items, t: c.t,
            section: 'doc', openSteps: [], openRaw: [], editMode: false, saving: false, toastMsg: '', seq: 0, toastTimer: null,

            init() {
                const hash = location.hash.slice(1);
                if (c.sections.includes(hash)) this.section = hash;
                this.$watch('section', s => history.replaceState(null, '', '#' + s));
                window.addEventListener('beforeunload', e => { if (this.editMode) e.preventDefault(); });
            },
            clone(value) { return JSON.parse(JSON.stringify(value)); },
            toggle(list, value) { const i = list.indexOf(value); i > -1 ? list.splice(i, 1) : list.push(value); },
            toast(message) { this.toastMsg = message; clearTimeout(this.toastTimer); this.toastTimer = setTimeout(() => this.toastMsg = '', 3600); },
            // The stages, hazards and limits are edited here in the admin; in the portal they belong to the branch's plan page.
            get structEdit() { return this.editMode && !c.lockStructure; },

            // ---- lookups ----
            stageName(code) { const st = this.plan.flow.find(s => s.code === code); return st ? (st.name || st.code) : code; },
            hazardName(code) { return (this.hazards.find(h => h.code === code) || {}).ar || code || '—'; },
            hazardType(code) { return (this.hazards.find(h => h.code === code) || {}).type || ''; },
            score(h) { return h.s && h.l ? h.s * h.l : '—'; },
            clsPill(cls) { return cls === 'CCP' ? 'bg-rose-soft text-rose-deep' : cls === 'OPRP' ? 'bg-amber-soft text-amber-deep' : cls === 'PRP' ? 'bg-teal-soft text-teal-deep' : 'bg-canvas text-ink/60'; },
            hazardsAt(code) { return this.plan.hazards.filter(h => h.stage === code); },
            limitsFor(h) { return this.plan.limits.filter(l => l.stage === h.stage && l.hazard === h.hazard); },
            get allStepsOpen() { return this.plan.flow.length > 0 && this.plan.flow.every(s => this.openSteps.includes(s.code)); },
            get allRawOpen() { return this.plan.raw.length > 0 && this.plan.raw.every((r, i) => this.openRaw.includes(i)); },

            // ---- hazard analysis → decision → CCP / OPRP ----
            get sortedHazards() {
                const order = new Map(this.plan.flow.map((s, i) => [s.code, i]));
                return this.plan.hazards.slice().sort((a, b) => (order.get(a.stage) ?? 999) - (order.get(b.stage) ?? 999));
            },
            controlRows(cls) {
                return this.sortedHazards.filter(h => h.cls === cls).map(h => {
                    const all = this.limitsFor(h), lim = all.find(l => l.def) || all[0] || null;
                    return { h, lim, alts: all.filter(l => l !== lim) };
                });
            },
            get ccpRows() { return this.controlRows('CCP'); },
            get oprpRows() { return this.controlRows('OPRP'); },
            tone(step) {
                const ccp = this.ccpRows.map((r, i) => r.h.stage === step.code ? 'CCP-' + (i + 1) : null).filter(Boolean);
                if (ccp.length) return { node: 'border-rose/60', badge: 'bg-rose', chip: 'bg-rose-deep', label: ccp.join(' · ') };
                const oprp = this.hazardsAt(step.code).filter(h => h.cls === 'OPRP').length;
                if (oprp) return { node: 'border-amber/60', badge: 'bg-amber', chip: 'bg-amber-deep', label: 'OPRP' + (oprp > 1 ? ' ×' + oprp : '') };
                return { node: 'border-transparent focus-within:border-brand/50', badge: 'bg-gradient-to-br from-brand to-brand-red', chip: '', label: '' };
            },

            // ---- product description: rows read straight from the product, its stages and its raw materials ----
            get productInfoRows() {
                const p = this.plan, r = this.t.rows;
                return [
                    { item: r.name, value: p.nameAr + (p.nameEn ? ' · ' + p.nameEn : '') },
                    { item: r.code, value: p.id + ' · ' + p.batch },
                    { item: r.sector, value: p.sectorName },
                    { item: r.activity, value: p.activity },
                    { item: r.process, value: p.flow.map(s => (s.name || s.code) + (s.cond ? ' ' + r.conditional : '')).join(' ← ') },
                    { item: r.storage, value: p.storageName },
                    { item: r.recall, value: p.recall },
                    { item: this.items.ingredients, value: this.rawIngredientsText, src: 'raw' },
                    { item: this.items.allergens, value: this.rawAllergens.map(a => this.allergens[a]).join(@js(__('common.list_separator'))) || (p.raw.length ? r.no_allergens : ''), src: 'raw' },
                ];
            },

            // ---- raw materials ----
            fmtPct(n) { return Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 }); },
            get rawTotal() { return this.plan.raw.reduce((sum, r) => sum + (Number(r.pct) || 0), 0); },
            get rawAllergens() { const set = new Set(this.plan.raw.flatMap(r => r.allergens)); return Object.keys(this.allergens).filter(a => set.has(a)); },
            get rawIngredientsText() {
                return this.plan.raw.filter(r => String(r.name || '').trim() && r.role !== 'aid')
                    .map((r, i) => ({ r, i, p: Number(r.pct) || 0 })).sort((a, b) => b.p - a.p || a.i - b.i)
                    .map(x => x.r.name + (x.p ? ' (' + this.fmtPct(x.p) + '%)' : '')).join(@js(__('common.list_separator')));
            },
            rolePill(role) { return { main: 'bg-brand-soft text-brand-deep', additive: 'bg-teal-soft text-teal-deep', aid: 'bg-canvas text-ink/60', culture: 'bg-emerald-soft text-emerald-deep' }[role] || 'bg-canvas text-ink/70'; },
            async addRawFromLibrary(key) {
                if (!key) return;
                const response = await fetch(c.materialUrl.replace('__KEY__', encodeURIComponent(key)), { headers: { Accept: 'application/json' } });
                if (response.ok) this.plan.raw.push(await response.json());
            },
            addRawBlank() {
                this.plan.raw.push({ key: '', name: '', role: 'ingredient', pct: null, nature: '', allergens: [], halal: false, hazards: '', storage: '', spec: '', supplier: '', origin: '' });
                this.openRaw.push(this.plan.raw.length - 1);
            },
            async restoreRaw() {
                if (!confirm(this.t.restoreRaw)) return;
                const response = await fetch(c.suggestedUrl, { headers: { Accept: 'application/json' } });
                if (response.ok) { this.plan.raw = await response.json(); this.openRaw = []; }
            },

            // ---- edit lifecycle ----
            startEdit() { if (!c.lockStructure) this.plan.hazards.forEach(h => this.ensureLimit(h)); this.editMode = true; },
            cancelEdit() {
                this.plan = this.clone(this.saved); this.editMode = false; this.openRaw = [];
                this.toast(this.t.cancelled);
            },
            problem() {
                const e = this.t.errors, n = v => v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? null : Number(v);
                if (this.plan.flow.some(s => !String(s.name || '').trim())) return ['flow', e.stage_name];
                if (this.plan.hazards.some(h => [h.s, h.l].some(v => n(v) !== null && !(n(v) >= 1 && n(v) <= 5)))) return ['hazards', e.score];
                if (this.plan.raw.some(r => n(r.pct) !== null && !(n(r.pct) >= 0 && n(r.pct) <= 100))) return ['raw', e.pct];
                if (this.rawTotal > 100.01) return ['raw', e.raw_total.replace(':total', this.fmtPct(this.rawTotal))];
                const keys = this.plan.hazards.map(h => h.stage + '|' + h.hazard);
                if (new Set(keys).size !== keys.length) return ['hazards', e.duplicate_hazard];
                return null;
            },
            payload() {
                const p = this.plan, n = v => v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? null : Number(v);
                return {
                    version: p.version, issueDate: p.issueDate, reviewCycle: p.reviewCycle, scope: p.scope, docStatus: p.docStatus,
                    product: p.product.map(r => ({ item: r.item, value: r.value, custom: !!r.custom })),
                    raw: p.raw.map(r => ({ ...r, pct: n(r.pct), halal: !!r.halal })),
                    flow: p.flow.map(s => ({ code: s.code, name: String(s.name || '').trim(), cond: !!s.cond })),
                    hazards: p.hazards.map(h => ({ stage: h.stage, hazard: h.hazard, s: n(h.s), l: n(h.l), cls: h.cls || null, measure: h.measure || '', just: h.just || '', cand: !!h.cand })),
                    limits: p.limits.map(l => ({ code: l.code, stage: l.stage, hazard: l.hazard, text: l.text || '', mon: l.mon || '', resp: l.resp || '', corr: l.corr || '', ver: l.ver || '' })),
                    ...(p.refs ? { refs: p.refs } : {}),
                };
            },
            async saveEdit() {
                const problem = this.problem();
                if (problem) { this.section = problem[0]; this.toast(problem[1]); return; }
                this.saving = true;
                try {
                    const response = await fetch(c.saveUrl, {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                        body: JSON.stringify(this.payload()),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) { this.toast(data.errors ? Object.values(data.errors)[0][0] : (data.message || this.t.errors.save_failed)); return; }
                    this.saved = data.plan; this.plan = this.clone(data.plan); this.editMode = false;
                    this.toast(data.message);
                } catch (error) {
                    this.toast(this.t.errors.save_failed);
                } finally {
                    this.saving = false;
                }
            },

            // ---- inline editing helpers ----
            nextStageCode() {
                const prefix = 'P' + String(parseInt(this.plan.id.slice(4), 10)).padStart(3, '0') + '-S';
                const used = [...this.saved.flow, ...this.plan.flow].map(s => s.code).filter(code => code.startsWith(prefix));
                const n = Math.max(0, ...used.map(code => parseInt(code.slice(prefix.length), 10) || 0));
                return prefix + String(n + 1).padStart(2, '0');
            },
            insertStep(i) {
                this.plan.flow.splice(i, 0, { code: this.nextStageCode(), name: '', cond: false });
                this.$nextTick(() => { const el = document.querySelectorAll('[data-flow-step]')[i]; if (el) el.focus(); });
            },
            removeStep(i) {
                const st = this.plan.flow[i], count = this.hazardsAt(st.code).length;
                if (count && !confirm(this.t.removeStage.replace(':name', st.name || st.code).replace(':count', count))) return;
                this.plan.flow.splice(i, 1);
                this.plan.hazards = this.plan.hazards.filter(h => h.stage !== st.code);
            },
            moveStep(i, step) {
                const target = i + step;
                if (target < 0 || target >= this.plan.flow.length) return;
                this.plan.flow.splice(target, 0, this.plan.flow.splice(i, 1)[0]);
            },
            /* A CCP / OPRP row needs a limit card to write in; an empty new card is dropped on save. */
            ensureLimit(h) {
                if ((h.cls !== 'CCP' && h.cls !== 'OPRP') || this.limitsFor(h).length) return;
                this.plan.limits.push({ code: null, stage: h.stage, hazard: h.hazard, label: '', summary: '', text: '', mon: '', resp: '', corr: '', ver: '', def: true });
            },
            addHazard(stage) {
                const used = new Set(this.hazardsAt(stage).map(h => h.hazard));
                const hazard = this.hazards.find(g => !used.has(g.code)) || this.hazards[0];
                if (!hazard) return;
                this.plan.hazards.push({ id: 'new-' + (++this.seq), stage, hazard: hazard.code, s: null, l: null, cls: 'PRP', measure: '', just: '', cand: false });
            },
            removeHazard(h) { const i = this.plan.hazards.indexOf(h); if (i > -1) this.plan.hazards.splice(i, 1); },
        });
    </script>
@endonce
