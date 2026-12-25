/**
 * Mailbox front end: the To / CC picker (recipientInput) and the message composer (mailComposer) that
 * keeps a draft on the server while it is written and lists the chosen files.
 */
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/**
 * Chips + live search over the area's `mailbox.recipients` endpoint. Hidden inputs `{name}[]` carry the
 * tokens; every change dispatches `recipients-changed` so the composer saves the draft.
 */
export const recipientInput = ({ url, name, initial = [] }) => ({
    chips: initial,
    q: '',
    results: [],
    open: false,
    active: 0,
    loading: false,
    timer: null,
    seq: 0,

    init() {
        // Tell the composer about recipients picked before the page loaded (a draft, ?to=).
        this.$nextTick(() => this.$dispatch('recipients-changed', { name, tokens: this.chips.map((chip) => chip.token), initial: true }));
    },

    search() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.fetch(), 180);
    },

    async fetch() {
        const seq = ++this.seq;
        this.loading = true;

        try {
            const response = await fetch(`${url}?q=${encodeURIComponent(this.q.trim())}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const data = response.ok ? await response.json() : { results: [] };

            if (seq !== this.seq) {
                return;
            }

            const chosen = new Set(this.chips.map((chip) => chip.token));
            this.results = (data.results ?? []).filter((entry) => !chosen.has(entry.token));
            this.active = 0;
            this.open = true;
        } finally {
            if (seq === this.seq) {
                this.loading = false;
            }
        }
    },

    add(entry) {
        if (!entry || this.chips.some((chip) => chip.token === entry.token)) {
            return;
        }

        this.chips.push(entry);
        this.q = '';
        this.open = false;
        this.changed();
        this.$nextTick(() => this.$refs.input?.focus());
    },

    remove(token) {
        this.chips = this.chips.filter((chip) => chip.token !== token);
        this.changed();
    },

    move(step) {
        if (!this.open || this.results.length === 0) {
            return;
        }

        this.active = (this.active + step + this.results.length) % this.results.length;
    },

    pick() {
        if (this.open && this.results[this.active]) {
            this.add(this.results[this.active]);
        }
    },

    backspace() {
        if (this.q === '' && this.chips.length) {
            this.remove(this.chips[this.chips.length - 1].token);
        }
    },

    changed() {
        this.$dispatch('recipients-changed', { name, tokens: this.chips.map((chip) => chip.token) });
    },
});

/**
 * The compose / reply form: saves a draft (debounced) while text or recipients change, and keeps the
 * chosen files in a list the user can trim before sending.
 */
export const mailComposer = ({ draftUrl, mode = 'new', thread = null, draftId = null, savedLabel = '' }) => ({
    draftId,
    savedAt: '',
    saving: false,
    timer: null,
    tokens: { to: [], cc: [] },
    files: [],
    sending: false,

    recipients(event) {
        this.tokens[event.detail.name] = event.detail.tokens;

        if (!event.detail.initial) {
            this.queue();
        }
    },

    queue() {
        if (mode === 'forward') {
            return;
        }

        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 1500);
    },

    async save() {
        const form = this.$el;
        const body = form.querySelector('[name=body]')?.value ?? '';
        const subject = form.querySelector('[name=subject]')?.value ?? '';

        if (this.sending || (body.trim() === '' && subject.trim() === '')) {
            return;
        }

        this.saving = true;

        try {
            const response = await fetch(draftUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    id: this.draftId,
                    mode: mode === 'new' ? 'new' : (form.querySelector('[name=all]:checked')?.value === '1' ? 'reply_all' : 'reply'),
                    thread,
                    to: this.tokens.to,
                    cc: this.tokens.cc,
                    subject,
                    body,
                    important: form.querySelector('[name=important]')?.checked ?? false,
                }),
            });

            if (response.ok) {
                const data = await response.json();
                this.draftId = data.id;
                this.savedAt = `${savedLabel} ${data.saved_at}`;
            }
        } finally {
            this.saving = false;
        }
    },

    pickFiles(event) {
        this.files = [...this.files, ...event.target.files];
        this.syncFiles();
    },

    removeFile(index) {
        this.files.splice(index, 1);
        this.syncFiles();
    },

    syncFiles() {
        const transfer = new DataTransfer();
        this.files.forEach((file) => transfer.items.add(file));
        this.$refs.files.files = transfer.files;
    },

    size(bytes) {
        return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
    },

    submit() {
        clearTimeout(this.timer);
        this.sending = true;
    },
});

/**
 * The «translate» hint on one message: asks the area's `mailbox.translate` endpoint once, then toggles the
 * translation panel (labelled with the original language) under the message.
 */
export const mailTranslation = ({ url, failed }) => ({
    open: false,
    loading: false,
    loaded: false,
    text: '',
    notice: '',
    original: '',
    direction: 'ltr',
    error: '',

    async toggle() {
        if (this.open) {
            this.open = false;

            return;
        }

        if (!this.loaded) {
            await this.load();
        }

        this.open = this.loaded;
    },

    async load() {
        this.loading = true;
        this.error = '';

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                this.error = data.message || failed;

                return;
            }

            Object.assign(this, { text: data.text, notice: data.notice, original: data.original, direction: data.direction, loaded: true });
        } catch {
            this.error = failed;
        } finally {
            this.loading = false;
        }
    },
});
