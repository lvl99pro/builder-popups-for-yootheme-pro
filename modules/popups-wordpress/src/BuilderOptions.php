<?php

declare(strict_types=1);

namespace Popups\WordPress;

use Popups\OptionSearch;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Choices for the Popup element's pick lists (field type `popups-picker`): "Show on pages", content
 * types, categories and tags, languages, roles. Answered by GET popups/options while the editor
 * types, so an item created after the customizer opened shows up. The values are what the rules
 * compare on the site: page ids, post type and term slugs, language codes, role slugs.
 */
final class BuilderOptions
{
    /** Matches per list (and per taxonomy), as in OptionSearch. */
    private const LIMIT = 50;

    /** GET popups/options. YOOtheme's route guard limits it to users who may edit the theme. */
    public static function search(Request $request, Response $response): Response
    {
        return $response->withJson(OptionSearch::answer(
            self::source(...),
            $request->getQueryParam('source'),
            $request->getQueryParam('search'),
            $request->getQueryParam('picked'),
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
     * Pages are searched in the database (a site may have thousands): the first matches by title,
     * plus the pages already picked so their titles show. Children are indented under their parent.
     *
     * @param list<string> $picked
     *
     * @return list<array{text: string, value: string}>
     */
    private static function pages(string $search, array $picked): array
    {
        $query = [
            'post_type' => 'page',
            'post_status' => ['publish', 'private'],
            'orderby' => ['menu_order' => 'ASC', 'title' => 'ASC'],
            'posts_per_page' => self::LIMIT,
        ];

        $ids = array_values(array_filter(array_map('intval', $picked), static fn(int $id): bool => $id > 0));
        if (ctype_digit($search)) {
            $ids[] = (int) $search;
        }

        $posts = $ids === [] ? [] : get_posts(['include' => $ids, 'posts_per_page' => count($ids)] + $query);
        $posts = [...$posts, ...get_posts($query + ($search === '' ? [] : ['s' => $search, 'search_columns' => ['post_title']]))];

        $options = [];
        foreach ($posts as $page) {
            $depth = count(get_post_ancestors($page));
            $title = $page->post_title !== '' ? $page->post_title : '#' . $page->ID;
            $options[(string) $page->ID] = ['text' => str_repeat('- ', $depth) . html_entity_decode($title), 'value' => (string) $page->ID];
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
     * One group per public taxonomy. Searched in the database like pages (a site may have
     * thousands of tags): the first matches by name or slug, plus the terms already picked.
     *
     * @param list<string> $picked
     *
     * @return list<array{label: string, options: list<array{text: string, value: string}>}>
     */
    private static function terms(string $search, array $picked): array
    {
        $groups = [];

        foreach (get_taxonomies(['public' => true], 'objects') as $name => $taxonomy) {
            if ($name === 'post_format') {
                continue;
            }
            $query = ['taxonomy' => $name, 'hide_empty' => false, 'orderby' => 'name'];
            $terms = $picked === [] ? [] : get_terms($query + ['slug' => $picked]);
            $found = get_terms($query + ['number' => self::LIMIT] + ($search === '' ? [] : ['search' => $search]));
            $options = [];

            foreach ([...(is_array($terms) ? $terms : []), ...(is_array($found) ? $found : [])] as $term) {
                $depth = count(get_ancestors($term->term_id, $name, 'taxonomy'));
                $options[$term->slug] = ['text' => str_repeat('- ', $depth) . html_entity_decode($term->name), 'value' => $term->slug];
            }

            if ($options !== []) {
                $groups[] = ['label' => html_entity_decode((string) $taxonomy->label), 'options' => array_values($options)];
            }
        }

        return $groups;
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
