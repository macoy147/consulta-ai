<?php
// Creates only a random disposable schema and a database-scoped local account.
declare(strict_types=1);
require dirname(__DIR__, 2).'/vendor/autoload.php';

$source = $argv[1] ?? '';
$directory = $argv[2] ?? '';
if (PHP_SAPI !== 'cli' || !is_file($source) || !is_dir($directory)
    || !str_contains(str_replace('\\', '/', realpath($directory)), '/.tmp/mysql-compat-')) {
    fwrite(STDERR, "An existing private mysql-compat fixture directory and credential source are required.\n"); exit(2);
}
$path = realpath($directory).'/fixture.json';
if (file_exists($path)) { fwrite(STDERR, "Fixture already exists; refusing replacement.\n"); exit(2); }
$values = Dotenv\Dotenv::parse(file_get_contents($source));
$host = $values['DB_HOST'] ?? '';
$port = $values['DB_PORT'] ?? '';
if (($values['DB_CONNECTION'] ?? '') !== 'mysql' || !in_array($host, ['127.0.0.1', 'localhost'], true) || !ctype_digit($port)) {
    fwrite(STDERR, "Only an explicitly configured local MySQL-compatible server is supported.\n"); exit(2);
}
$suffix = bin2hex(random_bytes(6));
$fixture = ['host'=>$host, 'port'=>(int)$port, 'database'=>'consulta_test_20260921_'.$suffix,
    'username'=>'consulta_t_'.$suffix, 'password'=>bin2hex(random_bytes(24)),
    'key'=>'base64:'.base64_encode(random_bytes(32)), 'directory'=>str_replace('\\', '/', realpath($directory))];
$phase='connect';
try {
    $admin = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $values['DB_USERNAME'] ?? '', $values['DB_PASSWORD'] ?? '',
        [PDO::ATTR_TIMEOUT=>3, PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    unset($values);
    $fixture['server_version'] = $admin->query('SELECT VERSION()')->fetchColumn();
    // Persist the private recovery manifest before creating server objects; never print its secrets.
    if (file_put_contents($path, json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) throw new RuntimeException('Manifest write failed.');
    $db = $fixture['database']; $account = $admin->quote($fixture['username'])."@'localhost'";
    $phase='create_database';
    $admin->exec("CREATE DATABASE `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $phase='create_account';
    $admin->exec("CREATE USER {$account} IDENTIFIED BY ".$admin->quote($fixture['password']));
    // No global privilege, grant option, or access to a historical/working schema.
    $literalGrantDb = str_replace('_', '\\_', $db);
    $phase='grant_schema_access';
    $admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES, TRIGGER ON `{$literalGrantDb}`.* TO {$account}");
    echo json_encode(['created'=>true, 'database'=>$db, 'server_version'=>$fixture['server_version'], 'manifest'=>$path]);
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['created'=>false, 'phase'=>$phase, 'error_class'=>get_class($error), 'error_code'=>(string)$error->getCode(),
        'driver_code'=>$error instanceof PDOException ? ($error->errorInfo[1] ?? null) : null, 'manifest'=>$path])."\n"); exit(1);
}
