<?php

// Only the isolated development app may use this local scheduler wrapper.
require __DIR__.'/verify-development.php';

use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

if (! Schema::hasTable('system_notifications')) {
    fwrite(STDERR, "Apply the development notification migration before starting reminders.\n");
    exit(1);
}
$lock = fopen(storage_path('framework/development-reminders.lock'), 'c');
if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) exit(0);
$worker = new Process([PHP_BINARY, base_path('artisan'), 'schedule:work', '--no-interaction'], base_path());
$worker->setTimeout(null);
$worker->start();
register_shutdown_function(fn () => $worker->stop(2));
$lastHealthy = time();
$lastCheck = 0;
try {
    while ($worker->isRunning()) {
        if (time() - $lastCheck >= 30) {
            $lastCheck = time();
            $context = stream_context_create(['http' => ['timeout' => 3]]);
            $response = @file_get_contents('http://127.0.0.1:8002/up', false, $context);
            if ($response !== false) $lastHealthy = time();
            if (time() - $lastHealthy > 180) break;
        }
        $output = $worker->getIncrementalOutput().$worker->getIncrementalErrorOutput();
        if ($output !== '') file_put_contents(storage_path('logs/development-reminders.log'), $output, FILE_APPEND | LOCK_EX);
        usleep(500000);
    }
} finally {
    $worker->stop(2);
    flock($lock, LOCK_UN);
    fclose($lock);
}
