<?php
/**
 * Plugin Name: Builder Popups for YOOtheme Pro
 * Plugin URI: https://github.com/lvl99pro/builder-popups-for-yootheme-pro
 * Description: Popups whose content is a YOOtheme Pro builder layout, shown in a native dialog with triggers and frequency caps.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: popups
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit();

use YOOtheme\Application;

// One welcome notice after activation (AdminPage::activationNotice), or a hint when YOOtheme Pro
// is not the active theme (below). Autoloaded off: read on admin pages only.
register_activation_hook(__FILE__, function () {
    update_option('popups_activation_notice', 1, false);
});

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert.
    if (!class_exists(Application::class, false)) {
        add_action('admin_notices', function () {
            if (!get_option('popups_activation_notice') || !current_user_can('activate_plugins')) {
                return;
            }
            delete_option('popups_activation_notice');
            // Untranslated on purpose: the translations need YOOtheme Pro, which is missing here.
            echo '<div class="notice notice-warning is-dismissible"><p>'
                . esc_html('Builder Popups needs YOOtheme Pro as the active theme. It does nothing until then.')
                . '</p></div>';
        });

        return;
    }

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
}, 20);
