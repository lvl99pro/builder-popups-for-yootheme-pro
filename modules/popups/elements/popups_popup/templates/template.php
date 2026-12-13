<?php

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var array<int, object>   $children
 * @var YOOtheme\Builder     $builder
 * @var YOOtheme\View        $this
 */

use Popups\I18n;
use Popups\Json;
use Popups\PopupSettings;
use Popups\Page;
use Popups\SiteContent;
use Popups\SiteTimezone;
use Popups\SiteWideNotice;
use Popups\UniqueKeys;
use Popups\UrlRules;
use Popups\Visitor;

use function YOOtheme\app;

$settings = PopupSettings::fromProps($props, SiteTimezone::get());
$content = $builder->render($children);
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$isCustomizer = (bool) app(YOOtheme\Config::class)->get('app.isCustomizer');
// uk-background-default: the theme's own background, so dark styles keep their text readable.
$classes = ['popups-dialog', "popups-dialog--{$settings->layout}", 'uk-background-default'];

if ($settings->layout === 'modal') {
    $classes[] = "popups-dialog--{$settings->width}";
}

$close = $settings->closeButton
    ? sprintf('<button type="button" class="popups-dialog__close" uk-close data-popups-close aria-label="%s"></button>', $escape(I18n::t('Close')))
    : '';

// Customizer: a unique key per render and no automatic trigger, so the preview never opens by
// itself and two popups with the same settings never share a dialog. Site: a second popup with a
// key already used on the page gets "-2" (UniqueKeys), or the runtime would never open it; the
// customizer renders elements one by one, so there the card warns instead (markDuplicateLinks).
static $previews = 0;
$key = $isCustomizer
    ? $settings->key . '-preview-' . ++$previews
    : UniqueKeys::assign($settings->key, hash('sha256', json_encode($props, JSON_PARTIAL_OUTPUT_ON_ERROR) . $content));
$config = $isCustomizer
    ? ['key' => $key, 'trigger' => 'click', 'selector' => '', 'frequency' => 'always', 'preview' => true] + $settings->toConfig()
    : ['key' => $key] + $settings->toConfig();

// External link warning: the default button texts, in the visitor's language (%host% = the site
// the link goes to, filled in by the browser).
if ($config['external'] !== null) {
    $config['external']['continue'] = $config['external']['continue'] !== '' ? $config['external']['continue'] : I18n::t('Continue to %host%');
    $config['external']['stay'] = $config['external']['stay'] !== '' ? $config['external']['stay'] : I18n::t('Stay on this site');
}

$dialog = $this->el('dialog', [
    'class' => $classes,
    'aria-label' => $settings->label,
    'tabindex' => '-1',
    'data-popups-dialog' => $key,
]);

// <template> keeps the content inert until the popup opens: no image or iframe downloads, no
// scripts running, nothing indexed as page content. In the customizer the builder's own
// attributes (data-id, used to select elements) stay on the inline card only.
$popup = sprintf('<template data-popups="%s">', $escape($key))
    . $dialog($props, $isCustomizer ? [] : $attrs, $close . '<div class="popups-dialog__body">' . $content . '</div>')
    . '</template>'
    . sprintf('<script type="application/json" data-popups-config>%s</script>', Json::forScript($config));

if (!$isCustomizer) {
    echo $popup;

    return;
}

// Customizer: show the popup inline so its layout can be edited like any other content.
$meta = '<div class="uk-flex uk-flex-between uk-flex-middle uk-margin-small-bottom">'
    . '<div class="uk-text-meta">' . $escape(I18n::t('Popup: %label%', ['%label%' => $settings->label])) . '</div>'
    . sprintf('<button type="button" class="uk-button uk-button-default uk-button-small" data-popups-open="%s">%s</button>', $escape($key), $escape(I18n::t('Preview')))
    . '</div>'
    // The real key (the preview uses its own): paste it in any link field to open the popup.
    // The runtime warns on a card whose link another card on the page already uses (two popups
    // with the same name and no key would share one link and one frequency counter); the
    // customizer renders elements one by one, so only the browser sees them all.
    // "Copy link": handled by popups.js (copyLink) in the customizer frame only.
    . '<div class="uk-text-meta uk-margin-small-bottom popups-preview__row">' . $escape(I18n::t('Link to open it:')) . ' '
    . sprintf(
        '<code class="popups-preview__link" data-popups-duplicate="%s" style="user-select: all; text-transform: none; letter-spacing: normal">#%s</code>',
        $escape(I18n::t('Another popup on this page has the same link. On the site this one gets a numbered link (#key-2), shown only there: give it a different name or popup key to choose its link.')),
        $escape($settings->key),
    )
    . sprintf(
        ' <button type="button" class="uk-button uk-button-link uk-margin-small-left" data-popups-copy data-popups-copied="%s">%s</button>',
        $escape(I18n::t('Copied')),
        $escape(I18n::t('Copy link')),
    )
    . '</div>';

// Start/End dates are stored as timestamps and read in the site's time zone: show which one.
if ($settings->start !== null || $settings->end !== null) {
    $timezone = SiteTimezone::get();
    $date = static fn(int $time): string => (new \DateTimeImmutable('@' . $time))->setTimezone($timezone)->format('Y-m-d H:i');
    // A site set to a UTC offset instead of a city has a zone named "+02:00": say "UTC+02:00".
    $replace = ['%timezone%' => preg_replace('/^[+-]/', 'UTC$0', $timezone->getName())];
    if ($settings->start !== null && $settings->end !== null) {
        $schedule = I18n::t('Schedule: from %start% until %end% (%timezone%)', $replace + ['%start%' => $date($settings->start), '%end%' => $date($settings->end)]);
    } elseif ($settings->start !== null) {
        $schedule = I18n::t('Schedule: from %start% (%timezone%)', $replace + ['%start%' => $date($settings->start)]);
    } else {
        $schedule = I18n::t('Schedule: until %end% (%timezone%)', $replace + ['%end%' => $date((int) $settings->end)]);
    }
    $meta .= '<div class="uk-text-meta uk-margin-small-bottom popups-preview__schedule">' . $escape($schedule) . '</div>';
}

// Site-wide popups are not rendered in the customizer, so only the server can tell that some of
// them may open first on this page (one modal at a time).
$config = $settings->toConfig();
if ($config['modal'] && $config['trigger'] !== 'click' && empty($props['popups_nested'])) {
    try {
        $competing = SiteWideNotice::competing(
            app(SiteContent::class)->forPreview(),
            UrlRules::pathFromRequestUri((string) ($_SERVER['REQUEST_URI'] ?? '/')),
            time(),
            Visitor::menuItem(),
            Page::current(),
            SiteTimezone::get(),
        );
    } catch (\Throwable) {
        $competing = 0; // no adapter (tests) or unreadable layout: say nothing
    }

    if ($competing > 0) {
        $note = $competing === 1
            ? I18n::t('1 site-wide popup can also open by itself on this page. Only one popup shows at a time: while it is open, this one waits its turn.')
            : I18n::t('%count% site-wide popups can also open by themselves on this page. Only one popup shows at a time: while one is open, this one waits its turn.', ['%count%' => $competing]);
        $meta .= '<div class="uk-alert uk-alert-primary popups-preview__site-wide">' . $escape($note) . '</div>';
    }
}

if (!empty($props['popups_nested'])) {
    $meta .= '<div class="uk-alert uk-alert-warning">' . $escape(I18n::t('A popup inside another popup is not shown on the site. Move it out of this popup.')) . '</div>';
}

echo $this->el('div', [
    'class' => ['popups-preview uk-card uk-card-default uk-card-body uk-margin'],
])($props, $attrs, $meta . $content);
echo $popup;
