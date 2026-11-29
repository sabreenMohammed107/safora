{{-- Alpine state of a trace file page (shared by the admin and portal trace screens). --}}
    @once
        <script>
            /* Trace file of one product: edits change a copy of the rows; Save sends them, Cancel restores the saved file. */
            window.productTracePage = (c) => ({
                tabs: c.tabs, saved: c.trace, section: 'tr01', editMode: false, saving: false, previewRow: null, toastMsg: '', seq: 0, toastTimer: null,
                trace: (() => {
                    const copy = JSON.parse(JSON.stringify(c.trace));
                    let n = 0;
                    Object.keys(copy.records).forEach(k => copy.records[k] = copy.records[k].map(row => ({ ...row, _id: 'i' + (++n) })));
                    return copy;
                })(),
                init() {
                    const hash = location.hash.slice(1);
                    if (this.tabs[hash]) this.section = hash;
                    this.$watch('section', s => history.replaceState(null, '', '#' + s));
                    window.addEventListener('beforeunload', e => { if (this.editMode) e.preventDefault(); });
                },
                load(trace) {
                    this.saved = trace;
                    const copy = JSON.parse(JSON.stringify(trace));
                    Object.keys(copy.records).forEach(k => copy.records[k] = copy.records[k].map(row => ({ ...row, _id: 'r' + (++this.seq) })));
                    this.trace = copy;
                },
                toast(message) { this.toastMsg = message; clearTimeout(this.toastTimer); this.toastTimer = setTimeout(() => this.toastMsg = '', 3200); },
                display(field, value) { return field.type === 'select' ? (field.options[value] || value || '') : (value || ''); },
                startEdit() { this.editMode = true; },
                cancelEdit() { this.load(this.saved); this.editMode = false; this.toast(c.t.cancelled); },
                addRow(key) {
                    const row = { _id: 'r' + (++this.seq) };
                    this.tabs[key].fields.forEach(f => row[f.key] = '');
                    this.trace.records[key].push(row);
                },
                readiness() {
                    const rows = this.trace.records.tr11;
                    return rows.length ? Math.round(rows.filter(r => r.yesNo === 'yes').length / rows.length * 100) : 0;
                },
                balance() {
                    const rows = this.trace.records.tr06;
                    const sum = category => rows.filter(r => r.category === category).reduce((total, r) => total + (parseFloat(r.qty) || 0), 0);
                    return {
                        first: sum('batch_production') - (sum('site_stock') + sum('distributed')),
                        second: sum('distributed') - (sum('recovered') + sum('consumed')),
                    };
                },
                async saveEdit() {
                    this.saving = true;
                    const records = Object.fromEntries(Object.entries(this.trace.records).map(([k, rows]) => [k, rows.map(({ _id, ...row }) => row)]));
                    try {
                        const response = await fetch(c.saveUrl, {
                            method: 'PUT',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                            body: JSON.stringify({ notes: this.trace.notes, records }),
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) { this.toast(data.errors ? Object.values(data.errors)[0][0] : c.t.failed); return; }
                        this.load(data.trace); this.editMode = false; this.toast(data.message);
                    } catch (error) {
                        this.toast(c.t.failed);
                    } finally {
                        this.saving = false;
                    }
                },
            });
        </script>
    @endonce
