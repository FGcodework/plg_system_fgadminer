<?php

/**
 * @license GNU/GPLv3
 *
 * Access audit for Adminer — who, when, from which IP and with which
 * browser. Two levels:
 *  1) A technical log line in a dedicated Joomla log file
 *     (logs/fgadminer_access.php) via Joomla\CMS\Log\Log. It is written once
 *     per FULL verification, not per request: Adminer is a single-page app
 *     and every click goes through loader.php, but requests carrying a valid
 *     SessionToken take the fast path and are not logged again.
 *     SessionToken forces a new full verification (and thus a new line) at
 *     the latest after one hour of continuous use, sooner after an idle gap
 *     of more than 5 minutes.
 *  2) A summary entry in the native Joomla "Users → User Actions Log"
 *     (com_actionlogs), at most once per ACTIONLOG_INTERVAL_SECONDS
 *     (55 minutes) for the same Joomla session.
 *
 * A logging failure never blocks access to Adminer itself.
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

class AuditLogger
{
    private DatabaseInterface $db;

    private static bool $loggerRegistered = false;

    /**
     * How often a summary entry may be written to the native Joomla
     * Action Log for the same Joomla session (about once per hour of use,
     * instead of once for the whole - possibly days-long - Joomla session).
     *
     * logAccess() only runs on a FULL verification (not on the fast path),
     * and SessionToken forces one at least every MAX_AGE_SECONDS (3600) of
     * continuous use. The interval is 5 minutes shorter than that on purpose:
     * the forced re-verification then always lands past the throttle, so a
     * long session gets one entry per hour instead of every second hour.
     */
    private const ACTIONLOG_INTERVAL_SECONDS = 3300; // 55 minutes

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
    }

    /**
     * Registers the shared text_file logger for the whole plugin (access
     * audit, IP denial, framework-auth fallback warnings from the
     * Authenticator — see its catch block). Called from anywhere in the
     * plugin where something has to be written to
     * logs/fgadminer_access.php — Log::addLogger() runs at most once per
     * request so that no entry is written twice (with several addLogger()
     * calls for the same file Joomla would otherwise deliver a single
     * Log::add() to several registered loggers).
     */
    public static function registerLogger(): void
    {
        if (self::$loggerRegistered) {
            return;
        }

        try {
            \Joomla\CMS\Log\Log::addLogger(
                ['text_file' => 'fgadminer_access.php'],
                \Joomla\CMS\Log\Log::ALL,
                ['fgadminer']
            );
            self::$loggerRegistered = true;
        } catch (\Throwable $e) {
            // A logger registration failure must not block access to Adminer.
        }
    }

    /**
     * @param int         $userId            ID of the logged-in Super User
     * @param bool        $usedFrameworkAuth Whether the AdministratorApplication was available
     * @param object|null $app               The AdministratorApplication, if available
     * @param string|null $knownUsername     The username, if authentication has already
     *                                        determined it (the framework branch has it
     *                                        from the Joomla User object) — in that case
     *                                        no further SQL query is run. Adminer is an
     *                                        app where one session means dozens of
     *                                        requests (opening a table, select, edit,
     *                                        save, structure...) and EVERY one goes
     *                                        through loader.php, so removing one SQL
     *                                        query per request is not entirely
     *                                        negligible, though not critical either.
     * @param string|null $clientIp          The "effective" client IP from
     *                                        PluginSettings::getClientIp() (takes a
     *                                        possible reverse proxy into account). Null =
     *                                        fall back to the direct $_SERVER['REMOTE_ADDR'].
     */
    public function logAccess(
        int $userId,
        bool $usedFrameworkAuth,
        $app = null,
        ?string $knownUsername = null,
        ?string $clientIp = null
    ): void {
        $this->writeFileLog($userId, $knownUsername, $clientIp);

        if ($usedFrameworkAuth && $app !== null) {
            $this->writeActionLogThrottled($userId, $app);
        }
    }

    private function writeFileLog(int $userId, ?string $knownUsername = null, ?string $clientIp = null): void
    {
        try {
            $username  = $knownUsername ?? $this->lookupUsername($userId);
            $ip        = $clientIp ?? ($_SERVER['REMOTE_ADDR'] ?? '(unknown)');
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '(unknown)';

            self::registerLogger();
            \Joomla\CMS\Log\Log::add(
                sprintf(
                    'user_id=%d username=%s ip=%s user_agent="%s"',
                    $userId,
                    $username ?? '(unknown)',
                    $ip,
                    $userAgent
                ),
                \Joomla\CMS\Log\Log::INFO,
                'fgadminer'
            );
        } catch (\Throwable $e) {
            // A logging failure must not block access to Adminer.
        }
    }

    /**
     * @param object $app AdministratorApplication
     */
    private function writeActionLogThrottled(int $userId, $app): void
    {
        try {
            // The Joomla session (the same one the Authenticator already
            // bootstrapped via the container alias to
            // session.web.administrator), not a separate raw PHP
            // session_start(). This avoids creating a second, independent
            // session layer that might not be identical to the one used by
            // the rest of the Joomla admin request.
            $session = $app->getSession();

            // A timestamp instead of a plain bool flag — with long-lived
            // Joomla sessions (days/weeks) a single flag would mean one
            // entry in the native Action Log for that whole time. The
            // timestamp lets us log again after ACTIONLOG_INTERVAL_SECONDS.
            $lastLoggedAt = (int) $session->get('fgadminer.actionlog_logged_at', 0);

            if ($lastLoggedAt > 0 && (time() - $lastLoggedAt) < self::ACTIONLOG_INTERVAL_SECONDS) {
                return;
            }

            $actionlogModel = $app->bootComponent('com_actionlogs')
                ->getMVCFactory()
                ->createModel('Actionlog', 'Administrator');

            $actionlogModel->addLog(
                [['special' => '']],
                'PLG_SYSTEM_FGADMINER_ACTIONLOG_OPENED',
                'plg_system_fgadminer',
                $userId
            );

            $session->set('fgadminer.actionlog_logged_at', time());
        } catch (\Throwable $e) {
            // A logging failure must not block access to Adminer.
        }
    }

    /**
     * Records an access attempt denied by the IP allowlist — execution
     * ends before the Joomla identity is even determined, so no user_id is
     * available here.
     *
     * @param string $clientIp The "effective" client IP from
     *                         PluginSettings::getClientIp() (takes a
     *                         possible reverse proxy into account) — THE
     *                         SAME value the allowlist was actually
     *                         evaluated against.
     */
    public function logIpDenied(string $clientIp): void
    {
        try {
            self::registerLogger();
            \Joomla\CMS\Log\Log::add(
                sprintf('ip_denied ip=%s user_agent="%s"', $clientIp, $_SERVER['HTTP_USER_AGENT'] ?? '(unknown)'),
                \Joomla\CMS\Log\Log::WARNING,
                'fgadminer'
            );
        } catch (\Throwable $e) {
            // A logging failure must not block the handling of the request.
        }
    }

    /**
     * Records an access attempt while the plugin is disabled in
     * #__extensions (Extensions Manager) — execution ends before the
     * Joomla identity is even determined, so no user_id is available here.
     * An unusual state worth attention: someone is trying to reach Adminer
     * even though the administrator deliberately turned it off.
     *
     * @param string|null $clientIp The "effective" client IP from
     *                              PluginSettings::getClientIp(). Null =
     *                              fall back to the direct $_SERVER['REMOTE_ADDR'].
     */
    public function logPluginDisabled(?string $clientIp = null): void
    {
        try {
            self::registerLogger();
            \Joomla\CMS\Log\Log::add(
                sprintf(
                    'plugin_disabled ip=%s user_agent="%s"',
                    $clientIp ?? ($_SERVER['REMOTE_ADDR'] ?? '(unknown)'),
                    $_SERVER['HTTP_USER_AGENT'] ?? '(unknown)'
                ),
                \Joomla\CMS\Log\Log::WARNING,
                'fgadminer'
            );
        } catch (\Throwable $e) {
            // A logging failure must not block the handling of the request.
        }
    }

    /**
     * Records a denial of access based on the Joomla identity — either the
     * visitor is not logged in at all (reason=not_logged_in), or is logged
     * in but is not a Super User (reason=not_superuser), or the account is
     * blocked in Joomla (reason=user_blocked). In ALL cases the
     * browser is DELIBERATELY sent an identical response ("Access
     * denied."), so that an attacker with a stolen/guessed session has no
     * way to tell from the response whether they hit a valid (but
     * insufficiently privileged) session or a completely invalid one — a
     * different text would be a direct privilege oracle. The distinction
     * of the reason belongs only in this internal audit log, never in the
     * response to the browser.
     *
     * @param string      $reason   'not_logged_in', 'not_superuser' or 'user_blocked'
     * @param string|null $clientIp The "effective" client IP from
     *                              PluginSettings::getClientIp(). Null =
     *                              fall back to the direct $_SERVER['REMOTE_ADDR'].
     * @param int|null    $userId   The user ID, if known (only with
     *                              reason=not_superuser — with not_logged_in
     *                              no ID is available).
     */
    public function logAuthDenied(string $reason, ?string $clientIp = null, ?int $userId = null): void
    {
        try {
            self::registerLogger();
            \Joomla\CMS\Log\Log::add(
                sprintf(
                    'auth_denied reason=%s%s ip=%s user_agent="%s"',
                    $reason,
                    $userId !== null ? " user_id={$userId}" : '',
                    $clientIp ?? ($_SERVER['REMOTE_ADDR'] ?? '(unknown)'),
                    $_SERVER['HTTP_USER_AGENT'] ?? '(unknown)'
                ),
                \Joomla\CMS\Log\Log::WARNING,
                'fgadminer'
            );
        } catch (\Throwable $e) {
            // A logging failure must not block the handling of the request.
        }
    }

    private function lookupUsername(int $userId): ?string
    {
        try {
            $db = $this->db;
            $query = $db->getQuery(true)
                ->select($db->quoteName('username'))
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = ' . $userId);

            return $db->setQuery($query, 0, 1)->loadResult();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
