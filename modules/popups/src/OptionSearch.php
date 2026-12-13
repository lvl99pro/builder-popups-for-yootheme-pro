<?php

declare(strict_types=1);

namespace Popups;

/**
 * Answers the Popup element's pick lists (field type `popups-picker`, route popups/options):
 * out of the choices a CMS adapter builds for one source, the ones matching what the editor typed
 * (at most LIMIT, with `more` telling the field to ask for a narrower search), plus the values
 * asked by name (`picked`, sent in batches by the field). Optgroups are flattened into `group`.
 *
 * An option: `text` (the name, with its parents: "Pricing › About"), `value` (what is stored and
 * compared on the site), optional `hint` (the id, shown faded so equal names can be told apart)
 * and `group`.
 */
final class OptionSearch
{
    public const SOURCES = ['pages', 'types', 'terms', 'languages', 'roles', 'menu'];

    /** Matches per answer. Adapters fetch LIMIT + 1 so that `more` can be told. */
    public const LIMIT = 50;

    /** Values asked by name in one request (the field sends batches of 200). */
    public const MAX_PICKED = 1000;

    private const MAX_SEARCH = 100;

    /**
     * The route's answer. `$build(source, search, picked)` returns that source's choices (an
     * adapter may already narrow them by the search); a failing adapter answers no choices and is
     * logged through `$log` (one structured line, no personal data).
     *
     * @param callable(string, string, list<string>): list<array<string, mixed>> $build
     * @param (callable(string): void)|null $log
     *
     * @return array{options: list<array{text: string, value: string, hint?: string, group?: string}>, more: bool}
     */
    public static function answer(callable $build, mixed $source, mixed $search, mixed $picked, ?callable $log = null): array
    {
        $source = self::string($source);
        if (!in_array($source, self::SOURCES, true)) {
            return ['options' => [], 'more' => false];
        }

        $search = mb_substr(trim(self::string($search)), 0, self::MAX_SEARCH);
        $values = self::values($picked);

        try {
            $options = $build($source, $search, $values);
        } catch (\Throwable $e) {
            if ($log !== null) {
                $log(sprintf(
                    'popups event=options.failed source=%s search_length=%d picked=%d error="%s"',
                    $source,
                    mb_strlen($search),
                    count($values),
                    addcslashes(get_class($e) . ': ' . $e->getMessage(), '"\\'),
                ));
            }
            $options = [];
        }

        return self::filter([$source => $options], $source, $search, $values);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $lists the adapter's lists, keyed by source
     * @param list<string> $picked values asked by name: always returned, first, never counted
     *
     * @return array{options: list<array{text: string, value: string, hint?: string, group?: string}>, more: bool}
     */
    public static function filter(array $lists, string $source, string $search, array $picked = []): array
    {
        if (!in_array($source, self::SOURCES, true)) {
            return ['options' => [], 'more' => false];
        }

        $search = mb_substr(trim($search), 0, self::MAX_SEARCH);
        $found = [];
        $known = [];
        $more = false;
        $seen = [];

        foreach (self::flatten($lists[$source] ?? []) as $option) {
            if (isset($seen[$option['value']])) {
                continue;
            }
            $seen[$option['value']] = true;

            if (in_array($option['value'], $picked, true)) {
                $known[] = $option;
                continue;
            }

            $matches = $search === ''
                || mb_stripos($option['text'], $search) !== false
                || mb_stripos($option['value'], $search) !== false
                || mb_stripos($option['hint'] ?? '', $search) !== false;

            if (!$matches) {
                continue;
            }
            if (count($found) < self::LIMIT) {
                $found[] = $option;
            } else {
                $more = true;
            }
        }

        return ['options' => [...$known, ...$found], 'more' => $more];
    }

    /**
     * `picked`: a list (JSON body) or a JSON array string (query); strings only, at most MAX_PICKED.
     *
     * @return list<string>
     */
    private static function values(mixed $picked): array
    {
        if (is_string($picked)) {
            $picked = json_decode($picked, true);
        }
        if (!is_array($picked)) {
            return [];
        }

        return array_slice(array_values(array_filter($picked, 'is_string')), 0, self::MAX_PICKED);
    }

    /**
     * @param list<array<string, mixed>> $options
     *
     * @return list<array{text: string, value: string, hint?: string, group?: string}>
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

            $item = ['text' => self::utf8($option['text'] ?? $option['value']), 'value' => self::utf8($option['value'])];
            if (isset($option['hint']) && self::string($option['hint']) !== '') {
                $item['hint'] = self::utf8($option['hint']);
            }
            if ($group !== null) {
                $item['group'] = self::utf8($group);
            }
            $flat[] = $item;
        }

        return $flat;
    }

    /**
     * Text from the database, made valid UTF-8: the answer is JSON, and one badly encoded title
     * would make the whole route fail (YOOtheme's withJson throws).
     */
    private static function utf8(mixed $value): string
    {
        return mb_scrub(self::string($value), 'UTF-8');
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
