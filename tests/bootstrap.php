<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

$environment = getenv('APP_ENV') ?: '';
$connection = getenv('DB_CONNECTION') ?: '';
$database = getenv('DB_DATABASE') ?: '';
$databaseUrl = getenv('DB_URL') ?: '';

$isSafeTestDatabase = $environment === 'testing'
    && $connection === 'mysql'
    && $database === 'kisan_khata_test'
    && $databaseUrl === '';

if (! $isSafeTestDatabase) {
    throw new RuntimeException(sprintf(
        'Unsafe PHPUnit database configuration: APP_ENV=%s, DB_CONNECTION=%s, DB_DATABASE=%s, DB_URL=%s. '
        .'Tests require APP_ENV=testing and the dedicated MySQL database kisan_khata_test without DB_URL.',
        $environment,
        $connection,
        $database,
        $databaseUrl === '' ? '[empty]' : '[set]',
    ));
}

// Account deactivation explicitly requires persisted database sessions so
// session revocation remains atomic with the user state change.
putenv('SESSION_DRIVER=database');
$_ENV['SESSION_DRIVER'] = 'database';
$_SERVER['SESSION_DRIVER'] = 'database';
