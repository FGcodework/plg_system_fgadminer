<?php
declare(strict_types=1);

namespace FG\AdminerJ6\Tests;

use FG\AdminerJ6\AdminerDriverResolver;
use PHPUnit\Framework\TestCase;

/**
 * @covers \FG\AdminerJ6\AdminerDriverResolver
 */
final class AdminerDriverResolverTest extends TestCase
{
    /**
     * @dataProvider dbTypeProvider
     */
    public function testResolveDriverKey(string $dbType, ?string $expected): void
    {
        self::assertSame($expected, AdminerDriverResolver::resolveDriverKey($dbType));
    }

    public static function dbTypeProvider(): array
    {
        return [
            'mysqli (common J4+ default)' => ['mysqli', 'server'],
            'pdomysql'                   => ['pdomysql', 'server'],
            'mysql (legacy, before J4)'    => ['mysql', 'server'],
            'case-insensitive MYSQLI'    => ['MYSQLI', 'server'],
            'pgsql'                      => ['pgsql', 'pgsql'],
            'postgresql'                 => ['postgresql', 'pgsql'],
            'sqlsrv'                     => ['sqlsrv', 'mssql'],
            'mssql'                      => ['mssql', 'mssql'],
            'unsupported (oracle)'     => ['oracle', null],
            'empty string'            => ['', null],
        ];
    }

    /**
     * @dataProvider hostProvider
     */
    public function testNormalizeHost(string $host, string $expected): void
    {
        self::assertSame($expected, AdminerDriverResolver::normalizeHost($host));
    }

    public static function hostProvider(): array
    {
        return [
            'plain hostname'               => ['localhost', 'localhost'],
            'hostname with port'            => ['localhost:3306', 'localhost:3306'],
            'hostname with socket path (rejected by Adminer 6.3+, hence converted)' => ['localhost:/var/run/mysqld/mysqld.sock', ':/var/run/mysqld/mysqld.sock'],
            'hostname with socket in /tmp'  => ['localhost:/tmp/mysql.sock', ':/tmp/mysql.sock'],
            'bare socket path with a colon in its name' => ['/tmp/my:sock', ':/tmp/my:sock'],
            'mysqli persistent prefix'     => ['p:localhost', 'localhost'],
            'hostname "p" with port'        => ['p:3306', 'p:3306'],
            'hostname with an uppercase P prefix' => ['P:db.example.com:3307', 'db.example.com:3307'],
            'IPv6 with port'                => ['[::1]:3306', '[::1]:3306'],
            'bare IPv6'                    => ['::1', '::1'],
            'port only'                     => [':3306', ':3306'],
            'surrounding whitespace'              => ['  localhost  ', 'localhost'],
            'bare socket path (normalized)' => ['/var/run/mysqld/mysqld.sock', ':/var/run/mysqld/mysqld.sock'],
            'IP address'                    => ['127.0.0.1', '127.0.0.1'],
            'empty string'              => ['', ''],
        ];
    }

    /**
     * @dataProvider driverSelectorProvider
     */
    public function testApplyDriverSelectorLeavesOnlyTheConfiguredDriver(array $get, string $key, array $expected): void
    {
        AdminerDriverResolver::applyDriverSelector($get, $key, 'db.example.com');

        self::assertSame($expected, $get);
    }

    public static function driverSelectorProvider(): array
    {
        return [
            'mysql, request injects pgsql' => [
                ['pgsql' => '', 'username' => 'x'],
                'server',
                ['username' => 'x', 'server' => 'db.example.com'],
            ],
            'pgsql, request injects sqlite/mssql/oracle/server' => [
                ['sqlite' => '/tmp/x.db', 'mssql' => '', 'oracle' => '', 'server' => 'evil', 'db' => 'a'],
                'pgsql',
                ['db' => 'a', 'pgsql' => 'db.example.com'],
            ],
            'mssql, request carries its own host for the same driver' => [
                ['mssql' => 'attacker.example'],
                'mssql',
                ['mssql' => 'db.example.com'],
            ],
            'empty request' => [
                [],
                'server',
                ['server' => 'db.example.com'],
            ],
            'other Adminer parameters are kept' => [
                ['select' => 'tbl', 'db' => 'joomla', 'ext' => 'pdo'],
                'server',
                ['select' => 'tbl', 'db' => 'joomla', 'ext' => 'pdo', 'server' => 'db.example.com'],
            ],
        ];
    }
}
