<?php

declare(strict_types=1);

use Popups\UniqueKeys;

beforeEach(fn() => UniqueKeys::reset());

it('numbers a different popup whose key is already taken', function () {
    expect(UniqueKeys::assign('popups-newsletter', 'a'))->toBe('popups-newsletter')
        ->and(UniqueKeys::assign('popups-newsletter', 'b'))->toBe('popups-newsletter-2')
        ->and(UniqueKeys::assign('popups-newsletter', 'c'))->toBe('popups-newsletter-3')
        ->and(UniqueKeys::assign('popups-offer', 'b'))->toBe('popups-offer');
});

it('keeps the key of the same popup rendered again in the request', function () {
    UniqueKeys::assign('popups-newsletter', 'a');
    UniqueKeys::assign('popups-newsletter', 'b');

    expect(UniqueKeys::assign('popups-newsletter', 'a'))->toBe('popups-newsletter')
        ->and(UniqueKeys::assign('popups-newsletter', 'b'))->toBe('popups-newsletter-2');
});
