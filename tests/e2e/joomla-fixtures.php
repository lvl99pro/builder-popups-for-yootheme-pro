<?php

/**
 * Joomla e2e fixtures, run inside the Joomla container: php joomla-fixtures.php [reset|cleanup]
 * Creates one published article per inline scenario (same layouts as fixtures.php, WordPress),
 * stored like YOOtheme's page controller does (builder JSON in `fulltext`). Idempotent by alias.
 * Prints {scenario: url-path} as JSON for tests/e2e/run.sh (POPUPS_E2E_URLS).
 * Plain mysqli with prepared statements; no YOOtheme code.
 */

require '/var/www/html/configuration.php';

$mode = $argv[1] ?? 'reset';
$c = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$db->set_charset('utf8mb4');
$p = $c->dbprefix;

$node = static function (string $type, array $props = [], array $children = []): array {
    $n = ['type' => $type, 'props' => (object) $props];
    if ($children !== []) {
        $n['children'] = $children;
    }

    return $n;
};
$popup = static fn(array $props, array $elements): array => $node('popups_popup', $props, [
    $node('row', [], [$node('column', [], $elements)]),
]);
$headline = static fn(string $text): array => $node('headline', ['content' => $text, 'title_element' => 'h2']);
$html = static fn(string $markup): array => $node('html', ['content' => $markup]);
$layout = static fn(array $elements): string => '<!-- ' . json_encode(
    $node('layout', [], [$node('section', ['style' => 'default'], [
        $node('row', [], [$node('column', [], $elements)]),
    ])]),
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
) . ' -->';

$host = $headline('Host page content');
$always = ['frequency' => 'always'];

// 0.6: weekly schedule (built from the site's current day and hour), hover, auto-close, chains.
$v06 = static function (DateTimeZone $tz) use ($popup, $headline, $html, $node, $host): array {
    $names = [1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun'];
    $now = new DateTimeImmutable('now', $tz);
    $today = (int) $now->format('N');
    $days = static fn(callable $keep): array => ['weekdays' => 'custom'] + array_fill_keys(
        array_map(static fn(int $d): string => "weekday_{$names[$d]}", array_values(array_filter(array_keys($names), $keep))),
        true,
    );
    $hour = (int) $now->format('G');

    return [
        $host,
        $html('<a href="#popups-week-yes" class="w-yes">Week yes</a> <a href="#popups-week-no" class="w-no">Week no</a> <a href="#popups-hours-no" class="h-no">Hours no</a> <span class="hover-me" style="display:inline-block;padding:20px">Hover me</span> <a href="#popups-auto-close" class="auto">Auto</a> <a href="#popups-chain-a" class="chain">Chain</a> <a href="#popups-conv-a" class="conv">Conv</a>'),
        $popup(['title' => 'Week yes', 'trigger' => 'click', 'popup_key' => 'week-yes'] + $days(static fn(int $d): bool => $d === $today), [$headline('E2E-WEEK-YES')]),
        $popup(['title' => 'Week no', 'trigger' => 'click', 'popup_key' => 'week-no'] + $days(static fn(int $d): bool => $d !== $today), [$headline('E2E-WEEK-NO')]),
        $popup(['title' => 'Hours no', 'trigger' => 'click', 'popup_key' => 'hours-no', 'hours_from' => sprintf('%02d:00', ($hour + 2) % 24), 'hours_to' => sprintf('%02d:00', ($hour + 3) % 24)], [$headline('E2E-HOURS-NO')]),
        $popup(['title' => 'Hover popup', 'trigger' => 'hover', 'selector' => '.hover-me', 'frequency' => 'session', 'popup_key' => 'hover-pop'], [$headline('E2E-HOVER')]),
        $popup(['title' => 'Auto close', 'trigger' => 'click', 'popup_key' => 'auto-close', 'auto_close' => 2], [$headline('E2E-AUTO')]),
        $popup(['title' => 'Chain A', 'trigger' => 'click', 'popup_key' => 'chain-a', 'chain' => 'chain-b'], [$headline('E2E-CHAIN-A')]),
        $popup(['title' => 'Chain B', 'trigger' => 'click', 'popup_key' => 'chain-b'], [$headline('E2E-CHAIN-B')]),
        $popup(['title' => 'Conv A', 'trigger' => 'click', 'popup_key' => 'conv-a', 'chain' => '#popups-conv-b', 'chain_on' => 'convert'], [
            $headline('E2E-CONV-A'),
            $html('<button type="button" class="uk-button uk-button-primary conv-yes" data-popups-convert>Yes</button>'),
        ]),
        $popup(['title' => 'Conv B', 'trigger' => 'click', 'popup_key' => 'conv-b'], [$headline('E2E-CONV-B')]),
    ];
};

// 0.7: JS API (window.BuilderPopups), the server-side hook (a test hook hides "gated") and a
// site-registered consent manager (window.BuilderPopupsConsent).
$v07 = static fn(DateTimeZone $tz): array => [
    $host,
    $html('<script>(window.BuilderPopups = window.BuilderPopups || []).push(function (api) { window.popupsE2eQueued = api.keys(); }); document.addEventListener("popups:ready", function (e) { window.popupsE2eReady = e.detail.keys; });</script>'),
    $popup(['title' => 'API A', 'trigger' => 'click', 'popup_key' => 'api-a'], [$headline('E2E-API-A')]),
    $popup(['title' => 'API B', 'trigger' => 'click', 'popup_key' => 'api-b'], [$headline('E2E-API-B')]),
    $popup(['title' => 'API bar', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'api-bar'], [$headline('E2E-API-BAR')]),
    $popup(['title' => 'API off', 'trigger' => 'click', 'popup_key' => 'api-off', 'weekdays' => 'custom']
        + array_fill_keys(array_map(static fn(string $d): string => "weekday_{$d}", array_values(array_diff(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], [strtolower((new DateTimeImmutable('now', $tz))->format('D'))]))), true), [$headline('E2E-API-OFF')]),
    $popup(['title' => 'Gated', 'trigger' => 'click', 'popup_key' => 'gated'], [$headline('E2E-GATED')]),
];
$consent = [
    $host,
    $html('<script>window.popupsE2eBanner = true; window.BuilderPopupsConsent = { hasConsent: function (c) { return c === "statistics"; }, bannerVisible: function () { return window.popupsE2eBanner; } };</script>'),
    $popup(['title' => 'Consent wait', 'trigger' => 'load', 'frequency' => 'days', 'days' => 7, 'popup_key' => 'consent-wait'], [$headline('E2E-CONSENT')]),
];

// External link warning: links to other sites, one in a new tab, an allowed site, mailto.
$external = [
    $host,
    $html('<p><a class="x-out" href="https://example.org/leave">Out</a> <a class="x-blank" href="https://example.net/new" target="_blank">Blank</a> <a class="x-partner" href="https://shop.partner.test/">Partner</a> <a class="x-mail" href="mailto:someone@example.org">Mail</a></p>'),
    $popup(['title' => 'Leaving', 'trigger' => 'external', 'frequency' => 'always', 'popup_key' => 'leaving', 'external_allow' => 'partner.test'], [
        $headline('E2E-LEAVING'),
        $html('<p>Going to <strong data-popups-destination></strong></p>'),
    ]),
];

$scenarios = [
    'external' => $external,
    'v06' => $v06(new DateTimeZone($c->offset ?: 'UTC')),
    'v07' => $v07(new DateTimeZone($c->offset ?: 'UTC')),
    'consent' => $consent,
    'delay' => [$host, $popup(['title' => 'Newsletter offer', 'trigger' => 'delay', 'delay' => 1, 'frequency' => 'session'], [
        $headline('E2E-DELAY-CONTENT'),
        $html('<input type="email" class="uk-input" aria-label="Email"><img src="/e2e-lazy-probe.png" alt="">'),
        $node('button', [], [$node('button_item', ['content' => 'Subscribe', 'link' => '#subscribe'])]),
    ])],
    'click' => [$host,
        $html('<button type="button" class="open-offer uk-button uk-button-primary">Open offer</button> <a href="#popups-offer" class="key-link">Key link</a> <button type="button" data-popups-open="popups-offer" class="data-open">Data open</button>'),
        $popup(['title' => 'Click offer', 'trigger' => 'click', 'selector' => '.open-offer', 'popup_key' => 'offer'], [$headline('E2E-CLICK-CONTENT')]),
        // Two popups with the same name and no key: the second gets "-2" (UniqueKeys).
        $html('<a href="#popups-same-name" class="same-1">Same 1</a> <a href="#popups-same-name-2" class="same-2">Same 2</a>'),
        $popup(['title' => 'Same name', 'trigger' => 'click'], [$headline('E2E-SAME-ONE')]),
        $popup(['title' => 'Same name', 'trigger' => 'click'], [$headline('E2E-SAME-TWO')]),
    ],
    'bar' => [$host,
        $html('<button type="button" class="page-button">Page button</button>'),
        $popup(['title' => 'Cookie-free notice', 'layout' => 'bar-bottom', 'trigger' => 'load'] + $always, [$headline('E2E-BAR-CONTENT')]),
    ],
    'convert' => [$host, $popup(['title' => 'Convert offer', 'trigger' => 'load'] + $always, [
        $headline('E2E-CONVERT-CONTENT'),
        $html('<button type="button" data-popups-convert data-popups-close class="convert">Yes please</button>'),
    ])],
    'priority' => [$host,
        $popup(['title' => 'Low', 'trigger' => 'load', 'popup_key' => 'prio-low'] + $always, [$headline('E2E-LOW')]),
        $popup(['title' => 'High', 'trigger' => 'load', 'popup_key' => 'prio-high', 'priority' => 10] + $always, [$headline('E2E-HIGH')]),
        $popup(['title' => 'Skipped', 'trigger' => 'load', 'popup_key' => 'prio-skip', 'priority' => 5, 'skip_if_shown' => true] + $always, [$headline('E2E-SKIPPED')]),
    ],
    // Content rules (0.2): an article in "Uncategorised" (alias uncategorised, id 2), site in en-GB.
    'content' => [$host, ...[
        $popup(['title' => 'CT type yes', 'trigger' => 'click', 'popup_key' => 'ct-type-yes', 'types_show' => 'article, product'], [$headline('CT')]),
        $popup(['title' => 'CT type no', 'trigger' => 'click', 'popup_key' => 'ct-type-no', 'types_show' => 'popups-e2e-none'], [$headline('CT')]),
        $popup(['title' => 'CT type hide', 'trigger' => 'click', 'popup_key' => 'ct-type-hide', 'types_hide' => 'article'], [$headline('CT')]),
        $popup(['title' => 'CT term yes', 'trigger' => 'click', 'popup_key' => 'ct-term-yes', 'terms_show' => 'other, uncategorised'], [$headline('CT')]),
        $popup(['title' => 'CT term hide', 'trigger' => 'click', 'popup_key' => 'ct-term-hide', 'terms_hide' => 'uncategorised'], [$headline('CT')]),
        // 0.5 pick list values name one term: the category, not a tag with the same slug / id.
        $popup(['title' => 'CT pick category', 'trigger' => 'click', 'popup_key' => 'ct-pick-cat', 'terms_show_list' => ['category:2']], [$headline('CT')]),
        $popup(['title' => 'CT pick tag', 'trigger' => 'click', 'popup_key' => 'ct-pick-tag', 'terms_show_list' => ['tag:2']], [$headline('CT')]),
        $popup(['title' => 'CT lang yes', 'trigger' => 'click', 'popup_key' => 'ct-lang-yes', 'languages' => 'en'], [$headline('CT')]),
        $popup(['title' => 'CT lang no', 'trigger' => 'click', 'popup_key' => 'ct-lang-no', 'languages' => 'pt, zz'], [$headline('CT')]),
    ]],
    // 0.3: any link to #key (a YOOtheme Button element, a uk-scroll menu-style link, a full URL of
    // this page), and page#key on arrival. Tall spacer: uk-scroll must not jump to the top.
    'links' => [$host,
        $node('button', [], [$node('button_item', ['content' => 'Open via button', 'link' => '#popups-link-a'])]),
        $node('image', ['image' => '/popups-e2e-image.svg', 'image_alt' => 'Open via image', 'link' => '#popups-link-a']),
        $node('panel', ['title' => 'Open via panel', 'content' => 'Panel card', 'link' => '#popups-link-a', 'panel_link' => true]),
        $html('<div style="height: 1500px"></div><a href="#popups-link-a" uk-scroll class="scroll-link">Scroll link</a> <a href="#" class="self-link">Self link</a> <a href="#popups-e2e-nothing" class="plain-anchor">Plain anchor</a>'),
        $popup(['title' => 'Linked popup', 'trigger' => 'click', 'popup_key' => 'link-a'], [$headline('E2E-LINKED')]),
    ],
    // 0.3: Google-safe mode — a load modal becomes a bottom bar on phones, not for a click.
    'safe' => [$host,
        $html('<button type="button" data-popups-open="popups-safe" class="data-open">Open safe</button>'),
        $popup(['title' => 'Safe offer', 'trigger' => 'load', 'popup_key' => 'safe', 'mobile_safe' => true] + $always, [$headline('E2E-SAFE')]),
    ],
    // 0.3: A/B test — two variations (3:1), analytics carry the test name.
    'ab' => [$host,
        $popup(['title' => 'Variant A', 'trigger' => 'load', 'popup_key' => 'ab-a', 'ab_test' => 'e2e-ab', 'ab_weight' => 3, 'analytics' => true] + $always, [$headline('E2E-AB-A')]),
        $popup(['title' => 'Variant B', 'trigger' => 'load', 'popup_key' => 'ab-b', 'ab_test' => 'e2e-ab', 'analytics' => true] + $always, [$headline('E2E-AB-B')]),
    ],
    // 0.3: traffic source rules, decided in the browser and kept for the session.
    'source' => [$host,
        $popup(['title' => 'Newsletter readers', 'layout' => 'slide-in-right', 'trigger' => 'load', 'popup_key' => 'src-news', 'sources_show' => "utm_source=e2e-news*\nreferrer=example.org"] + $always, [$headline('E2E-SRC-NEWS')]),
        $popup(['title' => 'Not for ads', 'layout' => 'bar-bottom', 'trigger' => 'load', 'popup_key' => 'src-noads', 'sources_hide' => 'utm_medium=cpc'] + $always, [$headline('E2E-SRC-NOADS')]),
    ],
    'queue' => [$host,
        $popup(['title' => 'First', 'trigger' => 'load', 'popup_key' => 'first'] + $always, [
            $headline('E2E-FIRST'),
            $popup(['title' => 'Nested', 'trigger' => 'load', 'popup_key' => 'nested'] + $always, [$headline('E2E-NESTED')]),
        ]),
        $popup(['title' => 'Second', 'trigger' => 'load', 'popup_key' => 'second'] + $always, [$headline('E2E-SECOND')]),
    ],
    'none' => [$host],
    'exit' => [$host, $popup(['title' => 'Exit offer', 'trigger' => 'exit'] + $always, [$headline('E2E-EXIT')])],
    'visible' => [$host,
        $html('<div style="height: 2500px">spacer</div><div id="offer-anchor">Anchor</div><div style="height: 600px"></div>'),
        $popup(['title' => 'Visible offer', 'trigger' => 'visible', 'selector' => '#offer-anchor'] + $always, [$headline('E2E-VISIBLE')]),
    ],
    'idle' => [$host, $popup(['title' => 'Idle offer', 'trigger' => 'idle', 'idle' => 2] + $always, [$headline('E2E-IDLE')])],
    'event' => [$host,
        $html('<form class="wpcf7-form"><button type="button">Send</button></form><form class="other-form"></form>'),
        $popup(['title' => 'Thanks', 'trigger' => 'event', 'event' => 'wpcf7mailsent', 'selector' => '.wpcf7-form'] + $always, [$headline('E2E-EVENT')]),
    ],
    'scroll' => [$host,
        $html('<div style="height: 3000px">tall content</div>'),
        $popup(['title' => 'Scroll offer', 'trigger' => 'scroll', 'scroll' => 50] + $always, [$headline('E2E-SCROLL')]),
    ],
    'bfforms' => [$host,
        $html('<form class="el-form" data-bfforms-key="contact"><button type="submit">Send</button></form>'),
        $popup(['title' => 'Form thanks', 'trigger' => 'event', 'event' => 'bfforms:sent', 'selector' => '[data-bfforms-key]'] + $always, [$headline('E2E-BFFORMS')]),
    ],
    'layouts' => [$host,
        $html('<button type="button" class="page-button">Page button</button> <a href="#popups-full" class="open-full">Full</a>'),
        $popup(['title' => 'Slide offer', 'layout' => 'slide-in-right', 'trigger' => 'load', 'popup_key' => 'slide'] + $always, [$headline('E2E-SLIDE')]),
        $popup(['title' => 'Full offer', 'layout' => 'fullscreen', 'trigger' => 'click', 'popup_key' => 'full'], [$headline('E2E-FULL')]),
    ],
    'geo' => [$host,
        $popup(['title' => 'Geo BR', 'layout' => 'bar-bottom', 'trigger' => 'load', 'popup_key' => 'geo-br', 'countries_show' => 'BR, PT'] + $always, [$headline('E2E-GEO-BR')]),
        $popup(['title' => 'Geo not US', 'layout' => 'bar-top', 'trigger' => 'load', 'popup_key' => 'geo-not-us', 'countries_hide' => 'US'] + $always, [$headline('E2E-GEO-NOT-US')]),
        $popup(['title' => 'Geo PT', 'layout' => 'slide-in-right', 'trigger' => 'load', 'popup_key' => 'geo-pt', 'countries_show' => 'PT'] + $always, [$headline('E2E-GEO-PT')]),
    ],
    'analytics' => [$host,
        $popup(['title' => 'Tracked', 'trigger' => 'load', 'popup_key' => 'tracked', 'analytics' => true] + $always, [
            $headline('E2E-TRACKED'),
            $html('<button type="button" data-popups-convert data-popups-close class="convert">Yes</button>'),
        ]),
        $popup(['title' => 'Untracked', 'layout' => 'bar-bottom', 'trigger' => 'load', 'popup_key' => 'untracked'] + $always, [$headline('E2E-UNTRACKED')]),
    ],
    'audience' => [$host,
        $popup(['title' => 'Guests only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'guests', 'audience' => 'guests'], [$headline('E2E-GUESTS')]),
        $popup(['title' => 'Members only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'members', 'audience' => 'members'], [$headline('E2E-MEMBERS')]),
        // Roles: WordPress role slugs or Joomla group titles; the sandbox admin is administrator / Super Users.
        $popup(['title' => 'Admins only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'admins', 'audience' => 'members', 'roles' => 'administrator, Super Users'], [$headline('E2E-ADMINS')]),
        $popup(['title' => 'Customers only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'customers', 'audience' => 'members', 'roles' => 'customer'], [$headline('E2E-CUSTOMERS')]),
    ],
    'menu' => [$host], // layout set below, once the menu item id is known
    'menu-other' => [$host], // same popups, reached without that menu item
    'site-a' => [$host],
    'site-b' => [$host],
];

// Site-wide popups (M4): the plugin's unpublished article, found by alias. Every popup is limited
// to the e2e site pages so the shared sandbox's other pages never see them. Joomla paths carry a
// router prefix (/index.php/component/content/article/...), hence the leading `*`.
$only = static fn(string $alias): array => ['show_on' => "*/{$alias}*", 'trigger' => 'load', 'frequency' => 'always'];
$siteWide = $layout([
    $headline('Ignored: not a popup'),
    $popup(['title' => 'Site promo', 'popup_key' => 'site-a'] + $only('popups-e2e-site-a'), [$headline('E2E-SITE-A')]),
    $popup(['title' => 'Site mobile only', 'popup_key' => 'site-mobile', 'device_desktop' => false, 'device_tablet' => false] + $only('popups-e2e-site-b'), [$headline('E2E-SITE-MOBILE')]),
    $popup(['title' => 'Site expired', 'popup_key' => 'site-expired', 'end' => '2020-01-01 00:00'] + $only('popups-e2e-site-b'), [$headline('E2E-SITE-EXPIRED')]),
    $popup(['title' => 'Site future', 'popup_key' => 'site-future', 'start' => '2099-01-01 00:00'] + $only('popups-e2e-site-b'), [$headline('E2E-SITE-FUTURE')]),
    $popup(['title' => 'Site hidden', 'popup_key' => 'site-hidden', 'hide_on' => '*/popups-e2e-site-b*'] + $only('popups-e2e-site-'), [$headline('E2E-SITE-HIDDEN')]),
    // Content rules evaluated for the page being viewed, not for the Site-wide article.
    $popup(['title' => 'Site type', 'trigger' => 'click', 'popup_key' => 'site-type', 'types_show' => 'article'] + $only('popups-e2e-site-a'), [$headline('E2E-SITE-TYPE')]),
    $popup(['title' => 'Site type no', 'trigger' => 'click', 'popup_key' => 'site-type-no', 'types_show' => 'category'] + $only('popups-e2e-site-a'), [$headline('E2E-SITE-TYPE-NO')]),
]);

$delete = $db->prepare("DELETE FROM {$p}content WHERE alias = ?");
$insert = $db->prepare("INSERT INTO {$p}content
    (title, alias, introtext, `fulltext`, state, catid, created, created_by, modified, publish_up,
     images, urls, attribs, metakey, metadesc, metadata, access, language, version)
    VALUES (?, ?, ?, ?, ?, 2, ?, 0, ?, ?, '{}', '{}', '{}', '', '', '{}', 1, '*', 1)");

$upsert = static function (string $alias, string $title, string $fulltext, int $state) use ($delete, $insert, $mode, $db): int {
    $delete->bind_param('s', $alias);
    $delete->execute();

    if ($mode === 'cleanup') {
        return 0;
    }

    $intro = '<p>Popups e2e.</p>';
    $now = gmdate('Y-m-d H:i:s');
    $insert->bind_param('ssssisss', $title, $alias, $intro, $fulltext, $state, $now, $now, $now);
    $insert->execute();

    return (int) $db->insert_id;
};

$urls = [];
foreach ($scenarios as $slug => $elements) {
    $alias = "popups-e2e-{$slug}";
    $upsert($alias, "Popups e2e {$slug}", $layout($elements), 1);
    // SEF URL without a menu item (sef on, rewrite off in the sandbox); resolved by alias.
    $urls[$slug] = "/index.php/component/content/article/{$alias}?catid=2";
}

// The plugin finds its article by the id saved in its params (`site_article`), not by alias:
// write into that article (its id survives, like the backup taken around the run expects); with
// none, create one owned by a Super User and save its id. `cleanup` deletes it.
$pluginWhere = "type = 'plugin' AND folder = 'system' AND element = 'popups'";
$params = json_decode((string) ($db->query("SELECT params FROM {$p}extensions WHERE {$pluginWhere}")->fetch_row()[0] ?? ''), true);
$params = is_array($params) ? $params : [];
$siteId = (int) ($params['site_article'] ?? 0);
if ($siteId > 0 && $mode === 'cleanup') {
    $db->query("DELETE FROM {$p}content WHERE id = {$siteId}");
} elseif ($siteId > 0 && $db->query("SELECT 1 FROM {$p}content WHERE id = {$siteId}")->num_rows === 1) {
    $update = $db->prepare("UPDATE {$p}content SET `fulltext` = ?, state = 0 WHERE id = ?");
    $update->bind_param('si', $siteWide, $siteId);
    $update->execute();
} elseif ($mode !== 'cleanup') {
    $siteId = $upsert('popups-site-wide', 'Site-wide popups', $siteWide, 0);
    $admin = (int) ($db->query("SELECT m.user_id FROM {$p}user_usergroup_map m WHERE m.group_id = 8 ORDER BY m.user_id LIMIT 1")->fetch_row()[0] ?? 0);
    $db->query("UPDATE {$p}content SET created_by = {$admin} WHERE id = {$siteId}");
    $params['site_article'] = $siteId;
    $json = json_encode($params);
    $save = $db->prepare("UPDATE {$p}extensions SET params = ? WHERE {$pluginWhere}");
    $save->bind_param('s', $json);
    $save->execute();
}

// Optional, Form Bridge end to end (tests/e2e/run.sh form-bridge): copies the real bridged form
// from the Forms plugin's own test article (`bridge-cf-test`, a Convert Forms binding signed by the
// Forms plugin) next to a popup opened by its `bfforms:sent` event. Skipped when that article is
// not there; removed by `cleanup` either way.
$findForm = static function (mixed $node) use (&$findForm): ?array {
    if (!is_array($node)) {
        return null;
    }
    if (($node['type'] ?? null) === 'bfforms_form') {
        return $node;
    }
    foreach ($node['children'] ?? [] as $child) {
        if ($found = $findForm($child)) {
            return $found;
        }
    }

    return null;
};
$bridgeRow = $db->query("SELECT `fulltext` FROM {$p}content WHERE alias = 'bridge-cf-test' AND state = 1 ORDER BY id LIMIT 1")->fetch_row();
$bridgeForm = $bridgeRow && preg_match('/<!--\s*(\{.*\})\s*-->/s', (string) $bridgeRow[0], $m) ? $findForm(json_decode($m[1], true)) : null;

if ($bridgeForm === null) {
    // Source gone: do not leave a stale copy behind.
    $staleAlias = 'popups-e2e-form-bridge';
    $delete->bind_param('s', $staleAlias);
    $delete->execute();
}
if ($bridgeForm !== null || $mode === 'cleanup') {
    $upsert('popups-e2e-form-bridge', 'Popups e2e Form Bridge (real)', $layout([
        $host,
        ...($bridgeForm !== null ? [$bridgeForm] : []),
        $popup(['title' => 'Form sent', 'trigger' => 'event', 'event' => 'bfforms:sent', 'selector' => '[data-bfforms-key]'] + $always, [$headline('E2E-FORM-SENT')]),
    ]), 1);
    $urls['formBridge'] = '/index.php/component/content/article/popups-e2e-form-bridge?catid=2';
}

// Menu item rules (Joomla only): a menu of its own ("popups-e2e", shown by no module, so the shared
// sandbox's navigation never changes) with one item for the "menu" article. Nested set: the item
// is added as the root's last child (lft/rgt shifted by 2) and removed the same way.
$menuAlias = 'popups-e2e-menu';
$found = $db->prepare("SELECT id, lft, rgt FROM {$p}menu WHERE alias = ? AND menutype = 'popups-e2e' AND client_id = 0");
$found->bind_param('s', $menuAlias);
$found->execute();
if ($old = $found->get_result()->fetch_assoc()) {
    $db->query("DELETE FROM {$p}menu WHERE id = " . (int) $old['id']);
    $db->query("UPDATE {$p}menu SET rgt = rgt - 2 WHERE rgt > " . (int) $old['rgt']);
    $db->query("UPDATE {$p}menu SET lft = lft - 2 WHERE lft > " . (int) $old['rgt']);
}
$db->query("DELETE FROM {$p}menu_types WHERE menutype = 'popups-e2e'");

if ($mode !== 'cleanup') {
    $db->query("INSERT INTO {$p}menu_types (asset_id, menutype, title, description, client_id, ordering)
        VALUES (0, 'popups-e2e', 'Popups e2e', 'Test menu for Builder Popups (no module shows it)', 0, 99)");
    $articleId = (int) $db->query("SELECT id FROM {$p}content WHERE alias = 'popups-e2e-menu'")->fetch_column();
    $componentId = (int) $db->query("SELECT extension_id FROM {$p}extensions WHERE type = 'component' AND element = 'com_content'")->fetch_column();
    $rootRgt = (int) $db->query("SELECT rgt FROM {$p}menu WHERE id = 1")->fetch_column();
    $db->query("UPDATE {$p}menu SET rgt = rgt + 2 WHERE rgt >= {$rootRgt}");
    $db->query("UPDATE {$p}menu SET lft = lft + 2 WHERE lft > {$rootRgt}");
    $link = "index.php?option=com_content&view=article&id={$articleId}";
    $item = $db->prepare("INSERT INTO {$p}menu
        (menutype, title, alias, note, path, link, type, published, parent_id, level, component_id,
         browserNav, access, img, template_style_id, params, lft, rgt, home, language, client_id)
        VALUES ('popups-e2e', 'Popups e2e menu', ?, '', ?, ?, 'component', 1, 1, 1, ?, 0, 1, '', 0, '{}', ?, ?, 0, '*', 0)");
    $lft = $rootRgt;
    $rgt = $rootRgt + 1;
    $item->bind_param('sssiii', $menuAlias, $menuAlias, $link, $componentId, $lft, $rgt);
    $item->execute();
    $itemId = (int) $db->insert_id;

    $menuLayout = $layout([$host,
        $popup(['title' => 'Menu only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'menu-only', 'menu_show' => [(string) $itemId]], [$headline('E2E-MENU-ONLY')]),
        $popup(['title' => 'Menu hidden', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'menu-hidden', 'menu_hide' => [(string) $itemId]], [$headline('E2E-MENU-HIDDEN')]),
    ]);
    // Joomla redirects an article to its menu item, so the "elsewhere" case uses a second article.
    $set = $db->prepare("UPDATE {$p}content SET `fulltext` = ? WHERE alias IN ('popups-e2e-menu', 'popups-e2e-menu-other')");
    $set->bind_param('s', $menuLayout);
    $set->execute();
    // SEF URL of an item in a menu without a home item: /index.php/<alias>.
    $urls['menu-item'] = "/index.php/{$menuAlias}";
}

// 0.7: the documented event, as a site plugin would listen to it: a system plugin "popupse2egate"
// that hides the popup "gated". Files plus its #__extensions row; both removed by "cleanup".
$gateDir = '/var/www/html/plugins/system/popupse2egate';
$db->query("DELETE FROM {$p}extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'popupse2egate'");
if (is_dir($gateDir)) {
    array_map('unlink', glob("{$gateDir}/services/*.php") ?: []);
    @rmdir("{$gateDir}/services");
    array_map('unlink', glob("{$gateDir}/*.xml") ?: []);
    @rmdir($gateDir);
}
if ($mode !== 'cleanup') {
    mkdir("{$gateDir}/services", 0755, true);
    file_put_contents("{$gateDir}/popupse2egate.xml", '<?xml version="1.0" encoding="utf-8"?><extension type="plugin" group="system" method="upgrade"><name>Builder Popups e2e gate</name><version>1.0.0</version><files><folder plugin="popupse2egate">services</folder></files></extension>');
    file_put_contents("{$gateDir}/services/provider.php", <<<'PHP'
<?php
// Builder Popups e2e: hides the popup "gated" through the onBuilderPopupsShow event.
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;

return new class implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (Container $container): PluginInterface {
            $plugin = new class(['name' => 'popupse2egate', 'type' => 'system']) extends CMSPlugin implements SubscriberInterface {
                public static function getSubscribedEvents(): array
                {
                    return ['onBuilderPopupsShow' => 'gate'];
                }

                public function gate(Event $event): void
                {
                    if (($event->getArgument('popup')['key'] ?? '') === 'popups-gated') {
                        $event->setArgument('show', false);
                    }
                }
            };
            $plugin->setDispatcher($container->get(DispatcherInterface::class));

            return $plugin;
        });
    }
};
PHP);
    $db->query("INSERT INTO {$p}extensions (package_id, name, type, element, folder, client_id, enabled, access, protected, locked, manifest_cache, params, custom_data, ordering, state)
        VALUES (0, 'plg_system_popupse2egate', 'plugin', 'popupse2egate', 'system', 0, 1, 1, 0, 0, '{}', '{}', '', 0, 0)");
}

echo json_encode($mode === 'cleanup' ? ['cleanup' => count($scenarios) + 1] : $urls, JSON_UNESCAPED_SLASHES), "\n";
