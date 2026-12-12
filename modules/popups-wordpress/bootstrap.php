<?php

declare(strict_types=1);

namespace Popups\WordPress;

use YOOtheme\Builder;
use YOOtheme\Config;

// Only on WordPress: the Joomla package never ships this module, but guard anyway.
if (!function_exists('add_action')) {
    return [];
}

return [
    // Live pick lists of the Popup element (field type `popups-picker`); YOOtheme's guard: edit rights.
    'routes' => [
        ['get', '/popups/options', [BuilderOptions::class, 'search']],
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
