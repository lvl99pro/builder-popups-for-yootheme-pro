<?php

declare(strict_types=1);

namespace Popups;

/**
 * The site's own last word on whether a popup is rendered, after the builder rules passed.
 * The CMS adapters plug in their hook: the WordPress filter `builder_popups_show`, the Joomla event
 * `onBuilderPopupsShow`. Without one, every popup that passed its rules is rendered.
 *
 * Runs on the server, so a page cache stores its answer like the rest of the page.
 */
final class Gate
{
    /** @var (\Closure(bool, array{key: string, name: string, layout: string, trigger: string}): bool)|null */
    private static ?\Closure $decider = null;

    /** @param (\Closure(bool, array{key: string, name: string, layout: string, trigger: string}): bool)|null $decider */
    public static function use(?\Closure $decider): void
    {
        self::$decider = $decider;
    }

    public static function allows(PopupSettings $settings): bool
    {
        return self::$decider === null || (self::$decider)(true, self::context($settings));
    }

    /**
     * What the hook receives: stable, documented names, not the builder's internal props.
     *
     * @return array{key: string, name: string, layout: string, trigger: string}
     */
    public static function context(PopupSettings $settings): array
    {
        return [
            'key' => $settings->key,
            'name' => $settings->label,
            'layout' => $settings->layout,
            'trigger' => $settings->trigger,
        ];
    }
}
