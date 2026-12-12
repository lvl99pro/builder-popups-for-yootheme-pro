/*
 * Builder Popups: field type `popups-picker` for the Popup element's rules (PROOF OF CONCEPT).
 *
 * A searchable multi-select whose choices come from the route `popups/options` while the editor
 * types, so a page, category or language created after the customizer opened shows up without a
 * reload. The stored value is the same list of strings the 0.5 native multi-selects store.
 *
 * Loaded as a module after YOOtheme's customizer script, which exposes the field registry
 * (window.$fields) and the HTTP client (window.yootheme.http: route + CSRF header). Both are
 * internal and undocumented: if they are missing, nothing is registered and the field falls back
 * to YOOtheme's "unknown field" rendering.
 */

const registry = window.$fields;
const { http } = window.yootheme ?? {};

const DEBOUNCE_MS = 250;

if (!registry || !http || !registry.FieldText?.extends) {
    console.warn('[popups] YOOtheme customizer API not found; live pick lists not registered.');
} else {
    registry.FieldPopupsPicker = {
        extends: registry.FieldText.extends,
        // Names avoid the base field API (label, value, options, attributes, …).
        data: () => ({ query: '', found: [], labels: {}, open: false, busy: false, error: '', seq: 0, timer: 0 }),
        computed: {
            picked() {
                const value = this.value;
                return Array.isArray(value) ? value.map(String) : [];
            },
            choices() {
                return this.found.filter((option) => !this.picked.includes(option.value));
            },
            disabled() {
                return Boolean(this.attributes?.disabled);
            },
        },
        created() {
            if (this.picked.length) {
                this.fetch('');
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
                    const options = await http('popups/options')
                        .query({ source: this.field.source ?? '', search, picked: JSON.stringify(this.picked) })
                        .get()
                        .json();
                    if (seq !== this.seq) {
                        return;
                    }
                    const list = Array.isArray(options) ? options : [];
                    for (const option of list) {
                        this.$set(this.labels, option.value, option.group ? `${option.text} · ${option.group}` : option.text);
                    }
                    this.found = list;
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
                this.timer = setTimeout(() => this.fetch(text), DEBOUNCE_MS);
            },
            add(option) {
                this.value = [...this.picked, option.value];
                this.query = '';
                this.fetch('');
            },
            remove(value) {
                this.value = this.picked.filter((item) => item !== value);
            },
            keydown(event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    if (this.choices[0]) {
                        this.add(this.choices[0]);
                    }
                } else if (event.key === 'Escape') {
                    this.open = false;
                } else if (event.key === 'Backspace' && this.query === '' && this.picked.length) {
                    this.remove(this.picked[this.picked.length - 1]);
                }
            },
        },
        render(h) {
            const chips = this.picked.map((value) =>
                h('span', { key: value, staticClass: 'uk-label uk-label-default uk-margin-xsmall-right uk-margin-xsmall-bottom', style: { textTransform: 'none' } }, [
                    this.labels[value] ?? value,
                    this.disabled
                        ? null
                        : h('a', {
                              staticClass: 'uk-margin-xsmall-left',
                              style: { color: 'inherit' },
                              attrs: { href: '', 'aria-label': `${this.$t('Remove')} ${this.labels[value] ?? value}` },
                              on: { click: (event) => (event.preventDefault(), this.remove(value)) },
                          }, '×'),
                ]),
            );

            const input = h('input', {
                staticClass: 'uk-input uk-form-small',
                attrs: { type: 'search', placeholder: this.$t('Search…'), disabled: this.disabled, 'aria-label': this.$t(this.field.label ?? '') },
                domProps: { value: this.query },
                on: {
                    input: (event) => this.search(event.target.value),
                    focus: () => {
                        this.open = true;
                        this.fetch(this.query);
                    },
                    blur: () => (this.open = false),
                    keydown: this.keydown,
                },
            });

            let lastGroup = null;
            const items = [];
            for (const option of this.choices) {
                if (option.group && option.group !== lastGroup) {
                    items.push(h('li', { key: `g:${option.group}`, staticClass: 'uk-nav-header uk-margin-remove-top' }, option.group));
                }
                lastGroup = option.group ?? null;
                items.push(
                    h('li', { key: option.value }, [
                        // mousedown + preventDefault: picking does not blur the input first.
                        h('a', { attrs: { href: '' }, on: { mousedown: (event) => (event.preventDefault(), this.add(option)), click: (event) => event.preventDefault() } }, option.text),
                    ]),
                );
            }

            const list = this.open
                ? h('div', { staticClass: 'uk-margin-xsmall-top uk-overflow-auto', style: { maxHeight: '200px', border: '1px solid rgba(0,0,0,.1)', padding: '4px 8px' } }, [
                      this.error
                          ? h('div', { staticClass: 'uk-text-danger uk-text-small' }, this.error)
                          : items.length
                            ? h('ul', { staticClass: 'uk-nav uk-nav-default' }, items)
                            : h('div', { staticClass: 'uk-text-muted uk-text-small' }, this.busy ? this.$t('Loading…') : this.$t('No matches')),
                  ])
                : null;

            return h('div', { staticClass: 'popups-picker' }, [chips.length ? h('div', { staticClass: 'uk-margin-xsmall-bottom' }, chips) : null, input, list]);
        },
    };
}
