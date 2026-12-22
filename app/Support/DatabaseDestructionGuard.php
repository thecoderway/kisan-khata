<?php

namespace App\Support;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DatabaseDestructionGuard
{
    private const DESTRUCTIVE_COMMANDS = [
        'db:wipe',
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'schema:drop',
    ];

    private const ALLOWED_DESTRUCTIVE_DATABASE = 'kisan_khata_test';

    public function handle(CommandStarting $event): void
    {
        if (! self::isDestructiveCommand($event->command)) {
            return;
        }

        $options = $event->input->getOptions();
        $connectionName = $options['database'] ?? config('database.default');
        $connection = DB::connection($connectionName);

        if ($connection->getDriverName() !== 'mysql') {
            return;
        }

        $actualDatabase = $connection
            ->selectOne('SELECT DATABASE() AS database_name')
            ?->database_name;

        if (self::shouldBlock($event->command, $actualDatabase)) {
            throw new RuntimeException(sprintf(
                'Blocked destructive Artisan command [%s] on database [%s]. '
                .'Destructive database commands are allowed only on [%s].',
                $event->command,
                is_scalar($actualDatabase) ? (string) $actualDatabase : 'unknown',
                self::ALLOWED_DESTRUCTIVE_DATABASE,
            ));
        }
    }

    public static function isDestructiveCommand(?string $command): bool
    {
        return in_array($command, self::DESTRUCTIVE_COMMANDS, true);
    }

    public static function shouldBlock(?string $command, mixed $database): bool
    {
        return self::isDestructiveCommand($command)
            && $database !== self::ALLOWED_DESTRUCTIVE_DATABASE;
    }
}
