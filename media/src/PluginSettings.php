<?php

/**
 * @license GNU/GPLv3
 *
 * Loads the configurable plugin parameters (IP allowlist with reverse
 * proxy support, query timeout) directly from #__extensions.params —
 * loader.php runs as a standalone script and has no access to
 * $this->params the way a regular Joomla plugin does, so they are read
 * here the same way they are stored (Joomla Extensions Manager → plugin →
 * Options).
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

class PluginSettings
{
    private const KNOWN_IP_HEADERS = [
        'X-Forwarded-For'  => 'HTTP_X_FORWARDED_FOR',
        'CF-Connecting-IP' => 'HTTP_CF_CONNECTING_IP',
        'X-Real-IP'        => 'HTTP_X_REAL_IP',
        'True-Client-IP'   => 'HTTP_TRUE_CLIENT_IP',
    ];

    private DatabaseInterface $db;
    /** @var array<string, mixed>|null */
    private ?array $params  = null;
    private ?bool $enabled  = null;
    private ?string $resolvedClientIp = null;

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
    }

    /**
     * Whether the plugin is enabled in #__extensions.enabled. loader.php
     * runs as a standalone HTTP endpoint outside the Joomla plugin
     * dispatch system — disabling the plugin in the Extensions Manager
     * does NOT stop loader.php by itself (no Joomla mechanism enforces it
     * automatically, since this file is never invoked through
     * PluginHelper::importPlugin). Without this explicit check, "disabling
     * the plugin" during incident response would give the administrator a
     * false sense of security.
     *
     * Fail-closed: if the row is not found or the query fails, we return
     * false (not allowed) — the same philosophy as the ACL check in the
     * Authenticator, never fail-open.
     */
    public function isPluginEnabled(): bool
    {
        $this->loadParams();

        return $this->enabled ?? false;
    }

    /**
     * IP allowlist: an empty setting = no restriction (preserves the
     * original behaviour until someone explicitly turns it on).
     *
     * The comparison is made against the "effective" client IP from
     * getClientIp() — that is, behind a configured, trusted reverse proxy
     * against the visitor's real IP, not against the proxy server's IP
     * (see getClientIp() below).
     */
    public function isIpAllowed(): bool
    {
        $allowlist = $this->parseAllowlist((string) $this->getParam('ip_allowlist', ''));

        if (empty($allowlist)) {
            return true;
        }

        $clientIp = $this->getClientIp();

        foreach ($allowlist as $entry) {
            if (IpMatcher::matches($clientIp, $entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The "effective" client IP address — taking a possible reverse proxy
     * (Cloudflare, nginx, load balancer, Varnish...) into account. Without
     * this, REMOTE_ADDR is the PROXY's IP address, not the visitor's — the
     * IP allowlist would then either let everyone in (if the proxy IP is
     * on the list) or block absolutely everyone, including the site owner.
     *
     * SAFE DEFAULT: without a configured client_ip_header, REMOTE_ADDR is
     * always used directly. The header (X-Forwarded-For and similar) is
     * taken into account ONLY when a trusted_proxies list is also set AND
     * REMOTE_ADDR (that is, whoever actually connected directly) is in it
     * — otherwise the header is trivially spoofable by anyone who can send
     * an HTTP request straight to the server, and trusting it
     * unconditionally would bypass the IP allowlist completely.
     *
     * The result is cached per instance (the same value is used throughout
     * the plugin, both for the allowlist check and in the audit logs).
     */
    public function getClientIp(): string
    {
        if ($this->resolvedClientIp !== null) {
            return $this->resolvedClientIp;
        }

        $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';

        $headerName = trim((string) $this->getParam('client_ip_header', ''));
        if ($headerName === '' || !isset(self::KNOWN_IP_HEADERS[$headerName])) {
            return $this->resolvedClientIp = $remoteAddr;
        }

        $trustedProxies = $this->parseAllowlist((string) $this->getParam('trusted_proxies', ''));
        if (empty($trustedProxies)) {
            // The header is configured, but no trusted proxy is set —
            // from a security standpoint that makes no sense, stick to
            // REMOTE_ADDR instead of blindly trusting the header.
            return $this->resolvedClientIp = $remoteAddr;
        }

        $isFromTrustedProxy = false;
        foreach ($trustedProxies as $proxyEntry) {
            if (IpMatcher::matches($remoteAddr, $proxyEntry)) {
                $isFromTrustedProxy = true;
                break;
            }
        }

        if (!$isFromTrustedProxy) {
            return $this->resolvedClientIp = $remoteAddr;
        }

        $serverKey   = self::KNOWN_IP_HEADERS[$headerName];
        $headerValue = trim((string) ($_SERVER[$serverKey] ?? ''));

        if ($headerValue === '') {
            return $this->resolvedClientIp = $remoteAddr;
        }

        // X-Forwarded-For is a chain "client-supplied..., real-client,
        // proxy1": walk it from the right and take the first address that
        // is not one of our trusted proxies (see ClientIpResolver).
        return $this->resolvedClientIp = ClientIpResolver::resolve($remoteAddr, $headerValue, $trustedProxies);
    }

    /**
     * SQL query timeout in whole seconds, 1–600 (the range of the settings
     * field, enforced here as well). Only a plain string of digits counts:
     * an empty, zero, decimal ("1.9"), signed, exponent ("1e3") or otherwise
     * non-numeric setting leaves Adminer's own default (queryTimeout()
     * returns 2) untouched; a value above 600 is capped at 600.
     */
    public function getQueryTimeoutSeconds(): ?int
    {
        $raw = trim((string) $this->getParam('query_timeout', ''));

        if ($raw === '' || !ctype_digit($raw)) {
            return null;
        }

        $value = (int) $raw;

        return $value >= 1 ? min($value, 600) : null;
    }

    /**
     * @return list<string>
     */
    private function parseAllowlist(string $raw): array
    {
        $lines = preg_split('/[\r\n]+/', $raw) ?: [];
        $entries = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $entries[] = $line;
        }

        return $entries;
    }


    /**
     * @param mixed $default
     * @return mixed
     */
    private function getParam(string $key, $default = null)
    {
        $params = $this->loadParams();

        return array_key_exists($key, $params) ? $params[$key] : $default;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadParams(): array
    {
        if ($this->params !== null) {
            return $this->params;
        }

        try {
            $db = $this->db;
            $query = $db->getQuery(true)
                ->select([$db->quoteName('params'), $db->quoteName('enabled')])
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('fgadminer'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'));

            $row = $db->setQuery($query, 0, 1)->loadAssoc();

            if ($row) {
                $decoded = !empty($row['params']) ? json_decode($row['params'], true) : null;

                $this->params  = is_array($decoded) ? $decoded : [];
                $this->enabled = ((int) $row['enabled']) === 1;
            } else {
                // The plugin row was not found at all — an anomaly, fail-closed.
                $this->params  = [];
                $this->enabled = false;
            }
        } catch (\Throwable $e) {
            // A failed DB query = fail-closed, never fail-open.
            $this->params  = [];
            $this->enabled = false;
        }

        return $this->params;
    }
}
