/*
 * Builder Popups: field type `popups-picker` for the Popup element's rules.
 *
 * A searchable multi-select whose choices come from the route `popups/options` while the editor
 * types, so a page, category or language created after the customizer opened shows up. The stored
 * value is a list of strings (page ids, `taxonomy:slug` / `category:<id>` terms, language codes,
 * roles). Pages, terms and groups show their parents in the name ("Pricing › About") and their id,
 * faded, in front of it, so equal names can be told apart.
 *
 * Loaded as a module after YOOtheme's customizer script, which exposes the field registry
 * (window.$fields), the HTTP client (window.yootheme.http: route + CSRF header) and Vue 2.7. All are
 * internal and undocumented: if one is missing, nothing is registered, a warning names it, and the
 * rules already saved keep working on the site (they are decided on the server).
 * Vue 2.7 runtime only (no template compiler), hence a render function.
 *
 * Keyboard: type to search, Up/Down to move, Enter to pick, Escape to close, Backspace on an
 * empty search removes the last pick. ARIA: combobox + listbox, result count in a live region.
 *
 * Many picks: click picks to mark them (toggle buttons), then "Remove selected"; or "Clear all"
 * (asks first). Past COLLAPSE_AT picks the labels collapse ("Show all") and a filter appears.
 *
 * Requests: nothing is loaded up front. A search (GET) answers at most 50 matches and says when
 * there are more. Names of picks are asked by POST in batches of NAMES_BATCH (a URL cannot carry
 * hundreds of values). Answers are kept CACHE_MS and shared by every picker field; identical
 * requests in flight are shared. A reload of the customizer clears it.
 */

const registry = window.$fields;
const { http } = window.yootheme ?? {};

const DEBOUNCE_MS = 250;
const CACHE_MS = 5 * 60 * 1000;
const MAX_SEARCHES = 200;
const MAX_NAMES = 5000;
const NAMES_BATCH = 200;
const COLLAPSE_AT = 20;

/** `${source}\u0000${search}` -> {at, promise of {options, more}}. */
const searches = new Map();
/** `${source}\u0000${value}` -> {at, text, hint}. */
const names = new Map();

const fresh = (entry) => entry && Date.now() - entry.at < CACHE_MS;
const nameKey = (source, value) => `${source}\u0000${value}`;

/** Keeps a bounded Map: drops the oldest entries (insertion order). */
function bound(map, max) {
    while (map.size > max) {
        map.delete(map.keys().next().value);
    }
}

function remember(source, options) {
    for (const option of options) {
        const key = nameKey(source, option.value);
        names.delete(key);
        names.set(key, { at: Date.now(), text: option.group ? `${option.text} · ${option.group}` : option.text, hint: option.hint ?? '' });
    }
    bound(names, MAX_NAMES);
}

/** The route's answer, normalised: {options, more}. */
function normalise(answer) {
    const options = Array.isArray(answer?.options) ? answer.options : [];
    return { options, more: Boolean(answer?.more) };
}

/** A search, from the cache when asked less than CACHE_MS ago. */
function searchOptions(source, search) {
    const key = `${source}\u0000${search}`;
    const hit = searches.get(key);
    if (fresh(hit)) {
        return hit.promise;
    }
    const promise = http('popups/options')
        .query({ source, search })
        .get()
        .json()
        .then((answer) => {
            const result = normalise(answer);
            remember(source, result.options);
            return result;
        })
        .catch((error) => {
            searches.delete(key); // never keep a failure
            throw error;
        });
    searches.delete(key);
    searches.set(key, { at: Date.now(), promise });
    bound(searches, MAX_SEARCHES);
    return promise;
}

/** Names of picked values; asks (POST, in batches) only for the ones not seen recently. */
async function pickedNames(source, values) {
    const missing = values.filter((value) => !fresh(names.get(nameKey(source, value))));
    for (let i = 0; i < missing.length; i += NAMES_BATCH) {
        const answer = await http('popups/options')
            .post({ source, search: '', picked: missing.slice(i, i + NAMES_BATCH) })
            .json();
        remember(source, normalise(answer).options);
    }
    const found = {};
    for (const value of values) {
        const entry = names.get(nameKey(source, value));
        if (entry) {
            found[value] = { text: entry.text, hint: entry.hint };
        }
    }
    return found;
}

const missingApi = [
    !registry && 'window.$fields',
    !registry?.FieldText?.extends && '$fields.FieldText.extends',
    !http && 'window.yootheme.http',
].filter(Boolean);

if (missingApi.length) {
    console.warn(`[popups] YOOtheme customizer API changed (missing: ${missingApi.join(', ')}); the Popup rule pick lists are not available. Saved rules still apply on the site.`);
} else {
    const faded = (h, hint) => (hint ? h('span', { staticClass: 'popups-picker-id', style: { opacity: 0.55, fontSize: '0.85em', marginRight: '0.4em', fontVariantNumeric: 'tabular-nums' } }, hint) : null);

    registry.FieldPopupsPicker = {
        extends: registry.FieldText.extends,
        // Names avoid the base field API (label, value, options, attributes, …).
        // `shown` = the search the listed options answer; Enter waits until it matches what was typed.
        // `marked` = picks selected for "Remove selected"; `filter` / `expanded` = the collapsed picks.
        data: () => ({
            query: '',
            shown: null,
            found: [],
            more: false,
            labels: {},
            open: false,
            active: 0,
            busy: false,
            error: '',
            seq: 0,
            timer: 0,
            marked: [],
            filter: '',
            expanded: false,
        }),
        computed: {
            source() {
                return this.field.source ?? '';
            },
            picked() {
                const value = this.value;
                return Array.isArray(value) ? value.map(String) : [];
            },
            choices() {
                return this.found.filter((option) => !this.picked.includes(option.value));
            },
            selected() {
                return this.marked.filter((value) => this.picked.includes(value));
            },
            disabled() {
                return Boolean(this.attributes?.disabled);
            },
            listId() {
                return `popups-picker-${this._uid}`;
            },
            /** The picks to show as labels: filtered, then collapsed unless expanded. */
            visible() {
                const needle = this.filter.trim().toLowerCase();
                const list = needle
                    ? this.picked.filter((value) => {
                          const label = this.labels[value];
                          return `${label?.hint ?? ''} ${label?.text ?? value}`.toLowerCase().includes(needle);
                      })
                    : this.picked;
                return this.expanded || needle ? list : list.slice(0, COLLAPSE_AT);
            },
        },
        watch: {
            choices() {
                this.active = 0;
            },
        },
        created() {
            this.loadNames();
        },
        beforeDestroy() {
            clearTimeout(this.timer);
        },
        methods: {
            loadNames() {
                if (!this.picked.length) {
                    return;
                }
                pickedNames(this.source, this.picked).then(
                    (found) => Object.entries(found).forEach(([value, label]) => this.$set(this.labels, value, label)),
                    () => {}, // the picks still show their stored values
                );
            },
            async fetch(search) {
                const seq = ++this.seq;
                this.busy = true;
                this.error = '';
                try {
                    const { options, more } = await searchOptions(this.source, search);
                    if (seq !== this.seq) {
                        return;
                    }
                    for (const option of options) {
                        const entry = names.get(nameKey(this.source, option.value));
                        this.$set(this.labels, option.value, { text: entry?.text ?? option.text, hint: option.hint ?? '' });
                    }
                    this.found = options;
                    this.more = more;
                    this.shown = search;
                } catch (error) {
                    if (seq === this.seq) {
                        this.error = error?.json?.message ?? error?.message ?? String(error);
                    }
                } finally {
                    if (seq === this.seq) {
                        this.busy = false;
                    }
                }
            },
            search(text) {
                this.query = text;
                this.open = true;
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.fetch(text.trim()), DEBOUNCE_MS);
            },
            add(option) {
                this.value = [...this.picked, option.value];
                this.query = '';
                this.fetch('');
            },
            remove(value) {
                this.value = this.picked.filter((item) => item !== value);
            },
            toggle(value) {
                this.marked = this.marked.includes(value) ? this.marked.filter((item) => item !== value) : [...this.selected, value];
            },
            removeSelected() {
                const selected = this.selected;
                this.value = this.picked.filter((item) => !selected.includes(item));
                this.marked = [];
            },
            clearAll() {
                if (window.confirm(this.$t('Remove all picked items?'))) {
                    this.value = [];
                    this.marked = [];
                    this.filter = '';
                }
            },
            move(step) {
                const count = this.choices.length;
                if (count) {
                    this.open = true;
                    this.active = (this.active + step + count) % count;
                    this.$nextTick(() => document.getElementById(`${this.listId}-${this.active}`)?.scrollIntoView({ block: 'nearest' }));
                }
            },
            keydown(event) {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    this.move(event.key === 'ArrowDown' ? 1 : -1);
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    // Not while the list still answers an older search: that would pick a stale option.
                    const option = this.open && this.shown === this.query.trim() ? this.choices[this.active] : null;
                    if (option) {
                        this.add(option);
                    }
                } else if (event.key === 'Escape' && this.open) {
                    // Only this list: the builder panel keeps its own Escape handling otherwise.
                    event.stopPropagation();
                    this.open = false;
                } else if (event.key === 'Backspace' && this.query === '' && this.picked.length) {
                    this.remove(this.picked[this.picked.length - 1]);
                }
            },
        },
        render(h) {
            const link = (text, onClick, extra = {}) =>
                h('button', { staticClass: 'uk-button uk-button-link uk-text-small uk-margin-small-right', style: { textTransform: 'none' }, attrs: { type: 'button', ...extra }, on: { click: onClick } }, text);

            const chips = this.visible.map((value) => {
                const label = this.labels[value];
                const text = label?.text ?? value;
                const isMarked = this.selected.includes(value);
                // Marked picks turn red: they go with "Remove selected".
                return h('span', { key: value, staticClass: 'uk-label uk-margin-xsmall-right uk-margin-xsmall-bottom', class: isMarked ? 'uk-label-danger' : 'uk-label-default', style: { textTransform: 'none' } }, [
                    this.disabled
                        ? [faded(h, label?.hint), text]
                        : h('button', {
                              staticClass: 'uk-button uk-button-link',
                              style: { color: 'inherit', lineHeight: 'inherit', textTransform: 'none', fontSize: 'inherit' },
                              attrs: { type: 'button', title: this.$t('Select to remove'), 'aria-pressed': String(isMarked), 'data-popups-picker': 'pick' },
                              on: { click: () => this.toggle(value) },
                          }, [faded(h, label?.hint), text]),
                    this.disabled
                        ? null
                        : h('button', {
                              staticClass: 'uk-button uk-button-link uk-margin-xsmall-left',
                              style: { color: 'inherit', lineHeight: 'inherit', textTransform: 'none' },
                              attrs: { type: 'button', 'aria-label': `${this.$t('Remove item')}: ${text}`, 'data-popups-picker': 'remove' },
                              on: { click: () => this.remove(value) },
                          }, '×'),
                ]);
            });

            const many = this.picked.length > COLLAPSE_AT;
            const hidden = this.filter.trim() ? 0 : this.picked.length - this.visible.length;
            const pickFilter = many
                ? h('input', {
                      staticClass: 'uk-input uk-form-small uk-form-width-medium uk-margin-xsmall-bottom',
                      attrs: { type: 'search', placeholder: this.$t('Filter picked'), 'aria-label': this.$t('Filter picked'), 'data-popups-picker': 'filter' },
                      domProps: { value: this.filter },
                      on: { input: (event) => (this.filter = event.target.value) },
                  })
                : null;

            const actions =
                !this.disabled && this.picked.length > 1
                    ? h('div', { staticClass: 'uk-margin-xsmall-bottom' }, [
                          this.selected.length ? link(`${this.$t('Remove selected')} (${this.selected.length})`, this.removeSelected, { 'data-popups-picker': 'remove-selected' }) : null,
                          link(this.$t('Clear all'), this.clearAll, { 'data-popups-picker': 'clear-all' }),
                          hidden > 0 ? link(`${this.$t('Show all')} (${this.picked.length})`, () => (this.expanded = true), { 'data-popups-picker': 'show-all' }) : null,
                          many && this.expanded && !this.filter.trim() ? link(this.$t('Show less'), () => (this.expanded = false), { 'data-popups-picker': 'show-less' }) : null,
                      ])
                    : null;

            const expanded = this.open && !this.disabled;
            const activeId = expanded && this.choices[this.active] ? `${this.listId}-${this.active}` : null;

            const input = h('input', {
                staticClass: 'uk-input uk-form-small',
                attrs: {
                    type: 'text',
                    role: 'combobox',
                    autocomplete: 'off',
                    placeholder: this.$t('Type to search'),
                    disabled: this.disabled,
                    'aria-label': this.$t(this.field.label ?? ''),
                    'aria-autocomplete': 'list',
                    'aria-expanded': String(expanded),
                    // Only while the list exists: it is not rendered when closed or empty.
                    'aria-controls': expanded && !this.error && this.choices.length ? this.listId : null,
                    'aria-activedescendant': activeId,
                },
                domProps: { value: this.query },
                on: {
                    input: (event) => this.search(event.target.value),
                    focus: () => {
                        this.open = true;
                        this.fetch(this.query.trim());
                    },
                    blur: () => (this.open = false),
                    keydown: this.keydown,
                },
            });

            let lastGroup = null;
            const items = [];
            this.choices.forEach((option, index) => {
                if (option.group && option.group !== lastGroup) {
                    // A listbox holds options only: the visible header is hidden from screen
                    // readers, and each option says its group instead (hidden prefix below).
                    items.push(h('li', { key: `g:${option.group}`, staticClass: 'uk-nav-header uk-margin-remove-top', attrs: { role: 'presentation', 'aria-hidden': 'true' } }, option.group));
                }
                lastGroup = option.group ?? null;
                const isActive = index === this.active;
                items.push(
                    h('li', {
                        key: option.value,
                        class: { 'uk-active': isActive },
                        attrs: { id: `${this.listId}-${index}`, role: 'option', 'aria-selected': String(isActive) },
                        style: { cursor: 'pointer', padding: '2px 4px', background: isActive ? 'rgba(0,0,0,.06)' : null },
                        // mousedown + preventDefault: picking does not blur the input first.
                        on: { mousedown: (event) => (event.preventDefault(), this.add(option)), mouseenter: () => (this.active = index) },
                    }, [option.group ? h('span', { staticClass: 'uk-hidden-visually' }, `${option.group}: `) : null, faded(h, option.hint), option.text]),
                );
            });

            const moreNotice = this.more ? h('div', { staticClass: 'uk-text-meta uk-margin-xsmall-top', attrs: { 'data-popups-picker': 'more' } }, this.$t('More results: type to narrow the search')) : null;

            let body;
            if (this.error) {
                body = h('div', { staticClass: 'uk-text-danger uk-text-small', attrs: { role: 'alert' } }, this.error);
            } else if (items.length) {
                body = h('ul', { staticClass: 'uk-nav uk-nav-default', attrs: { id: this.listId, role: 'listbox' } }, items);
            } else {
                body = h('div', { staticClass: 'uk-text-muted uk-text-small' }, this.busy ? this.$t('Loading…') : this.$t('No matches'));
            }

            const list = expanded
                ? h('div', { staticClass: 'uk-margin-xsmall-top uk-overflow-auto', style: { maxHeight: '220px', border: '1px solid rgba(0,0,0,.1)', padding: '4px 8px' } }, [body, moreNotice])
                : null;

            // Screen readers hear how many matches came back (WCAG 4.1.3, status messages).
            const status = expanded && !this.busy && !this.error ? `${this.$t('Results')}: ${this.choices.length}${this.more ? `. ${this.$t('More results: type to narrow the search')}` : ''}` : '';
            const live = h('div', { staticClass: 'uk-hidden-visually', attrs: { role: 'status', 'aria-live': 'polite', 'data-popups-picker': 'status' } }, status);

            return h('div', { staticClass: 'popups-picker' }, [
                pickFilter,
                chips.length ? h('div', { staticClass: 'uk-margin-xsmall-bottom' }, chips) : null,
                actions,
                input,
                list,
                live,
            ]);
        },
    };

    // Field type `popups-help`: no input, only the label and description YOOtheme draws around
    // every field. With a `show` condition it gives help for the option chosen in another field.
    registry.FieldPopupsHelp = {
        extends: registry.FieldText.extends,
        render: (h) => h('div', { attrs: { 'data-popups-help': '' } }),
    };
}
