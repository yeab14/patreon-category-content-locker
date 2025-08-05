<?php
/*
Plugin Name: Patreon Category Content Locker
Description: Extends Patreon Connect plugin to lock content by category and respect the <more> tag.
Version: 1.0
Author: Yeabsira Dereje
*/

defined('ABSPATH') || exit;

add_action('plugins_loaded', function () {
    if (!class_exists('Patreon_WordPress')) {
        add_action('admin_notices', function () {
            echo '<div class="error"><p><strong>Patreon Connect plugin</strong> must be installed and active for Patreon Category Content Locker to work.</p></div>';
        });
        return;
    }

    require_once plugin_dir_path(__FILE__) . 'includes/class-patreon-category-content-locker.php';

    Patreon_Category_Content_Locker::instance();
});
