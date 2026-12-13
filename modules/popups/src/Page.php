<?php

declare(strict_types=1);

namespace Popups;

/**
 * What the current page shows, for the content rules: its content type, its categories and tags,
 * its language. All derived from the URL by the CMS, so the rules are as cache-safe as the URL
 * rules. Unknown values are null / empty (a search page has no content type).
 */
final class Page
{
    /**
     * @param string|null  $type     WordPress post type (post, page, product…); Joomla `article`,
     *                               `category`, `featured`, or the component without `com_`
     * @param list<string> $terms    lower-case category / tag slugs (Joomla: aliases and ids), each
     *                              also qualified, so a picked value names one term only:
     *                              WordPress `taxonomy:slug`, Joomla `category:<id>` / `tag:<id>`
     * @param string|null  $language lower-case, `_`-separated (`pt_br`, `en`)
     * @param int|null     $id       WordPress: the post or page being shown (single views only)
     */
    public function __construct(
        public readonly ?string $type = null,
        public readonly array $terms = [],
        public readonly ?string $language = null,
        public readonly ?int $id = null,
    ) {}

    private static ?self $current = null;

    /** The current request's page, looked up once (every popup on the page asks). */
    public static function current(): self
    {
        if (self::$current !== null) {
            return self::$current;
        }

        try {
            if (function_exists('get_queried_object')) {
                return self::$current = self::wordpress();
            }
            if (class_exists(\Joomla\CMS\Factory::class)) {
                return self::$current = self::joomla();
            }
        } catch (\Throwable $e) {
            // Never break a page over a rule: unknown context. Logged, because content type,
            // category and language rules then stop applying on this page.
            error_log(sprintf(
                'popups event=page.context_failed error="%s"',
                addcslashes(get_class($e) . ': ' . $e->getMessage(), '"\\'),
            ));
        }

        return self::$current = new self();
    }

    /** `pt-BR` → `pt_br`; null when it does not look like a language code. */
    public static function normaliseLanguage(?string $code): ?string
    {
        $code = strtolower(str_replace('-', '_', trim((string) $code)));

        return preg_match('/^[a-z]{2,3}(_[a-z0-9]+)*$/', $code) === 1 ? $code : null;
    }

    private static function wordpress(): self
    {
        $object = get_queried_object();
        $type = null;
        $terms = [];
        $id = null;

        if ($object instanceof \WP_Post && is_singular()) {
            $type = $object->post_type;
            $id = $object->ID;
            $found = wp_get_post_terms($object->ID, get_object_taxonomies($object->post_type));
            foreach (is_array($found) ? $found : [] as $term) {
                if ($term instanceof \WP_Term) {
                    $terms = [...$terms, $term->slug, "{$term->taxonomy}:{$term->slug}"];
                }
            }
        } elseif ($object instanceof \WP_Post) {
            // The posts page ("Blog", `page_for_posts`) is a page but not a singular view: it can
            // be picked in "Show/Hide on pages", so it needs its id; its type and terms would
            // describe the page, not the list of posts, so they stay empty.
            $id = $object->ID;
        } elseif ($object instanceof \WP_Term) {
            $terms = [$object->slug, "{$object->taxonomy}:{$object->slug}"];
        }

        // Polylang, then WPML, then the site locale.
        $language = match (true) {
            function_exists('pll_current_language') => (string) pll_current_language('locale'),
            has_filter('wpml_current_language') !== false => (string) apply_filters('wpml_current_language', null),
            default => get_locale(),
        };

        return new self($type, self::lower($terms), self::normaliseLanguage($language), $id);
    }

    private static function joomla(): self
    {
        $app = \Joomla\CMS\Factory::getApplication();

        if (!$app instanceof \Joomla\CMS\Application\SiteApplication) {
            return new self();
        }

        $input = $app->getInput();
        $option = $input->getCmd('option');
        $view = $input->getCmd('view');
        $id = $input->getInt('id');
        $language = self::normaliseLanguage($app->getLanguage()->getTag());

        if ($option !== 'com_content') {
            return new self(str_starts_with($option, 'com_') ? substr($option, 4) : null, [], $language);
        }

        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $terms = [];

        if ($view === 'article' && $id > 0) {
            $query = $db->createQuery()
                ->select($db->quoteName(['c.id', 'c.alias']))
                ->from($db->quoteName('#__content', 'a'))
                ->join('INNER', $db->quoteName('#__categories', 'c'), $db->quoteName('c.id') . ' = ' . $db->quoteName('a.catid'))
                ->where($db->quoteName('a.id') . ' = :id')
                ->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER);
            $terms = self::idsAndAliases($db->setQuery($query)->loadObjectList(), 'category');

            $typeAlias = 'com_content.article';
            $query = $db->createQuery()
                ->select($db->quoteName(['t.id', 't.alias']))
                ->from($db->quoteName('#__contentitem_tag_map', 'm'))
                ->join('INNER', $db->quoteName('#__tags', 't'), $db->quoteName('t.id') . ' = ' . $db->quoteName('m.tag_id'))
                ->where($db->quoteName('m.type_alias') . ' = :type')
                ->where($db->quoteName('m.content_item_id') . ' = :item')
                ->bind(':type', $typeAlias)
                ->bind(':item', $id, \Joomla\Database\ParameterType::INTEGER);
            $terms = [...$terms, ...self::idsAndAliases($db->setQuery($query)->loadObjectList(), 'tag')];
        } elseif ($view === 'category' && $id > 0) {
            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'alias']))
                ->from($db->quoteName('#__categories'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER);
            $terms = self::idsAndAliases($db->setQuery($query)->loadObjectList(), 'category');
        }

        return new self($view !== '' ? $view : null, self::lower($terms), $language);
    }

    /**
     * The id, the alias and `<kind>:<id>` — what the pick list stores: unique, unlike an alias
     * (unique only among siblings) or a bare id (a category and a tag can share it).
     *
     * @param array<int, \stdClass> $rows
     * @return list<string>
     */
    private static function idsAndAliases(array $rows, string $kind): array
    {
        $out = [];
        foreach ($rows as $row) {
            $id = (string) ($row->id ?? '');
            $out[] = $id;
            $out[] = (string) ($row->alias ?? '');
            $out[] = $id !== '' ? "{$kind}:{$id}" : '';
        }

        return array_values(array_filter($out, static fn(string $s): bool => $s !== ''));
    }

    /**
     * @param array<int, mixed> $values
     * @return list<string>
     */
    private static function lower(array $values): array
    {
        return array_values(array_unique(array_map(static fn(mixed $v): string => strtolower((string) $v), $values)));
    }
}
