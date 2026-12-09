# Server report script

`sh-support-server-report` runs hourly from cron and writes package update and reboot status to `~/.sh-support/server.json` (or `/var/lib/sh-support/server.json` when installed as root). Both plugins read that file into `server.updates`; without it, `server.updates` is `null`. Everything else in `server` is read live by PHP and needs no script.

Debian and Ubuntu only. It runs `apt-get -s dist-upgrade`, a dry run against the package lists that `apt-daily` already refreshes, so it installs and downloads nothing. Managed hosts such as WP Engine give no shell or cron; skip it there.

## Install

Run as the user PHP runs as, `forge` on Forge. No root or sudo needed:

```bash
bash -c "$(curl -fsSL https://github.com/surprisehighway/SH-Support/releases/latest/download/install)"
```

**Use the PHP user.** The plugins only find the report in the home folder of the user PHP runs as; installed under any other user, `server.updates` stays `null`. On Forge that is `forge` unless the site uses site isolation, where each site runs as its own user. To check, list the PHP-FPM worker users on the server:

```bash
ps -eo user=,args= | grep '[p]hp-fpm: pool' | awk '{print $1}' | sort -u
```

It installs the script to `~/.local/bin`, adds a line to that user's crontab, runs the script once, and prints the result, so you don't wait an hour to find out it works. The installer ([`install`](install)) comes from the latest tagged release, never `main`. Rerunning it is safe and is also how to upgrade.

The plugins look for the file in the home folder of the user PHP runs as. If sites on a server run as different users (Forge site isolation), either install once per user or run the same command as root (a Forge Recipe with user `root`), which writes to `/var/lib/sh-support/` instead, readable by every site.

## Output

```json
{"checkedAt":"2026-11-30T09:17:00Z","available":12,"security":5,"rebootRequired":true,"rebootPackages":["linux-image-6.8.0-49-generic"]}
```

`security` counts upgrades coming from a `-security` archive. The plugins pass through only these five keys with the expected types, so nothing else written to the file reaches the hub. A `checkedAt` older than a couple of hours means the cron job stopped.

## Remove

As the user that installed it:

```bash
crontab -l | grep -v sh-support-server-report | crontab -
rm -rf ~/.local/bin/sh-support-server-report ~/.sh-support
```

For a root install:

```bash
sudo rm -f /etc/cron.d/sh-support /usr/local/bin/sh-support-server-report
sudo rm -rf /var/lib/sh-support
```
