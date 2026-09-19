<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$database = realpath((string) config('database.connections.sqlite.database'));
$expected = realpath(database_path('database.sqlite'));
if (config('database.default') !== 'sqlite' || ! $database || $database !== $expected) {
    fwrite(STDERR, "Development must use this folder's database/database.sqlite. Check .env before starting.\n");
    exit(1);
}
if (realpath(storage_path()) !== realpath(base_path('storage')) || config('session.cookie') !== 'consulta30_session') {
    fwrite(STDERR, "Development requires its own storage and consulta30_session cookie.\n");
    exit(1);
}
Illuminate\Support\Facades\DB::connection()->getPdo();
echo "Separate development database and storage verified.\n";
