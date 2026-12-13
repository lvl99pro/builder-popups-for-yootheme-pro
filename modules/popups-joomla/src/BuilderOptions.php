<?php

declare(strict_types=1);

namespace Popups\Joomla;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Popups\OptionSearch;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Choices for the Popup element's pick lists (field type `popups-picker`): content types,
 * categories and tags, languages, user groups. Answered by GET popups/options while the editor
 * types, so an item created after the customizer opened shows up. The values are what the rules
 * compare on the site: the view or component name, `category:<id>` / `tag:<id>`, language tags,
 * user group ids.
 */
final class BuilderOptions
{
    /** Matches per list, as in OptionSearch. */
    private const LIMIT = 50;
    /** Deepest menu/category nesting walked for a path (guards against a broken tree). */
    private const MAX_DEPTH = 20;

    /** Core components with no pages of their own on the site. */
    private const ADMIN_ONLY = [
        'actionlogs', 'admin', 'ajax', 'associations', 'banners', 'cache', 'categories', 'checkin',
        'config', 'contenthistory', 'cpanel', 'fields', 'guidedtours', 'installer', 'joomlaupdate',
        'languages', 'login', 'mails', 'media', 'menus', 'messages', 'modules', 'plugins',
        'postinstall', 'redirect', 'scheduler', 'templates', 'workflow',
    ];

    /** GET popups/options. YOOtheme's route guard limits it to users who may edit the theme. */
    public static function search(Request $request, Response $response): Response
    {
        return $response->withJson(OptionSearch::answer(
            self::source(...),
            $request->getParam('source'),
            $request->getParam('search'),
            $request->getParam('picked'),
            static function (string $line): void {
                // Joomla writes only its own "system" category by default: give ours a file,
                // administrator/logs/popups.php, registered once per request.
                static $ready = false;
                if (!$ready) {
                    Log::addLogger(['text_file' => 'popups.php'], Log::ERROR, ['popups']);
                    $ready = true;
                }
                Log::add($line, Log::ERROR, 'popups');
            },
        ));
    }

    /**
     * @param list<string> $picked
     *
     * @return list<array<string, mixed>>
     */
    public static function source(string $source, string $search = '', array $picked = []): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return match ($source) {
            'types' => self::types($db),
            'terms' => self::terms($db, $search, $picked),
            'languages' => self::languages($db),
            'roles' => self::roles($db),
            'menu' => self::menu($db, $search, $picked),
            default => [],
        };
    }

    /** @return list<array{text: string, value: string}> content views, then the site's other components */
    private static function types(DatabaseInterface $db): array
    {
        $options = [
            ['text' => Text::_('JGLOBAL_ARTICLES') . ' (article)', 'value' => 'article'],
            ['text' => Text::_('JCATEGORY') . ' (category)', 'value' => 'category'],
            ['text' => Text::_('JFEATURED') . ' (featured)', 'value' => 'featured'],
        ];
        $type = 'component';
        $enabled = 1;
        $query = $db->createQuery()
            ->select($db->quoteName('element'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('enabled') . ' = :enabled')
            ->bind(':type', $type)
            ->bind(':enabled', $enabled, ParameterType::INTEGER)
            ->order($db->quoteName('element') . ' ASC');

        foreach ($db->setQuery($query)->loadColumn() as $element) {
            $name = substr((string) $element, 4);
            if (str_starts_with((string) $element, 'com_') && $name !== 'content' && !in_array($name, self::ADMIN_ONLY, true)) {
                $options[] = ['text' => $name, 'value' => $name];
            }
        }

        return $options;
    }

    /**
     * Categories and tags, searched in the database (by title or alias, LIMIT + 1 each) plus the
     * ones asked by name. The value is `category:<id>` / `tag:<id>`: an alias is unique only among
     * siblings, and a bare id can be both a category and a tag. The name carries the parents.
     *
     * @param list<string> $picked
     *
     * @return list<array{label: string, options: list<array{text: string, value: string, hint: string}>}>
     */
    private static function terms(DatabaseInterface $db, string $search, array $picked): array
    {
        $published = 1;
        $extension = 'com_content';
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $tables = [
            'category' => [Text::_('JCATEGORIES'), '#__categories'],
            'tag' => [Text::_('JTAG'), '#__tags'],
        ];

        $groups = [];
        foreach ($tables as $kind => [$label, $table]) {
            $query = static function () use ($db, $table, $kind, &$published, &$extension) {
                $query = $db->createQuery()
                    ->select($db->quoteName(['id', 'title', 'parent_id']))
                    ->from($db->quoteName($table))
                    ->where($db->quoteName('published') . ' = :published')
                    ->where($db->quoteName('level') . ' > 0')
                    ->bind(':published', $published, ParameterType::INTEGER)
                    ->order($db->quoteName('lft') . ' ASC');

                return $kind === 'category'
                    ? $query->where($db->quoteName('extension') . ' = :extension')->bind(':extension', $extension)
                    : $query;
            };

            $ids = [];
            foreach ($picked as $value) {
                if (str_starts_with($value, "{$kind}:") && ctype_digit(substr($value, strlen($kind) + 1))) {
                    $ids[] = (int) substr($value, strlen($kind) + 1);
                }
            }

            $rows = $ids === [] ? [] : $db->setQuery($query()->whereIn($db->quoteName('id'), $ids))->loadObjectList();
            if ($picked === [] || $search !== '') {
                $found = $query();
                if ($search !== '') {
                    $found->where('(' . $db->quoteName('title') . ' LIKE :search OR ' . $db->quoteName('alias') . ' LIKE :search2)')
                        ->bind(':search', $like)
                        ->bind(':search2', $like);
                }
                $rows = [...$rows, ...$db->setQuery($found, 0, self::LIMIT + 1)->loadObjectList()];
            }

            $parents = self::parents($db, $table, $rows);
            $options = [];
            foreach ($rows as $row) {
                $id = (int) ($row->id ?? 0);
                $options["{$kind}:{$id}"] = [
                    'text' => implode(' › ', [...($parents[$id] ?? []), (string) ($row->title ?? '')]),
                    'value' => "{$kind}:{$id}",
                    'hint' => '#' . $id,
                ];
            }
            if ($options !== []) {
                $groups[] = ['label' => (string) $label, 'options' => array_values($options)];
            }
        }

        return $groups;
    }

    /**
     * Site menu items, one group per menu, each as its parents' path (nested set, like
     * categories). Values are menu item ids, as the menu rules compare them.
     *
     * @param list<string> $picked
     *
     * @return list<array{label: string, options: list<array{text: string, value: string, hint: string}>}>
     */
    private static function menu(DatabaseInterface $db, string $search, array $picked): array
    {
        $site = 0;
        $published = 1;
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $query = static function () use ($db, &$site, &$published) {
            return $db->createQuery()
                ->select($db->quoteName(['id', 'title', 'parent_id', 'menutype']))
                ->from($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = :site')
                ->where($db->quoteName('published') . ' = :published')
                ->where($db->quoteName('level') . ' > 0')
                ->bind(':site', $site, ParameterType::INTEGER)
                ->bind(':published', $published, ParameterType::INTEGER)
                ->order($db->quoteName('lft') . ' ASC');
        };

        $ids = array_map('intval', array_values(array_filter($picked, 'ctype_digit')));
        $rows = $ids === [] ? [] : $db->setQuery($query()->whereIn($db->quoteName('id'), $ids))->loadObjectList();
        if ($picked === [] || $search !== '') {
            $found = $query();
            if ($search !== '') {
                $found->where('(' . $db->quoteName('title') . ' LIKE :search OR ' . $db->quoteName('alias') . ' LIKE :search2)')
                    ->bind(':search', $like)
                    ->bind(':search2', $like);
            }
            $rows = [...$rows, ...$db->setQuery($found, 0, self::LIMIT + 1)->loadObjectList()];
        }

        $menus = [];
        $types = $db->createQuery()
            ->select($db->quoteName(['menutype', 'title']))
            ->from($db->quoteName('#__menu_types'))
            ->where($db->quoteName('client_id') . ' = :site2')
            ->bind(':site2', $site, ParameterType::INTEGER);
        foreach ($db->setQuery($types)->loadObjectList() as $type) {
            $menus[(string) $type->menutype] = (string) $type->title;
        }

        $parents = self::parents($db, '#__menu', $rows);
        $groups = [];
        foreach ($rows as $row) {
            $id = (int) ($row->id ?? 0);
            $menu = (string) ($row->menutype ?? '');
            $groups[$menu][(string) $id] = [
                'text' => implode(' › ', [...($parents[$id] ?? []), (string) ($row->title ?? '')]),
                'value' => (string) $id,
                'hint' => '#' . $id,
            ];
        }

        $out = [];
        foreach ($groups as $menu => $options) {
            $out[] = ['label' => $menus[$menu] ?? $menu, 'options' => array_values($options)];
        }

        return $out;
    }

    /**
     * The titles of each row's ancestors (by parent_id), root excluded, one query per level.
     *
     * @param array<int, \stdClass> $rows
     *
     * @return array<int, list<string>> row id => ancestor titles, outermost first
     */
    private static function parents(DatabaseInterface $db, string $table, array $rows): array
    {
        // Walk up by parent_id, one query per tree level, asking only for the ancestors not seen
        // yet: never the whole table (a range on lft/rgt loaded most of a big menu per keystroke).
        $known = [];
        $todo = [];
        foreach ($rows as $row) {
            $todo[(int) $row->parent_id] = true;
        }

        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            $ids = array_values(array_filter(array_keys(array_diff_key($todo, $known)), static fn(int $id): bool => $id > 0));
            if ($ids === []) {
                break;
            }
            $todo = [];
            $query = $db->createQuery()
                ->select($db->quoteName(['id', 'parent_id', 'title']))
                ->from($db->quoteName($table))
                ->where($db->quoteName('level') . ' > 0')
                ->whereIn($db->quoteName('id'), $ids);
            foreach ($db->setQuery($query)->loadObjectList() as $parent) {
                $known[(int) $parent->id] = [(int) $parent->parent_id, (string) $parent->title];
                $todo[(int) $parent->parent_id] = true;
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $chain = [];
            $id = (int) $row->parent_id;
            while (isset($known[$id]) && count($chain) < self::MAX_DEPTH) {
                array_unshift($chain, $known[$id][1]);
                $id = $known[$id][0];
            }
            if ($chain !== []) {
                $out[(int) $row->id] = $chain;
            }
        }

        return $out;
    }

    /** @return list<array{text: string, value: string}> */
    private static function languages(DatabaseInterface $db): array
    {
        $published = 1;
        $query = $db->createQuery()
            ->select($db->quoteName(['lang_code', 'title_native']))
            ->from($db->quoteName('#__languages'))
            ->where($db->quoteName('published') . ' = :published')
            ->bind(':published', $published, ParameterType::INTEGER)
            ->order($db->quoteName('ordering') . ' ASC');

        $options = [];
        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $code = (string) ($row->lang_code ?? '');
            $options[] = ['text' => (string) ($row->title_native ?? $code), 'value' => $code];
        }

        return $options;
    }

    /** @return list<array{text: string, value: string}> user groups by id, nested ones indented */
    private static function roles(DatabaseInterface $db): array
    {
        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'title', 'parent_id']))
            ->from($db->quoteName('#__usergroups'))
            ->order($db->quoteName('lft') . ' ASC');
        $rows = $db->setQuery($query)->loadObjectList();
        $parents = [];
        foreach ($rows as $row) {
            $parents[(int) $row->id] = (int) $row->parent_id;
        }

        $options = [];
        foreach ($rows as $row) {
            $options[] = ['text' => implode(' › ', [...self::groupPath($rows, $parents, (int) $row->parent_id), (string) $row->title]), 'value' => (string) $row->id, 'hint' => '#' . $row->id];
        }

        return $options;
    }

    /**
     * Titles of a user group's ancestors, outermost first (at most 20 levels).
     *
     * @param array<int, \stdClass> $rows
     * @param array<int, int> $parents group id => parent id
     *
     * @return list<string>
     */
    private static function groupPath(array $rows, array $parents, int $parent): array
    {
        $titles = [];
        foreach ($rows as $row) {
            $titles[(int) $row->id] = (string) $row->title;
        }

        $path = [];
        for ($id = $parent, $guard = 0; $id > 0 && isset($titles[$id]) && $guard < 20; $id = $parents[$id] ?? 0, $guard++) {
            array_unshift($path, $titles[$id]);
        }

        return $path;
    }
}
