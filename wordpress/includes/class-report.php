<?php

namespace SurpriseHighway\Support;

if (!defined('ABSPATH')) {
    exit;
}

class Report
{
    public const SCHEMA_VERSION = 1;
    public const MIN_TOKEN_LENGTH = 32;

    /**
     * Returns the configured token, or null when it is missing or too short.
     */
    public static function token(): ?string
    {
        $token = defined('SH_SUPPORT_TOKEN') ? constant('SH_SUPPORT_TOKEN') : getenv('SH_SUPPORT_TOKEN');

        if (!is_string($token)) {
            return null;
        }

        $token = trim($token);

        return strlen($token) >= self::MIN_TOKEN_LENGTH ? $token : null;
    }

    public static function build(): array
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $mysqlVersion = (string) $wpdb->get_var('SELECT VERSION()');

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'cms' => 'wordpress',
            'cmsVersion' => get_bloginfo('version'),
            'phpVersion' => PHP_VERSION,
            'webServer' => ($_SERVER['SERVER_SOFTWARE'] ?? '') ?: null,
            'mysqlVersion' => $mysqlVersion,
            'databaseDriver' => str_contains(strtolower($mysqlVersion), 'mariadb') ? 'MariaDB' : 'MySQL',
            'php' => [
                'memoryLimit' => (string) ini_get('memory_limit'),
                'uploadMaxFilesize' => (string) ini_get('upload_max_filesize'),
                'postMaxSize' => (string) ini_get('post_max_size'),
                'maxExecutionTime' => (string) ini_get('max_execution_time'),
                'maxInputVars' => (string) ini_get('max_input_vars'),
            ],
            'extensions' => self::extensions(),
            'plugins' => self::plugins(),
            'systemReport' => null,
            'reportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    private static function extensions(): array
    {
        $extensions = get_loaded_extensions();
        sort($extensions, SORT_STRING | SORT_FLAG_CASE);
        return $extensions;
    }

    private static function plugins(): array
    {
        $updates = get_site_transient('update_plugins');
        $responses = is_object($updates) && isset($updates->response) && is_array($updates->response)
            ? $updates->response
            : [];

        $plugins = [];

        foreach (get_plugins() as $file => $data) {
            $enabled = is_plugin_active($file)
                || (function_exists('is_plugin_active_for_network') && is_multisite() && is_plugin_active_for_network($file));

            $update = $responses[$file] ?? null;

            $plugins[] = [
                'name' => $data['Name'] ?: $file,
                'handle' => $file,
                'package' => null,
                'version' => $data['Version'] ?: null,
                'installed' => true,
                'enabled' => $enabled,
                'updateAvailable' => is_object($update) && !empty($update->new_version) ? (string) $update->new_version : null,
            ];
        }

        foreach (get_mu_plugins() as $file => $data) {
            $plugins[] = [
                'name' => $data['Name'] ?: $file,
                'handle' => 'mu:' . $file,
                'package' => null,
                'version' => $data['Version'] ?: null,
                'installed' => true,
                'enabled' => true,
                'updateAvailable' => null,
            ];
        }

        return $plugins;
    }
}
