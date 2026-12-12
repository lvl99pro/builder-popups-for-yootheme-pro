<?php

declare(strict_types=1);

use Popups\OptionSearch;

$lists = [
    'pages' => [
        ['text' => 'Home', 'value' => '2'],
        ['text' => '- Enterprise', 'value' => '13'],
        ['text' => 'Pricing', 'value' => '20'],
    ],
    'terms' => [
        ['label' => 'Categories', 'options' => [['text' => 'News', 'value' => 'news']]],
        ['label' => 'Tags', 'options' => [['text' => 'Summer', 'value' => 'summer']]],
    ],
];

it('matches the typed text in the label or the value, case-insensitively', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'pages', 'enter'))->toBe([['text' => '- Enterprise', 'value' => '13']])
        ->and(OptionSearch::filter($lists, 'pages', '20'))->toBe([['text' => 'Pricing', 'value' => '20']])
        ->and(OptionSearch::filter($lists, 'pages', ''))->toHaveCount(3);
});

it('returns picked options first, even when they do not match', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'pages', 'pric', ['2']))->toBe([
        ['text' => 'Home', 'value' => '2'],
        ['text' => 'Pricing', 'value' => '20'],
    ]);
});

it('flattens optgroups into a group key', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'terms', 'sum'))->toBe([['text' => 'Summer', 'value' => 'summer', 'group' => 'Tags']]);
});

it('ignores unknown sources and malformed query values', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'users', ''))->toBe([])
        ->and(OptionSearch::fromQuery($lists, ['pages'], null, '{bad'))->toBe([])
        ->and(OptionSearch::fromQuery($lists, 'pages', 'home', '[2, "13"]'))->toBe([
            ['text' => '- Enterprise', 'value' => '13'],
            ['text' => 'Home', 'value' => '2'],
        ]);
});
