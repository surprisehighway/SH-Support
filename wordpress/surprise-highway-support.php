<?php
/**
 * Plugin Name:       Surprise Highway Support
 * Description:       Reports PHP, database, and plugin versions to the Surprise Highway hub.
 * Version:           1.1.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Surprise Highway
 * Author URI:        https://surprisehighway.com
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       surprise-highway-support
 */

if (!defined('ABSPATH')) {
    exit;
}

// The mu-plugin loader and normal activation can both include this file.
if (defined('SH_SUPPORT_LOADED')) {
    return;
}
define('SH_SUPPORT_LOADED', true);

require_once __DIR__ . '/includes/class-public-files.php';
require_once __DIR__ . '/includes/class-report.php';
require_once __DIR__ . '/includes/class-rest.php';

add_action('rest_api_init', [\SurpriseHighway\Support\Rest::class, 'register']);
