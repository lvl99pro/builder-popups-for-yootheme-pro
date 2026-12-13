<?php

declare(strict_types=1);

namespace Popups;

/**
 * Reads the "Site-wide popups" layout: a normal builder layout whose Popup elements are rendered
 * on every page (subject to each popup's rules). Anything else on that layout is ignored.
 */
final class SiteLayout
{
    /**
     * Content of a new Site-wide popups page/article: one empty section, row and column, so the
     * builder opens ready to add a Popup element instead of asking for a new layout first.
     */
    public const STARTER = '<!-- {"type":"layout","children":[{"type":"section","props":{},"children":[{"type":"row","children":[{"type":"column","props":{}}]}]}]} -->';

    /** What versions before 0.5 created; the builder showed "New Layout" for it. */
    public const EMPTY = '<!-- {"type":"layout","children":[]} -->';

    /**
     * Builder JSON stored in a CMS content field as `<!-- {json} -->` (YOOtheme's format). The
     * comment may follow other markup: when the WordPress builder saves, `post_content` is the
     * rendered HTML, then `<!--more-->`, then the comment. Same pattern as YOOtheme's PostHelper.
     */
    public static function jsonFromContent(string $content): ?string
    {
        if (!preg_match('/<!--\s*(\{.*\})\s*-->/', $content, $match)) {
            return null;
        }

        return $match[1];
    }

    /**
     * Top-level Popup nodes of a loaded layout, in document order. Popups nested in a popup are
     * left inside their parent, where the element's own guard drops them.
     *
     * @return list<object>
     */
    public static function popups(object $node): array
    {
        if (($node->type ?? null) === Nesting::TYPE) {
            return [$node];
        }

        $found = [];

        foreach ((array) ($node->children ?? []) as $child) {
            if (is_object($child)) {
                array_push($found, ...self::popups($child));
            }
        }

        return $found;
    }
}
