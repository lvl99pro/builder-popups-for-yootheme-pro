<?php

declare(strict_types=1);

use Popups\Json;
use Popups\Nesting;
use Popups\PopupSettings;

it('applies safe defaults to empty props', function () {
    $s = PopupSettings::fromProps([]);

    expect($s->label)->toBe('Popup')
        ->and($s->layout)->toBe('modal')
        ->and($s->width)->toBe('default')
        ->and($s->trigger)->toBe('delay')
        ->and($s->delay)->toBe(3)
        ->and($s->frequency)->toBe('session')
        ->and($s->closeButton)->toBeTrue()
        ->and($s->backdropClose)->toBeTrue()
        ->and($s->key)->toBe('popups-popup');
});

it('rejects unknown option values and clamps numbers', function () {
    $s = PopupSettings::fromProps([
        'layout' => 'lightbox',
        'trigger' => 'swipe',
        'frequency' => 'forever',
        'width' => 'huge',
        'delay' => -5,
        'scroll' => 250,
        'days' => 0,
    ]);

    expect($s->layout)->toBe('modal')
        ->and($s->trigger)->toBe('delay')
        ->and($s->frequency)->toBe('session')
        ->and($s->width)->toBe('default')
        ->and($s->delay)->toBe(0)
        ->and($s->scroll)->toBe(100)
        ->and($s->days)->toBe(1);
});

it('treats unchecked builder checkboxes as false', function (mixed $value) {
    $s = PopupSettings::fromProps(['close_button' => $value, 'backdrop_close' => $value]);

    expect($s->closeButton)->toBeFalse()->and($s->backdropClose)->toBeFalse();
})->with([false, 0, '0', '', 'false']);

it('never caps click popups', function () {
    $s = PopupSettings::fromProps(['trigger' => 'click', 'selector' => '.open-offer', 'frequency' => 'days']);

    expect($s->frequency)->toBe('always')->and($s->selector)->toBe('.open-offer');
});

it('keeps the key stable when only the content changes', function () {
    $a = PopupSettings::fromProps(['title' => 'Newsletter', 'delay' => 5]);
    $b = PopupSettings::fromProps(['title' => 'Newsletter', 'delay' => 5, 'content' => 'different']);

    expect($a->key)->toBe($b->key);
});

it('derives the key from the name, not from the settings', function () {
    $base = PopupSettings::fromProps(['title' => 'Newsletter']);

    expect($base->key)->toBe('popups-newsletter')
        ->and(PopupSettings::fromProps(['title' => 'Offer'])->key)->not->toBe($base->key)
        ->and(PopupSettings::fromProps(['title' => 'Newsletter', 'delay' => 9, 'trigger' => 'scroll', 'layout' => 'bar-bottom'])->key)->toBe($base->key)
        ->and(PopupSettings::fromProps(['title' => 'We are hiring!'])->key)->toBe('popups-we-are-hiring')
        ->and(PopupSettings::fromProps(['title' => 'Promoção de Verão'])->key)->toBe('popups-promocao-de-verao')
        ->and(PopupSettings::fromProps(['title' => str_repeat('Long name ', 10)])->key)->toHaveLength(strlen('popups-') + 40)
        ->and(PopupSettings::fromProps(['title' => '日本語'])->key)->toMatch('/^popups-[0-9a-f]{12}$/');
});

it('slugs a custom popup key', function () {
    expect(PopupSettings::fromProps(['popup_key' => ' Black Friday 2026! '])->key)->toBe('popups-black-friday-2026')
        ->and(PopupSettings::fromProps(['popup_key' => '!!!', 'title' => 'Offer'])->key)->toBe('popups-offer');
});

it('exposes only behaviour in the browser config', function () {
    $config = PopupSettings::fromProps(['title' => 'Secret title', 'content' => 'x'])->toConfig();

    expect(array_keys($config))->toBe(['key', 'layout', 'modal', 'trigger', 'delay', 'scroll', 'selector', 'idle', 'event', 'frequency', 'days', 'backdropClose', 'devices', 'start', 'end', 'analytics', 'countries', 'priority', 'skipIfShown', 'mobileSafe', 'test', 'weight', 'sources', 'autoClose', 'week', 'chain', 'chainOn', 'external'])
        ->and(json_encode($config))->not->toContain('Secret title');
});

it('cannot break out of the inline JSON script', function () {
    $json = Json::forScript(['selector' => '</script><script>alert(1)</script>', 'q' => "a'b\"&"]);

    expect($json)->not->toContain('<')
        ->and($json)->not->toContain('>')
        ->and($json)->not->toContain("'")
        ->and(json_decode($json, true))->toBe(['selector' => '</script><script>alert(1)</script>', 'q' => "a'b\"&"]);
});

it('detects a popup nested in a popup', function () {
    $popup = (object) ['type' => Nesting::TYPE];
    $column = (object) ['type' => 'column'];

    expect(Nesting::insidePopup([$column, $popup]))->toBeTrue()
        ->and(Nesting::insidePopup([$column, (object) ['type' => 'section']]))->toBeFalse()
        ->and(Nesting::insidePopup([]))->toBeFalse();
});

it('renders by URL rules and drops popups past their end date', function () {
    $s = PopupSettings::fromProps(['show_on' => '/blog/*', 'hide_on' => '/blog/private*', 'end' => '2030-01-01 00:00']);

    expect($s->renderableAt('/blog/post/', 0))->toBeTrue()
        ->and($s->renderableAt('/blog/private-post/', 0))->toBeFalse()
        ->and($s->renderableAt('/about/', 0))->toBeFalse()
        ->and($s->renderableAt('/blog/post/', (int) strtotime('2030-01-02')))->toBeFalse();
});

it('passes devices and schedule to the browser', function () {
    $s = PopupSettings::fromProps(['device_mobile' => false, 'start' => '2030-01-01 10:00', 'end' => 'not a date']);
    $config = $s->toConfig();

    expect($config['devices'])->toBe(['desktop', 'tablet'])
        ->and($config['start'])->toBe(strtotime('2030-01-01 10:00') * 1000)
        ->and($config['end'])->toBeNull();
});

it('never renders a popup with no device selected', function () {
    $s = PopupSettings::fromProps(['device_desktop' => false, 'device_tablet' => false, 'device_mobile' => false]);

    expect($s->renderableAt('/', 0))->toBeFalse();
});

it('accepts the M3 triggers and layouts', function () {
    foreach (['exit', 'visible', 'idle', 'event'] as $trigger) {
        expect(PopupSettings::fromProps(['trigger' => $trigger])->trigger)->toBe($trigger);
    }

    expect(PopupSettings::fromProps(['layout' => 'fullscreen'])->isModal())->toBeTrue()
        ->and(PopupSettings::fromProps(['layout' => 'slide-in-left'])->isModal())->toBeFalse()
        ->and(PopupSettings::fromProps(['layout' => 'slide-in-right'])->toConfig()['modal'])->toBeFalse();
});

it('validates event names and clamps inactivity', function () {
    expect(PopupSettings::fromProps(['event' => 'wpcf7mailsent'])->event)->toBe('wpcf7mailsent')
        ->and(PopupSettings::fromProps(['event' => 'popups:form.sent'])->event)->toBe('popups:form.sent')
        ->and(PopupSettings::fromProps(['event' => 'x"><script>'])->event)->toBe('')
        ->and(PopupSettings::fromProps(['event' => '1abc'])->event)->toBe('')
        ->and(PopupSettings::fromProps(['idle' => 0])->idle)->toBe(1)
        ->and(PopupSettings::fromProps([])->idle)->toBe(30);
});

it('reads Start/End as wall-clock times in the site timezone', function () {
    $saoPaulo = new DateTimeZone('America/Sao_Paulo'); // UTC-3, no DST since 2019
    $s = PopupSettings::fromProps(['start' => '2030-01-01 10:00', 'end' => '2030-01-02 00:00'], $saoPaulo);

    expect($s->start)->toBe((new DateTimeImmutable('2030-01-01 13:00', new DateTimeZone('UTC')))->getTimestamp())
        ->and($s->end)->toBe((new DateTimeImmutable('2030-01-02 03:00', new DateTimeZone('UTC')))->getTimestamp())
        ->and(PopupSettings::fromProps(['start' => '2030-01-01 10:00'], new DateTimeZone('UTC'))->start)
        ->toBe((new DateTimeImmutable('2030-01-01 10:00', new DateTimeZone('UTC')))->getTimestamp());
});

it('applies the audience rule on the server', function () {
    $guests = PopupSettings::fromProps(['audience' => 'guests']);
    $members = PopupSettings::fromProps(['audience' => 'members']);
    $anyone = PopupSettings::fromProps(['audience' => 'nonsense']);

    expect($guests->renderableAt('/', 0, false))->toBeTrue()
        ->and($guests->renderableAt('/', 0, true))->toBeFalse()
        ->and($members->renderableAt('/', 0, false))->toBeFalse()
        ->and($members->renderableAt('/', 0, true))->toBeTrue()
        ->and($anyone->audience)->toBe('everyone')
        ->and($anyone->renderableAt('/', 0, true))->toBeTrue();
});

it('passes analytics and normalised country lists to the browser', function () {
    $config = PopupSettings::fromProps(['analytics' => true, 'countries_show' => " br, pt\nde;BRA x1 br", 'countries_hide' => 'us'])->toConfig();

    expect($config['analytics'])->toBeTrue()
        ->and($config['countries'])->toBe(['show' => ['BR', 'PT', 'DE'], 'hide' => ['US']])
        ->and(PopupSettings::fromProps([])->toConfig()['analytics'])->toBeFalse();
});

it('keeps existing popup keys when the M5 settings change', function () {
    expect(PopupSettings::fromProps(['title' => 'A', 'analytics' => true, 'audience' => 'members', 'countries_show' => 'BR'])->key)
        ->toBe(PopupSettings::fromProps(['title' => 'A'])->key);
});

it('limits members-only popups to roles, case-insensitively', function () {
    $s = PopupSettings::fromProps(['audience' => 'members', 'roles' => ' Customer,editor ']);

    expect($s->roles)->toBe(['customer', 'editor'])
        ->and($s->renderableAt('/', 0, true, ['subscriber', 'CUSTOMER']))->toBeTrue()
        ->and($s->renderableAt('/', 0, true, ['subscriber']))->toBeFalse()
        ->and($s->renderableAt('/', 0, true, []))->toBeFalse()
        ->and($s->renderableAt('/', 0, false, ['customer']))->toBeFalse()
        ->and(PopupSettings::fromProps(['audience' => 'members'])->renderableAt('/', 0, true, []))->toBeTrue()
        ->and(PopupSettings::fromProps(['audience' => 'everyone', 'roles' => 'editor'])->renderableAt('/', 0, false))->toBeTrue();
});

it('applies Joomla menu item rules, and ignores them without menu items', function () {
    $s = PopupSettings::fromProps(['menu_show' => '101, 205 x -3 0', 'menu_hide' => '205']);

    expect($s->menuShow)->toBe([101, 205])
        ->and($s->renderableAt('/', 0, false, [], 101))->toBeTrue()
        ->and($s->renderableAt('/', 0, false, [], 205))->toBeFalse()
        ->and($s->renderableAt('/', 0, false, [], 0))->toBeFalse()
        ->and($s->renderableAt('/', 0, false, [], null))->toBeTrue()
        ->and(PopupSettings::fromProps(['menu_hide' => '7'])->renderableAt('/', 0, false, [], 0))->toBeTrue()
        ->and(PopupSettings::fromProps(['menu_show' => ['101', 205, '', 'x', ['nested']]])->menuShow)->toBe([101, 205]);
});

it('passes priority and skip-if-shown to the browser, clamped and without changing the key', function () {
    $config = PopupSettings::fromProps(['title' => 'A', 'priority' => '7', 'skip_if_shown' => true])->toConfig();

    expect($config['priority'])->toBe(7)
        ->and($config['skipIfShown'])->toBeTrue()
        ->and(PopupSettings::fromProps(['priority' => 9999])->priority)->toBe(100)
        ->and(PopupSettings::fromProps(['priority' => -9999])->priority)->toBe(-100)
        ->and(PopupSettings::fromProps(['priority' => ''])->priority)->toBe(0)
        ->and(PopupSettings::fromProps([])->toConfig()['skipIfShown'])->toBeFalse()
        ->and(PopupSettings::fromProps(['title' => 'A', 'priority' => 5, 'skip_if_shown' => true])->key)
        ->toBe(PopupSettings::fromProps(['title' => 'A'])->key);
});

it('applies content type, category/tag and language rules on the server', function () {
    $post = new Popups\Page('post', ['news', 'black-friday'], 'pt_br');
    $at = static fn(array $props, ?Popups\Page $page): bool => PopupSettings::fromProps($props)->renderableAt('/x', 0, page: $page);

    expect($at(['types_show' => 'Post, product'], $post))->toBeTrue()
        ->and($at(['types_show' => 'page'], $post))->toBeFalse()
        ->and($at(['types_hide' => 'post'], $post))->toBeFalse()
        ->and($at(['terms_show' => 'sale black-friday'], $post))->toBeTrue()
        ->and($at(['terms_show' => 'sale'], $post))->toBeFalse()
        ->and($at(['terms_hide' => 'NEWS'], $post))->toBeFalse()
        ->and($at(['languages' => 'pt'], $post))->toBeTrue()
        ->and($at(['languages' => 'pt-BR'], $post))->toBeTrue()
        ->and($at(['languages' => 'pt_PT, en'], $post))->toBeFalse()
        // Unknown context: a "show" list fails, a "hide" list passes.
        ->and($at(['types_show' => 'post'], new Popups\Page()))->toBeFalse()
        ->and($at(['types_hide' => 'post', 'terms_hide' => 'news'], new Popups\Page()))->toBeTrue()
        ->and($at(['languages' => 'en'], new Popups\Page()))->toBeFalse()
        // No page passed: the content rules are ignored.
        ->and($at(['types_show' => 'page'], null))->toBeTrue();
});

it('keeps existing popup keys when content rules change, and drops junk', function () {
    $s = PopupSettings::fromProps(['title' => 'A', 'types_show' => 'post, <script>', 'languages' => 'pt-BR, ??']);

    expect($s->key)->toBe(PopupSettings::fromProps(['title' => 'A'])->key)
        ->and($s->typesShow)->toBe(['post'])
        ->and($s->languages)->toBe(['pt_br']);
});

it('passes the 0.3 settings to the browser without changing the key', function () {
    $base = PopupSettings::fromProps(['title' => 'A']);
    $s = PopupSettings::fromProps([
        'title' => 'A',
        'mobile_safe' => true,
        'ab_test' => ' Newsletter Offer! ',
        'ab_weight' => '300',
        'sources_show' => "UTM_Source = Newsletter\nreferrer=google.com, utm_campaign=bf-*\nnope=x\nutm_medium=\nutm_source=newsletter",
        'sources_hide' => 'gclid=*',
    ]);
    $config = $s->toConfig();

    expect($s->key)->toBe($base->key)
        ->and($config['mobileSafe'])->toBeTrue()
        ->and($config['test'])->toBe('newsletter-offer')
        ->and($config['weight'])->toBe(PopupSettings::MAX_WEIGHT)
        ->and($config['sources'])->toBe([
            'show' => [['utm_source', 'newsletter'], ['referrer', 'google.com'], ['utm_campaign', 'bf-*']],
            'hide' => [['gclid', '*']],
        ]);
});

it('defaults the 0.3 settings to off, and keeps Google-safe mode for modal layouts only', function () {
    $config = PopupSettings::fromProps([])->toConfig();

    expect($config['mobileSafe'])->toBeFalse()
        ->and($config['test'])->toBe('')
        ->and($config['weight'])->toBe(1)
        ->and($config['sources'])->toBe(['show' => [], 'hide' => []])
        ->and(PopupSettings::fromProps(['ab_weight' => '0'])->toConfig()['weight'])->toBe(1)
        ->and(PopupSettings::fromProps(['ab_weight' => ''])->toConfig()['weight'])->toBe(1)
        ->and(PopupSettings::fromProps(['mobile_safe' => true, 'layout' => 'fullscreen'])->toConfig()['mobileSafe'])->toBeTrue()
        ->and(PopupSettings::fromProps(['mobile_safe' => true, 'layout' => 'bar-bottom'])->toConfig()['mobileSafe'])->toBeFalse();
});

it('tells a category from a tag with the same slug through the picked `taxonomy:slug` values', function () {
    // What Page gives a post in the category "news" (WordPress), and a Joomla article in category 12 tagged 7.
    $wp = new Popups\Page('post', ['news', 'category:news'], 'en');
    $joomla = new Popups\Page('article', ['12', 'news', 'category:12', '7', 'summer', 'tag:7'], 'en');
    $at = static fn(array $props, Popups\Page $page): bool => PopupSettings::fromProps($props)->renderableAt('/x', 0, page: $page);

    expect($at(['terms_show_list' => ['category:news']], $wp))->toBeTrue()
        ->and($at(['terms_show_list' => ['post_tag:news']], $wp))->toBeFalse()
        ->and($at(['terms_hide_list' => ['post_tag:news']], $wp))->toBeTrue()
        // Text typed in older versions still matches any taxonomy.
        ->and($at(['terms_show' => 'news'], $wp))->toBeTrue()
        ->and($at(['terms_show_list' => ['category:12']], $joomla))->toBeTrue()
        ->and($at(['terms_show_list' => ['tag:12']], $joomla))->toBeFalse()
        ->and($at(['terms_show_list' => ['tag:7']], $joomla))->toBeTrue()
        ->and($at(['terms_show_list' => ['category:7']], $joomla))->toBeFalse();
});

it('reads the 0.5 pick lists together with text typed in older versions', function () {
    $post = new Popups\Page('post', ['news'], 'pt_br', 12);
    $at = static fn(array $props, ?Popups\Page $page = null): bool => PopupSettings::fromProps($props)->renderableAt('/x', 0, page: $page ?? $post);

    expect($at(['types_show_list' => ['page', 'post']]))->toBeTrue()
        ->and($at(['types_show_list' => ['page']]))->toBeFalse()
        // The list and the old text add up.
        ->and($at(['types_show_list' => ['page'], 'types_show' => 'post']))->toBeTrue()
        ->and($at(['types_hide_list' => ['post']]))->toBeFalse()
        ->and($at(['terms_show_list' => ['news']]))->toBeTrue()
        ->and($at(['terms_hide_list' => ['sale'], 'terms_hide' => 'news']))->toBeFalse()
        ->and($at(['languages_list' => ['pt_BR']]))->toBeTrue()
        ->and($at(['languages_list' => ['en_US']]))->toBeFalse()
        // An empty list (the picker's default) is no rule.
        ->and($at(['types_show_list' => [], 'terms_show_list' => [], 'languages_list' => []]))->toBeTrue();

    $members = ['audience' => 'members'];
    expect(PopupSettings::fromProps($members + ['roles_list' => ['editor', '8']])->renderableAt('/', 0, true, ['8']))->toBeTrue()
        ->and(PopupSettings::fromProps($members + ['roles_list' => ['editor'], 'roles' => 'Super Users'])->renderableAt('/', 0, true, ['Super Users']))->toBeTrue()
        ->and(PopupSettings::fromProps($members + ['roles_list' => ['editor']])->renderableAt('/', 0, true, ['author']))->toBeFalse();
});

it('shows on the pages picked or on matching URLs, and lets either hide list win', function () {
    $at = static fn(array $props, string $path, ?int $id): bool => PopupSettings::fromProps($props)->renderableAt($path, 0, page: new Popups\Page('page', [], null, $id));

    expect($at(['pages_show' => ['12', '15']], '/about/', 12))->toBeTrue()
        ->and($at(['pages_show' => ['12']], '/contact/', 13))->toBeFalse()
        // A page or a URL pattern: either one is enough.
        ->and($at(['pages_show' => ['12'], 'show_on' => '/blog/*'], '/blog/hello/', 40))->toBeTrue()
        ->and($at(['pages_show' => ['12'], 'show_on' => '/blog/*'], '/shop/', 41))->toBeFalse()
        // Hide lists win over both.
        ->and($at(['pages_show' => ['12'], 'hide_on' => '/about*'], '/about/', 12))->toBeFalse()
        ->and($at(['show_on' => '/about*', 'pages_hide' => ['12']], '/about/', 12))->toBeFalse()
        ->and($at(['pages_hide' => ['12']], '/other/', 13))->toBeTrue()
        // No page id (archive, search): only the URL patterns can match.
        ->and($at(['pages_show' => ['12']], '/category/news/', null))->toBeFalse()
        ->and($at(['pages_show' => ['12'], 'show_on' => '/category/*'], '/category/news/', null))->toBeTrue()
        // Without page rules nothing changes.
        ->and($at(['show_on' => '/about*'], '/about/', 12))->toBeTrue()
        ->and($at([], '/anything/', null))->toBeTrue();
});

it('names the popup after the builder node name unless an older accessible name is set', function () {
    expect(PopupSettings::withName([], 'Newsletter offer')['title'])->toBe('Newsletter offer')
        ->and(PopupSettings::withName(['title' => ''], '  Summer sale ')['title'])->toBe('Summer sale')
        // A name typed before 0.5 (prop "title") wins while it holds text.
        ->and(PopupSettings::withName(['title' => 'Old name'], 'New name')['title'])->toBe('Old name')
        ->and(PopupSettings::withName([], null))->toBe([])
        ->and(PopupSettings::withName([], '   '))->toBe([])
        ->and(PopupSettings::withName([], ['not', 'text']))->toBe([])
        // The key comes from the name when no "Popup key" is set.
        ->and(PopupSettings::fromProps(PopupSettings::withName([], 'We are hiring'))->key)->toBe('popups-we-are-hiring');
});

it('derives the same key from a custom key and from a name, without iconv differences', function () {
    expect(PopupSettings::fromProps(['popup_key' => 'Promoção'])->key)->toBe('popups-promocao')
        ->and(PopupSettings::fromProps(['title' => 'Promoção'])->key)->toBe('popups-promocao')
        ->and(PopupSettings::fromProps(['title' => 'Große Äpfel'])->key)->toBe('popups-grosse-apfel')
        ->and(PopupSettings::fromProps(['popup_key' => 'black-friday'])->key)->toBe('popups-black-friday');
});

it('reads the 0.6 settings: auto-close, hover, weekly schedule and chain', function () {
    $s = PopupSettings::fromProps([
        'trigger' => 'hover',
        'auto_close' => '8',
        'weekdays' => 'custom',
        'weekday_mon' => true,
        'weekday_wed' => '1',
        'weekday_sun' => true,
        'hours_from' => '9:30',
        'hours_to' => '18:00',
        'chain' => '#Thank you',
        'chain_on' => 'convert',
    ], new DateTimeZone('Europe/Berlin'));
    $config = $s->toConfig();

    expect($s->trigger)->toBe('hover')
        ->and($config['autoClose'])->toBe(8)
        ->and($config['week'])->toBe(['days' => [1, 3, 7], 'from' => 570, 'to' => 1080, 'tz' => 'Europe/Berlin'])
        ->and($config['chain'])->toBe('popups-thank-you')
        ->and($config['chainOn'])->toBe('convert');
});

it('treats an empty or full week and bad times as no weekly limit', function () {
    $none = PopupSettings::fromProps(['weekdays' => 'custom', 'hours_from' => '25:00', 'hours_to' => 'noon']);
    $all = PopupSettings::fromProps(['weekdays' => 'custom'] + array_fill_keys(array_map(fn($d) => "weekday_{$d}", PopupSettings::WEEKDAYS), true));

    expect($none->toConfig()['week'])->toBeNull()
        ->and($all->toConfig()['week'])->toBeNull()
        ->and(PopupSettings::fromProps(['weekdays' => 'weekend'])->toConfig()['week']['days'])->toBe([6, 7])
        ->and(PopupSettings::fromProps(['chain' => 'popups-thanks-2'])->chain)->toBe('popups-thanks-2')
        ->and(PopupSettings::fromProps(['chain_on' => 'open', 'auto_close' => -3])->toConfig())
        ->toMatchArray(['chainOn' => 'close', 'autoClose' => 0, 'chain' => '']);
});

it('reads the external link warning only for that trigger', function () {
    $config = PopupSettings::fromProps([
        'title' => 'Leaving',
        'trigger' => 'external',
        'external_allow' => "https://www.Partner.com/shop\nshop.example.org, not a host\n\nwww.partner.com\nbad_host.com\nlocalhost",
        'external_continue' => ' Go on ',
    ])->toConfig();

    expect($config['trigger'])->toBe('external')
        ->and($config['frequency'])->toBe('session')
        ->and($config['external'])->toBe(['allow' => ['partner.com', 'shop.example.org'], 'continue' => 'Go on', 'stay' => ''])
        ->and(PopupSettings::fromProps(['trigger' => 'delay', 'external_allow' => 'partner.com'])->toConfig()['external'])->toBeNull();
});

it('caps the external allow list and the button texts', function () {
    $many = implode("\n", array_map(static fn(int $i): string => "site{$i}.com", range(1, 80)));
    $settings = PopupSettings::fromProps(['trigger' => 'external', 'external_allow' => $many, 'external_stay' => str_repeat('é', 200)]);

    expect($settings->externalAllow)->toHaveCount(50)
        ->and(mb_strlen($settings->externalStay))->toBe(80);
});
