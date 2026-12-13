<?php

declare(strict_types=1);

use Popups\SiteWideNotice;

$site = static fn(array ...$popups): string => '<!-- ' . json_encode([
    'type' => 'layout',
    'children' => [['type' => 'section', 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'children' => array_map(
        static fn(array $p): array => ['type' => 'popups_popup', 'props' => $p['props'] ?? [], 'name' => $p['name'] ?? null],
        $popups,
    )]]]]]],
]) . ' -->';

it('counts site-wide popups that open by themselves as a modal on this page', function () use ($site) {
    $content = $site(
        ['name' => 'Newsletter', 'props' => ['trigger' => 'delay']],
        ['name' => 'Exit offer', 'props' => ['trigger' => 'exit', 'layout' => 'fullscreen']],
        // Not counted: click only, a bar, disabled, another section of the site, ended.
        ['name' => 'Click only', 'props' => ['trigger' => 'click']],
        ['name' => 'Cookie bar', 'props' => ['trigger' => 'load', 'layout' => 'bar-bottom']],
        ['name' => 'Off', 'props' => ['trigger' => 'load', 'status' => 'disabled']],
        ['name' => 'Blog only', 'props' => ['trigger' => 'load', 'show_on' => '/blog/*']],
        ['name' => 'Ended', 'props' => ['trigger' => 'load', 'end' => '2020-01-01 00:00']],
    );

    expect(SiteWideNotice::competing($content, '/pricing', time()))->toBe(2)
        ->and(SiteWideNotice::competing($content, '/blog/post', time()))->toBe(3);
});

it('says nothing without a site-wide layout', function () {
    expect(SiteWideNotice::competing(null, '/', time()))->toBe(0)
        ->and(SiteWideNotice::competing('<p>no layout</p>', '/', time()))->toBe(0)
        ->and(SiteWideNotice::competing('<!-- {"type":"layout","children":[]} -->', '/', time()))->toBe(0);
});
