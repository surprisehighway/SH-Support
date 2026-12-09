# Server report script

`sh-support-server-report` runs hourly as root and writes package update and reboot status to `/var/lib/sh-support/server.json`. Both plugins read that file into `server.updates`; without it, `server.updates` is `null`. Everything else in `server` is read live by PHP and needs no script.

Debian and Ubuntu only. It runs `apt-get -s dist-upgrade`, a dry run against the package lists that `apt-daily` already refreshes, so it installs and downloads nothing. Managed hosts such as WP Engine have no root cron; skip it there.

## Install

As root (for example a Forge Recipe with user `root`):

```bash
bash -c "$(curl -fsSL https://github.com/surprisehighway/SH-Support/releases/latest/download/install)"
```

Over SSH as `forge` (asks for the sudo password):

```bash
sudo bash -c "$(curl -fsSL https://github.com/surprisehighway/SH-Support/releases/latest/download/install)"
```

The installer ([`install`](install)) comes from the latest tagged release, never `main`. It installs the script to `/usr/local/bin`, adds `/etc/cron.d/sh-support`, runs the script once, and prints the result, so you don't wait an hour to find out it works. Rerunning it is safe and is also how to upgrade.

One script per server covers every site on it.

## Output

```json
{"checkedAt":"2026-11-30T09:17:00Z","available":12,"security":5,"rebootRequired":true,"rebootPackages":["linux-image-6.8.0-49-generic"]}
```

`security` counts upgrades coming from a `-security` archive. The plugins pass through only these five keys with the expected types, so nothing else written to the file reaches the hub. A `checkedAt` older than a couple of hours means the cron job stopped.

## Remove

```bash
sudo rm -f /etc/cron.d/sh-support /usr/local/bin/sh-support-server-report
sudo rm -rf /var/lib/sh-support
```
