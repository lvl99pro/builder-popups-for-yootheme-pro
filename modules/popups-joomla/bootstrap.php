<?php

declare(strict_types=1);

namespace Popups\Joomla;

use YOOtheme\Builder;
use YOOtheme\Builder\BuilderConfig;
use YOOtheme\Config;

// Only on Joomla: the WordPress package never ships this module, but guard anyway.
if (!class_exists(\Joomla\CMS\Factory::class)) {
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
        // Before the head is compiled, so the popup assets still reach it.
        'onBeforeRender' => [RenderSitePopups::class => '@render'],
        'onAfterRender' => [RenderSitePopups::class => '@inject'],
        // onAjaxPopups (the admin page, served by com_ajax) is subscribed by the plugin class
        // itself (build/joomla/popups.php): Joomla 6.2's com_ajax checks guest requests against
        // [object, method] listeners and fails on the closures this map would register.
    ],

    'services' => [
        SiteArticle::class => fn(): SiteArticle => new SiteArticle(),
        AdminPage::class => fn(SiteArticle $article): AdminPage => new AdminPage($article),
        RenderSitePopups::class => fn(SiteArticle $article, Builder $builder, Config $config): RenderSitePopups => new RenderSitePopups($article, $builder, $config),
    ],
];
