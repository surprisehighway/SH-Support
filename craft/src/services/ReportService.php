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
            'mysqlVersion' => (string)$db->getSchema()->getServerVersion(),
            'databaseDriver' => $db->getDriverLabel(),
            'php' => [
                'memoryLimit' => (string)ini_get('memory_limit'),
                'uploadMaxFilesize' => (string)ini_get('upload_max_filesize'),
                'postMaxSize' => (string)ini_get('post_max_size'),
                'maxExecutionTime' => (string)ini_get('max_execution_time'),
                'maxInputVars' => (string)ini_get('max_input_vars'),
            ],
            'plugins' => $this->plugins(),
            'phpinfo' => $this->phpinfo(),
            'systemReport' => $this->systemReport(),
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

    private function phpinfo(): ?string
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

        $config = Craft::$app->getConfig();

        return self::redact($html, [
            $this->getToken(),
            $config->getDb()->password,
            $config->getGeneral()->securityKey,
        ]);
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

    /**
     * Replaces known secret values and credential-looking query parameters with [redacted].
     *
     * @param array<string|null> $secrets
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
