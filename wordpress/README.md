# Surprise Highway Support for WordPress

WordPress plugin. It adds one REST route that returns the report described in the [root README](../README.md). No settings screen and no options.

Requires WordPress 6.4+ and PHP 8.1+.

## Install

Copy this `wordpress/` directory to `wp-content/plugins/surprise-highway-support/` on the site. Then pick one:

**Must-use loader (preferred).** Copy `mu-plugins/surprise-highway-support-loader.php` to `wp-content/mu-plugins/`. The plugin loads on every request and an admin cannot deactivate it. In the Plugins screen it will show as inactive; that is expected.

**Normal activation.** Activate Surprise Highway Support in the Plugins screen, or `wp plugin activate surprise-highway-support`.

Using both is safe; the plugin only loads once.

## Token

Generate one per site and store the same value on the website entry in the hub:

```bash
openssl rand -hex 32
```

Define it in `wp-config.php` above the "That's all, stop editing!" line (the practical option on WP Engine):

```php
define('SH_SUPPORT_TOKEN', 'paste-token-here');
```

Or set the `SH_SUPPORT_TOKEN` environment variable. The constant wins if both exist. Until a 32+ character token is set, the endpoint returns 404.

## Check

```bash
curl -sS -D - \
  -H "Authorization: Bearer $SH_SUPPORT_TOKEN" \
  -H "X-SH-Support-Token: $SH_SUPPORT_TOKEN" \
  -H "Accept: application/json" \
  "https://example.com/wp-json/surprise-highway-support/v1/report"
```

If the response is 401 with a correct token, the server is probably stripping `Authorization`; the `X-SH-Support-Token` header covers that. If a security plugin (Wordfence, "Disable REST API") blocks the route, allow-list `surprise-highway-support/v1`.
