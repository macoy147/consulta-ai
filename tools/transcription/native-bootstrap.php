<?php
declare(strict_types=1);

function transcriptionNativeFixture(string $manifest): array
{
    if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI fixtures only.');
    $root = str_replace('\\', '/', dirname(__DIR__, 2));
    foreach (['app/Services/SessionTranscriptionAccess.php', 'app/Services/SessionTranscriptionReader.php', 'app/Http/Controllers/SessionTranscriptionController.php',
        'database/migrations/2026_09_24_000100_create_scheduling_policies_table.php'] as $path) {
        if (!is_file($root.'/'.$path)) throw new RuntimeException('Active transcription and scheduling100 files are required.');
    }
    require_once $root.'/tools/mysql-compat/bootstrap.php';
    $native = mysqlCompatibilityFixture(str_replace('\\', '/', realpath($manifest) ?: ''));
    if ($native['port'] !== 3318 || ($native['server_version'] ?? null) !== '8.0.46') throw new RuntimeException('Use the leased MySQL8 fixture only.');
    $directory = $native['directory'].'/transcription';
    $storage = $directory.'/storage';
    foreach (['framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/private', 'bootstrap/cache'] as $part) {
        if (!is_dir($storage.'/'.$part)) mkdir($storage.'/'.$part, 0700, true);
    }
    $values = ['LARAVEL_STORAGE_PATH' => $storage, 'VIEW_COMPILED_PATH' => $storage.'/framework/views', 'SESSION_TRANSCRIPTION_ENABLED' => 'false'];
    foreach (['CONFIG', 'ROUTES', 'EVENTS', 'SERVICES', 'PACKAGES'] as $kind) {
        $path = $storage.'/bootstrap/cache/'.strtolower($kind).'.php';
        $values['APP_'.$kind.'_CACHE'] = preg_match('/^[A-Za-z]:\//', $path) ? substr($path, 2) : $path;
    }
    foreach ($values as $key => $value) { putenv($key.'='.$value); $_ENV[$key] = $value; $_SERVER[$key] = $value; }
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    transcriptionCheck(app()->environment('testing') && config('database.default') === 'mysql' && config('mail.default') === 'array', 'Unexpected native configuration.');
    transcriptionCheck(Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS name')->name === $native['database'], 'Wrong fixture schema.');
    transcriptionCheck(str_starts_with(Illuminate\Support\Facades\DB::selectOne('SELECT VERSION() AS version')->version, '8.0.46'), 'Wrong database engine.');
    return ['directory' => $directory, 'storage' => $storage, 'app_root' => $root, 'native' => $native];
}

function transcriptionCheck(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function transcriptionWrite(string $path, array $data): void { file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)); }
function transcriptionWait(callable $ready, string $message, float $seconds = 25): void
{
    $deadline = microtime(true) + $seconds;
    while (!$ready()) { transcriptionCheck(microtime(true) < $deadline, $message); usleep(10000); }
}
function transcriptionTables(): array
{
    $tables = Illuminate\Support\Facades\Schema::getTableListing(null, false); sort($tables); return $tables;
}
function transcriptionRows(): array
{
    $out = [];
    foreach (transcriptionTables() as $table) {
        $rows = Illuminate\Support\Facades\DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        usort($rows, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
        $out[$table] = $rows;
    }
    return $out;
}
function transcriptionHashes(): array
{
    return array_map(fn ($rows) => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR)), transcriptionRows());
}
function transcriptionTriggers(): array
{
    return array_map(fn ($row) => (array) $row, Illuminate\Support\Facades\DB::select(
        'SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_STATEMENT, ACTION_TIMING FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME'));
}
function transcriptionMigrationFiles(array $fixture): array
{
    $out = []; foreach (glob($fixture['app_root'].'/database/migrations/*.php') as $path) $out[basename($path)] = hash_file('sha256', $path); ksort($out); return $out;
}
function transcriptionAssertBaseline(): void
{
    transcriptionCheck(count(transcriptionTables()) === 31 && count(transcriptionTriggers()) === 13, 'Expected31 tables and13 native guards at100.');
    transcriptionValidateBaselineRows(transcriptionRows());
}
function transcriptionValidateBaselineRows(array $rows): void
{
    transcriptionCheck(count($rows) === 31, 'Expected31 baseline tables.');
    $allowed = ['migrations', 'intake_routes', 'scheduling_policies'];
    foreach ($allowed as $table) transcriptionCheck(array_key_exists($table, $rows), 'A required baseline table is missing.');
    foreach ($rows as $table => $values) {
        transcriptionCheck(in_array($table, $allowed, true) || $values === [], 'Unexpected baseline rows in table '.$table.'.');
    }
    $migrationNames = array_map(fn ($path) => pathinfo($path, PATHINFO_FILENAME), glob(database_path('migrations').'/*.php'));
    sort($migrationNames);
    $migrations = $rows['migrations'];
    usort($migrations, fn ($a, $b) => $a['id'] <=> $b['id']);
    transcriptionCheck(count($migrations) === count($migrationNames), 'Unexpected baseline migration count.');
    foreach ($migrationNames as $index => $name) {
        transcriptionCheck($migrations[$index] === ['id' => $index + 1, 'migration' => $name, 'batch' => 1], 'Unexpected baseline migration row.');
    }
    $routes = $rows['intake_routes'];
    usort($routes, fn ($a, $b) => $a['id'] <=> $b['id']);
    transcriptionCheck(count($routes) === 3, 'Expected exactly three pristine intake routes.');
    foreach (['faculty_adviser', 'dean', 'guidance_sao'] as $index => $code) {
        $route = $routes[$index];
        transcriptionCheck(array_diff(array_keys($route), ['id', 'route_code', 'mode', 'recipient_user_id', 'revision', 'updated_by', 'created_at', 'updated_at']) === []
            && $route['id'] === $index + 1 && $route['route_code'] === $code && $route['mode'] === 'single_eligible'
            && $route['recipient_user_id'] === null && $route['revision'] === 0 && $route['updated_by'] === null,
            'Unexpected baseline intake route.');
        transcriptionBaselineTimestamp($route);
    }
    transcriptionCheck(count($rows['scheduling_policies']) === 1, 'Expected exactly one pristine scheduling policy.');
    $policy = $rows['scheduling_policies'][0];
    $defaults = App\Services\SchedulingPolicyService::DEFAULTS;
    transcriptionCheck(array_diff(array_keys($policy), ['id', ...array_keys($defaults), 'revision', 'updated_by', 'created_at', 'updated_at']) === []
        && $policy['id'] === 1 && $policy['revision'] === 1 && $policy['updated_by'] === null, 'Expected pristine scheduling policy revision1.');
    foreach ($defaults as $field => $value) transcriptionCheck($policy[$field] === $value, 'Unexpected scheduling defaults.');
    transcriptionBaselineTimestamp($policy);
}
function transcriptionBaselineTimestamp(array $row): void
{
    foreach (['created_at', 'updated_at'] as $field) transcriptionCheck(is_string($row[$field] ?? null)
        && preg_match('/^\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}$/D', $row[$field]) === 1, 'Unexpected baseline timestamp.');
    transcriptionCheck($row['created_at'] === $row['updated_at'], 'Baseline row has been edited.');
}
function transcriptionCleanup(array $fixture, array $baseline): array
{
    transcriptionCheck(transcriptionMigrationFiles($fixture) === $baseline['migration_files'], 'Migration sources changed while this lease was active.');
    transcriptionValidateBaselineRows($baseline['rows']);
    transcriptionCheck(Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]) === 0, 'Disposable baseline cleanup failed.');
    foreach ($baseline['rows'] as $table => $rows) foreach ($rows as $row) {
        transcriptionCheck(isset($row['id']), 'Unsupported nonempty baseline table without an ID.');
        Illuminate\Support\Facades\DB::table($table)->where('id', $row['id'])->update($row);
    }
    transcriptionAssertBaseline();
    transcriptionCheck(transcriptionRows() === $baseline['rows'] && transcriptionTriggers() === $baseline['triggers'], 'Cleanup did not restore captured baseline values and guards.');
    return ['users' => 0, 'tables' => count(transcriptionTables()), 'triggers' => count(transcriptionTriggers()), 'policy_revision' => 1, 'all_baseline_values_restored' => true];
}
function transcriptionFakeModel(array $fixture, bool $create = true): void
{
    $directory = $fixture['directory'].'/fake-model';
    if ($create) {
        if (!is_dir($directory)) mkdir($directory, 0700, true);
        $files = [];
        foreach (App\Services\SessionTranscriptionReader::REQUIRED_FILES as $name) {
            $bytes = 'Fictional native process test file '.$name;
            file_put_contents($directory.'/'.$name, $bytes);
            $files[] = ['name' => $name, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        }
        transcriptionWrite($directory.'/manifest.json', ['model_id' => App\Services\SessionTranscriptionReader::MODEL,
            'revision' => App\Services\SessionTranscriptionReader::REVISION, 'files' => $files]);
    }
    config(['session_transcription.enabled' => true, 'session_transcription.python' => PHP_BINARY,
        'session_transcription.model_directory' => $directory, 'session_transcription.manifest' => $directory.'/manifest.json']);
    Illuminate\Support\Facades\Process::preventStrayProcesses();
}
function transcriptionPayload(): array
{
    $text = 'Fictional native preview. No grade change was agreed.';
    return ['ok' => true, 'engine' => 'whisper', 'model' => App\Services\SessionTranscriptionReader::MODEL,
        'revision' => App\Services\SessionTranscriptionReader::REVISION, 'language' => 'en', 'duration_ms' => 1000,
        'text' => $text, 'elapsed_ms' => 1, 'chunks' => [['start_ms' => 0, 'end_ms' => 1000, 'text' => $text, 'status' => 'transcribed']]];
}
function transcriptionRequest(array $data, App\Models\User $actor, array $files = []): Illuminate\Http\Request
{
    $request = Illuminate\Http\Request::create('/native-fixture', 'POST', $data, [], $files);
    $session = app('session')->driver(); $session->start(); $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $actor); Illuminate\Support\Facades\Auth::setUser($actor);
    return $request;
}
function transcriptionToggle(App\Models\User $actor, App\Models\User $target): void
{
    $target = $target->fresh();
    $request = transcriptionRequest(['account_revision' => app(App\Services\ManagedAccountService::class)->revision($target)], $actor);
    app(App\Http\Controllers\AdminAccountController::class)->toggle($request, $target);
}
