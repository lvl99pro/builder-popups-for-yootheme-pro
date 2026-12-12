/*
 * Builder Popups: field type `popups-picker` for the Popup element's rules.
 *
 * A searchable multi-select whose choices come from the route `popups/options` while the editor
 * types, so a page, category or language created after the customizer opened shows up without a
 * reload. The stored value is a list of strings (page ids, slugs, language codes, role names).
 *
 * Loaded as a module after YOOtheme's customizer script, which exposes the field registry
 * (window.$fields) and the HTTP client (window.yootheme.http: route + CSRF header). Both are
 * internal and undocumented: if they are missing, nothing is registered, a warning is logged and
 * the rules already saved keep working on the site (they are decided on the server).
 * Vue 2.7 runtime only (no template compiler), hence a render function.
 *
 * Keyboard: type to search, Up/Down to move, Enter to pick, Escape to close, Backspace on an
 * empty search removes the last pick. ARIA: combobox + listbox pattern.
 *
 * Removing many: click picks to mark them (toggle buttons), then "Remove selected"; or "Clear
 * all" (asks first).
 *
 * Cache: nothing is loaded up front; each search is asked when the field is used, then kept for
 * CACHE_MS and shared by every picker field of the customizer (same list + same text = no new
 * request; identical requests in flight are shared). Item names are kept the same way, so opening
 * the Rules tab asks only for the names of picks not seen recently. A reload of the customizer
 * clears it. Trade-off: an item created during those minutes may be missing from a search
 * already made; a different search text, or the reload, shows it.
 */

const registry = window.$fields;
const { http } = window.yootheme ?? {};

const DEBOUNCE_MS = 250;
const CACHE_MS = 5 * 60 * 1000;
const MAX_SEARCHES = 200;
const MAX_NAMES = 5000;

/** `${source}\u0000${search}` -> {at, promise of the options}. */
const searches = new Map();
/** `${source}\u0000${value}` -> {at, text}. */
const names = new Map();

const fresh = (entry) => entry && Date.now() - entry.at < CACHE_MS;
const nameText = (option) => (option.group ? `${option.text} · ${option.group}` : option.text);

/** Keeps a bounded Map: drops the oldest entries (insertion order). */
function bound(map, max) {
    while (map.size > max) {
        map.delete(map.keys().next().value);
    }
}

async function ask(source, search, picked = []) {
    const options = await http('popups/options').query({ source, search, picked: JSON.stringify(picked) }).get().json();
    const list = Array.isArray(options) ? options : [];
    for (const option of list) {
        names.delete(`${source}\u0000${option.value}`);
        names.set(`${source}\u0000${option.value}`, { at: Date.now(), text: nameText(option) });
    }
    bound(names, MAX_NAMES);
    return list;
}

/** The options for a search, from the cache when asked less than CACHE_MS ago. */
function searchOptions(source, search) {
    const key = `${source}\u0000${search}`;
    const hit = searches.get(key);
    if (fresh(hit)) {
        return hit.promise;
    }
    const promise = ask(source, search).catch((error) => {
        searches.delete(key); // never keep a failure
        throw error;
    });
    searches.delete(key);
    searches.set(key, { at: Date.now(), promise });
    bound(searches, MAX_SEARCHES);
    return promise;
}

/** Names of picked values; asks the server only for the ones not seen recently. */
async function pickedNames(source, values) {
    const missing = values.filter((value) => !fresh(names.get(`${source}\u0000${value}`)));
    if (missing.length) {
        await ask(source, '', missing);
    }
    const found = {};
    for (const value of values) {
        const entry = names.get(`${source}\u0000${value}`);
        if (entry) {
            found[value] = entry.text;
        }
    }
    return found;
}

if (!registry || !http || !registry.FieldText?.extends) {
    console.warn('[popups] YOOtheme customizer API not found; the Popup rule pick lists are not available.');
} else {
    registry.FieldPopupsPicker = {
        extends: registry.FieldText.extends,
        // Names avoid the base field API (label, value, options, attributes, …).
        // `shown` = the search the listed options answer; Enter waits until it matches what was typed.
        // `marked` = picks selected for "Remove selected".
        data: () => ({ query: '', shown: null, found: [], labels: {}, open: false, active: 0, busy: false, error: '', seq: 0, timer: 0, marked: [] }),
        computed: {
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
        },
        watch: {
            choices() {
                this.active = 0;
            },
        },
        created() {
            if (this.picked.length) {
                pickedNames(this.field.source ?? '', this.picked).then(
                    (found) => Object.entries(found).forEach(([value, text]) => this.$set(this.labels, value, text)),
                    () => {}, // the picks still show their stored values
                );
            }
        },
        beforeDestroy() {
            clearTimeout(this.timer);
        },
        methods: {
            async fetch(search) {
                const seq = ++this.seq;
                this.busy = true;
                this.error = '';
                try {
                    const list = await searchOptions(this.field.source ?? '', search);
                    if (seq !== this.seq) {
                        return;
                    }
                    for (const option of list) {
                        this.$set(this.labels, option.value, nameText(option));
                    }
                    this.found = list;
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
            const chips = this.picked.map((value) => {
                const text = this.labels[value] ?? value;
                const isMarked = this.selected.includes(value);
                // Marked picks turn red: they go with "Remove selected".
                return h('span', { key: value, staticClass: 'uk-label uk-margin-xsmall-right uk-margin-xsmall-bottom', class: isMarked ? 'uk-label-danger' : 'uk-label-default', style: { textTransform: 'none' } }, [
                    this.disabled
                        ? text
                        : h('button', {
                              staticClass: 'uk-button uk-button-link',
                              style: { color: 'inherit', lineHeight: 'inherit', textTransform: 'none', fontSize: 'inherit' },
                              attrs: { type: 'button', title: this.$t('Select to remove'), 'aria-pressed': String(isMarked) },
                              on: { click: () => this.toggle(value) },
                          }, text),
                    this.disabled
                        ? null
                        : h('button', {
                              staticClass: 'uk-button uk-button-link uk-margin-xsmall-left',
                              style: { color: 'inherit', lineHeight: 'inherit', textTransform: 'none' },
                              attrs: { type: 'button', 'aria-label': `${this.$t('Remove')}: ${text}`, 'data-popups-picker': 'remove' },
                              on: { click: () => this.remove(value) },
                          }, '×'),
                ]);
            });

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
                    'aria-controls': this.listId,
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
                    items.push(h('li', { key: `g:${option.group}`, staticClass: 'uk-nav-header uk-margin-remove-top', attrs: { role: 'presentation' } }, option.group));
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
                    }, option.text),
                );
            });

            let body;
            if (this.error) {
                body = h('div', { staticClass: 'uk-text-danger uk-text-small', attrs: { role: 'alert' } }, this.error);
            } else if (items.length) {
                body = h('ul', { staticClass: 'uk-nav uk-nav-default', attrs: { id: this.listId, role: 'listbox', 'aria-multiselectable': 'true' } }, items);
            } else {
                body = h('div', { staticClass: 'uk-text-muted uk-text-small', attrs: { role: 'status' } }, this.busy ? this.$t('Loading…') : this.$t('No matches'));
            }

            const list = expanded
                ? h('div', { staticClass: 'uk-margin-xsmall-top uk-overflow-auto', style: { maxHeight: '200px', border: '1px solid rgba(0,0,0,.1)', padding: '4px 8px' } }, [body])
                : null;

            const link = (text, onClick, extra = {}) =>
                h('button', { staticClass: 'uk-button uk-button-link uk-text-small uk-margin-small-right', style: { textTransform: 'none' }, attrs: { type: 'button', ...extra }, on: { click: onClick } }, text);
            const actions =
                !this.disabled && this.picked.length > 1
                    ? h('div', { staticClass: 'uk-margin-xsmall-bottom' }, [
                          this.selected.length ? link(`${this.$t('Remove selected')} (${this.selected.length})`, this.removeSelected, { 'data-popups-picker': 'remove-selected' }) : null,
                          link(this.$t('Clear all'), this.clearAll, { 'data-popups-picker': 'clear-all' }),
                      ])
                    : null;

            return h('div', { staticClass: 'popups-picker' }, [chips.length ? h('div', { staticClass: 'uk-margin-xsmall-bottom' }, chips) : null, actions, input, list]);
        },
    };
}
