<?php

declare(strict_types=1);

namespace Popups\Joomla;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Popups\OptionSearch;
use YOOtheme\Builder\BuilderConfig;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

/**
 * Choices for the Popup element's pick lists (content types, categories and tags, languages,
 * user groups), handed to the builder as `yootheme.builder.popups` — the same way YOOtheme feeds
 * its own template rules. The values are what the rules compare on the site: the view or
 * component name, category and tag aliases, language tags, user group ids.
 */
final class BuilderOptions
{
    /** Core components with no pages of their own on the site. */
    private const ADMIN_ONLY = [
        'actionlogs', 'admin', 'ajax', 'associations', 'banners', 'cache', 'categories', 'checkin',
        'config', 'contenthistory', 'cpanel', 'fields', 'guidedtours', 'installer', 'joomlaupdate',
        'languages', 'login', 'mails', 'media', 'menus', 'messages', 'modules', 'plugins',
        'postinstall', 'redirect', 'scheduler', 'templates', 'workflow',
    ];

    /**
     * Untyped on purpose: YOOtheme resolves typed listener parameters from its container, and a
     * fresh BuilderConfig re-emits this event — an endless loop that exhausts the memory.
     *
     * @param mixed $config the BuilderConfig
     */
    public static function handle($config): void
    {
        if (!$config instanceof BuilderConfig) {
            return;
        }

        try {
            $config->merge(['popups' => self::lists()]);
        } catch (\Throwable) {
            // A failing list must never break the builder: the fields just stay empty.
        }
    }

    /**
     * GET popups/options (field type `popups-picker`): the lists are rebuilt on every call, so an
     * item created after the customizer opened shows up. YOOtheme's route guard already limits it
     * to users who may edit the theme.
     */
    public static function search(Request $request, Response $response): Response
    {
        try {
            $lists = self::lists();
        } catch (\Throwable) {
            $lists = [];
        }

        return $response->withJson(OptionSearch::fromQuery(
            $lists,
            $request->getQueryParam('source'),
            $request->getQueryParam('search'),
            $request->getQueryParam('picked'),
        ));
    }

    /** @return array<string, list<array<string, mixed>>> */
    public static function lists(): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return [
            'types' => self::types($db),
            'terms' => self::terms($db),
            'languages' => self::languages($db),
            'roles' => self::roles($db),
        ];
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

    /** @return list<array{label: string, options: list<array{text: string, value: string}>}> categories, then tags */
    private static function terms(DatabaseInterface $db): array
    {
        $extension = 'com_content';
        $published = 1;
        $categories = $db->createQuery()
            ->select($db->quoteName(['title', 'alias', 'level']))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = :extension')
            ->where($db->quoteName('published') . ' = :published')
            ->bind(':extension', $extension)
            ->bind(':published', $published, ParameterType::INTEGER)
            ->order($db->quoteName('lft') . ' ASC');
        $tags = $db->createQuery()
            ->select($db->quoteName(['title', 'alias', 'level']))
            ->from($db->quoteName('#__tags'))
            ->where($db->quoteName('published') . ' = :published')
            ->where($db->quoteName('level') . ' > 0')
            ->bind(':published', $published, ParameterType::INTEGER)
            ->order($db->quoteName('lft') . ' ASC');

        $groups = [];
        foreach ([Text::_('JCATEGORIES') => $categories, Text::_('JTAG') => $tags] as $label => $query) {
            $options = [];
            foreach ($db->setQuery($query)->loadObjectList() as $row) {
                $depth = max(0, (int) ($row->level ?? 1) - 1);
                $options[] = ['text' => str_repeat('- ', $depth) . (string) ($row->title ?? ''), 'value' => strtolower((string) ($row->alias ?? ''))];
            }
            if ($options !== []) {
                $groups[] = ['label' => (string) $label, 'options' => $options];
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
