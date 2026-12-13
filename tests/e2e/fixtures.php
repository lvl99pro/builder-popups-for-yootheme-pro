<?php

/**
 * e2e fixtures, run inside the WordPress sandbox with: wp eval-file fixtures.php
 * Creates one page per scenario (idempotent by slug) and prints {scenario: url} as JSON.
 * No strict_types declaration: WP-CLI's eval-file command does not allow it here.
 */

$upsert = static function (string $slug, string $title, string $content): int {
    $existing = get_page_by_path($slug, OBJECT, 'page');
    $data = [
        'post_type' => 'page',
        'post_name' => $slug,
        'post_title' => $title,
        'post_status' => 'publish',
        'post_content' => wp_slash($content),
    ];

    if ($existing) {
        $data['ID'] = $existing->ID;
    }

    $id = wp_insert_post($data, true);

    if (is_wp_error($id)) {
        fwrite(STDERR, "insert failed for {$slug}: " . $id->get_error_message() . "\n");
        exit(1);
    }

    return (int) $id;
};

$node = static fn(string $type, array $props = [], array $children = []): array
    => array_filter(['type' => $type, 'props' => (object) $props, 'children' => $children], static fn($v) => $v !== []);

$popup = static fn(array $props, array $elements): array => $node('popups_popup', $props, [
    $node('row', [], [$node('column', [], $elements)]),
]);

$headline = static fn(string $text): array => $node('headline', ['content' => $text, 'title_element' => 'h2']);
$html = static fn(string $markup): array => $node('html', ['content' => $markup]);

$page = static fn(array $elements): string => '<!-- ' . wp_json_encode(
    $node('layout', [], [
        $node('section', ['style' => 'default'], [
            $node('row', [], [$node('column', [], $elements)]),
        ]),
    ]),
) . ' -->';

$host = $headline('Host page content');
$pages = [];

// Delay trigger, once per session; content includes a text field and an image (lazy via <template>).
$pages['delay'] = $upsert('popups-e2e-delay', 'Popups e2e Delay', $page([
    $host,
    $popup(['title' => 'Newsletter offer', 'trigger' => 'delay', 'delay' => 1, 'frequency' => 'session'], [
        $headline('E2E-DELAY-CONTENT'),
        $html('<input type="email" class="uk-input" aria-label="Email"><img src="/e2e-lazy-probe.png" alt="">'),
        $node('button', [], [$node('button_item', ['content' => 'Subscribe', 'link' => '#subscribe'])]),
    ]),
]));

// Click trigger: CSS selector, a #key link and a data-popups-open button.
$pages['click'] = $upsert('popups-e2e-click', 'Popups e2e Click', $page([
    $host,
    $html('<button type="button" class="open-offer uk-button uk-button-primary">Open offer</button> <a href="#popups-offer" class="key-link">Key link</a> <button type="button" data-popups-open="popups-offer" class="data-open">Data open</button>'),
    $popup(['title' => 'Click offer', 'trigger' => 'click', 'selector' => '.open-offer', 'popup_key' => 'offer'], [
        $headline('E2E-CLICK-CONTENT'),
    ]),
    // Two popups with the same name and no key: the second gets "-2" (UniqueKeys).
    $html('<a href="#popups-same-name" class="same-1">Same 1</a> <a href="#popups-same-name-2" class="same-2">Same 2</a>'),
    $popup(['title' => 'Same name', 'trigger' => 'click'], [$headline('E2E-SAME-ONE')]),
    $popup(['title' => 'Same name', 'trigger' => 'click'], [$headline('E2E-SAME-TWO')]),
]));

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
$pages['v06'] = $upsert('popups-e2e-v06', 'Popups e2e 0.6', $page($v06(wp_timezone())));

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
$pages['external'] = $upsert('popups-e2e-external', 'Popups e2e external links', $page($external));
$pages['v07'] = $upsert('popups-e2e-v07', 'Popups e2e 0.7', $page($v07(wp_timezone())));
$pages['consent'] = $upsert('popups-e2e-consent', 'Popups e2e consent', $page($consent));

// The documented filter, as a site would add it. Delete the file after the run (see README).
$gate = WP_CONTENT_DIR . '/mu-plugins/popups-e2e-gate.php';
wp_mkdir_p(dirname($gate));
file_put_contents($gate, "<?php\n// Builder Popups e2e: hides the popup \"gated\" through the builder_popups_show filter.\nadd_filter('builder_popups_show', static fn(bool \$show, array \$popup): bool => \$popup['key'] === 'popups-gated' ? false : \$show, 10, 2);\n");

// Bottom bar on load, no backdrop, page stays usable.
$pages['bar'] = $upsert('popups-e2e-bar', 'Popups e2e Bar', $page([
    $host,
    $html('<button type="button" class="page-button">Page button</button>'),
    $popup(['title' => 'Cookie-free notice', 'layout' => 'bar-bottom', 'trigger' => 'load', 'frequency' => 'always'], [
        $headline('E2E-BAR-CONTENT'),
    ]),
]));

// Conversion: a button with data-popups-convert stops an "always" popup for good.
$pages['convert'] = $upsert('popups-e2e-convert', 'Popups e2e Convert', $page([
    $host,
    $popup(['title' => 'Convert offer', 'trigger' => 'load', 'frequency' => 'always'], [
        $headline('E2E-CONVERT-CONTENT'),
        $html('<button type="button" data-popups-convert data-popups-close class="convert">Yes please</button>'),
    ]),
]));

// Priority: three load popups asking at once. "High" (10) opens first although it comes second
// on the page, "Skipped" (5, skip if another opened) never opens, "Low" (0) opens after "High".
$pages['priority'] = $upsert('popups-e2e-priority', 'Popups e2e Priority', $page([
    $host,
    $popup(['title' => 'Low', 'trigger' => 'load', 'frequency' => 'always', 'popup_key' => 'prio-low'], [$headline('E2E-LOW')]),
    $popup(['title' => 'High', 'trigger' => 'load', 'frequency' => 'always', 'popup_key' => 'prio-high', 'priority' => 10], [$headline('E2E-HIGH')]),
    $popup(['title' => 'Skipped', 'trigger' => 'load', 'frequency' => 'always', 'popup_key' => 'prio-skip', 'priority' => 5, 'skip_if_shown' => true], [$headline('E2E-SKIPPED')]),
]));

// Content rules (0.2): a post (not a page) in its own category, so type and term rules have
// something to match. Click popups only: the check is which ones the server rendered.
$category = term_exists('popups-e2e-cat', 'category') ?: wp_insert_term('Popups e2e', 'category', ['slug' => 'popups-e2e-cat']);
$existingPost = get_page_by_path('popups-e2e-content', OBJECT, 'post');
$contentPost = wp_insert_post([
    'ID' => $existingPost->ID ?? 0,
    'post_type' => 'post',
    'post_name' => 'popups-e2e-content',
    'post_title' => 'Popups e2e Content rules',
    'post_status' => 'publish',
    'post_content' => wp_slash($page([$host, ...[
        $popup(['title' => 'CT type yes', 'trigger' => 'click', 'popup_key' => 'ct-type-yes', 'types_show' => 'post, product'], [$headline('CT')]),
        $popup(['title' => 'CT type no', 'trigger' => 'click', 'popup_key' => 'ct-type-no', 'types_show' => 'popups-e2e-none'], [$headline('CT')]),
        $popup(['title' => 'CT type hide', 'trigger' => 'click', 'popup_key' => 'ct-type-hide', 'types_hide' => 'post'], [$headline('CT')]),
        $popup(['title' => 'CT term yes', 'trigger' => 'click', 'popup_key' => 'ct-term-yes', 'terms_show' => 'other, popups-e2e-cat'], [$headline('CT')]),
        $popup(['title' => 'CT term hide', 'trigger' => 'click', 'popup_key' => 'ct-term-hide', 'terms_hide' => 'popups-e2e-cat'], [$headline('CT')]),
        // 0.5 pick list values name one term: the category, not a tag with the same slug / id.
        $popup(['title' => 'CT pick category', 'trigger' => 'click', 'popup_key' => 'ct-pick-cat', 'terms_show_list' => ['category:popups-e2e-cat']], [$headline('CT')]),
        $popup(['title' => 'CT pick tag', 'trigger' => 'click', 'popup_key' => 'ct-pick-tag', 'terms_show_list' => ['post_tag:popups-e2e-cat']], [$headline('CT')]),
        $popup(['title' => 'CT lang yes', 'trigger' => 'click', 'popup_key' => 'ct-lang-yes', 'languages' => 'en'], [$headline('CT')]),
        $popup(['title' => 'CT lang no', 'trigger' => 'click', 'popup_key' => 'ct-lang-no', 'languages' => 'pt, zz'], [$headline('CT')]),
    ]])),
    'post_category' => [(int) $category['term_id']],
], true);
if (is_wp_error($contentPost)) {
    fwrite(STDERR, $contentPost->get_error_message() . "\n");
    exit(1);
}
update_post_meta($contentPost, '_wp_page_template', 'default');
$pages['content'] = $contentPost;

// Two load popups: the second waits until the first closes; the nested popup is never rendered.
$pages['queue'] = $upsert('popups-e2e-queue', 'Popups e2e Queue', $page([
    $host,
    $popup(['title' => 'First', 'trigger' => 'load', 'frequency' => 'always', 'popup_key' => 'first'], [
        $headline('E2E-FIRST'),
        $popup(['title' => 'Nested', 'trigger' => 'load', 'frequency' => 'always', 'popup_key' => 'nested'], [
            $headline('E2E-NESTED'),
        ]),
    ]),
    $popup(['title' => 'Second', 'trigger' => 'load', 'frequency' => 'always', 'popup_key' => 'second'], [
        $headline('E2E-SECOND'),
    ]),
]));

// Page without popups: no assets may load.
$pages['none'] = $upsert('popups-e2e-none', 'Popups e2e None', $page([$host]));

// --- M3 triggers and layouts -------------------------------------------------------------------
$always = ['frequency' => 'always'];

$pages['exit'] = $upsert('popups-e2e-exit', 'Popups e2e Exit', $page([
    $host,
    $popup(['title' => 'Exit offer', 'trigger' => 'exit'] + $always, [$headline('E2E-EXIT')]),
]));

$pages['visible'] = $upsert('popups-e2e-visible', 'Popups e2e Visible', $page([
    $host,
    $html('<div style="height: 2500px">spacer</div><div id="offer-anchor">Anchor</div><div style="height: 600px"></div>'),
    $popup(['title' => 'Visible offer', 'trigger' => 'visible', 'selector' => '#offer-anchor'] + $always, [$headline('E2E-VISIBLE')]),
]));

$pages['idle'] = $upsert('popups-e2e-idle', 'Popups e2e Idle', $page([
    $host,
    $popup(['title' => 'Idle offer', 'trigger' => 'idle', 'idle' => 2] + $always, [$headline('E2E-IDLE')]),
]));

$pages['event'] = $upsert('popups-e2e-event', 'Popups e2e Event', $page([
    $host,
    $html('<form class="wpcf7-form"><button type="button">Send</button></form><form class="other-form"></form>'),
    $popup(['title' => 'Thanks', 'trigger' => 'event', 'event' => 'wpcf7mailsent', 'selector' => '.wpcf7-form'] + $always, [$headline('E2E-EVENT')]),
]));

$pages['scroll'] = $upsert('popups-e2e-scroll', 'Popups e2e Scroll', $page([
    $host,
    $html('<div style="height: 3000px">tall content</div>'),
    $popup(['title' => 'Scroll offer', 'trigger' => 'scroll', 'scroll' => 50] + $always, [$headline('E2E-SCROLL')]),
]));

// Form Bridge contract (forms/modules/bfforms/assets/js/bfforms.js): bfforms:sent bubbles from the
// <form data-bfforms-key>; the test dispatches it the same way.
$pages['bfforms'] = $upsert('popups-e2e-bfforms', 'Popups e2e Form Bridge', $page([
    $host,
    $html('<form class="el-form" data-bfforms-key="contact"><button type="submit">Send</button></form>'),
    $popup(['title' => 'Form thanks', 'trigger' => 'event', 'event' => 'bfforms:sent', 'selector' => '[data-bfforms-key]'] + $always, [$headline('E2E-BFFORMS')]),
]));

$pages['layouts'] = $upsert('popups-e2e-layouts', 'Popups e2e Layouts', $page([
    $host,
    $html('<button type="button" class="page-button">Page button</button> <a href="#popups-full" class="open-full">Full</a>'),
    $popup(['title' => 'Slide offer', 'layout' => 'slide-in-right', 'trigger' => 'load', 'popup_key' => 'slide'] + $always, [$headline('E2E-SLIDE')]),
    $popup(['title' => 'Full offer', 'layout' => 'fullscreen', 'trigger' => 'click', 'popup_key' => 'full'], [$headline('E2E-FULL')]),
]));

$pages['geo'] = $upsert('popups-e2e-geo', 'Popups e2e Geo', $page([
    $host,
    $popup(['title' => 'Geo BR', 'layout' => 'bar-bottom', 'trigger' => 'load', 'popup_key' => 'geo-br', 'countries_show' => 'BR, PT'] + $always, [$headline('E2E-GEO-BR')]),
    $popup(['title' => 'Geo not US', 'layout' => 'bar-top', 'trigger' => 'load', 'popup_key' => 'geo-not-us', 'countries_hide' => 'US'] + $always, [$headline('E2E-GEO-NOT-US')]),
    $popup(['title' => 'Geo PT', 'layout' => 'slide-in-right', 'trigger' => 'load', 'popup_key' => 'geo-pt', 'countries_show' => 'PT'] + $always, [$headline('E2E-GEO-PT')]),
]));

$pages['analytics'] = $upsert('popups-e2e-analytics', 'Popups e2e Analytics', $page([
    $host,
    $popup(['title' => 'Tracked', 'trigger' => 'load', 'popup_key' => 'tracked', 'analytics' => true] + $always, [
        $headline('E2E-TRACKED'),
        $html('<button type="button" data-popups-convert data-popups-close class="convert">Yes</button>'),
    ]),
    $popup(['title' => 'Untracked', 'layout' => 'bar-bottom', 'trigger' => 'load', 'popup_key' => 'untracked'] + $always, [$headline('E2E-UNTRACKED')]),
]));

$pages['audience'] = $upsert('popups-e2e-audience', 'Popups e2e Audience', $page([
    $host,
    $popup(['title' => 'Guests only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'guests', 'audience' => 'guests'], [$headline('E2E-GUESTS')]),
    $popup(['title' => 'Members only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'members', 'audience' => 'members'], [$headline('E2E-MEMBERS')]),
    // Roles: WordPress role slugs or Joomla group titles; the sandbox admin is administrator / Super Users.
    $popup(['title' => 'Admins only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'admins', 'audience' => 'members', 'roles' => 'administrator, Super Users'], [$headline('E2E-ADMINS')]),
    $popup(['title' => 'Customers only', 'layout' => 'bar-bottom', 'trigger' => 'click', 'popup_key' => 'customers', 'audience' => 'members', 'roles' => 'customer'], [$headline('E2E-CUSTOMERS')]),
]));

// --- 0.3 (same scenarios as joomla-fixtures.php) ------------------------------------------------
$scenarios03 = [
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
];
foreach ($scenarios03 as $slug => $elements) {
    $pages[$slug] = $upsert("popups-e2e-{$slug}", "Popups e2e {$slug}", $page($elements));
}

// --- Site-wide popups (M2). Every popup is limited to /popups-e2e-site-* so the shared sandbox's
// other pages never see them.
$pages['siteA'] = $upsert('popups-e2e-site-a', 'Popups e2e Site A', $page([$host]));
$pages['siteB'] = $upsert('popups-e2e-site-b', 'Popups e2e Site B', $page([$host]));

$site = (new Popups\WordPress\SitePage())->ensure();
$only = static fn(string $slug): array => ['show_on' => "/{$slug}*", 'trigger' => 'load', 'frequency' => 'always'];

// Stored the way YOOtheme's WordPress builder saves a page: rendered HTML, `<!--more-->`, then the
// layout comment (PageController). A layout comment alone hid a bug fixed in 0.4.1.
wp_update_post([
    'ID' => $site->ID,
    'post_content' => wp_slash("<h2>Rendered by the builder</h2>\n\n<!--more-->\n" . $page([
        $headline('Ignored: not a popup'),
        $popup(['title' => 'Site promo', 'popup_key' => 'site-a'] + $only('popups-e2e-site-a'), [$headline('E2E-SITE-A')]),
        $popup(['title' => 'Site mobile only', 'popup_key' => 'site-mobile', 'device_desktop' => false, 'device_tablet' => false] + $only('popups-e2e-site-b'), [$headline('E2E-SITE-MOBILE')]),
        $popup(['title' => 'Site expired', 'popup_key' => 'site-expired', 'end' => '2020-01-01 00:00'] + $only('popups-e2e-site-b'), [$headline('E2E-SITE-EXPIRED')]),
        $popup(['title' => 'Site future', 'popup_key' => 'site-future', 'start' => '2099-01-01 00:00'] + $only('popups-e2e-site-b'), [$headline('E2E-SITE-FUTURE')]),
        $popup(['title' => 'Site hidden', 'popup_key' => 'site-hidden', 'hide_on' => '/popups-e2e-site-b*'] + $only('popups-e2e-site-'), [$headline('E2E-SITE-HIDDEN')]),
        // Content rules evaluated for the page being viewed, not for the Site-wide page.
        $popup(['title' => 'Site type', 'trigger' => 'click', 'popup_key' => 'site-type', 'types_show' => 'page'] + $only('popups-e2e-site-a'), [$headline('E2E-SITE-TYPE')]),
        $popup(['title' => 'Site type no', 'trigger' => 'click', 'popup_key' => 'site-type-no', 'types_show' => 'post'] + $only('popups-e2e-site-a'), [$headline('E2E-SITE-TYPE-NO')]),
    ])),
]);

// Optional, Form Bridge end to end (tests/e2e/run.sh form-bridge): copies the real bridged form
// from the Forms plugin's own test page (`bridge-test`, a CF7 binding signed by the Forms plugin)
// next to a popup opened by its `bfforms:sent` event. Skipped when that page is not there.
$bridge = get_page_by_path('bridge-test', OBJECT, 'page');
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
$bridgeForm = $bridge && preg_match('/<!--\s*(\{.*\})\s*-->/s', $bridge->post_content, $m) ? $findForm(json_decode($m[1], true)) : null;

if ($bridgeForm === null && ($stale = get_page_by_path('popups-e2e-form-bridge', OBJECT, 'page'))) {
    // Source gone: do not leave a stale copy behind.
    wp_delete_post($stale->ID, true);
}
if ($bridgeForm !== null) {
    $pages['formBridge'] = $upsert('popups-e2e-form-bridge', 'Popups e2e Form Bridge (real)', $page([
        $host,
        $bridgeForm,
        $popup(['title' => 'Form sent', 'trigger' => 'event', 'event' => 'bfforms:sent', 'selector' => '[data-bfforms-key]'] + $always, [$headline('E2E-FORM-SENT')]),
    ]));
}

echo wp_json_encode(array_map(static fn(int $id): string => (string) get_permalink($id), $pages)) . "\n";
