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

    /**
     * @dataProvider malformedMaskProvider
     */
    public function testMalformedCidrMaskNeverMatches(string $entry): void
    {
        self::assertFalse(IpMatcher::matches('203.0.113.99', $entry));
        self::assertFalse(IpMatcher::matches('198.51.100.10', $entry));
    }

    public static function malformedMaskProvider(): array
    {
        return [
            'trailing garbage'    => ['198.51.100.10/0garbage'],
            'empty mask'          => ['198.51.100.10/'],
            'multiple slashes'    => ['198.51.100.10/0/24'],
            'negative mask'       => ['198.51.100.10/-1'],
            'plus sign'           => ['198.51.100.0/+24'],
            'leading space'       => ['198.51.100.0/ 24'],
            'decimal mask'        => ['198.51.100.0/24.5'],
            'hex mask'            => ['198.51.100.0/0x18'],
            'mask above 32 (v4)'  => ['198.51.100.0/33'],
            'mask above 128 (v6)' => ['2001:db8::/129'],
            'huge mask'           => ['198.51.100.0/99999999999999999999'],
        ];
    }

    public function testValidMasksStillWorkAfterStrictValidation(): void
    {
        self::assertTrue(IpMatcher::matches('203.0.113.99', '0.0.0.0/0'));
        self::assertTrue(IpMatcher::matches('203.0.113.99', '203.0.113.99/32'));
        self::assertFalse(IpMatcher::matches('203.0.113.98', '203.0.113.99/32'));
        self::assertTrue(IpMatcher::matches('2001:db8::5', '2001:db8::/32'));
    }
}
