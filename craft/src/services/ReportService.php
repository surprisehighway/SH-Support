<?php

namespace surprisehighway\support\services;

use Craft;
use craft\helpers\App;
use craft\utilities\SystemReport;
use craft\web\View;
use Throwable;
use yii\base\Component;

class ReportService extends Component
{
    public const SCHEMA_VERSION = 1;
    public const MIN_TOKEN_LENGTH = 32;
    public const SERVER_FILE = '/var/lib/sh-support/server.json';

    /**
     * Returns the configured token, or null when it is missing or too short.
     */
    public function getToken(): ?string
    {
        $token = App::env('SH_SUPPORT_TOKEN');

        if (!is_string($token)) {
            return null;
        }

        $token = trim($token);

        return strlen($token) >= self::MIN_TOKEN_LENGTH ? $token : null;
    }

    public function build(): array
    {
        $db = Craft::$app->getDb();

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'cms' => 'craft',
            'cmsVersion' => Craft::$app->getVersion(),
            'phpVersion' => PHP_VERSION,
            'webServer' => ($_SERVER['SERVER_SOFTWARE'] ?? '') ?: null,
            'mysqlVersion' => (string)$db->getSchema()->getServerVersion(),
            'databaseDriver' => $db->getDriverLabel(),
            'php' => [
                'memoryLimit' => (string)ini_get('memory_limit'),
                'uploadMaxFilesize' => (string)ini_get('upload_max_filesize'),
                'postMaxSize' => (string)ini_get('post_max_size'),
                'maxExecutionTime' => (string)ini_get('max_execution_time'),
                'maxInputVars' => (string)ini_get('max_input_vars'),
            ],
            'extensions' => $this->extensions(),
            'server' => $this->server(),
            'plugins' => $this->plugins(),
            'systemReport' => $this->systemReport(),
            'reportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * Files PHP could run under the web root (see PublicFiles). A separate request from the report because it reads
     * every one of them.
     */
    public function files(): array
    {
        // The folder of the index.php answering this request.
        $root = realpath(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: Craft::getAlias('@webroot');

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'cms' => 'craft',
            'cmsVersion' => Craft::$app->getVersion(),
            'root' => $root,
            'components' => [],
            ...PublicFiles::scan($root),
            'reportedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ];
    }

    private function plugins(): array
    {
        $plugins = [];

        foreach (Craft::$app->getPlugins()->getAllPluginInfo() as $handle => $info) {
            $plugins[] = [
                'name' => $info['name'] ?? $handle,
                'handle' => $handle,
                'package' => $info['packageName'] ?? null,
                'version' => $info['version'] ?? null,
                'installed' => (bool)($info['isInstalled'] ?? false),
                'enabled' => (bool)($info['isEnabled'] ?? false),
                'updateAvailable' => null,
            ];
        }

        return $plugins;
    }

    private function extensions(): array
    {
        $extensions = get_loaded_extensions();
        sort($extensions, SORT_STRING | SORT_FLAG_CASE);
        return $extensions;
    }

    private function server(): array
    {
        $root = Craft::getAlias('@root');
        $meminfo = self::call('file_get_contents', '/proc/meminfo') ?? '';
        $load = self::call('sys_getloadavg');
        $diskTotal = self::call('disk_total_space', $root);
        $diskFree = self::call('disk_free_space', $root);

        return [
            'hostname' => self::call('gethostname'),
            'os' => preg_match('/^PRETTY_NAME="?([^"\n]+)/m', self::call('file_get_contents', '/etc/os-release') ?? '', $m) ? $m[1] : null,
            'kernel' => self::call('php_uname', 'r'),
            'phpPackage' => self::phpPackage(),
            'bootedAt' => preg_match('/^(\d+)/', self::call('file_get_contents', '/proc/uptime') ?? '', $m) ? gmdate('Y-m-d\TH:i:s\Z', time() - (int)$m[1]) : null,
            'cpuCount' => preg_match_all('/^processor\s*:/m', self::call('file_get_contents', '/proc/cpuinfo') ?? '') ?: null,
            'loadAverage' => is_array($load) ? array_map(fn($v) => round($v, 2), $load) : null,
            'memoryTotal' => preg_match('/^MemTotal:\s+(\d+) kB/m', $meminfo, $m) ? (int)$m[1] * 1024 : null,
            'memoryAvailable' => preg_match('/^MemAvailable:\s+(\d+) kB/m', $meminfo, $m) ? (int)$m[1] * 1024 : null,
            'diskTotal' => $diskTotal === null ? null : (int)$diskTotal,
            'diskFree' => $diskFree === null ? null : (int)$diskFree,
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

    private function systemReport(): ?string
    {
        $view = Craft::$app->getView();
        $oldMode = $view->getTemplateMode();

        try {
            // contentHtml() renders a control panel template, and /actions/ requests default to site mode.
            $view->setTemplateMode(View::TEMPLATE_MODE_CP);
            return SystemReport::contentHtml();
        } catch (Throwable $e) {
            Craft::error($e, __METHOD__);
            return null;
        } finally {
            $view->setTemplateMode($oldMode);
        }
    }
}
