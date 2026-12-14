<?php

declare(strict_types=1);

namespace Popups\Joomla;

use YOOtheme\Builder;
use YOOtheme\Config;

// Only on Joomla: the WordPress package never ships this module, but guard anyway.
if (!class_exists(\Joomla\CMS\Factory::class)) {
    return [];
}

// Developers: a plugin listening to onBuilderPopupsShow gets the arguments "show" (bool) and
// "popup" (['key', 'name', 'layout', 'trigger']); $event->setArgument('show', false) hides it.
\Popups\Gate::use(static function (bool $show, array $popup): bool {
    $event = new \Joomla\Event\Event('onBuilderPopupsShow', ['show' => $show, 'popup' => $popup]);
    \Joomla\CMS\Factory::getApplication()->getDispatcher()->dispatch('onBuilderPopupsShow', $event);

    return (bool) $event->getArgument('show', $show);
});

// Site translations that survive updates: media/popups/languages/<locale>.json.
if (\defined('JPATH_ROOT')) {
    \Popups\I18n::addDirectory(\constant('JPATH_ROOT') . '/media/popups/languages');
}

return [
    // Live pick lists of the Popup element (field type `popups-picker`); YOOtheme's guard: edit rights (+ CSRF on POST).
    'routes' => [
        ['get', '/popups/options', [BuilderOptions::class, 'search']],
        // Names of the picks, in batches: too many for a URL (HTTP 414 from ~600 picks).
        ['post', '/popups/options', [BuilderOptions::class, 'search']],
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
        \Popups\SiteContent::class => fn(SiteArticle $article): \Popups\SiteContent => new JoomlaSiteContent($article),
        AdminPage::class => fn(SiteArticle $article): AdminPage => new AdminPage($article),
        RenderSitePopups::class => fn(SiteArticle $article, Builder $builder, Config $config): RenderSitePopups => new RenderSitePopups($article, $builder, $config),
    ],
];
