<?php

declare(strict_types=1);

namespace Popups\Joomla;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Popups\SiteContent;

final class JoomlaSiteContent implements SiteContent
{
    public function __construct(private readonly SiteArticle $article) {}

    public function forPreview(): ?string
    {
        $article = $this->article->find();
        $app = Factory::getApplication();

        if ($article === null || !$app instanceof CMSApplication) {
            return null;
        }

        $input = $app->getInput();
        $viewing = $input->getCmd('option') === 'com_content'
            && $input->getCmd('view') === 'article'
            && $input->getInt('id') === $article->id;

        return $viewing ? null : $article->fulltext;
    }
}
