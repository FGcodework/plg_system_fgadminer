# Changelog — plg_system_fgadminer (J6 port)

## 3.0.0
- **Major version: preparation for the first public GitHub release.**
  No functional change — the plugin behaves exactly like 2.10.10
  (including the bundled, `_JEXEC`-guarded Adminer 6.3.2).
- **All source-code comments translated from Slovak to English**
  (`fgadminer.php`, `script.php`, `media/loader.php`,
  `media/fgadminer_joomla_class.php`, every class in `media/src/`, the
  PHPUnit tests and bootstrap, `phpstan-bootstrap.php`, `phpcs.xml.dist`,
  `phpstan.neon.dist`, `phpunit.xml.dist`, `media/web.config`, the CI
  workflow and the `.sk-SK` language-file header comments). The CSS/JS
  comments embedded as strings in `fgadminer.php` were translated as
  well. Internal review-finding identifiers (K1/K2) were dropped from
  the `script.php` header, replaced by a self-contained explanation.
- **Verified that no code changed:** the PHP token streams (comments and
  whitespace stripped; `/* */` and `//` comments inside embedded CSS/JS
  strings stripped) of the old and new version of every PHP file are
  identical, with exactly two intentional exceptions, both harmless:
  - two internal `\RuntimeException` messages in
    `Authenticator::resolveSuperUserViaAclManual()` (thrown and caught
    inside the same `try` block, never shown to the user or logged) are
    now English;
  - the PHPUnit data-set labels (array keys in
    `tests/AdminerDriverResolverTest.php`, shown only in test output)
    are now English.
  All PHP files pass `php -l`; the XML/YAML files still parse.
- The Slovak (`sk-SK`) language strings are intentionally kept in
  Slovak — they are the plugin's Slovak translation, not comments.
- **Manifest (`fgadminer.xml`) cleaned up for publication:** author is
  now "Fero" with the GitHub profile as `authorUrl`; mediahof's e-mail
  address and web site were removed from the author fields;
  `creationDate` is now `2026-12`; the license is stated as
  "GNU General Public License version 3". The original copyright is
  deliberately kept in `<copyright>` ("Based on the Simple Adminer
  plugin, (C) 2013 - 2015 mediahof"), because the GPL requires keeping
  the original copyright notice in a derived work. Added
  `<updateservers>` pointing to `updates.xml` on the `master` branch of
  `FGcodework/plg_system_fgadminer` (same convention as the other FG
  plugins). `composer.json` license corrected to `GPL-3.0-only`, to
  match the original `@license GNU/GPLv3` headers.
- **Repository files added:** `LICENSE` (GPLv3 text), `.gitignore`,
  `updates.xml` (with the `<sha256>` of the release ZIP), and
  `tools/patch-adminer.php` (the Adminer `_JEXEC` patch script, until
  now delivered separately; translated to English and now part of the
  repository, not of the installable package).
- **`README.md` rewritten in English** for GitHub: features, requirements,
  installation, settings, HTProtect/nginx/IIS notes (content carried over
  from the Slovak README), the procedure for updating the bundled
  Adminer, development commands and an honest "Status" section listing
  what has and has not been verified.

## 2.10.10
- **Updated bundled Adminer from 6.0.1 to 6.3.2** (upstream release,
  supplied by the user). Re-patched with `patch-adminer.php`
  (`defined('_JEXEC') or die;` inserted right after
  `namespace Adminer;`, before any other statement). Verified that the
  patched file differs from the upstream file by exactly that one
  inserted line (+27 bytes), `php -l` clean. SHA-256 of the patched
  `media/adminer.php`:
  `26b8e1e27ffc440f265678166b62c3e845905cf220637da06119205a52d3dc5b`
  (recorded in `README.md`). Note: unlike 6.0.x, the 6.3.x file has
  statements between `namespace Adminer;` and `const VERSION` — the
  patch script's regex-based insertion point handles that unchanged.
- **[COMPATIBILITY FIX] Host normalization reworked for Adminer 6.3's
  new server parser.** 6.3.x replaced `host_port()` with
  `parse_server()`; for the MySQL/MariaDB, PostgreSQL and MSSQL drivers
  it now accepts only `host`, `host:port`, `:port` and
  `:/path/to/socket`. The very common Joomla `configuration.php` form
  `localhost:/var/run/mysqld/mysqld.sock` (and `localhost:/tmp/mysql.sock`
  on shared hostings) is now rejected as "Invalid server" — the plugin
  would have shown a login form instead of connecting after the update.
  Reproduced by extracting the real `parse_server()` from the 6.3.2 file
  and feeding it the old normalizer's output (`INVALID`), then fixed:
  `AdminerDriverResolver::normalizeHost()` now rewrites
  `host:/socket` → `:/socket` (the hostname is irrelevant for a socket
  connection), keeps the bare `/socket` → `:/socket` rule (now also for
  paths containing a colon), strips the mysqli persistent-connection
  prefix `p:` (but not `p:3306`, i.e. a host called "p"), and trims
  surrounding whitespace. IPv6 (`[::1]:3306`, `::1`), `host:port`,
  `:port` and plain hostnames are unchanged. Unit-test table extended
  with these cases (15/15 verified against the real 6.3.2 parser).
- **Compatibility review of `AdminerJoomla` against 6.3.2** (all done on
  the real source, not assumed): signatures of every overridden method
  (`name`, `credentials`, `database`, `permanentLogin`, `login`,
  `queryTimeout`, `csp`, `head`, `headers`) are unchanged (only the
  minified parameter names differ); `DRIVER`/`SERVER`/`DB`/`ME`
  constants are still defined before `adminer_object()` is called;
  `get_password()` still treats a string in `$_SESSION['pwds']` as
  "logged in"; `Driver::connect()` still receives
  `adminer()->credentials()`.
- **End-to-end test against a real database server.** Ran the actual
  `fgadminer_joomla_class.php` + `AdminerDriverResolver` + patched
  Adminer 6.3.2 under PHP's built-in web server against a throw-away
  PostgreSQL 16 (driver key `pgsql`): the table-select page returned the
  inserted row, the SQL command page rendered, the response carried
  `Content-Security-Policy: … frame-ancestors 'self'`, the logout link
  was suppressed by our injected `<style>` (present in the page head), the real database password appeared
  neither in the HTML nor in any PHP session file (only the
  `'joomla-sso'` placeholder), and requesting `adminer.php` directly
  without `_JEXEC` returned an empty body. A connection to a closed
  privileged port correctly surfaced Adminer's own "Connecting to
  privileged ports is not allowed" message (this port restriction —
  ports below 1024 refused — already existed in 6.0.1 and is
  unchanged; it only matters for a database listening on a privileged
  port).
- **Not verified:** a live Joomla site and a real MySQL/MariaDB server
  (none was available in the build sandbox — only PostgreSQL), so the
  MySQL socket form is verified at parser level only. PHPUnit/PHPCS/
  PHPStan/CI were still not run.

## 2.10.9
- **[REGRESSION FIX] `onGetIcons()`'s `access` array restored to 4
  elements** (`['core.manage', 'com_config', 'core.admin',
  'com_config']`), fixing a live `Warning: Undefined array key 3 in
  .../libraries/src/HTML/Helpers/Icons.php` reported after installing
  on a separate intranet site.
  Root cause, diagnosed by the user and independently verified here
  against real Joomla source before applying: Joomla's `Icons.php`
  (and its much older predecessor, `mod_quickicon`'s `helper.php`,
  going back to the 1.6/2.5 era — same "Utility class for icons"
  purpose, same algorithm, confirmed via a historical mirror) reads
  the `access` array **in pairs**: `access[$i]` (an action, e.g.
  `core.admin`) paired with `access[$i+1]` (the asset/context it
  applies to, e.g. `com_config`), looping `$i += 2`. Our array had
  only 3 elements — `['core.manage', 'com_config', 'core.admin']` —
  so the second pair's partner (index 3) never existed, producing
  exactly this warning.
  This was a genuine regression **we introduced ourselves**, in
  2.8.6, which removed what its own changelog entry called a
  "duplicate 'com_config' entry" — it wasn't a duplicate at all; the
  first `com_config` was the context for `core.manage`, and the
  second was a *separate* context for `core.admin`, coincidentally
  sharing the same component name. That 2.8.6 change silently broke
  pair-parsing and sat undetected until now, since PHP's warning
  wasn't fatal and (per the earlier `Undefined array key` fix
  elsewhere in this plugin's history) mostly wouldn't have surfaced
  visibly depending on the server's error-display settings.
  Verified two ways before applying the fix: (1) found the exact
  `access[$i]`/`access[$i+1]` pairwise-processing pattern directly in
  a historical Joomla `mod_quickicon/helper.php` mirror, confirming
  this is a genuine, long-standing (not newly introduced) Joomla
  parsing contract; (2) reproduced the exact reported warning locally
  by simulating `Icons.php`'s loop against both the broken 3-element
  array (`Undefined array key 3`, matching the report exactly) and
  the restored 4-element array (clean, no warnings, 2 correctly paired
  actions) — see the test output in this session for the literal
  before/after comparison.

## 2.10.8
- **[UI — root cause identified from real measurements, not
  guessing]** After 2.10.4-2.10.7 all failed to resolve the persistent
  double-scrollbar report, asked the user for actual browser
  `getBoundingClientRect()`/`scrollHeight`/`clientHeight` values
  instead of continuing to guess. The numbers made the real cause
  unambiguous: `html.scrollHeight` (869) exceeded `html.clientHeight`
  (819) by exactly 50px — the outer-page scrollbar — while
  `#wrapper`/`.container-main`/`#content`/`#adminer-wrap` all had
  `scrollHeight === clientHeight` (none of them individually
  overflowing). Crucially, `.container-main` (803) was exactly 50px
  taller than `#content`/`#adminer-wrap` (753, matching what the
  2.10.6/2.10.7 JS height calculation correctly computed) — confirming
  our own sizing logic was right all along, and the actual problem was
  elsewhere: `#wrapper` is `display: flex` (row direction, sidebar
  next to content). The Joomla admin sidebar's menu is long enough
  that its natural content height exceeds the viewport; flexbox row
  children default to `align-items: stretch`, so that oversized
  sidebar was stretching `.container-main` to match it — even though
  `.container-main`'s own content only needed 753px. With no height
  constraint on `body`, that excess simply overflowed the whole page.
  (This also explains why disabling the user's third-party
  `mod_phocatopmenu` module — the 2.10.7 hypothesis — didn't help: the
  header/top-menu area was never the actual cause; the sidebar was.)
  Fixed by constraining `html, body` to the viewport height again
  (`height: 100%; overflow: hidden;`) — safe to reintroduce this time,
  since unlike 2.10.4\'s attempt, `#adminer-wrap`\'s own height is now
  independently and correctly computed via JS, so this can\'t cause
  the earlier data-loss regression — and giving the sidebar
  (`#sidebar-wrapper`) its own `max-height: 100vh; overflow-y: auto;`
  so an oversized menu scrolls internally instead of stretching the
  whole page.
  **Sets expectations**: this may still show two scrollbars — but now
  two *different, legitimate* ones (the sidebar\'s own scroll for a
  long menu, and the iframe\'s own scroll for a long table list)
  rather than a redundant whole-page scroll stacked on top of
  everything. If that\'s still not the desired look, the sidebar could
  instead be collapsed entirely on this view — a separate, deliberate
  design choice to make if wanted, not what this fix does.

## 2.10.7
- **[UI] Added short polling after page load to catch late layout
  shifts above `#adminer-wrap`.** 2.10.6's one-time
  `getBoundingClientRect()` calculation (on `DOMContentLoaded`/`load`)
  is correct in principle — it doesn't need to know or target any
  specific ancestor element — but it only runs once per event, so if
  something above `#adminer-wrap` changes height *after* those events
  fire, the calculation goes stale and the double-scrollbar returns.
  The user's site runs a third-party top menu module
  (`mod_phocatopmenu`, in the `customtop` position, sitting above
  Joomla's own header entirely, outside the Atum template) — a very
  plausible source of a late shift, e.g. from webfont loading for its
  icons or its own JS initialisation running after `load`.
  Rather than trying to specifically detect or wait for that one
  module (fragile — the next site might have some *other* thing doing
  the same), added a short, generic polling window: `fgadminerResize()`
  re-runs every 300ms for 3 seconds after the initial calculation (10
  rechecks), then stops. This catches essentially any class of
  late-arriving layout shift above `#adminer-wrap` — fonts, third-party
  modules, collapsible-menu JS, images — without needing to target or
  even know about the specific cause. Verified the polling/stop logic
  in isolation (11 total calls — 1 immediate + 10 interval ticks —
  then the interval correctly clears itself) and the JS snippet's
  syntax directly with `node --check`.
  **Still not verified live against the actual double-scrollbar
  symptom** — please check after deploying.

## 2.10.6
- **[UI] Replaced CSS-only iframe sizing with a small JS calculation.**
  2.10.5's flexbox chain (built from the user's actual rendered HTML,
  targeting `#wrapper` → `.container-main` → `#content` → `.row` →
  `main`) fixed the earlier data-loss bug but didn't actually
  eliminate the double-scrollbar — the flex chain evidently didn't
  distribute height the way expected somewhere along that path
  (likely `#wrapper`'s own `d-flex` row layout not constraining
  `.container-main`'s height the way assumed), so the outer page still
  grew to fit content and scrolled independently of the iframe.
  Rather than continue guessing which CSS selector or flex property is
  missing, switched to `window.innerHeight` minus
  `#adminer-wrap`'s current `getBoundingClientRect().top` — this
  gives the exact available vertical space regardless of what's above
  it or how tall that is, without needing to target or understand any
  specific ancestor element at all. Recomputed on `resize`,
  `DOMContentLoaded`, and `load`. Verified `addScriptDeclaration()`
  (the Joomla `Document` method used to inject this) is a genuine,
  stable API present across Joomla 2.5 through 5.4 — same confidence
  level as the already-working `addStyleDeclaration()` sibling method.
  CSS is now only used for what CSS is actually good at (hiding
  `#toolbar-box`/`#subhead-container`/`#system-message-container`);
  the previous flexbox height-distribution attempt is removed
  entirely rather than left in alongside the JS approach.
  **Still not verified live** — please check after deploying.

## 2.10.5
- **[UI REGRESSION FIX]** 2.10.4's `html, body { overflow: hidden
  !important; }` — added to eliminate a double-scrollbar cosmetic
  issue — turned out to cause something worse: any page content
  taller than the viewport became **completely unreachable**, with no
  scrollbar at all to reach it (confirmed from a user report: content
  below "Routines" was inaccessible even scrolled fully). Removed
  entirely — the outer page can scroll again, so content is never lost,
  even if the layout isn't pixel-perfect.
  Also discovered, from the user's actual rendered HTML (not
  guessed): `#toolbar-box` **doesn't exist at all** on this Joomla
  6.1.x Atum template — the real toolbar container is
  `#subhead-container`. The `#toolbar-box` rule had been a silent
  no-op since it was first added; both selectors are now hidden.
  Replaced the fixed `height: calc(100vh - 56px)` guess (fragile —
  the actual header height varies by site: custom logo size, extra
  header items, and in this case a third-party top-nav module
  ("mod_phocatopmenu") stacked above Joomla's own header) with a
  flexbox chain built from the **actual DOM structure** the user
  provided (`#wrapper` → `.container-main` → `#content.content` →
  `.row` → `[class*="col-"]` → `main` → `#adminer-wrap`), verified
  selector-by-selector against that real HTML rather than assumed.
  Each container in the chain becomes `display: flex; flex-direction:
  column; flex: 1 1 auto;`, so `#adminer-wrap` naturally fills
  whatever space remains after the (now hidden) header/toolbar/sidebar,
  regardless of their exact pixel height — no more guessing a constant
  to subtract. `#adminer-wrap` also keeps a `min-height: 70vh` floor
  as a hedge, in case some other Atum configuration breaks the flex
  chain somewhere it wasn\'t expected to.
  **Still not verified live** — this is a more evidence-based attempt
  than 2.10.4\'s (built from real markup, not assumption), but a visual
  check after deploying is still needed; please report back.

## 2.10.4
- **[UI — untested]** Added `html, body { overflow: hidden !important; }`
  to the CSS injected in `onBeforeRender()`, in response to a
  screenshot showing two vertical scrollbars at once when viewing
  Adminer inside the Joomla admin (the outer Joomla page and the
  iframe's own content each scrolling independently). The intent is
  to stop the *outer* Joomla page from scrolling at all on this view,
  leaving the iframe's own internal scroll as the only one — a common
  pattern for fullscreen/near-fullscreen iframe embeds.
  **Honesty about confidence here**: this could not be verified
  visually — it's a reasonable first attempt based on the general
  pattern, not a confirmed fix. If the outer scrollbar is actually
  coming from some other element deeper in the Atum admin template's
  own DOM (rather than `html`/`body` directly), this change alone
  won't fully resolve it and a follow-up screenshot after testing
  would help pin down the actual element.

## 2.10.3
- **Updated bundled Adminer from 6.0.0 to 6.0.1** (upstream release,
  supplied by the user, not re-downloaded here). Patched with the
  `defined('_JEXEC') or die;` guard using our own `patch-adminer.php`
  tool (first real-world dogfooding of that script since it was built
  in the K1 follow-up work) — verified both structurally (guard sits
  immediately after `namespace Adminer;`, confirmed via direct
  inspection of the patched file) and functionally (without `_JEXEC`
  defined, execution halts with no output; with it defined, execution
  proceeds into Adminer normally, matching the same two checks used
  when 6.0.0 was originally patched).
  Updated `README.md`'s documented bundled version and SHA-256
  checksum (`7f2a4ce652d1c59ceaf8f1d5a558bc69c1d791f6f76196d88df9aaafe7e096b2`)
  to match, including the illustrative code snippets showing the guard
  placement (cosmetic, now says `VERSION="6.0.1"` instead of `"6.0.0"`
  to match reality) and removing the now-stale "upstream has since
  released 6.0.1" note. Historical changelog/README lines describing
  the *past* 5.5.1 → 6.0.0 transition are left untouched, as always —
  they're an accurate record of what happened at the time, not a
  statement about the current bundled version.

## 2.10.2
- **[N1 — SECURITY, MEDIUM-HIGH] `SessionToken` fast-path is now bound
  to the actual Joomla session**, not just to a user ID. A follow-up
  review of 2.10.0/2.10.1 identified a real gap: the fast-path token
  only checked its HMAC signature and re-verified `core.admin` ACL
  (`Access::check()`) — it never checked whether the Joomla session it
  was originally issued from was still valid. Two concrete
  consequences: (1) logging out of Joomla didn't invalidate the token
  — `core.admin` stays assigned to the user regardless of their
  session state, so the fast path kept granting access; (2) the
  sliding window had no upper bound in practice — since a valid
  fast-path check re-issues the token, someone (or something) polling
  `loader.php` every few minutes could hold access indefinitely, well
  past what "5 minutes" suggests.
  Fixed by embedding the Joomla session ID in the token itself
  (`userId|issuedAt|sessionId|hmac`, HMAC computed over all three
  fields so `sessionId` can't be swapped without invalidating the
  signature) and checking, on every fast-path use, that this specific
  session still exists in `#__session` with `guest=0`, `client_id=1`,
  and within the configured Session Lifetime — one indexed query
  (`Authenticator::isJoomlaSessionStillValid()`), the same criteria
  already used by the existing DB-fallback path, just scoped to a
  known `session_id` instead of scanning cookies. This preserves
  nearly all of the original performance benefit (one indexed lookup
  is still far cheaper than a full `$app->initialise()`) while closing
  the gap: a Joomla logout, forced session invalidation, or session
  expiry now takes effect on the very next request, on both the fast
  and slow paths alike.
  The session ID itself comes from `$app->getSession()->getId()` on
  the heavy/framework path (the only place `$app` is available) and is
  carried forward on subsequent fast-path re-issues.
  Verified the token format/tamper-resistance change with 5 test
  cases, including the specific attack this closes: swapping the
  `sessionId` field without recomputing the HMAC — correctly rejected.
  Also narrowed the token cookie's `path` from site-wide (`/`) to just
  the plugin's own folder (computed from `$_SERVER['SCRIPT_NAME']`,
  not `Uri::root()`, so it doesn't depend on Joomla being bootstrapped)
  — the cookie is only ever needed for requests to `loader.php` itself.
- **N3, N4 status**: a follow-up review flagged the IIS `web.config`
  placeholder values as undocumented in `README.md`, and the missing
  `<updateservers>` — both were already addressed earlier (2.8.16 for
  the `web.config` placeholder documentation; `<updateservers>` was
  explicitly discussed and deferred pending update-hosting
  infrastructure that doesn't exist yet for this specific plugin) — no
  further action needed on either right now.
  Thanks to a follow-up third-party review for identifying N1.

## 2.10.1
- **[K12 — DEFINITIVE FIX]** `PlgSystemFgadminer` migrated to
  `SubscriberInterface` again — third attempt, this time with the
  actual root cause identified and independently verified against
  real Joomla core source, not guessed.
  Root cause: `mod_quickicon`'s helper reads the event's `result`
  argument as a **list of responses**, where **each response is
  itself a list of icons** (`result = [ [icon, icon, ...], [icon], ...
  ]`). The legacy `CMSPlugin` dispatch path (no `SubscriberInterface`)
  added the outer nesting level automatically
  (`$allResults[] = $result`, where `$result` was a plugin method's
  entire return value — i.e. our old `return [[icon]];` became one
  correctly-nested "response"). Under `SubscriberInterface`, that
  legacy layer never runs at all (`CMSPlugin::registerListeners()`
  returns immediately after `addSubscriber()`), so the handler must
  add that outer nesting level itself. Both previous attempts
  (2.9.0/2.9.1) pushed the icon directly (`$result[] = $icon;`)
  instead of wrapping it in its own list (`$result[] = [$icon];`) —
  one level short. `mod_quickicon` then iterated the icon's own
  *string values* (`'index.php?...'`, `'icon-database'`, ...) as if
  each were a separate icon, and `array_merge($default, $icon)` failed
  because `$icon` was a string — reproducing the exact reported error.
  Verified two ways before shipping:
  1. **Locally, mechanically**: a standalone reproduction of
     `mod_quickicon`'s exact double loop + `array_merge()` call. The
     corrected nesting (`$result[] = [$icon];`) renders the icon
     cleanly; the old nesting (`$result[] = $icon;`) throws the exact
     reported `array_merge(): Argument #2 must be of type array,
     string given`.
  2. **Against real, merged Joomla core code**: fetched the actual
     diff of `joomla/joomla-cms` PR #39172, which migrates the core
     `quickicon/privacycheck` plugin from legacy `CMSPlugin` to
     `SubscriberInterface` for this exact same event. Its `onGetIcons`
     uses the identical pattern now used here —
     `$result[] = [$icon]; $event->setArgument('result', $result);` —
     with a directly type-hinted
     `Joomla\Module\Quickicon\Administrator\Event\QuickIconsEvent
     $event` parameter, confirming both the correct nesting and that
     `setArgument()` (not `addResult()`) is the right call:
     `QuickIconsEvent` extends the plain `AbstractEvent`, not
     `ResultAwareInterface`, so `addResult()` was never available on
     it in the first place — the earlier `method_exists($event,
     'addResult')` defensive check in 2.9.0 correctly always evaluated
     false and fell through to `setArgument()`, which is why that
     defensive branch never masked the real (nesting) bug.
  `onBeforeRender`/`onAfterRender` migrated to `getSubscribedEvents()`
  the same way — unaffected by any of this, since neither consumes
  event-provided data.
  The header comment previously warning never to attempt this
  migration again has been replaced with the full root-cause
  explanation, so the reasoning survives for whoever reads this file
  next.

## 2.10.0
- **Added an uninstall cleanup script** (`script.php`, registered via
  `<scriptfile>`) — connects to K1/K2: an orphaned
  `media/fgadminer/adminer.php` with no active Joomla authorization
  layer around it is exactly the K1 scenario if it were ever left
  behind after uninstall; K2 separately established that *disabling*
  the plugin alone doesn't stop `loader.php` — this addresses the
  related but distinct concern that *uninstalling* it should actually
  clean up fully too, rather than relying solely on Joomla's own
  installer (which should already remove `media/fgadminer/` per the
  `<media>` manifest under normal circumstances — this is a fail-safe
  for the edge case where something is left behind: permissions
  issues, an interrupted uninstall, files added outside the manifest).
  On `uninstall()`:
  1. Deletes the plugin's own technical audit log
     (`logs/fgadminer_access.php`) — no reason to leave it behind for
     a plugin that will never read or write to it again.
  2. Recursively removes `media/fgadminer/` if anything is still
     there after Joomla's own installer has run.
  Implemented via the modern (Joomla 4.2+) `ServiceProviderInterface` +
  `InstallerScriptInterface` pattern — verified the exact method
  signatures and code shape against **three independent official
  sources** before writing this (Joomla's own `Manual` GitHub
  repository, and two joomla-cms core pull requests: #37091, which
  introduced this exact pattern in 4.2, and #42896, a signature fix
  confirming it again) — a notably more certain footing than some
  other Joomla APIs this plugin has had to work with, given all three
  sources independently show the identical code shape.
  The recursive-delete helper is deliberately symlink-safe: it deletes
  a symlink itself without ever following it into whatever it points
  to, so a stray symlink inside the plugin's own folder (accidental or
  otherwise) can't cause deletion of something outside it. Verified
  with a direct filesystem test: a nested folder structure with a
  symlink pointing to a file *outside* the target directory — the
  target directory and everything genuinely inside it was removed,
  the symlinked-to file outside it was left untouched.

## 2.9.9
- **Verified and fixed two concrete `AdminerJoomla` issues against the
  actual Adminer 6.0.0 source** (not assumed):
  - `name()` now uses Adminer's own `\Adminer\ME` constant (its
    canonical "self URL", defined early during bootstrap) instead of
    raw `$_SERVER['PHP_SELF']`.
  - `headers()` no longer sends `X-XSS-Protection: 0` — confirmed
    Adminer's own `page_headers()` already sends this header
    unconditionally, before `headers()` is even called; ours was a
    dead duplicate. Also documented that Adminer ignores this method's
    return value entirely (`adminer()->headers();` is called as a bare
    statement, never checked) — the `return false;` has no effect,
    kept only for the method signature.
- **Extracted two pure, dependency-free classes for direct
  unit-testability**: `AclEvaluator` (the group-tree-walk +
  deny-wins ACL logic from `Authenticator::resolveSuperUserViaAclManual()`)
  and `IpMatcher` (the CIDR/exact-match logic from
  `PluginSettings`, used by both the IP allowlist and the trusted-proxy
  check). Both take plain arrays/strings as input — no DB, no I/O.
  Re-verified behaviour is unchanged: 8 `AclEvaluator` regression cases
  and 14 `IpMatcher` regression cases (all scenarios tested throughout
  this plugin's history) pass identically against the extracted classes.
- **Added a real PHPUnit test suite** (`tests/`) covering
  `AclEvaluator`, `IpMatcher`, and `AdminerDriverResolver` — plus
  `composer.json`, `phpunit.xml.dist`, `phpcs.xml.dist`,
  `phpstan.neon.dist` + bootstrap, and a `.github/workflows/ci.yml`
  running all three across PHP 8.1-8.3. **Could not run any of this
  live**: neither Packagist/getcomposer.org nor phar.phpunit.de are
  reachable from the environment this package was built in (only
  GitHub, PyPI, npm, crates.io are) — the test *logic* was verified via
  the same ad-hoc reflection scripts used throughout this plugin's
  development (functionally equivalent), but the actual
  `composer install && vendor/bin/phpunit` invocation needs to be
  verified independently.
  For PHPCS: confirmed Joomla itself has used plain PSR-12 as its
  coding standard since version 4.2 (the old dedicated
  `joomla/cms-coding-standards` package is abandoned/archived since
  March 2024) — `phpcs.xml.dist` uses PSR-12 directly, which is
  current Joomla practice, not a fallback substitute.
- **Switched `src/` class loading from a `require_once` chain to PSR-4
  autoloading** via `JLoader::registerNamespace('FG\\AdminerJ6', __DIR__ . '/src')`
  — confirmed the exact signature and that `psr4` has been the default
  `$type` since Joomla 4.0. This is a direct reversal of a deliberate
  choice documented in 2.6.0's changelog entry ("simpler, with no
  dependency on exactly how Joomla registers autoload maps") — noted
  here for anyone reading the history, rather than silently
  contradicting it. `JLoader` is core, foundational Joomla
  infrastructure (loaded even earlier than the other Joomla classes
  this plugin already relies on throughout), so the risk profile here
  is low despite reversing an earlier stated position.
- **Added `index.html`** to `media/` and `media/src/` (Joomla's own
  convention against directory listing on servers where it's enabled)
  — cosmetic, but zero-cost to add.
- **Documented the bundled Adminer version and its SHA-256 checksum**
  in `README.md` ("Aktualizácia Adminera" section) — bundled 6.0.0,
  checksum recorded, with a note that upstream has since released
  6.0.1 (not applied here — a separate, deliberate update following
  the existing documented procedure, not silently bundled into this
  code-quality pass).
- **Fixed the remaining stale "Adminer 5.x" mention** in `loader.php`'s
  header comment (already correct elsewhere) — now consistently
  "5.x/6.x" everywhere.
- **Declined**: swapping `new JConfig()` for
  `Factory::getContainer()->get('config')`. Documented the reasoning
  directly in `loader.php`: `JConfig` isn't a deprecated class in the
  sense old `JFactory::` static methods are — it's simply the class
  definition from the site's own `configuration.php`, always
  available, independent of any Application/service-provider
  bootstrap. Switching to a Registry-wrapped config object would mean
  updating every single place `$config` is used throughout the plugin
  (`->get('host')` instead of `->host`), with real risk of the
  container's Registry key names not matching `JConfig`'s property
  names 1:1 without live verification — for zero functional gain over
  the current, simple, reliably-working state.
  Thanks to a third-party review (Perplexity) for this batch of
  findings.

## 2.9.8
- **Access log deduplication.** `logs/fgadminer_access.php` was
  getting one line written on every single request — with Adminer
  being SPA-like (opening a table, SELECT, edit, save, structure...
  each a separate request), a heavy DB browsing session could mean
  hundreds or thousands of near-identical lines, growing the file
  unbounded. Rather than building a new, separate dedup mechanism, this
  reuses the fast-path token infrastructure from 2.9.6/2.9.7: the
  access-log write is now skipped whenever `Authenticator::usedFastPath()`
  is true (a new getter) — since the fast path itself is only valid
  within its ~5-minute sliding window after the *last* full
  verification, which is exactly when the access-log entry for that
  identity was already written. In practice this means roughly one
  log line per active ~5-minute window of continuous use, instead of
  one per click, with no separate timestamp-tracking code needed.
- **`com_actionlogs` summary entry now re-logs hourly instead of once
  per Joomla session.** For long-lived admin sessions (days/weeks),
  "once per session" meant the native Joomla "Users → User Actions
  Log" would show exactly one entry for the entire period, however
  long that was — not very useful as an audit trail. Changed the
  stored session value from a boolean flag to a timestamp
  (`fgadminer.actionlog_logged_at`), and re-logs once
  `ACTIONLOG_INTERVAL_SECONDS` (3600 = 1 hour) has passed since the
  last entry. Verified the boundary logic with 5 test cases (never
  logged before, well within the hour, just past it, exactly at the
  boundary, just under a minute ago).
- **Not implemented** (declined per explicit discussion): logging the
  actual SQL query content Adminer executes (would need hooking into
  Adminer's own `selectQuery()`/`sqlCommandQuery()` methods — a real
  new feature, not just a rotation/dedup fix), and log-file rotation
  by size/date (custom filesystem-management code with its own
  concurrency considerations, not something safely implementable
  without live testing). Both remain candidates for later, separate
  work if wanted.

## 2.9.7
- **[REGRESSION FIX]** 2.9.6's `SessionToken` moved from `$_SESSION` to
  a dedicated, independent cookie. Deployed and immediately hit a live
  warning: `ini_set(): Session ini settings cannot be changed when a
  session is active`, thrown from inside `adminer.php` itself.
  Root cause: `SessionToken::validate()` called `session_start()` on
  **every** request (needed to read the token from `$_SESSION`) before
  `adminer.php` was even included — but Adminer's own bootstrap calls
  `ini_set()` on session-related settings expecting no session to be
  active yet. Our code was starting the session first every time,
  making Adminer's own `ini_set()` calls fail.
  Switched entirely to a dedicated `fgadminer_token` cookie
  (`httponly`, `samesite=Strict`, `secure` when HTTPS is detected) —
  same HMAC-signed `user_id|issued_at|hmac` payload as before, just
  transported via `$_COOKIE`/`setcookie()` instead of `$_SESSION`, so
  it never touches PHP's session mechanism at all and can't collide
  with whatever Adminer wants to configure before starting its own.
  `Authenticator`'s calls to `SessionToken::issue()`/`validate()`/
  `clear()` are unchanged — only the internal storage mechanism
  changed, no other file needed updating.
  Re-verified the HMAC/expiry/tamper logic against the new cookie
  format with 10 test cases (adding two new cookie-format-specific
  ones beyond the original 9: a nonsensical value with no valid
  delimiters, and a non-numeric `user_id` field) — all pass.

## 2.9.6
- **Added a fast-path authentication token, per explicit request, to
  avoid re-running the full `AdministratorApplication` bootstrap
  (`$app->initialise()`) on every single request.** Adminer is
  SPA-like — one browsing session means dozens of requests (opening a
  table, SELECT, edit, save, structure...), and every one of them was
  re-running the heavy framework bootstrap, which loads the language,
  the router, and can trigger *other* system plugins (including
  security ones that might reject the request or rewrite headers —
  exactly the class of problem `README.md` already documents around
  HTProtect).
  **Refined the original proposal's trade-off to be safer than a flat
  "trust the token for N minutes" cache**: the new
  `SessionToken` class (`media/src/`) carries *only identity*
  (`user_id`), signed with `hash_hmac('sha256', ...)` using Joomla's
  own `$config->secret`, in a 5-minute *sliding* window stored in
  Adminer's own PHP session. On every single request — fast path
  included — Super User status is still re-verified **fresh**, via
  the cheap, DB-only `\Joomla\CMS\Access\Access::check()` call from
  2.9.0/2.9.1's `K12` work (no `Application` bootstrap needed for
  that specific check). So ACL revocation is detected immediately,
  same as before, on every request, on both paths — what's actually
  deferred (by up to the 5-minute sliding window) is narrower: only
  the underlying Joomla *session's own* validity (e.g. a forced
  admin-side logout) might not be re-verified until the token expires
  and the heavy path runs again.
  If the fast-path ACL check ever fails, the token is discarded
  immediately (`SessionToken::clear()`) — never silently kept around
  hoping it becomes valid again. Verified the token's HMAC/expiry/
  tamper logic with 9 test cases: fresh, missing, expired (just past
  TTL), still valid (just under TTL), corrupted HMAC, wrong signing
  secret, a **tampered `user_id` without recomputing the HMAC** (the
  specific attack this is meant to prevent — correctly rejected),
  post-`clear()`, and a malformed session value written by something
  else under the same key.
  On the fast path, `Authenticator::getApplication()`,
  `getKnownUsername()`, and `getKnownLanguageTag()` all correctly
  return `null` (no `AdministratorApplication` was bootstrapped) —
  `AuditLogger` and `LanguageResolver` already handle this via their
  existing DB-lookup fallbacks (the same ones used on the DB-auth
  path), so no changes were needed there; slightly more DB queries
  than the full framework path, but far fewer than a full app
  bootstrap.

## 2.9.5
- **[REVERT]** `media/adminer.css` reverted back to the original file
  the plugin shipped with throughout 2.0.0 - 2.9.2, based on a visual
  side-by-side comparison against the pepa-linha (2.9.3) and
  lucas-sandery (2.9.4) replacements — the original simply looked
  better in practice. Restored verbatim from the last version that
  still had it (2.9.2's package), not re-derived. `media/adminer.png`
  stays removed regardless of this CSS revert — it was established as
  genuinely dead weight (unreferenced by any CSS theme, including this
  original one, and unreferenced by Adminer core itself) independent
  of which design is in use.
  K14's underlying technical findings (missing `/* Adminer design
  NAME */` header, so the theme doesn't register with
  `design_checksums()`; no dark-mode support at all) remain true of
  this file and are not fixed by this revert — this is a deliberate
  trade-off of "known, accepted technical gaps" in exchange for the
  visual result actually being preferred. Can be revisited later if
  wanted, e.g. by keeping this exact visual style but adding just the
  missing header line and a matching dark variant, rather than
  swapping to a different upstream design's colours.

## 2.9.4
- **Switched `media/adminer.css` from pepa-linha (2.9.3) to
  lucas-sandery** — the design the site actually used, at the user's
  request, fetched directly from the pinned tag
  `github.com/vrana/adminer` `v6.0.1` (not hand-ported). Interestingly,
  this appears to be the actual lineage of the *original* mediahof-era
  theme this plugin shipped with before 2.9.3 — its header comment
  even carries the same FlatIcon icon credits the old file had — just
  missing the `/* Adminer design NAME */` registration line and
  dark-mode support that a much older copy of it predates.
- **Removed `media/adminer-dark.css`** (added in 2.9.3) — unlike every
  other upstream design checked, lucas-sandery has dark-mode support
  **built into the single file** via its own
  `@media (prefers-color-scheme: dark)` block, which redefines its CSS
  custom properties (`--bleu`, `--poiple`, `--dim`, etc.) rather than
  needing a separate companion stylesheet. Verified directly against
  Adminer's own `css()` detection logic in `media/adminer.php`: when
  the light-suffix file's content matches
  `~prefers-color-scheme:\s*dark~`, Adminer serves it with **no**
  `media` attribute at all (unconditional, both light and dark) rather
  than restricting it to `media="(prefers-color-scheme: light)"` —
  confirmed our actual file content matches that pattern. Keeping the
  separate hand-written `adminer-dark.css` from 2.9.3 alongside this
  would have meant Adminer loading *both* stylesheets in dark mode
  simultaneously (the embedded dark rules plus the separate file's
  overrides), a real risk of conflicting/overriding styles — removed
  instead of risking that.

## 2.9.3
- **Replaced `media/adminer.css`** — the old 709-line theme inherited
  from the original mediahof plugin was genuinely from the Adminer 4
  era (FlatIcon icon credits, no dark-mode support at all). Verified
  directly: 0 occurrences of `prefers-color-scheme` anywhere in it,
  and no `/* Adminer design NAME */` header line, which Adminer 6's
  `design_checksums()` needs to register a theme under a name at all
  — without it the theme was being loaded, but essentially anonymous
  to Adminer's own theme-tracking.
  Replaced with **pepa-linha**, an official theme bundled in Adminer's
  own upstream `designs/` folder (fetched directly from
  `github.com/vrana/adminer`, not hand-ported) — confirmed its
  top-level selectors (`#menu`, `#content`, `#breadcrumb`, `.jush-*`
  syntax highlighting classes) match the same DOM structure Adminer 6
  actually renders, so it's a drop-in replacement, not a guess.
- **Added `media/adminer-dark.css`** — no upstream Adminer design ships
  with an official dark companion (checked several: nette, brade,
  hever, konya, haeckel, ussr — none have one), so this is a new,
  hand-written file. It's a **targeted set of overrides** for the
  highest-impact selectors (layout panels, links, tables, forms,
  syntax highlighting) rather than an exhaustive line-by-line dark
  mirror of every rule in `adminer.css` — written without a live
  browser to preview it against, so treat it as a reasonable baseline
  rather than a polished final result; please report anything that
  looks visually off.
  Its header line is verified **byte-identical** to `adminer.css`'s —
  required for Adminer's `design_checksums()` to recognise both files
  as the light/dark pair of the *same* design rather than two
  unrelated ones. With this in place, Adminer 6's own `css()` logic
  will correctly serve `adminer-dark.css` under
  `media="(prefers-color-scheme: dark)"` and `adminer.css` under
  `media="(prefers-color-scheme: light)"` — visitors with a dark OS
  theme (relevant for the iframe sitting inside Joomla's dark Atum
  admin template) now get a matching dark Adminer instead of the
  previous unconditional light-only appearance.
- **Removed `media/adminer.png`.** Confirmed it was dead weight:
  grepped the entire codebase (including Adminer's own upstream
  `adminer.php`) and found zero references to it anywhere except its
  own `<filename>` listing in the manifest — nothing actually loads or
  displays it.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.9.2
- **Manifest and config field text moved to language constants.**
  `<name>`, `<description>`, and every config field's `label`/
  `description` (plus the `client_ip_header` dropdown's "none" option)
  were hardcoded Slovak text — an English-speaking Super User would
  see Slovak regardless of their own backend language. Now reference
  language keys (`PLG_SYSTEM_FGADMINER_PARAM_*`), defined in both
  `en-GB` and `sk-SK` `.ini` files. The technical header names in the
  `client_ip_header` dropdown (`X-Forwarded-For`, `CF-Connecting-IP`,
  etc.) are left as literal text — they're protocol identifiers, not
  prose, and shouldn't be translated. Cross-checked programmatically
  that every key referenced anywhere in the manifest is actually
  defined in both language files — no missing keys in either.
- **Added `.sys.ini` files** (`en-GB.plg_system_fgadminer.sys.ini`,
  `sk-SK.plg_system_fgadminer.sys.ini`), registered in the manifest's
  `<languages>` section. These are what Joomla actually uses to
  display the plugin's name and description in the Extensions Manager
  list — without them, that listing was falling back to raw,
  untranslated text (or the literal language key) rather than a
  proper name in either language.
- **`query_timeout` changed from a free-text field to `type="number"`
  with `min="1" max="600"`** — native browser/Joomla validation
  instead of accepting arbitrary text. No PHP-side change needed:
  `PluginSettings::getQueryTimeoutSeconds()` already parses whatever
  string is stored the same way regardless of which admin UI widget
  produced it.
- **Updated `<copyright>`** to reflect both the plugin's actual
  history and its current state: `mediahof`'s original 2013-2015
  copyright is kept intact (historically accurate, appropriate
  attribution), with an added note crediting the 2026 Joomla 6 port,
  security hardening, and FG series rebrand — rather than leaving a
  stale 2015 copyright line next to a 2.9.x version built in 2026.
  `<creationDate>` left as "Okt 2013" — that's genuinely when the
  extension was first created, which is what this field is for.
- **Not implemented** (deferred per explicit discussion, given the
  same review's other two items carried real risk):
  - `quickicon_context` as a `type="list"` dropdown with known values:
    there isn't actually a fixed, enumerable set of valid values here
    — any custom Quick Icons module instance an administrator creates
    can have an arbitrary "Group" string, so a fixed dropdown would
    remove flexibility rather than improve it, without a genuine
    known-value vocabulary to list. Left as `type="text"`, already
    documented with the exact steps to find the right value.
  - Save-time validation of the IP allowlist / trusted proxies fields
    (e.g. via a custom form field class or an `onExtensionBeforeSave`
    handler) — declined given the very fresh, very literal experience
    with `SubscriberInterface`/event-handling regressions in this
    exact plugin (2.9.0 → 2.9.1). A malformed entry is silently
    ignored rather than rejected at save time; worth reconsidering
    later with the ability to test live.
  - `<updateservers>` for update notifications — needs a publicly
    hosted `update.xml` for this specific plugin, which doesn't exist
    yet; can be added once that infrastructure is in place.

## 2.9.1
- **[REVERT]** 2.9.0's `SubscriberInterface` migration reverted in
  full. Deployed and immediately reproduced the exact same live error
  as the *first* attempt at this migration, earlier in this plugin's
  history: `array_merge(): Argument #2 must be of type array, string
  given`, on the Home Dashboard.
  This is a meaningful data point beyond just "the migration failed
  again": 2.9.0's `onGetIcons()` was written defensively specifically
  to avoid the old `setArgument('result', ...)` call path (confirmed
  by Joomla's own docs to throw `BadMethodCallException` on Joomla
  5+) by checking `method_exists($event, 'addResult')` first and only
  falling back to `setArgument()` if that method wasn't present. The
  error still occurred anyway — meaning it isn't (only) a
  `setArgument`-vs-`addResult` mismatch inside our own handler. The
  failure happens at a point our own defensive code doesn't reach,
  most likely inside Joomla's own event-dispatch/result-collection
  mechanism when a `SubscriberInterface`-based plugin's `onGetIcons`
  results get merged with whatever `mod_quickicon`'s helper (or another
  legacy-pattern quickicon plugin still installed alongside this one)
  expects — something structural to *this* Joomla 6 installation that
  isn't fixable from inside this plugin's own event handler code
  alone, and that can't be diagnosed further without live server
  access.
  `fgadminer.php` is back to the exact pre-2.9.0 legacy `CMSPlugin`
  pattern (2.8.18) — plain `CMSPlugin` (no `SubscriberInterface`),
  `onGetIcons(string $context): array` returning its array directly,
  which `CMSPlugin` collects on its own. A strong comment now sits at
  the top of the file documenting that this exact migration has been
  attempted and has failed live **twice**, so it isn't accidentally
  tried a third time without first being able to test against a real
  server.

## 2.9.0
- **Migrated `PlgSystemFgadminer` to `SubscriberInterface`** (the
  modern Joomla 4/5/6 event pattern), per explicit request despite the
  regression risk flagged in 2.8.18's changelog entry — this plugin
  already failed once before with a live `array_merge()` error when
  this exact migration was first attempted, and was reverted back to
  the legacy `CMSPlugin`-only pattern as the fix at the time.
  Before re-attempting it, verified the *actual* official Joomla API
  documentation for the relevant event class rather than trusting a
  third-party suggestion at face value — and found two corrections to
  that suggestion:
  1. The correct class is `\Joomla\CMS\Event\QuickIcon\GetIconEvent`
     — **singular** "Icon", for event name `onGetIcon` (singular,
     since 4.2.0) — not the (nonexistent) plural `GetIconsEvent` /
     `getIcons()->add(...)` API the third-party suggestion described,
     which doesn't match any real Joomla class.
  2. The documentation explicitly confirms `setArgument('result', ...)`
     **throws `BadMethodCallException` as of Joomla 5.0** — developers
     must use `addResult()` instead. This almost certainly explains
     the original failure: the earlier migration attempt very likely
     used the old `setArgument('result', ...)` pattern against the
     new event class, which Joomla 5+ actively rejects.
  Given it couldn't be verified live whether Joomla 6's quickicon
  module actually dispatches a `GetIconEvent` instance for the
  historical, plural event name `onGetIcons` (the name this plugin
  subscribes to, since that's the name confirmed to work via the
  legacy path) or a generic `\Joomla\Event\Event`, `onGetIcons()`'s
  parameter is **not** hard-typed to `GetIconEvent` — a wrong
  assumption there would cause a fatal `TypeError` instead of a
  graceful failure. Instead, the handler checks for `addResult()` via
  `method_exists()` and uses it when available (the only path
  guaranteed to work on Joomla 5+); if not available, it falls back to
  the legacy `getArgument('result')`/`setArgument('result', ...)`
  pattern wrapped in a `try`/`catch`, so even an unexpected event type
  degrades to "the dashboard icon doesn't appear" rather than a fatal
  error. Verified this branching logic with 4 test cases against mock
  event objects (both a modern `addResult()`-style and a legacy
  `getArgument`/`setArgument`-style object, each with matching and
  non-matching quickicon panel context).
  `onBeforeRender`/`onAfterRender` were migrated the same way (added
  to `getSubscribedEvents()`) — lower risk, since neither consumes any
  event-provided data in this plugin's implementation.
  **Could not be tested against a live Joomla 6 install** — please
  verify the Home Dashboard icon still appears correctly (and only in
  the configured panel, not duplicated across panels) after installing
  this version.

## 2.8.18
- Added `<php_minimum>8.1</php_minimum>` to the manifest. Audited the
  actual codebase for version-specific PHP syntax rather than trusting
  the suggested value blindly: the only genuinely 8.x-only feature in
  use anywhere is `str_starts_with()` (PHP 8.0+) — no enums, no
  `readonly` properties, no `match` expressions, no nullsafe operator,
  no `never` return type. PHP 8.1 is declared anyway (rather than the
  technically-lower 8.0 floor our own code would need) since Joomla 6
  itself already requires PHP 8.1+ to run at all — this declaration is
  effectively redundant against Joomla's own baseline, but harmless
  and good practice regardless: Joomla's installer checks it and shows
  a clear message instead of a silent fatal on an unsupported PHP
  version.
- **[DELIBERATELY NOT IMPLEMENTED]** Migrating `PlgSystemFgadminer`
  from the legacy `CMSPlugin`-only event pattern to
  `SubscriberInterface` + typed events (e.g.
  `Joomla\CMS\Event\QuickIcon\GetIconsEvent`), as suggested by a
  third-party review (Perplexity).
  This is a real, valid architectural point — the legacy pattern is
  deprecated as of Joomla 5 — but this exact migration was already
  attempted once, earlier in this plugin's own development, and it's
  the reason the current `onGetIcons()` implementation looks the way
  it does: an earlier version of this plugin *did* implement
  `SubscriberInterface` with `onGetIcons` mapped through it, and it
  produced a live `array_merge(): Argument #2 must be of type array,
  string given` error on the actual production site. The fix at the
  time was removing `SubscriberInterface` entirely in favour of the
  plain array-return pattern that `CMSPlugin` (without it) collects
  itself — see the class docblock's own note: "onGetIcons uses proper
  array-return pattern (CMSPlugin collects return values)".
  Whether that original failure was caused by `SubscriberInterface`
  itself being unsuitable for this specific event, or by an incorrect
  *implementation* against it at the time (using a generic `Event`
  object with `getArgument('result')`/`setArgument('result', ...)`
  instead of the dedicated `GetIconsEvent` class with its own
  `getIcons()->add(...)` accessor, which is what the current
  suggestion correctly proposes) can't be determined without live
  testing against the actual Joomla 6 install — and there's no safe
  way to "try the modern approach, fall back to legacy" here the way
  other parts of this plugin do (Authenticator's framework-primary +
  DB-fallback pattern, for instance): whether a class implements
  `SubscriberInterface` is a structural, class-level decision Joomla's
  plugin loader checks once at boot, not a per-request runtime choice
  that can gracefully degrade. Implementing `SubscriberInterface` at
  all means *every* registered event — including `onGetIcons` — goes
  through the modern dispatch mechanism; there's no way to keep just
  that one event on the legacy path while modernizing the others.
  Given a concrete, previously-experienced production failure tied to
  this exact plugin and this exact event, and no way to test the
  corrected implementation live before shipping it, this migration is
  left as-is rather than risking another regression of the kind this
  plugin has already been through more than once (the `.htaccess`
  rewrite in 2.8.7 → 2.8.9, most recently). Worth revisiting carefully
  on a staging copy if wanted, but not blindly applied here.

## 2.8.17
- **[FUNCTIONAL — HIGH on non-MySQL Joomla installs] Added support for
  Joomla sites running on PostgreSQL or MS SQL Server**, not just
  MySQL/MariaDB. `fgadminer_joomla_class.php` previously hardcoded the
  Adminer session/GET key `'server'` everywhere — verified directly
  against the Adminer 6.0.0 source that this is literally correct only
  for MySQL/MariaDB (Adminer's oldest, historical driver, kept as its
  fallback identifier); PostgreSQL is `'pgsql'`, MS SQL Server is
  `'mssql'`. On a Joomla site running on either of those, the plugin
  would previously have silently tried to speak MySQL protocol against
  a non-MySQL server.
  **A more important, related bug found and fixed along the way**:
  simply swapping the hardcoded key wouldn't have been enough on its
  own. Verified in the source that Adminer decides which SQL dialect
  to use (its `DRIVER` constant) very early during its own execution —
  sequentially, top-to-bottom in the file, checking
  `isset($_GET['pgsql'])`, `isset($_GET['mssql'])`, etc., with
  MySQL/MariaDB as the final fallback if none of those match. That
  detection code runs — confirmed by comparing byte offsets in the
  source — **long before** `adminer_object()` is ever called (that's
  where our own `AdminerJoomla::__construct()` used to set these
  values). Setting `$_GET[driverKey]` inside our constructor was
  therefore always too late to influence driver selection on a
  non-MySQL install; it happened to work for MySQL only because MySQL
  is the unconditional default when nothing else matched — by
  coincidence, not by correct design.
  Fixed by moving the `$_GET[driverKey]` assignment into `loader.php`
  itself, **before** `include_once adminer.php` — the only point in
  the request where it can actually still affect driver selection.
  Added `AdminerDriverResolver` (`media/src/`) mapping
  `$config->dbtype` (`mysqli`/`pdomysql`/legacy `mysql` → `server`;
  `pgsql`/`postgresql` → `pgsql`; `sqlsrv`/`mssql` → `mssql`) to the
  correct Adminer key. An unrecognized `dbtype` now shows a readable
  `500` error naming the unsupported type, instead of silently trying
  to run with the wrong dialect. Verified with 10 test cases via
  reflection.
- **Normalized `$config->host` for Adminer's own host-parsing syntax**
  (`AdminerDriverResolver::normalizeHost()`). Verified directly against
  Adminer's `host_port()` function and its MySQLi driver's `attach()`
  method: Joomla's common host formats — `localhost`,
  `localhost:3306`, `localhost:/var/run/mysqld/mysqld.sock` — already
  parse correctly through Adminer's own logic without any change
  (numeric text after the colon is used as a TCP port, non-numeric
  text as a Unix socket path — exactly matches how `mysqli::real_connect()`
  itself expects to receive them). The one case that did need
  normalizing: a **bare** socket path with no host prefix at all (e.g.
  literally `/var/run/mysqld/mysqld.sock`) — Adminer's parser would
  otherwise treat the entire path as a hostname. Now prefixed with a
  leading `:` (`:/var/run/mysqld/mysqld.sock`), which Adminer's own
  `host_port()` regex already recognizes as "empty host + socket
  path". Verified with 6 test cases, cross-checked against Adminer's
  actual `host_port()` regex logic directly (not just our own
  assumptions about it).
- **Not implemented**: using `$config->dbprefix` to pre-filter the
  table list shown in Adminer. The same review flagged this as
  non-critical, UX-only polish (not a functional or security issue),
  and it remains unaddressed here — worth considering separately if
  wanted.
  Thanks to a third-party review (Perplexity) for flagging the
  original hardcoded-MySQL-assumption finding.

## 2.8.16
- **[HARDENING — LOW] Added non-Apache webserver protection layers.**
  `.htaccess` only works on Apache and Apache-compatible servers
  (LiteSpeed) — nginx and IIS never read it at all, so on those the
  only real protection against directly executing files other than
  `loader.php` was always just the code-level `defined('_JEXEC') or
  die;` guard (still true, and still the actual protection regardless
  of any of the below — these are purely additional, optional layers).
  - **nginx**: documented a config snippet in `README.md` (not
    auto-installed — nginx config isn't something a Joomla plugin
    package can manage) that returns 404 for any `.php` request under
    `media/fgadminer/` except `loader.php` itself, passed to FastCGI.
    Marked the `fastcgi_pass` target as needing adjustment to match
    the site's actual PHP-FPM socket/upstream, since that value is
    inherently server-specific.
  - **IIS**: added `media/fgadminer/web.config`, installed/updated
    automatically alongside the plugin like `.htaccess` already is.
    Deliberately implemented via removing and re-adding the native PHP
    FastCGI handler (scoped to `loader.php` via a `<location>` block)
    rather than a URL Rewrite Module rule with a condition: if the
    handler name doesn't match what's actually registered on a given
    IIS install (this varies depending on how PHP was set up — Web
    Platform Installer, PHP Manager for IIS, manual FastCGI config,
    etc.), this approach fails **silently and harmlessly** (nothing
    to remove/add, no effect, site keeps working as before) — a URL
    Rewrite-based rule would instead cause a hard
    `HTTP Error 500.19 - config section not recognized` on the whole
    site if that module isn't installed, a much worse failure mode we
    explicitly chose to avoid given the recent `.htaccess` regression
    (2.8.7 → 2.8.9) and the fact that we have no live IIS server to
    verify this against.
    The file's header comment documents exactly how to look up and
    substitute the two server-specific values it needs (handler name
    and `php-cgi.exe` path) via IIS Manager → Handler Mappings before
    relying on it.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.8.15
- **[SECURITY — LOW/MEDIUM] Unified the browser-facing text for both
  auth-denial cases, and logged both.** `loader.php` used to return
  different text depending on *why* access was denied — "Please log
  in to Joomla administrator first." vs "Adminer is restricted to
  Super Users only." For someone probing the endpoint with a stolen or
  guessed session token, that difference is a direct privilege oracle:
  it tells them whether the token belongs to a valid, logged-in Joomla
  user (just not a Super User) versus not being valid at all — exactly
  the kind of information a 403 response should never leak.
  Both cases now return byte-identical `403 Access denied.` — matching
  the `plugin_disabled` and `ip_denied` gates, which already did. All
  four denial paths in `loader.php` produce the same response text.
  Separately, neither of these two cases was being logged at all
  before — only the IP-allowlist and plugin-disabled denials were.
  That's a real audit gap: an unauthenticated probe, or a valid-but-
  insufficiently-privileged user hitting the endpoint, is exactly the
  kind of event an audit trail should capture. Added
  `AuditLogger::logAuthDenied(reason, clientIp, userId)`, writing
  `auth_denied reason=not_logged_in` or
  `auth_denied reason=not_superuser user_id=<id>` (the user ID is
  available and logged for the `not_superuser` case, since
  authentication succeeded far enough to identify who they are — just
  not that they're a Super User) to the same technical log used by the
  rest of the plugin's audit trail. The reason distinction lives only
  in this internal log, never in the response sent to the browser.
  **Not implemented**: a notification email to Super Users on repeated
  denials, which the same review also suggested as an optional
  addition. That's a meaningfully bigger feature on its own (needs a
  threshold/rate-limiting policy, recipient configuration, and email
  infrastructure) — worth considering separately if wanted, not
  bundled into this fix.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.8.14
- **[SECURITY — MEDIUM] IP allowlist now works correctly behind a
  reverse proxy.** Previously the allowlist checked
  `$_SERVER['REMOTE_ADDR']` exclusively — behind Cloudflare, an nginx
  reverse proxy, a load balancer, or Varnish, that's the *proxy's* IP,
  not the visitor's. Since this setting is presented as a security
  layer, that silent failure mode (either letting everyone through if
  the proxy's IP happened to be allowlisted, or blocking every single
  visitor including the site owner if it wasn't) was dangerous.
  Added two new plugin settings: **"Reverse proxy header"** (a
  dropdown: none/`X-Forwarded-For`/`CF-Connecting-IP`/`X-Real-IP`/
  `True-Client-IP`) and **"Trusted proxies"** (a CIDR list, same format
  as the IP allowlist itself). The header is only ever trusted when
  `REMOTE_ADDR` — the actual, un-spoofable TCP peer — is itself in the
  trusted-proxies list; otherwise the header is ignored outright and
  `REMOTE_ADDR` is used as-is, since an untrusted header is trivially
  forgeable by anyone who can send an HTTP request directly. Both
  settings default to empty/off — existing installs keep behaving
  exactly as before (`REMOTE_ADDR` only) until reverse-proxy support is
  explicitly configured. New `PluginSettings::getClientIp()` implements
  this resolution and is now the single source of truth for "the
  client's IP" throughout the plugin — used for the allowlist decision
  *and* passed through to every audit-log call (`logAccess()`,
  `logIpDenied()`, `logPluginDisabled()`), so log entries are
  consistent with whatever the access decision was actually based on
  (and, as a side benefit, audit logs now show the real visitor IP
  behind a configured proxy instead of just the proxy's own address).
  Verified with 7 test cases via reflection: no header configured, header
  configured but no trusted proxies (must still use `REMOTE_ADDR`), a
  legitimate request through a trusted proxy, a direct spoofing attempt
  from an untrusted source (must be ignored), an unrecognized header
  name, `CF-Connecting-IP`'s single-value format, and a header
  containing garbage instead of an IP.
- **Fixed exact-IP matching in `ipMatches()`.** It previously compared
  the allowlist entry and the request IP as raw strings
  (`hash_equals($entry, $ip)`), so semantically identical addresses
  written differently — `::1` vs `0:0:0:0:0:0:0:1`, for instance —
  would fail to match. Now both sides are normalized via `inet_pton()`
  before comparison, same as the existing CIDR-matching branch already
  did. Verified with 6 test cases (IPv6 shorthand vs. expanded form,
  IPv4-mapped IPv6 correctly staying distinct from plain IPv4, plain
  matches/mismatches, invalid input) plus a CIDR regression check.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.8.13
- **[SECURITY/RELIABILITY — MEDIUM] Replaced the whole `extendCsp()`
  parse-and-rewrite mechanism** (`fgadminer.php` → `onAfterRender()`,
  added in 2.3.0) with a single `header("Content-Security-Policy:
  frame-ancestors 'self'", false)` call that never touches any
  existing CSP header at all. Two real bugs in the old approach:
  1. When no CSP existed previously, it created one from scratch with
     `default-src 'self' 'unsafe-inline' 'unsafe-eval'` — actively
     introducing a brand-new restriction on that admin page that could
     silently break `data:`/`blob:` URIs (inline SVG icons, fonts,
     generated images), CDN-hosted resources, and `connect-src` calls
     to external APIs — all things the Atum admin template or other
     installed extensions commonly rely on and that worked fine with
     no CSP at all before.
  2. The `headers_list()` scan kept only the **last** matching
     `Content-Security-Policy` header it found, then
     `header(..., true)` replaced **all** of them — so if another
     extension had legitimately sent CSP across multiple separate
     headers (browsers combine multiple CSP headers via intersection,
     a standard, valid pattern), the first one's directives were
     silently and permanently lost, weakening the overall policy.
  Root cause of both: trying to read, parse, and rewrite someone
  else's CSP text ourselves. The fix sidesteps this category of bug
  entirely rather than patching around it: **multiple
  `Content-Security-Policy` headers are the standard way CSP composes**
  (the browser intersects them — each additional header can only add
  restrictions, never remove or override earlier ones), so sending our
  one targeted directive as an *additional* header
  (`header(..., false)`) achieves the same goal (allow the iframe)
  without ever reading, parsing, or touching whatever any other
  extension already sent. No `default-src` is ever added — not even
  when no prior CSP existed — since `frame-ancestors` is a standalone
  directive that doesn't need one to function.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.8.12
- **[SECURITY — MEDIUM] Real database password no longer written into
  Joomla's session store.** `AdminerJoomla::__construct()` used to set
  `$_SESSION['pwds']['server'][host][user] = $this->cfg->password` (the
  real DB password, in plaintext) purely to make Adminer treat the
  session as already logged-in. Since the framework auth path already
  starts Joomla's own session (`$app->initialise()` +
  `getIdentity()`), Adminer attaches to that same session instead of
  starting its own — meaning the real password ended up written into
  `#__session.data` (i.e. into the database itself) when
  `session_handler=database`, or into a session file on disk for the
  `files` handler (relevant on shared hosting).
  Verified directly against the Adminer 6.0.0 source (not assumed):
  the actual DB connection (`connect()`) calls `adminer()->credentials()`
  — our own override, which reads the password straight from `JConfig`
  — never `$_SESSION['pwds']`/`get_password()`. Our `login()` override
  also ignores the password argument it's given entirely
  (`return true;`). The only place `$_SESSION['pwds']`'s actual
  *content* gets read at all is `is_string(get_password())` and a
  leading/trailing-whitespace UI warning check — both satisfied
  identically by any non-empty, whitespace-free string. So the real
  password stored there was serving no functional purpose whatsoever.
  Replaced with a fixed placeholder string (`'joomla-sso'`) — verified
  against all 4 checks Adminer actually performs on this value
  (`is_string()`, the whitespace-warning regex, non-null, non-array)
  to confirm identical behavior to storing the real password.
- **`permanentLogin()` disabled entirely** (`return false;`), removing
  the one remaining pathway in Adminer where a password can end up
  encrypted into a browser-visible cookie
  (`adminer_permanent`/`password_file()`, Adminer's own "remember me"
  feature). Verified this path is only ever reached when Adminer's own
  login *form* is submitted with the "permanent" checkbox checked —
  since this plugin's SSO flow never renders or submits that form
  (login is always skipped directly in the constructor), the path was
  already practically unreachable; disabling it removes the "what if"
  instead of relying on it staying unreachable by construction alone.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.8.11
- **[SECURITY — HIGH]** `Authenticator::resolveSuperUserViaAcl()` (the
  manual ACL reimplementation used on the DB-fallback auth path)
  diverged from actual Joomla ACL semantics in a way that could grant
  access it shouldn't.
  The previous algorithm walked from each of the user's groups toward
  the root and stopped at the **nearest** explicit `core.admin`
  setting ("closest wins"). Real Joomla evaluates this differently:
  `Access::getGroupsByUser()` returns the user's groups **plus every
  ancestor**, and `Rule::allow()` combines an explicit setting from
  **any** of them with "a value of `false` always overrides `true`;
  `true` never overrides an existing `false`" — i.e. a deny anywhere
  in the ancestor chain wins over a closer allow, not the other way
  around.
  Concrete, demonstrated impact: a group "Managers" with
  `core.admin = Denied` and its subgroup "Managers-DB" with
  `core.admin = Allowed` — real Joomla denies (the parent's deny wins);
  the previous implementation incorrectly allowed (it stopped at the
  subgroup's closer `Allowed` and never reached the parent's `Denied`
  at all). Verified this exact scenario against both the old and new
  algorithm side by side: old = `true` (the hole), new = `false`
  (correct) — plus all 7 pre-existing regression test cases from
  2.0.0/2.8.0 still pass unchanged.
  Fixed in two layers:
  1. **Primary path**: call Joomla's own
     `\Joomla\CMS\Access\Access::check($userId, 'core.admin')` directly
     — it's static and purely DB-driven (via
     `Factory::getDbo()`/`getContainer()`, the same mechanism this
     whole plugin already relies on), no bootstrapped `Application` or
     session required. This is Joomla's own authoritative
     implementation — no reimplementation to get wrong.
  2. **Fallback path** (only reached if `Access::check()` itself
     throws, which isn't expected given it needs nothing beyond DB
     access): a corrected manual reimplementation,
     `resolveSuperUserViaAclManual()` — now collects the user's groups
     **and all their ancestors into one combined set first**, then
     applies "any deny in that whole set wins" across it, matching
     Joomla's actual `Rule::allow()` behavior instead of the previous
     per-path nearest-wins logic.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.8.10
- **[SECURITY — HIGH]** `Authenticator::fallbackDbAuth()` (the DB-based
  authentication path, used only when the Joomla Framework Session/User
  API bootstrap fails) accepted session tokens too broadly:
  1. **Missing `client_id = 1`.** The query only checked `guest = 0`,
     so a Super User's *frontend* (site) session — typically weaker
     protected: no 2FA enforced on the site login, longer session
     lifetime, and the cookie is present during ordinary site browsing
     — would satisfy the check and grant Adminer access. Logging into
     the front of the site shouldn't hand out backend DB-tool access.
     Added `client_id = 1` to restrict this to administrator sessions
     only.
  2. **Missing expiry check.** `#__session.time` was never compared
     against anything — Joomla's own session garbage collection is
     only *probabilistic* (`session.gc_probability`), so long-expired
     rows can sit in the table for hours or days and still
     authenticate here. Added a `time >= (now - lifetime)` check,
     using Joomla's own "Session Lifetime" setting
     (`$config->lifetime`, in minutes, from Global Configuration →
     Users) converted to seconds — with a floor of 60 seconds so a
     misconfigured `0`/negative value can never collapse the window to
     "nothing is ever valid" or "everything is". Verified with 5 test
     cases (default 15 min, 60 min, `0`, negative, missing/null).
  `Authenticator`'s constructor now takes the `JConfig` instance
  (`configuration.php`) as a second parameter to read this setting;
  `loader.php` passes it through.
  **Not implemented, deliberately:** binding to the exact Joomla
  admin session cookie *name* (rather than scanning cookie *values*),
  and comparing `HTTP_USER_AGENT` against a value stored in the
  session. Both were proposed by a third-party review (Perplexity).
  Reasoning documented directly in `Authenticator.php`'s class
  docblock: when this fallback path was originally built, we tried to
  empirically determine the real Joomla admin session cookie name on
  this exact Joomla 6 install (`md5($config->secret)` was the obvious
  guess) and it did **not** match either of the actual session cookies
  found live — no verified formula was ever established for this
  version, which is exactly why value-based scanning was chosen over
  name-based binding in the first place. Hardcoding an unverified
  guess now risks silently denying legitimate admins (the same class
  of regression just experienced with the `.htaccess` change in
  2.8.7 → 2.8.9). Similarly, `#__session.data` is an opaque blob in
  Joomla's internal session-handler-specific serialization format —
  parsing it reliably to extract a stored user-agent isn't something
  that can be done safely without version-specific reverse-engineering
  and live verification. The user-agent is already recorded on every
  access via `AuditLogger` for after-the-fact review, just not used as
  a hard access gate here.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.8.9
- **[REGRESSION FIX]** Reverted `media/fgadminer/.htaccess` from 2.8.7's
  explicit deny-all-except-`loader.php` pattern (two `<FilesMatch>`
  blocks, one using a negative-lookahead regex) back to the simple,
  single-block allow-only pattern that shipped in every version before
  2.8.7. On at least one real hosting setup, the 2.8.7 pattern caused
  Apache/LiteSpeed to return a generic 403 "Forbidden" for `loader.php`
  itself — i.e. it broke the plugin entirely, not just the intended
  extra hardening. Root cause is presumed to be server-specific
  handling of directive merging across multiple `<FilesMatch>` blocks
  in one file (or possibly regex-engine differences around the
  negative lookahead), which isn't something safe to diagnose or fix
  by further guessing without testing directly against the affected
  server.
  This does **not** reopen the K1 finding from 2.8.7: the actual,
  webserver-independent fix for that — `defined('_JEXEC') or die;`
  patched into `media/adminer.php` right after its
  `namespace Adminer;` declaration — stays in place and is unaffected
  by this revert. Confirmed every other PHP file that could be hit
  directly (`adminer.php`, `fgadminer_joomla_class.php`, all of
  `src/*.php`) already carries this same guard on its own, independent
  of `.htaccess`. The `.htaccess` file was only ever meant to be a
  defense-in-depth layer on top of that, specifically for sites using
  a folder-hardening extension like HTProtect — not the sole
  protection — so reverting to the simpler, proven pattern trades
  a small amount of redundant hardening for restored reliability,
  without giving up any of the protection that actually matters.
  `README.md` updated to match — the "Zhrnutie" table now lists the
  `_JEXEC` guard as its own, always-effective layer alongside the two
  `.htaccess`-dependent ones.

## 2.8.8
- **[SECURITY — HIGH]** Disabling the plugin in Joomla's Extensions
  Manager had **zero effect** on actual Adminer access.
  `loader.php` runs as a standalone HTTP endpoint entirely outside
  Joomla's plugin dispatch system (it's never invoked through
  `PluginHelper::importPlugin`), so nothing was checking
  `#__extensions.enabled` at all — an administrator's typical incident-
  response reflex ("disable it while I investigate") gave a false
  sense of security: `/media/fgadminer/loader.php` kept working
  exactly as before regardless of the toggle. Actually stopping access
  required uninstalling the plugin or deleting the folder.
  `PluginSettings::loadParams()` now fetches `enabled` alongside
  `params` in the same query, exposed via a new `isPluginEnabled()`
  method — **fail-closed**: if the row can't be found or the query
  throws, it returns `false` (denied), the same philosophy already
  used by `Authenticator`'s ACL check, never fail-open. Verified with
  3 test cases via reflection (unknown/error state, explicitly
  enabled, explicitly disabled).
  `loader.php` now checks this as the very first gate — before the IP
  allowlist, before authorization — and denies with 403 if the plugin
  is disabled. Denied attempts are logged via a new
  `AuditLogger::logPluginDisabled()`, mirroring the existing
  `logIpDenied()` pattern.
  Thanks to a third-party review (Perplexity) for flagging this.

## 2.8.7
- **[SECURITY — CRITICAL]** `media/fgadminer/adminer.php` (the raw
  upstream Adminer copy) had no protection of its own against being
  requested directly over HTTP. It contains no `defined('_JEXEC') or
  die;` guard (it's a generic, Joomla-agnostic tool — it has no reason
  to know about that convention), and the plugin's own
  `media/fgadminer/.htaccess` only ever *re-granted* PHP execution for
  `loader.php` on top of an assumed pre-existing restrictive parent
  rule (written by a folder-hardening extension like HTProtect) — it
  never established any restriction of its own.
  On a stock Joomla site with no such hardening extension installed —
  which is most Joomla sites — `https://yoursite/media/fgadminer/adminer.php`
  was directly, publicly reachable. Since `adminer_object()` doesn't
  exist outside of `loader.php`'s bootstrap, hitting the file directly
  starts Adminer in its default mode with a full generic login form:
  anyone on the internet gets a working, completely unauthenticated
  SQL client capable of connecting to arbitrary hostnames/ports
  (SSRF / internal network scanning risk), none of this plugin's
  Super-User check, IP allowlist, or audit logging ever runs (they all
  live in `loader.php`, which is never reached), and the whole thing
  is invisible to `AuditLogger`. Same exposure on Apache with
  `AllowOverride None`, and on any server that doesn't process
  `.htaccess` at all (nginx, LiteSpeed with it disabled) — for those,
  no amount of `.htaccess` content would have helped anyway.
  Two independent fixes, both required:
  1. **`media/fgadminer/adminer.php` patched** with
     `defined('_JEXEC') or die;` immediately after its
     `namespace Adminer;` declaration. This is enforced by PHP itself,
     so it works regardless of web server or `.htaccess` support —
     it's the fix that actually closes the hole on every hosting setup.
     Verified: without `_JEXEC` defined, execution now halts at that
     line with zero output; with it defined, execution proceeds into
     Adminer exactly as before. **Must be re-applied by hand every
     time `adminer.php` is replaced with a newer version from
     adminer.org** — documented as a required step in `README.md`
     ("Aktualizácia Adminera"), since this exact guard was missing
     after the just-performed 5.5.1 → 6.0.0 update.
  2. **`media/fgadminer/.htaccess` rewritten to be self-contained.**
     It no longer merely re-allows `loader.php` on top of an assumed
     external restriction — it now explicitly denies every PHP-like
     file in the folder except `loader.php`, on its own, regardless of
     whether any folder-hardening extension is present. The deny and
     allow patterns are mutually exclusive by construction (the deny
     pattern excludes `loader.php` via a negative lookahead), so a
     given request only ever matches one of the two `<FilesMatch>`
     blocks — this sidesteps any question of Apache's block-merge
     ordering between them. Verified against 11 filenames (`loader.php`
     in various casings, `adminer.php`, class files, `.phtml`/`.php5`/
     `.phar` variants, and the `loader.php.bak` edge case) — every one
     matched exactly one of the two patterns, never both, never
     neither.
  Thanks to a third-party review (Perplexity) for flagging this. Note:
  their suggested code snippet placed the `_JEXEC` guard *before* the
  `namespace Adminer;` declaration — verified this causes a PHP fatal
  error ("Namespace declaration statement has to be the very first
  statement"), since a namespace declaration must be the first
  statement in a file. The guard is correctly placed *after* it above.
  Their alternative "move all PHP logic out of `media/` into
  `plugins/system/fgadminer/lib/`" suggestion was evaluated but not
  implemented: the `_JEXEC` guard already closes the hole regardless
  of file location, and Joomla's own `/plugins/` folder isn't
  otherwise protected from direct HTTP access either — every Joomla
  plugin PHP file relies on this exact same `defined('_JEXEC') or
  die;` convention specifically because the folder itself isn't
  special-cased by the web server. Moving the files would be an
  architectural cleanup (keeping `/media/` to genuinely static
  assets), not an additional security improvement over what's already
  fixed here — open to doing it as a separate, deliberate change if
  wanted, but it's not needed to close K1.

## 2.8.6
- Removed a duplicate `'com_config'` entry from the `access` array in
  `onGetIcons()`'s icon definition (`['core.manage', 'com_config',
  'core.admin', 'com_config']` → `['core.manage', 'com_config',
  'core.admin']`). Pure cleanup, not a security fix — this array only
  affects whether the Quick Icons dashboard tile is shown, not who
  can actually reach Adminer; the real access control lives entirely
  in `loader.php`'s `Authenticator` (Super-User-only ACL check).

## 2.8.5
- **[SECURITY — medium] Narrowed `media/fgadminer/.htaccess` from
  re-allowing PHP execution for any `*.php*`-like file in the folder
  to only the single file `loader.php`.** That was the only file that
  actually needs to be HTTP-executable — it's the iframe's `src`
  target. `adminer.php`, `fgadminer_joomla_class.php`, and everything
  under `src/` are loaded exclusively via `include_once`/`require_once`
  from `loader.php` itself, never as a direct HTTP request, so they
  never needed the broad allow.
  Practical effect: if an unexpected PHP file ever ended up in this
  directory (e.g. through a compromised upload elsewhere on the site),
  it now stays blocked by whatever restrictive parent rule put it
  there in the first place (e.g. HTProtect's folder hardening) —
  only `loader.php` is explicitly re-allowed. Updated the manual
  recovery snippet in `README.md` to match.

## 2.8.4
- **[SECURITY — medium] Stopped leaking exception messages to the
  browser on fatal errors.** Two failure paths in `loader.php` /
  `Authenticator.php` (the `DatabaseInterface` service being
  unavailable, and the DB-fallback session check failing) previously
  ran `$e->getMessage()` through `htmlspecialchars()` and sent it
  straight to the response body. `htmlspecialchars()` protects against
  HTML/XSS injection, but not against information disclosure — a raw
  exception message can contain the database host, database name,
  table names, SQL fragments, filesystem paths, or driver details.
  This matters even though the endpoint is Super-User-restricted,
  because both of these failures can occur *before* authorization is
  even established (the DB service failure happens before
  `Authenticator` runs at all) — at that point we don't yet know
  whether the requester is a legitimate Super User or someone probing
  the endpoint.
  The browser now only ever sees a generic message ("Database service
  unavailable.", "Session check failed."); the actual exception class
  and message are written to the same technical log
  (`logs/fgadminer_access.php`, ERROR level) used by the rest of the
  plugin's audit trail.

## 2.8.3
- **Removed a redundant per-request `SELECT username FROM #__users`
  query on the framework auth path.** Adminer is a single-page app —
  opening a table, running a SELECT, editing a row, saving, viewing
  structure... every single one of these goes through `loader.php`,
  and `AuditLogger` used to look up the username from the DB on every
  one of them, even though the framework auth path (2.1.0) already had
  it available on the Joomla `User` identity object.
  `Authenticator` now captures `$identity->username` alongside the
  already-captured language tag, exposed via a new
  `getKnownUsername()` getter. `loader.php` passes it through to
  `AuditLogger::logAccess()`, which uses it directly
  (`$knownUsername ?? $this->lookupUsername($userId)`) — the DB
  lookup only still runs on the DB-fallback auth path, where no
  `User` object exists to read it from.
  Not a functional fix — negligible on modern hardware — purely an
  architectural cleanup, as flagged.

## 2.8.2
- **`AuditLogger`'s once-per-session Action Log throttle now uses the
  Joomla session, not a raw PHP session.** Previously
  `writeActionLogOncePerSession()` called `session_start()` and read/wrote
  `$_SESSION['fgadminer_actionlog_logged']` directly. Since the framework
  auth path (2.1.0) already bootstraps a Joomla-managed session via
  `AdministratorApplication` (aliased to `session.web.administrator`),
  starting a second, independent native PHP session here risked creating
  a separate session layer that isn't guaranteed to be the same one
  Joomla itself is using for the request — same cookie, potentially
  different underlying session object/storage.
  Now uses `$app->getSession()->get('fgadminer.actionlog_logged', false)`
  / `->set(...)` — the exact same session instance the rest of the
  Joomla admin request already uses, no parallel session mechanism.
  This method is only ever called when `$app` is available (guarded by
  `logAccess()`), so `getSession()` is always safe to call here.
- `fgadminer_joomla_class.php`'s own `$_SESSION['pwds']`/`$_SESSION['db']`
  writes are intentionally left untouched — that's Adminer's own native
  session protocol for carrying server credentials across its multi-step
  UI, not something this plugin manages or should redirect through the
  Joomla session abstraction.

## 2.8.1
- **Framework-auth fallback is now logged as WARNING**, instead of being
  silently discarded. Previously, when `Authenticator::tryFrameworkAuth()`
  caught any `\Throwable` and fell back to the DB-based auth path, the
  exception was thrown away entirely — the fallback still worked
  correctly, but there was no way to tell from the logs whether it was
  happening routinely or had started failing systematically (e.g. after
  a Joomla core update). Now writes `framework_auth_fallback
  exception=<class> message="<text>"` to the same technical log
  (`logs/fgadminer_access.php`, WARNING level) used by the rest of the
  plugin's audit trail.
  Deliberately does NOT try to distinguish "expected" causes (e.g. the
  session service being unavailable, a Joomla API change) from
  "unexpected" ones (corrupted data, a genuine bug) — doing that
  reliably would mean matching on specific exception classes, which is
  brittle and could itself silently break on a future Joomla core
  change. Every fallback is logged at the same WARNING level; the
  plugin keeps working either way (that's the whole point of having a
  fallback), this is purely for diagnostics.
- Consolidated `Log::addLogger()` registration for
  `logs/fgadminer_access.php` into a single guarded
  `AuditLogger::registerLogger()` static method (called from
  `AuditLogger` and now also from `Authenticator`'s catch block).
  Registering the same text-file logger more than once per request
  would have caused every subsequent `Log::add()` call in that request
  to be written multiple times to the file — this was a latent risk
  introduced by adding the new `Authenticator` log call, now avoided
  by construction.

## 2.8.0
- **Added an optional IP allowlist.** New plugin setting "IP Allowlist
  (optional)" — one IP address or CIDR range per line (IPv4 and IPv6
  both supported, e.g. `203.0.113.5` or `203.0.113.0/24`), `#`-prefixed
  lines are ignored. Empty (the default) means no restriction —
  existing installs keep working exactly as before until someone
  explicitly opts in. When set, this check runs in `loader.php` before
  any Joomla authorization — a plain `$_SERVER['REMOTE_ADDR']`
  comparison, no SQL parsing, no dependency on Joomla ACL. Denied
  attempts are written to the same technical file log as regular
  access (`logs/fgadminer_access.php`, `ip_denied` entries).
  Implemented in a new `PluginSettings` class (`media/src/`), following
  the same one-concern-per-class pattern from 2.6.0. CIDR matching
  verified with 12 test cases (exact match, IPv4/IPv6 ranges,
  boundary /32, invalid input) via reflection.
- **Added a configurable query timeout.** New plugin setting "Query
  timeout (seconds)" — overrides Adminer's own `queryTimeout()` (which
  defaults to 2 seconds) for every SQL statement run through the tool.
  Empty leaves Adminer's own default untouched. Wired through
  `PluginSettings::getQueryTimeoutSeconds()` → passed into
  `AdminerJoomla`'s constructor → returned from its `queryTimeout()`
  override.
- Both settings are read directly from `#__extensions.params` for this
  plugin's row, since `loader.php` runs as a standalone script and
  doesn't have access to `$this->params` the way a normal Joomla
  plugin instance does — consistent with how the rest of the plugin's
  own DB access already works (via `DatabaseInterface`, not raw PDO).

## 2.7.0
- **Renamed to match the FG plugin series naming convention.**
  - Element: `adminer` → `fgadminer`.
  - Main plugin file: `adminer.php` → `fgadminer.php`; class
    `PlgSystemAdminer` → `PlgSystemFgadminer` (required — Joomla's
    legacy plugin loader resolves the class name from the element via
    the `Plg{Group}{Element}` convention, since this plugin doesn't use
    `SubscriberInterface`/service-provider registration).
  - `media/adminer_joomla_class.php` → `media/fgadminer_joomla_class.php`.
  - Media destination folder: `media/adminer/` → `media/fgadminer/` —
    updated everywhere this path is referenced (the iframe URL in
    `fgadminer.php`, the HTProtect File Shield path in `README.md`).
  - Internal `src/` helper classes' namespace:
    `MediahofAdminerJ6` → `FG\AdminerJ6`.
  - Language files renamed to `en-GB.plg_system_fgadminer.ini` /
    `sk-SK.plg_system_fgadminer.ini`; language key
    `PLG_SYSTEM_ADMINER_ACTIONLOG_OPENED` →
    `PLG_SYSTEM_FGADMINER_ACTIONLOG_OPENED`.
  - Audit log identifiers (from 2.5.0) updated to match: log file
    `logs/fgadminer_access.php`, log category `fgadminer`, Action Log
    extension identifier `plg_system_fgadminer`, session throttle key
    `fgadminer_actionlog_logged`.
  - Manifest (`adminer.xml` → `fgadminer.xml`): `<filename plugin>`,
    `<media destination>`, `<languages>` paths, `<name>`/`<author>`
    updated to reflect the FG series. The old `<namespace
    path="src">Mediahof\Plugin\System\Adminer</namespace>` element was
    **removed**, not renamed — it was unused dead weight even before
    the rename (the main plugin class is loaded via `<files>`/
    `class PlgSystemFgadminer extends CMSPlugin`, not PSR-4
    autoloading, and the helper classes under `media/src/` are loaded
    via explicit `require_once`, not through this manifest namespace
    at all). *(Correction: an earlier version of this entry incorrectly
    said this element was updated to `FG\Plugin\System\Adminer` — it
    doesn't exist in the manifest at all.)*
    The upstream Adminer tool copy
    (`media/adminer.php`) and its companion `media/adminer.css` are
    **intentionally left unrenamed** — Adminer's own `css()` method
    hardcodes looking for a file literally named `adminer.css`/
    `adminer-dark.css` next to itself, so renaming it would silently
    break Adminer's own stylesheet loading. `media/adminer.png` was
    likewise left as-is (a legacy icon asset with no code references,
    not worth the churn).
  - Changelog switched from Slovak to English going forward (this
    file); all earlier entries below remain as originally written,
    translated for consistency.

## 2.6.0
- **`loader.php` split into separate classes.** It previously handled
  authorization, language, audit, and the Adminer bootstrap all at once
  in a single ~345-line file. New structure (`media/src/`):
  - `Authenticator` — the entire authorization flow (framework
    Session/User API + DB fallback + ACL reimplementation from
    2.0.0/2.1.0), exposing `getUserId()`, `isSuperUser()`,
    `usedFrameworkAuth()`, `getApplication()`, `getKnownLanguageTag()`.
  - `LanguageResolver` — backend language detection and mapping to an
    Adminer language code (from 2.1.0), exposing
    `resolve(userId, knownTag)`.
  - `AuditLogger` — access audit from 2.5.0 (file log + Joomla Action
    Log), exposing `logAccess(userId, usedFrameworkAuth, app)`.
  - `loader.php` is now a thin orchestrator (~75 lines): sets up `$db`,
    calls the three classes in order (authorization → audit →
    language), then starts the Adminer bootstrap.
  - No class's internal logic changed versus the previous versions —
    only moved and encapsulated; the language-mapping logic was
    verified against 7 test cases via reflection, matching the
    original behaviour exactly.
- **Deliberately did NOT create** separate "Headers" or "Adminer
  bootstrap / Response" classes: after the 2.3.0/2.4.0 changes,
  `loader.php` no longer contained any header-related logic at all
  (that lives exclusively in `adminer.php` and
  `adminer_joomla_class.php`) — an empty class for it would have been
  artificial. The Adminer bootstrap has to remain a procedural
  function, `adminer_object()` — that's a contract of Adminer's own
  core (`function_exists('adminer_object') ? adminer_object() : ...`),
  it can't be wrapped in a class method without adding a pointless
  extra layer of indirection.
- The new classes are loaded via plain `require_once` (not PSR-4
  autoload registration) — simpler, with no dependency on exactly how
  Joomla registers autoload maps for plugin media files in a given
  version. `<media>` manifest extended with `<folder>src</folder>`.

## 2.5.0
- **Added an access audit for Adminer** — previously nothing recorded
  who opened or used Adminer, when, from which IP, or with which
  browser.
  - A detailed technical record of **every** request to `loader.php`
    (Adminer is a single-page app — every click inside it goes through
    this file) is written via `Joomla\CMS\Log\Log` to
    `logs/adminer_access.php` — containing `user_id`, `username`, IP
    address, and the exact browser User-Agent.
  - A summary entry is added to the **native Joomla "Users → User
    Actions Log"** (`com_actionlogs`, directly visible and exportable
    in the administrator, with its own retention policy) — but only
    once per browser session (not on every click, which would flood
    the audit log). `com_actionlogs` fills in the IP address itself,
    per Global Configuration → Privacy → "Log IP Addresses". The
    Action Log entry only works when the framework bootstrap succeeded
    (it needs an `AdministratorApplication` instance for
    `bootComponent()`); on the DB fallback path (point 2/2.1.0) only
    the technical file log is written, which is a documented,
    acceptable trade-off.
  - A failure in either logging path (e.g. a non-writable `logs/`
    folder) never blocks access to Adminer itself — everything runs in
    its own try/catch.
  - Added the language string `PLG_SYSTEM_ADMINER_ACTIONLOG_OPENED`
    (en-GB, sk-SK) and a matching `<languages>` section in the
    manifest.
- **Does NOT include** logging of individual SQL statements run
  through Adminer — only access/opening of the tool. Auditing specific
  SQL queries would require hooking directly into Adminer's own query
  execution (`selectQuery`/`sqlCommandQuery`) and is a separate, larger
  topic should it ever be needed.

## 2.4.0
- **`header_remove('X-Frame-Options')` removed entirely** from all
  three places it was used (`adminer.php` → `onAfterRender()`, and two
  overrides in `adminer_joomla_class.php` → `head()`/`headers()`).
  Reason: clearing someone else's `X-Frame-Options` header could
  collide with another security system plugin (Admin Tools, RSFirewall,
  etc.) that deliberately set it on the same page.
  Instead we now rely on the fact that **all modern browsers (Chrome,
  Firefox, Safari, Edge) prioritize the CSP `frame-ancestors` directive
  over `X-Frame-Options` when both are present** — which we've been
  extending (not overwriting) since 2.3.0. Nothing in this plugin now
  removes or overwrites `X-Frame-Options` — however it ends up set
  (by Adminer itself as "deny", or by another plugin), it's left
  untouched. Trade-off: in very old browsers without
  `frame-ancestors` support, a third party's `DENY` could block
  Adminer in the iframe — which is a safe, not unsafe, failure mode.
- Also removed the output buffer callback in `loader.php` that used to
  restore `X-Frame-Options: SAMEORIGIN` after Adminer's own "deny" —
  it would have been dead code after this change.

## 2.3.0
- **CSP is no longer overwritten wholesale — it's extended.**
  `adminer.php` → `onAfterRender()` used to do
  `header("Content-Security-Policy: ...", true)` with a fixed policy —
  this would wipe out any CSP already set on the same (parent) Joomla
  admin page by another system plugin or security extension (e.g. Admin
  Tools, RSFirewall), and it also weakened it by adding
  `'unsafe-inline' 'unsafe-eval'` regardless of what was there before.
  The new `extendCsp()` method reads the already-queued CSP header (if
  any) via `headers_list()`, parses it into directives, and adds only
  the missing `frame-ancestors 'self'` — every other directive
  (including existing values within `frame-ancestors`, if already
  present) is left untouched. A permissive `default-src` is only added
  when no CSP existed previously.
- Removed a redundant, premature
  `header("Content-Security-Policy: frame-ancestors 'self'")` call in
  `loader.php`, issued before the Joomla/Adminer bootstrap — it was
  always overwritten later by Adminer's own `csp()` mechanism anyway
  (which `AdminerJoomla::csp()` already correctly extends rather than
  overwrites).
- `X-Frame-Options` remains a single-value header that's replaced
  outright (not composed) — unlike CSP it has no separate directives
  that could be merged, and the explicit goal is to override any
  stricter `DENY` set by another plugin with the `SAMEORIGIN` value the
  iframe needs.

## 2.2.0
- Our own DB queries in `loader.php` (session fallback, ACL fallback,
  language detection) rewritten from a direct
  `new PDO("mysql:host=...")` to Joomla's `DatabaseInterface`
  (`Factory::getContainer()->get(DatabaseInterface::class)`) with its
  native query builder (`getQuery(true)`, `quoteName()`, `quote()`).
  Benefits: works independently of whichever DB driver Joomla is
  configured with (mysqli, pdo_mysql, pgsql, sqlsrv...), not just a
  hardcoded MySQL connection via PDO; the `#__` table prefix is
  resolved automatically by the Joomla layer instead of manually
  concatenating `{$config->dbprefix}`; SQL-injection protection via
  `quote()`/`quoteName()` is consistent with the rest of Joomla core.
- Direct PDO access deliberately remains only in
  `adminer_joomla_class.php` — that's where Adminer itself legitimately
  uses it to browse the database, which is its own purpose and not
  something to abstract behind the Joomla DB layer.

## 2.1.0
- **Authorization switched to the Joomla Framework Session/User API as
  the primary path**, with an automatic fallback to the previous direct
  DB query. The previous implementation (2.0.0) read the session
  exclusively via raw SQL against `#__session`, which only works with
  `session_handler=database` — it would stop working under
  Redis/Memcached/APCu/file handlers.
  `loader.php` now first attempts to bootstrap
  `AdministratorApplication` via the Joomla DI container (with an
  explicit alias to `session.web.administrator` — without it the
  container doesn't know which session implementation to provide) and
  reads the identity via `$app->getIdentity()` — this works regardless
  of the configured session handler.
  Only if this approach fails (a different host, a different
  configuration, a future Joomla core change) does it automatically
  fall back to the original DB-based approach.
- The Super User ACL check on the framework path now uses the real
  Joomla method `$user->authorise('core.admin')` directly instead of
  the manual SQL reimplementation — that reimplementation (from 2.0.0)
  remains only in the fallback branch.
- Backend language detection on the framework path runs via
  `$user->getParam('language')` (no extra SQL query needed); the
  fallback branch still uses a direct DB query as in 2.0.0.

## 2.0.0
- Versioning switched from the ad-hoc `rev N-j6` scheme to semver —
  `MAJOR.MINOR.PATCH` from this version onward.
- **[SECURITY — critical]** `loader.php` previously authorized access
  to Adminer for ANY logged-in backend user (it only checked
  `guest=0` and `userid>0` in `#__session`). Since Adminer grants
  unrestricted access to the entire database, this was a
  disproportionate privilege even for ordinary roles like Manager or
  Editor.
  Added an ACL check for **core.admin (Super User)** replicating
  Joomla's own rule-evaluation algorithm: for each of the user's
  groups, the nearest explicit `core.admin` setting is found by
  walking up the group tree (`#__usergroups.parent_id`) toward the
  root, with an explicit deny taking priority over an allow. Any
  failure of the ACL check (missing data, DB error, unexpected format)
  results in denied access (fail-closed), never in access being
  granted.
  Adminer is now available exclusively to Super Users.

## rev 24-j6
- Adminer's language is no longer driven by the browser's
  `Accept-Language` header, but by **the language set in the Joomla
  backend** (per-user `#__users.params.language`, falling back to the
  global admin default language from `#__extensions` for
  `com_languages`, and finally to `en`).
- Fixes: Adminer used to display in Slovak even when the user had their
  Joomla backend language set to English — caused by Adminer falling
  back to the browser's language whenever it had no `adminer_lang`
  cookie/session value of its own.
- Implemented in `loader.php` — before `include adminer.php`,
  `$_COOKIE['adminer_lang']` is set to the detected language (Adminer
  evaluates this ahead of `Accept-Language` when it decides).

## rev 23-j6
- Updated Adminer to version **5.5.1** (`media/adminer/adminer.php`).
- Verified compatibility of `adminer_joomla_class.php` — the
  signatures of the overridden methods (`name`, `credentials`,
  `database`, `permanentLogin($i=false)`, `login($login,$password)`,
  `head($Mb=null)`, `headers`, `csp(array)`) are unchanged in 5.5.1
  versus 5.4.1, so the integration works without modification.

## rev 21-j6
- Added a `.htaccess` directly inside `media/adminer/` (bundled in the
  install package and registered in the `<media>` manifest), which
  explicitly allows PHP execution in that folder (`Require all
  granted` / `Allow from all` for `.php*`, `.phtml`, `.pht`, `.phps`,
  `.phar`).
- Fixes a 403 Forbidden on `media/adminer/loader.php` caused by
  security components such as HTProtect ("Upload folder hardening"),
  which write their own restrictive `.htaccess` directly into
  `/media/` (this works independently of the main `.htaccess` and its
  File Shield rules).
- Since Apache applies the nearest/deepest `.htaccess`, the file in
  `media/adminer/` takes precedence over the restrictive `.htaccess`
  in the parent `/media/`.

## rev 22-j6
- Fixed a duplicate Adminer icon on the Home dashboard (it used to
  appear simultaneously in the "3rd Party", "System", and
  "Notifications" panels). Cause: each Quick Icons module instance
  calls `onGetIcons` separately with its own `$context`, and the
  plugin previously didn't check it at all, so it returned the icon to
  every single one of them.
- `onGetIcons` now filters by `$context` — it only responds to the
  target panel (defaulting to `mod_quickicon`, which corresponds to
  the default/"3rd Party" panel).
- Added a configurable plugin parameter, **"Quick Icons panel
  (context)"** — should the icon ever need to move to a different
  panel (e.g. System), it's just a matter of changing the value in the
  plugin settings, no code changes required.

## rev 21-j6 (addendum)
- Added `README.md` documenting the full HTProtect compatibility
  procedure (the File Shield exception in the component + the
  `.htaccess` bundled with the plugin package — both layers are needed
  simultaneously, the plugin alone only solves one of them).

## rev 20-j6
- Prior state (Joomla 6 port, PDO-based DB session auth, Adminer
  5.4.1, iframe/header override).
