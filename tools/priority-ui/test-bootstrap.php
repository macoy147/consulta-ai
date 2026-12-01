<?php

// Force isolation before Laravel, including providers, caches, filesystem and database.
$hitlRoot = dirname(__DIR__, 2);
$hitlRelative = '.tmp/priority-phase3b-20261201/tests';
$hitlFixture = $hitlRoot.'/'.$hitlRelative;
foreach (['storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache', 'cache'] as $directory) {
    if (! is_dir($hitlFixture.'/'.$directory)) mkdir($hitlFixture.'/'.$directory, 0777, true);
}
$hitlEnvironment = [
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_PREVIOUS_KEYS' => '', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '',
    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
    'LOG_CHANNEL' => 'single', 'AUTH_EMAIL_ENABLED' => 'false', 'AUTH_REQUIRE_VERIFIED_EMAIL' => 'false',
    'CONCERN_AI_ENABLED' => 'false', 'PRIORITY_AI_ENABLED' => 'false', 'SESSION_SUMMARY_ENABLED' => 'false',
    'SESSION_TRANSCRIPTION_ENABLED' => 'false', 'LARAVEL_STORAGE_PATH' => $hitlFixture.'/storage',
];
foreach (['CONFIG' => 'config', 'SERVICES' => 'services', 'PACKAGES' => 'packages', 'ROUTES' => 'routes', 'EVENTS' => 'events'] as $key => $file) {
    $hitlEnvironment['APP_'.$key.'_CACHE'] = $hitlRelative.'/bootstrap/cache/'.$file.'.php';
}
foreach ($hitlEnvironment as $name => $value) { putenv($name.'='.$value); $_ENV[$name] = $value; $_SERVER[$name] = $value; }
require $hitlRoot.'/vendor/autoload.php';
