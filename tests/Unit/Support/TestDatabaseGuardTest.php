<?php

namespace Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestDatabaseGuard;

class TestDatabaseGuardTest extends TestCase
{
    public function test_it_accepts_only_the_dedicated_mysql_test_database(): void
    {
        TestDatabaseGuard::assertSafeConfiguration('mysql', [
            'mysql' => [
                'driver' => 'mysql',
                'database' => TestDatabaseGuard::DATABASE,
            ],
        ]);

        TestDatabaseGuard::assertSafeDatabase(TestDatabaseGuard::DATABASE);
        $this->assertTrue(true);
    }

    public function test_it_rejects_the_main_database_as_the_default_connection(): void
    {
        $this->expectException(RuntimeException::class);

        TestDatabaseGuard::assertSafeConfiguration('mysql', [
            'mysql' => [
                'driver' => 'mysql',
                'database' => 'kisan_khata',
            ],
        ]);
    }

    public function test_it_rejects_an_unsafe_secondary_mysql_connection(): void
    {
        $this->expectException(RuntimeException::class);

        TestDatabaseGuard::assertSafeConfiguration('mysql', [
            'mysql' => [
                'driver' => 'mysql',
                'database' => TestDatabaseGuard::DATABASE,
            ],
            'worker' => [
                'driver' => 'mysql',
                'database' => 'kisan_khata',
            ],
        ]);
    }

    public function test_it_rejects_a_live_connection_to_any_database_other_than_the_test_database(): void
    {
        $this->expectException(RuntimeException::class);

        TestDatabaseGuard::assertSafeDatabase('kisan_khata');
    }
}
