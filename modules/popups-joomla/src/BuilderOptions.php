<?php

declare(strict_types=1);

namespace Popups\Joomla;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Popups\OptionSearch;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Choices for the Popup element's pick lists (field type `popups-picker`): content types,
 * categories and tags, languages, user groups. Answered by GET popups/options while the editor
 * types, so an item created after the customizer opened shows up. The values are what the rules compare on the site: the view or
 * component name, category and tag aliases, language tags, user group ids.
 */
final class BuilderOptions
{
    /** Matches per list, as in OptionSearch. */
    private const LIMIT = 50;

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
            $request->getQueryParam('source'),
            $request->getQueryParam('search'),
            $request->getQueryParam('picked'),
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
     * Categories and tags, searched in the database (by title or alias, at most LIMIT each) plus
     * the ones already picked, so a site with thousands of tags stays fast.
     *
     * @param list<string> $picked
     *
     * @return list<array{label: string, options: list<array{text: string, value: string}>}>
     */
    private static function terms(DatabaseInterface $db, string $search, array $picked): array
    {
        $published = 1;
        $extension = 'com_content';
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $tables = [
            Text::_('JCATEGORIES') => ['#__categories', true],
            Text::_('JTAG') => ['#__tags', false],
        ];

        $groups = [];
        foreach ($tables as $label => [$table, $isCategory]) {
            $query = static function () use ($db, $table, $isCategory, &$published, &$extension) {
                $query = $db->createQuery()
                    ->select($db->quoteName(['title', 'alias', 'level']))
                    ->from($db->quoteName($table))
                    ->where($db->quoteName('published') . ' = :published')
                    ->bind(':published', $published, ParameterType::INTEGER)
                    ->order($db->quoteName('lft') . ' ASC');

                return $isCategory
                    ? $query->where($db->quoteName('extension') . ' = :extension')->bind(':extension', $extension)
                    : $query->where($db->quoteName('level') . ' > 0');
            };

            $rows = [];
            if ($picked !== []) {
                $rows = $db->setQuery($query()->whereIn($db->quoteName('alias'), $picked, ParameterType::STRING))->loadObjectList();
            }
            $found = $query();
            if ($search !== '') {
                $found->where('(' . $db->quoteName('title') . ' LIKE :search OR ' . $db->quoteName('alias') . ' LIKE :search2)')
                    ->bind(':search', $like)
                    ->bind(':search2', $like);
            }
            $rows = [...$rows, ...$db->setQuery($found, 0, self::LIMIT)->loadObjectList()];

            $options = [];
            foreach ($rows as $row) {
                $alias = strtolower((string) ($row->alias ?? ''));
                $depth = max(0, (int) ($row->level ?? 1) - 1);
                $options[$alias] = ['text' => str_repeat('- ', $depth) . (string) ($row->title ?? ''), 'value' => $alias];
            }
            if ($options !== []) {
                $groups[] = ['label' => (string) $label, 'options' => array_values($options)];
            }
        }

        return $groups;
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
            $depth = 0;
            for ($id = (int) $row->id; ($parents[$id] ?? 0) > 0 && $depth < 20; $id = $parents[$id]) {
                $depth++;
            }
            $options[] = ['text' => str_repeat('- ', $depth) . (string) $row->title, 'value' => (string) $row->id];
        }

        return $options;
    }
}
