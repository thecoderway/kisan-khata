<?php

namespace Tests\Feature\Configuration;

use Tests\TestCase;

class SessionConfigurationTest extends TestCase
{
    public function test_session_encryption_uses_production_aware_default(): void
    {
        $cases = [
            'production defaults to encrypted' => ['production', [], true],
            'local defaults to unencrypted' => ['local', [], false],
            'testing defaults to unencrypted' => ['testing', [], false],
            'production can explicitly disable encryption' => ['production', ['SESSION_ENCRYPT' => 'false'], false],
            'local can explicitly enable encryption' => ['local', ['SESSION_ENCRYPT' => 'true'], true],
        ];

        foreach ($cases as $description => [$appEnv, $overrides, $expected]) {
            $configuration = $this->resolveConfiguration($appEnv, $overrides);

            $this->assertSame($expected, $configuration['session']['encrypt'], $description);
        }
    }

    public function test_debug_defaults_to_disabled_and_supports_explicit_override(): void
    {
        $cases = [
            'production debug disabled by default' => ['production', [], false],
            'local debug disabled by default' => ['local', [], false],
            'debug can be explicitly enabled' => ['local', ['APP_DEBUG' => 'true'], true],
            'debug can be explicitly disabled' => ['production', ['APP_DEBUG' => 'false'], false],
        ];

        foreach ($cases as $description => [$appEnv, $overrides, $expected]) {
            $configuration = $this->resolveConfiguration($appEnv, $overrides);

            $this->assertSame($expected, $configuration['app']['debug'], $description);
        }
    }

    public function test_session_secure_cookie_uses_production_aware_default(): void
    {
        $cases = [
            'production secure cookie enabled' => ['production', [], true],
            'local secure cookie disabled' => ['local', [], false],
            'testing secure cookie disabled' => ['testing', [], false],
            'production secure cookie can be disabled' => ['production', ['SESSION_SECURE_COOKIE' => 'false'], false],
            'local secure cookie can be enabled' => ['local', ['SESSION_SECURE_COOKIE' => 'true'], true],
        ];

        foreach ($cases as $description => [$appEnv, $overrides, $expected]) {
            $configuration = $this->resolveConfiguration($appEnv, $overrides);

            $this->assertSame($expected, $configuration['session']['secure'], $description);
        }
    }

    public function test_session_http_only_defaults_to_enabled_and_supports_override(): void
    {
        $default = $this->resolveConfiguration('production');

        $this->assertTrue($default['session']['http_only']);

        $disabled = $this->resolveConfiguration('production', [
            'SESSION_HTTP_ONLY' => 'false',
        ]);

        $this->assertFalse($disabled['session']['http_only']);
    }

    public function test_session_same_site_defaults_to_lax_and_supports_override(): void
    {
        $default = $this->resolveConfiguration('production');

        $this->assertSame('lax', $default['session']['same_site']);

        $overridden = $this->resolveConfiguration('production', [
            'SESSION_SAME_SITE' => 'strict',
        ]);

        $this->assertSame('strict', $overridden['session']['same_site']);
    }

    private function resolveConfiguration(string $appEnv, array $overrides = []): array
    {
        $keys = [
            'APP_ENV',
            'APP_DEBUG',
            'SESSION_ENCRYPT',
            'SESSION_SECURE_COOKIE',
            'SESSION_HTTP_ONLY',
            'SESSION_SAME_SITE',
        ];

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

            foreach ($overrides as $key => $value) {
                $this->setEnvironmentValue($key, $value);
            }

            return [
                'app' => require config_path('app.php'),
                'session' => require config_path('session.php'),
            ];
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
