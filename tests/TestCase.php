<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        // DatabaseMigrations/RefreshDatabase hooks run after createApplication().
        // Verify the live PDO-selected database before any test can run migrations.
        TestDatabaseGuard::assertSafe($app);

        return $app;
    }
}
