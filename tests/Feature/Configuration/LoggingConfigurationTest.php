<?php

namespace Tests\Feature\Configuration;

use Tests\TestCase;

class LoggingConfigurationTest extends TestCase
{
    public function test_log_channels_use_environment_aware_default_level(): void
    {
        $cases = [
            'production defaults to warning' => ['production', null, 'warning'],
            'local defaults to debug' => ['local', null, 'debug'],
            'testing defaults to debug' => ['testing', null, 'debug'],
            'production honors explicit log level' => ['production', 'info', 'info'],
            'local honors explicit log level' => ['local', 'warning', 'warning'],
        ];

        $channels = ['single', 'daily', 'monthly', 'papertrail', 'stderr', 'syslog', 'errorlog'];

        foreach ($cases as $description => [$appEnv, $logLevel, $expected]) {
            $configuration = $this->resolveLoggingConfiguration($appEnv, $logLevel);

            foreach ($channels as $channel) {
                $this->assertSame(
                    $expected,
                    $configuration['channels'][$channel]['level'],
                    "{$description}: {$channel}",
                );
            }
        }

        $configuration = $this->resolveLoggingConfiguration('production', null);

        $this->assertSame('critical', $configuration['channels']['slack']['level']);
    }

    private function resolveLoggingConfiguration(string $appEnv, ?string $logLevel): array
    {
        $keys = ['APP_ENV', 'LOG_LEVEL'];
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
            $this->setEnvironmentValue('APP_ENV', $appEnv);

            if ($logLevel !== null) {
                $this->setEnvironmentValue('LOG_LEVEL', $logLevel);
            }

            return require config_path('logging.php');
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
