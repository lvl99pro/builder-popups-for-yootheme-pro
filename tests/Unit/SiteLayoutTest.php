<?php

declare(strict_types=1);

use Popups\Nesting;
use Popups\SiteLayout;

it('extracts builder JSON from stored content', function () {
    expect(SiteLayout::jsonFromContent('<!-- {"type":"layout","children":[]} -->'))->toBe('{"type":"layout","children":[]}')
        ->and(SiteLayout::jsonFromContent("\n<!--{\"type\":\"layout\"}-->\n<p>fallback</p>"))->toBe('{"type":"layout"}')
        ->and(SiteLayout::jsonFromContent('<p>Classic content</p>'))->toBeNull()
        ->and(SiteLayout::jsonFromContent('<p>Classic <!-- note --> content</p>'))->toBeNull()
        ->and(SiteLayout::jsonFromContent(''))->toBeNull();
});

it('extracts builder JSON saved by the WordPress builder after the rendered HTML', function () {
    // PageController in YOOtheme Pro 5.0.x: "{$introtext}\n<!--more-->\n<!-- {$fulltext} -->".
    $saved = "<h2>Welcome</h2>\n<div><p>Text</p></div>\n\n<!--more-->\n<!-- {\"type\":\"layout\",\"children\":[]} -->";

    expect(SiteLayout::jsonFromContent($saved))->toBe('{"type":"layout","children":[]}');
});

it('collects top-level popups in document order and ignores other elements', function () {
    $json = json_encode([
        'type' => 'layout',
        'children' => [
            ['type' => 'section', 'children' => [
                ['type' => 'row', 'children' => [
                    ['type' => 'column', 'children' => [
                        ['type' => 'headline', 'props' => ['content' => 'ignored']],
                        ['type' => Nesting::TYPE, 'props' => ['title' => 'A'], 'children' => [
                            ['type' => Nesting::TYPE, 'props' => ['title' => 'nested']],
                        ]],
                    ]],
                ]],
            ]],
            ['type' => 'section', 'children' => [
                ['type' => Nesting::TYPE, 'props' => ['title' => 'B']],
            ]],
        ],
    ], JSON_THROW_ON_ERROR);

    $titles = array_map(static fn(object $n): string => $n->props->title, SiteLayout::popups(json_decode($json)));

    expect($titles)->toBe(['A', 'B']);
});

it('starts a new site-wide layout with an empty section, row and column', function () {
    $json = SiteLayout::jsonFromContent(SiteLayout::STARTER);
    $layout = json_decode((string) $json);

    expect($layout->type)->toBe('layout')
        ->and($layout->children[0]->type)->toBe('section')
        ->and($layout->children[0]->children[0]->type)->toBe('row')
        ->and($layout->children[0]->children[0]->children[0]->type)->toBe('column')
        ->and(SiteLayout::popups($layout))->toBe([])
        ->and(SiteLayout::jsonFromContent(SiteLayout::EMPTY))->toBe('{"type":"layout","children":[]}');
});
