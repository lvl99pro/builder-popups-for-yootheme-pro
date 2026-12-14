<?php

declare(strict_types=1);

namespace Popups\WordPress;

use YOOtheme\Builder;
use YOOtheme\Config;

// Only on WordPress: the Joomla package never ships this module, but guard anyway.
if (!function_exists('add_action')) {
    return [];
}

// Developers: add_filter('builder_popups_show', fn(bool $show, array $popup): bool => …, 10, 2).
// $popup = ['key' => 'popups-…', 'name' => …, 'layout' => …, 'trigger' => …].
\Popups\Gate::use(static fn(bool $show, array $popup): bool => (bool) apply_filters('builder_popups_show', $show, $popup));

// Site translations that survive updates: wp-content/languages/popups/<locale>.json.
if (\defined('WP_LANG_DIR')) {
    \Popups\I18n::addDirectory(\constant('WP_LANG_DIR') . '/popups');
}

return [
    // Live pick lists of the Popup element (field type `popups-picker`); YOOtheme's guard: edit rights (+ CSRF on POST).
    'routes' => [
        ['get', '/popups/options', [BuilderOptions::class, 'search']],
        // Names of the picks, in batches: too many for a URL (HTTP 414 from ~600 picks).
        ['post', '/popups/options', [BuilderOptions::class, 'search']],
    ],

    'actions' => [
        'admin_menu' => [AdminPage::class => '@register'],
        'admin_notices' => [AdminPage::class => '@activationNotice'],
        'wp_footer' => [RenderSitePopups::class => [['@handle', 5]]],
    ],

    'filters' => [
        'plugin_action_links' => [AdminPage::class => [['@actionLinks', 10, 2]]],
    ],

    'services' => [
        SitePage::class => fn(): SitePage => new SitePage(),
        \Popups\SiteContent::class => fn(SitePage $page): \Popups\SiteContent => new WordPressSiteContent($page),
        AdminPage::class => fn(SitePage $page): AdminPage => new AdminPage($page),
        RenderSitePopups::class => fn(SitePage $page, Builder $builder, Config $config): RenderSitePopups => new RenderSitePopups($page, $builder, $config),
    ],
];
