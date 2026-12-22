<?php

namespace Tests\Support;

use Illuminate\Foundation\Application;
use RuntimeException;

final class TestDatabaseGuard
{
    public const DATABASE = 'kisan_khata_test';

    public static function assertSafe(Application $app): void
    {
        $defaultConnection = $app['config']->get('database.default');
        $connections = $app['config']->get('database.connections', []);

        self::assertSafeConfiguration($defaultConnection, $connections);

        $actualDatabase = $app['db']
            ->connection($defaultConnection)
            ->selectOne('SELECT DATABASE() AS database_name')
            ?->database_name;

        self::assertSafeDatabase($actualDatabase);
    }

    public static function assertSafeConfiguration(mixed $defaultConnection, array $connections): void
    {
        if (! is_string($defaultConnection) || ! isset($connections[$defaultConnection])) {
            throw new RuntimeException('Refusing to run tests: the default database connection is not configured.');
        }

        $default = $connections[$defaultConnection];

        if (($default['driver'] ?? null) !== 'mysql' || ($default['database'] ?? null) !== self::DATABASE) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests: default connection [%s] must use MySQL database [%s].',
                $defaultConnection,
                self::DATABASE,
            ));
        }

        foreach ($connections as $name => $connection) {
            if (($connection['driver'] ?? null) === 'mysql'
                && ($connection['database'] ?? null) !== self::DATABASE) {
                throw new RuntimeException(sprintf(
                    'Refusing to run tests: MySQL connection [%s] is configured for an unsafe database.',
                    $name,
                ));
            }
        }
    }

    public static function assertSafeDatabase(mixed $actualDatabase): void
    {
        if ($actualDatabase !== self::DATABASE) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests: the live database connection selected [%s], expected [%s].',
                is_scalar($actualDatabase) ? (string) $actualDatabase : 'unknown',
                self::DATABASE,
            ));
        }
    }
}
