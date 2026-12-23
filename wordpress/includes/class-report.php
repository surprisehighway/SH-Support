<?php

namespace SurpriseHighway\Support;

if (!defined('ABSPATH')) {
    exit;
}

class Report
{
    public const SCHEMA_VERSION = 1;
    public const MIN_TOKEN_LENGTH = 32;
    public const SERVER_FILE = '/var/lib/sh-support/server.json';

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
            'server' => self::server(),
            'plugins' => self::plugins(),
            'systemReport' => null,
            'reportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * Files PHP could run under the web root (see PublicFiles), and the version of everything that updates itself, so
     * the hub can tell an update from a change nobody made. A separate request from the report because it reads every
     * one of those files.
     */
    public static function files(): array
    {
        global $wp_local_package;

        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        // The folder of the index.php answering this request, which is above ABSPATH when WordPress has its own folder.
        $wp = realpath(ABSPATH) ?: rtrim(ABSPATH, '/');
        $root = realpath(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
        if (!$root || !str_starts_with($wp . '/', rtrim($root, '/') . '/')) {
            $root = $wp;
        }

        $components = [[
            'type' => 'core',
            'path' => self::public_path(ABSPATH, $root) ?? '',
            'name' => 'WordPress',
            'version' => get_bloginfo('version'),
            'locale' => $wp_local_package ?? 'en_US',
        ]];
        foreach (get_plugins() as $file => $data) {
            // A plugin is a folder, or a single file such as hello.php.
            $folder = dirname($file) === '.' ? $file : dirname($file) . '/';
            $components[] = ['type' => 'plugin', 'path' => self::public_path(WP_PLUGIN_DIR . '/' . $folder, $root), 'name' => $data['Name'] ?: $file, 'version' => $data['Version'] ?: null, 'locale' => null];
        }
        foreach (wp_get_themes(['errors' => null]) as $theme) {
            $components[] = ['type' => 'theme', 'path' => self::public_path($theme->get_stylesheet_directory() . '/', $root), 'name' => $theme->get('Name') ?: $theme->get_stylesheet(), 'version' => $theme->get('Version') ?: null, 'locale' => null];
        }

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'cms' => 'wordpress',
            'cmsVersion' => get_bloginfo('version'),
            'root' => $root,
            'contentPath' => self::public_path(WP_CONTENT_DIR . '/', $root),
            'components' => array_values(array_filter($components, fn($c) => $c['path'] !== null)),
            ...PublicFiles::scan($root),
            'reportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * A path as PublicFiles lists it, relative to the web root, or null when it is somewhere else.
     */
    private static function public_path(string $path, string $root): ?string
    {
        // ABSPATH is resolved first because PHP resolves links in __DIR__ but not always in SCRIPT_FILENAME.
        $path = wp_normalize_path($path);
        $abspath = wp_normalize_path(ABSPATH);
        if (str_starts_with($path, $abspath)) {
            $path = trailingslashit(realpath(ABSPATH) ?: ABSPATH) . substr($path, strlen($abspath));
        } else {
            $parent = realpath(dirname($path));
            $path = $parent ? $parent . '/' . basename($path) . (str_ends_with($path, '/') ? '/' : '') : $path;
        }
        $root = trailingslashit($root);

        return str_starts_with($path, $root) ? substr($path, strlen($root)) : null;
    }

    private static function extensions(): array
    {
        $extensions = get_loaded_extensions();
        sort($extensions, SORT_STRING | SORT_FLAG_CASE);
        return $extensions;
    }

    private static function server(): array
    {
        $meminfo = self::call('file_get_contents', '/proc/meminfo') ?? '';
        $load = self::call('sys_getloadavg');
        $diskTotal = self::call('disk_total_space', ABSPATH);
        $diskFree = self::call('disk_free_space', ABSPATH);

        return [
            'hostname' => self::call('gethostname'),
            'os' => preg_match('/^PRETTY_NAME="?([^"\n]+)/m', self::call('file_get_contents', '/etc/os-release') ?? '', $m) ? $m[1] : null,
            'kernel' => self::call('php_uname', 'r'),
            'phpPackage' => self::phpPackage(),
            'bootedAt' => preg_match('/^(\d+)/', self::call('file_get_contents', '/proc/uptime') ?? '', $m) ? gmdate('Y-m-d\TH:i:s\Z', time() - (int) $m[1]) : null,
            'cpuCount' => preg_match_all('/^processor\s*:/m', self::call('file_get_contents', '/proc/cpuinfo') ?? '') ?: null,
            'loadAverage' => is_array($load) ? array_map(fn($v) => round($v, 2), $load) : null,
            'memoryTotal' => preg_match('/^MemTotal:\s+(\d+) kB/m', $meminfo, $m) ? (int) $m[1] * 1024 : null,
            'memoryAvailable' => preg_match('/^MemAvailable:\s+(\d+) kB/m', $meminfo, $m) ? (int) $m[1] * 1024 : null,
            'diskTotal' => $diskTotal === null ? null : (int) $diskTotal,
            'diskFree' => $diskFree === null ? null : (int) $diskFree,
            'updates' => self::updates(),
        ];
    }

    /**
     * Version of the Debian/Ubuntu package PHP runs from, such as "8.3.6-0ubuntu0.24.04.5" or
     * "8.3.14-1+ubuntu24.04.1+deb.sury.org+1", read from dpkg's database. OS vendors backport security fixes without
     * changing PHP_VERSION, so the hub needs the package version to tell a patched vendor build from an old upstream one.
     * Null on other systems or when the file can't be read.
     */
    private static function phpPackage(): ?string
    {
        $status = self::call('file_get_contents', '/var/lib/dpkg/status');
        if (!is_string($status)) {
            return null;
        }

        $package = preg_quote('php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '-common', '/');
        foreach (preg_split('/\n\n+/', $status) as $stanza) {
            if (preg_match('/^Package: ' . $package . '$/m', $stanza)
                && preg_match('/^Status: install ok installed$/m', $stanza)
                && preg_match('/^Version: ([A-Za-z0-9.+:~-]{1,100})$/m', $stanza, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /**
     * Reads the file written by server/sh-support-server-report, keeping only known keys.
     */
    private static function updates(): ?array
    {
        // A root install writes SERVER_FILE; a non-root install writes to the home of the user PHP runs as.
        $files = [self::SERVER_FILE];
        $user = function_exists('posix_geteuid') ? self::call('posix_getpwuid', posix_geteuid()) : null;
        if (is_array($user) && !empty($user['dir'])) {
            $files[] = $user['dir'] . '/.sh-support/server.json';
        }

        $json = null;
        foreach ($files as $file) {
            $json = self::call('file_get_contents', $file, false, null, 0, 65536);
            if (is_string($json)) {
                break;
            }
        }
        $data = is_string($json) ? json_decode($json, true) : null;

        if (!is_array($data)) {
            return null;
        }

        $checkedAt = $data['checkedAt'] ?? null;
        $packages = $data['rebootPackages'] ?? null;

        return [
            'checkedAt' => is_string($checkedAt) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $checkedAt) ? $checkedAt : null,
            'available' => is_int($data['available'] ?? null) ? $data['available'] : null,
            'security' => is_int($data['security'] ?? null) ? $data['security'] : null,
            'rebootRequired' => is_bool($data['rebootRequired'] ?? null) ? $data['rebootRequired'] : null,
            'rebootPackages' => is_array($packages) ? array_values(array_filter($packages, 'is_string')) : null,
        ];
    }

    /**
     * Calls a PHP function that hosts may disable or that may fail (open_basedir, missing /proc), returning null instead.
     */
    private static function call(string $function, mixed ...$args): mixed
    {
        if (!function_exists($function)) {
            return null;
        }

        $result = @$function(...$args);

        return $result === false || $result === '' ? null : $result;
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
