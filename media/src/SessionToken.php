<?php

/**
 * @license GNU/GPLv3
 *
 * A short-lived, signed token that allows the following requests in the
 * same browser session to skip re-bootstrapping the whole
 * AdministratorApplication (Authenticator::tryFrameworkAuth() —
 * $app->initialise()).
 *
 * Stored in its OWN, independent cookie — NOT in $_SESSION. The reason
 * (found live, version 2.9.6): Adminer itself calls ini_set() internally
 * on session-related settings before it starts its own session (it
 * expects that no session is active at that moment). If WE called
 * session_start() earlier (to read the token from $_SESSION), Adminer's
 * later ini_set() would fail with "Session ini settings cannot be changed
 * when a session is active" — which is exactly what happened. A separate
 * cookie avoids this completely, since it does not touch the PHP session
 * mechanism at all.
 *
 * SINCE VERSION 2.10.2 — the token also carries the Joomla session_id
 * (not just the user_id), and the "fast" path verifies that THIS
 * PARTICULAR Joomla session still exists and is valid (a single indexed
 * query over #__session — see Authenticator::isJoomlaSessionStillValid()).
 * The previous version (up to 2.10.1) bound the token only to the user_id
 * and never checked whether the person was still actually logged in to
 * Joomla — logging out of Joomla might therefore not have stopped access
 * to Adminer for as long as the token was valid. The fresh ACL check
 * (below) did NOT address this — core.admin stays assigned to the user
 * even after logout; only the state of their SESSION changes, not the
 * ACL.
 *
 * IMPORTANT — what the token really does and what it does not:
 * The token carries the IDENTITY (user_id) and the BINDING to a specific
 * Joomla session (session_id), both confirmed by a previous full
 * verification, signed with HMAC-SHA256 (the Joomla $config->secret)
 * against forgery. The Super User status (core.admin ACL) is verified
 * AGAIN even on the "fast" path, on EVERY single request, directly via
 * the cheap \Joomla\CMS\Access\Access::check() (it needs only the DB,
 * not a bootstrapped Application — see
 * Authenticator::resolveSuperUserViaAcl()). The token therefore does NOT
 * delay the detection of a revoked Super User right by even a second —
 * it shows up at the very next request, on both paths alike. Logging out
 * of Joomla (or expiry of the Joomla session) now also shows up at the
 * next request (the session_id check).
 *
 * What is really skipped on the "fast" path is only $app->initialise()
 * itself (language, router, running the other system plugins, including
 * security ones that may reject the request or overwrite headers —
 * exactly the class of problems described in the README under HTProtect).
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

class SessionToken
{
    private const COOKIE_NAME  = 'fgadminer_token';
    private const TTL_SECONDS  = 300; // 5 minutes, sliding window (renewed on every valid use)

    /**
     * Absolute upper bound for the whole chain of renewals, counted from the
     * moment of the last FULL verification (startedAt). Without it the
     * sliding window could be renewed forever by continuous use, and the
     * heavy path — which is where the access audit is written
     * (AuditLogger::logAccess()) — might never run again. After this age the
     * request goes through the full verification once more. Deliberately a
     * little longer than AuditLogger::ACTIONLOG_INTERVAL_SECONDS, so that
     * every such re-verification of a long session is also past the Action
     * Log throttle.
     */
    private const MAX_AGE_SECONDS = 3600;
    private const HMAC_CONTEXT = 'fgadminer-authtoken';

    /**
     * Issues/renews the token for the given user and their Joomla session
     * (sliding window — call it also after a successful validation on the
     * "fast" path, not just after the heavy verification).
     */
    public static function issue(int $userId, string $sessionId, string $secret, ?int $startedAt = null): void
    {
        $issuedAt  = time();
        $startedAt = $startedAt ?? $issuedAt; // null = this is a fresh full verification
        $hmac      = self::computeHmac($userId, $issuedAt, $sessionId, $startedAt, $secret);
        $value     = $userId . '|' . $issuedAt . '|' . $sessionId . '|' . $startedAt . '|' . $hmac;

        self::setTokenCookie($value, $issuedAt + self::TTL_SECONDS);
    }

    /**
     * @return array{userId: int, sessionId: string, startedAt: int}|null Null if the token
     *         is missing, expired, or corrupted/mismatching.
     */
    public static function validate(string $secret): ?array
    {
        $raw = $_COOKIE[self::COOKIE_NAME] ?? null;

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $parts = explode('|', $raw, 5);

        if (count($parts) !== 5) {
            return null;
        }

        [$userIdRaw, $issuedAtRaw, $sessionId, $startedAtRaw, $hmac] = $parts;

        if (
            !ctype_digit($userIdRaw) || !ctype_digit($issuedAtRaw)
            || !ctype_digit($startedAtRaw) || $sessionId === ''
        ) {
            return null;
        }

        $userId    = (int) $userIdRaw;
        $issuedAt  = (int) $issuedAtRaw;
        $startedAt = (int) $startedAtRaw;
        $now       = time();

        if (
            $userId <= 0
            || ($now - $issuedAt) > self::TTL_SECONDS
            || ($now - $startedAt) > self::MAX_AGE_SECONDS
            || $startedAt > $issuedAt
        ) {
            return null;
        }

        $expected = self::computeHmac($userId, $issuedAt, $sessionId, $startedAt, $secret);

        if (!hash_equals($expected, $hmac)) {
            return null;
        }

        return ['userId' => $userId, 'sessionId' => $sessionId, 'startedAt' => $startedAt];
    }

    public static function clear(): void
    {
        self::setTokenCookie('', time() - 3600);
        unset($_COOKIE[self::COOKIE_NAME]);
    }

    private static function computeHmac(
        int $userId,
        int $issuedAt,
        string $sessionId,
        int $startedAt,
        string $secret
    ): string {
        return hash_hmac(
            'sha256',
            $userId . '|' . $issuedAt . '|' . $sessionId . '|' . $startedAt,
            $secret . '|' . self::HMAC_CONTEXT
        );
    }

    private static function setTokenCookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }

        // X-Forwarded-Proto is deliberately NOT tied to the trusted-proxies
        // setting here. It only decides the "Secure" flag of the requester's
        // OWN cookie: a forged header can at worst make the cookie Secure on
        // a plain-HTTP request, in which case the browser never sends it
        // back and the fast path simply is not used — it cannot weaken
        // anything. Requiring a trusted proxy would instead drop the flag
        // for every site behind a TLS-terminating proxy that has not
        // configured the proxy settings.
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

        setcookie(self::COOKIE_NAME, $value, [
            'expires'  => $expires,
            // Narrowed to this plugin's folder — the cookie is needed
            // exclusively by loader.php, so there is no need to send it
            // with every request to the rest of the site (frontend, the
            // whole admin). Computed from $_SERVER['SCRIPT_NAME'] (the
            // real path of the running script), not via Joomla's Uri:: —
            // it works regardless of whether the Joomla framework is
            // bootstrapped at that moment.
            'path'     => dirname($_SERVER['SCRIPT_NAME'] ?? '/'),
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }
}
