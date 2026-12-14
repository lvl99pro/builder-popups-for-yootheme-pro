# e2e checks

Browser checks run with `playwright-cli run-code` against a local Docker Compose sandbox with
YOOtheme Pro (not part of this repository: YOOtheme Pro is commercial). The commands assume
`SANDBOX` points at its compose directory, compose project `yootheme-lab`, services `wordpress`
(http://localhost:8080), `wp-cli` (profile `tools`), `joomla` (http://localhost:8090) and
`joomla-db`. Headless, own session `popups-e2e`,
scoped to this repository by `.playwright/`.

```bash
# 1. build and copy the plugin into the sandbox, then activate it
bin/build.sh wordpress 0.1.0-dev
cid=$(docker compose -p yootheme-lab -f $SANDBOX/docker-compose.yml ps -q wordpress)
docker cp dist/wordpress/popups "$cid":/var/www/html/wp-content/plugins/popups
docker exec "$cid" chown -R www-data:www-data /var/www/html/wp-content/plugins/popups
docker compose -p yootheme-lab -f $SANDBOX/docker-compose.yml --profile tools \
  run --rm -T wp-cli wp plugin activate popups

# 2. fixtures (pages popups-e2e-*); the wp-cli container only shares /var/www/html
docker cp tests/e2e/fixtures.php "$cid":/var/www/html/popups-fixtures.php
docker compose -p yootheme-lab -f $SANDBOX/docker-compose.yml --profile tools \
  run --rm -T wp-cli wp eval-file /var/www/html/popups-fixtures.php
docker exec "$cid" rm -f /var/www/html/popups-fixtures.php

# 3. run
tests/e2e/run.sh
```

## Form Bridge end to end (WordPress and Joomla)

`tests/e2e/run.sh form-bridge` sends a real bridged form and checks that the popup listening for
`bfforms:sent` opens. Needs the Forms plugin active and its own test page, whose signed form node
the fixtures copy into `popups-e2e-form-bridge` (skipped when absent):

- WordPress: page `bridge-test` (Contact Form 7), plus the Forms e2e mail sink so no mail leaves
  the sandbox.
- Joomla: article `bridge-cf-test` (Convert Forms); the container's `sendmail_path` already writes
  mail to `/tmp/joomla-mail.eml`. Run with `POPUPS_E2E_BASE=http://localhost:8090
  POPUPS_E2E_URLS=/tmp/popups-joomla-urls.json`.

One send per run: the Forms rate limit applies. Result 2026-12-11: 7/7 on both; the mail reached
the sink (WordPress) and the file (Joomla, Convert Forms' notification with the sent message).

The Forms plugin's own sandbox fixtures may be gone (its session cleans up). For the 0.2.0 release
they were restored only for the run and removed after: on WordPress the Forms mail sink as
`mu-plugins/popups-e2e-mail-sink.php`; on Joomla Convert Forms 5.2.7, a Forms build, a form made from
the Forms fixture `tests/Unit/fixtures/convertforms-5.2.7-all-types.json` and a `bridge-cf-test`
article. Result with the 0.2.0 zips: 7/7 on both; again with 0.3.0 (2026-12-11), 7/7 on both (Joomla:
the conversion was saved; no notification mail reached `/tmp/joomla-mail.eml` this time).

## Rule pick lists in the customizer (WordPress and Joomla)

`tests/e2e/run.sh picker` logs in as an administrator (`POPUPS_E2E_LOGIN=user:password`), opens
the customizer and checks the route `popups/options` (search, unknown source, malformed input,
**401 for a visitor without a session**, WordPress pages searched in the database, a page found
by its id, term values unique per taxonomy (`taxonomy:slug`, Joomla `category:<id>`/`tag:<id>`),
Joomla user groups with their path, **600 picks sent by POST answered with 200** (a GET that long
is an HTTP 414)) and the field
`popups-picker`, mounted with YOOtheme's own Vue and field registry: typing lists matches, Enter
before the answer picks nothing, arrows/Enter/Escape/Backspace, ARIA combobox attributes, and
removing many: mark picks (aria-pressed) then "Remove selected", "Clear all" (asks first;
cancelling keeps the picks). playwright-cli takes over native dialogs, so the suite replaces
`window.confirm`. Cache: repeating a search and opening a field whose picks were already seen make
no request (counted with Playwright's request event). Many picks: 30 picks show 20 chips, "Show
all" shows 30, "Filter picked" narrows them. Also: the faded id before each option, the
`aria-live` results count, and that YOOtheme still provides what the field uses (`$fields`,
`FieldText.extends`, `yootheme.http`, Vue 2). On
WordPress it needs the fixture page "Popups e2e Delay". On Joomla pass the customizer path with
the template style id, e.g. `POPUPS_E2E_BASE=http://localhost:8090 POPUPS_E2E_URLS=<any {} file>
POPUPS_E2E_CUSTOMIZER='/administrator/index.php?option=com_ajax&templateStyle=9&p=customizer&format=html'`.
A fresh browser gets Joomla's welcome Guided Tour, which sends the next admin page back to the
dashboard once; the suite retries. The builder tree is clicked through on WordPress only (see
below); on Joomla the panel is not covered by this suite.

On WordPress the suite also opens the Popup element through the builder tree (fixture page
"Popups e2e Delay") and checks its panel: "Popup name", "Opens" with only the delay field, Devices
in Settings, and empty advanced rules hidden until "Show advanced targeting" (ticked, never saved).

Menu items (`source=menu`): on Joomla grouped by menu, valued by id, a pick found again by id; on
WordPress the source answers nothing.

Results on the Horizon demo stacks (YOOtheme Pro 5.0.58), 2026-12-12: WordPress 48/48, Joomla 38/38
with 2 skipped (no fixture page in this suite: "Copy link" and the builder panel). "Copy link" on a preview card is checked on WordPress
(customizer opened on the fixture page "Popups e2e Delay", clipboard read back); on Joomla this
suite has no fixture page, so it prints `SKIP` and does not count it. `run.sh` shows a result with
`skip: true` as SKIP and leaves it out of the total. The Settings tab ("Opens", help per choice, hidden
fields) and "Popup name" shown in the builder tree (and used by the preview card and the link)
were checked by hand on WordPress through the builder tree, 2026-12-12.
Screenshot check by hand inside the customizer (2026-12-12): ids faded before the names, list
scrolls, results count hidden. Not seen on screen: the "More results" notice (the demo has fewer
than 50 matching pages; covered by the unit tests).

Cost, measured 2026-12-12 on WordPress with 3,035 pages and 3,000 tags (generated, then deleted):
one answer of the route takes 3.2 ms and ~0.25 MB for pages, 1.7 ms and ~0.15 MB for tags (it was
18.6 ms and 7.9 MB before tags were searched in the database); the whole request seen by the
browser, WordPress boot included, has a median of 11 ms. Requests are debounced (250 ms), each answer is kept 5 minutes in the browser (shared by the
fields), and the script is 5.6 KB gzipped, loaded only in the customizer; nothing runs on the site.

## Country rule on real Cloudflare (manual, 2026-12-11)

The e2e mocks `/cdn-cgi/trace`. Once, live: a Cloudflare quick tunnel (`cloudflared tunnel --url`,
isolated `HOME`, no DNS or account objects) in front of a local allow-list proxy that exposed only
`/popups-e2e-geo/`, `/wp-content/` and `/wp-includes/` (everything else 404, absolute sandbox
URLs rewritten). Result: one real trace request, `loc=BR` (colo GRU), "Geo BR" and "Geo not US"
opened, "Geo PT" stayed closed, country kept in sessionStorage. Tunnel and proxy stopped after.

## Against Joomla (http://localhost:8090)

The same checks run on Joomla with a URL map: `joomla-fixtures.php` creates one article per
scenario (alias `popups-e2e-*`, builder JSON in `fulltext`, plain mysqli) plus the unpublished
`popups-site-wide` article, and prints `{scenario: path}`.

```bash
bin/build.sh joomla 0.1.0-dev
jc=$(docker compose -p yootheme-lab -f $SANDBOX/docker-compose.yml ps -q joomla)
docker cp dist/popups-joomla-0.1.0-dev.zip "$jc":/var/www/html/tmp/popups-joomla.zip
docker compose -p yootheme-lab -f $SANDBOX/docker-compose.yml exec -T -u www-data joomla \
  php cli/joomla.php extension:install --path=tmp/popups-joomla.zip
# (the installer deletes the zip from tmp/ afterwards: copy it again for every install)
# first install only: enable the plugin
docker compose -p yootheme-lab -f $SANDBOX/docker-compose.yml exec -T joomla-db mariadb -u"$JOOMLA_DB_USER" -p"$JOOMLA_DB_PASSWORD" joomla \
  -e "UPDATE joom_extensions SET enabled=1 WHERE type='plugin' AND folder='system' AND element='popups'"
docker cp tests/e2e/joomla-fixtures.php "$jc":/tmp/popups-joomla-fixtures.php
docker exec "$jc" php /tmp/popups-joomla-fixtures.php reset > /tmp/popups-joomla-urls.json
POPUPS_E2E_BASE=http://localhost:8090 POPUPS_E2E_URLS=/tmp/popups-joomla-urls.json tests/e2e/run.sh
# remove the fixture articles (and the site-wide article) with: ... php /tmp/popups-joomla-fixtures.php cleanup
```

Joomla's URL rules see paths like `/index.php/component/content/article/popups-e2e-site-a`, so
the Joomla fixtures use `*/popups-e2e-site-a*` patterns.

The printed URLs assume `sef_ids` on (alias without id) and URL rewriting off. On a site with other
settings (e.g. a YOOtheme starter: `sef_ids` 0, `sef_rewrite` on), set `sef_ids` to 1 in
`com_content`'s params for the run and strip the `/index.php` prefix from the URL map: an
`/<id>-<alias>` path does not match the `*/popups-e2e-site-a*` rules, and the 301 from `/index.php/…`
drops the `https://` referrer the source check sends. Both fixtures overwrite the site-wide
page/article, and `cleanup` deletes the Joomla one: back them up first on a site that has its own.
Result 2026-12-12 (0.5.0-dev, Horizon starters, YOOtheme 5.0.58): WordPress 110/110, Joomla 113/113
(with the picked category vs same-slug tag scenario).
Result 2026-12-13 (0.5.1-dev, same stacks): WordPress 111/111, Joomla 114/114, with the click page's
two popups named "Same name" (the second opens from `#popups-same-name-2`).
Result 2026-12-13 (0.6.0-dev, same stacks): WordPress 124/124, Joomla 127/127 with the page `v06`
(today's weekday opens, other days and other hours stay closed, hover once per session, auto-close and
its pause under the pointer, chain on close and after a conversion, `?popup=key`); picker suite
(WordPress) 52/52 with the 0.6 panel fields. Pausing video is covered by unit tests only (no network
for YouTube/Vimeo in the sandbox).
Video, live by hand (2026-12-13, 0.6.0 on the Horizon WordPress stack, real YouTube and Vimeo
embeds): closing the popup paused YouTube with `enablejsapi=1` (player state 2), reloaded the
YouTube embed without it, and paused Vimeo (its `pause` event). Again with 0.7.0-dev, whose messages
go to the player's own origin instead of `*`: YouTube (nocookie) paused, Vimeo paused.
Result 2026-12-13 (0.7.0-dev, same stacks): WordPress 141/141, Joomla 144/144 with the pages `v07`
(JavaScript API: keys, a function queued before the script, `popups:ready`, open/close/isOpen,
trigger `api`, schedule and unknown keys refused) and `consent` (a site-registered consent
manager: the modal waits for its banner, storage falls back to the session). The fixtures add the
server-side hook as a site would: WordPress `mu-plugins/popups-e2e-gate.php` (delete it after the
run), Joomla a system plugin `popupse2egate` (removed by `cleanup`). Counter-check: with the hook
removed the popup "gated" is rendered again, on both.
Result 2026-12-13 (external link warning, 0.8.0-dev, same stacks): WordPress 153/153, Joomla 156/156
with the page `external` (asks before another site, shows the host, Stay keeps the page, Continue
follows the link, `target="_blank"` in a new tab with `noopener`, a site in "never ask", mailto
and Ctrl/Cmd+click left alone). The other sites are answered by Playwright (`context.route`), so
nothing leaves the sandbox. Picker suite (WordPress) 54/54 with the panel check of its fields.
Result 2026-12-13 (0.9.0-dev, same stacks): WordPress 165/165, Joomla 168/168 with the 0.9 API
checks on the page `v07` (close reasons api / button / escape / backdrop with the opening trigger,
`popups:beforeopen` veto, `isCapped` / `resetCap`) and a strict policy injected by Playwright
(`script-src 'self'`): the API still opens a popup and no violation comes from `popups.js`; the
page's own inline scripts (fixtures, YOOtheme) are blocked, 6 on WordPress and 4 on Joomla. Site
translations checked by hand: WordPress `wp-content/languages/popups/it_IT.json` read by
`I18n::t()`; Joomla `media/popups/languages/en_GB.json` changed the "Stay" button text in the page
HTML, and the bundled text returned once the file was removed. The wp-cli container of the Horizon
stack was run as a one-shot `docker run --volumes-from horizon-demo-web-1` (its compose folder in
`/tmp` was gone). Picker suite not rerun: no builder field changed.

## Consent banners from other plugins (WordPress, manual, 2026-12-13)

Live on the Horizon stack with a page holding one modal popup "on page load", "Don't show again
for 7 days"; the demo's own site-wide popups closed as they appeared.

| Plugin | Banner waits | Opens after the choice | Accept → kept 7 days | Deny → session only | Returning visitor |
|---|---|---|---|---|---|
| CookieYes 3.6.0 (no setup needed) | yes | yes | yes | yes | opens at once (137 ms) |
| Complianz 7.5.9, region EU (opt-in) | yes | yes | yes | yes | opens at once (66 ms) |

Complianz shows nothing until its wizard ran: for the test, `cmplz_wizard_completed_once` = 1,
region set with `cmplz_update_option_no_hooks('regions', 'eu')`, its admin page opened once (it
creates its tables and "Banner A" there), and a temporary mu-plugin returning true from
`cmplz_site_needs_cookiewarning`. Region US (opt-out) shows a banner too, and the modal waits for it.
Found and fixed by this test: Complianz prints its banner from a deferred script after the popup
runtime, so it is now also detected from its inline settings (`window.complianz`). Both plugins
were uninstalled after; their leftover tables (`wp_cmplz_*`, `wp_cky_*`) and options were deleted
by hand.

## Against a static export (Bifrost)

Install the static exporter's WordPress connector (`static-export-connector`, from the separate
Bifrost project) in the sandbox, generate a
token (`wp static-export token generate`), export with
`exporter export --origin http://localhost:8080 --public-url http://localhost:8099 --out <dir> --worker-dir none`,
serve `<dir>/site` on 127.0.0.1:8099 (`python3 -m http.server`), then:

```bash
POPUPS_E2E_BASE=http://localhost:8099 POPUPS_E2E_STATIC=1 tests/e2e/run.sh
```

Static mode only changes the asset check: the exporter strips `?ver=` (its rule R6). Afterwards
revoke the token and `wp plugin uninstall static-export-connector`.

Joomla (2026-12-11, 0.3.0: 109/109): install Bifrost's `pkg_staticexport` in the sandbox, create a
token (`php cli/joomla.php staticexport:token generate`), export with `--api-base
/api/index.php/v1/static-export` and without `--worker-dir none`. The test articles have no menu
item, so their URLs carry `?catid=2` and are exported as query routes (`_q/`) that only the Worker
answers: serve the export with `wrangler dev --local --port 8099` (steps in Bifrost's
`worker/README.md`, "Use it on an export"), then run with `POPUPS_E2E_BASE=http://localhost:8099
POPUPS_E2E_STATIC=1 POPUPS_E2E_URLS=/tmp/popups-joomla-urls.json`. The admin-page check is skipped
in static mode. Afterwards: `staticexport:token revoke` and remove the package.

## Coverage and gaps

Covered (108 checks on WordPress, 111 on Joomla, 0.3.0): inert template, delay/click/load triggers, `#key` and `data-popups-open`
openers, modal vs bar, focus in / focus return / bar keeps focus, Esc, close button, backdrop,
session cap, conversion, one-modal queue, priority and "skip if another opened", content rules
(type, category, language; also for site-wide popups), popup-in-popup removed, zero assets without popups,
versioned assets, waiting for the consent banner (fake with consent.js's contract), site-wide
popups (URL show/hide, past end date, mobile-only, future start, non-popup elements ignored),
M3: exit intent (top edge, not in the first 2 s, not through a side), element visible, inactivity
(activity resets it), page event with selector filter (Contact Form 7, Form Bridge's
`bfforms:sent` contract), scroll depth, slide-in position and focus, fullscreen.

The fixtures limit every site-wide popup to the `popups-e2e-site-*` pages: the sandbox is shared,
other pages must never see them. M5 (2026-12-11): country with `/cdn-cgi/trace` mocked (listed, not listed, 404 = unknown,
kept for the session, edge `<meta>` wins), analytics into a `dataLayer`, audience as a visitor and
— with `POPUPS_E2E_LOGIN=user:password` — as a logged-in user (roles: admins-only shown,
customers-only not).

Joomla menu item rules: the fixtures add a menu `popups-e2e` (shown by no module) with one item
— inserted into the nested set as the root's last child; `cleanup` removes it and restores
`lft`/`rgt`. Joomla redirects an article to its menu item, so the "elsewhere" case is a second
article with the same popups.

Results 2026-12-11: WordPress 73/73, Joomla 6.2 75/75 (both with the login check), also with the
0.1.0 zips installed from scratch and with the 0.2 changes (translations, uninstall); before M5,
Joomla with `plg_system_cache` on 60/60 (cache hit proven by editing an article in the DB: the old text kept being served).

## Plugins that rewrite HTML/JS (WordPress, manual, 2026-12-11)

One at a time, from wordpress.org (versions at least 7 days old), run the full suite, then
uninstall and check nothing is left (`wp-config.php` and `.htaccess` compared with a copy, the
plugin's folders under `wp-content/` and its options removed):

| Plugin | Settings | Result |
|---|---|---|
| Autoptimize 3.1.17 | HTML, JS and CSS minify + aggregate, inline JS deferred, also for logged-in users | 73/73 |
| LiteSpeed Cache 7.9.4 (Apache: no page cache) | JS/CSS minify + combine, HTML minify, JS "delayed" (`optm-js_defer 2`) | 73/73; the delayed bundle still ran without user input, the delay popup opened after 1.3 s |
| W3 Total Cache 2.11.1 | Page cache "disk: enhanced" (served by Apache, no PHP), minify auto (JS, CSS, HTML) | 73/73, 18 pages served from the cache |

W3 Total Cache's uninstall leaves `wp-content/w3tc-config`, its `wp-content/cache/*` folders,
19 `w3tc_*` options and a blank line in `wp-config.php`: remove them by hand after the test.

Checked once by hand with touch emulation (2026-12-11), not in the suite: exit intent by fast
scroll up on a touch device.

Not covered here: the real YOOtheme consent banner, consent on/off (unit-tested in `tests/js/`),
no text-field autofocus on touch (only weakly: the close button is focused first), "N days" expiry (unit-tested), the builder UI (checked manually,
see `../spike/README.md`), the admin screen and Preview button (checked manually 2026-12-11; the Joomla admin page →
customizer flow once in a headless browser, 2026-12-11).

## Upgrade 0.4.1 → 0.5.0 (WordPress and Joomla)

Manual check on the Horizon demo stacks, 2026-12-12, with the released 0.4.1 zips (sha256
`1485fe1e…` WordPress, `d0097dd7…` Joomla) and a 0.5.0 build:

1. Install 0.4.1 (Joomla: plugin params emptied, as on a real 0.4.1 site). Collect every popup key
   from the page HTML (`data-popups-config`) on 26 WordPress and 19 Joomla pages. In a browser,
   let session-capped popups open and close (`popups-newsletter-offer`; Joomla
   `popups-promocao-de-verao`, `popups-newsletter`, the site-wide one).
2. Install 0.5.0 over it, same browser session.

Results: the keys are identical on all 19 Joomla pages and on 25 of 26 WordPress pages (the
difference is the e2e fixture `ct-pick-tag`, a 0.5 pick-list rule that 0.4.1 ignored and 0.5
applies, as designed); no session-capped popup opened again; the accented key
`popups-promocao-de-verao` kept its value; Joomla adopted the existing Site-wide popups article
(param `site_article` saved) and kept rendering it; the WordPress site-wide page was not modified.
