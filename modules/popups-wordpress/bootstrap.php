<?php

declare(strict_types=1);

namespace Popups\WordPress;

use YOOtheme\Builder;
use YOOtheme\Builder\BuilderConfig;
use YOOtheme\Config;

// Only on WordPress: the Joomla package never ships this module, but guard anyway.
if (!function_exists('add_action')) {
    return [];
}

return [
    // Live pick lists (field type `popups-picker`); YOOtheme's guard: edit rights + CSRF header.
    'routes' => [
        ['get', '/popups/options', [BuilderOptions::class, 'search']],
    ],

    'events' => [
        // Choices for the Popup element's pick lists, only built for the customizer.
        BuilderConfig::class => [BuilderOptions::class => 'handle'],
    ],

    'actions' => [
        'admin_menu' => [AdminPage::class => '@register'],
        'wp_footer' => [RenderSitePopups::class => [['@handle', 5]]],
    ],

    'services' => [
        SitePage::class => fn(): SitePage => new SitePage(),
        AdminPage::class => fn(SitePage $page): AdminPage => new AdminPage($page),
        RenderSitePopups::class => fn(SitePage $page, Builder $builder, Config $config): RenderSitePopups => new RenderSitePopups($page, $builder, $config),
    ],
];
