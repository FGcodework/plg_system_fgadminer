<p align="center">
  <img src="assets/logo.webp" alt="FG Adminer logo" width="128" height="128">
</p>

<h1 align="center">FG Adminer</h1>

<p align="center">
  <img src="https://img.shields.io/github/v/tag/FGcodework/plg_system_fgadminer?label=version&color=ff6b4a" alt="Version">
  <img src="https://img.shields.io/badge/Joomla-6-1a6877?logo=joomla&logoColor=white&color=blue" alt="Joomla 6">
  <img src="https://img.shields.io/badge/PHP-8.1+-777bb4?logo=php&logoColor=white&color=purple" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/Adminer-6.3.4-34567c" alt="Adminer 6.3.4">
  <img src="https://img.shields.io/badge/license-GPL--3.0-green" alt="License">
  <img src="https://img.shields.io/github/downloads/FGcodework/plg_system_fgadminer/total?color=brown" alt="Downloads">
  <a href="https://ko-fi.com/FGcodework"><img src="https://img.shields.io/badge/support-Ko--fi-F16061.svg?logo=ko-fi&logoColor=white" alt="Support on Ko-fi"></a>
</p>

A Joomla 6 system plugin that embeds [Adminer](https://www.adminer.org) (a
single-file database management tool) into the Joomla administrator, and
makes it available **to Super Users only**. It adds an "Adminer" icon to the
Home Dashboard and opens the tool inside the admin template
(`index.php?option=com_admin&view=sysinfo&fgadminer=true`) — with single
sign-on, so there is no second login: the database credentials are taken
from the site's `configuration.php` and are never typed in or shown.

It is a Joomla 6 port, with substantial security hardening, of the *Simple
Adminer* plugin by mediahof.

> **Adminer is a very powerful tool.** Anyone who reaches it can read and
> change the whole database. Install it only on sites where you accept that,
> and consider setting the IP allowlist (see below).

## Features

- **Super Users only** — authorization uses the Joomla Framework Session/User
  API (with a direct `#__session` fallback) and a fresh `core.admin` ACL check
  on **every** request, so revoking the right or logging out takes effect
  immediately.
- **Single sign-on** — no Adminer login form. The real database password is
  never stored in the PHP session or sent to the browser.
- **Optional IP allowlist** (exact IPs and CIDR, IPv4 and IPv6), with correct
  handling of reverse proxies (Cloudflare, nginx, load balancers): the proxy
  header is trusted only when the connection comes from a configured trusted
  proxy.
- **Fails closed** — disabling the plugin in the Extensions Manager really
  disables access to Adminer (the standalone endpoint checks the plugin state
  itself); any error while checking access means "denied".
- **Uniform denials** — "not logged in" and "not a Super User" produce the
  identical `403 Access denied.` response, so a stolen or guessed session
  cannot be used as a privilege oracle. The real reason goes to the audit log.
- **Access audit** — a technical log (`logs/fgadminer_access.php`: user, IP,
  user agent, denials) plus a summary entry in Joomla's native *User Actions
  Log* (about once per hour of use).
- **Embedding done safely** — the page is shown in an iframe; instead of
  weakening existing security headers, the plugin only *adds*
  `Content-Security-Policy: frame-ancestors 'self'`.
- **Databases** — MySQL/MariaDB, PostgreSQL and MS SQL Server (the driver is
  chosen from the `dbtype` in `configuration.php`; unix-socket hosts are
  supported).
- **Backend language follows the user's Joomla language** (for the languages
  Adminer supports).
- **Uninstall cleans up** after itself (audit log and the `media/fgadminer`
  folder).
- Quick Icon via the modern `SubscriberInterface` event API.

## Requirements

- Joomla 6 (developed and used on 6.1.x with the Atum administrator template)
- PHP 8.1 or newer
- A web server that executes `media/fgadminer/loader.php` (Apache, LiteSpeed,
  nginx and IIS are covered below)

## Installation

1. Download the latest ZIP from the
   [Releases](https://github.com/FGcodework/plg_system_fgadminer/releases) page.
2. In Joomla: **System → Install → Extensions**, upload the ZIP.
3. Enable **System - FG Adminer** under **System → Manage → Plugins**.
4. Open the Home Dashboard and use the **Adminer** icon.

If the site uses a security component that blocks PHP in `/media/` (e.g.
HTProtect), read [Compatibility with HTProtect](#compatibility-with-htprotect)
first.

## Settings

| Setting | Purpose |
|---|---|
| **Quick Icons panel (context)** | Which Quick Icons module on the Home Dashboard gets the Adminer icon. Default `mod_quickicon` (the default / "3rd Party" panel). For another panel check the module's *Group* field. |
| **IP Allowlist** | One IP or CIDR range per line; lines starting with `#` are ignored. Empty = no restriction. |
| **Reverse proxy header** | Header to read the real visitor IP from (`X-Forwarded-For`, `CF-Connecting-IP`, `X-Real-IP`, `True-Client-IP`). Leave empty if there is no proxy. |
| **Trusted proxies** | IPs/CIDR of **every** proxy between the visitor and the server that is allowed to set that header. Without this the header is ignored (it would be trivially forgeable). |
| **Query timeout (seconds)** | Maximum runtime of a single SQL query (1–600). Empty keeps Adminer's default (2 s). |

> Behind a reverse proxy, set **both** *Reverse proxy header* and *Trusted
> proxies* before using the allowlist. Otherwise the allowlist compares
> against the proxy's own IP, which either lets everyone in or locks everyone
> out, including you.
>
> `X-Forwarded-For` is evaluated from the **right**: trusted proxies are
> skipped and the first untrusted address is taken as the client, so values
> forged by the visitor on the left of the chain are ignored. This means
> *Trusted proxies* must list every proxy in the chain (for example both
> Cloudflare and your own nginx). The single-value headers
> (`CF-Connecting-IP`, `X-Real-IP`, `True-Client-IP`) are only as reliable as
> the proxy that sets them — make sure it overwrites them.

## Compatibility with HTProtect

If the site uses **HTProtect** (or another component that writes restrictive
`.htaccess` rules into upload/media folders), two independent things are
needed to make Adminer reachable. The plugin handles only one of them
automatically.

### 1. HTProtect → File Shield → "Allow folders completely, including PHP execution"

**This has to be set manually** in the HTProtect component (Joomla admin →
HTProtect → File Shield):

```
media/fgadminer
```

Without this exception HTProtect blocks requests to
`media/fgadminer/loader.php` in the main `.htaccess` (section `[7] File
shield`, a `mod_rewrite` rule with `[F]`) — before Apache even looks at any
`.htaccess` in a subfolder. Without this step the plugin **will not work**,
whatever else is configured.

This is part of another extension's (HTProtect's) configuration, so the
plugin package cannot write it automatically — remember it when installing on
a new site or under a different HTProtect setup.

### 2. `media/fgadminer/.htaccess` (part of the package)

This one happens **automatically** — the plugin ships its own `.htaccess` in
`media/fgadminer/`, installed/updated together with the plugin. It solves one
thing: HTProtect's "Upload folder hardening" writes its own `.htaccess` into
`/media/` (the parent folder) that blocks PHP execution via `<FilesMatch>` +
`Require`/`Order,Deny`. Apache applies the nearest `.htaccess`, so the file in
`media/fgadminer/` takes precedence and re-allows PHP for `loader.php`.

It is deliberately **simple** — a single `<FilesMatch>`/`Require` pair scoped
to `loader.php`. Version 2.8.7 briefly shipped a stricter variant (a separate
block explicitly denying everything except `loader.php`, using a
negative-lookahead regex); on one real hosting setup Apache/LiteSpeed then
returned a generic 403 "Forbidden" for `loader.php` **itself** (probably
because of how that particular Apache build merges directives across several
`<FilesMatch>` blocks in one file — not something that can be safely guessed
without testing on the actual server). Version 2.8.9 therefore went back to
the simple, proven pattern.

This is **not a problem in practice**: `adminer.php`,
`fgadminer_joomla_class.php` and everything in `src/` carry their own
`defined('_JEXEC') or die;` guard (enforced by PHP itself, independent of the
web server and of `.htaccess` support — see
[Updating the bundled Adminer](#updating-the-bundled-adminer)), so even if
this rule were the only active restriction (no HTProtect on the site), direct
access to those other files is still harmless. The job of this `.htaccess` is
therefore narrower than "deny everything else": it exists purely to re-open
`loader.php` when something upstream (e.g. HTProtect) has blanket-blocked PHP
in `/media/`.

If HTProtect ever starts writing a dir-shield rule into `media/fgadminer/`
as well (currently it skips the folder when the exception from step 1 is set
— status "skipped (PHP exception)"), this file may get overwritten. In that
case reinstall/update the plugin (it is restored from the package) or restore
it manually with this content:

```apache
<FilesMatch "(?i)^loader\.php$">
    <IfModule mod_authz_core.c>
        Require all granted
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order deny,allow
        Allow from all
    </IfModule>
</FilesMatch>
```

### Summary

| Layer | Where | What it solves |
|---|---|---|
| File Shield exception | HTProtect component (manual) | The main `.htaccess`, blocking at the `mod_rewrite` level |
| `media/fgadminer/.htaccess` | Plugin package (automatic) | The dir-shield in `/media/.htaccess`, blocking at the `<FilesMatch>`/`Require` level |
| `defined('_JEXEC') or die;` in every PHP file except `loader.php` | Plugin code (automatic) | The real, web-server-independent protection against direct execution — see [Updating the bundled Adminer](#updating-the-bundled-adminer) |

The first two must be set at the same time on sites with the HTProtect File
Shield restriction — one without the other is not enough. The third layer
always works, independently of the other two.

## Web servers other than Apache (nginx, IIS)

`.htaccess` only works on Apache and Apache-compatible servers (LiteSpeed).
**nginx** and **IIS** do not read it at all — there, the only real protection
against direct execution of the files is the `defined('_JEXEC') or die;` guard
in the plugin code, which works on every web server. The following are
**optional additional** layers for those two servers, analogous to what
`.htaccess` does on Apache.

### nginx

Add this to the site configuration (the vhost/server block):

```nginx
location ^~ /media/fgadminer/ {
    location = /media/fgadminer/loader.php {
        fastcgi_pass php-fpm;
        include fastcgi_params;
    }
    location ~ \.php$ {
        return 404;
    }
}
```

**Change `fastcgi_pass php-fpm;`** to the value you already use elsewhere in
your nginx configuration for PHP (e.g.
`fastcgi_pass unix:/run/php/php8.3-fpm.sock;` or
`fastcgi_pass 127.0.0.1:9000;`) — the exact value is specific to every server
and cannot be prefilled universally.

### IIS

The package contains `media/fgadminer/web.config` — installed/updated
automatically with the plugin, like `.htaccess`. It **does, however, require
manual verification** of two values in the file before deployment to a
specific IIS server (the exact procedure is in the comment at the top of the
file): the name of the PHP FastCGI handler and the path to `php-cgi.exe` differ
between IIS installations, depending on how PHP was set up on the given
server.

## Updating the bundled Adminer

**Currently bundled: Adminer 6.3.4.** SHA-256 of `media/adminer.php` after the
`_JEXEC` guard was added (see below):

```
cc37185afd5619d346580bfcaa04df37e5d5aeb0cfcdc98f4261dcab9457c054
```

Recompute it with `sha256sum media/adminer.php` (or
`Get-FileHash -Algorithm SHA256` on Windows). Update the version and checksum
here every time the file is updated, so it is obvious at a glance what exactly
is bundled.

`media/adminer.php` is the single-file tool downloaded from
[adminer.org](https://www.adminer.org), with exactly one change. On every
update to a new version (download the new `adminer-X.Y.Z.php` and replace
`media/adminer.php` with it) one manual step is **required**:

**Add `defined('_JEXEC') or die;` right after the `namespace Adminer;`
declaration at the start of the file.**

Without this guard the file is directly executable over HTTP (independently of
the `.htaccess` above, which is only an additional, not the sole, layer of
protection) — Adminer would start in a full, completely unauthorized login
mode, available to anyone on the internet. This is **not theoretical**: it
happened during the manual update to version 6.0.0, because the upstream
Adminer file does not contain this protection by itself (it is a pure, generic
tool that knows nothing about Joomla's `_JEXEC` convention).

Adminer 5.x and 6.x have the file in this form (minified, the line break
preserved exactly like this):

```php
<?php
/** Adminer - Compact database management
...
*/
namespace
Adminer;if(isset($_GET["status"]))$_GET["variables"]=$_GET["status"];...const
VERSION="6.3.4";error_reporting(24575);...
```

(The exact content right after `Adminer;` changes between versions — 6.0.x had
`const` there directly, 6.3.x starts with `if(isset($_GET["status"]))…`. That
does not matter: the guard always goes immediately after `Adminer;`.)

The guard has to be inserted **exactly like this** — immediately after
`Adminer;`, before everything else:

```php
namespace
Adminer;
defined('_JEXEC') or die;
if(isset($_GET["status"]))$_GET["variables"]=$_GET["status"];...const
VERSION="6.3.4";error_reporting(24575);...
```

**Important:** the guard must not go before `namespace Adminer;` — PHP
requires `namespace` to be the very first statement in the file (after
comments/whitespace it is fine); any other code before it causes the fatal
error `Namespace declaration statement has to be the very first statement`.

The script [`tools/patch-adminer.php`](tools/patch-adminer.php) does exactly
this step automatically and is idempotent:

```
php tools/patch-adminer.php media/adminer.php
```

It runs `php -l` on the result. After patching, also check the new version
against the plugin: the `AdminerJoomla` class in
`media/fgadminer_joomla_class.php` overrides several Adminer methods
(`name`, `credentials`, `database`, `permanentLogin`, `login`, `queryTimeout`,
`csp`, `head`, `headers`), and Adminer can change its internals between
versions (as it did for the server/host syntax in 6.3).

## Development

```
composer install
composer test    # PHPUnit — the pure-logic classes (ACL evaluation, IP matching, client-IP resolution, driver/host mapping)
composer cs      # PHPCS (PSR-12, which Joomla itself uses)
composer stan    # PHPStan, level 6
```

The logo (`assets/logo.*`) is generated by `assets/make_logo_fgadminer.py`
(Pillow + Playwright); it is not part of the installable package.

Releasing: bump `<version>` in `fgadminer.xml`, add a `## X.Y.Z` section to
`CHANGELOG.md`, push, then push the tag `vX.Y.Z`. The Release workflow
(`.github/workflows/release.yml`) builds the install ZIP
(`python3 tools/build-release.py`), creates the GitHub Release and updates
`updates.xml` (version, download URL, SHA-256) on `master`.

The same checks run in GitHub Actions (`.github/workflows/ci.yml`). The classes
that talk to the database, the Joomla framework or cookies are not
unit-tested; they were verified by hand on real sites.

## Status

What has actually been verified, and what has not:

- Used on live Joomla 6.1.x sites with MySQL/MariaDB.
- The single sign-on flow of the bundled Adminer 6.3.4 was also run
  end-to-end against MariaDB 10.11 (TCP and the `localhost:/path/to/socket`
  host form) and PostgreSQL 16, outside Joomla with the real plugin classes.
  MS SQL Server is mapped but untested.
- Known issue on PostgreSQL: the page the plugin opens first
  (`loader.php` without parameters) redirects to itself in a loop, because
  Adminer expects `db=` in the URL to add the schema. MySQL/MariaDB is not
  affected.
- PHPCS and PHPStan were run locally against the exact configuration
  (phpcs 3.13, PHPStan 1.12); PHPUnit runs in the GitHub Actions workflow.
  Live behaviour of the security fixes on a real Joomla site is covered by
  the unit tests and test harnesses, not by an automated integration test.

## Support this project

This plugin is free and open source. If it saves you time, you can leave a
one-off tip on Ko-fi. Entirely optional.

[![ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/FGcodework)

## License and credits

GNU General Public License version 3 — see [LICENSE](LICENSE).

Based on the *Simple Adminer* plugin by mediahof (© 2013 - 2015 mediahof,
GPLv3), ported to Joomla 6 and extended with the security features above.

The bundled [Adminer](https://www.adminer.org) is © Jakub Vrana and is
available under the Apache License 2.0 or the GNU GPL version 2.
