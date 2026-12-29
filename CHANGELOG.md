# Changelog

All notable changes to **plg_system_fgadminer** (Joomla 6 port of the Simple
Adminer plugin). Newest first. Versioning is `MAJOR.MINOR.PATCH`.

Entries marked **Security** are the ones worth reading before upgrading from an
older release. Most of the security findings in 2.8.x–2.9.x came from a
third-party review.

## 3.0.14
- Fixed an endless redirect on PostgreSQL sites: the page the plugin opens
  first (`loader.php` without parameters) has no `db=` in the URL, so Adminer
  could not add the schema and redirected to the same URL forever. The loader
  now redirects once to a complete URL. The same applies to MS SQL Server
  (same Adminer code, not tested live). MySQL/MariaDB is not affected.
- Unit tests for the new `AdminerDriverResolver::missingDatabaseRedirect()`.

## 3.0.13
- **Security: bundled Adminer updated 6.3.2 → 6.3.4**, re-patched with the
  `_JEXEC` guard. SHA-256 of the patched file:
  `cc37185afd5619d346580bfcaa04df37e5d5aeb0cfcdc98f4261dcab9457c054`.
  Upstream security fixes included:
  - GHSA-g58q-jvwr-x3pg (MySQL/MariaDB): text stored in a table row could run
    as SQL when a dump was imported. **This affected the plugin.**
  - GHSA-g5w4-6gc3-67v9: a crafted link could sort by any SQL function.
    **This affected the plugin** (for a logged-in Super User).
  - GHSA-ppcf-545x-q33p (critical, code execution before login via PDO
    PostgreSQL): the attack needs a visitor-supplied database name, which the
    plugin always overrides with Joomla's own configuration, behind the
    Super User check.
- Overridden `AdminerJoomla` method signatures checked against 6.3.4; no code
  change needed.
- README: documented a known redirect loop on PostgreSQL sites (not new).

## 3.0.12
- Query timeout setting is validated strictly: only a plain whole number of
  seconds counts (1–600, larger values capped). A decimal such as `1.9`, a
  signed or exponent form (`+5`, `1e3`) or text is now ignored (Adminer's
  default stays) instead of being silently truncated to `1`. The settings
  form only allows whole numbers, so this only affects hand-edited values.
- Comments in `AuditLogger` brought in line with the actual behaviour: the
  technical log line is written once per full verification (at the latest
  hourly, thanks to the token's absolute lifetime), the Action Log entry at
  most every 55 minutes. Internal method renamed
  `writeActionLogOncePerSession()` → `writeActionLogThrottled()`.

## 3.0.11
- **Security (Windows, hardening):** uninstall cleanup of `media/fgadminer`
  no longer relies on `is_link()` alone. On Windows an NTFS junction may not be
  reported as a link while `is_dir()` follows it, so recursive deletion could
  have entered the junction's target. Every sub-directory must now resolve
  (`realpath()`) to exactly `<parent>/<name>`; anything else - and a root that
  resolves elsewhere - is treated as a link and only the link itself is
  removed. Verified on Linux with a symlink that was deliberately hidden from
  `is_link()` (old code deleted the target's files, new code keeps them); not
  tested on a real Windows/NTFS junction.

## 3.0.10
- No change to the plugin itself. New release workflow
  (`.github/workflows/release.yml`) and `tools/build-release.py`: pushing a
  `vX.Y.Z` tag builds the install ZIP, creates the GitHub Release and updates
  `updates.xml` (version, download URL, SHA-256). Release steps documented in
  the README.

## 3.0.9
- CI fixes after the first GitHub Actions run (no functional change to the
  plugin): PHPCS now passes cleanly — one blank line after the `<?php` tag in
  every file (PSR-12), three over-long lines wrapped, a stray blank line
  removed in `Authenticator.php`. `phpcs.xml.dist` exempts the Joomla
  `defined('_JEXEC') or die;` guard (side-effects sniff) and the two
  non-namespaced classes that Joomla/Adminer load by name.
- PHPStan (level 6) now runs without Joomla/Adminer installed:
  new `phpstan-stubs.php` declares the few base types, `phpstan.neon.dist`
  ignores only unknown symbols from the Joomla/Adminer namespaces; added
  missing docblock types in `PluginSettings`, `getSubscribedEvents()` and
  `adminer_object()`.
- Workflow: `actions/checkout@v5` (Node.js 20 deprecation), PHPStan memory limit.
- README: logo in the header (`assets/`).

## 3.0.8
- The Quick Icons button on the Home Dashboard and the page title of the
  Adminer view are now labelled "FG Adminer" (was "Adminer"), in line with
  the FG plugin series.

## 3.0.7
Follow-ups from the same external review.
- **Audit entries now really happen about once per hour of use.** The
  access audit is written only on a full verification, and the fast-path
  token was renewed on every request, so continuous work could skip it
  indefinitely — how often it ran depended on Joomla's Session Lifetime
  (the 2.9.8 entry's "once per active 5-minute window" was inaccurate).
  The token now carries the time of the last full verification
  (`userId|issuedAt|sessionId|startedAt|hmac`) and expires 3600 s after it,
  however often it was renewed, which forces a full verification — and with
  it the technical log line and, throttled to 55 minutes, the Action Log
  entry — at least hourly. This also gives the sliding window the upper bound
  that 2.10.2 noted it lacked. Tokens from older versions are simply not
  accepted once (one extra full verification after the update).
  Tested `SessionToken::validate()` on fresh, renewed (3599 s / 3601 s since
  start), expired-window, tampered-`startedAt`, wrong-secret, old-format and
  garbage cookies, and that renewal carries `startedAt` over; not run live.
- **Query timeout is now a whole number of seconds** (`int`, 1–600), matching
  the settings field; empty, zero, negative or non-numeric values keep
  Adminer's default, values above 600 are capped at 600 (previously any
  positive float was accepted).
- Fixed the `IpMatcher` comment, which claimed that `::ffff:192.0.2.1` and
  `192.0.2.1` match; the code (and the changelog) treat them as different
  addresses.
- **Not changed, documented in `SessionToken`:** the "Secure" cookie flag still
  honors `X-Forwarded-Proto` without the trusted-proxies list. The header only
  affects the requester's own cookie; a forged value can at most make it
  Secure over plain HTTP, so the fast path is not used — it cannot weaken
  anything, while requiring a trusted proxy would drop the flag for sites
  behind a TLS-terminating proxy without that setting.

## 3.0.6
- **Security (low/medium, manual ACL fallback only): fail closed on deep or
  cyclic group trees.** `AclEvaluator::isSuperUser()` stopped walking the
  ancestors after `maxDepth` (50) and then evaluated the partial set, so an
  explicit *deny* further up could be missed and an *allow* wrongly granted
  (reproduced: allow on the user's group, deny at level 60 → `true`; same for
  a cycle in the tree). Now exceeding the limit, or revisiting a group within
  one chain, returns `false`. The root's `parent_id` 0 is treated as the end
  of the chain and does not count towards the depth. Only the fallback used
  when `Access::check()` throws is affected; the primary path is Joomla's own
  implementation. Tests added (limit exceeded, exactly at the limit, one
  above, cycle, self-parent, shared ancestors).

## 3.0.5
- **Security (medium): blocked users are refused immediately.** None of the
  three authentication paths (fast-path token, Joomla framework identity,
  DB session fallback) checked `#__users.block`. A Super User blocked in
  Joomla could keep using Adminer for as long as their session (or the
  5-minute token) lived — whether Joomla 6 ends such sessions itself was not
  verified, and the plugin no longer depends on it. `Authenticator` now runs
  one primary-key query (`SELECT 1 FROM #__users WHERE id = ? AND block = 0`)
  after any successful authentication; if it fails — or the query errors,
  fail-closed — access is denied, the token cookie is cleared and the denial
  is logged as `auth_denied reason=user_blocked user_id=<id>`. The browser
  still gets the same `403 Access denied.` as for every other denial.
  The check is a separate query rather than a JOIN with `#__session`, so one
  place covers all three paths; the cost is one indexed lookup per request.
  Tested the decision logic (active, blocked, missing row, non-Super-User,
  not logged in, DB error) with a stand-in database object; the SQL itself
  was not run against a real Joomla database.

## 3.0.4
- **Security (medium): the request can no longer choose Adminer's database
  driver.** Adminer picks its driver from `isset($_GET["pgsql"|"sqlite"|
  "mssql"|"oracle"])`, and `loader.php` only *added* the driver key derived
  from Joomla's `dbtype`. A request such as `loader.php?pgsql=` therefore
  switched a MySQL site to the PostgreSQL driver (verified against the
  bundled Adminer 6.3.2: `DRIVER` becomes `pgsql`, `sqlite`, `mssql` or
  `oracle` for the respective parameter). Because the SSO session is keyed
  by the configured driver, Adminer then no longer finds it and falls back to
  its own generic login form. Requires an authorized Super User (the check
  runs before Adminer is loaded), so no authentication bypass — but the
  Joomla configuration must be the only thing that decides.
  New `AdminerDriverResolver::applyDriverSelector()` removes every driver
  selector (`server`, `pgsql`, `sqlite`, `mssql`, `oracle`) from `$_GET`
  and then sets the configured one; `loader.php` uses it. Other Adminer
  parameters (`db`, `select`, `username`, ...) are untouched.
  Verified by including the real `adminer.php` with each selector in the
  query string: before the change the `DRIVER` constant followed the
  request, afterwards it is always the configured one. Unit tests added.
  Reaching the generic login form was reasoned from the code, not
  demonstrated in a browser.

## 3.0.3
- **Security (high, destructive): uninstall could delete files outside the
  plugin.** The symlink protection of 2.10.0 only covered links *inside*
  `media/fgadminer/`. If `media/fgadminer` itself was a symlink,
  `is_dir()` followed it and `recursiveDelete()` emptied the link target
  (reproduced: a file in the target directory was deleted, the link stayed).
  `script.php` now (1) removes a symlinked root without following it
  (`unlink()`, falling back to `rmdir()` for Windows directory links),
  (2) skips the cleanup unless `realpath()` of the folder is exactly
  `<real media folder>/fgadminer`, and (3) checks `is_link()` before
  `is_dir()` for every nested item. A symlinked `media` folder itself is
  still handled normally.
  Tested on Linux with a fixture: symlinked root, symlinked `media`, nested
  symlink, missing folder — outside files are kept in every case.
  **Not verified:** Windows junctions/directory symlinks and a real Joomla
  uninstall.

## 3.0.2
- **Security (high, configuration-dependent): strict CIDR mask validation.**
  `IpMatcher::matches()` cast the part after `/` with `(int)`, so malformed
  entries such as `198.51.100.10/0garbage`, `198.51.100.10/` or
  `198.51.100.10/0/24` became mask `0` and matched **every** address of that
  family (fail-open). This affected the IP allowlist and, worse, *Trusted
  proxies* — where combined with the `X-Forwarded-For` issue fixed in 3.0.1 a
  typo in that list could let anyone spoof their IP. The mask must now
  consist of digits only (`ctype_digit()`), otherwise the entry never
  matches; the existing range check (0–32 / 0–128) is unchanged.
  Checked with the reviewer's examples plus negative, signed, decimal, hex,
  space-prefixed and oversized masks (all rejected); valid `/0`, `/24`,
  `/32` and IPv6 masks still work. Tests added to `IpMatcherTest`.
  A malformed entry is silently ignored (matches nothing), so a typo in the
  allowlist now locks you out instead of letting everyone in.

## 3.0.1
- **Security (high, conditional): fix `X-Forwarded-For` handling behind a
  reverse proxy** (found by an external review). The plugin took the
  *leftmost* value of the header, which the client controls whenever the
  proxy appends to the header instead of overwriting it. Example: header
  `203.0.113.77, 192.0.2.55` (forged value first, real client second) with
  `203.0.113.77` on the allowlist was accepted as `203.0.113.77`.
  The chain is now walked from the **right**: addresses that match *Trusted
  proxies* are skipped and the first untrusted address is the client. A
  non-IP element in that walk makes the header unusable (falls back to
  `REMOTE_ADDR`); if every hop is trusted, the leftmost one is used.
  Single-value headers (`CF-Connecting-IP`, `X-Real-IP`, `True-Client-IP`)
  behave as a chain of length one.
  Affected only sites that use *Reverse proxy header* = `X-Forwarded-For`
  **and** an IP allowlist behind a proxy that appends to the header. Direct
  connections and the other headers were not affected.
- New pure class `ClientIpResolver` with PHPUnit tests; the reviewer's
  scenario was reproduced against the real `PluginSettings` class (old:
  `203.0.113.77` allowed, new: `192.0.2.55` denied) and the unit-test cases
  were run in a stand-alone harness (PHPUnit itself still not run).
- README: documented the right-to-left behavior and that *Trusted proxies*
  must list **every** proxy between the visitor and the server (e.g. both
  Cloudflare and your own nginx), otherwise the nearest untrusted hop is
  taken as the client.
- CHANGELOG condensed (1799 → ~350 lines); no facts removed.

## 3.0.0
First public GitHub release. No functional change — behaves exactly like 2.10.10.

- All source-code comments translated from Slovak to English (PHP, tests,
  tool configs, `web.config`, CI workflow, `.sk-SK` language-file header
  comments). The Slovak language *strings* are intentionally unchanged.
- Verified that no code changed: PHP token streams (comments stripped) are
  identical before/after, except two internal `RuntimeException` messages in
  `Authenticator::resolveSuperUserViaAclManual()` and the PHPUnit data-set
  labels, which are now English.
- Manifest cleaned up: author "Fero" with the GitHub profile as `authorUrl`,
  `creationDate` 2026-12, license GPLv3. The original mediahof copyright is
  kept in `<copyright>` (required by the GPL for derived work). Added
  `<updateservers>` pointing to `updates.xml` on `master`.
- Repository files added: `LICENSE`, `.gitignore`, `updates.xml`,
  `tools/patch-adminer.php` (not part of the installable package).
- `README.md` rewritten in English. `composer.json` license set to
  `GPL-3.0-only`.

## 2.10.10
- **Bundled Adminer updated 6.0.1 → 6.3.2**, re-patched with the `_JEXEC`
  guard (the only difference from upstream: one inserted line, +27 bytes).
  SHA-256 of the patched `media/adminer.php`:
  `26b8e1e27ffc440f265678166b62c3e845905cf220637da06119205a52d3dc5b`.
- **Fix (Adminer 6.3 compatibility):** 6.3 replaced `host_port()` with
  `parse_server()`, which rejects `host:/path/to.sock`. Joomla's common
  `localhost:/var/run/mysqld/mysqld.sock` would have ended on a login form.
  `AdminerDriverResolver::normalizeHost()` now rewrites `host:/socket` →
  `:/socket`, also strips the mysqli `p:` prefix and trims whitespace. IPv6,
  `host:port` and plain hostnames are unchanged. Checked 15/15 cases against
  the real 6.3.2 parser; unit-test table extended.
- Reviewed `AdminerJoomla` against 6.3.2: overridden method signatures,
  bootstrap constants and credential flow are unchanged.
- End-to-end test (real plugin classes + patched Adminer 6.3.2 against a
  throw-away PostgreSQL 16): table browsing and SQL command page work, CSP
  `frame-ancestors 'self'` is sent, the real DB password appears neither in
  HTML nor in the session (only `joomla-sso`), direct request to `adminer.php`
  returns an empty body.
- **Not verified:** a live Joomla site and a real MySQL/MariaDB server in the
  build sandbox (socket form verified at parser level only). PHPUnit, PHPCS,
  PHPStan and CI had not been run.

## 2.10.9
- **Fix (regression from 2.8.6):** the Quick Icons `access` array is restored
  to 4 elements `['core.manage', 'com_config', 'core.admin', 'com_config']`.
  Joomla reads it in *pairs* (action, context); the 3-element array caused
  `Undefined array key 3` in `Icons.php`. The "duplicate" removed in 2.8.6
  was not a duplicate.

## 2.10.8
- **Fix (UI):** double scrollbar in the Adminer view. Root cause, measured in
  the browser: the long Atum sidebar stretched the flex row (`#wrapper`) and
  thereby the whole page. Now `html, body` are limited to the viewport height
  and `#sidebar-wrapper` scrolls internally. May still show two *legitimate*
  scrollbars (sidebar and iframe).

## 2.10.7
- UI: short polling (10 × 300 ms) after page load re-runs the iframe height
  calculation to catch late layout shifts above `#adminer-wrap`.

## 2.10.6
- UI: iframe height is now computed in JS (`window.innerHeight` minus the
  element's top offset) instead of a CSS flexbox chain.

## 2.10.5
- **Fix (UI regression from 2.10.4):** removed `overflow: hidden` on
  `html, body`, which made content below the viewport unreachable.
- The Atum toolbar container is `#subhead-container` (`#toolbar-box` does not
  exist on Joomla 6.1.x); both are now hidden.

## 2.10.4
- UI (untested attempt): `overflow: hidden` on `html, body` to remove the
  outer scrollbar. Superseded by 2.10.5 / 2.10.8.

## 2.10.3
- Bundled Adminer updated 6.0.0 → 6.0.1 (patched with `tools/patch-adminer.php`);
  README version and SHA-256 updated.

## 2.10.2
- **Security (medium-high):** the fast-path session token is now bound to the
  actual Joomla session (`userId|issuedAt|sessionId|hmac`). Every fast-path
  use checks that this session still exists in `#__session` (`guest=0`,
  `client_id=1`, within Session Lifetime). A Joomla logout or session expiry
  now takes effect on the next request; the sliding window can no longer be
  extended indefinitely.
- The token cookie path is narrowed to the plugin's own folder.

## 2.10.1
- **Fix:** `SubscriberInterface` migration done correctly (third attempt).
  `onGetIcons` must add its own nesting level:
  `$result[] = [$icon]; $event->setArgument('result', $result);`
  (a list of responses, each a list of icons). Verified against a local
  reproduction of `mod_quickicon`'s loop and against Joomla core PR #39172.
  `onBeforeRender` / `onAfterRender` migrated the same way.

## 2.10.0
- Added `script.php`: on uninstall, removes the plugin's audit log
  (`logs/fgadminer_access.php`) and, as a fail-safe, any leftover
  `media/fgadminer/` folder (symlink-safe recursive delete). Uses the
  Joomla 4.2+ `InstallerScriptInterface` pattern.

## 2.9.9
- `AdminerJoomla::name()` uses Adminer's own `ME` constant; removed the
  duplicate `X-XSS-Protection` header (Adminer already sends it).
- Extracted `AclEvaluator` and `IpMatcher` as pure classes; added a PHPUnit
  suite (`tests/`), `composer.json`, `phpcs.xml.dist` (PSR-12),
  `phpstan.neon.dist` and a GitHub Actions workflow (PHP 8.1–8.3).
  *Could not be run in the build environment.*
- `src/` classes now loaded via PSR-4 (`JLoader::registerNamespace`),
  reversing the `require_once` choice from 2.6.0.
- Added `index.html` to `media/` and `media/src/`; documented the bundled
  Adminer version and checksum in the README.
- Declined: replacing `new JConfig()` with the container config.

## 2.9.8
- Access log deduplication: no log line on fast-path requests, so roughly one
  line per active ~5-minute window instead of one per click.
- The Action Log summary entry is now re-logged hourly instead of once per
  Joomla session.
- Not implemented (declined): SQL-query logging, log rotation.

## 2.9.7
- **Fix (regression from 2.9.6):** the session token moved from `$_SESSION`
  to a dedicated `fgadminer_token` cookie (`httponly`, `SameSite=Strict`,
  `secure` on HTTPS). Calling `session_start()` before Adminer made Adminer's
  own `ini_set()` session calls fail with a warning.

## 2.9.6
- Added a fast-path authentication token (`SessionToken`): HMAC-signed,
  5-minute sliding window, carries only the user ID. Avoids a full
  `AdministratorApplication` bootstrap on every Adminer request. Super User
  status (`core.admin`) is still re-checked fresh on every request.

## 2.9.5
- Reverted `media/adminer.css` to the original theme (preferred visually over
  the replacements tried in 2.9.3/2.9.4). Known, accepted gaps: no
  `/* Adminer design NAME */` header and no dark mode. `adminer.png` stays
  removed (unreferenced).

## 2.9.4
- Tried the `lucas-sandery` upstream theme instead of `pepa-linha`; removed
  `adminer-dark.css` (that theme has built-in dark mode). Superseded by 2.9.5.

## 2.9.3
- Tried the upstream `pepa-linha` theme plus a hand-written dark stylesheet.
  Removed unused `media/adminer.png`. Superseded by 2.9.5.

## 2.9.2
- Manifest and config-field texts moved to language constants
  (`PLG_SYSTEM_FGADMINER_PARAM_*`, en-GB and sk-SK); added `.sys.ini` files.
- `query_timeout` is now `type="number"` (1–600).
- `<copyright>` updated to credit both mediahof and the 2026 port.
- Declined: `quickicon_context` as a dropdown, save-time IP validation.

## 2.9.1
- **Revert:** 2.9.0's `SubscriberInterface` migration reverted (same live
  `array_merge()` error on the dashboard). Root cause found in 2.10.1.

## 2.9.0
- `SubscriberInterface` migration attempted again (with a defensive
  `addResult()` / `setArgument()` branch). Failed live; reverted in 2.9.1.

## 2.8.18
- Added `<php_minimum>8.1</php_minimum>`.
- `SubscriberInterface` migration deliberately not done at this point
  (see 2.9.0 / 2.10.1).

## 2.8.17
- **Support for Joomla sites on PostgreSQL and MS SQL Server.** Added
  `AdminerDriverResolver`: `mysqli`/`pdomysql`/`mysql` → `server`,
  `pgsql`/`postgresql` → `pgsql`, `sqlsrv`/`mssql` → `mssql`; unknown types
  give a readable 500.
- **Fix:** Adminer selects its driver *before* `adminer_object()` runs, so
  `$_GET[driverKey]` is now set in `loader.php` before including `adminer.php`.
  It only ever worked for MySQL because that is the default.
- `normalizeHost()`: a bare socket path (`/var/run/mysqld/mysqld.sock`) is
  prefixed with `:`.

## 2.8.16
- **Hardening (low):** non-Apache protection layers — documented nginx
  snippet in the README and an IIS `web.config` (removes/re-adds the PHP
  handler for `loader.php` only; fails harmlessly if the handler name does
  not match). The `_JEXEC` guard remains the actual protection.

## 2.8.15
- **Security (low/medium):** all four denial paths in `loader.php` now return
  the identical `403 Access denied.` (previously the text revealed whether a
  token belonged to a logged-in non-Super-User). The reason is logged
  internally (`auth_denied reason=not_logged_in|not_superuser`).

## 2.8.14
- **Security (medium):** the IP allowlist now works behind a reverse proxy.
  New settings "Reverse proxy header" and "Trusted proxies"; the header is
  trusted only when `REMOTE_ADDR` is a trusted proxy. Audit logs show the real
  client IP. Defaults are off (unchanged behaviour).
- Exact-IP matching now normalizes both sides with `inet_pton()`
  (`::1` equals `0:0:0:0:0:0:0:1`).

## 2.8.13
- **Security/reliability (medium):** replaced the CSP parse-and-rewrite
  (`extendCsp()`) with one extra header,
  `Content-Security-Policy: frame-ancestors 'self'` (`header(..., false)`).
  The old code could invent a restrictive `default-src` and drop
  directives from other extensions' multiple CSP headers.

## 2.8.12
- **Security (medium):** the real database password is no longer written into
  the Joomla session (`#__session.data` or session files); a placeholder
  `'joomla-sso'` is stored instead. Adminer connects via `credentials()`
  from `JConfig`, so the stored value was never needed.
- `permanentLogin()` disabled.

## 2.8.11
- **Security (high):** the manual ACL fallback used "nearest explicit setting
  wins", unlike Joomla, where a deny anywhere in the group/ancestor set wins.
  Now `Access::check($userId, 'core.admin')` is the primary path; the manual
  fallback collects groups and ancestors first and applies deny-wins.

## 2.8.10
- **Security (high):** the DB-based session fallback now requires
  `client_id = 1` (frontend sessions no longer qualify) and checks session
  expiry against Joomla's Session Lifetime (floor 60 s). `Authenticator`
  takes the `JConfig` instance as a second constructor argument.
- Not done: binding to the session cookie name or user agent (no verified
  cookie-name formula; session data is an opaque blob).

## 2.8.9
- **Revert (regression from 2.8.7):** `.htaccess` back to the simple
  allow-only pattern. The 2.8.7 variant with a negative-lookahead
  `<FilesMatch>` returned 403 for `loader.php` on at least one host. The
  `_JEXEC` guard is unaffected.

## 2.8.8
- **Security (high):** disabling the plugin in Extensions Manager had no
  effect on `loader.php`. It now checks `#__extensions.enabled` as the very
  first gate, fail-closed, and logs the denial.

## 2.8.7
- **Security (critical):** `media/adminer.php` could be requested directly
  and served an unauthenticated generic Adminer login. It now carries
  `defined('_JEXEC') or die;` right after `namespace Adminer;` (enforced by
  PHP, independent of web server). **Must be re-applied after every Adminer
  update** (now automated by `tools/patch-adminer.php`).
- An `.htaccess` rewrite was included too; it was reverted in 2.8.9.

## 2.8.6
- Removed a "duplicate" `com_config` from the Quick Icons `access` array.
  This was a mistake — fixed in 2.10.9.

## 2.8.5
- **Security (medium):** `.htaccess` re-allows PHP execution for `loader.php`
  only, instead of any PHP-like file in the folder.

## 2.8.4
- **Security (medium):** exception messages are no longer sent to the
  browser; only generic text is shown, details go to the technical log.

## 2.8.3
- Removed a redundant per-request username query; the username comes from the
  Joomla identity on the framework path.

## 2.8.2
- The once-per-session Action Log throttle uses the Joomla session
  (`$app->getSession()`) instead of a raw PHP session.

## 2.8.1
- Framework-auth fallback is logged as WARNING. `Log::addLogger()`
  registration consolidated into `AuditLogger::registerLogger()` to avoid
  duplicate log lines.

## 2.8.0
- Added optional **IP allowlist** (one IP or CIDR per line, IPv4/IPv6,
  `#` comments; empty = no restriction).
- Added configurable **query timeout** (overrides Adminer's 2 s default).
- New `PluginSettings` class reads both from `#__extensions.params`.

## 2.7.0
- Renamed to the FG series convention: element `fgadminer`, class
  `PlgSystemFgadminer`, media folder `media/fgadminer/`, namespace
  `FG\AdminerJ6`, renamed language files and keys, audit-log identifiers
  (`logs/fgadminer_access.php`, category `fgadminer`).
- Removed an unused `<namespace>` element from the manifest. Adminer's own
  `adminer.php` / `adminer.css` are deliberately not renamed (Adminer looks
  for `adminer.css` by name).
- Changelog switched to English.

## 2.6.0
- `loader.php` split into `Authenticator`, `LanguageResolver` and
  `AuditLogger` (`media/src/`); `loader.php` is now a thin orchestrator.
  No logic changes.

## 2.5.0
- **Access audit:** every request to `loader.php` is written to
  `logs/fgadminer_access.php` (user, IP, user agent); a summary entry goes to
  the native Joomla User Actions Log. Logging failures never block access.
- SQL statements are not logged.

## 2.4.0
- Removed all `header_remove('X-Frame-Options')` calls; modern browsers give
  CSP `frame-ancestors` precedence, and other security plugins' headers are
  left untouched.

## 2.3.0
- CSP is extended, not overwritten (`frame-ancestors 'self'` added; other
  directives untouched). Mechanism replaced in 2.8.13.

## 2.2.0
- Own queries in `loader.php` use Joomla's `DatabaseInterface` and query
  builder instead of raw PDO (driver-independent, automatic `#__` prefix).

## 2.1.0
- Authorization uses the Joomla Framework Session/User API as the primary
  path (works with any session handler), with automatic fallback to the
  `#__session` DB query. Super User check uses `$user->authorise('core.admin')`;
  language comes from `$user->getParam('language')`.

## 2.0.0
- Switched from `rev N-j6` to semantic versioning.
- **Security (critical):** access is restricted to **Super Users**
  (`core.admin`). Previously any logged-in backend user could open Adminer.
  Fail-closed on any error.

## Legacy revisions (before 2.0.0)
- **rev 24-j6** — Adminer language follows the user's Joomla backend language
  (user param → admin default → `en`) instead of the browser's
  `Accept-Language`.
- **rev 23-j6** — bundled Adminer 5.5.1; integration signatures verified.
- **rev 22-j6** — fixed a duplicate dashboard icon: `onGetIcons` filters by
  `$context`; added the "Quick Icons panel (context)" setting.
- **rev 21-j6** — bundled `.htaccess` in the media folder to allow PHP
  execution for `loader.php` (fixes a 403 caused by HTProtect-style folder
  hardening); `README.md` with the HTProtect procedure.
- **rev 20-j6** — initial Joomla 6 port (Adminer 5.4.1, PDO-based session
  auth, iframe/header override).
