<?php
declare(strict_types=1);

function facultyImportFixture(string $driver, ?string $manifest = null): array
{
    if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI fixtures only.');
    $appRoot = dirname(__DIR__, 2);
    if ($driver === 'mysql') {
        $manifest = realpath($manifest ?? '') ?: throw new RuntimeException('An existing private fixture manifest is required.');
        require_once $appRoot.'/tools/mysql-compat/bootstrap.php';
        $native = mysqlCompatibilityFixture(str_replace('\\', '/', $manifest));
        $directory = $native['directory'].'/teaching-load-import';
        if (!is_dir($directory)) mkdir($directory, 0700, true);
    } elseif ($driver === 'sqlite') {
        $directory = str_replace('\\', '/', dirname(__DIR__, 6)).'/.tmp/faculty-import-20260924/sqlite-'.bin2hex(random_bytes(5));
        mkdir($directory, 0700, true); touch($directory.'/database.sqlite');
        foreach (['framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/private', 'bootstrap/cache'] as $part) mkdir($directory.'/storage/'.$part, 0700, true);
        $values = ['APP_ENV'=>'testing', 'APP_DEBUG'=>'false', 'APP_KEY'=>'base64:'.base64_encode(random_bytes(32)), 'APP_PREVIOUS_KEYS'=>'',
            'DB_CONNECTION'=>'sqlite', 'DB_DATABASE'=>$directory.'/database.sqlite', 'DB_URL'=>'',
            'LARAVEL_STORAGE_PATH'=>$directory.'/storage', 'VIEW_COMPILED_PATH'=>$directory.'/storage/framework/views',
            'CACHE_STORE'=>'array', 'SESSION_DRIVER'=>'array', 'MAIL_MAILER'=>'array', 'AUTH_EMAIL_ENABLED'=>'false', 'AUTH_REQUIRE_VERIFIED_EMAIL'=>'false',
            'CONCERN_AI_ENABLED'=>'false', 'SESSION_SUMMARY_ENABLED'=>'false', 'BCRYPT_ROUNDS'=>'4'];
        foreach (['CONFIG', 'ROUTES', 'EVENTS', 'SERVICES', 'PACKAGES'] as $kind) {
            $cache = $directory.'/storage/bootstrap/cache/'.strtolower($kind).'.php';
            $values['APP_'.$kind.'_CACHE'] = preg_match('/^[A-Za-z]:\//', $cache) ? substr($cache, 2) : $cache;
        }
        foreach ($values as $key=>$value) { putenv($key.'='.$value); $_ENV[$key]=$value; $_SERVER[$key]=$value; }
    } else throw new RuntimeException('Unsupported fixture driver.');
    require $appRoot.'/vendor/autoload.php';
    $app = require $appRoot.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (!app()->environment('testing') || config('database.default') !== $driver) throw new RuntimeException('Unexpected fixture configuration.');
    if ($driver === 'mysql' && Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS name')->name !== $native['database']) throw new RuntimeException('Unexpected native fixture database.');
    if ($driver === 'sqlite' && config('database.connections.sqlite.database') !== $directory.'/database.sqlite') throw new RuntimeException('Unexpected SQLite fixture.');
    return ['directory'=>$directory, 'driver'=>$driver, 'app_root'=>$appRoot];
}

function facultyImportCheck(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function facultyImportWrite(string $path, array $value): void { file_put_contents($path, json_encode($value, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)); }
