<?php

/**
 * @license GNU/GPLv3
 *
 * Maps the Joomla $config->dbtype to Adminer's internal driver key, and
 * normalizes $config->host into a format that Adminer's server parser
 * (parse_server() since 6.3.x, host_port() before) can parse correctly.
 *
 * IMPORTANT regarding the ORDER OF EXECUTION — verified directly in the
 * source of media/adminer.php: Adminer decides on the DRIVER constant very
 * early during its own run (step by step, top to bottom in the file, it
 * checks isset($_GET['pgsql']), isset($_GET['sqlite']),
 * isset($_GET['mssql']), isset($_GET['oracle']) — MySQL/MariaDB is the
 * fallback at the end if nothing else matches). This MUST happen before
 * Adminer even starts running — that is why $_GET[driverKey] MUST be set
 * in loader.php BEFORE `include_once adminer.php`, never later inside the
 * AdminerJoomla constructor (which is called through adminer_object() from
 * inside adminer.php, that is, only AFTER the driver-detection code has
 * long finished — at that point it is too late to influence the DRIVER
 * constant).
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

class AdminerDriverResolver
{
    private const DBTYPE_TO_ADMINER_DRIVER = [
        'mysqli'     => 'server',
        'pdomysql'   => 'server',
        'mysql'      => 'server',      // legacy Joomla dbtype (before J4)
        'pgsql'      => 'pgsql',
        'postgresql' => 'pgsql',
        'sqlsrv'     => 'mssql',
        'mssql'      => 'mssql',
    ];

    /**
     * Every $_GET key by which Adminer 6.x selects its database driver
     * (verified in media/adminer.php: isset($_GET["pgsql"|"sqlite"|"mssql"|
     * "oracle"]) in turn, "server" = MySQL/MariaDB as the fallback).
     */
    private const DRIVER_SELECTOR_KEYS = ['server', 'pgsql', 'sqlite', 'mssql', 'oracle'];

    /**
     * Makes the Joomla configuration the ONLY thing that selects Adminer's
     * driver: removes every driver selector from the request ($_GET), then
     * sets the one derived from $config->dbtype. Without this, a request
     * such as loader.php?pgsql= would make Adminer pick another driver
     * than the one Joomla uses (and fall off the SSO session, showing its
     * generic login form).
     *
     * @param array<string, mixed> $get Usually $_GET (modified in place).
     */
    public static function applyDriverSelector(array &$get, string $driverKey, string $host): void
    {
        foreach (self::DRIVER_SELECTOR_KEYS as $key) {
            unset($get[$key]);
        }

        $get[$driverKey] = $host;
    }

    /**
     * @return string|null Adminer driver key, or null if $dbType has no
     *                      verified Adminer equivalent.
     */
    public static function resolveDriverKey(string $dbType): ?string
    {
        return self::DBTYPE_TO_ADMINER_DRIVER[strtolower($dbType)] ?? null;
    }

    /**
     * Normalizes the host string into a format that Adminer's server parser
     * accepts. Adminer 6.3.x replaced host_port() with parse_server(); for
     * the MySQL/MariaDB, PostgreSQL and MSSQL drivers (serverSocket = true,
     * serverPath = false) it now accepts only these forms:
     *
     *   "host", "host:port", ":port", ":/path/to/socket"
     *
     * Everything else (including "host:/path/to/socket") is rejected as
     * "Invalid server". Joomla's configuration.php, however, commonly
     * contains exactly "localhost:/var/run/mysqld/mysqld.sock" (shared
     * hosting), so it is converted to the canonical form here:
     *
     *   - a bare socket path "/var/run/mysqld/mysqld.sock" → ":/var/run/..."
     *   - "host:/path/to/socket"                           → ":/path/to/socket"
     *     (the hostname is ignored for a socket connection, so nothing is lost)
     *   - the mysqli persistent-connection prefix "p:localhost" → "localhost"
     *     (Adminer does not use persistent connections)
     *
     * Common formats ("localhost", "localhost:3306", "127.0.0.1",
     * IPv6 "[::1]:3306") stay unchanged.
     */
    public static function normalizeHost(string $host): string
    {
        $host = trim($host);

        // mysqli persistent prefix "p:" (but not "p:3306" = hostname "p" + port).
        if (preg_match('~^p:(?!\d)~i', $host)) {
            $host = substr($host, 2);
        }

        // A bare socket path (also one with a colon in its name, unless a port follows).
        if ($host !== '' && $host[0] === '/' && !preg_match('~:\d+$~', $host)) {
            return ':' . $host;
        }

        // "host:/path/to/socket" → ":/path/to/socket".
        if (preg_match('~^[^/:\[\]]*:(/.*)$~', $host, $m)) {
            return ':' . $m[1];
        }

        return $host;
    }
}
