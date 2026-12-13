<?php

declare(strict_types=1);

namespace Popups;

/**
 * Tells a page's popup card in the customizer how many site-wide popups can open by themselves as
 * a modal on the same page. Only one modal shows at a time: while one of them is open this popup
 * waits its turn, or is skipped with "Skip if another modal popup already opened".
 */
final class SiteWideNotice
{
    /**
     * @param string|null $content the Site-wide popups content (`<!-- {json} -->`), null for none
     */
    public static function competing(?string $content, string $path, int $now, ?int $menuItem = null, ?Page $page = null, ?\DateTimeZone $timezone = null): int
    {
        $json = $content === null ? null : SiteLayout::jsonFromContent($content);
        $layout = $json === null ? null : json_decode($json);

        if (!is_object($layout)) {
            return 0;
        }

        $count = 0;
        foreach (SiteLayout::popups($layout) as $node) {
            $props = PopupSettings::withName(self::props($node), $node->name ?? null);

            if (($props['status'] ?? '') === 'disabled') {
                continue;
            }

            $settings = PopupSettings::fromProps($props, $timezone);
            $config = $settings->toConfig();

            // Opened only by a click, or not a modal (bars and slide-ins do not queue).
            if ($config['trigger'] === 'click' || !$config['modal']) {
                continue;
            }

            // As a visitor who is not logged in sees the page; dates and devices included.
            if ($settings->renderableAt($path, $now, false, [], $menuItem, $page)) {
                $count++;
            }
        }

        return $count;
    }

    /** @return array<string, mixed> */
    private static function props(object $node): array
    {
        $props = $node->props ?? [];

        return is_object($props) || is_array($props) ? (array) $props : [];
    }
}
