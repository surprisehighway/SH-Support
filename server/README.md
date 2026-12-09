# Server report script

`sh-support-server-report` runs hourly as root and writes package update and reboot status to `/var/lib/sh-support/server.json`. Both plugins read that file into `server.updates`; without it, `server.updates` is `null`. Everything else in `server` is read live by PHP and needs no script.

Debian and Ubuntu only. It runs `apt-get -s dist-upgrade`, a dry run against the package lists that `apt-daily` already refreshes, so it installs and downloads nothing. Managed hosts such as WP Engine have no root cron; skip it there.

## Install

Run as root (a Forge Recipe with user `root`) or over SSH as `forge`, which needs the sudo password. Every command uses `sudo` so it works either way; `/usr/local/bin` and `/etc/cron.d` are root-owned, so writing there directly as `forge` fails with `curl: (23) Failure writing output to destination`.

Pin the URL to a release tag, never `main`, since this runs as root.

```bash
(
set -e
tmp=$(mktemp)
curl -fsSL https://raw.githubusercontent.com/surprisehighway/SH-Support/1.0.1/server/sh-support-server-report -o "$tmp"
head -1 "$tmp" | grep -q '^#!' || { echo "Download is not the script"; exit 1; }
sudo install -o root -g root -m 755 "$tmp" /usr/local/bin/sh-support-server-report
rm -f "$tmp"
echo '17 * * * * root /usr/local/bin/sh-support-server-report' | sudo tee /etc/cron.d/sh-support >/dev/null
sudo chmod 644 /etc/cron.d/sh-support
sudo /usr/local/bin/sh-support-server-report && cat /var/lib/sh-support/server.json
)
```

The parentheses run it in a subshell, so if a step fails the install stops there and your SSH session stays open. The last command runs the script once and prints the result, so you don't wait an hour to find out it works. Rerunning the block is safe and is also how to upgrade: change the tag and run it again.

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
