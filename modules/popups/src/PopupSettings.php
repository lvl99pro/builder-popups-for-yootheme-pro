<?php

declare(strict_types=1);

namespace Popups;

/**
 * Normalised popup behaviour, built from the builder element's props.
 *
 * Everything the browser runtime needs is in toConfig(); nothing here touches the CMS, so the
 * same class serves inline elements and (later) site-wide popups.
 */
final class PopupSettings
{
    public const MAX_PRIORITY = 100;
    public const MAX_WEIGHT = 100;
    /** Traffic-source rule names: campaign parameters and the referrer host. */
    public const SOURCE_NAME = '/^(utm_[a-z]+|gclid|fbclid|msclkid|ttclid|ref|referrer)$/';
    public const LAYOUTS = ['modal', 'fullscreen', 'bar-bottom', 'bar-top', 'slide-in-right', 'slide-in-left'];
    public const TRIGGERS = ['load', 'delay', 'scroll', 'click', 'exit', 'visible', 'idle', 'event', 'hover', 'external'];
    public const FREQUENCIES = ['always', 'session', 'days'];
    public const WIDTHS = ['small', 'default', 'large', 'expand'];
    public const DEVICES = ['desktop', 'tablet', 'mobile'];
    /** everyone | guests (not logged in) | members (logged in) */
    public const AUDIENCES = ['everyone', 'guests', 'members'];
    /** "Then open" another popup: when this one closes, or only after a conversion. */
    public const CHAIN_ON = ['close', 'convert'];
    /** Builder checkbox suffixes for "Days of the week", ISO-8601 order (1 = Monday). */
    public const WEEKDAYS = [1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat', 7 => 'sun'];

    private const MAX_DELAY = 3600;
    private const MAX_DAYS = 365;
    private const EVENT_NAME = '/^[A-Za-z][\w:.-]{0,60}$/';
    private const MAX_ALLOWED_SITES = 50;
    private const MAX_BUTTON_TEXT = 80;

    /**
     * @param string $key storage key for frequency caps; stable across content edits
     */
    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $layout,
        public readonly string $width,
        public readonly bool $closeButton,
        public readonly bool $backdropClose,
        public readonly string $trigger,
        public readonly int $delay,
        public readonly int $scroll,
        public readonly string $selector,
        public readonly string $frequency,
        public readonly int $days,
        public readonly int $idle,
        /** DOM event name for the "event" trigger; '' when invalid or unused */
        public readonly string $event,
        public readonly UrlRules $urls,
        /** @var list<string> devices the popup may open on (evaluated in the browser) */
        public readonly array $devices,
        /** Unix time; null = no limit. Evaluated in the browser (cached pages may be stale). */
        public readonly ?int $start,
        public readonly ?int $end,
        public readonly string $audience = 'everyone',
        /** Report open/close/convert to the site's own analytics tool (browser, consent-gated). */
        public readonly bool $analytics = false,
        /** @var list<string> ISO 3166-1 alpha-2 codes; evaluated in the browser */
        public readonly array $countriesShow = [],
        /** @var list<string> */
        public readonly array $countriesHide = [],
        /** @var list<string> lower-case role slugs / group names or ids; only with audience "members" */
        public readonly array $roles = [],
        /** @var list<int> Joomla menu item ids; ignored where the CMS has no menu items */
        public readonly array $menuShow = [],
        /** @var list<int> */
        public readonly array $menuHide = [],
        /** @var list<int> WordPress posts/pages picked in "Show on pages"; with "Show on URLs" either one is enough */
        public readonly array $pagesShow = [],
        /** @var list<int> */
        public readonly array $pagesHide = [],
        /** Modal popups only: higher opens first when several want to open (browser queue). */
        public readonly int $priority = 0,
        /** Modal popups only: do not open when another modal popup already opened on this page view. */
        public readonly bool $skipIfShown = false,
        /** @var list<string> content types (WordPress post types, Joomla views); lower case */
        public readonly array $typesShow = [],
        /** @var list<string> */
        public readonly array $typesHide = [],
        /** @var list<string> category / tag slugs (Joomla: aliases or ids); lower case */
        public readonly array $termsShow = [],
        /** @var list<string> */
        public readonly array $termsHide = [],
        /** @var list<string> normalised language codes (`pt`, `pt_br`) */
        public readonly array $languages = [],
        /** Modal popups only: on phones, automatic openings become a non-blocking bottom bar. */
        public readonly bool $mobileSafe = false,
        /** A/B test name (slug); popups with the same name are variations of one test. '' = none. */
        public readonly string $abTest = '',
        /** Share of visitors relative to the other variations (1–100). */
        public readonly int $abWeight = 1,
        /** @var list<array{0: string, 1: string}> [name, pattern] traffic-source rules; evaluated in the browser */
        public readonly array $sourcesShow = [],
        /** @var list<array{0: string, 1: string}> */
        public readonly array $sourcesHide = [],
        /** Seconds after which the open popup closes by itself; 0 = never. */
        public readonly int $autoClose = 0,
        /** @var list<int> ISO days of the week (1 = Monday) it may open on; [] = every day. Browser. */
        public readonly array $weekdays = [],
        /** Minutes after midnight, site time; null = no limit. "from" > "to" spans midnight. Browser. */
        public readonly ?int $hoursFrom = null,
        public readonly ?int $hoursTo = null,
        /** Zone of the weekly schedule (the site's): an IANA name or an offset such as "+02:00". */
        public readonly string $timezone = 'UTC',
        /** Key of the popup to open next ('' = none). */
        public readonly string $chain = '',
        public readonly string $chainOn = 'close',
        /** @var list<string> "Sites that never ask" (external link warning): bare host names. */
        public readonly array $externalAllow = [],
        /** Button texts of the external link warning; '' = the translated default. */
        public readonly string $externalContinue = '',
        public readonly string $externalStay = '',
    ) {}

    /**
     * The popup's name (0.5) is the builder node's own `name`, the one shown in the builder tree.
     * Popups saved before keep their "Accessible name" (`title` prop), which wins while it holds
     * text; otherwise the node name becomes `title`, the prop everything else reads.
     *
     * @param array<string, mixed> $props builder element props
     *
     * @return array<string, mixed>
     */
    public static function withName(array $props, mixed $name): array
    {
        if (self::text($props['title'] ?? '') === '' && \is_string($name) && trim($name) !== '') {
            $props['title'] = trim($name);
        }

        return $props;
    }

    /**
     * @param array<string, mixed> $props builder element props
     * @param \DateTimeZone|null $timezone zone of the Start/End dates (the site's; PHP's default when null)
     */
    public static function fromProps(array $props, ?\DateTimeZone $timezone = null): self
    {
        $label = self::text($props['title'] ?? '');
        $trigger = self::oneOf($props['trigger'] ?? null, self::TRIGGERS, 'delay');
        $selector = self::text($props['selector'] ?? '');

        // A click trigger without a selector could never open: fall back to a manual-only popup
        // (opened by [data-popups-open] links) by keeping trigger "click" and an empty selector.
        $frequency = $trigger === 'click'
            ? 'always'
            : self::oneOf($props['frequency'] ?? null, self::FREQUENCIES, 'session');

        $settings = [
            'layout' => self::oneOf($props['layout'] ?? null, self::LAYOUTS, 'modal'),
            'trigger' => $trigger,
            'delay' => self::clamp($props['delay'] ?? 3, 0, self::MAX_DELAY),
            'scroll' => self::clamp($props['scroll'] ?? 50, 0, 100),
            'selector' => $selector,
            'frequency' => $frequency,
            'days' => self::clamp($props['days'] ?? 7, 1, self::MAX_DAYS),
            'idle' => self::clamp($props['idle'] ?? 30, 1, self::MAX_DELAY),
            'event' => self::eventName($props['event'] ?? ''),
        ];

        return new self(
            key: self::key(self::text($props['popup_key'] ?? ''), $label),
            label: $label !== '' ? $label : 'Popup',
            layout: $settings['layout'],
            width: self::oneOf($props['width'] ?? null, self::WIDTHS, 'default'),
            closeButton: self::bool($props['close_button'] ?? true),
            backdropClose: self::bool($props['backdrop_close'] ?? true),
            trigger: $trigger,
            delay: $settings['delay'],
            scroll: $settings['scroll'],
            selector: $selector,
            frequency: $frequency,
            days: $settings['days'],
            idle: $settings['idle'],
            event: $settings['event'],
            urls: new UrlRules(self::text($props['show_on'] ?? ''), self::text($props['hide_on'] ?? '')),
            devices: array_values(array_filter(
                self::DEVICES,
                static fn(string $device): bool => self::bool($props["device_{$device}"] ?? true),
            )),
            start: self::time($props['start'] ?? null, $timezone),
            end: self::time($props['end'] ?? null, $timezone),
            audience: self::oneOf($props['audience'] ?? null, self::AUDIENCES, 'everyone'),
            analytics: self::bool($props['analytics'] ?? false),
            countriesShow: self::countries($props['countries_show'] ?? ''),
            countriesHide: self::countries($props['countries_hide'] ?? ''),
            roles: self::roles(self::picked($props['roles_list'] ?? null, $props['roles'] ?? '')),
            menuShow: self::ids($props['menu_show'] ?? ''),
            menuHide: self::ids($props['menu_hide'] ?? ''),
            pagesShow: self::ids($props['pages_show'] ?? ''),
            pagesHide: self::ids($props['pages_hide'] ?? ''),
            // Not part of the key: changing them must not reset the frequency caps.
            priority: is_numeric($props['priority'] ?? null) ? self::clamp($props['priority'], -self::MAX_PRIORITY, self::MAX_PRIORITY) : 0,
            skipIfShown: self::bool($props['skip_if_shown'] ?? false),
            // Since 0.5 these are pick lists (`*_list`); text typed in older versions still counts.
            typesShow: self::slugs(self::picked($props['types_show_list'] ?? null, $props['types_show'] ?? '')),
            typesHide: self::slugs(self::picked($props['types_hide_list'] ?? null, $props['types_hide'] ?? '')),
            termsShow: self::slugs(self::picked($props['terms_show_list'] ?? null, $props['terms_show'] ?? '')),
            termsHide: self::slugs(self::picked($props['terms_hide_list'] ?? null, $props['terms_hide'] ?? '')),
            languages: self::languages(self::picked($props['languages_list'] ?? null, $props['languages'] ?? '')),
            mobileSafe: self::bool($props['mobile_safe'] ?? false),
            abTest: self::abTest($props['ab_test'] ?? ''),
            abWeight: is_numeric($props['ab_weight'] ?? null) ? self::clamp($props['ab_weight'], 1, self::MAX_WEIGHT) : 1,
            sourcesShow: self::sources($props['sources_show'] ?? ''),
            sourcesHide: self::sources($props['sources_hide'] ?? ''),
            autoClose: self::clamp($props['auto_close'] ?? 0, 0, self::MAX_DELAY),
            weekdays: self::weekdays($props),
            hoursFrom: self::clock($props['hours_from'] ?? ''),
            hoursTo: self::clock($props['hours_to'] ?? ''),
            timezone: ($timezone ?? new \DateTimeZone(date_default_timezone_get()))->getName(),
            chain: self::chainKey($props['chain'] ?? ''),
            chainOn: self::oneOf($props['chain_on'] ?? null, self::CHAIN_ON, 'close'),
            externalAllow: self::hosts($props['external_allow'] ?? ''),
            externalContinue: mb_substr(self::text($props['external_continue'] ?? ''), 0, self::MAX_BUTTON_TEXT),
            externalStay: mb_substr(self::text($props['external_stay'] ?? ''), 0, self::MAX_BUTTON_TEXT),
        );
    }

    /**
     * Server-side decision, safe under page cache: URL rules (the URL is the cache key), an end
     * date already in the past, and the audience — page caches (WP Super Cache, Joomla's page
     * cache) and static exports never serve cached pages to logged-in visitors. Device, start
     * date and country are left to the browser.
     *
     * @param list<string> $roles the visitor's roles / groups (names or ids), any case
     * @param int|null $menuItem active Joomla menu item id (0 = none); null where there are no
     *                           menu items (WordPress): the menu rules are then ignored
     * @param Page|null $page what the page shows (content type, categories/tags, language); null
     *                        ignores the content rules. Unknown values fail a "show" list.
     */
    public function renderableAt(string $path, int $now, bool $loggedIn = false, array $roles = [], ?int $menuItem = null, ?Page $page = null): bool
    {
        if ($this->devices === [] || ($this->end !== null && $this->end <= $now)) {
            return false;
        }

        if (($this->audience === 'guests' && $loggedIn) || ($this->audience === 'members' && !$loggedIn)) {
            return false;
        }

        if ($this->audience === 'members' && $this->roles !== []) {
            $mine = array_map(static fn(string $role): string => strtolower(trim($role)), $roles);

            if (array_intersect($this->roles, $mine) === []) {
                return false;
            }
        }

        if ($menuItem !== null) {
            if (in_array($menuItem, $this->menuHide, true)) {
                return false;
            }

            if ($this->menuShow !== [] && !in_array($menuItem, $this->menuShow, true)) {
                return false;
            }
        }

        if ($page !== null && !$this->showsContent($page)) {
            return false;
        }

        return $this->showsLocation($path, $page?->id);
    }

    /**
     * Where: "Hide on pages" and "Hide on URLs" always win; then a page picked in "Show on pages"
     * or a "Show on URLs" pattern is enough (either one); with neither, everywhere.
     */
    private function showsLocation(string $path, ?int $pageId): bool
    {
        if (($pageId !== null && in_array($pageId, $this->pagesHide, true)) || $this->urls->hides($path)) {
            return false;
        }

        if ($this->pagesShow === []) {
            return !$this->urls->hasShow() || $this->urls->shows($path);
        }

        return ($pageId !== null && in_array($pageId, $this->pagesShow, true)) || $this->urls->shows($path);
    }

    private function showsContent(Page $page): bool
    {
        if ($this->typesShow !== [] && !in_array($page->type, $this->typesShow, true)) {
            return false;
        }

        if ($page->type !== null && in_array($page->type, $this->typesHide, true)) {
            return false;
        }

        if ($this->termsShow !== [] && array_intersect($page->terms, $this->termsShow) === []) {
            return false;
        }

        if (array_intersect($page->terms, $this->termsHide) !== []) {
            return false;
        }

        if ($this->languages === []) {
            return true;
        }

        // `pt` matches `pt_br` and `pt_pt`; `pt_br` matches only itself.
        foreach ($this->languages as $language) {
            if ($page->language !== null && ($page->language === $language || str_starts_with($page->language, $language . '_'))) {
                return true;
            }
        }

        return false;
    }

    /** Modal layouts block the page (showModal); bars and slide-ins leave it usable. */
    public function isModal(): bool
    {
        return in_array($this->layout, ['modal', 'fullscreen'], true);
    }

    /**
     * Data for the browser runtime. Only behaviour: no content, no secrets.
     *
     * @return array{key: string, layout: string, modal: bool, trigger: string, delay: int, scroll: int, selector: string, idle: int, event: string, frequency: string, days: int, backdropClose: bool, devices: list<string>, start: int|null, end: int|null, analytics: bool, countries: array{show: list<string>, hide: list<string>}, priority: int, skipIfShown: bool, mobileSafe: bool, test: string, weight: int, sources: array{show: list<array{0: string, 1: string}>, hide: list<array{0: string, 1: string}>}, autoClose: int, week: array{days: list<int>, from: int|null, to: int|null, tz: string}|null, chain: string, chainOn: string, external: array{allow: list<string>, continue: string, stay: string}|null}
     */
    public function toConfig(): array
    {
        return [
            'key' => $this->key,
            'layout' => $this->layout,
            'modal' => $this->isModal(),
            'trigger' => $this->trigger,
            'delay' => $this->delay,
            'scroll' => $this->scroll,
            'selector' => $this->selector,
            'idle' => $this->idle,
            'event' => $this->event,
            'frequency' => $this->frequency,
            'days' => $this->days,
            'backdropClose' => $this->backdropClose,
            'devices' => $this->devices,
            // Milliseconds, for Date.now() in the browser.
            'start' => $this->start !== null ? $this->start * 1000 : null,
            'end' => $this->end !== null ? $this->end * 1000 : null,
            'analytics' => $this->analytics,
            'countries' => ['show' => $this->countriesShow, 'hide' => $this->countriesHide],
            'priority' => $this->priority,
            'skipIfShown' => $this->skipIfShown,
            'mobileSafe' => $this->mobileSafe && $this->isModal(),
            'test' => $this->abTest,
            'weight' => $this->abWeight,
            'sources' => ['show' => $this->sourcesShow, 'hide' => $this->sourcesHide],
            'autoClose' => $this->autoClose,
            // Weekly schedule, read in the browser in the site's zone (cached pages); null = always.
            'week' => $this->weekdays === [] && $this->hoursFrom === null && $this->hoursTo === null ? null : [
                'days' => $this->weekdays,
                'from' => $this->hoursFrom,
                'to' => $this->hoursTo,
                'tz' => $this->timezone,
            ],
            'chain' => $this->chain,
            'chainOn' => $this->chainOn,
            // External link warning: sites that never ask, and the button texts ('' = default).
            'external' => $this->trigger !== 'external' ? null : [
                'allow' => $this->externalAllow,
                'continue' => $this->externalContinue,
                'stay' => $this->externalStay,
            ],
        ];
    }

    /**
     * "Sites that never ask": one per line or comma, typed as a domain or a URL
     * ("https://www.partner.com/shop" → "partner.com"). Lower case, without "www."; anything that
     * is not a host name is dropped.
     *
     * @return list<string>
     */
    private static function hosts(mixed $value): array
    {
        $hosts = [];

        foreach (preg_split('/[\s,]+/', self::text($value)) ?: [] as $entry) {
            $entry = strtolower(trim($entry));
            $host = str_contains($entry, '/') ? (string) parse_url(str_contains($entry, '://') ? $entry : "//{$entry}", PHP_URL_HOST) : $entry;
            $host = preg_replace('/^www\./', '', rtrim($host, '.')) ?? '';

            if (preg_match('/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $host) === 1) {
                $hosts[$host] = true;
            }
        }

        return array_slice(array_keys($hosts), 0, self::MAX_ALLOWED_SITES);
    }

    /**
     * "Days of the week": a preset (weekdays, weekend) or the custom checkboxes. All seven days, or
     * none ticked, mean every day.
     *
     * @param array<string, mixed> $props
     *
     * @return list<int>
     */
    private static function weekdays(array $props): array
    {
        $days = match ($props['weekdays'] ?? '') {
            'weekdays' => [1, 2, 3, 4, 5],
            'weekend' => [6, 7],
            'custom' => array_keys(array_filter(
                self::WEEKDAYS,
                static fn(string $day): bool => self::bool($props["weekday_{$day}"] ?? false),
            )),
            default => [],
        };

        return count($days) === 7 ? [] : $days;
    }

    /** "9:30" / "09:30" → 570 minutes after midnight; anything else (or empty) → null. */
    private static function clock(mixed $value): ?int
    {
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', self::text($value), $match) !== 1) {
            return null;
        }

        return (int) $match[1] * 60 + (int) $match[2];
    }

    /**
     * "Then open": the next popup's link as shown on its card ("#popups-thanks", "popups-thanks")
     * or just its key ("thanks", "Thank you"), made into the full key.
     */
    private static function chainKey(mixed $value): string
    {
        $slug = self::slug(ltrim(self::text($value), '#'));

        if ($slug === '') {
            return '';
        }

        return str_starts_with($slug, 'popups-') ? substr($slug, 0, 50) : 'popups-' . substr($slug, 0, 40);
    }

    /**
     * Key for the browser's frequency caps and for `#key` links.
     *
     * A user-set "Popup key" wins. Otherwise it comes from the popup's name, so the link is
     * readable, shown at once in the customizer, and stays the same while the popup's settings or
     * content are edited (until 0.4.0 it was a hash of name + settings and changed with every
     * edit). Changing the name or the key shows the popup again to everyone. A name with no Latin
     * letters or digits falls back to a hash of the name.
     */
    private static function key(string $custom, string $label): string
    {
        if ($custom !== '') {
            $slug = self::slug($custom);

            if ($slug !== '') {
                return 'popups-' . substr($slug, 0, 40);
            }
        }

        $name = $label !== '' ? $label : 'Popup';
        $slug = self::slug($name);

        return 'popups-' . ($slug !== '' ? substr($slug, 0, 40) : substr(hash('sha256', $name), 0, 12));
    }

    /**
     * "Promoção de Verão" → "promocao-de-verao", the same for a name and a custom key. Latin
     * letters with accents go through a fixed table, so the key (and the link and frequency
     * counters built on it) does not change with the server's iconv (glibc and musl transliterate
     * differently); iconv only handles what the table lacks, and anything left becomes "-".
     */
    private static function slug(string $text): string
    {
        $text = strtr($text, self::LATIN);
        $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;

        return trim(strtolower((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', is_string($ascii) ? $ascii : $text)), '-');
    }

    private const LATIN = [
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Æ' => 'AE', 'Ç' => 'C',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'Ð' => 'D', 'Ñ' => 'N', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ý' => 'Y', 'Þ' => 'TH', 'ß' => 'ss',
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'ð' => 'd', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'þ' => 'th', 'ÿ' => 'y',
        'Œ' => 'OE', 'œ' => 'oe', 'Š' => 'S', 'š' => 's', 'Ž' => 'Z', 'ž' => 'z', 'Ł' => 'L', 'ł' => 'l',
    ];

    /**
     * "BR, PT de" → ['BR', 'PT', 'DE']: ISO 3166-1 alpha-2 codes separated by commas, spaces or
     * new lines; anything else is dropped.
     *
     * @return list<string>
     */
    private static function countries(mixed $value): array
    {
        $codes = preg_split('/[\s,;]+/', strtoupper(self::text($value)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($codes, static fn(string $code): bool => preg_match('/^[A-Z]{2}$/', $code) === 1)));
    }

    /**
     * "Editor, customer" → ['editor', 'customer']: comma or new-line separated, lower-cased.
     *
     * @return list<string>
     */
    private static function roles(mixed $value): array
    {
        $roles = preg_split('/\s*[,\n]+\s*/', strtolower(self::text($value)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($roles));
    }

    /**
     * "post, page" / "Black-Friday 12" → ['post', 'page'] / ['black-friday', '12']: comma, space or
     * new-line separated, lower-cased; anything that is not a slug is dropped.
     *
     * @return list<string>
     */
    private static function slugs(mixed $value): array
    {
        $parts = preg_split('/[\s,;]+/', strtolower(self::text($value)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter($parts, static fn(string $s): bool => preg_match('/^[a-z0-9%_.-]+(:[a-z0-9%_.-]+)?$/', $s) === 1)));
    }

    /** "Newsletter Test" → 'newsletter-test'; '' when nothing is left. */
    private static function abTest(mixed $value): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower(self::text($value))), '-');

        return substr($slug, 0, 40);
    }

    /**
     * One rule per line, "name=pattern": `utm_source=newsletter`, `utm_campaign=bf-*`,
     * `referrer=google.com`, `gclid=*`. Names: utm_*, gclid, fbclid, msclkid, ttclid, ref, referrer.
     * Lower-cased; unknown names and empty patterns are dropped.
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function sources(mixed $value): array
    {
        $rules = [];

        foreach (preg_split('/[\r\n,]+/', strtolower(self::text($value)), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            [$name, $pattern] = array_map('trim', explode('=', $line, 2)) + [1 => ''];

            if (preg_match(self::SOURCE_NAME, $name) === 1 && $pattern !== '' && strlen($pattern) <= 100) {
                $rules[$name . '=' . $pattern] = [$name, $pattern];
            }
        }

        return array_values($rules);
    }

    /** @return list<string> */
    private static function languages(mixed $value): array
    {
        $parts = preg_split('/[\s,;]+/', self::text($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(array_map(Page::normaliseLanguage(...), $parts))));
    }

    /**
     * Menu item ids: the picker's list (["101", "205"]) or typed text ("101, 205") → [101, 205].
     *
     * @return list<int>
     */
    private static function ids(mixed $value): array
    {
        $parts = is_array($value)
            ? array_map(self::text(...), $value)
            : (preg_split('/[\s,;]+/', self::text($value), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $ids = array_map('intval', array_filter($parts, static fn(string $part): bool => ctype_digit($part)));

        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }

    private static function eventName(mixed $value): string
    {
        $name = self::text($value);

        return preg_match(self::EVENT_NAME, $name) === 1 ? $name : '';
    }

    /** @param list<string> $allowed */
    private static function oneOf(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    private static function clamp(mixed $value, int $min, int $max): int
    {
        $int = is_numeric($value) ? (int) $value : $min;

        return max($min, min($max, $int));
    }

    /**
     * A pick list (["post", "product"]) plus the text typed before 0.5 ("page, news") as one
     * new-line separated string, for the parsers above.
     */
    private static function picked(mixed $list, mixed $typed): string
    {
        $items = is_array($list) ? array_map(self::text(...), array_values($list)) : [];

        return trim(implode("\n", [...$items, self::text($typed)]));
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * Builder `datetime` values ("2030-01-01 10:00") are wall-clock times in the site's zone. The
     * core Countdown uses strtotime(), i.e. PHP's zone (UTC on WordPress); this reads them in the
     * site's zone instead, so "10:00" means 10:00 where the editor is.
     */
    private static function time(mixed $value, ?\DateTimeZone $timezone): ?int
    {
        $text = self::text($value);

        if ($text === '') {
            return null;
        }

        try {
            return (new \DateTimeImmutable($text, $timezone))->getTimestamp();
        } catch (\Exception) {
            return null;
        }
    }

    private static function bool(mixed $value): bool
    {
        return !in_array($value, [false, 0, '0', '', 'false', null], true);
    }
}
