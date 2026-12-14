# Builder Popups for YOOtheme Pro

Popups whose content is a **YOOtheme Pro builder layout**, shown in a native `<dialog>` with
triggers, frequency caps and accessible defaults. Open source (MIT).

- **Status:** 0.8.0 ([changelog](CHANGELOG.md)). WordPress 6.4+ and Joomla 5/6, YOOtheme Pro 5.0, PHP 8.3+.
- **Licence:** MIT (GPL-compatible, so it can be combined with WordPress and Joomla). YOOtheme Pro is not included; see `NOTICE`.
- **Feasibility spike:** [`spike/README.md`](spike/README.md)

## Status — 0.9: WordPress and Joomla (inline element, site-wide popups, triggers, layouts, rules picked from lists, weekly schedule, chained popups, analytics, A/B tests, developer API and events, consent banners, external link warning, five languages plus site translations)

| Works | Not yet |
|---|---|
| **Popup** element: nested builder layout; tabs Content / Settings / Rules / Advanced | |
| Layouts: modal (small / default / large / expand), **fullscreen**, bar top / bottom, **slide-in** bottom right / left (bars and slide-ins are non-modal and keep focus on the page) | |
| Triggers: load, delay (waits for a visible tab), scroll %, click selector, `#key` links, `[data-popups-open]`, **exit intent** (top edge; touch: fast scroll up after reading 30 %), **element visible**, **inactivity**, **page event** (e.g. `wpcf7mailsent`, Form Bridge `bfforms:sent`) | WP Rocket (commercial): not tested; the free plugins that rewrite HTML/JS are, see below |
| Frequency: every view, once per session, don't show again for N days, stop after `[data-popups-convert]` | |
| **0.9 (developers)**: `isCapped` / `resetCap`, cancelable `popups:beforeopen`, close reason in `popups:close`, site translation files that survive updates; guides for Google Tag Manager and Content-Security-Policy. See [For developers](#for-developers) | |
| **External link warning** (0.8): Opens "When a link to another site is clicked": asks before the visitor leaves for another domain, with Continue / Stay buttons, sites that never ask and an optional selector | |
| **0.7 (developers)**: JavaScript API `window.BuilderPopups` (open, close, isOpen, keys), a server-side hook to hide a popup (WordPress filter `builder_popups_show`, Joomla event `onBuilderPopupsShow`), and consent banners from Complianz, CookieYes or the site's own tool. See [For developers](#for-developers) | |
| **0.6**: days of the week and hours (site time zone, across midnight), "Then open" another popup on close or after a conversion, "Close by itself after N seconds" (pauses under the pointer), opens on hover, `?popup=key` links, sound and video stop when a popup closes | |
| **Builder (0.5)**: "Opens" says how the popup opens (a click on a link or button, or by itself: load, delay, scroll, exit intent, element visible, inactivity, page event) with help per choice; only the settings that choice uses are shown; the popup's name is shown in the builder's tree; the card has "Copy link", the schedule with the site's time zone, and a note when site-wide popups can open by themselves on the same page; less common rules sit behind "Show advanced targeting" | |
| **Site-wide popups**: WordPress: Appearance → Site-wide popups opens the builder on a private page. Joomla: plugin settings → *Manage site-wide popups* opens the builder on an unpublished article (alias `popups-site-wide`). Their Popup elements render on the whole site | |
| **Rules**: show/hide on URL patterns, on **pages** picked from a list (WordPress; a picked page or a URL pattern is enough, hide lists always win) and, on Joomla, **menu items** picked from a list of every menu (server, cache-safe), devices and start date (browser), end date (both); dates are read in the site timezone | Other languages: add `modules/popups/languages/<locale>.json` (plus `build/joomla/language/<tag>/` for Joomla) |
| Consent-aware storage; automatic modals wait for the consent banner: YOOtheme's, Complianz or CookieYes (both checked live on WordPress, 2026-12-13: Complianz 7.5.9 EU opt-in, CookieYes 3.6.0), or one the site registers | Country rule outside Brazil on real Cloudflare (live test ran from BR only) |
| **Audience** (M5): everyone / only visitors not logged in / only logged-in users, optionally limited to **roles** picked from a list (WordPress roles, Joomla user groups), decided on the server (page caches never serve logged-in users) | Caches configured to serve cached pages to logged-in users (e.g. WP Rocket "user cache") would bypass the audience rule |
| **Country** (M5), verified live on Cloudflare 2026-12-11 (real `/cdn-cgi/trace` → `loc=BR`, BR popup opened, PT-only stayed closed): show / hide lists, read in the browser from Cloudflare's `/cdn-cgi/trace` or a `<meta name="popups-country">` injected at the edge; unknown country → show-list popups stay closed | |
| M5 fields checked in the real builder UI (Rules: Visitors, Roles, countries; Advanced: Analytics), 2026-12-11 | |
| **Analytics** (M5, opt-in per popup): open / close / convert forwarded to the site's own GTM / gtag, Matomo, Plausible or Umami; with YOOtheme's consent banner only after "statistics" is accepted | |
| Content inert in `<template>`; assets only where a popup renders, versioned by content hash | |
| One modal at a time (queue); **priority** (0.2): the highest opens first, and "skip if another modal popup already opened" limits a page to one; popup-in-popup removed on the site, warned in the customizer | |
| Customizer: inline card per popup + **Preview** button that opens the real dialog | |
| Events `popups:open`, `popups:close`, `popups:convert` on `document` | |
| **Static export (Bifrost)**: the full e2e suite passes on an exported copy: WordPress 42/42 (M2), Joomla 109/109 with 0.3.0 served by Bifrost's Worker (`wrangler dev`, local; the test articles are query routes), 2026-12-11 | |
| **Page cache (WP Super Cache 3.1.5)**: 42/42 with the cache on; popups open on HTML verified as served from the cache | |
| **Plugins that rewrite HTML/JS** (2026-12-11, 73/73 each): Autoptimize 3.1.17 (HTML/JS/CSS minify + aggregate, inline JS deferred), LiteSpeed Cache 7.9.4 (JS/CSS combine + "delay JS"), W3 Total Cache 2.11.1 (disk page cache served by Apache + minify) | |
| **Content rules** (0.2; pick lists since 0.5): show/hide on content types (WordPress post types; Joomla `article`, `category`, `featured` or a component), show/hide for categories and tags (any taxonomy; picked as `taxonomy:slug` on WordPress and `category:<id>` / `tag:<id>` on Joomla, so a category and a tag with the same slug stay apart; plain slugs, aliases or ids typed in older versions match any taxonomy), and show-only languages (Polylang, WPML or the site locale; Joomla's language tag; `pt` covers `pt_BR`). Decided on the server for the page being viewed, so also for site-wide popups; an unknown value fails a show list. Since 0.5 each rule is a searchable multi-select of the site's own pages, content types, categories and tags, languages and roles, loaded while you type from a customizer-only route (`popups/options`, editors of the theme only), so new items show up without a reload; each item shows its id (faded) and its parents' path, and a search lists at most 50 matches; text typed in older versions keeps working and stays visible under the list until it is cleared | |
| **Translations** (0.2; German, Spanish and French since 0.4): builder labels, site and admin strings in Brazilian Portuguese, German, Spanish and French; one JSON file per locale in `modules/popups/languages/`, the same format as YOOtheme's. Checked in the real builder with the official de/es/fr language packs on WordPress and Joomla, 2026-12-11 | |
| **Uninstall** (0.2): the Site-wide popups page / article goes to the trash (recoverable), the WordPress option is deleted | |
| **Form Bridge** end to end (2026-12-11): a real bridged form sends, `bfforms:sent` opens the popup (`tests/e2e/run.sh form-bridge`, 7/7, again with 0.3.0): Contact Form 7 on WordPress, Convert Forms 5.2.7 on Joomla | |
| **Links to popups** (0.3): any link to `#key` opens the popup: a link field of the Button, Image or Panel element (YOOtheme renders them with `uk-scroll`), a menu link (YOOtheme's `uk-scroll` on menu links no longer scrolls to the top), the full URL of the same page; `page#key` opens it on arrival. The customizer card shows the link to copy | A popup picker inside YOOtheme's link field: needs an internal, undocumented customizer API. |
| **Google-safe on phones** (0.3, modal and fullscreen): an automatic opening on a phone shows as a non-modal bottom bar (at most 35 % of the screen); opened by a click or a link it keeps its layout | |
| **A/B tests** (0.3): popups with the same test name are variations; each visitor gets one (by weight, kept with functional consent, else for the session); analytics events carry `popup_test` | Statistics: compare the variations in the analytics tool; no built-in report |
| **Traffic source** (0.3): show / hide for `utm_*`, `gclid`, `fbclid`, `msclkid`, `ttclid`, `ref` or `referrer` (subdomains included), `*` wildcard; decided in the browser and kept for the session, so it is cache-safe | |
| 0.3 fields checked in the real builder UI on WordPress and Joomla (Settings: Google-safe; Rules: traffic sources; Advanced: A/B test, Share), 2026-12-11; e2e 108/108 WordPress, 110/110 Joomla | |
| **Joomla 6.2** (M4): the same e2e checks pass (75/75 with M5 and menu items, 2026-12-11), also with the core page cache (`plg_system_cache`) on; admin page → customizer opens the builder on the site-wide article | |

## Before pushing

```bash
composer check                 # Pint, PHPStan level 8, Pest, Node tests
opengrep scan --config p/php --config p/javascript --config p/secrets \
  --exclude vendor --exclude dist --exclude spike modules tests bin build
```

`gitleaks` runs as a pre-commit hook (`.pre-commit-config.yaml`); e2e: `tests/e2e/README.md`.

CI (`.github/workflows/ci.yml`: `composer check` + both builds; actions pinned by SHA, read-only
token) is checked locally before any push:

```bash
actionlint && zizmor --offline --persona pedantic .github/workflows
act -j check -P ubuntu-latest=catthehacker/ubuntu:act-latest --container-options "--cpuset-cpus=0-7"
```

The browser e2e needs YOOtheme Pro (commercial), so it stays local. Dependency updates:
`renovate.json` (minimum release age 7 days, action digests pinned).

## Layout

```
modules/popups/              CMS-neutral module: settings, rules, element, runtime (assets/)
modules/popups-wordpress/    WordPress only: Site-wide popups page, admin screen, footer render
modules/popups-joomla/       Joomla only: Site-wide popups article, com_ajax admin page, render before </body>
build/{wordpress,joomla}/    plugin entry files (from the YOOtheme Starter Plugin, MIT — see NOTICE)
stubs/                       YOOtheme, WordPress and Joomla signatures for PHPStan only
tests/Unit/                  Pest (pure PHP)       tests/js/   Node test runner (runtime helpers)
tests/e2e/                   browser checks against the local sandbox (see tests/e2e/README.md)
spike/                       throwaway spike, kept for reference (not packaged)
```

## Develop

Requires PHP ≥ 8.3, Composer and Node ≥ 22.

```bash
composer install
composer check               # pint --test, phpstan (level 8), pest, node --test
bin/build.sh all 0.1.0       # dist/popups-{wordpress,joomla}-0.1.0.zip
tests/e2e/run.sh             # needs the sandbox, see tests/e2e/README.md
```

## Install

Download `popups-wordpress-<version>.zip` or `popups-joomla-<version>.zip` from the
[releases](https://github.com/lvl99pro/builder-popups-for-yootheme-pro/releases), then install it
(WordPress: Plugins → Add New → Upload; Joomla: System → Install → Extensions) and enable it.
YOOtheme Pro must be the active theme / template; without it the plugin stays inert.
To build from source instead: `bin/build.sh all <version>` writes both zips to `dist/`.

## Markup contract (for themes and integrations)

- `template[data-popups="<key>"]` holds `dialog.popups-dialog` until the popup opens; the
  dialog is then appended to `<body>`.
- `script[type="application/json"][data-popups-config]` carries behaviour only (no content).
- Inside a popup: `[data-popups-close]` closes it, `[data-popups-convert]` records a conversion.
  In an external link warning, `[data-popups-continue]` follows the link and
  `[data-popups-destination]` shows the site it goes to.
- Anywhere on the page: a link to `#<key>` (also `/this-page#<key>` or the page's full URL) or
  `[data-popups-open="<key>"]` opens it; `/page#<key>` opens it when that page loads. The key is
  `popups-<slug>` of "Popup key" (Advanced tab) or, when that is empty, of the popup's name
  ("We are hiring" → `popups-we-are-hiring`). Editing settings or content keeps it; the customizer
  card warns when two popups on a page share one.
- Events carry `detail.key`, plus `detail.test` for a popup in an A/B test. In Google-safe mode
  the dialog gets the class `popups-dialog--safe`.
- Browser storage (functional): `popups:ab:<test>` (the visitor's A/B number, local with consent,
  else session) and `popups:source` (the visit's traffic source, session).

## For developers

### JavaScript API

`window.BuilderPopups` is ready when `popups:ready` fires on `document` (`detail.keys`). A key may
be written as `thanks`, `#thanks` or `popups-thanks`.

```js
BuilderPopups.open('thanks');   // true when it opens or waits its turn; false: unknown, hidden, or outside its dates/days
BuilderPopups.close('thanks');  // true when it was open; close() closes every open popup
BuilderPopups.isOpen('thanks'); // boolean
BuilderPopups.keys();           // keys of the popups on this page
BuilderPopups.isCapped('offer'); // true when its frequency cap or a past conversion stops its automatic trigger
BuilderPopups.resetCap('offer'); // forgets that cap and conversion (e.g. after logout); next page view

// Code that may run before the plugin's script: queue a function, it gets the API.
(window.BuilderPopups = window.BuilderPopups || []).push((api) => api.open('thanks'));
```

An opening by the API counts like a click: no frequency cap, devices or sources, but dates and days
apply. Its events carry `detail.trigger === 'api'`.

### Events

All on `document`, with `detail.key` (and `detail.test` in an A/B test).

| Event | `detail` | |
|---|---|---|
| `popups:ready` | `keys` | the API is ready |
| `popups:beforeopen` | `trigger` | cancelable: `event.preventDefault()` stops this opening (the next popup in the queue gets its turn) |
| `popups:open` | `trigger` | `load`, `delay`, `scroll`, `exit`, `visible`, `idle`, `hover`, `event`, `external`, `click`, `link`, `chain`, `api` |
| `popups:close` | `reason`, `trigger`, `converted` | `reason`: `button`, `escape`, `backdrop`, `auto` (closed by itself), `continue` (external link followed), `api`, `swap` (a link inside opened another popup), `other` |
| `popups:convert` | | a `[data-popups-convert]` element was clicked |

```js
// Never interrupt a checkout with an automatic popup.
document.addEventListener('popups:beforeopen', (event) => {
  if (document.body.classList.contains('woocommerce-checkout') && event.detail.trigger !== 'click') event.preventDefault();
});
```

### Google Tag Manager

With "Analytics" on in a popup's Advanced tab, the plugin pushes to the `dataLayer` (or calls
`gtag` when the page has it, never both): events `popups_open`, `popups_close`,
`popups_convert` with `popup_key`, `popup_trigger` and, in an A/B test, `popup_test`. In GTM:

1. Variables → New → Data Layer Variable `popup_key` (and `popup_trigger`, `popup_test`).
2. Triggers → New → Custom Event, event name `popups_open|popups_close|popups_convert`, "Use
   regex matching".
3. Tags → GA4 Event, event name `{{Event}}`, parameters `popup_key` = `{{popup_key}}`, …

With a consent banner the events are sent only after "statistics" is accepted (see below).

### Content-Security-Policy

The runtime is one same-origin file (`popups.js`, a module) plus a stylesheet: it needs no
`'unsafe-inline'` and no `'unsafe-eval'` in `script-src` (checked in the e2e suite under
`script-src 'self'`). The `<script type="application/json">` blocks are data, which CSP does not
block. What else a policy must allow:

- `connect-src 'self'` when a popup uses countries (it reads `/cdn-cgi/trace`, Cloudflare's own path).
- `frame-src` for videos inside popups (e.g. `https://www.youtube-nocookie.com https://player.vimeo.com`).
- The popup's content is builder content: YOOtheme's own inline styles and scripts follow the
  theme's needs, not the plugin's. The customizer preview card uses an inline `style` attribute
  (customizer only).

### Translations

The plugin ships English, Brazilian Portuguese, German, Spanish and French. To add a language or
change a text without editing the plugin (updates replace its folder), put a file with the same
format, named by locale, in:

- WordPress: `wp-content/languages/popups/<locale>.json` (e.g. `it_IT.json`)
- Joomla: `media/popups/languages/<locale>.json`

It is read after the plugin's own file and its texts win. Keys are the English texts, as in
`modules/popups/languages/pt_BR.json`. A key that YOOtheme also uses (e.g. `Settings`) changes
YOOtheme's own label too: only translate the plugin's texts.

### Hide a popup on the server

Runs after the builder rules, before the popup is rendered (a hidden popup sends nothing to the
browser). A page cache stores the result like the rest of the page. The popup is
`['key' => 'popups-…', 'name' => …, 'layout' => …, 'trigger' => …]`.

```php
// WordPress
add_filter('builder_popups_show', function (bool $show, array $popup): bool {
    return $popup['key'] === 'popups-members-offer' ? $show && is_user_logged_in() : $show;
}, 10, 2);
```

```php
// Joomla: a plugin subscribed to onBuilderPopupsShow (Joomla\Event\Event)
public function onBuilderPopupsShow(Event $event): void
{
    if ($event->getArgument('popup')['key'] === 'popups-members-offer') {
        $event->setArgument('show', false);
    }
}
```

### Consent banners

Detected by themselves, first match wins: the site's own tool, Complianz, CookieYes, YOOtheme's
consent manager. While a banner is on screen, automatic modals wait. "Don't show again for N days"
and the A/B number are kept for good only with consent for functional storage (Complianz:
"preferences"; CookieYes: "functional"), else for the session; analytics need "statistics"
(CookieYes: "analytics"). A visitor who already chose is not delayed.

Any other tool (any CMS, e.g. a Joomla consent extension): define it before the plugin's script
and tell it when the choice changes.

```js
window.BuilderPopupsConsent = {
  hasConsent: (category) => myTool.allows(category), // 'functional' | 'statistics'; only true counts
  bannerVisible: () => myTool.bannerIsOpen(),        // optional
  pending: () => !myTool.ready,                      // optional: wait (at most 3 s) until it knows
};
document.dispatchEvent(new Event('popups:consent-change')); // after each choice ('popups:consent-init' when ready)
```

---

Independent project, not affiliated with or endorsed by YOOtheme GmbH. YOOtheme and YOOtheme Pro
are trademarks of YOOtheme GmbH.
