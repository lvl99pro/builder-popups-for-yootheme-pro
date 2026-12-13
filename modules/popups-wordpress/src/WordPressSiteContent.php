<?php

declare(strict_types=1);

namespace Popups\WordPress;

use Popups\SiteContent;

final class WordPressSiteContent implements SiteContent
{
    public function __construct(private readonly SitePage $page) {}

    public function forPreview(): ?string
    {
        $post = $this->page->find();

        if ($post === null || $post->post_status === 'trash' || get_queried_object_id() === $post->ID) {
            return null;
        }

        return $post->post_content;
    }
}
