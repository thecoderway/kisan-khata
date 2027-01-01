<?php

namespace Tests\Feature\Configuration;

use Tests\TestCase;

class SessionConfigurationTest extends TestCase
{
    public function test_session_encryption_uses_production_aware_default(): void
    {
        $cases = [
            'production defaults to encrypted' => ['production', null, true],
            'local defaults to unencrypted' => ['local', null, false],
            'testing defaults to unencrypted' => ['testing', null, false],
            'production can explicitly disable encryption' => ['production', 'false', false],
            'local can explicitly enable encryption' => ['local', 'true', true],
        ];

        foreach ($cases as $description => [$appEnv, $sessionEncrypt, $expected]) {
            $actual = $this->resolveSessionEncryption($appEnv, $sessionEncrypt);

            $this->assertSame($expected, $actual, $description);
        }
    }

    private function resolveSessionEncryption(
        string $appEnv,
        ?string $sessionEncrypt,
    ): bool {
        $keys = ['APP_ENV', 'SESSION_ENCRYPT'];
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

            if ($sessionEncrypt !== null) {
                $this->setEnvironmentValue('SESSION_ENCRYPT', $sessionEncrypt);
            }

            $configuration = require config_path('session.php');

            return $configuration['encrypt'];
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
