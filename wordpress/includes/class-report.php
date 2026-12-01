<?php

namespace SurpriseHighway\Support;

use Throwable;

if (!defined('ABSPATH')) {
    exit;
}

class Report
{
    public const SCHEMA_VERSION = 1;
    public const MIN_TOKEN_LENGTH = 32;

    private const SECRET_CONSTANTS = [
        'DB_PASSWORD',
        'AUTH_KEY',
        'SECURE_AUTH_KEY',
        'LOGGED_IN_KEY',
        'NONCE_KEY',
        'AUTH_SALT',
        'SECURE_AUTH_SALT',
        'LOGGED_IN_SALT',
        'NONCE_SALT',
    ];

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
            'mysqlVersion' => $mysqlVersion,
            'databaseDriver' => str_contains(strtolower($mysqlVersion), 'mariadb') ? 'MariaDB' : 'MySQL',
            'php' => [
                'memoryLimit' => (string) ini_get('memory_limit'),
                'uploadMaxFilesize' => (string) ini_get('upload_max_filesize'),
                'postMaxSize' => (string) ini_get('post_max_size'),
                'maxExecutionTime' => (string) ini_get('max_execution_time'),
                'maxInputVars' => (string) ini_get('max_input_vars'),
            ],
            'plugins' => self::plugins(),
            'phpinfo' => self::phpinfo(),
            'systemReport' => null,
            'reportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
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

    private static function phpinfo(): ?string
    {
        if (!function_exists('phpinfo')) {
            return null;
        }

        $level = ob_get_level();

        try {
            ob_start();
            phpinfo(INFO_GENERAL | INFO_CREDITS | INFO_CONFIGURATION | INFO_MODULES | INFO_LICENSE);
            $html = ob_get_clean();
        } catch (Throwable) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            return null;
        }

        if (!is_string($html) || $html === '') {
            return null;
        }

        $secrets = [self::token()];
        foreach (self::SECRET_CONSTANTS as $name) {
            if (defined($name)) {
                $secrets[] = constant($name);
            }
        }

        return self::redact($html, $secrets);
    }

    /**
     * Replaces known secret values and credential-looking query parameters with [redacted].
     *
     * @param array<mixed> $secrets
     */
    public static function redact(string $html, array $secrets): string
    {
        $search = [];

        foreach ($secrets as $secret) {
            if (!is_string($secret) || $secret === '') {
                continue;
            }
            $search[] = $secret;
            $search[] = htmlspecialchars($secret, ENT_QUOTES | ENT_HTML401);
        }

        $search = array_values(array_unique($search));
        usort($search, fn(string $a, string $b) => strlen($b) <=> strlen($a));

        if ($search) {
            $html = str_replace($search, '[redacted]', $html);
        }

        return preg_replace('/\b((?:auth|password|pass)=)[^&\s<>"\']+/i', '$1[redacted]', $html) ?? $html;
    }
}
