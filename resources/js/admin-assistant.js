/**
 * The admin chat assistant (components/admin-assistant.blade.php, Admin\AssistantController).
 *
 * Sends the admin's message to POST admin/assistant/message and shows the reply, the buttons (offer_choices) and
 * the draft cards. A dropped Excel file goes to admin/assistant/upload; the drafts it made come back as cards and a
 * follow-up message asks the assistant to explain them. The conversation itself lives on the server (session
 * token); what is on screen is kept in localStorage while the server says it is the same chat (`chat`).
 */
const STORE_KEY = 'safora-admin-assistant';
const STATE_KEY = 'safora-admin-assistant-state';
const MAX_KEPT = 80;

const store = {
    get(key) {
        try {
            return JSON.parse(window.localStorage.getItem(key) ?? 'null');
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            window.localStorage.setItem(key, JSON.stringify(value));
        } catch {
            // Full or blocked: only this page keeps it.
        }
    },
};

const escapeHtml = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

/**
 * Escaped text with **bold**, line breaks and links to this site turned into HTML.
 */
const formatText = (text) => escapeHtml(text)
    .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
    .replace(/(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/g, (url) => (url.startsWith(window.location.origin) ? `<a href="${url}" class="underline font-bold">${url}</a>` : url))
    .replace(/\n/g, '<br>');

export const adminAssistant = (config) => ({
    state: 'closed', // open | min | closed
    items: [],
    message: '',
    busy: false,
    chat: config.chat ?? '',
    dragging: false,

    init() {
        const saved = store.get(STORE_KEY);

        if (saved && saved.chat && saved.chat === this.chat && Array.isArray(saved.items)) {
            this.items = saved.items;
        }

        const state = store.get(STATE_KEY);
        this.state = ['open', 'min'].includes(state) ? state : 'closed';
        this.$watch('state', (value) => store.set(STATE_KEY, value));
        this.$nextTick(() => this.scroll());
    },

    open() {
        this.state = 'open';
        this.$nextTick(() => {
            this.scroll();
            this.$refs.input?.focus();
        });
    },

    format: formatText,

    add(item) {
        this.items.push(item);
        this.remember();
        this.$nextTick(() => this.scroll());
    },

    remember() {
        if (this.chat) {
            store.set(STORE_KEY, { chat: this.chat, items: this.items.slice(-MAX_KEPT) });
        }
    },

    scroll() {
        if (this.$refs.log) {
            this.$refs.log.scrollTop = this.$refs.log.scrollHeight;
        }
    },

    async post(url, body) {
        const isForm = body instanceof FormData;
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                'X-Requested-With': 'XMLHttpRequest',
                ...(isForm ? {} : { 'Content-Type': 'application/json' }),
            },
            body: isForm ? body : JSON.stringify(body ?? {}),
        });

        if (response.status === 429) {
            return { reply: config.strings.tooMany, error: true };
        }

        const data = await response.json().catch(() => ({}));

        if (!response.ok && !data.reply) {
            const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;

            return { reply: first ?? config.strings.error, error: true };
        }

        return data;
    },

    /**
     * Shows the server's answer: draft cards, the reply text, then buttons.
     */
    show(data) {
        if (data.chat && data.chat !== this.chat) {
            this.chat = data.chat;
        }

        const ui = Array.isArray(data.ui) ? data.ui : [];
        ui.filter((u) => u.type === 'draft').forEach((u) => this.add({ role: 'bot', kind: 'draft', ui: u }));

        if (data.reply || ui.length === 0) {
            this.add({ role: 'bot', kind: data.error ? 'error' : 'text', text: data.reply || config.strings.error });
        }

        ui.filter((u) => u.type === 'choices').forEach((u) => this.add({ role: 'bot', kind: 'choices', ui: u, picked: [...(u.selected ?? [])], done: false }));
    },

    async send(text = null) {
        text = String(text ?? this.message).trim();

        if (!text || this.busy) {
            return;
        }

        this.busy = true;
        this.items.forEach((item) => {
            if (item.kind === 'choices') {
                item.done = true;
            }
        });
        this.add({ role: 'user', kind: 'text', text });
        this.message = '';

        try {
            this.show(await this.post(config.url, { message: text }));
        } catch {
            this.show({ reply: config.strings.error, error: true });
        } finally {
            this.busy = false;
            this.$nextTick(() => this.$refs.input?.focus());
        }
    },

    choose(item, option) {
        if (item.done || this.busy) {
            return;
        }

        if (item.ui.multiple) {
            item.picked = item.picked.includes(option) ? item.picked.filter((o) => o !== option) : [...item.picked, option];

            return;
        }

        this.send(option);
    },

    confirmChoices(item) {
        if (!item.done && item.picked.length) {
            this.send(item.picked.join('، '));
        }
    },

    async upload(file) {
        if (!file || this.busy) {
            return;
        }

        this.busy = true;
        this.add({ role: 'user', kind: 'text', text: `📎 ${file.name}` });
        this.add({ role: 'bot', kind: 'text', text: config.strings.uploading, temporary: true });

        const form = new FormData();
        form.append('file', file);
        let data;

        try {
            data = await this.post(config.uploadUrl, form);
        } catch {
            data = { reply: config.strings.error, error: true };
        }

        this.items = this.items.filter((item) => !item.temporary);
        this.busy = false;
        this.show({ ...data, reply: data.error ? data.reply : '' , ui: data.ui });

        if (data.followup) {
            await this.send(data.followup);
        }
    },

    pickFile(event) {
        const file = event.target.files?.[0];
        event.target.value = '';
        this.upload(file);
    },

    drop(event) {
        this.dragging = false;
        const file = event.dataTransfer?.files?.[0];

        if (file && /\.xlsx$/i.test(file.name)) {
            this.upload(file);
        }
    },

    async reset() {
        if (this.busy) {
            return;
        }

        await this.post(config.resetUrl).catch(() => null);
        this.items = [];
        this.chat = '';
        store.set(STORE_KEY, null);
        this.$refs.input?.focus();
    },

    keydown(event) {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            this.send();
        }
    },
});
