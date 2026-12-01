# Surprise Highway Support for Craft CMS

Craft 5 plugin (`surprisehighway/craft-support`, handle `_surprise-highway-support`). It adds one anonymous endpoint that returns the report described in the [root README](../README.md). No control panel section, settings, templates, or migrations.

The leading underscore makes it a Craft private plugin: Craft does not send it to the Plugin Store for license or update checks, and the handle cannot collide with a Plugin Store plugin.

Requires Craft `^5.0` and PHP 8.2+.

## Install

```bash
composer require surprisehighway/craft-support
php craft plugin/install _surprise-highway-support
```

If the package is not on Packagist yet, first add the public GitHub repository to the site's `composer.json`. No GitHub token is needed:

```json
"repositories": [
  { "type": "vcs", "url": "https://github.com/surprisehighway/SH-Support.git" }
]
```

Commit the resulting `config/project/` change so the plugin is installed on deploy.

## Token

Set `SH_SUPPORT_TOKEN` in the site environment: the uncommitted `.env`, Forge environment, or DeployHQ config. Never in project config. Use the same value as the website entry in the hub.

```bash
openssl rand -hex 32
```

Until the variable is set (32+ characters), the endpoint returns 404.

## Check

```bash
curl -sS -D - \
  -H "Authorization: Bearer $SH_SUPPORT_TOKEN" \
  -H "X-SH-Support-Token: $SH_SUPPORT_TOKEN" \
  -H "Accept: application/json" \
  "https://example.com/actions/_surprise-highway-support/report"
```

If the site uses a custom `actionTrigger`, replace `actions` with it. If the response is 401 with a correct token, the server is probably stripping `Authorization`; the `X-SH-Support-Token` header covers that, or see the `.htaccess` fix in the root README.

The endpoint also answers while the system is set offline.
