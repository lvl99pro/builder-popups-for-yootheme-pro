<?php

declare(strict_types=1);

use Popups\UrlRules;

it('shows everywhere when no rules are set', function () {
    $rules = new UrlRules('', '');

    expect($rules->isEmpty())->toBeTrue()
        ->and($rules->allows('/'))->toBeTrue()
        ->and($rules->allows('/any/page/'))->toBeTrue();
});

it('matches wildcards, ignoring case and trailing slashes', function () {
    $rules = new UrlRules("/blog/*\n/Pricing", '');

    expect($rules->allows('/blog/my-post/'))->toBeTrue()
        ->and($rules->allows('/pricing/'))->toBeTrue()
        ->and($rules->allows('/PRICING'))->toBeTrue()
        ->and($rules->allows('/blog'))->toBeFalse()
        ->and($rules->allows('/about/'))->toBeFalse();
});

it('lets hide rules win over show rules', function () {
    $rules = new UrlRules('/shop/*', "/shop/checkout*\n# a comment");

    expect($rules->allows('/shop/shirt/'))->toBeTrue()
        ->and($rules->allows('/shop/checkout/'))->toBeFalse()
        ->and($rules->allows('/shop/checkout/pay'))->toBeFalse();
});

it('accepts full URLs and treats regex characters literally', function () {
    $rules = new UrlRules("https://example.com/landing/\n/a.b", '');

    expect($rules->allows('/landing'))->toBeTrue()
        ->and($rules->allows('/a.b'))->toBeTrue()
        ->and($rules->allows('/axb'))->toBeFalse();
});

it('takes the decoded path from a request URI', function () {
    expect(UrlRules::pathFromRequestUri('/blog/caf%C3%A9/?utm=x#top'))->toBe('/blog/café/')
        ->and(UrlRules::pathFromRequestUri(''))->toBe('/')
        ->and(UrlRules::pathFromRequestUri('?p=1'))->toBe('/');
});

it('answers "hides" and "shows" separately', function () {
    $rules = new UrlRules("/blog/*", "/blog/private*");

    expect($rules->hasShow())->toBeTrue()
        ->and($rules->shows('/blog/post/'))->toBeTrue()
        ->and($rules->shows('/about/'))->toBeFalse()
        ->and($rules->hides('/blog/private-post/'))->toBeTrue()
        ->and($rules->hides('/blog/post/'))->toBeFalse()
        ->and((new UrlRules('', '/x'))->hasShow())->toBeFalse()
        ->and((new UrlRules('', ''))->shows('/anything/'))->toBeFalse();
});

it('matches a pasted URL with percent-encoded characters', function () {
    $rules = new UrlRules("https://example.com/caf%C3%A9/\n/promo%C3%A7%C3%A3o/*", '/caf%C3%A9/menu');
    $path = UrlRules::pathFromRequestUri('/caf%C3%A9/');

    expect($path)->toBe('/café/')
        ->and($rules->allows($path))->toBeTrue()
        ->and($rules->allows(UrlRules::pathFromRequestUri('/promo%C3%A7%C3%A3o/verao/')))->toBeTrue()
        ->and($rules->allows(UrlRules::pathFromRequestUri('/caf%C3%A9/menu/')))->toBeFalse()
        ->and($rules->allows('/cafe/'))->toBeFalse();
});
