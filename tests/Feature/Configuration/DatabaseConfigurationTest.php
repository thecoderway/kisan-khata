<?php

namespace Tests\Feature\Configuration;

use Tests\TestCase;

class DatabaseConfigurationTest extends TestCase
{
    public function test_sql_connections_do_not_default_to_root_in_production(): void
    {
        $configuration = $this->resolveDatabaseConfiguration('production');

        foreach (['mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
            $this->assertSame(
                '',
                $configuration['connections'][$driver]['username'],
                "{$driver} must not default to root in production.",
            );
        }
    }

    public function test_missing_app_environment_does_not_default_to_root(): void
    {
        $configuration = $this->resolveDatabaseConfiguration(null);

        foreach (['mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
            $this->assertSame(
                '',
                $configuration['connections'][$driver]['username'],
                "{$driver} must fail closed when APP_ENV is missing.",
            );
        }
    }

    public function test_local_sql_connections_preserve_root_default(): void
    {
        $configuration = $this->resolveDatabaseConfiguration('local');

        foreach (['mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
            $this->assertSame(
                'root',
                $configuration['connections'][$driver]['username'],
                "{$driver} local default must remain unchanged.",
            );
        }
    }

    public function test_explicit_database_username_is_preserved(): void
    {
        $configuration = $this->resolveDatabaseConfiguration(
            'production',
            'kisan_app',
        );

        foreach (['mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
            $this->assertSame(
                'kisan_app',
                $configuration['connections'][$driver]['username'],
            );
        }
    }

    private function resolveDatabaseConfiguration(
        ?string $appEnv,
        ?string $username = null,
    ): array {
        $keys = ['APP_ENV', 'DB_USERNAME'];
        $original = [];

        foreach ($keys as $key) {
            $original[$key] = [
                'server_exists' => array_key_exists($key, $_SERVER),
                'server' => $_SERVER[$key] ?? null,
                'env_exists' => array_key_exists($key, $_ENV),
                'env' => $_ENV[$key] ?? null,
                'putenv' => getenv($key),
            ];

            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);
        }

        try {
            if ($appEnv !== null) {
                $this->setEnvironmentValue('APP_ENV', $appEnv);
            }

            if ($username !== null) {
                $this->setEnvironmentValue('DB_USERNAME', $username);
            }

            return require config_path('database.php');
        } finally {
            foreach ($original as $key => $values) {
                if ($values['server_exists']) {
                    $_SERVER[$key] = $values['server'];
                } else {
                    unset($_SERVER[$key]);
                }

                if ($values['env_exists']) {
                    $_ENV[$key] = $values['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($values['putenv'] === false) {
                    putenv($key);
                } else {
                    putenv("$key={$values['putenv']}");
                }
            }
        }
    }

    private function setEnvironmentValue(string $key, string $value): void
    {
        $_SERVER[$key] = $value;
        $_ENV[$key] = $value;
        putenv("$key=$value");
    }
}
