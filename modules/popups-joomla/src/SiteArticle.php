<?php

declare(strict_types=1);

namespace Popups\Joomla;

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Content;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Popups\SiteLayout;

/**
 * The unpublished "Site-wide popups" article. It is edited with the YOOtheme builder like any
 * article; its Popup elements are rendered on the whole site by RenderSitePopups. Found by alias,
 * so no plugin setting has to be saved.
 */
final class SiteArticle
{
    public const ALIAS = 'popups-site-wide';
    private const TRASHED = -2;

    /** @return object{id: int, catid: int, state: int, title: string, fulltext: string}|null */
    public function find(): ?object
    {
        $db = $this->db();
        $alias = self::ALIAS;
        $trashed = self::TRASHED;

        $query = $db->createQuery()
            ->select($db->quoteName(['id', 'catid', 'state', 'title', 'fulltext']))
            ->from($db->quoteName('#__content'))
            ->where($db->quoteName('alias') . ' = :alias')
            ->where($db->quoteName('state') . ' != :trashed')
            ->bind(':alias', $alias)
            ->bind(':trashed', $trashed, ParameterType::INTEGER)
            ->order($db->quoteName('id') . ' ASC');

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

                return $this->find() ?? $article;
            }

            return $article;
        }

        $table = new Content($this->db());
        $data = [
            'title' => 'Site-wide popups',
            'alias' => self::ALIAS,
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
            throw new \RuntimeException('popups: could not create the Site-wide popups article: ' . $table->getError());
        }

        return $this->find() ?? throw new \RuntimeException("popups: Site-wide popups article {$table->id} vanished after creation");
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
