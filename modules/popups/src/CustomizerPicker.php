<?php

declare(strict_types=1);

namespace Popups;

use YOOtheme\Metadata;
use YOOtheme\Path;

/**
 * Loads assets/picker.js in the customizer (`customizer.init`, after YOOtheme's own script at
 * priority 30). It registers the field type `popups-picker`: a searchable multi-select that
 * fetches its choices from the route `popups/options` while the editor types.
 */
final class CustomizerPicker
{
    public function __construct(private readonly Metadata $metadata) {}

    public function handle(): void
    {
        $file = Path::get('../assets/picker.js', __DIR__);

        $this->metadata->set('script:popups-picker', [
            // A file path: YOOtheme turns it into the right URL.
            'src' => $file,
            'type' => 'module',
            'version' => Assets::version($file),
        ]);
    }
}
