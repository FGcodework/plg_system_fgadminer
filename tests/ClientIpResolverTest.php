<?php
declare(strict_types=1);

namespace FG\AdminerJ6\Tests;

use FG\AdminerJ6\ClientIpResolver;
use PHPUnit\Framework\TestCase;

/**
 * @covers \FG\AdminerJ6\ClientIpResolver
 */
final class ClientIpResolverTest extends TestCase
{
    private const PROXY = '198.51.100.10';

    public function testAppendedForgedLeftValueIsIgnored(): void
    {
        // The review finding: the client forges the first value, the proxy
        // appends the real peer address.
        self::assertSame(
            '192.0.2.55',
            ClientIpResolver::resolve(self::PROXY, '203.0.113.77, 192.0.2.55', [self::PROXY])
        );
    }

    public function testSingleValueFromOverwritingProxy(): void
    {
        self::assertSame('192.0.2.55', ClientIpResolver::resolve(self::PROXY, '192.0.2.55', [self::PROXY]));
    }

    public function testChainThroughSeveralTrustedProxies(): void
    {
        self::assertSame(
            '192.0.2.55',
            ClientIpResolver::resolve(
                self::PROXY,
                '203.0.113.77, 192.0.2.55, 10.0.0.2, 10.0.0.3',
                [self::PROXY, '10.0.0.0/24']
            )
        );
    }

    public function testAllHopsTrustedReturnsLeftmost(): void
    {
        self::assertSame(
            '10.0.0.2',
            ClientIpResolver::resolve(self::PROXY, '10.0.0.2, 10.0.0.3', ['10.0.0.0/24'])
        );
    }

    public function testGarbageOnTheRightFallsBackToRemoteAddr(): void
    {
        self::assertSame(self::PROXY, ClientIpResolver::resolve(self::PROXY, '192.0.2.55, not-an-ip', [self::PROXY]));
        self::assertSame(self::PROXY, ClientIpResolver::resolve(self::PROXY, '192.0.2.55,', [self::PROXY]));
        self::assertSame(self::PROXY, ClientIpResolver::resolve(self::PROXY, '192.0.2.55:4711', [self::PROXY]));
    }

    public function testGarbageLeftOfTheClientIsIrrelevant(): void
    {
        self::assertSame(
            '192.0.2.55',
            ClientIpResolver::resolve(self::PROXY, 'garbage, 192.0.2.55', [self::PROXY])
        );
    }

    public function testIpv6Client(): void
    {
        self::assertSame(
            '2001:db8::5',
            ClientIpResolver::resolve(self::PROXY, '203.0.113.77, 2001:db8::5', [self::PROXY])
        );
    }

    public function testExpandedIpv6FormOfTrustedProxyIsStillTrusted(): void
    {
        self::assertSame(
            '192.0.2.55',
            ClientIpResolver::resolve('::1', '192.0.2.55, 0:0:0:0:0:0:0:1', ['::1'])
        );
    }
}
