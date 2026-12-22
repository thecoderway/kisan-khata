<?php

namespace Tests\Unit\Support;

use App\Support\DatabaseDestructionGuard;
use PHPUnit\Framework\TestCase;

class DatabaseDestructionGuardTest extends TestCase
{
    public function test_it_blocks_destructive_commands_on_every_database_except_the_test_database(): void
    {
        foreach (['db:wipe', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'schema:drop'] as $command) {
            $this->assertTrue(DatabaseDestructionGuard::shouldBlock($command, 'kisan_khata'));
            $this->assertTrue(DatabaseDestructionGuard::shouldBlock($command, 'some_other_database'));
            $this->assertFalse(DatabaseDestructionGuard::shouldBlock($command, 'kisan_khata_test'));
        }
    }

    public function test_it_does_not_block_non_destructive_migration_commands(): void
    {
        $this->assertFalse(DatabaseDestructionGuard::shouldBlock('migrate', 'kisan_khata'));
    }
}
