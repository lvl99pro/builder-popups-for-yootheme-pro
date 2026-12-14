<?php

declare(strict_types=1);

namespace Popups;

use YOOtheme\Config;

use function YOOtheme\app;

/**
 * Translations: one JSON file per locale in `languages/`, keyed by the English text, the same
 * format as YOOtheme's own customizer files. The customizer reads them through YOOtheme's
 * Translator (builder labels); PHP output (site, admin pages) through `t()`.
 *
 * Sites can add or correct translations without editing the plugin: a file with the same name in
 * an override directory (outside the plugin folder, so updates keep it) is read after the bundled
 * one, and its strings win.
 */
final class I18n
{
    /** @var array<string, array<string, string>> */
    private static array $strings = [];

    /** @var list<string> */
    private static array $overrides = [];

    public static function directory(): string
    {
        return \dirname(__DIR__) . '/languages';
    }

    /** Adds a site-owned directory of `<locale>.json` files, read after the bundled ones. */
    public static function addDirectory(string $directory): void
    {
        $directory = rtrim($directory, '/\\');
        if ($directory !== '' && !\in_array($directory, self::$overrides, true)) {
            self::$overrides[] = $directory;
            self::$strings = [];
        }
    }

    /** Forgets the override directories (tests). */
    public static function reset(): void
    {
        self::$overrides = [];
        self::$strings = [];
    }

    /** The bundled file for a locale such as `pt_BR`, or null when there is none. */
    public static function file(string $locale): ?string
    {
        return self::files($locale)[0] ?? null;
    }

    /**
     * Every file for a locale, bundled first, then the overrides in the order they were added.
     * When the plugin ships none for the locale, the list starts with an override.
     *
     * @return list<string>
     */
    public static function files(string $locale): array
    {
        if (preg_match('/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', $locale) !== 1) {
            return [];
        }

        $files = [];
        foreach ([self::directory(), ...self::$overrides] as $directory) {
            $file = "{$directory}/{$locale}.json";
            if (is_file($file)) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /** @return array<string, string> */
    public static function strings(string $locale): array
    {
        if (!isset(self::$strings[$locale])) {
            $strings = [];
            foreach (self::files($locale) as $file) {
                $data = json_decode((string) file_get_contents($file), true);
                if (\is_array($data)) {
                    $strings = array_replace($strings, array_filter($data, 'is_string'));
                }
            }
            self::$strings[$locale] = $strings;
        }

        return self::$strings[$locale];
    }

    /**
     * Translates `$text` into the site's current locale; `%name%` placeholders are replaced
     * with `$parameters` after translation. The result is NOT escaped.
     *
     * @param array<string, string|int> $parameters
     */
    public static function t(string $text, array $parameters = [], ?string $locale = null): string
    {
        $locale ??= self::locale();
        $translated = self::strings($locale)[$text] ?? $text;

        return $parameters === [] ? $translated : strtr($translated, array_map('strval', $parameters));
    }

    private static function locale(): string
    {
        try {
            return (string) app(Config::class)->get('locale.code', 'en_GB');
        } catch (\Throwable) {
            return 'en_GB';
        }
    }
}
