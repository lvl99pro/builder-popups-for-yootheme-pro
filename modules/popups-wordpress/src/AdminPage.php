<?php

declare(strict_types=1);

namespace Popups\WordPress;

use Popups\I18n;
use YOOtheme\Url;

/**
 * Appearance → Site-wide popups: explains the feature and opens the builder on the private page
 * (created on the first click, behind a nonce).
 */
final class AdminPage
{
    public const SLUG = 'popups-site';
    private const ACTION = 'popups_open_site_page';
    private const INTRO = 'Add <strong>Popup</strong> elements to the private <em>Site-wide popups</em> page. Each popup '
        . 'appears on every page of the site unless its <strong>Rules</strong> tab limits it '
        . '(pages, URLs, languages, visitors, dates and, in advanced targeting, content types, categories and tags, traffic sources and countries). Other elements on that page are ignored.';

    private const WELCOME = 'Builder Popups is active. In the YOOtheme Pro builder, add a <strong>Popup</strong> element '
        . '(group <strong>Yoolab</strong>) to any page, or set up popups for the whole site:';

    public function __construct(private readonly SitePage $page) {}

    public function register(): void
    {
        $hook = add_theme_page(
            I18n::t('Site-wide popups'),
            I18n::t('Site-wide popups'),
            'edit_theme_options',
            self::SLUG,
            [$this, 'render'],
        );

        if ($hook !== false) {
            add_action("load-{$hook}", [$this, 'handlePost']);
        }
    }

    /**
     * "Site-wide popups" next to Deactivate in the plugin row.
     *
     * @param array<int|string, string> $links
     * @return array<int|string, string>
     */
    public function actionLinks(array $links, string $file): array
    {
        if ($file !== plugin_basename(\dirname(__DIR__, 3) . '/popups.php') || !current_user_can('edit_theme_options')) {
            return $links;
        }

        return [
            'popups-site' => sprintf('<a href="%s">%s</a>', esc_url(admin_url('themes.php?page=' . self::SLUG)), esc_html(I18n::t('Site-wide popups'))),
        ] + $links;
    }

    /** Once, after activation: where to start. */
    public function activationNotice(): void
    {
        if (!get_option('popups_activation_notice') || !current_user_can('edit_theme_options')) {
            return;
        }

        delete_option('popups_activation_notice');

        echo '<div class="notice notice-success is-dismissible"><p>'
            // Trusted markup from the plugin's own translation files (strong only).
            . wp_kses(I18n::t(self::WELCOME), ['strong' => []])
            . sprintf(' <a href="%s">%s</a>', esc_url(admin_url('themes.php?page=' . self::SLUG)), esc_html(I18n::t('Site-wide popups')))
            . '</p></div>';
    }

    public function handlePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }

        check_admin_referer(self::ACTION);

        if (!current_user_can('edit_theme_options')) {
            wp_die(esc_html(I18n::t('Sorry, you are not allowed to edit site-wide popups.')), 403);
        }

        $post = $this->page->ensure();

        wp_safe_redirect(Url::route('customizer', [
            'site' => (string) get_permalink($post),
            'section' => 'builder',
            'return' => admin_url('themes.php?page=' . self::SLUG),
        ]));
        exit;
    }

    public function render(): void
    {
        $post = $this->page->find();

        echo '<div class="wrap"><h1>' . esc_html(I18n::t('Site-wide popups')) . '</h1>';
        // Trusted markup from the plugin's own translation files (strong/em only).
        echo '<p>' . wp_kses(I18n::t(self::INTRO), ['strong' => [], 'em' => []]) . '</p>';

        if ($post !== null) {
            echo '<p>' . esc_html(I18n::t('Page: %title% (ID %id%, %status%).', [
                '%title%' => $post->post_title,
                '%id%' => $post->ID,
                '%status%' => $post->post_status,
            ])) . '</p>';
        }

        echo '<form method="post">';
        wp_nonce_field(self::ACTION);
        submit_button(I18n::t($post === null ? 'Create and open in the builder' : 'Open in the builder'), 'primary', 'submit', false);
        echo '</form></div>';
    }
}
