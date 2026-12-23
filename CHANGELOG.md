# Changelog

## 1.1.1

- Add a second endpoint, `<report URL>/files`, listing every file under the web root that PHP could run (plus `.htaccess`, `.user.ini` and `php.ini`) with its MD5, size and change time. The hub compares it with the previous list and alerts on files nobody can account for, such as a planted web shell.

## 1.1.0

- Same code as 1.0.5. It was tagged before the file list was merged; use 1.1.1.

## 1.0.5

- Add `server.phpPackage`, the version of the installed `phpX.Y-common` Debian/Ubuntu package (for example `8.3.6-0ubuntu0.24.04.5`), read from `/var/lib/dpkg/status`. OS vendors backport security fixes without changing `PHP_VERSION`, so the hub uses it to recognize patched vendor builds.

## 1.0.4

- Add `server.bootedAt`, the time of the last reboot, read live from `/proc/uptime`.

## 1.0.3

- One-line server install: `server/install` and the report script are attached to each release, and the install command always uses the latest release.
- The server script no longer needs root. Installed as the PHP user, it writes `~/.sh-support/server.json`, and both plugins read it from the PHP user's home folder when `/var/lib/sh-support/server.json` is missing.

## 1.0.2

- Attach a WordPress plugin zip (`surprise-highway-support.zip`) to each GitHub release.
- Server setup script install step works as root or as `forge` via sudo.

## 1.0.1

- Replace `phpinfo` in the report with a sorted `extensions` list of loaded PHP extensions.
- Add `webServer` from `SERVER_SOFTWARE`.
- Add `server` resources (hostname, OS, kernel, CPU count, load, memory, disk) and `server.updates` from the optional `server/` cron script.
- Add a Craft plugin icon.

## 1.0.0

- Initial release of the Craft and WordPress report endpoints (`schemaVersion` 1).
