<?php

declare(strict_types=1);

namespace Popups\WordPress;

use Popups\SiteLayout;

/**
 * The private "Site-wide popups" page. It is edited with the YOOtheme builder like any page; its
 * Popup elements are rendered on the whole site by RenderSitePopups.
 */
final class SitePage
{
    public const OPTION = 'popups_site_page';

    public function find(): ?\WP_Post
    {
        $id = (int) get_option(self::OPTION, 0);
        $post = $id > 0 ? get_post($id) : null;

        return $post instanceof \WP_Post && $post->post_type === 'page' && $post->post_status !== 'trash'
            ? $post
            : null;
    }

    /** Returns the page, creating it (private, empty builder layout) on first use. */
    public function ensure(): \WP_Post
    {
        $post = $this->find();

        if ($post !== null) {
            // Created empty by an older version and never edited: give it the starter layout.
            if ($post->post_content === SiteLayout::EMPTY) {
                wp_update_post(['ID' => $post->ID, 'post_content' => SiteLayout::STARTER]);

                return $this->find() ?? $post;
            }

            return $post;
        }

        $id = wp_insert_post([
            'post_type' => 'page',
            'post_status' => 'private',
            'post_title' => 'Site-wide popups',
            'post_content' => SiteLayout::STARTER,
        ], true);

        if (is_wp_error($id)) {
            throw new \RuntimeException('popups: could not create the Site-wide popups page: ' . $id->get_error_message());
        }

        update_option(self::OPTION, $id, false);

        $post = get_post($id);

        if (!$post instanceof \WP_Post) {
            throw new \RuntimeException("popups: Site-wide popups page {$id} vanished after creation");
        }

        return $post;
    }
}
