<?php

namespace SurpriseHighway\Support;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lists every file under the web root that PHP could run, plus the config files that decide what PHP runs
 * (.htaccess, .user.ini, php.ini), each with a hash. The hub keeps the previous list and alerts on changes; nothing is
 * stored on the site, where someone who can plant a file could also edit the record.
 *
 * Keep in step with craft/src/services/PublicFiles.php, which is the same class.
 */
final class PublicFiles
{
    /** Seconds before giving up. An unfinished list is marked incomplete, never passed off as the whole one. */
    public const BUDGET = 25.0;

    /** Also matches shell.php.jpg, which some Apache setups run as PHP. */
    private const PHP_NAME = '/\.(?:php\d*|phtml?|pht|phar|phps)(?:\.|$)/i';
    private const CONFIG_NAME = '/^(?:\.htaccess|\.user\.ini|php\.ini)$/i';

    /** @var array<string, array{0: ?string, 1: ?int, 2: ?int}> path => [md5, bytes, last changed], nulls when unreadable */
    private array $files = [];
    /** @var array<string, true> real paths of folders already listed, so linked folders can't loop */
    private array $seen = [];
    private int $inert = 0;
    private float $deadline;

    /** @return array{complete: bool, inert: int, files: array<string, array{0: ?string, 1: ?int, 2: ?int}>} */
    public static function scan(string $root, float $budget = self::BUDGET): array
    {
        $scan = new self();
        $scan->deadline = microtime(true) + $budget;
        $complete = $scan->folder(rtrim($root, '/'), '');
        ksort($scan->files, SORT_STRING);

        return ['complete' => $complete, 'inert' => $scan->inert, 'files' => $scan->files];
    }

    /** False when time ran out. */
    private function folder(string $dir, string $prefix): bool
    {
        $real = realpath($dir);
        if ($real === false || isset($this->seen[$real])) {
            return true;
        }
        $this->seen[$real] = true;

        $handle = @opendir($dir);
        if ($handle === false) {
            // A folder PHP can't list is itself worth knowing about.
            $this->files[self::utf8($prefix ?: '/')] = [null, null, null];
            return true;
        }

        $folders = [];
        while (($name = readdir($handle)) !== false) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (microtime(true) > $this->deadline) {
                closedir($handle);
                return false;
            }
            if (is_dir("$dir/$name")) {
                $folders[] = $name;
            } elseif (preg_match(self::CONFIG_NAME, $name)) {
                $this->file("$dir/$name", $prefix . $name, false);
            } elseif (preg_match(self::PHP_NAME, $name)) {
                $this->file("$dir/$name", $prefix . $name, true);
            }
        }
        closedir($handle);

        foreach ($folders as $name) {
            if (!$this->folder("$dir/$name", "$prefix$name/")) {
                return false;
            }
        }

        return true;
    }

    private function file(string $file, string $path, bool $php): void
    {
        // Only regular files are opened: reading a named pipe would hang.
        $size = is_file($file) ? @filesize($file) : false;
        // Change time, unlike modified time, can't be set back with touch().
        $changed = @filectime($file);

        if ($php && $size !== false && self::isInert($file, $size)) {
            $this->inert++;
            return;
        }

        $hash = $size === false ? false : @md5_file($file);
        $this->files[self::utf8($path)] = [$hash ?: null, $size === false ? null : $size, $changed ?: null];
    }

    /**
     * True for files that do nothing when requested, which plugins write all the time: "Silence is golden" index files,
     * and cache or log data behind an opening exit. Anything in doubt counts as code.
     */
    private static function isInert(string $file, int $size): bool
    {
        if ($size === 0) {
            return true;
        }

        $head = @file_get_contents($file, false, null, 0, 2048);
        if (!is_string($head)) {
            return false;
        }

        // An exit with nothing but a plain string or number in it, as the first statement.
        if (preg_match('~^<\?php\s+(?:exit|die)\s*(?:\(\s*(?:\'[^\'\\\\]*\'|"[^"\\\\$]*"|\d*)\s*\))?\s*(?:;|\?>)~i', $head)) {
            return true;
        }

        if ($size > 2048 || !str_starts_with($head, '<?php') || !function_exists('token_get_all')) {
            return false;
        }

        foreach (token_get_all($head) as $token) {
            $harmless = is_array($token) && (
                in_array($token[0], [T_OPEN_TAG, T_CLOSE_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
                || ($token[0] === T_INLINE_HTML && trim($token[1]) === '')
            );
            if (!$harmless) {
                return false;
            }
        }

        return true;
    }

    /** JSON can't carry other bytes, and one odd file name must not take the whole list down. */
    private static function utf8(string $path): string
    {
        return preg_match('//u', $path) ? $path : '(not UTF-8) ' . rawurlencode($path);
    }
}
