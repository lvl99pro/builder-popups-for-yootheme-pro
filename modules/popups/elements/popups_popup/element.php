<?php

declare(strict_types=1);

namespace YOOtheme;

use Popups\Assets;
use Popups\Nesting;
use Popups\Page;
use Popups\PopupSettings;
use Popups\SiteTimezone;
use Popups\UrlRules;
use Popups\Visitor;

// Joomla menu item pickers: multi-selects fed by the customizer's own menu data (the same helpers
// YOOtheme's Menu element uses), every menu's items as "Menu › Item". Joomla only: the helpers do
// not exist on WordPress, so the fields are left out there.
$isJoomla = class_exists(\Joomla\CMS\Factory::class);
$menuItems = [
    'type' => 'select',
    'default' => [],
    'options' => [[
        'evaluate' => "yootheme.customizer.menu.menusSelect().flatMap((menu) => yootheme.customizer.menu.itemsSelect(menu.value).map((item) => ({ value: item.value, text: menu.text + ' › ' + item.text })))",
    ]],
    'attrs' => ['multiple' => true, 'class' => 'uk-height-small'],
];

// Pick lists (0.5): field type `popups-picker` (assets/picker.js), a searchable multi-select that
// asks the CMS adapter (route popups/options, BuilderOptions) while the editor types. The value is a
// list of strings; the text fields of older versions keep working and stay visible only while they
// hold something.
$pick = static fn(string $list): array => [
    'type' => 'popups-picker',
    'source' => $list,
    'default' => [],
];
// Advanced targeting (0.5): hidden behind a checkbox, but a rule that holds something always stays
// visible, so a filter in use is never out of sight.
$advanced = static fn(string $field, bool $list = false): array => [
    'show' => $list ? "advanced_targeting || ({$field} && {$field}.length)" : "advanced_targeting || {$field}",
];
$typed = static fn(string $field): array => [
    'description' => 'Typed in an older version, still applied together with the list above. Clear it to use only the list.',
    // YOOtheme's `show` expressions see the props by name: an empty value hides the field.
    'show' => $field,
];

// Same container flags as the core Sublayout element (`fragment`): the popup's content is a
// nested builder layout (rows, columns, any element).
return [
    'name' => Nesting::TYPE,
    'title' => 'Popup',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'container' => true,
    'fragment' => true,
    'width' => 500,
    'defaults' => [
        'layout' => 'modal',
        'width' => 'default',
        'close_button' => true,
        'backdrop_close' => true,
        'trigger' => 'delay',
        'delay' => 3,
        'scroll' => 50,
        'frequency' => 'session',
        'days' => 7,
        'idle' => 30,
        'device_desktop' => true,
        'device_tablet' => true,
        'device_mobile' => true,
        'audience' => 'everyone',
        'analytics' => false,
        'priority' => 0,
        'skip_if_shown' => false,
        'mobile_safe' => false,
        'ab_weight' => 1,
    ],
    'placeholder' => [],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
        'content' => __DIR__ . '/templates/content.php',
    ],
    'transforms' => [
        // Builder nodes are decoded JSON, i.e. stdClass.
        'render' => function (\stdClass $node, array $params): ?bool {
            $isCustomizer = (bool) app(Config::class)->get('app.isCustomizer');
            $node->props = PopupSettings::withName((array) $node->props, $node->name ?? null);

            // A popup inside a popup is never rendered on the site; the customizer shows a warning
            // card instead so the author can move or delete it.
            if (Nesting::insidePopup($params['path'] ?? [])) {
                if (!$isCustomizer) {
                    return false;
                }
                $node->props['popups_nested'] = true;
            }

            // URL rules and past end dates are decided here (cache-safe); devices and start date in
            // the browser. The customizer always shows the popup so it can be edited.
            if (!$isCustomizer) {
                $path = UrlRules::pathFromRequestUri((string) ($_SERVER['REQUEST_URI'] ?? '/'));

                if (!PopupSettings::fromProps($node->props, SiteTimezone::get())->renderableAt($path, time(), Visitor::isLoggedIn(), Visitor::roles(), Visitor::menuItem(), Page::current())) {
                    return false;
                }
            }

            // Also in the customizer: its "Preview" button opens the real dialog.
            Assets::register(app(Metadata::class), Path::get('../../assets', __DIR__));

            return null;
        },
    ],
    'fields' => [
        'content' => ['type' => 'builder-fragment'],
        // Stored as the builder node's `name` (like YOOtheme's own "Name" field), so the builder
        // tree shows it instead of "Popup".
        'name' => [
            'label' => 'Popup name',
            'attrs' => ['placeholder' => 'Newsletter offer'],
            'description' => 'Shown in the builder, announced by screen readers when the popup opens, and the base of its link (Advanced tab). Required.',
        ],
        // Before 0.5 the name was typed here; it still wins while it holds text.
        'title' => [
            'label' => 'Accessible name (older version)',
            'description' => 'Typed in an older version and still used instead of the popup name. Clear it to use the popup name.',
            'show' => 'title',
        ],
        'layout' => [
            'label' => 'Layout',
            'type' => 'select',
            'options' => [
                'Modal' => 'modal',
                'Fullscreen' => 'fullscreen',
                'Bar (bottom)' => 'bar-bottom',
                'Bar (top)' => 'bar-top',
                'Slide-in (bottom right)' => 'slide-in-right',
                'Slide-in (bottom left)' => 'slide-in-left',
            ],
        ],
        'width' => [
            'label' => 'Width',
            'type' => 'select',
            'options' => [
                'Small' => 'small',
                'Default' => 'default',
                'Large' => 'large',
                'Expand' => 'expand',
            ],
            'enable' => "layout == 'modal'",
        ],
        'close_button' => [
            'type' => 'checkbox',
            'text' => 'Show the close button',
            'description' => 'The Esc key always closes the popup.',
        ],
        'backdrop_close' => [
            'type' => 'checkbox',
            'text' => 'Close when clicking outside the popup',
            'enable' => "layout == 'modal'",
        ],
        // Stored as `trigger`; "click" with an empty selector is the link/button-only popup.
        'trigger' => [
            'label' => 'Opens',
            'type' => 'select',
            'options' => [
                'When someone clicks a link or button' => 'click',
                'By itself: when the page loads' => 'load',
                'By itself: after a delay' => 'delay',
                'By itself: after scrolling' => 'scroll',
                'By itself: when the visitor is about to leave' => 'exit',
                'By itself: when an element becomes visible' => 'visible',
                'By itself: after inactivity' => 'idle',
                'By itself: after a page event (e.g. a form was sent)' => 'event',
            ],
        ],
        // Help for the chosen option only (field type popups-help, assets/picker.js).
        'help_click' => [
            'type' => 'popups-help',
            'description' => 'Never opens by itself. A visitor opens it by clicking a link to its key (Advanced tab, "Popup key"): a button, an image or a menu item. Optional: a selector for more elements that open it.',
            'show' => "trigger == 'click'",
        ],
        'help_exit' => [
            'type' => 'popups-help',
            'description' => 'The pointer leaves through the top of the window; on touch devices, a fast scroll back up after reading part of the page.',
            'show' => "trigger == 'exit'",
        ],
        'help_visible' => [
            'type' => 'popups-help',
            'description' => 'Opens when the element matching the selector below scrolls into view.',
            'show' => "trigger == 'visible'",
        ],
        'help_event' => [
            'type' => 'popups-help',
            'description' => 'Opens when the page sends the event below, e.g. a form plugin after a form was sent. Optional selector: only events from inside matching elements.',
            'show' => "trigger == 'event'",
        ],
        'delay' => [
            'label' => 'Delay (seconds)',
            'type' => 'number',
            'show' => "trigger == 'delay'",
        ],
        'scroll' => [
            'label' => 'Scroll depth (%)',
            'type' => 'number',
            'show' => "trigger == 'scroll'",
        ],
        'event' => [
            'label' => 'Event name',
            'description' => 'DOM event name, e.g. <code>wpcf7mailsent</code> (Contact Form 7 sent). Letters, digits and <code>. : _ -</code> only.',
            'show' => "trigger == 'event'",
        ],
        'selector' => [
            'label' => 'Selector',
            'attrs' => ['placeholder' => '.open-offer'],
            'description' => 'CSS selector, e.g. <code>.open-offer</code>.',
            'show' => "trigger == 'click' || trigger == 'visible' || trigger == 'event'",
        ],
        'idle' => [
            'label' => 'Inactivity (seconds)',
            'type' => 'number',
            'show' => "trigger == 'idle'",
        ],
        'frequency' => [
            'label' => 'Frequency',
            'type' => 'select',
            'options' => [
                'Every page view' => 'always',
                'Once per session' => 'session',
                'Once every N days' => 'days',
            ],
            'description' => 'Without consent for functional storage, "N days" falls back to once per session. A button with <code>data-popups-convert</code> inside the popup stops it for good.',
            'show' => "trigger != 'click'",
        ],
        'days' => [
            'label' => 'Days',
            'type' => 'number',
            'show' => "trigger != 'click' && frequency == 'days'",
        ],
        'priority' => [
            'label' => 'Priority',
            'type' => 'number',
            'description' => 'When several modal popups want to open on the same page, the highest priority opens first; the others wait their turn. Equal priorities keep their order.',
            'enable' => "layout == 'modal' || layout == 'fullscreen'",
        ],
        'skip_if_shown' => [
            'type' => 'checkbox',
            'text' => 'Skip if another modal popup already opened on this page',
            'description' => 'Tick it on every popup to show at most one modal popup per page view. Popups opened by a click always open.',
            'enable' => "layout == 'modal' || layout == 'fullscreen'",
        ],
        'mobile_safe' => [
            'type' => 'checkbox',
            'text' => 'Google-safe on phones',
            'description' => 'On phones, a popup that opens by itself shows as a bar at the bottom instead of covering the page. Google may rank pages lower when a popup covers the content right after the visitor arrives. Opened by a click or a link, the popup keeps its layout.',
            'enable' => "layout == 'modal' || layout == 'fullscreen'",
        ],
        'rules_help' => [
            'type' => 'popups-help',
            'description' => $isJoomla
                ? 'The popup shows only where every rule you set allows it. Inside one rule, one match is enough, and "Hide" always wins over "Show".'
                : 'The popup shows only where every rule you set allows it. Inside one rule, one match is enough, and "Hide" always wins over "Show". Exception: for "Show on pages" and "Show on URLs", either one is enough.',
        ],
        'advanced_targeting' => [
            'type' => 'checkbox',
            'text' => 'Show advanced targeting',
            'description' => 'Content types, categories and tags, traffic sources and countries. A rule that is set always stays visible.',
        ],
        ...(!$isJoomla ? [
            'pages_show' => [
                'label' => 'Show on pages',
                'description' => 'Optional. Only on these pages. Together with "Show on URLs", either one is enough.',
            ] + $pick('pages'),
            'pages_hide' => [
                'label' => 'Hide on pages',
                'description' => 'Optional. Wins over every "Show" rule.',
            ] + $pick('pages'),
        ] : []),
        'show_on' => [
            'label' => 'Show on URLs',
            'type' => 'textarea',
            'attrs' => ['rows' => 4, 'placeholder' => "/blog/*\n/pricing"],
            'description' => 'One path per line, <code>*</code> matches anything (e.g. a whole section like <code>/blog/*</code>). Empty = every page where this popup is placed (on the Site-wide popups page: the whole site).',
        ],
        'hide_on' => [
            'label' => 'Hide on URLs',
            'type' => 'textarea',
            'attrs' => ['rows' => 3, 'placeholder' => '/checkout*'],
            'description' => 'Wins over "Show on".',
        ],
        'device_desktop' => [
            'label' => 'Devices',
            'type' => 'checkbox',
            'text' => 'Desktop (960px and wider)',
            'show' => "trigger != 'click'",
        ],
        'device_tablet' => [
            'type' => 'checkbox',
            'text' => 'Tablet (640–959px)',
            'show' => "trigger != 'click'",
        ],
        'device_mobile' => [
            'type' => 'checkbox',
            'text' => 'Mobile (below 640px)',
            'description' => 'Where it opens by itself. A click on a link or button opens it on any device.',
            'show' => "trigger != 'click'",
        ],
        'start' => [
            'label' => 'Start date',
            'type' => 'datetime',
            'description' => 'Optional. The popup opens only from this date on.',
        ],
        'end' => [
            'label' => 'End date',
            'type' => 'datetime',
            'description' => 'Optional. The popup stops opening after this date.',
        ],
        ...($isJoomla ? [
            'menu_show' => [
                'label' => 'Show on menu items',
                'description' => 'Optional. Only on pages of these menu items. Ctrl/Cmd-click to pick several.',
            ] + $menuItems,
            'menu_hide' => [
                'label' => 'Hide on menu items',
                'description' => 'Optional. Wins over "Show on menu items".',
            ] + $menuItems,
        ] : []),
        'types_show_list' => $advanced('types_show_list', true) + [
            'label' => 'Show on content types',
            'description' => $isJoomla
                ? 'Optional. Articles, category pages, featured articles or the pages of another component.'
                : 'Optional. On the single pages of these content types.',
        ] + $pick('types'),
        'types_show' => ['label' => 'Show on content types (typed)'] + $typed('types_show'),
        'types_hide_list' => $advanced('types_hide_list', true) + [
            'label' => 'Hide on content types',
            'description' => 'Optional. Wins over "Show on content types".',
        ] + $pick('types'),
        'types_hide' => ['label' => 'Hide on content types (typed)'] + $typed('types_hide'),
        'terms_show_list' => $advanced('terms_show_list', true) + [
            'label' => 'Show for categories and tags',
            'description' => $isJoomla
                ? 'Optional. Articles in these categories or with these tags, and the category pages themselves.'
                : 'Optional. Posts in these categories or with these tags (any taxonomy), and their archive pages.',
        ] + $pick('terms'),
        'terms_show' => ['label' => 'Show for categories and tags (typed)'] + $typed('terms_show'),
        'terms_hide_list' => $advanced('terms_hide_list', true) + [
            'label' => 'Hide for categories and tags',
            'description' => 'Optional. Wins over "Show for categories and tags".',
        ] + $pick('terms'),
        'terms_hide' => ['label' => 'Hide for categories and tags (typed)'] + $typed('terms_hide'),
        'languages_list' => [
            'label' => 'Languages',
            'description' => $isJoomla
                ? 'Optional. Show only in these site languages.'
                : 'Optional. Show only in these languages (Polylang, WPML or the site language).',
        ] + $pick('languages'),
        'languages' => ['label' => 'Languages (typed)'] + $typed('languages'),
        'sources_show' => $advanced('sources_show') + [
            'label' => 'Show for traffic sources',
            'type' => 'textarea',
            'attrs' => ['rows' => 3, 'placeholder' => "utm_source=newsletter\nutm_campaign=black-friday*\nreferrer=google.com"],
            'description' => 'Optional. One rule per line: a campaign parameter (<code>utm_source</code>, <code>utm_medium</code>, <code>utm_campaign</code>, <code>gclid</code>…) or <code>referrer</code> (the site the visitor came from, subdomains included), <code>=</code>, a value; <code>*</code> matches anything. Remembered while the visitor browses the site. Decided in the browser: safe with page caches.',
        ],
        'sources_hide' => $advanced('sources_hide') + [
            'label' => 'Hide for traffic sources',
            'type' => 'textarea',
            'attrs' => ['rows' => 2, 'placeholder' => 'utm_medium=cpc'],
            'description' => 'Optional. Wins over "Show for traffic sources".',
        ],
        'audience' => [
            'label' => 'Visitors',
            'type' => 'select',
            'options' => [
                'Everyone' => 'everyone',
                'Only visitors who are not logged in' => 'guests',
                'Only logged-in users' => 'members',
            ],
            'description' => 'Decided on the server. Safe with page caches: they never serve cached pages to logged-in users.',
        ],
        'roles_list' => [
            'label' => $isJoomla
                ? 'User groups'
                : 'Roles',
            'description' => 'Optional, with "Only logged-in users". Empty = any logged-in user.',
            'enable' => "audience == 'members'",
        ] + $pick('roles'),
        'roles' => [
            'label' => $isJoomla
                ? 'User groups (typed)'
                : 'Roles (typed)',
            'enable' => "audience == 'members'",
        ] + $typed('roles'),
        'countries_show' => $advanced('countries_show') + [
            'label' => 'Show in countries',
            'attrs' => ['placeholder' => 'BR, PT'],
            'description' => 'Optional. Two-letter country codes. Needs the visitor\'s country: Cloudflare (<code>/cdn-cgi/trace</code>) or a <code>&lt;meta name="popups-country"&gt;</code> added by an edge worker. When the country is unknown, the popup does not open.',
        ],
        'countries_hide' => $advanced('countries_hide') + [
            'label' => 'Hide in countries',
            'attrs' => ['placeholder' => 'US'],
            'description' => 'Optional. Wins over "Show in countries". Ignored when the country is unknown.',
        ],
        'analytics' => [
            'label' => 'Analytics',
            'type' => 'checkbox',
            'text' => 'Report open, close and convert to the site\'s analytics',
            'description' => 'Sends events to the tool the site already loads (Google Tag Manager / gtag, Matomo, Plausible, Umami). Nothing is loaded or sent elsewhere. With YOOtheme\'s consent banner, only after the visitor accepts statistics.',
        ],
        'ab_test' => [
            'label' => 'A/B test',
            'attrs' => ['placeholder' => 'newsletter-offer'],
            'description' => 'Optional. Popups with the same test name are variations: each visitor gets one of them and keeps it. Their analytics events carry the test name; compare the variations by their popup key. Links to <code>#key</code> always open the named popup.',
        ],
        'ab_weight' => [
            'label' => 'Share',
            'type' => 'number',
            'description' => 'Weight of this variation against the others of the test, 1–100. Equal weights split visitors evenly.',
            'enable' => "ab_test",
        ],
        'popup_key' => [
            'label' => 'Popup key',
            'description' => 'Optional. Names the popup for links and for its frequency counters; empty uses the popup\'s name. The popup\'s card in the preview shows the resulting link with a "Copy link" button. Any link to <code>#key</code> opens the popup: a button, an image or a menu item; <code>/page#key</code> opens it on that page. Change it to show the popup again to visitors who already saw it.',
        ],
        'status' => '${builder.status}',
        'id' => '${builder.id}',
        'class' => '${builder.cls}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                [
                    'title' => 'Content',
                    'fields' => ['name', 'content', 'title'],
                ],
                [
                    'title' => 'Settings',
                    'fields' => [
                        'layout',
                        'width',
                        'close_button',
                        'backdrop_close',
                        'trigger',
                        'help_click',
                        'help_exit',
                        'help_visible',
                        'help_event',
                        'delay',
                        'scroll',
                        'event',
                        'selector',
                        'idle',
                        'device_desktop',
                        'device_tablet',
                        'device_mobile',
                        'frequency',
                        'days',
                        'priority',
                        'skip_if_shown',
                        'mobile_safe',
                    ],
                ],
                [
                    'title' => 'Rules',
                    'fields' => ['rules_help', ...($isJoomla ? ['menu_show', 'menu_hide'] : ['pages_show', 'pages_hide']), 'show_on', 'hide_on', 'languages_list', 'languages', 'audience', 'roles_list', 'roles', 'start', 'end', 'advanced_targeting', 'types_show_list', 'types_show', 'types_hide_list', 'types_hide', 'terms_show_list', 'terms_show', 'terms_hide_list', 'terms_hide', 'sources_show', 'sources_hide', 'countries_show', 'countries_hide'],
                ],
                [
                    'title' => 'Advanced',
                    'fields' => ['popup_key', 'analytics', 'ab_test', 'ab_weight', 'status', 'id', 'class'],
                ],
            ],
        ],
    ],
];
