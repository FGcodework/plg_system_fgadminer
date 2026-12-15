<?php
declare(strict_types=1);

namespace FG\AdminerJ6\Tests;

use FG\AdminerJ6\IpMatcher;
use PHPUnit\Framework\TestCase;

/**
 * @covers \FG\AdminerJ6\IpMatcher
 */
final class IpMatcherTest extends TestCase
{
    public function testExactIpv4Match(): void
    {
        self::assertTrue(IpMatcher::matches('192.168.1.10', '192.168.1.10'));
    }

    public function testExactIpv4Mismatch(): void
    {
        self::assertFalse(IpMatcher::matches('192.168.1.11', '192.168.1.10'));
    }

    public function testCidrIpv4InRange(): void
    {
        self::assertTrue(IpMatcher::matches('192.168.1.50', '192.168.1.0/24'));
    }

    public function testCidrIpv4OutOfRange(): void
    {
        self::assertFalse(IpMatcher::matches('192.168.2.50', '192.168.1.0/24'));
    }

    public function testWideCidrRange(): void
    {
        self::assertTrue(IpMatcher::matches('10.0.0.5', '10.0.0.0/8'));
        self::assertFalse(IpMatcher::matches('11.0.0.5', '10.0.0.0/8'));
    }

    public function testSlash32BoundaryIsExactHostOnly(): void
    {
        self::assertFalse(IpMatcher::matches('192.168.1.1', '192.168.1.0/32'));
        self::assertTrue(IpMatcher::matches('192.168.1.0', '192.168.1.0/32'));
    }

    public function testIpv6ExactMatch(): void
    {
        self::assertTrue(IpMatcher::matches('::1', '::1'));
    }

    /**
     * Different textual forms of the same IPv6 address must be equivalent
     * after normalization through inet_pton() — not compared as strings.
     */
    public function testIpv6DifferentTextualRepresentationsAreEquivalent(): void
    {
        self::assertTrue(IpMatcher::matches('::1', '0:0:0:0:0:0:0:1'));
    }

    public function testIpv4MappedIpv6DoesNotCollapseToPlainIpv4(): void
    {
        self::assertFalse(IpMatcher::matches('::ffff:192.0.2.1', '192.0.2.1'));
    }

    public function testIpv6CidrRange(): void
    {
        self::assertTrue(IpMatcher::matches('2001:db8::1', '2001:db8::/32'));
        self::assertFalse(IpMatcher::matches('2001:db9::1', '2001:db8::/32'));
    }

    public function testInvalidInputNeverMatches(): void
    {
        self::assertFalse(IpMatcher::matches('192.168.1.10', 'not-an-ip'));
        self::assertFalse(IpMatcher::matches('not-an-ip', '192.168.1.10'));
    }
}
