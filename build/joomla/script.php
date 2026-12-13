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
 * (recoverable: it holds popups someone designed): the one whose id the plugin saved in its params
 * (`site_article`), never every article that happens to use the alias. Popup elements placed in
 * other articles stay in their layouts.
 */
class PlgSystemPopupsInstallerScript
{
    private const PARAM = 'site_article';
    private const TRASHED = -2;

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        // Joomla ignores a minimum PHP in the install manifest; this is the only guard. The plugin's
        // code targets PHP 8.3 and would break every request on older PHP with a parse error.
        if ($type === 'uninstall' || PHP_VERSION_ID >= 80300) {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Builder Popups for YOOtheme Pro needs PHP 8.3 or newer (this site runs ' . PHP_VERSION . '). Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }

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
        $trashed = self::TRASHED;
        $kind = 'plugin';
        $folder = 'system';
        $element = 'popups';

        try {
            // Still there: Joomla runs this before it deletes the plugin's row.
            $params = json_decode((string) $db->setQuery(
                $db->createQuery()
                    ->select($db->quoteName('params'))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = :type')
                    ->where($db->quoteName('folder') . ' = :folder')
                    ->where($db->quoteName('element') . ' = :element')
                    ->bind(':type', $kind)
                    ->bind(':folder', $folder)
                    ->bind(':element', $element),
            )->loadResult(), true);
            $id = is_array($params) && is_numeric($params[self::PARAM] ?? null) ? (int) $params[self::PARAM] : 0;

            if ($id > 0) {
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__content'))
                        ->set($db->quoteName('state') . ' = :trashed')
                        ->where($db->quoteName('id') . ' = :id')
                        ->bind(':trashed', $trashed, ParameterType::INTEGER)
                        ->bind(':id', $id, ParameterType::INTEGER),
                )->execute();
            }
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
