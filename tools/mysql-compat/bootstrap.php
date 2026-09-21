<?php
declare(strict_types=1);

function mysqlCompatibilityFixture(string $path): array
{
    if (PHP_SAPI !== 'cli' || !is_file($path)) throw new RuntimeException('A private CLI fixture manifest is required.');
    $fixture = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $directory = str_replace('\\', '/', realpath(dirname($path)));
    if (!str_contains($directory, '/.tmp/mysql-compat-') || $directory !== ($fixture['directory'] ?? '')
        || !preg_match('/^consulta_test_20260921_([a-f0-9]{12})$/D', $fixture['database'] ?? '', $match)
        || ($fixture['username'] ?? '') !== 'consulta_t_'.$match[1]
        || !in_array($fixture['host'] ?? '', ['127.0.0.1','localhost'], true)
        || !is_int($fixture['port'] ?? null)) throw new RuntimeException('Unsafe fixture identity.');

    $pdo = new PDO("mysql:host={$fixture['host']};port={$fixture['port']};dbname={$fixture['database']};charset=utf8mb4", $fixture['username'], $fixture['password'],
        [PDO::ATTR_TIMEOUT=>3, PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $fixture['database']
        || !str_starts_with($pdo->query('SELECT CURRENT_USER()')->fetchColumn(), $fixture['username'].'@')) throw new RuntimeException('Unexpected server target.');
    foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
        // SHOW GRANTS can include authentication hashes: inspect privately, never print it.
        if (!str_starts_with($grant, 'GRANT USAGE ON *.* TO ')
            && (!str_contains($grant, ' ON `'.str_replace('_', '\\_', $fixture['database']).'`.* TO ') || str_contains($grant, 'WITH GRANT OPTION'))) {
            throw new RuntimeException('Account has privileges outside the disposable schema.');
        }
    }
    $storage = $directory.'/storage';
    foreach (['framework/cache/data','framework/sessions','framework/views','logs','app/private','bootstrap/cache'] as $part) {
        if (!is_dir($storage.'/'.$part) && !mkdir($storage.'/'.$part, 0700, true)) throw new RuntimeException('Cannot prepare fixture storage.');
    }
    $environment = [
        'APP_ENV'=>'testing', 'APP_DEBUG'=>'false', 'APP_KEY'=>$fixture['key'], 'APP_PREVIOUS_KEYS'=>'',
        'APP_URL'=>'http://127.0.0.1:8374', 'LARAVEL_STORAGE_PATH'=>$storage,
        'APP_CONFIG_CACHE'=>$storage.'/bootstrap/cache/config.php', 'APP_ROUTES_CACHE'=>$storage.'/bootstrap/cache/routes.php',
        'APP_EVENTS_CACHE'=>$storage.'/bootstrap/cache/events.php', 'APP_SERVICES_CACHE'=>$storage.'/bootstrap/cache/services.php',
        'APP_PACKAGES_CACHE'=>$storage.'/bootstrap/cache/packages.php', 'VIEW_COMPILED_PATH'=>$storage.'/framework/views',
        'DB_CONNECTION'=>'mysql', 'DB_HOST'=>$fixture['host'], 'DB_PORT'=>(string)$fixture['port'],
        'DB_DATABASE'=>$fixture['database'], 'DB_USERNAME'=>$fixture['username'], 'DB_PASSWORD'=>$fixture['password'], 'DB_URL'=>'', 'DB_SOCKET'=>'',
        'CACHE_STORE'=>'array', 'SESSION_DRIVER'=>'array', 'SESSION_COOKIE'=>'consulta_mysql_fixture_'.$match[1],
        'QUEUE_CONNECTION'=>'sync', 'MAIL_MAILER'=>'array', 'AUTH_EMAIL_ENABLED'=>'false', 'AUTH_REQUIRE_VERIFIED_EMAIL'=>'false',
        'CONCERN_AI_ENABLED'=>'false', 'SESSION_SUMMARY_ENABLED'=>'false', 'BCRYPT_ROUNDS'=>'4',
        'MYSQL_COMPAT_FIXTURE_MANIFEST'=>str_replace('\\', '/', realpath($path)),
    ];
    foreach ($environment as $key=>$value) {
        // Laravel's cache-path resolver recognizes leading slashes, not Windows drive prefixes.
        if (str_starts_with($key, 'APP_') && str_ends_with($key, '_CACHE') && preg_match('/^[A-Za-z]:\//', $value)) $value=substr($value, 2);
        putenv($key.'='.$value); $_ENV[$key]=$value; $_SERVER[$key]=$value;
    }
    return $fixture;
}
