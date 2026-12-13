<?php

declare(strict_types=1);

use Popups\Gate;
use Popups\PopupSettings;

afterEach(fn() => Gate::use(null));

$settings = static fn(array $props = []): PopupSettings => PopupSettings::fromProps(
    $props + ['title' => 'Spring sale', 'layout' => 'bar-bottom', 'trigger' => 'scroll'],
    new DateTimeZone('UTC'),
);

it('allows every popup without a hook', function () use ($settings) {
    expect(Gate::allows($settings()))->toBeTrue();
});

it('passes true and a stable context to the hook', function () use ($settings) {
    $seen = null;
    Gate::use(function (bool $show, array $popup) use (&$seen): bool {
        $seen = [$show, $popup];

        return $show;
    });

    expect(Gate::allows($settings()))->toBeTrue()
        ->and($seen)->toBe([true, ['key' => 'popups-spring-sale', 'name' => 'Spring sale', 'layout' => 'bar-bottom', 'trigger' => 'scroll']]);
});

it('hides the popup when the hook says no', function () use ($settings) {
    Gate::use(fn(bool $show, array $popup): bool => $popup['key'] !== 'popups-spring-sale');

    expect(Gate::allows($settings()))->toBeFalse()
        ->and(Gate::allows($settings(['title' => 'Other'])))->toBeTrue();
});
