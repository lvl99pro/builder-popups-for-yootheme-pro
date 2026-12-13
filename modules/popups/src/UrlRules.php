<?php

declare(strict_types=1);

namespace Popups;

/**
 * "Show on" / "Hide on" URL rules, evaluated on the server before a popup is rendered.
 *
 * Safe under page cache: the result depends only on the URL, which is the cache key. One pattern
 * per line; `*` matches anything; full URLs are reduced to their path; matching ignores case and a
 * trailing slash. Lines starting with `#` are comments.
 */
final class UrlRules
{
    /** @var list<string> */
    private array $show;

    /** @var list<string> */
    private array $hide;

    public function __construct(string $show, string $hide)
    {
        $this->show = self::parse($show);
        $this->hide = self::parse($hide);
    }

    public function isEmpty(): bool
    {
        return $this->show === [] && $this->hide === [];
    }

    /** Empty "show on" means everywhere; "hide on" always wins. */
    public function allows(string $path): bool
    {
        return !$this->hides($path) && ($this->show === [] || $this->shows($path));
    }

    /** Whether there is at least one "show on" pattern. */
    public function hasShow(): bool
    {
        return $this->show !== [];
    }

    /** A "hide on" pattern matches the path. */
    public function hides(string $path): bool
    {
        return $this->matchesAny($this->hide, self::normalise($path));
    }

    /** A "show on" pattern matches the path (false when there is none). */
    public function shows(string $path): bool
    {
        return $this->matchesAny($this->show, self::normalise($path));
    }

    /** @param list<string> $patterns */
    private function matchesAny(array $patterns, string $path): bool
    {
        foreach ($patterns as $pattern) {
            if (self::matches($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /** Path of the current request, from a raw REQUEST_URI. */
    public static function pathFromRequestUri(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? rawurldecode($path) : '/';
    }

    /** @return list<string> */
    private static function parse(string $lines): array
    {
        $patterns = [];

        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $line)) {
                $line = (string) (parse_url($line, PHP_URL_PATH) ?? '/');
            }

            // The request path is percent-decoded (pathFromRequestUri); a URL copied from the
            // browser keeps `/caf%C3%A9/`: decode it too, or the two never match.
            $patterns[] = self::normalise(rawurldecode($line));
        }

        return $patterns;
    }

    private static function normalise(string $path): string
    {
        $path = '/' . ltrim(strtolower($path), '/');

        return $path === '/' ? $path : rtrim($path, '/');
    }

    private static function matches(string $pattern, string $path): bool
    {
        $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#';

        return preg_match($regex, $path) === 1;
    }
}
