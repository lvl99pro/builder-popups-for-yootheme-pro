<?php

declare(strict_types=1);

namespace Popups;

use YOOtheme\Builder;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Path;
use YOOtheme\Translator;

return [
    // Builder labels in the admin's language (runs before YOOtheme's LoadConfigData, priority -20).
    'events' => [
        'customizer.init' => [
            CustomizerTranslations::class => '@handle',
            CustomizerPicker::class => '@handle',
        ],
        // Runtime on every customizer preview page (a popup added later can be previewed).
        'theme.head' => [CustomizerAssets::class => '@handle'],
    ],

    'services' => [
        CustomizerAssets::class => fn(Config $config, Metadata $metadata): CustomizerAssets => new CustomizerAssets($config, $metadata),
        CustomizerPicker::class => fn(Metadata $metadata): CustomizerPicker => new CustomizerPicker($metadata),
        CustomizerTranslations::class => fn(Translator $translator): CustomizerTranslations => new CustomizerTranslations($translator),
    ],

    'extend' => [
        Builder::class => function (Builder $builder): void {
            $builder->addTypePath(Path::get('./elements/*/element.php', __DIR__));
        },
    ],
];
