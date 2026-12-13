<?php

declare(strict_types=1);

namespace Popups;

/**
 * Gives each popup rendered in one request its own key. The runtime finds popups by key, so two
 * popups with the same name (or the same "Popup key") on one page used to keep only the first:
 * the second never opened. A different popup with a key already taken now gets `-2`, `-3`… (its
 * own link and frequency counters). The same popup rendered again in the request (an SEO plugin
 * rendering the content first, for example) has the same fingerprint and keeps its key, so a
 * second render never renames a popup.
 *
 * Which popup keeps the plain key follows render order (the page's popups before the site-wide
 * ones); giving each popup its own name or key is the way to choose its link.
 */
final class UniqueKeys
{
    /** @var array<string, list<string>> key → fingerprints in the order they took it */
    private static array $taken = [];

    public static function assign(string $key, string $fingerprint): string
    {
        $owners = self::$taken[$key] ?? [];
        $index = array_search($fingerprint, $owners, true);

        if ($index === false) {
            $index = count($owners);
            self::$taken[$key][] = $fingerprint;
        }

        return $index === 0 ? $key : $key . '-' . ($index + 1);
    }

    /** For tests: forget the keys of the previous "request". */
    public static function reset(): void
    {
        self::$taken = [];
    }
}
