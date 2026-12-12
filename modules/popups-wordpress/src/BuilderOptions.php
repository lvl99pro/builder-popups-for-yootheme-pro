<?php

declare(strict_types=1);

namespace Popups\WordPress;

use Popups\OptionSearch;
use YOOtheme\Builder\BuilderConfig;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Choices for the Popup element's pick lists ("Show on pages", content types, categories and
 * tags, languages, roles), handed to the builder as `yootheme.builder.popups` — the same way
 * YOOtheme feeds its own template rules. The values are what the rules compare on the site:
 * page ids, post type and term slugs, language codes, role slugs.
 */
final class BuilderOptions
{
    /**
     * Untyped on purpose: YOOtheme resolves typed listener parameters from its container, and a
     * fresh BuilderConfig re-emits this event — an endless loop that exhausts the memory.
     *
     * @param mixed $config the BuilderConfig
     */
    public static function handle($config): void
    {
        if (!$config instanceof BuilderConfig) {
            return;
        }

        try {
            $config->merge(['popups' => self::lists()]);
        } catch (\Throwable) {
            // A failing list must never break the builder: the fields just stay empty.
        }
    }

    /**
     * GET popups/options (field type `popups-picker`): the lists are rebuilt on every call, so an
     * item created after the customizer opened shows up. YOOtheme's route guard already limits it
     * to users who may edit the theme.
     */
    public static function search(Request $request, Response $response): Response
    {
        try {
            $lists = self::lists();
        } catch (\Throwable) {
            $lists = [];
        }

        return $response->withJson(OptionSearch::fromQuery(
            $lists,
            $request->getQueryParam('source'),
            $request->getQueryParam('search'),
            $request->getQueryParam('picked'),
        ));
    }

    /** @return array<string, list<array<string, mixed>>> */
    public static function lists(): array
    {
        return [
            'pages' => self::pages(),
            'types' => self::types(),
            'terms' => self::terms(),
            'languages' => self::languages(),
            'roles' => self::roles(),
        ];
    }

    /** @return list<array{text: string, value: string}> pages, children indented under their parent */
    private static function pages(): array
    {
        $pages = get_pages(['post_status' => ['publish', 'private'], 'sort_column' => 'menu_order,post_title']);
        $options = [];

        foreach (is_array($pages) ? $pages : [] as $page) {
            $depth = count(get_post_ancestors($page));
            $title = $page->post_title !== '' ? $page->post_title : '#' . $page->ID;
            $options[] = ['text' => str_repeat('- ', $depth) . html_entity_decode($title), 'value' => (string) $page->ID];
        }

        return $options;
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

    /** @return list<array{label: string, options: list<array{text: string, value: string}>}> one group per taxonomy */
    private static function terms(): array
    {
        $groups = [];

        foreach (get_taxonomies(['public' => true], 'objects') as $name => $taxonomy) {
            if ($name === 'post_format') {
                continue;
            }
            $terms = get_terms(['taxonomy' => $name, 'hide_empty' => false]);
            $options = [];

            foreach (is_array($terms) ? $terms : [] as $term) {
                $depth = count(get_ancestors($term->term_id, $name, 'taxonomy'));
                $options[] = ['text' => str_repeat('- ', $depth) . html_entity_decode($term->name), 'value' => $term->slug];
            }

            if ($options !== []) {
                $groups[] = ['label' => html_entity_decode((string) $taxonomy->label), 'options' => $options];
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
