<?php

namespace Tests\Feature;

use App\Models\EmailVerificationChallenge;
use App\Models\User;
use App\Notifications\AccountPasswordReset;
use App\Notifications\AccountVerifyEmail;
use App\Notifications\AccountVerifyEmailCode;
use App\Services\AccountEmailService;
use App\Services\AuditService;
use App\Services\EmailVerificationCodeService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\QueryException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\{DB, Event, Notification, Schema};
use Tests\TestCase;

class EmailVerificationCodeTest extends TestCase
{
    private const EPOCH = 1790553600;
    private string $migration;
    private EmailVerificationCodeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(0, DB::transactionLevel());
        // This fixture is deliberately not wrapped in a transaction: mail must be outside all locks.
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->migration = dirname(__DIR__, 2).'/database/migrations/2026_09_28_000110_create_email_verification_challenges_table.php';
        if (! Schema::hasTable('email_verification_challenges')) (require $this->migration)->up();
        config(['authentication.email_verification_method' => 'code', 'authentication.email_enabled' => true,
            'authentication.require_verified_email' => true, 'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.fixture.example.test', 'mail.from.address' => 'noreply@example.test',
            'app.url' => 'http://127.0.0.1:8387']);
        $this->travelTo(CarbonImmutable::createFromTimestampUTC(self::EPOCH));
        Notification::fake();
        Event::fake([Verified::class]);
        $this->service = app(EmailVerificationCodeService::class);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) DB::rollBack();
        $this->travelBack();
        parent::tearDown();
    }

    private function account(array $attributes = []): User
    {
        return User::factory()->create(['email' => 'fictional-'.bin2hex(random_bytes(5)).'@example.test', ...$attributes]);
    }

    private function issued(User $user, ?EmailVerificationCodeService $service = null): array
    {
        $service ??= $this->service;
        $this->assertSame('sent', $service->issue($user));
        $notice = Notification::sent($user, AccountVerifyEmailCode::class)->last();
        $this->assertNotNull($notice);
        $lines = $notice->toMail($user)->introLines;
        $code = collect($lines)->first(fn ($line) => is_string($line) && preg_match('/\A[0-9]{8}\z/D', $line));
        $this->assertMatchesRegularExpression('/\A[0-9]{8}\z/D', $code);
        return [$service->challengeFor($user)['challenge_id'], $code];
    }

    private function state(User $user): array
    {
        return (array) DB::table('email_verification_challenges')->where('user_id', $user->id)->first();
    }

    private function setTime(int $seconds): void
    {
        $this->travelTo(CarbonImmutable::createFromTimestampUTC(self::EPOCH + $seconds));
    }

    public function test_issue_hides_secrets_and_returns_only_bounded_form_metadata(): void
    {
        $user = $this->account(['email' => 'Mixed.Case@Example.Test']);
        [$id, $code] = $this->issued($user);
        $row = EmailVerificationChallenge::findOrFail($user->id);
        $this->assertSame(64, strlen($id));
        $this->assertSame([self::EPOCH], $row->issuance_history);
        $this->assertSame(self::EPOCH + 600, $row->expires_at);
        $this->assertSame(self::EPOCH + 60, $row->resend_available_at);
        $this->assertSame(['challenge_id' => $id, 'expires_at' => self::EPOCH + 600, 'attempts_remaining' => 5], $this->service->challengeFor($user));
        $this->assertNotSame($code, $row->code_digest);
        $this->assertNotSame(hash('sha256', $code), $row->code_digest);
        $this->assertNotSame($row->code_digest, $row->email_digest);
        $serialized = $row->toArray();
        foreach (['challenge_id', 'code_digest', 'email_digest', 'issuance_history', 'wrong_attempts', 'issued_at', 'expires_at', 'resend_available_at'] as $field) {
            $this->assertArrayNotHasKey($field, $serialized);
        }
        $this->assertSame($user->id, $row->user->id);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_leading_zero_code_survives_delivery_and_verification(): void
    {
        $service = new class extends EmailVerificationCodeService {
            protected function generateCode(): string { return '00001234'; }
        };
        $user = $this->account();
        [$id, $code] = $this->issued($user, $service);
        $this->assertSame('00001234', $code);
        $this->assertSame('invalid', $service->verify($user, $id, '1234'));
        $this->assertSame(0, EmailVerificationChallenge::find($user->id)->wrong_attempts);
        $this->assertSame('verified', $service->verify($user, $id, $code));
    }

    public function test_success_is_atomic_single_use_preserves_budget_and_does_not_change_authority(): void
    {
        $user = $this->account(['role' => User::ROLE_FACULTY]);
        [$id, $code] = $this->issued($user);
        $before = $user->fresh()->getRawOriginal();
        $this->assertSame('verified', $this->service->verify($user, $id, $code));
        $after = $user->fresh()->getRawOriginal();
        foreach (['email_verified_at', 'updated_at'] as $field) { unset($before[$field], $after[$field]); }
        $this->assertSame($before, $after);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $row = EmailVerificationChallenge::find($user->id);
        $this->assertNull($row->code_digest);
        $this->assertNull($row->email_digest);
        $this->assertSame([self::EPOCH], $row->issuance_history);
        $this->assertSame($id, $row->challenge_id);
        $this->assertSame('already_verified', $this->service->verify($user, $id, $code));
        $this->assertSame('verified', $this->service->issue($user));
        $this->assertNull($this->service->challengeFor($user));
        Event::assertDispatchedTimes(Verified::class, 1);
        $this->assertDatabaseCount('audit_logs', 1);
        $audit = json_encode(DB::table('audit_logs')->first());
        foreach ([$code, $id, $user->email] as $secret) $this->assertStringNotContainsString($secret, $audit);
    }

    public function test_five_wrong_guesses_commit_then_exhaust_until_resend(): void
    {
        $user = $this->account();
        [$id, $code] = $this->issued($user);
        $wrong = $code === '11111111' ? '22222222' : '11111111';
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->assertSame($attempt === 5 ? 'exhausted' : 'invalid', $this->service->verify($user, $id, $wrong));
            $this->assertSame($attempt, EmailVerificationChallenge::find($user->id)->wrong_attempts);
        }
        $this->assertSame('exhausted', $this->service->verify($user, $id, $code));
        $this->assertNull($this->service->challengeFor($user));
        $this->assertNull(EmailVerificationChallenge::find($user->id)->code_digest);
        $this->assertSame('throttled', $this->service->issue($user));
        $this->setTime(60);
        [$next, $nextCode] = $this->issued($user);
        $this->assertNotSame($id, $next);
        $this->assertSame(0, EmailVerificationChallenge::find($user->id)->wrong_attempts);
        $this->assertSame('verified', $this->service->verify($user, $next, $nextCode));
    }

    public function test_malformed_input_and_stale_form_do_not_consume_current_guesses(): void
    {
        $user = $this->account();
        [$id, $code] = $this->issued($user);
        foreach (['', '1234', '123456789', '１２３４５６７８', ' 12345678', '12345678 ', "12345678\n", 'abcdefgh'] as $bad) {
            $this->assertSame('invalid', $this->service->verify($user, $id, $bad));
        }
        foreach (['', str_repeat('g', 64), strtoupper($id), $id."\n"] as $badId) {
            $this->assertSame('invalid', $this->service->verify($user, $badId, $code));
        }
        $this->setTime(60);
        [$next, $nextCode] = $this->issued($user);
        $this->assertSame('outdated', $this->service->verify($user, $id, $code));
        $this->assertSame(0, EmailVerificationChallenge::find($user->id)->wrong_attempts);
        $this->assertSame('verified', $this->service->verify($user, $next, $nextCode));
    }

    public function test_expiry_exact_600_second_boundary_and_last_valid_second(): void
    {
        $one = $this->account(); $two = $this->account();
        [$id1, $code1] = $this->issued($one); [$id2, $code2] = $this->issued($two);
        $this->setTime(599);
        $this->assertSame('verified', $this->service->verify($one, $id1, $code1));
        $this->setTime(600);
        $before = $this->state($two);
        $this->assertSame('expired', $this->service->verify($two, $id2, $code2));
        $this->assertNull($this->service->challengeFor($two));
        $this->assertSame($before, $this->state($two));
    }

    public function test_cooldown_is_60_seconds_and_generation_replaced_exactly_once(): void
    {
        $user = $this->account(); [$id] = $this->issued($user);
        $before = $this->state($user);
        $this->setTime(59);
        $this->assertSame('throttled', $this->service->issue($user));
        $this->assertSame($before, $this->state($user));
        $this->setTime(60);
        [$next] = $this->issued($user);
        $this->assertNotSame($id, $next);
        $this->assertSame([self::EPOCH, self::EPOCH + 60], EmailVerificationChallenge::find($user->id)->issuance_history);
        Notification::assertSentToTimes($user, AccountVerifyEmailCode::class, 2);
    }

    public function test_true_rolling_window_retains_all_five_and_prunes_exact_boundary(): void
    {
        $user = $this->account();
        foreach ([0, 60, 120, 180, 240] as $offset) { $this->setTime($offset); $this->issued($user); }
        foreach ([300, 899] as $offset) { $this->setTime($offset); $this->assertSame('throttled', $this->service->issue($user)); }
        $this->setTime(900); $this->issued($user);
        $this->assertSame(array_map(fn ($s) => self::EPOCH + $s, [60, 120, 180, 240, 900]), EmailVerificationChallenge::find($user->id)->issuance_history);
        $this->setTime(959); $this->assertSame('throttled', $this->service->issue($user));
        $this->setTime(960); $this->issued($user);
        $this->assertSame(array_map(fn ($s) => self::EPOCH + $s, [120, 180, 240, 900, 960]), EmailVerificationChallenge::find($user->id)->issuance_history);
    }

    public function test_rolling_budget_survives_success_revoke_and_later_unverified_state(): void
    {
        $user = $this->account();
        foreach ([0, 60, 120, 180, 240] as $offset) { $this->setTime($offset); [$id, $code] = $this->issued($user); }
        $this->assertSame('verified', $this->service->verify($user, $id, $code));
        $user->forceFill(['email_verified_at' => null])->save();
        DB::transaction(function () use ($user) { $locked = User::whereKey($user->id)->lockForUpdate()->first(); $this->service->revokeLocked($locked); });
        $this->setTime(300);
        $this->assertSame('throttled', $this->service->issue($user));
        $this->assertCount(5, EmailVerificationChallenge::find($user->id)->issuance_history);
    }

    public function test_current_code_can_be_used_when_mail_is_disabled_or_transport_unavailable(): void
    {
        $user = $this->account(); [$id, $code] = $this->issued($user);
        config(['authentication.email_enabled' => false, 'mail.mailers.smtp.host' => null]);
        $this->assertFalse(app(AccountEmailService::class)->available());
        $this->assertTrue($this->service->ready());
        $this->assertNotNull($this->service->challengeFor($user));
        $this->assertSame('unavailable', $this->service->issue($user));
        $this->assertSame('verified', $this->service->verify($user, $id, $code));
    }

    public function test_wrong_current_email_or_another_account_cannot_verify(): void
    {
        $one = $this->account(); $two = $this->account();
        [$id1, $code1] = $this->issued($one); [$id2] = $this->issued($two);
        $this->assertSame('outdated', $this->service->verify($two, $id1, $code1));
        $this->assertSame(0, EmailVerificationChallenge::find($two->id)->wrong_attempts);
        $one->forceFill(['email' => 'changed@example.test'])->save();
        $this->assertSame('outdated', $this->service->verify($one, $id1, $code1));
        $this->assertNull($this->service->challengeFor($one));
    }

    public function test_revocation_prevents_address_a_b_a_revival_without_budget_reset(): void
    {
        $user = $this->account(); [$id, $code] = $this->issued($user); $original = $user->email;
        DB::transaction(function () use ($user) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            $this->service->revokeLocked($locked);
            $locked->forceFill(['email' => 'other@example.test'])->save();
        });
        $user->forceFill(['email' => $original])->save();
        $this->assertSame('outdated', $this->service->verify($user, $id, $code));
        $this->assertSame([self::EPOCH], EmailVerificationChallenge::find($user->id)->issuance_history);
        $this->assertSame('throttled', $this->service->issue($user));
    }

    public function test_current_key_change_invalidates_code_even_when_old_key_is_configured(): void
    {
        $user = $this->account(); [$id, $code] = $this->issued($user);
        $old = app('encrypter')->getKey();
        $next = new Encrypter(random_bytes(32), 'AES-256-CBC');
        $next->previousKeys([$old]);
        $this->app->instance('encrypter', $next);
        $this->assertTrue($this->service->ready());
        $this->assertNull($this->service->challengeFor($user));
        $this->assertSame('outdated', $this->service->verify($user, $id, $code));
        $this->assertSame(0, EmailVerificationChallenge::find($user->id)->wrong_attempts);
    }

    public function test_unusable_key_fails_ready_without_disabling_base_transport(): void
    {
        $user = $this->account();
        $this->app->instance('encrypter', new class { public function getKey(): string { return 'short'; } });
        $this->assertFalse($this->service->ready());
        $this->assertTrue(app(AccountEmailService::class)->available());
        $this->assertSame('unavailable', $this->service->issue($user));
        $this->assertSame('unavailable', $this->service->verify($user, str_repeat('a', 64), '12345678'));
        $this->assertNull($this->service->challengeFor($user));
        $this->assertDatabaseCount('email_verification_challenges', 0);
    }

    public function test_mode_failures_preserve_default_link_and_password_recovery(): void
    {
        $user = $this->account();
        foreach (['link', 'unknown', '', null] as $mode) {
            config(['authentication.email_verification_method' => $mode]);
            $this->assertTrue($this->service->ready());
            $this->assertSame('unavailable', $this->service->issue($user));
            $this->assertSame('unavailable', $this->service->verify($user, str_repeat('a', 64), '12345678'));
            $this->assertNull($this->service->challengeFor($user));
            $this->assertTrue(app(AccountEmailService::class)->available());
        }
        config(['authentication.email_verification_method' => 'link']);
        $this->assertSame('sent', app(AccountEmailService::class)->sendVerification($user));
        Notification::assertSentTo($user, AccountVerifyEmail::class);
        config(['authentication.email_verification_method' => 'unknown']);
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        Notification::assertSentTo($user, AccountPasswordReset::class);
        $this->assertDatabaseCount('email_verification_challenges', 0);
    }

    public function test_missing_optional_table_fails_code_readiness_but_revoke_and_recovery_remain_safe(): void
    {
        $user = $this->account();
        (require $this->migration)->down();
        $this->assertFalse($this->service->ready());
        $this->assertTrue(app(AccountEmailService::class)->available());
        $this->assertSame('unavailable', $this->service->issue($user));
        DB::transaction(function () use ($user) { $locked = User::whereKey($user->id)->lockForUpdate()->first(); $this->service->revokeLocked($locked); });
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        Notification::assertSentTo($user, AccountPasswordReset::class);
    }

    public function test_fresh_inactive_deleted_unsupported_and_missing_users_are_refused(): void
    {
        foreach (['inactive', 'deleted', 'missing'] as $state) {
            $user = $this->account(); [$id, $code] = $this->issued($user);
            match ($state) {
                'inactive' => User::whereKey($user->id)->update(['account_status' => 'inactive']),
                'deleted' => $user->delete(),
                'missing' => $user->forceDelete(),
            };
            $this->assertSame('outdated', $this->service->issue($user));
            $this->assertSame('outdated', $this->service->verify($user, $id, $code));
            $this->assertNull($this->service->challengeFor($user));
        }
        Event::assertNotDispatched(Verified::class);
    }

    public function test_database_refuses_unsupported_role_and_service_uses_fresh_supported_role(): void
    {
        $user = $this->account();
        try { User::whereKey($user->id)->update(['role' => 'not_a_role']); $this->fail('Unsupported persisted role must fail.'); }
        catch (QueryException $expected) { $this->assertStringContainsString('constraint', strtolower($expected->getMessage())); }
        $user->role = 'not_a_role';
        [$id, $code] = $this->issued($user);
        $this->assertSame('verified', $this->service->verify($user, $id, $code));
        $this->assertSame(User::ROLE_STUDENT, $user->fresh()->role);
    }

    public function test_all_supported_roles_can_verify_their_own_address_without_role_change(): void
    {
        foreach (User::ROLES as $role) {
            $user = $this->account(['role' => $role]); [$id, $code] = $this->issued($user);
            $this->assertSame('verified', $this->service->verify($user, $id, $code));
            $this->assertSame($role, $user->fresh()->role);
        }
        Event::assertDispatchedTimes(Verified::class, count(User::ROLES));
    }

    public function test_transport_runs_without_transaction_and_failure_consumes_budget(): void
    {
        $service = new class extends EmailVerificationCodeService {
            public int $seenLevel = -1;
            protected function deliver(User $recipient, AccountVerifyEmailCode $notification): void {
                $this->seenLevel = DB::transactionLevel();
                throw new \RuntimeException('Private simulated delivery refusal.');
            }
        };
        $user = $this->account();
        $this->assertSame('failed', $service->issue($user));
        $this->assertSame(0, $service->seenLevel);
        $row = EmailVerificationChallenge::find($user->id);
        $this->assertNull($row->code_digest);
        $this->assertSame([self::EPOCH], $row->issuance_history);
        $this->assertSame('throttled', $service->issue($user));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_real_database_reservation_refusal_returns_safe_outcome_without_row_or_mail(): void
    {
        $user = $this->account();
        DB::statement("CREATE TRIGGER code_reservation_failure BEFORE INSERT ON email_verification_challenges BEGIN SELECT RAISE(ABORT, 'fixture reservation refusal'); END");
        $this->assertSame('unavailable', $this->service->issue($user));
        $this->assertDatabaseCount('email_verification_challenges', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        Notification::assertNothingSent();
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_real_database_completion_refusal_preserves_prior_reservation_and_budget(): void
    {
        $user = $this->account(); $service = new ControlledCodeDelivery; $reserved = null;
        $service->duringSend = function () use ($user, &$reserved): void {
            $reserved = $this->state($user);
            DB::statement("CREATE TRIGGER code_completion_failure BEFORE UPDATE ON email_verification_challenges BEGIN SELECT RAISE(ABORT, 'fixture completion refusal'); END");
            throw new \RuntimeException('Fixture delivery refusal before database cleanup.');
        };
        $this->assertSame('unavailable', $service->issue($user));
        $this->assertSame($reserved, $this->state($user));
        $this->assertSame([self::EPOCH], EmailVerificationChallenge::find($user->id)->issuance_history);
        $this->assertSame('throttled', $service->issue($user));
        $this->assertSame(0, DB::transactionLevel());
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_issue_rejects_outer_transaction_before_any_write_or_notification(): void
    {
        $user = $this->account();
        DB::transaction(function () use ($user) {
            $this->assertSame('unavailable', $this->service->issue($user));
            $this->assertDatabaseCount('email_verification_challenges', 0);
            Notification::assertNothingSent();
        });
    }

    public function test_delayed_old_send_failure_never_clears_new_generation(): void
    {
        $user = $this->account();
        $service = new ControlledCodeDelivery;
        $next = null;
        $service->duringSend = function () use ($user, $service, &$next): void {
            $this->setTime(60);
            $next = $this->issued($user, $service);
            throw new \RuntimeException('Delayed old delivery failed.');
        };
        $this->assertSame('outdated', $service->issue($user));
        $this->assertSame($next[0], EmailVerificationChallenge::find($user->id)->challenge_id);
        $this->assertNotNull(EmailVerificationChallenge::find($user->id)->code_digest);
        $this->assertSame([self::EPOCH, self::EPOCH + 60], EmailVerificationChallenge::find($user->id)->issuance_history);
        $this->assertSame('verified', $service->verify($user, ...$next));
    }

    public function test_delayed_old_send_success_never_replaces_new_generation(): void
    {
        $user = $this->account(); $service = new ControlledCodeDelivery; $next = null;
        $service->duringSend = function () use ($user, $service, &$next): void {
            $this->setTime(60); $next = $this->issued($user, $service);
        };
        $this->assertSame('outdated', $service->issue($user));
        $this->assertSame($next[0], $service->challengeFor($user)['challenge_id']);
        $this->assertSame('verified', $service->verify($user, ...$next));
    }

    public function test_send_completion_cannot_revive_consumed_challenge_on_success_or_failure(): void
    {
        foreach ([false, true] as $failure) {
            $user = $this->account(); $service = new ControlledCodeDelivery;
            $service->duringSend = function (User $recipient, AccountVerifyEmailCode $notification) use ($user, $service, $failure): void {
                $id = $service->challengeFor($user)['challenge_id'];
                $code = collect($notification->toMail($recipient)->introLines)->first(fn ($line) => preg_match('/\A[0-9]{8}\z/D', $line));
                $this->assertSame('verified', $service->verify($user, $id, $code));
                if ($failure) throw new \RuntimeException('Delayed failure after consumption.');
            };
            $this->assertSame('outdated', $service->issue($user));
            $this->assertNull(EmailVerificationChallenge::find($user->id)->code_digest);
            $this->assertNotNull($user->fresh()->email_verified_at);
            $this->assertSame([self::EPOCH], EmailVerificationChallenge::find($user->id)->issuance_history);
        }
        Event::assertDispatchedTimes(Verified::class, 2);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_send_completion_after_address_change_revoke_is_outdated(): void
    {
        $user = $this->account(); $service = new ControlledCodeDelivery;
        $oldEmail = $user->email;
        $service->duringSend = function (User $recipient) use ($user, $oldEmail, $service): void {
            $this->assertSame($oldEmail, $recipient->email);
            DB::transaction(function () use ($user, $service) {
                $locked = User::whereKey($user->id)->lockForUpdate()->first();
                $service->revokeLocked($locked);
                $locked->forceFill(['email' => 'replacement@example.test'])->save();
            });
        };
        $this->assertSame('outdated', $service->issue($user));
        $this->assertNull($service->challengeFor($user));
        $this->assertNull(EmailVerificationChallenge::find($user->id)->code_digest);
        $this->assertSame([self::EPOCH], EmailVerificationChallenge::find($user->id)->issuance_history);
    }

    public function test_send_completion_after_expiry_or_account_deletion_never_revives_state(): void
    {
        foreach (['expiry', 'inactive', 'deleted', 'hard_deleted'] as $change) {
            $this->setTime(0); $user = $this->account(); $service = new ControlledCodeDelivery;
            $service->duringSend = function () use ($user, $service, $change): void {
                if ($change === 'expiry') { $this->setTime(600); return; }
                DB::transaction(function () use ($user, $service, $change) {
                    $locked = User::whereKey($user->id)->lockForUpdate()->first();
                    $service->revokeLocked($locked);
                    match ($change) {
                        'inactive' => $locked->forceFill(['account_status' => 'inactive'])->save(),
                        'deleted' => $locked->delete(),
                        'hard_deleted' => $locked->forceDelete(),
                    };
                });
            };
            $this->assertSame('outdated', $service->issue($user));
            $this->assertNull($service->challengeFor($user));
            Event::assertNotDispatched(Verified::class);
        }
    }

    public function test_five_failed_sends_still_use_true_rolling_budget(): void
    {
        $user = $this->account();
        $service = new class extends EmailVerificationCodeService {
            protected function deliver(User $recipient, AccountVerifyEmailCode $notification): void { throw new \RuntimeException('Fixture refusal.'); }
        };
        foreach ([0, 60, 120, 180, 240] as $offset) { $this->setTime($offset); $this->assertSame('failed', $service->issue($user)); }
        $this->setTime(300);
        $this->assertSame('throttled', $service->issue($user));
        $this->assertCount(5, EmailVerificationChallenge::find($user->id)->issuance_history);
        $this->assertNull(EmailVerificationChallenge::find($user->id)->code_digest);
        $this->setTime(900);
        $this->assertSame('failed', $service->issue($user));
        $this->assertSame(array_map(fn ($s) => self::EPOCH + $s, [60,120,180,240,900]), EmailVerificationChallenge::find($user->id)->issuance_history);
    }

    public function test_new_verified_event_waits_for_outer_commit_and_rollback_drops_it(): void
    {
        $user = $this->account(); [$id, $code] = $this->issued($user);
        DB::beginTransaction();
        $this->assertSame('verified', $this->service->verify($user, $id, $code));
        Event::assertNotDispatched(Verified::class);
        DB::rollBack();
        Event::assertNotDispatched(Verified::class);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNotNull(EmailVerificationChallenge::find($user->id)->code_digest);
        DB::beginTransaction();
        $this->assertSame('verified', $this->service->verify($user, $id, $code));
        Event::assertNotDispatched(Verified::class);
        DB::commit();
        Event::assertDispatchedTimes(Verified::class, 1);
    }

    public function test_real_database_audit_failure_rolls_back_consumption_and_verification(): void
    {
        $user = $this->account(); [$id, $code] = $this->issued($user); $before = $this->state($user);
        DB::statement("CREATE TRIGGER code_audit_failure BEFORE INSERT ON audit_logs WHEN NEW.action = 'account.email_verified' BEGIN SELECT RAISE(ABORT, 'fixture audit refusal'); END");
        try { $this->service->verify($user, $id, $code); $this->fail('Audit refusal must roll back.'); }
        catch (QueryException $error) { $this->assertStringContainsString('fixture audit refusal', $error->getMessage()); }
        $this->assertSame($before, $this->state($user));
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertDatabaseCount('audit_logs', 0);
        Event::assertNotDispatched(Verified::class);
    }

    public function test_challenge_read_does_not_write_or_refresh_expiry(): void
    {
        $user = $this->account(); $this->issued($user); $before = $this->state($user);
        $this->setTime(200);
        $this->assertNotNull($this->service->challengeFor($user));
        $this->assertSame($before, $this->state($user));
    }

    public function test_revocation_needs_transaction_but_not_key_mode_or_mail(): void
    {
        $user = $this->account(); $this->issued($user); $before = $this->state($user);
        config(['authentication.email_verification_method' => 'wrong', 'authentication.email_enabled' => false]);
        $this->app->instance('encrypter', new class { public function getKey(): string { return ''; } });
        try { $this->service->revokeLocked($user); $this->fail('Missing lock transaction must refuse.'); }
        catch (\LogicException $expected) { $this->assertStringContainsString('caller user lock', $expected->getMessage()); }
        DB::transaction(function () use ($user) { $locked = User::whereKey($user->id)->lockForUpdate()->first(); $this->service->revokeLocked($locked); });
        $after = $this->state($user);
        unset($before['code_digest'], $before['email_digest'], $before['updated_at'], $after['code_digest'], $after['email_digest'], $after['updated_at']);
        $this->assertSame($before, $after);
    }

    public function test_notification_has_plain_configured_navigation_and_no_signed_action(): void
    {
        $user = $this->account();
        $notice = new AccountVerifyEmailCode('00123456');
        $mail = $notice->toMail($user);
        $this->assertSame(['mail'], $notice->via($user));
        $this->assertSame('http://127.0.0.1:8387/verify-email', $mail->actionUrl);
        $this->assertStringNotContainsString('signature', $mail->actionUrl);
        $this->assertContains('00123456', $mail->introLines);
        $this->assertContains('This code expires in 10 minutes.', $mail->introLines);
        $this->assertSame(['code' => '[redacted]'], $notice->__debugInfo());
        $this->assertFalse($notice instanceof \Illuminate\Contracts\Queue\ShouldQueue);
    }

    public function test_malformed_history_fails_unavailable_without_clearing_it(): void
    {
        $user = $this->account(); [$id, $code] = $this->issued($user);
        foreach ([[self::EPOCH + 1], [self::EPOCH, self::EPOCH - 1], [(string) self::EPOCH], [true], [self::EPOCH, self::EPOCH], []] as $history) {
            DB::table('email_verification_challenges')->where('user_id', $user->id)->update(['issuance_history' => json_encode($history)]);
            $before = $this->state($user);
            $this->assertSame('unavailable', $this->service->issue($user));
            $this->assertSame('unavailable', $this->service->verify($user, $id, $code));
            $this->assertNull($this->service->challengeFor($user));
            $this->assertSame($before, $this->state($user));
        }
    }

    public function test_malformed_fixed_length_digest_is_not_silently_replaced(): void
    {
        $user = $this->account(); [$id, $code] = $this->issued($user);
        foreach (['code_digest', 'email_digest', 'challenge_id'] as $field) {
            DB::table('email_verification_challenges')->where('user_id', $user->id)->update([$field => str_repeat('G', 64)]);
            $before = $this->state($user);
            $this->assertSame('unavailable', $this->service->issue($user));
            $this->assertSame('unavailable', $this->service->verify($user, $id, $code));
            $this->assertNull($this->service->challengeFor($user));
            $this->assertSame($before, $this->state($user));
        }
    }

    public function test_database_checks_reject_partial_generation_attempt_overflow_and_json_shape(): void
    {
        $user = $this->account(); $this->issued($user);
        foreach ([['expires_at' => null], ['resend_available_at' => null], ['expires_at' => self::EPOCH + 601],
                  ['wrong_attempts' => 6], ['wrong_attempts' => 5], ['wrong_attempts' => 1.5], ['code_digest' => 'short'],
                  ['email_digest' => null], ['issuance_history' => '{}'], ['issuance_history' => 'null'],
                  ['issuance_history' => 'invalid'], ['issuance_history' => json_encode([1,2,3,4,5,6])]] as $changes) {
            try { DB::table('email_verification_challenges')->where('user_id', $user->id)->update($changes); $this->fail('Invalid shape must refuse.'); }
            catch (QueryException $error) { $this->assertTrue(in_array((string) $error->getCode(), ['23000', 'HY000'], true)); }
        }
    }

    public function test_hard_delete_cascades_operational_row_and_down_refuses_history(): void
    {
        $user = $this->account(); $this->issued($user);
        try { (require $this->migration)->down(); $this->fail('History cannot be discarded.'); }
        catch (\RuntimeException $expected) { $this->assertStringContainsString('history cannot be discarded', $expected->getMessage()); }
        $user->forceDelete();
        $this->assertDatabaseCount('email_verification_challenges', 0);
        (require $this->migration)->down();
        $this->assertFalse(Schema::hasTable('email_verification_challenges'));
    }

    public function test_additive_empty_migration_preserves_existing_records(): void
    {
        (require $this->migration)->down();
        $user = $this->account();
        $user->forceFill(['email_verified_at' => now()])->save();
        app(AuditService::class)->log('account.registered', $user, $user, ['role' => $user->role]);
        $before = [];
        foreach (Schema::getTableListing() as $table) $before[$table] = DB::table($table)->get()->map(fn ($row) => (array) $row)->all();
        (require $this->migration)->up();
        foreach ($before as $table => $rows) $this->assertSame($rows, DB::table($table)->get()->map(fn ($row) => (array) $row)->all());
        $this->assertDatabaseCount('email_verification_challenges', 0);
    }
}

class ControlledCodeDelivery extends EmailVerificationCodeService
{
    public ?\Closure $duringSend = null;

    protected function deliver(User $recipient, AccountVerifyEmailCode $notification): void
    {
        parent::deliver($recipient, $notification);
        $callback = $this->duringSend;
        $this->duringSend = null;
        if ($callback) $callback($recipient, $notification);
    }
}
