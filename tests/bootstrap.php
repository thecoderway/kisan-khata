<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

$connection = getenv('DB_CONNECTION') ?: '';
$database = getenv('DB_DATABASE') ?: '';

$isSafeTestDatabase = $connection === 'mysql'
    && $database === 'kisan_khata_test';

if (! $isSafeTestDatabase) {
    throw new RuntimeException(sprintf(
        'Unsafe PHPUnit database configuration: DB_CONNECTION=%s, DB_DATABASE=%s. '
        .'Tests require the dedicated MySQL database kisan_khata_test.',
        $connection,
        $database,
    ));
}

// Account deactivation explicitly requires persisted database sessions so
// session revocation remains atomic with the user state change.
putenv('SESSION_DRIVER=database');
$_ENV['SESSION_DRIVER'] = 'database';
$_SERVER['SESSION_DRIVER'] = 'database';
