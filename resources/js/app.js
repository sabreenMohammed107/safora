import Alpine from 'alpinejs';
import { adminAssistant } from './admin-assistant';
import { mailComposer, mailTranslation, recipientInput } from './mailbox';

/**
 * Folds text for live search: lower case, no Latin accents, no Arabic harakat or tatweel, one alef for
 * أ/إ/آ/ٱ, ي for ى/ئ, و for ؤ, ه for ة, and Western digits for Arabic-Indic ones.
 */
const normalizeSearch = (value) =>
    String(value ?? '')
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[̀-ًͯ-ٰٟـ]/g, '')
        .replace(/[أإآٱ]/g, 'ا')
        .replace(/[ىئ]/g, 'ي')
        .replace(/ؤ/g, 'و')
        .replace(/ة/g, 'ه')
        .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x0660))
        .replace(/\s+/g, ' ')
        .trim();

/**
 * Live list filter. Inside the component, every `[data-search="…"]` element is hidden when its text
 * doesn't contain the query, a `[data-search-group]` is hidden when none of its items is left, and
 * `noMatch` turns true when nothing matches. Spread it into a bigger component with
 * `x-data="{ picked: [], ...listSearch() }"`, or use it alone as `x-data="listSearch()"`.
 */
const listSearch = (initial = '') => ({
    q: initial,
    noMatch: false,

    init() {
        this.$watch('q', () => this.filterList());
        this.filterList();
    },

    filterList() {
        const needle = normalizeSearch(this.q);
        let shown = 0;

        this.$root.querySelectorAll('[data-search]').forEach((item) => {
            item.searchText ??= normalizeSearch(item.dataset.search);
            const match = needle === '' || item.searchText.includes(needle);
            item.hidden = !match;
            shown += match ? 1 : 0;
        });

        this.$root.querySelectorAll('[data-search-group]').forEach((group) => {
            group.hidden = needle !== '' && group.querySelector('[data-search]:not([hidden])') === null;
        });

        this.noMatch = needle !== '' && shown === 0;
    },
});

/**
 * Searchable hazard picker (<x-hazard-picker>): filters the general hazards by code, name or type while
 * typing, with type chips and keyboard moves. `value` is the picked hazard's id or code; with
 * `x-modelable="value"` it binds to a parent model, and a `picked` event carries the new value.
 */
const hazardPicker = ({ items = [], value = '' } = {}) => ({
    items: items.map((item) => ({
        ...item,
        value: String(item.value),
        search: normalizeSearch(`${item.code} ${item.name} ${item.en ?? ''} ${item.type ?? ''}`),
    })),
    value: String(value ?? ''),
    q: '',
    type: '',
    open: false,
    active: 0,

    init() {
        this.$watch('q', () => (this.active = 0));
        this.$watch('type', () => (this.active = 0));
    },

    get types() {
        return [...new Set(this.items.map((item) => item.type).filter(Boolean))];
    },

    get list() {
        const needle = normalizeSearch(this.q);

        return this.items.filter((item) => (this.type === '' || item.type === this.type) && (needle === '' || item.search.includes(needle)));
    },

    get current() {
        return this.items.find((item) => item.value === String(this.value ?? '')) ?? null;
    },

    toggle() {
        this.open ? this.close() : this.show();
    },

    show() {
        this.open = true;
        this.active = Math.max(0, this.list.findIndex((item) => item.value === String(this.value ?? '')));
        this.$nextTick(() => {
            this.$refs.search?.focus();
            this.scrollActive();
        });
    },

    close() {
        this.open = false;
        this.q = '';
        this.type = '';
    },

    move(step) {
        if (this.list.length === 0) {
            return;
        }

        this.active = (this.active + step + this.list.length) % this.list.length;
        this.$nextTick(() => this.scrollActive());
    },

    scrollActive() {
        this.$refs.list?.querySelector(`[data-index="${this.active}"]`)?.scrollIntoView({ block: 'nearest' });
    },

    pickActive() {
        const item = this.list[this.active];

        if (item) {
            this.choose(item);
        }
    },

    choose(item) {
        this.value = item.value;
        this.close();
        this.$dispatch('picked', item.value);
        this.$refs.button?.focus();
    },
});

/** Desktop portal sidebar: icons only or full, kept in localStorage (applied early in the portal layout's head). */
const SIDEBAR_KEY = 'safora_portal_sidebar_collapsed';

const portalShell = () => ({
    sidebarOpen: false,
    sidebarCollapsed: document.documentElement.dataset.sidebar === 'collapsed',

    toggleSidebar() {
        this.sidebarCollapsed = !this.sidebarCollapsed;

        if (this.sidebarCollapsed) {
            document.documentElement.dataset.sidebar = 'collapsed';
        } else {
            delete document.documentElement.dataset.sidebar;
        }

        try {
            localStorage.setItem(SIDEBAR_KEY, this.sidebarCollapsed ? '1' : '0');
        } catch {
            // Storage blocked (private mode): the choice lasts for this page only.
        }
    },
});

/**
 * Re-reads the current page and swaps every `[data-live="key"]` element for its fresh copy, so a save
 * made over AJAX shows everywhere (tables, diagrams, headers) without reloading. Alpine starts the new nodes.
 */
const refreshLiveRegions = async () => {
    const response = await fetch(window.location.pathname + window.location.search, { headers: { Accept: 'text/html' } });

    if (!response.ok) {
        return;
    }

    const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');

    document.querySelectorAll('[data-live]').forEach((region) => {
        const replacement = fresh.querySelector(`[data-live="${CSS.escape(region.dataset.live)}"]`);

        if (replacement) {
            region.replaceWith(document.importNode(replacement, true));
        }
    });
};

/**
 * A form saved over AJAX: `<form x-data="liveForm({ failed: '…' })" @submit.prevent="submit()">`. Sends the
 * form as JSON-accepting POST (method spoofing and CSRF come from the form's own fields), keeps the
 * server's validation errors in `errors` (keyed like `name.ar`), shows `message`, then refreshes the
 * page's `[data-live]` regions.
 */
const liveForm = (options = {}) => ({
    saving: false,
    ok: false,
    message: '',
    errors: {},

    async submit() {
        if (this.saving) {
            return;
        }

        this.saving = true;
        this.errors = {};
        this.message = '';

        try {
            const response = await fetch(this.$root.action, {
                method: 'POST',
                body: new FormData(this.$root),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json().catch(() => ({}));

            this.ok = response.ok;
            this.errors = response.status === 422 ? (data.errors ?? {}) : {};
            this.message = data.message ?? (response.ok ? '' : options.failed ?? '');

            if (response.ok) {
                await refreshLiveRegions();
            }
        } catch {
            this.ok = false;
            this.message = options.failed ?? '';
        } finally {
            this.saving = false;
        }
    },

    error(field) {
        return (this.errors[field] ?? [])[0] ?? '';
    },
});

window.Alpine = Alpine;
window.normalizeSearch = normalizeSearch;
window.listSearch = listSearch;
window.hazardPicker = hazardPicker;
window.liveForm = liveForm;
window.refreshLiveRegions = refreshLiveRegions;

Alpine.data('listSearch', listSearch);
Alpine.data('hazardPicker', hazardPicker);
Alpine.data('portalShell', portalShell);
Alpine.data('liveForm', liveForm);
Alpine.data('adminAssistant', adminAssistant);
Alpine.data('recipientInput', recipientInput);
Alpine.data('mailComposer', mailComposer);
Alpine.data('mailTranslation', mailTranslation);

Alpine.start();
