<?php

/**
 * @license GNU/GPLv3
 *
 * Pure (no DB/IO dependency) logic that picks the real client IP out of a
 * reverse-proxy header such as X-Forwarded-For. Separated from
 * PluginSettings so that it is directly unit-testable.
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

class ClientIpResolver
{
    /**
     * Walks the header value from RIGHT to LEFT and returns the first
     * address that is not one of our own trusted proxies.
     *
     * Why right to left: every proxy APPENDS the address of the peer it
     * received the request from, so the right-hand end of
     * "client-supplied..., real-client, proxy1" is written by our own
     * infrastructure, while everything on the left may have been forged by
     * the original client. Taking the leftmost value (as 3.0.0 and earlier
     * did) lets a client put an allowlisted address first and have it
     * accepted whenever the proxy appends instead of overwriting the header.
     *
     * The caller guarantees that $remoteAddr (the direct TCP peer) is itself
     * a trusted proxy — this method only handles the header chain.
     *
     * A header with a single value (CF-Connecting-IP, X-Real-IP, ...) is
     * simply a chain of length one.
     *
     * Fail-safe: an element that is not a plain IP address (empty, garbage,
     * with port, ...) before an untrusted address has been found makes the
     * whole header unusable and $remoteAddr is returned. If every element
     * is a trusted proxy, the leftmost one is returned.
     *
     * @param string[] $trustedProxies IPs / CIDR ranges
     */
    public static function resolve(string $remoteAddr, string $headerValue, array $trustedProxies): string
    {
        $parts = array_map('trim', explode(',', $headerValue));

        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $candidate = $parts[$i];

            if ($candidate === '' || @inet_pton($candidate) === false) {
                return $remoteAddr;
            }

            if (!self::isTrusted($candidate, $trustedProxies)) {
                return $candidate;
            }
        }

        // Every hop in the chain is one of our own proxies.
        return $parts[0];
    }

    /** @param string[] $trustedProxies */
    private static function isTrusted(string $ip, array $trustedProxies): bool
    {
        foreach ($trustedProxies as $entry) {
            if (IpMatcher::matches($ip, $entry)) {
                return true;
            }
        }

        return false;
    }
}
