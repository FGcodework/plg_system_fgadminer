<?php
/**
 * @license GNU/GPLv3
 *
 * Pure (no DB/IO dependency) IP address matching logic — separated from
 * PluginSettings specifically so that it is directly and trivially
 * unit-testable. Used by PluginSettings for both the IP allowlist and the
 * trusted_proxies check (the same logic, two different places of use).
 */

namespace FG\AdminerJ6;

defined('_JEXEC') or die;

class IpMatcher
{
    /**
     * Supports an exact IP address as well as CIDR notation (IPv4 and IPv6).
     *
     * The exact match goes through inet_pton() on BOTH sides, not a direct
     * string comparison — different textual forms of the same address
     * (e.g. "::1" vs "0:0:0:0:0:0:0:1", or "::ffff:192.0.2.1" vs
     * "192.0.2.1") would otherwise not match, even though they are the
     * same address.
     */
    public static function matches(string $ip, string $entry): bool
    {
        if (strpos($entry, '/') === false) {
            $ipBin    = @inet_pton($ip);
            $entryBin = @inet_pton($entry);

            if ($ipBin === false || $entryBin === false) {
                return false;
            }

            return hash_equals($entryBin, $ipBin);
        }

        [$subnet, $maskBitsRaw] = explode('/', $entry, 2);
        $maskBits = (int) $maskBitsRaw;

        $ipBin     = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $totalBits = strlen($ipBin) * 8;
        if ($maskBits < 0 || $maskBits > $totalBits) {
            return false;
        }

        $fullBytes     = intdiv($maskBits, 8);
        $remainderBits = $maskBits % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }

        if ($remainderBits > 0) {
            $mask       = chr((0xFF << (8 - $remainderBits)) & 0xFF);
            $ipByte     = substr($ipBin, $fullBytes, 1);
            $subnetByte = substr($subnetBin, $fullBytes, 1);
            if (($ipByte & $mask) !== ($subnetByte & $mask)) {
                return false;
            }
        }

        return true;
    }
}
