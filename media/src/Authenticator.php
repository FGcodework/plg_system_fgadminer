<?php

/**
 * @license GNU/GPLv3
 *
 * Verifies whether the current visitor is a logged-in Joomla Super User.
 * It first tries the "fast" path (a short-lived token from a previous
 * verification in this session — SessionToken); if that does not match,
 * it tries the Joomla Framework Session/User API (works with any
 * session_handler); if that fails, it falls back to a direct DB query
 * over #__session and a manual reimplementation of Joomla's core.admin
 * ACL evaluation.
 *
 * Regarding the DB fallback branch — binding to the User-Agent against
 * the value stored in the Joomla session is deliberately NOT implemented:
 * the #__session.data column is an opaque serialized blob in the internal
 * format of the Joomla Session handler, not a simple array; parsing it
 * safely would require knowing the exact internal format of the given
 * Joomla version (the same risk as with the cookie name above — it could
 * silently drift away from reality and unexpectedly reject legitimate
 * admins). Instead, the User-Agent is already recorded in the audit log
 * (AuditLogger) on every access — for after-the-fact review, not as a
 * hard access condition.
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

class Authenticator
{
    private DatabaseInterface $db;
    private object $config;

    private ?int $userId            = null;
    private bool $isSuperUser       = false;
    private bool $usedFrameworkAuth = false;
    private bool $usedFastPath      = false;
    private ?string $languageTag    = null;
    private ?string $username       = null;
    private bool $blocked           = false;

    /** @var \Joomla\CMS\Application\AdministratorApplication|null */
    private $app = null;

    /**
     * @param DatabaseInterface $db
     * @param object            $config JConfig instance (configuration.php) —
     *                                  needed in the DB fallback branch to find
     *                                  out the Joomla "Session Lifetime" for the
     *                                  expiry check (see fallbackDbAuth()).
     */
    public function __construct(DatabaseInterface $db, object $config)
    {
        $this->db     = $db;
        $this->config = $config;
    }

    /**
     * Tries the "fast" path first (a short-lived token from a previous
     * heavy verification in this session — see SessionToken). The token
     * carries the identity AND the binding to a specific Joomla session
     * (session_id) — on the fast path it is verified that this Joomla
     * session still really exists and is valid (a single indexed query),
     * and the Super User status is verified AGAIN, fresh, via the cheap
     * Access::check() — no delay in detecting revoked rights or a logout
     * from Joomla. Only the $app->initialise() bootstrapping itself is
     * skipped.
     *
     * If the fast path does not match (a missing/expired token, an expired
     * Joomla session, or the user is no longer a Super User), it falls
     * back to the full verification as before.
     */
    public function authenticate(): void
    {
        $this->runAuthentication();
        $this->enforceActiveAccount();
    }

    /**
     * Fresh check of #__users.block for the identity every path (fast path,
     * framework, DB fallback) ended up with. Blocking a user in Joomla does
     * not necessarily end the user's existing sessions, and a session or
     * token only proves who the user was, not that the account is still
     * enabled — so a blocked Super User is refused immediately. One query on
     * the primary key per request. Fail-closed: if the query fails, access
     * is denied.
     */
    private function enforceActiveAccount(): void
    {
        if ($this->userId === null || !$this->isSuperUser) {
            return;
        }

        if ($this->isUserActive($this->userId)) {
            return;
        }

        $this->isSuperUser = false;
        $this->blocked     = true;

        try {
            SessionToken::clear();
        } catch (\Throwable $e) {
            // Best effort; the token would not pass the next check anyway.
        }
    }

    private function isUserActive(int $userId): bool
    {
        $db = $this->db;

        try {
            $query = $db->getQuery(true)
                ->select('1')
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = ' . $userId)
                ->where($db->quoteName('block') . ' = 0');

            return (bool) $db->setQuery($query, 0, 1)->loadResult();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** True if the identity was found but the account is blocked in Joomla. */
    public function isBlockedUser(): bool
    {
        return $this->blocked;
    }

    private function runAuthentication(): void
    {
        if ($this->tryFastPath()) {
            return;
        }

        $this->tryFrameworkAuth();

        if ($this->usedFrameworkAuth && $this->app !== null) {
            // The heavy path succeeded — issue a token for the following
            // requests in this same browser session (Adminer is SPA-like,
            // one database browsing session means dozens of requests).
            // Bound to the specific Joomla session_id, not just the user_id.
            try {
                $sessionId = $this->app->getSession()->getId();
                SessionToken::issue($this->userId, $sessionId, (string) $this->config->secret);
            } catch (\Throwable $e) {
                // Issuing the token is only an optimization — a failure
                // here must not affect the already successfully completed
                // authentication.
            }
        }

        if (!$this->usedFrameworkAuth) {
            $this->fallbackDbAuth();
        }
    }

    /**
     * @return bool true if authentication was handled by the fast path
     *              (userId/isSuperUser are set); false = the full path
     *              has to continue.
     */
    private function tryFastPath(): bool
    {
        try {
            $tokenData = SessionToken::validate((string) $this->config->secret);

            if ($tokenData === null) {
                return false;
            }

            $candidateUserId = $tokenData['userId'];
            $sessionId       = $tokenData['sessionId'];

            // Verify that the Joomla session the token was issued from
            // still really exists and is valid — a single query on the
            // primary key, the same principle as the existing DB fallback
            // (fallbackDbAuth() below). Without this check the token would
            // survive a logout from Joomla, since the core.admin ACL does
            // not change on logout, only the session state does.
            if (!$this->isJoomlaSessionStillValid($sessionId, $candidateUserId)) {
                SessionToken::clear();
                return false;
            }

            // The Super User status is verified AGAIN, fresh — the token
            // by itself guarantees nothing about the ACL, only the identity.
            // Access::check() is static and purely DB-driven, the same
            // principle as resolveSuperUserViaAcl().
            if (!(bool) \Joomla\CMS\Access\Access::check($candidateUserId, 'core.admin')) {
                SessionToken::clear();
                return false;
            }

            $this->userId            = $candidateUserId;
            $this->isSuperUser       = true;
            $this->usedFrameworkAuth = false; // $app is not available on this path
            $this->usedFastPath      = true;

            // Sliding window — extend the token's validity (the same
            // session_id) on every successful use, so that active database
            // browsing does not fall onto the heavy path in the middle of
            // the work. The original startedAt is carried over, so the whole
            // chain still ends after SessionToken::MAX_AGE_SECONDS.
            SessionToken::issue($this->userId, $sessionId, (string) $this->config->secret, $tokenData['startedAt']);

            return true;
        } catch (\Throwable $e) {
            // A failure of the fast path must never be fail-open — simply
            // continue with the full path as if the token had not been valid.
            return false;
        }
    }

    /**
     * Verifies that the given Joomla session_id still exists in
     * #__session, belongs to the given user, is an administrator session
     * (client_id=1), is not expired (according to the Joomla "Session
     * Lifetime") and is not a guest — the same criteria as
     * fallbackDbAuth() below, only a query for the SPECIFIC, already known
     * session_id (from the token) instead of scanning all cookies.
     */
    private function isJoomlaSessionStillValid(string $sessionId, int $userId): bool
    {
        $db = $this->db;

        $lifetimeMinutes = isset($this->config->lifetime) ? (int) $this->config->lifetime : 15;
        $lifetimeSeconds = max(60, $lifetimeMinutes * 60);
        $notBefore       = time() - $lifetimeSeconds;

        try {
            $query = $db->getQuery(true)
                ->select('1')
                ->from($db->quoteName('#__session'))
                ->where($db->quoteName('session_id') . ' = ' . $db->quote($sessionId))
                ->where($db->quoteName('userid') . ' = ' . $userId)
                ->where($db->quoteName('guest') . ' = 0')
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('time') . ' >= ' . (int) $notBefore);

            return (bool) $db->setQuery($query, 0, 1)->loadResult();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function isSuperUser(): bool
    {
        return $this->isSuperUser;
    }

    public function usedFrameworkAuth(): bool
    {
        return $this->usedFrameworkAuth;
    }

    /**
     * Whether authentication was handled by the "fast" path (a short-lived
     * token, see SessionToken) — used as a dedup signal for the
     * AuditLogger: the identity was recently (within the sliding window)
     * already fully verified and logged once, there is no need to write
     * the same line again on every single request in the same active
     * browsing session.
     */
    public function usedFastPath(): bool
    {
        return $this->usedFastPath;
    }

    /**
     * The language determined already during authentication (the framework
     * branch can return it directly from the Joomla User object without an
     * additional SQL query). Null means it has to be determined elsewhere
     * (LanguageResolver).
     */
    public function getKnownLanguageTag(): ?string
    {
        return $this->languageTag;
    }

    /**
     * The username determined already during authentication (the framework
     * branch has it directly from the Joomla User object without an
     * additional SQL query). Null means it has to be determined elsewhere
     * (in that case the AuditLogger looks it up through the DB itself —
     * this is only an optimization of the framework branch, not a
     * condition for it to work).
     */
    public function getKnownUsername(): ?string
    {
        return $this->username;
    }

    /**
     * @return \Joomla\CMS\Application\AdministratorApplication|null
     */
    public function getApplication()
    {
        return $this->app;
    }

    // ── Primary path: Joomla Framework Session/User API ─────────────────────
    private function tryFrameworkAuth(): void
    {
        try {
            $container = \Joomla\CMS\Factory::getContainer();

            // Without this alias the container does not know which session
            // implementation to provide, and throws "SessionInterface not
            // registered".
            $container->alias('session.web', 'session.web.administrator')
                ->alias('session', 'session.web.administrator')
                ->alias(\Joomla\CMS\Session\Session::class, 'session.web.administrator')
                ->alias(\Joomla\Session\Session::class, 'session.web.administrator')
                ->alias(\Joomla\Session\SessionInterface::class, 'session.web.administrator');

            $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
            \Joomla\CMS\Factory::$application = $app;

            $app->initialise();

            $identity = $app->getIdentity();

            if ($identity && !$identity->guest && (int) $identity->id > 0) {
                $this->userId = (int) $identity->id;

                // The real Joomla ACL method — no reimplementation.
                $this->isSuperUser = (bool) $identity->authorise('core.admin');

                if (!empty($identity->username)) {
                    $this->username = (string) $identity->username;
                }

                $userLang = $identity->getParam('language');
                if (!empty($userLang)) {
                    $this->languageTag = $userLang;
                }

                $this->app = $app;
                $this->usedFrameworkAuth = true;
            }
        } catch (\Throwable $e) {
            $this->usedFrameworkAuth = false;

            // The framework path failed and we fall back to the DB — that
            // is intentional and functionally fine, but without a record
            // the error would be lost completely, which makes diagnosis
            // harder (e.g. if this path started failing systematically
            // after a Joomla core update). We do not distinguish "expected"
            // (a Joomla API change) from "unexpected" (corrupted data, a
            // programming error) causes — telling them apart exactly would
            // require tying ourselves to specific exception classes, which
            // is brittle and could itself stop working with a future
            // Joomla core change. The entry is always just a WARNING (the
            // fallback works, the app keeps running).
            try {
                \FG\AdminerJ6\AuditLogger::registerLogger();
                \Joomla\CMS\Log\Log::add(
                    sprintf(
                        'framework_auth_fallback exception=%s message="%s"',
                        get_class($e),
                        $e->getMessage()
                    ),
                    \Joomla\CMS\Log\Log::WARNING,
                    'fgadminer'
                );
            } catch (\Throwable $logException) {
                // A logging failure must not affect the fallback itself.
            }
        }
    }

    // ── Fallback: direct DB access (works with session_handler=database) ────
    //
    // NOTE on binding to the cookie name: while originally debugging this
    // branch we tried to derive the real name of the Joomla admin session
    // cookie (e.g. md5($config->secret)) — in this particular Joomla 6
    // installation it did not match anything empirically verified (no
    // formula could be confirmed live). That is why we deliberately scan
    // the values of ALL cookies (not their names) against #__session here
    // — and rely on the DB value itself having to be a valid, unexpired,
    // admin-client, non-guest session, which is the main security barrier
    // of this branch. Hard-coding an unverified assumption about the
    // cookie name could unexpectedly reject legitimate admins (the same
    // kind of regression we recently dealt with in .htaccess) without any
    // certainty that it even matches this Joomla version.
    private function fallbackDbAuth(): void
    {
        $db = $this->db;

        // Joomla "Session Lifetime" (Global Configuration → Users), in minutes.
        // A row in #__session can stay in the table long expired — for hours
        // to days — until only the PROBABILISTIC garbage collector
        // (session.gc_probability) deletes it — so "exists in the DB" does
        // NOT mean "is valid". We have to check the expiry ourselves.
        $lifetimeMinutes = isset($this->config->lifetime) ? (int) $this->config->lifetime : 15;
        $lifetimeSeconds = max(60, $lifetimeMinutes * 60);
        $notBefore       = time() - $lifetimeSeconds;

        try {
            foreach ($_COOKIE as $cookieValue) {
                if (!preg_match('/^[a-z0-9]{26,40}$/i', $cookieValue)) {
                    continue;
                }

                $query = $db->getQuery(true)
                    ->select([$db->quoteName('userid'), $db->quoteName('guest')])
                    ->from($db->quoteName('#__session'))
                    ->where($db->quoteName('session_id') . ' = ' . $db->quote($cookieValue))
                    ->where($db->quoteName('guest') . ' = 0')
                    // Only administrator (backend) sessions, not frontend
                    // ones. A frontend login (typically less well protected —
                    // no enforced 2FA, longer validity, the cookie present
                    // during ordinary browsing of the site) should not by
                    // itself grant access to a database tool.
                    ->where($db->quoteName('client_id') . ' = 1')
                    // Not expired according to the Joomla "Session Lifetime" setting.
                    ->where($db->quoteName('time') . ' >= ' . (int) $notBefore);

                $sessionRow = $db->setQuery($query, 0, 1)->loadAssoc();

                if ($sessionRow && (int) $sessionRow['userid'] > 0 && (int) $sessionRow['guest'] === 0) {
                    $this->userId = (int) $sessionRow['userid'];
                    break;
                }
            }
        } catch (\Throwable $e) {
            // The exception detail (SQL fragment, DB name, driver info...)
            // can reveal internal server information — we never send it to
            // the browser, only to the Joomla log.
            try {
                \FG\AdminerJ6\AuditLogger::registerLogger();
                \Joomla\CMS\Log\Log::add(
                    sprintf('session_check_failed exception=%s message="%s"', get_class($e), $e->getMessage()),
                    \Joomla\CMS\Log\Log::ERROR,
                    'fgadminer'
                );
            } catch (\Throwable $logException) {
                // A logging failure must not affect the response.
            }

            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Session check failed.');
        }

        if ($this->userId === null) {
            return;
        }

        $this->isSuperUser = $this->resolveSuperUserViaAcl($this->userId);
    }

    /**
     * Determines the Super User status. Primarily through the real Joomla
     * method \Joomla\CMS\Access\Access::check() — it is static and purely
     * DB-driven (through Factory::getDbo()/getContainer(), the same
     * principle on which the whole rest of this plugin stands), it needs
     * neither a bootstrapped Application nor a session. It implements the
     * CORRECT Joomla semantics.
     *
     * Our earlier manual reimplementation (up to version 2.8.10) had a real
     * bug: for each group of the user it looked only for the NEAREST
     * explicit core.admin setting by walking up to a single ancestor
     * ("nearest wins"). The real Joomla semantics (Rule::allow()) are
     * different — it takes the WHOLE set of identities (the USER's own
     * group + ALL ancestors, via Access::getGroupsByUser($id, true)) and
     * over this whole set "a false value ALWAYS beats true, a true value
     * does not beat an existing false" applies. The difference is real: a
     * group "Managers" with core.admin=Denied and its subgroup "Managers-DB"
     * with core.admin=Allowed — Joomla denies (a deny anywhere among the
     * ancestors beats a nearer allow), the previous version of this method
     * would have allowed (it stopped at the nearest setting, that is, at
     * the subgroup's allow, and never reached the ancestor's deny).
     */
    private function resolveSuperUserViaAcl(int $userId): bool
    {
        try {
            return (bool) \Joomla\CMS\Access\Access::check($userId, 'core.admin');
        } catch (\Throwable $e) {
            // Access::check() should not fail in this standalone context
            // (it needs only the DB, which we already use anyway) — but if
            // it does, fall back to the manual reimplementation with the
            // CORRECT semantics.
            return $this->resolveSuperUserViaAclManual($userId);
        }
    }

    /**
     * A backup reimplementation for the case that Access::check() fails
     * too. Unlike the original (buggy) version, for EVERY group of the user
     * it collects the WHOLE branch of ancestors into one common set of
     * identities (not just the nearest explicit setting along one path),
     * and only then applies "any deny wins" over this WHOLE set at once —
     * exactly like Joomla's own Rule::allow(). A failure of anything =
     * denial (fail-closed).
     */
    private function resolveSuperUserViaAclManual(int $userId): bool
    {
        $db = $this->db;

        try {
            $groupQuery = $db->getQuery(true)
                ->select($db->quoteName('group_id'))
                ->from($db->quoteName('#__user_usergroup_map'))
                ->where($db->quoteName('user_id') . ' = ' . $userId);
            $userGroupIds = array_map('intval', $db->setQuery($groupQuery)->loadColumn());

            if (empty($userGroupIds)) {
                throw new \RuntimeException('The user has no group assigned.');
            }

            $allGroupsQuery = $db->getQuery(true)
                ->select([$db->quoteName('id'), $db->quoteName('parent_id')])
                ->from($db->quoteName('#__usergroups'));
            $allGroups = $db->setQuery($allGroupsQuery)->loadAssocList();

            $parentOf = [];
            foreach ($allGroups as $g) {
                $parentOf[(int) $g['id']] = (int) $g['parent_id'];
            }

            $rootAssetQuery = $db->getQuery(true)
                ->select($db->quoteName('rules'))
                ->from($db->quoteName('#__assets'))
                ->where($db->quoteName('parent_id') . ' = 0');
            $rootAssetRules = $db->setQuery($rootAssetQuery, 0, 1)->loadResult();

            if (empty($rootAssetRules)) {
                throw new \RuntimeException('The root asset with rules was not found.');
            }

            $rules = json_decode($rootAssetRules, true);
            $coreAdminRules = (is_array($rules) && isset($rules['core.admin']) && is_array($rules['core.admin']))
                ? $rules['core.admin']
                : [];

            // The pure evaluation logic (no DB/IO) is separated into
            // AclEvaluator — directly unit-testable, see tests/.
            return AclEvaluator::isSuperUser($userGroupIds, $parentOf, $coreAdminRules);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
