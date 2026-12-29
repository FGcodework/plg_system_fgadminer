<?php

/**
 * Joomla integration for Adminer 5.x/6.x.
 *
 * Adminer lives entirely in the "Adminer" namespace — the base class is
 * \Adminer\Adminer, which is why extends uses the fully qualified name.
 *
 * Supports MySQL/MariaDB, PostgreSQL and MS SQL Server — the driver key
 * and host are determined in loader.php via AdminerDriverResolver and
 * passed here through the constructor (not hard-coded "server"/MySQL as
 * in the original mediahof version, which only considered MySQL).
 *
 * It is loaded only inside adminer_object() — when \Adminer\Adminer exists.
 */

defined('_JEXEC') or die;

class AdminerJoomla extends \Adminer\Adminer
{
    private object $cfg;
    private ?int $queryTimeoutSeconds;
    private string $driverKey;
    private string $normalizedHost;

    /**
     * @param int|null   $queryTimeoutSeconds Optional SQL query timeout
     *                                        from the plugin settings. Null =
     *                                        keep Adminer's own default
     *                                        (queryTimeout() returns 2).
     * @param string     $driverKey           Adminer's internal driver key
     *                                        (e.g. "server" for MySQL/MariaDB,
     *                                        "pgsql", "mssql") — determined
     *                                        in loader.php via
     *                                        AdminerDriverResolver, BEFORE
     *                                        include_once adminer.php
     *                                        (critical ordering, see the
     *                                        comment there).
     * @param string     $normalizedHost      $config->host normalized for
     *                                        Adminer's parse_server() (6.3.x;
     *                                        formerly host_port()) syntax
     *                                        (handles a bare unix socket
     *                                        path without a "host:" prefix).
     */
    public function __construct(
        ?int $queryTimeoutSeconds = null,
        string $driverKey = 'server',
        string $normalizedHost = ''
    ) {
        global $config;
        $this->cfg = $config;
        $this->queryTimeoutSeconds = $queryTimeoutSeconds;
        $this->driverKey = $driverKey;
        $this->normalizedHost = $normalizedHost !== '' ? $normalizedHost : (string) $config->host;

        // NOT the real password. Verified directly in the source of
        // Adminer 6.0.0 and again in 6.3.4 (end-to-end against a real
        // MariaDB and PostgreSQL): the actual DB connect() calls adminer()->credentials()
        // (our method below, which reads the password directly from
        // JConfig) — in this branch $_SESSION['pwds'] is consumed solely
        // through is_string(get_password()) as an "is this session logged
        // in?" flag (e.g. a gate before showing the login form), never as
        // the real password used for the connection.
        // With session_handler=database the real password in $_SESSION
        // would be written in plaintext directly into #__session.data (that
        // is, into the database itself), and with the filesystem handler
        // into a session file on disk — needless exposure without any
        // functional benefit, since login()/credentials() below never read
        // this string back anyway.
        //
        // The key "server"/"pgsql"/"mssql" has to match the actual driver
        // (see $this->driverKey above) — Adminer stores these session/GET
        // values per driver, so writing under the wrong key would simply
        // never be found.
        $_SESSION['pwds'][$this->driverKey][$this->normalizedHost][$this->cfg->user] = 'joomla-sso';
        $_SESSION['db'][$this->driverKey][$this->normalizedHost][$this->cfg->user][$this->cfg->db] = true;

        // $_GET[$this->driverKey] was already set earlier in loader.php
        // (before include_once adminer.php — critical for the correct
        // choice of the DRIVER constant, see the comment there). Here we
        // only add the username/db.
        $_GET['username'] = $this->cfg->user;
        $_GET['db']       = $this->cfg->db;
    }

    /**
     * Uses Adminer's own \Adminer\ME constant (the canonical "self URL" —
     * a relative URI without the query string, completed with session/ext
     * parameters according to Adminer's own logic) instead of
     * $_SERVER['PHP_SELF'] directly. Verified directly in the source: the
     * constant is defined early during Adminer's bootstrap (together with
     * SERVER/DB), long before this method is ever called.
     */
    public function name()
    {
        return '<a href="' . htmlspecialchars(\Adminer\ME) . '" id="h1">Adminer</a>';
    }

    public function credentials()
    {
        return [$this->normalizedHost, $this->cfg->user, $this->cfg->password];
    }

    public function database()
    {
        return $this->cfg->db;
    }

    /**
     * Disabled entirely. Verified directly in the source: Adminer's
     * "remember me" path (the encrypted password in the adminer_permanent
     * cookie) is only triggered when the login form is submitted with the
     * "permanent" checkbox ticked — in this SSO flow the login form is
     * never submitted (the login is always skipped directly in the
     * constructor above), so this branch is unreachable in practice.
     * Nevertheless, it is the only place in the whole of Adminer where the
     * real password could end up in a cookie visible to the browser —
     * returning false closes this path completely instead of relying on it
     * staying unreachable.
     */
    public function permanentLogin($i = false)
    {
        return false;
    }

    public function login($login, $password)
    {
        return true;
    }

    /**
     * SQL query timeout in seconds — configurable through the plugin
     * settings ("Query timeout (seconds)"). If not set, Adminer's own
     * default (2 seconds) is kept.
     */
    public function queryTimeout()
    {
        return $this->queryTimeoutSeconds ?? parent::queryTimeout();
    }

    /**
     * Adminer sends a default CSP with frame-src https://www.adminer.org.
     * We extend it with frame-ancestors 'self' — modern browsers prefer
     * this directive over X-Frame-Options (which Adminer sends as "deny"
     * in page_headers()), so there is no need to remove or overwrite it.
     * See also PlgSystemFgadminer::onAfterRender().
     */
    public function csp(array $csp)
    {
        foreach ($csp as &$policy) {
            $policy['frame-ancestors'] = "'self'";
        }
        unset($policy);
        return $csp;
    }

    public function head($Mb = null)
    {
        $r = parent::head($Mb);
        echo '<style>p.logout{display:none;}#h1{pointer-events:none;}</style>';
        return $r;
    }

    /**
     * The return value of this method is ignored by Adminer's core —
     * verified directly in the source: `adminer()->headers();` is called
     * as a standalone statement and the result is never used or checked
     * (a dead contract). `return false;` therefore has no functional
     * effect here; kept for the sake of the method signature.
     *
     * `X-XSS-Protection: 0` is NOT sent — Adminer's own page_headers()
     * already sends it itself, unconditionally, before this method is even
     * called (verified directly in the source); a duplicate call would be
     * a dead repetition of the same header.
     */
    public function headers()
    {
        return false;
    }
}
