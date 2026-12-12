<?php

declare(strict_types=1);

namespace Popups;

/**
 * Answers the Popup element's live pick lists (field type `popups-picker`): out of the choices a
 * CMS adapter builds on each request, the ones matching what the editor typed, plus the ones
 * already picked (so their labels show). Optgroups are flattened; the group goes to `group`.
 */
final class OptionSearch
{
    public const SOURCES = ['pages', 'types', 'terms', 'languages', 'roles'];

    private const LIMIT = 50;

    private const MAX_SEARCH = 100;

    /**
     * The route's answer. `$build(source, search, picked)` returns that source's choices (a CMS
     * adapter may already narrow them by the search); a failing adapter answers with no choices.
     * Query: `source`, `search`, `picked` (a JSON array of strings).
     *
     * @param callable(string, string, list<string>): list<array<string, mixed>> $build
     *
     * @return list<array{text: string, value: string, group?: string}>
     */
    public static function answer(callable $build, mixed $source, mixed $search, mixed $picked): array
    {
        $source = self::string($source);
        if (!in_array($source, self::SOURCES, true)) {
            return [];
        }

        $search = mb_substr(trim(self::string($search)), 0, self::MAX_SEARCH);
        $decoded = is_string($picked) ? json_decode($picked, true) : null;
        $values = is_array($decoded) ? array_slice(array_values(array_filter($decoded, 'is_string')), 0, 500) : [];

        try {
            $options = $build($source, $search, $values);
        } catch (\Throwable) {
            $options = [];
        }

        return self::filter([$source => $options], $source, $search, $values);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $lists the adapter's lists, keyed by source
     * @param list<string> $picked values already picked
     *
     * @return list<array{text: string, value: string, group?: string}>
     */
    public static function filter(array $lists, string $source, string $search, array $picked = []): array
    {
        if (!in_array($source, self::SOURCES, true)) {
            return [];
        }

        $search = mb_substr(trim($search), 0, self::MAX_SEARCH);
        $found = [];
        $known = [];

        foreach (self::flatten($lists[$source] ?? []) as $option) {
            $isPicked = in_array($option['value'], $picked, true);
            $matches = $search === ''
                || mb_stripos($option['text'], $search) !== false
                || mb_stripos($option['value'], $search) !== false;

            if ($isPicked) {
                $known[] = $option;
            } elseif ($matches && count($found) < self::LIMIT) {
                $found[] = $option;
            }
        }

        return [...$known, ...$found];
    }

    /**
     * @param list<array<string, mixed>> $options
     *
     * @return list<array{text: string, value: string, group?: string}>
     */
    private static function flatten(array $options, ?string $group = null): array
    {
        $flat = [];

        foreach ($options as $option) {
            if (isset($option['options']) && is_array($option['options'])) {
                /** @var list<array<string, mixed>> $children */
                $children = array_values($option['options']);
                $flat = [...$flat, ...self::flatten($children, self::string($option['label'] ?? ''))];
                continue;
            }

            if (!isset($option['value'])) {
                continue;
            }

            $item = ['text' => self::string($option['text'] ?? $option['value']), 'value' => self::string($option['value'])];
            if ($group !== null) {
                $item['group'] = $group;
            }
            $flat[] = $item;
        }

        return $flat;
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
