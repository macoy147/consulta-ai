<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (realpath(storage_path()) !== realpath(base_path('storage')) || config('session.cookie') !== 'consulta30_session') {
    fwrite(STDERR, "Development requires its own storage and consulta30_session cookie.\n");
    exit(1);
}

try {
    // Resolve the effective connection, including DB_URL, without opening it yet.
    $connection = Illuminate\Support\Facades\DB::connection();
    $driver = $connection->getDriverName();
} catch (Throwable) {
    fwrite(STDERR, "The configured database connection is invalid. Check .env before starting.\n");
    exit(1);
}

// The SQLite backup/upgrade helper must never inherit permission to use MySQL.
if (defined('CONSULTA_SQLITE_UPGRADE') && CONSULTA_SQLITE_UPGRADE && $driver !== 'sqlite') {
    fwrite(STDERR, "This upgrade helper supports only the existing local SQLite database. No migration was started.\n");
    exit(1);
}

if ($driver === 'sqlite') {
    $database = realpath((string) $connection->getConfig('database'));
    $expected = realpath(database_path('database.sqlite'));
    if (! $database || ! $expected || $database !== $expected) {
        fwrite(STDERR, "SQLite must use this folder's existing database/database.sqlite.\n");
        exit(1);
    }
} elseif ($driver === 'mysql') {
    $database = $connection->getConfig('database');
    $host = $connection->getConfig('host');
    if (! is_string($database) || trim($database) === ''
        || in_array(strtolower(trim($database)), ['mysql', 'information_schema', 'performance_schema', 'sys'], true)
        || ! is_string($host)
        || ! in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true)) {
        fwrite(STDERR, "MySQL startup requires a configured local host and existing application database name. System schemas are not allowed. Check .env.\n");
        exit(1);
    }
} else {
    fwrite(STDERR, "Startup supports the configured local MySQL database or this folder's existing SQLite database.\n");
    exit(1);
}

try {
    $connection->getPdo();
} catch (Throwable) {
    // Database exception text may contain credentials or connection details.
    fwrite(STDERR, "The configured local database is unavailable. Check its service and connection settings. No database was created or changed.\n");
    exit(1);
}

echo "Configured local database and separate application storage verified.\n";
