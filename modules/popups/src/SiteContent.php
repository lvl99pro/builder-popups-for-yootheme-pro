<?php

declare(strict_types=1);

namespace Popups;

/**
 * The stored content of the "Site-wide popups" page/article, for the customizer's popup cards.
 * One implementation per CMS, registered as a service by its adapter module.
 */
interface SiteContent
{
    /** Its content, or null when there is none or the preview shows that page/article itself. */
    public function forPreview(): ?string;
}
