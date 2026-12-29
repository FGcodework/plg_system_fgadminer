<?php

/**
 * @author     mediahof / J6 port
 * @license    GNU/GPLv3
 *
 * Adminer 5.x/6.x loader for Joomla 6.
 *
 * A thin orchestrator — the actual logic is split into src/ classes:
 *   - PluginSettings     plugin enabled? + IP allowlist + query timeout
 *   - Authenticator      authorization (fast token path + framework Session/User API + DB fallback + ACL)
 *   - SessionToken       short-lived signed token for the Authenticator's "fast" path (performance)
 *   - LanguageResolver   detects the backend language and maps it to an Adminer code
 *   - AuditLogger        access audit (file log + Joomla Action Log)
 *   - AdminerDriverResolver  maps Joomla dbtype -> Adminer driver key + host normalization
 *
 * "Headers" and "Adminer bootstrap/Response" deliberately do not exist as
 * separate classes: headers (CSP/X-Frame-Options) are handled exclusively
 * by fgadminer.php and fgadminer_joomla_class.php (see their header
 * comments), and the Adminer bootstrap has to remain the procedural
 * function adminer_object() — that is a contract of Adminer's core itself
 * and cannot be wrapped in a class.
 *
 * The direct PDO connection deliberately remains only in
 * fgadminer_joomla_class.php, where Adminer itself uses it to browse the
 * database (its own purpose, there is nothing to abstract through the
 * Joomla DB layer). All OUR queries (in PluginSettings/Authenticator/
 * LanguageResolver/AuditLogger) go through the Joomla DatabaseInterface,
 * not direct PDO.
 */

use Joomla\Database\DatabaseInterface;
use FG\AdminerJ6\PluginSettings;
use FG\AdminerJ6\Authenticator;
use FG\AdminerJ6\LanguageResolver;
use FG\AdminerJ6\AuditLogger;
use FG\AdminerJ6\AdminerDriverResolver;

define('_JEXEC', 1);
define('JPATH_BASE', realpath(__DIR__ . '/../../administrator'));

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

require_once JPATH_ROOT . '/configuration.php';
// `new JConfig()` is deliberately kept instead of
// `Factory::getContainer()->get('config')` (the Registry-wrapped config
// from the DI container). JConfig is NOT a deprecated Joomla class in
// the sense of the old JFactory:: static methods — it is simply the class
// definition from the site's own configuration.php, always available,
// always working, independent of any Application/service-provider
// bootstrap. Moving to a Registry object (->get('host') instead of
// ->host) would require changing EVERY place in the whole plugin that
// uses $config (loader.php, Authenticator, AdminerDriverResolver,
// AdminerJoomla...), with a real risk that the Registry key names do not
// match the JConfig property names 1:1 without live verification — for
// zero functional benefit over the current, simple and reliably working
// state.
$config = new JConfig();

// PSR-4 autoloading instead of a chain of require_once calls — every
// class in src/ matches its file name exactly (Authenticator.php ->
// Authenticator, etc.), so it is enough to register the whole
// FG\AdminerJ6 namespace once, mapped to this single folder.
\JLoader::registerNamespace('FG\\AdminerJ6', __DIR__ . '/src');

try {
    $db = \Joomla\CMS\Factory::getContainer()->get(DatabaseInterface::class);
} catch (\Throwable $e) {
    // The exception detail (host, DB name, driver, filesystem paths...)
    // can reveal internal server information — we never send it to the
    // browser, only to the Joomla log. At this point we do not yet know
    // whether this is a legitimate Super User or someone probing the
    // endpoint.
    try {
        AuditLogger::registerLogger();
        \Joomla\CMS\Log\Log::add(
            sprintf('database_unavailable exception=%s message="%s"', get_class($e), $e->getMessage()),
            \Joomla\CMS\Log\Log::ERROR,
            'fgadminer'
        );
    } catch (\Throwable $logException) {
        // A logging failure must not affect the response.
    }

    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Database service unavailable.');
}

$auditLogger = new AuditLogger($db);
$settings    = new PluginSettings($db);

// $settings->getClientIp() takes a possible reverse proxy (Cloudflare,
// nginx, load balancer...) into account — without it REMOTE_ADDR would be
// the proxy's IP, not the visitor's. It is computed once, right at the
// start, so that the same value is consistently available both for the
// IP allowlist check AND for all audit log entries below (including the
// plugin-disabled gate).
$clientIp = $settings->getClientIp();

// ── 0) Plugin enabled ─────────────────────────────────────────────────────
// loader.php runs as a standalone HTTP endpoint outside the Joomla plugin
// dispatch system — disabling the plugin in the Extensions Manager (the
// typical first reaction during incident response: "I'll turn it off
// until I check it") would otherwise have NO effect on this file, since
// it is never invoked through PluginHelper::importPlugin. Without this
// explicit check the administrator would have a false sense of security.
// Fail-closed: if the state cannot be determined for any reason, access
// is denied (see PluginSettings::isPluginEnabled()).
if (!$settings->isPluginEnabled()) {
    $auditLogger->logPluginDisabled($clientIp);
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Access denied.');
}

// ── 1) IP allowlist ───────────────────────────────────────────────────────
// A cheap, simple additional layer in front of any Joomla authorization —
// no SQL parsing, just a comparison of the IP against a list (supports
// exact IPs and CIDR). An empty list in the plugin settings = no
// restriction (the default, backward-compatible behaviour).
if (!$settings->isIpAllowed()) {
    $auditLogger->logIpDenied($clientIp);
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Access denied.');
}

// ── 2) Authorization ──────────────────────────────────────────────────────
$auth = new Authenticator($db, $config);
$auth->authenticate();

if ($auth->getUserId() === null) {
    $auditLogger->logAuthDenied('not_logged_in', $clientIp);
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Access denied.');
}

if (!$auth->isSuperUser()) {
    $auditLogger->logAuthDenied(
        $auth->isBlockedUser() ? 'user_blocked' : 'not_superuser',
        $clientIp,
        $auth->getUserId()
    );
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Access denied.');
}

// ── 3) Audit ──────────────────────────────────────────────────────────────
// Dedup: the fast path (SessionToken, ~5 min sliding window) means that
// the same identity was recently fully verified and already logged — there
// is no need to write an identical line on EVERY request (Adminer is
// SPA-like, one database browsing session = dozens of requests). Writes to
// logs/fgadminer_access.php therefore happen once per full verification —
// at the latest after SessionToken::MAX_AGE_SECONDS (1 hour) of continuous
// use, sooner after an idle gap of more than 5 minutes or when the Joomla
// session lifetime lapses — not once per click, without any separate dedup
// logic on top.
if (!$auth->usedFastPath()) {
    $auditLogger->logAccess(
        $auth->getUserId(),
        $auth->usedFrameworkAuth(),
        $auth->getApplication(),
        $auth->getKnownUsername(),
        $clientIp
    );
}

// ── 4) Language ───────────────────────────────────────────────────────────
$_COOKIE['adminer_lang'] = (new LanguageResolver($db))->resolve(
    $auth->getUserId(),
    $auth->getKnownLanguageTag()
);

// ── 5) Adminer bootstrap ──────────────────────────────────────────────────
// CRITICAL ORDER: Adminer decides on the SQL dialect (the DRIVER constant)
// very early during its own run — verified directly in the source of
// media/adminer.php — it checks, top to bottom in the file,
// isset($_GET['pgsql']), isset($_GET['sqlite']), isset($_GET['mssql']),
// isset($_GET['oracle']); MySQL/MariaDB is the fallback at the end if
// nothing else matches. This MUST happen before Adminer even starts
// running — that is why $_GET[driver] is set HERE, BEFORE the
// include_once below, never later inside the AdminerJoomla constructor
// (which is called through adminer_object() from INSIDE adminer.php, that
// is, only AFTER the driver-detection code has long finished — by then it
// would be too late).
//
// An unsupported $config->dbtype (no verified Adminer equivalent) = a
// readable error instead of a silently non-working/wrongly connected
// Adminer.
$adminerDriverKey = AdminerDriverResolver::resolveDriverKey((string) ($config->dbtype ?? 'mysqli'));

if ($adminerDriverKey === null) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Adminer: unsupported Joomla database type "' . (string) ($config->dbtype ?? '') . '".');
}

$adminerHost = AdminerDriverResolver::normalizeHost((string) $config->host);

// Joomla's configuration alone decides the driver: drop any driver
// selector the request itself may carry (e.g. ?pgsql=) before setting ours.
AdminerDriverResolver::applyDriverSelector($_GET, $adminerDriverKey, $adminerHost);

// PostgreSQL/MS SQL: Adminer needs "&db=" in the URL to add the schema to it,
// otherwise it redirects to the same URL in a loop.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $adminerRedirect = AdminerDriverResolver::missingDatabaseRedirect(
        $_GET,
        (string) ($_SERVER['REQUEST_URI'] ?? ''),
        $adminerDriverKey,
        (string) $config->user,
        (string) $config->db
    );

    if ($adminerRedirect !== null) {
        header('Cache-Control: no-store');
        header('Location: ?' . $adminerRedirect, true, 302);
        exit;
    }
}

// Adminer calls adminer_object() from inside adminer.php — at that point
// the Adminer class already exists, so we can safely load our extending
// class. $settings/$adminerDriverKey/$adminerHost are made available
// through global — adminer_object() has to remain a plain function
// (Adminer's own contract), not a closure, so it has no automatic access
// to variables from the surrounding scope.
/**
 * @return object The Adminer customization instance (AdminerJoomla).
 */
function adminer_object()
{
    global $settings, $adminerDriverKey, $adminerHost;

    require_once __DIR__ . '/fgadminer_joomla_class.php';

    return new AdminerJoomla($settings->getQueryTimeoutSeconds(), $adminerDriverKey, $adminerHost);
}

include_once __DIR__ . '/adminer.php';
