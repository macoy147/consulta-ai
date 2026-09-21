<?php
if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI only.');
$app = require __DIR__.'/fixture-bootstrap.php';
if (Illuminate\Support\Facades\Schema::hasTable('users')) throw new RuntimeException('Initialize only an empty fixture.');
Illuminate\Support\Facades\Artisan::call('migrate', ['--seed' => true, '--force' => true, '--no-interaction' => true]);
$user = App\Models\User::factory()->create(['name' => 'Alex Auth Sample', 'display_name' => 'Alex Auth Sample', 'email' => 'auth.alex@example.test', 'password' => 'password123', 'institutional_id' => '28880001']);
$other = App\Models\User::factory()->create(['name' => 'Taylor Auth Sample', 'display_name' => 'Taylor Auth Sample', 'email' => 'auth.taylor@example.test', 'password' => 'password123', 'institutional_id' => '28880002']);
$expired = Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->subMinutes(5), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);
file_put_contents($fixtureRoot.'/fixture-state.json', json_encode(['email' => $user->email, 'other_email' => $other->email, 'expired_verification_url' => 'http://127.0.0.1:8373'.$expired]));
echo json_encode(['initialized' => true, 'fixture' => 'auth8373', 'fictional_accounts' => 2]);
