<?php

declare(strict_types=1);

namespace Popups\Joomla;

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Content;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Popups\SiteLayout;

/**
 * The unpublished "Site-wide popups" article. It is edited with the YOOtheme builder like any
 * article; its Popup elements are rendered on the whole site by RenderSitePopups.
 *
 * Found by the id saved in the plugin's params when the article is created (param
 * `site_article`), never by its alias alone: an alias is unique only per category, so any user
 * allowed to write articles (Joomla's Author group) could otherwise create one and put popups on
 * every page. Sites from 0.4 and older have no saved id: their article is adopted once, by alias,
 * only when its author may edit templates (the right "Manage site-wide popups" requires).
 */
final class SiteArticle
{
    public const ALIAS = 'popups-site-wide';
    public const PARAM = 'site_article';
    private const TRASHED = -2;

    /** @return object{id: int, catid: int, state: int, title: string, fulltext: string}|null */
    public function find(): ?object
    {
        $id = self::storedId($this->db());

        if ($id === null) {
            $id = $this->adoptLegacy();
        }

        return $id === null ? null : $this->load($id);
    }

    /** @return object{id: int, catid: int, state: int, title: string, fulltext: string}|null */
    private function load(int $id): ?object
    {
        $db = $this->db();
        $trashed = self::TRASHED;

        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'catid', 'state', 'title', 'fulltext']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('state') . ' != :trashed')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':trashed', $trashed, ParameterType::INTEGER);

        $row = $db->setQuery($query, 0, 1)->loadObject();

        if (!is_object($row)) {
            return null;
        }

        return (object) [
            'id' => (int) $row->id,
            'catid' => (int) $row->catid,
            'state' => (int) $row->state,
            'title' => (string) $row->title,
            'fulltext' => (string) $row->fulltext,
        ];
    }

    /**
     * Returns the article, creating it (unpublished, empty builder layout) on first use.
     *
     * @return object{id: int, catid: int, state: int, title: string, fulltext: string}
     */
    public function ensure(): object
    {
        $article = $this->find();

        if ($article !== null) {
            // Created empty by an older version and never edited: give it the starter layout.
            if ($article->fulltext === SiteLayout::EMPTY) {
                $db = $this->db();
                $starter = SiteLayout::STARTER;
                $empty = SiteLayout::EMPTY;
                $id = $article->id;
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__content'))
                        ->set($db->quoteName('fulltext') . ' = :starter')
                        ->where($db->quoteName('id') . ' = :id')
                        ->where($db->quoteName('fulltext') . ' = :empty')
                        ->bind(':starter', $starter)
                        ->bind(':id', $id, ParameterType::INTEGER)
                        ->bind(':empty', $empty),
                )->execute();

                return $this->load($article->id) ?? $article;
            }

            return $article;
        }

        $id = $this->create(self::ALIAS)
            // The alias is taken in that category (an article of someone else's): any alias
            // works now that the article is found by its id.
            ?? $this->create(self::ALIAS . '-' . bin2hex(random_bytes(3)))
            ?? throw new \RuntimeException('popups: could not create the Site-wide popups article');

        self::storeId($this->db(), $id);

        return $this->load($id) ?? throw new \RuntimeException("popups: Site-wide popups article {$id} vanished after creation");
    }

    /** The new article's id, or null when Joomla refused it (e.g. alias taken). */
    private function create(string $alias): ?int
    {
        $table = new Content($this->db());
        $data = [
            'title' => 'Site-wide popups',
            'alias' => $alias,
            'introtext' => '',
            'fulltext' => SiteLayout::STARTER,
            'state' => 0,
            'catid' => $this->categoryId(),
            'access' => 1,
            'language' => '*',
            'metadesc' => '',
            'metakey' => '',
        ];

        if (!$table->bind($data) || !$table->check() || !$table->store()) {
            return null;
        }

        return (int) $table->id > 0 ? (int) $table->id : null;
    }

    /**
     * 0.4 and older: the oldest article with the alias, if its author may edit templates. Saved,
     * so this runs once per site.
     */
    private function adoptLegacy(): ?int
    {
        $db = $this->db();
        $alias = self::ALIAS;
        $trashed = self::TRASHED;

        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'created_by']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('alias') . ' = :alias')
            ->where($db->quoteName('state') . ' != :trashed')
            ->bind(':alias', $alias)
            ->bind(':trashed', $trashed, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' ASC');

        foreach ($db->setQuery($query)->loadObjectList() as $row) {
            $author = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $row->created_by);

            if ((int) $author->id > 0 && $author->authorise('core.edit', 'com_templates')) {
                self::storeId($db, (int) $row->id);

                return (int) $row->id;
            }
        }

        return null;
    }

    /** The article id saved in the plugin's params, if any. */
    public static function storedId(DatabaseInterface $db): ?int
    {
        $params = json_decode((string) $db->setQuery(self::pluginQuery($db, 'params'))->loadResult(), true);
        $id = is_array($params) ? ($params[self::PARAM] ?? null) : null;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    private static function storeId(DatabaseInterface $db, int $id): void
    {
        $params = json_decode((string) $db->setQuery(self::pluginQuery($db, 'params'))->loadResult(), true);
        $params = is_array($params) ? $params : [];
        $params[self::PARAM] = $id;
        $json = (string) json_encode($params);

        $query = self::pluginQuery($db, null)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = :params')
            ->bind(':params', $json);

        $db->setQuery($query)->execute();
    }

    /** SELECT (or, with null, UPDATE) of this plugin's row in #__extensions. */
    private static function pluginQuery(DatabaseInterface $db, ?string $column): \Joomla\Database\QueryInterface
    {
        $type = 'plugin';
        $folder = 'system';
        $element = 'popups';
        $query = $db->createQuery();

        if ($column !== null) {
            $query->select($db->quoteName($column))->from($db->quoteName('#__extensions'));
        }

        return $query
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('folder') . ' = :folder')
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':type', $type)
            ->bind(':folder', $folder)
            ->bind(':element', $element);
    }

    /** "Uncategorised" when it exists, else the first content category. */
    private function categoryId(): int
    {
        $db = $this->db();
        $extension = 'com_content';

        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('extension') . ' = :extension')
            ->where($db->quoteName('published') . ' IN (0, 1)')
            ->bind(':extension', $extension)
            ->order("CASE WHEN {$db->quoteName('alias')} = 'uncategorised' THEN 0 ELSE 1 END, {$db->quoteName('lft')} ASC");

        $id = (int) $db->setQuery($query, 0, 1)->loadResult();

        if ($id <= 0) {
            throw new \RuntimeException('popups: no content category to hold the Site-wide popups article');
        }

        return $id;
    }

    private function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}
