<?php
// Loaded only by the disposable CLI/router helpers, never by application routes.
$fixtureRoot = realpath(dirname(__DIR__, 6).'/.tmp/auth-20260921');
if (! $fixtureRoot || getenv('APP_ENV') !== 'testing'
    || realpath(getenv('AUTH_FIXTURE_ROOT') ?: '') !== $fixtureRoot
    || realpath(getenv('DB_DATABASE') ?: '') !== $fixtureRoot.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(getenv('LARAVEL_STORAGE_PATH') ?: '') !== $fixtureRoot.DIRECTORY_SEPARATOR.'storage'
    || getenv('APP_URL') !== 'http://127.0.0.1:8373'
    || getenv('SESSION_COOKIE') !== 'consulta_auth_fixture_8373') {
    throw new RuntimeException('Use only the exact disposable auth fixture.');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.default') !== 'sqlite'
    || realpath(config('database.connections.sqlite.database')) !== $fixtureRoot.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(storage_path()) !== $fixtureRoot.DIRECTORY_SEPARATOR.'storage') {
    throw new RuntimeException('Auth fixture isolation failed.');
}
$settings = json_decode(file_get_contents($fixtureRoot.'/settings.json'), true, flags: JSON_THROW_ON_ERROR);
config([
    'authentication.email_enabled' => $settings['email_enabled'] === true,
    'authentication.require_verified_email' => $settings['require_verified_email'] === true,
    'mail.default' => $settings['email_enabled'] === true ? 'smtp' : 'log',
    'mail.mailers.smtp.host' => 'invalid.fixture.test',
    'mail.from.address' => 'noreply@consulta.test',
]);
// Block every real mail path; capture only our two fictional account notifications.
Illuminate\Support\Facades\Mail::fake();
Illuminate\Support\Facades\Event::listen(Illuminate\Notifications\Events\NotificationSending::class, function ($event) use ($fixtureRoot) {
    if ($event->channel === 'mail'
        && in_array($event->notification::class, [App\Notifications\AccountPasswordReset::class, App\Notifications\AccountVerifyEmail::class], true)
        && str_ends_with($event->notifiable->email, '@example.test')) {
        $entry = ['email' => $event->notifiable->email, 'kind' => class_basename($event->notification), 'url' => $event->notification->toMail($event->notifiable)->actionUrl];
        file_put_contents($fixtureRoot.'/captured-notifications.jsonl', json_encode($entry).PHP_EOL, FILE_APPEND | LOCK_EX);
    }
    return false;
});
return $app;
