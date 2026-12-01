<?php
/**
 * Plugin Name: Surprise Highway Support Loader
 * Description: Loads Surprise Highway Support from wp-content/plugins so it cannot be deactivated in the admin.
 * Author:      Surprise Highway
 */

if (!defined('ABSPATH')) {
    exit;
}

$sh_support_main = WP_PLUGIN_DIR . '/surprise-highway-support/surprise-highway-support.php';

if (is_file($sh_support_main)) {
    require_once $sh_support_main;
}

unset($sh_support_main);
