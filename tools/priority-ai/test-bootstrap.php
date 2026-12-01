<?php

// Force isolation BEFORE Laravel or RefreshDatabase can bootstrap a connection.
$priorityRoot = dirname(__DIR__, 2);
$priorityFixture = $priorityRoot.'/.tmp/priority-ai-integration-20261113/tests';
foreach (['storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache', 'cache'] as $directory) {
    if (! is_dir($priorityFixture.'/'.$directory)) mkdir($priorityFixture.'/'.$directory, 0777, true);
}
$priorityEnvironment = [
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
    'LOG_CHANNEL' => 'single', 'AUTH_EMAIL_ENABLED' => 'false', 'AUTH_REQUIRE_VERIFIED_EMAIL' => 'false',
    'CONCERN_AI_ENABLED' => 'false', 'PRIORITY_AI_ENABLED' => 'false',
    'LARAVEL_STORAGE_PATH' => $priorityFixture.'/storage',
    'APP_CONFIG_CACHE' => '.tmp/priority-ai-integration-20261113/tests/bootstrap/cache/config.php',
    'APP_SERVICES_CACHE' => '.tmp/priority-ai-integration-20261113/tests/bootstrap/cache/services.php',
    'APP_PACKAGES_CACHE' => '.tmp/priority-ai-integration-20261113/tests/bootstrap/cache/packages.php',
    'APP_ROUTES_CACHE' => '.tmp/priority-ai-integration-20261113/tests/bootstrap/cache/routes.php',
    'APP_EVENTS_CACHE' => '.tmp/priority-ai-integration-20261113/tests/bootstrap/cache/events.php',
];
foreach ($priorityEnvironment as $name => $value) { putenv($name.'='.$value); $_ENV[$name] = $value; $_SERVER[$name] = $value; }
require $priorityRoot.'/vendor/autoload.php';
