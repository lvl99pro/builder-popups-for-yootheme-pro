<?php

defined('_JEXEC') || exit();

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Installer script. On first install, enables the plugin (Joomla installs plugins disabled, and
 * nothing would tell the user). Updates keep whatever the site chose. On uninstall, moves the "Site-wide popups" article to the trash
 * (recoverable: it holds popups someone designed). Popup elements placed in other articles stay
 * in their layouts.
 */
class PlgSystemPopupsInstallerScript
{
    private const ALIAS = 'popups-site-wide';
    private const TRASHED = -2;

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type !== 'install') {
            return true;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $kind = 'plugin';
        $folder = 'system';
        $element = 'popups';

        try {
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 1')
                    ->where($db->quoteName('type') . ' = :type')
                    ->where($db->quoteName('folder') . ' = :folder')
                    ->where($db->quoteName('element') . ' = :element')
                    ->bind(':type', $kind)
                    ->bind(':folder', $folder)
                    ->bind(':element', $element),
            )->execute();
        } catch (\RuntimeException $e) {
            // Never block the install: the plugin can be enabled by hand.
            $app = Factory::getApplication();
            if ($app instanceof CMSApplication) {
                $app->enqueueMessage('Builder Popups: could not enable the plugin, enable it in System > Plugins: ' . $e->getMessage(), 'warning');
            }
        }

        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $alias = self::ALIAS;
        $trashed = self::TRASHED;

        $query = $db->createQuery()
            ->update($db->quoteName('#__content'))
            ->set($db->quoteName('state') . ' = :trashed')
            ->where($db->quoteName('alias') . ' = :alias')
            ->where($db->quoteName('state') . ' != :current')
            ->bind(':trashed', $trashed, ParameterType::INTEGER)
            ->bind(':alias', $alias)
            ->bind(':current', $trashed, ParameterType::INTEGER);

        try {
            $db->setQuery($query)->execute();
        } catch (\RuntimeException $e) {
            // Never block the uninstall: the article can be trashed by hand.
            $app = Factory::getApplication();
            if ($app instanceof CMSApplication) {
                $app->enqueueMessage('Builder Popups: could not trash the Site-wide popups article: ' . $e->getMessage(), 'warning');
            }
        }

        return true;
    }
}
