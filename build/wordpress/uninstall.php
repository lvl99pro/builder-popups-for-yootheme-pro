<?php

/**
 * Runs when the plugin is deleted from Plugins. Moves the "Site-wide popups" page to the trash
 * (recoverable: it holds popups someone designed) and removes the option that points to it.
 * Popup elements placed on other pages stay in their layouts.
 */

defined('WP_UNINSTALL_PLUGIN') || exit();

$popupsUninstallSite = static function (): void {
    $id = (int) get_option('popups_site_page', 0);

    if ($id > 0 && get_post_type($id) === 'page') {
        wp_trash_post($id);
    }

    delete_option('popups_site_page');
    delete_option('popups_activation_notice');
};

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $popupsSiteId) {
        switch_to_blog((int) $popupsSiteId);
        $popupsUninstallSite();
        restore_current_blog();
    }
} else {
    $popupsUninstallSite();
}
