<?php

declare(strict_types=1);

namespace Popups\WordPress;

use Popups\OptionSearch;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Choices for the Popup element's pick lists (field type `popups-picker`): "Show on pages", content
 * types, categories and tags, languages, roles. Answered by popups/options while the editor types
 * (GET) and when the field needs the names of its picks (POST, in batches). The values are what the
 * rules compare on the site: page ids, `taxonomy:slug` terms, post type names, language codes,
 * role slugs. Pages and terms carry their parents in the name and their id as `hint`.
 */
final class BuilderOptions
{
    /** Fetched per list (and per taxonomy): one more than OptionSearch shows, so it can tell `more`. */
    private const FETCH = OptionSearch::LIMIT + 1;

    /** GET or POST popups/options. YOOtheme's route guard limits it to users who may edit the theme. */
    public static function search(Request $request, Response $response): Response
    {
        return $response->withJson(OptionSearch::answer(
            self::source(...),
            $request->getParam('source'),
            $request->getParam('search'),
            $request->getParam('picked'),
            static function (string $line): void {
                // One structured line in the PHP error log: an editor's pick list failed.
                error_log($line); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            },
        ));
    }

    /**
     * @param list<string> $picked
     *
     * @return list<array<string, mixed>>
     */
    public static function source(string $source, string $search = '', array $picked = []): array
    {
        return match ($source) {
            'pages' => self::pages($search, $picked),
            'types' => self::types(),
            'terms' => self::terms($search, $picked),
            'languages' => self::languages(),
            'roles' => self::roles(),
            default => [],
        };
    }

    /**
     * Pages are searched in the database (a site may have thousands): the first matches by title
     * (or the id typed), plus the pages asked by name.
     *
     * @param list<string> $picked
     *
     * @return list<array{text: string, value: string, hint: string}>
     */
    private static function pages(string $search, array $picked): array
    {
        $query = [
            'post_type' => 'page',
            'post_status' => ['publish', 'private'],
            'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
            'posts_per_page' => self::FETCH,
        ];

        $ids = array_values(array_filter(array_map('intval', $picked), static fn(int $id): bool => $id > 0));
        if (ctype_digit($search)) {
            $ids[] = (int) $search;
        }

        $posts = $ids === [] ? [] : get_posts(['include' => $ids, 'posts_per_page' => count($ids)] + $query);
        if ($picked === [] || $search !== '') {
            $posts = [...$posts, ...get_posts($query + ($search === '' ? [] : ['s' => $search, 'search_columns' => ['post_title']]))];
        }

        $options = [];
        foreach ($posts as $page) {
            $path = array_map(
                static fn(int $id): string => self::title(get_the_title($id), $id),
                array_reverse(array_map('intval', get_post_ancestors($page))),
            );
            $options[(string) $page->ID] = [
                'text' => implode(' › ', [...$path, self::title($page->post_title, $page->ID)]),
                'value' => (string) $page->ID,
                'hint' => '#' . $page->ID,
            ];
        }

        return array_values($options);
    }

    /** @return list<array{text: string, value: string}> */
    private static function types(): array
    {
        $options = [];

        foreach (get_post_types(['public' => true], 'objects') as $name => $type) {
            if ($name === 'attachment') {
                continue;
            }
            $options[] = ['text' => html_entity_decode((string) $type->label) . " ({$name})", 'value' => (string) $name];
        }

        return $options;
    }

    /**
     * One group per public taxonomy, searched in the database like pages (a site may have
     * thousands of tags): the first matches by name or slug, plus the terms asked by name. The
     * value is `taxonomy:slug`, so a category and a tag with the same slug stay apart.
     *
     * @param list<string> $picked
     *
     * @return list<array{label: string, options: list<array{text: string, value: string, hint: string}>}>
     */
    private static function terms(string $search, array $picked): array
    {
        $groups = [];

        foreach (get_taxonomies(['public' => true], 'objects') as $name => $taxonomy) {
            if ($name === 'post_format') {
                continue;
            }
            $query = ['taxonomy' => $name, 'hide_empty' => false, 'orderby' => 'name'];
            $slugs = [];
            foreach ($picked as $value) {
                if (str_starts_with($value, "{$name}:")) {
                    $slugs[] = substr($value, strlen($name) + 1);
                }
            }
            $terms = $slugs === [] ? [] : get_terms($query + ['slug' => $slugs]);
            $found = $picked !== [] && $search === '' ? [] : get_terms($query + ['number' => self::FETCH] + ($search === '' ? [] : ['search' => $search]));
            $options = [];

            foreach ([...(is_array($terms) ? $terms : []), ...(is_array($found) ? $found : [])] as $term) {
                $path = [];
                foreach (array_reverse(get_ancestors($term->term_id, $name, 'taxonomy')) as $parent) {
                    $parentTerm = get_term((int) $parent, $name);
                    if ($parentTerm instanceof \WP_Term) {
                        $path[] = html_entity_decode($parentTerm->name);
                    }
                }
                $options["{$name}:{$term->slug}"] = [
                    'text' => implode(' › ', [...$path, html_entity_decode($term->name)]),
                    'value' => "{$name}:{$term->slug}",
                    'hint' => '#' . $term->term_id,
                ];
            }

            if ($options !== []) {
                $groups[] = ['label' => html_entity_decode((string) $taxonomy->label), 'options' => array_values($options)];
            }
        }

        return $groups;
    }

    private static function title(string $title, int $id): string
    {
        return $title !== '' ? html_entity_decode($title) : '#' . $id;
    }

    /**
     * Polylang, then WPML, then the site language — the same order the site uses to tell the
     * current language (Popups\Page).
     *
     * @return list<array{text: string, value: string}>
     */
    private static function languages(): array
    {
        if (function_exists('pll_languages_list')) {
            $names = pll_languages_list(['fields' => 'name']);
            $locales = pll_languages_list(['fields' => 'locale']);

            return array_map(
                static fn(string $locale, ?string $name): array => ['text' => $name ?? $locale, 'value' => $locale],
                $locales,
                $names,
            );
        }

        $wpml = apply_filters('wpml_active_languages', null);
        if (is_array($wpml) && $wpml !== []) {
            $options = [];
            foreach ($wpml as $language) {
                if (is_array($language) && isset($language['code'])) {
                    $options[] = ['text' => (string) ($language['native_name'] ?? $language['code']), 'value' => (string) $language['code']];
                }
            }

            return $options;
        }

        $locale = get_locale();

        return [['text' => $locale, 'value' => $locale]];
    }

    /** @return list<array{text: string, value: string}> */
    private static function roles(): array
    {
        $options = [];

        foreach (wp_roles()->get_names() as $slug => $name) {
            $options[] = ['text' => translate_user_role((string) $name), 'value' => (string) $slug];
        }

        return $options;
    }
}
