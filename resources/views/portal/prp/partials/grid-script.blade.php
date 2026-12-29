{{-- Alpine component of the PRP records grid (11_ClientCenter.html, ws.formCode): Excel-like rows, inline
     editing, a value (fx) bar, pinned columns and keyboard shortcuts. Rows are saved one at a time through
     the same record routes as the full form (JSON), so RecordValidator and the route permissions apply. --}}
@once
    <script>
        window.prpGrid = (config) => ({
            columns: config.columns,
            rows: [],
            filter: config.filter || 'all',
            q: config.q || '',
            pins: [],
            active: { r: -1, c: -1 },
            deleting: null,
            flashUid: null,
            toast: { text: '', tone: 'ok', timer: null },
            nextUid: 1,

            init() {
                this.pins = this.loadPins();
                this.rows = config.rows.map((record) => this.fromServer(record));

                if (config.canCreate && this.rows.length === 0 && config.seedRows.length) {
                    config.seedRows.forEach((seed) => this.rows.push({ ...this.blankRow(), data: this.withDefaults(seed), template: true }));
                }

                this.ensureNewRow();
                window.addEventListener('beforeunload', (event) => {
                    if (this.rows.some((row) => this.isEditable(row) && this.isDirty(row) && ! row.template)) {
                        event.preventDefault();
                        event.returnValue = '';
                    }
                });
                setTimeout(() => this.scrollToEnd(), 0);
            },

            /* ── rows ───────────────────────────────────────────── */
            blankRow() {
                return {
                    uid: this.nextUid++, id: null, data: {}, original: {}, status: null, recordDate: null, nonconforming: false,
                    openNc: false, author: null, updatedAt: null, updateUrl: null, destroyUrl: null,
                    isNew: true, editing: true, saving: false, template: false, errors: {},
                };
            },
            fromServer(record) {
                const data = {};
                this.columns.forEach((col) => {
                    const value = record.data[col.key];
                    data[col.key] = value === null || value === undefined ? '' : String(value);
                });

                return {
                    ...this.blankRow(), id: record.id, data, original: { ...data }, status: record.status, recordDate: record.record_date,
                    nonconforming: record.nonconforming, openNc: record.open_nc, author: record.author, updatedAt: record.updated_at,
                    updateUrl: record.update_url, destroyUrl: record.destroy_url, isNew: false, editing: false,
                };
            },
            withDefaults(values = {}) {
                const data = {};
                const now = new Date();
                const last = this.lastSaved();
                const previous = [...this.rows].reverse().find((row) => row.isNew);
                this.columns.forEach((col) => {
                    if (col.key === 'date' && col.type === 'date') {
                        data[col.key] = config.today;
                    } else if (col.key === 'time' && col.type === 'time') {
                        data[col.key] = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
                    } else if (values[col.key] !== undefined && values[col.key] !== null) {
                        data[col.key] = String(values[col.key]);
                    } else if (this.isPinned(col.key)) {
                        data[col.key] = (previous && previous.data[col.key]) || (last ? (last.data[col.key] ?? '') : '');
                    } else {
                        data[col.key] = '';
                    }
                });

                return data;
            },
            lastSaved() {
                return [...this.rows].reverse().find((row) => ! row.isNew) || null;
            },
            isEditable(row) {
                return !! row && (row.isNew ? config.canCreate : row.editing && config.canEdit);
            },
            isDirty(row) {
                if (! row) {
                    return false;
                }
                if (row.isNew) {
                    return row.template || this.columns.some((col) => ! ['date', 'time'].includes(col.key) && ! this.isPinned(col.key) && (row.data[col.key] ?? '') !== '');
                }

                return this.columns.some((col) => (row.data[col.key] ?? '') !== (row.original[col.key] ?? ''));
            },
            emptyNewRow() {
                return this.rows.find((row) => row.isNew && ! row.template && ! this.isDirty(row));
            },
            ensureNewRow() {
                if (config.canCreate && ! this.emptyNewRow()) {
                    this.rows.push({ ...this.blankRow(), data: this.withDefaults() });
                }
            },
            addRow() {
                this.filter = 'all';
                const empty = this.emptyNewRow();
                const focused = this.visibleRows[this.active.r];
                if (empty && focused !== empty) {
                    return this.focusRow(empty);
                }
                const row = { ...this.blankRow(), data: this.withDefaults() };
                this.rows.push(row);
                this.focusRow(row);
            },
            copyLast() {
                const last = this.lastSaved();
                if (! last) {
                    return;
                }
                this.filter = 'all';
                const values = { ...last.data };
                delete values.date;
                delete values.time;
                const row = { ...this.blankRow(), data: this.withDefaults(values), template: true };
                const empty = this.emptyNewRow();
                empty ? this.rows.splice(this.rows.indexOf(empty), 0, row) : this.rows.push(row);
                this.focusRow(row);
                this.notify(config.i18n.copiedLast);
            },
            startEdit(row, column = null) {
                if (! row || row.isNew || ! config.canEdit || row.editing) {
                    return;
                }
                row.editing = true;
                row.original = { ...row.data };
                this.focusRow(row, column ?? (this.active.c >= 0 ? this.active.c : 0));
            },
            cancelEdit(row) {
                if (row.isNew) {
                    if (row.template || this.rows.filter((item) => item.isNew).length > 1) {
                        this.removeLocal(row);
                    } else {
                        row.data = this.withDefaults();
                        row.errors = {};
                    }

                    return;
                }
                row.data = { ...row.original };
                row.errors = {};
                row.editing = false;
            },
            removeLocal(row) {
                this.rows.splice(this.rows.indexOf(row), 1);
                this.ensureNewRow();
            },

            /* ── saving ─────────────────────────────────────────── */
            async request(url, method, body = null) {
                return fetch(url, {
                    method,
                    headers: {
                        'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: body ? JSON.stringify(body) : null,
                });
            },
            async save(row) {
                if (! row || row.saving || ! this.isEditable(row) || (row.isNew && ! this.isDirty(row))) {
                    return false;
                }
                if (! row.isNew && ! this.isDirty(row)) {
                    row.editing = false;

                    return true;
                }
                row.saving = true;
                row.errors = {};
                let response;
                try {
                    response = await this.request(row.isNew ? config.storeUrl : row.updateUrl, row.isNew ? 'POST' : 'PUT', { data: row.data });
                } catch (error) {
                    row.saving = false;
                    this.notify(config.i18n.network, 'error');

                    return false;
                }
                const json = await response.json().catch(() => ({}));
                row.saving = false;

                if (! response.ok) {
                    if (response.status === 422 && json.errors) {
                        Object.entries(json.errors).forEach(([key, messages]) => { row.errors[key.replace(/^data\./, '')] = messages[0]; });
                        this.notify(config.i18n.fixCells, 'error');
                    } else {
                        this.notify(response.status === 419 ? config.i18n.sessionExpired : (json.message || config.i18n.network), 'error');
                    }

                    return false;
                }

                const saved = this.fromServer(json.record);
                Object.assign(row, { ...saved, uid: row.uid });
                if (! ['all', 'today'].includes(this.filter) && ! this.matchesFilter(row, this.filter)) {
                    this.filter = 'all';
                }
                this.ensureNewRow();
                this.flash(row);
                this.notify(json.message);

                return true;
            },
            async destroy(row) {
                this.deleting = null;
                if (row.isNew) {
                    return this.removeLocal(row);
                }
                row.saving = true;
                try {
                    const response = await this.request(row.destroyUrl, 'DELETE');
                    const json = await response.json().catch(() => ({}));
                    row.saving = false;
                    if (! response.ok) {
                        return this.notify(response.status === 419 ? config.i18n.sessionExpired : (json.message || config.i18n.network), 'error');
                    }
                    this.removeLocal(row);
                    this.notify(json.message);
                } catch (error) {
                    row.saving = false;
                    this.notify(config.i18n.network, 'error');
                }
            },

            /* ── filters & search ───────────────────────────────── */
            matchesFilter(row, filter) {
                return filter === 'all'
                    || (filter === 'today' && (row.recordDate || row.data.date) === config.today)
                    || (filter === 'incomplete' && row.status === 'draft')
                    || (filter === 'nonconforming' && row.nonconforming);
            },
            count(filter) {
                return this.rows.filter((row) => ! row.isNew && this.matchesFilter(row, filter)).length;
            },
            get savedCount() {
                return this.rows.filter((row) => ! row.isNew).length;
            },
            get visibleRows() {
                const needle = window.normalizeSearch ? window.normalizeSearch(this.q) : this.q.toLowerCase();

                return this.rows.filter((row) => {
                    if (row.isNew || row.editing) {
                        return true;
                    }
                    if (! this.matchesFilter(row, this.filter)) {
                        return false;
                    }
                    if (needle === '') {
                        return true;
                    }
                    const text = [...this.columns.map((col) => this.display(row, col)), row.author || ''].join(' ');

                    return (window.normalizeSearch ? window.normalizeSearch(text) : text.toLowerCase()).includes(needle);
                });
            },

            /* ── cells ──────────────────────────────────────────── */
            display(row, col) {
                const value = row.data[col.key] ?? '';
                const option = col.options.find((item) => item.value === value);

                return option ? option.label : value;
            },
            inputType(col) {
                return { number: 'number', date: 'date', time: 'time', datetime: 'datetime-local' }[col.type] || 'text';
            },
            isMono(col) {
                return ['number', 'date', 'time', 'datetime'].includes(col.type);
            },
            cellClass(row, col) {
                const value = row.data[col.key] ?? '';
                if (row.errors[col.key]) {
                    return 'c-error';
                }
                if (value === 'fail' && (col.type === 'passfail' || col.key === 'result')) {
                    return 'c-fail';
                }
                if (value === 'pass' && (col.type === 'passfail' || col.key === 'result')) {
                    return 'c-pass';
                }
                if (col.required && value === '' && ! (row.isNew && ! this.isDirty(row))) {
                    return 'c-missing';
                }

                return '';
            },
            missing(row) {
                return this.columns.filter((col) => col.required && (row.data[col.key] ?? '') === '');
            },
            rowState(row) {
                const i18n = config.i18n;
                if (row.saving) {
                    return { label: i18n.saving, cls: 'bg-canvas text-ink/60', icon: 'fa-spinner fa-spin' };
                }
                if (Object.keys(row.errors).length) {
                    return { label: i18n.error, cls: 'bg-rose text-white', icon: 'fa-circle-exclamation', tip: Object.values(row.errors).join(' · ') };
                }
                if (row.isNew) {
                    if (row.template && ! this.isDirty(row)) {
                        return { label: i18n.templateRow, cls: 'bg-teal-soft text-teal-deep', icon: 'fa-wand-magic-sparkles' };
                    }

                    return this.isDirty(row)
                        ? { label: row.template ? i18n.templateRow + ' · ' + i18n.unsaved : i18n.unsaved, cls: 'bg-brand text-ink', icon: 'fa-keyboard' }
                        : { label: i18n.newRow, cls: 'bg-emerald-soft text-emerald-deep', icon: 'fa-plus' };
                }
                if (row.editing && this.isDirty(row)) {
                    return { label: i18n.unsaved, cls: 'bg-brand text-ink', icon: 'fa-keyboard' };
                }
                const missing = this.missing(row);
                if (missing.length) {
                    return { label: i18n.missing.replace(':count', missing.length), cls: 'bg-rose-soft text-rose-deep', icon: 'fa-circle-exclamation', tip: i18n.missingTip.replace(':fields', missing.map((col) => col.label).join(@js(__('common.list_separator')))) };
                }
                if (row.nonconforming) {
                    return { label: i18n.nonconforming, cls: 'bg-amber-soft text-amber-deep', icon: 'fa-triangle-exclamation' };
                }

                return { label: i18n.saved, cls: 'bg-emerald-soft text-emerald-deep', icon: 'fa-check', tip: [row.author, row.updatedAt].filter(Boolean).join(' · ') };
            },
            colWidth(col) {
                const widths = { date: 128, time: 92, datetime: 180, number: 96, passfail: 116, sign: 120, textarea: 240, text: 170 };
                if (col.type === 'select') {
                    return Math.max(110, Math.max(0, ...col.options.map((option) => option.label.length)) * 8 + 40);
                }

                return widths[col.type] || 170;
            },
            get gridWidth() {
                return 44 + 118 + 84 + this.columns.reduce((total, col) => total + this.colWidth(col), 0);
            },
            colLetter(index) {
                let letters = '';
                let n = index + 1;
                while (n > 0) {
                    const m = (n - 1) % 26;
                    letters = String.fromCharCode(65 + m) + letters;
                    n = Math.floor((n - 1) / 26);
                }

                return letters;
            },
            firstEditableCol(row) {
                const index = this.columns.findIndex((col) => ! ['date', 'time'].includes(col.key) && ! (this.isPinned(col.key) && row && row.data[col.key]));

                return index < 0 ? 0 : index;
            },

            /* ── pins (per form, this browser) ──────────────────── */
            loadPins() {
                try {
                    const saved = JSON.parse(localStorage.getItem('safora_prp_pins_' + config.formCode) || 'null');
                    if (Array.isArray(saved)) {
                        return saved;
                    }
                } catch (error) {
                    // Storage blocked: fall back to the default pins.
                }

                return this.columns.filter((col) => col.type === 'sign').map((col) => col.key);
            },
            isPinned(key) {
                return this.pins.includes(key);
            },
            togglePin(key) {
                this.pins = this.isPinned(key) ? this.pins.filter((item) => item !== key) : [...this.pins, key];
                try {
                    localStorage.setItem('safora_prp_pins_' + config.formCode, JSON.stringify(this.pins));
                } catch (error) {
                    // Storage blocked: pins last for this page only.
                }
            },

            /* ── value (fx) bar ─────────────────────────────────── */
            trackCell(event) {
                const target = event.target;
                if (target.dataset && target.dataset.r !== undefined) {
                    this.active = { r: +target.dataset.r, c: +target.dataset.c };
                }
            },
            get activeRow() {
                return this.visibleRows[this.active.r] || null;
            },
            get activeCol() {
                return this.columns[this.active.c] || null;
            },
            cellRef() {
                return this.active.c >= 0 && this.activeRow ? this.colLetter(this.active.c) + (this.active.r + 1) : '—';
            },
            activeValue() {
                return this.activeRow && this.activeCol ? this.display(this.activeRow, this.activeCol) : '';
            },
            fxLocked() {
                return ! this.activeCol || ! this.isEditable(this.activeRow) || ['select', 'passfail'].includes(this.activeCol.type);
            },
            setActiveValue(value) {
                if (! this.fxLocked()) {
                    this.activeRow.data[this.activeCol.key] = value;
                }
            },

            /* ── focus & keyboard ───────────────────────────────── */
            focusCell(r, c) {
                // A timer (not $nextTick) so focus also moves while the tab is in the background.
                setTimeout(() => {
                    const cell = this.$root.querySelector(`[data-r="${r}"][data-c="${c}"]`);
                    if (cell) {
                        cell.focus();
                        cell.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                        if (cell.select && ! cell.readOnly && ['text', 'number'].includes(cell.type)) {
                            try { cell.select(); } catch (error) { /* not selectable */ }
                        }
                    }
                }, 30);
            },
            focusRow(row, column = null) {
                setTimeout(() => {
                    const r = this.visibleRows.indexOf(row);
                    if (r > -1) {
                        this.focusCell(r, column ?? this.firstEditableCol(row));
                    }
                }, 0);
            },
            scrollToEnd() {
                const box = this.$refs.gridBox;
                if (box) {
                    box.scrollTop = box.scrollHeight;
                }
            },
            flash(row) {
                this.flashUid = row.uid;
                setTimeout(() => { if (this.flashUid === row.uid) { this.flashUid = null; } }, 1700);
            },
            notify(text, tone = 'ok') {
                if (! text) {
                    return;
                }
                clearTimeout(this.toast.timer);
                this.toast = { text, tone, timer: setTimeout(() => { this.toast.text = ''; }, tone === 'error' ? 5000 : 2600) };
            },
            async onKey(event) {
                const target = event.target;
                if (! target.dataset || target.dataset.r === undefined) {
                    return;
                }
                const r = +target.dataset.r;
                const c = +target.dataset.c;
                const row = this.visibleRows[r];
                const isSelect = target.tagName === 'SELECT';

                if (event.key === 'Enter' && ! event.shiftKey) {
                    event.preventDefault();
                    if (! this.isEditable(row)) {
                        return this.focusCell(Math.min(r + 1, this.visibleRows.length - 1), c);
                    }
                    const wasNew = row.isNew;
                    if (await this.save(row)) {
                        if (wasNew) {
                            const next = this.emptyNewRow() || this.rows.find((item) => item.isNew && item !== row);
                            next ? this.focusRow(next) : this.focusCell(Math.min(r + 1, this.visibleRows.length - 1), c);
                            setTimeout(() => this.scrollToEnd(), 60);
                        } else {
                            this.focusCell(Math.min(this.visibleRows.indexOf(row) + 1, this.visibleRows.length - 1), c);
                        }
                    }
                } else if ((event.key === 'Enter' && event.shiftKey) || (event.key === 'ArrowUp' && ! isSelect)) {
                    event.preventDefault();
                    if (r > 0) {
                        this.focusCell(r - 1, c);
                    }
                } else if (event.key === 'ArrowDown' && ! isSelect) {
                    event.preventDefault();
                    if (r < this.visibleRows.length - 1) {
                        this.focusCell(r + 1, c);
                    }
                } else if ((event.key === 'd' || event.key === 'D' || event.code === 'KeyD') && (event.ctrlKey || event.metaKey)) {
                    event.preventDefault();
                    const above = this.visibleRows[r - 1];
                    if (! above) {
                        return;
                    }
                    if (! this.isEditable(row)) {
                        this.startEdit(row, c);
                    }
                    if (this.isEditable(row)) {
                        row.data[this.columns[c].key] = above.data[this.columns[c].key] ?? '';
                    }
                } else if (event.key === 'F2') {
                    event.preventDefault();
                    this.startEdit(row, c);
                } else if (event.key === 'Escape' && this.isEditable(row)) {
                    event.preventDefault();
                    this.cancelEdit(row);
                    this.focusCell(Math.min(r, this.visibleRows.length - 1), c);
                }
            },
        });
    </script>
@endonce
