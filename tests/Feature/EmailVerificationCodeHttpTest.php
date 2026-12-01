<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountPasswordReset;
use App\Notifications\AccountVerifyEmail;
use App\Notifications\AccountVerifyEmailCode;
use App\Services\AccountEmailService;
use App\Services\EmailVerificationCodeService;
use App\Services\ManagedAccountService;
use Illuminate\Support\Facades\{Auth, DB, Notification, Schema, URL};
use Tests\TestCase;

class EmailVerificationCodeHttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(0, DB::transactionLevel());
        // Each application owns an in-memory fixture; SMTP cannot run inside a wrapping transaction.
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        config(['authentication.email_verification_method' => 'code', 'authentication.email_enabled' => true,
            'authentication.require_verified_email' => true, 'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'mail.fixture.example.test', 'mail.from.address' => 'noreply@example.test',
            'app.url' => 'http://localhost']);
        Notification::fake();
    }

    private function account(array $attributes = []): User
    {
        return User::factory()->create(['email' => 'code.'.bin2hex(random_bytes(5)).'@example.test',
            'institutional_id' => (string) random_int(10000000, 99999999), 'email_verified_at' => null, ...$attributes]);
    }

    private function issued(User $user): array
    {
        $this->assertSame('sent', app(AccountEmailService::class)->sendVerification($user));
        $notice = Notification::sent($user, AccountVerifyEmailCode::class)->last();
        $this->assertNotNull($notice);
        $code = collect($notice->toMail($user)->introLines)
            ->first(fn ($line) => is_string($line) && preg_match('/\A[0-9]{8}\z/', $line));
        $this->assertMatchesRegularExpression('/\A[0-9]{8}\z/', $code);
        return ['challenge_id' => app(EmailVerificationCodeService::class)->challengeFor($user)['challenge_id'],
            'verification_code' => $code];
    }

    private function state(User $user): array
    {
        return (array) DB::table('email_verification_challenges')->where('user_id', $user->id)->first();
    }

    private function revision(User $user): string
    {
        return app(ManagedAccountService::class)->revision($user->fresh());
    }

    public function test_configured_method_dispatches_code_and_preserves_explicit_link_mode(): void
    {
        $codeUser = $this->account();
        $this->actingAs($codeUser)->from(route('verification.notice'))->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))->assertSessionHas('status', 'Verification email sent.');
        Notification::assertSentTo($codeUser, AccountVerifyEmailCode::class);
        Notification::assertNotSentTo($codeUser, AccountVerifyEmail::class);
        config(['authentication.email_verification_method' => 'link']);
        $linkUser = $this->account();
        $this->actingAs($linkUser)->post(route('verification.send'))->assertRedirect();
        Notification::assertSentTo($linkUser, AccountVerifyEmail::class);
        Notification::assertNotSentTo($linkUser, AccountVerifyEmailCode::class);
        $this->assertDatabaseCount('email_verification_challenges', 1);
        $this->get(route('verification.notice'))->assertOk()->assertSee('Send verification email')
            ->assertDontSee('name="verification_code"', false);
        $fixturePolicy = require base_path('config/authentication.php');
        $this->assertSame('link', $fixturePolicy['email_verification_method']);
    }

    public function test_form_is_private_blank_and_generation_bound_without_storage_secrets(): void
    {
        $user = $this->account();
        $payload = $this->issued($user);
        $state = $this->state($user);
        $this->actingAs($user)->withSession(['_old_input' => ['verification_code' => $payload['verification_code']]])
            ->get(route('verification.notice'))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private')->assertSee('name="challenge_id"', false)
            ->assertSee($payload['challenge_id'])->assertSee('autocomplete="one-time-code"', false)
            ->assertSee('5 attempts remaining')->assertDontSee('value="'.$payload['verification_code'].'"', false)
            ->assertDontSee($state['code_digest'])->assertDontSee($state['email_digest']);
        $this->assertSame($state, $this->state($user));
    }

    public function test_valid_code_verifies_only_current_account_and_does_not_change_role_or_status(): void
    {
        $user = $this->account();
        $other = $this->account();
        $payload = $this->issued($user);
        $history = $this->state($user)['issuance_history'];
        $this->actingAs($user)->post(route('verification.code'), $payload)->assertRedirect(route('verification.notice'))
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Your email is verified.')
            ->assertSessionMissing('_old_input.verification_code');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
        $this->assertSame($user->role, $user->fresh()->role);
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertSame($history, $this->state($user)['issuance_history']);
        $this->assertNull($this->state($user)['code_digest']);
        $this->post(route('verification.code'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'account.email_verified')->count());
        $audit = json_encode(DB::table('audit_logs')->get());
        $this->assertStringNotContainsString($payload['verification_code'], $audit);
        $this->assertStringNotContainsString($payload['challenge_id'], $audit);
    }

    public function test_code_cannot_verify_another_users_form_or_spend_their_attempts(): void
    {
        $owner = $this->account();
        $other = $this->account();
        $payload = $this->issued($owner);
        $this->issued($other);
        $beforeOwner = $this->state($owner);
        $beforeOther = $this->state($other);
        $this->actingAs($other)->post(route('verification.code'), $payload)->assertSessionHasErrors('verification_code');
        $this->assertSame($beforeOwner, $this->state($owner));
        $this->assertSame($beforeOther, $this->state($other));
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    public function test_wrong_code_persists_attempt_without_flashing_value(): void
    {
        $user = $this->account();
        $payload = $this->issued($user);
        $wrong = $payload['verification_code'] === '00000000' ? '11111111' : '00000000';
        $this->actingAs($user)->post(route('verification.code'), [...$payload, 'verification_code' => $wrong])
            ->assertSessionHasErrors('verification_code')->assertSessionMissing('_old_input.verification_code');
        $this->assertSame(1, $this->state($user)['wrong_attempts']);
        $this->get(route('verification.notice'))->assertSee('4 attempts remaining')->assertDontSee('value="'.$wrong.'"', false);
    }

    public function test_malformed_unicode_array_and_oversized_codes_do_not_spend_guesses(): void
    {
        $user = $this->account();
        $payload = $this->issued($user);
        $before = $this->state($user);
        foreach (['1234567', '123456789', '１２３４５６７８', '1234e678', ['12345678'], ''] as $code) {
            $this->actingAs($user)->post(route('verification.code'), [...$payload, 'verification_code' => $code])
                ->assertSessionHasErrors('verification_code')->assertSessionMissing('_old_input.verification_code');
        }
        $this->assertSame($before, $this->state($user));
    }

    public function test_production_route_throttle_limits_invalid_requests_without_challenge_writes(): void
    {
        $user = $this->account();
        $payload = $this->issued($user);
        $before = $this->state($user);
        $this->actingAs($user);
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('verification.code'), [...$payload, 'verification_code' => 'x'])->assertRedirect();
        }
        $this->post(route('verification.code'), $payload)->assertStatus(429);
        $this->assertSame($before, $this->state($user));
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_global_validation_handler_never_flashes_a_code_on_another_form(): void
    {
        $this->from(route('login'))->post(route('login'), ['email' => 'invalid-address',
            'password' => 'fictional-password', 'verification_code' => '00123456'])
            ->assertSessionHasErrors('email')->assertSessionMissing('_old_input.verification_code')
            ->assertSessionMissing('_old_input.password');
        $this->assertDatabaseCount('email_verification_challenges', 0);
    }

    public function test_guest_inactive_and_stale_password_sessions_cannot_use_code_route(): void
    {
        $user = $this->account();
        $payload = $this->issued($user);
        $before = $this->state($user);
        $this->post(route('verification.code'), $payload)->assertRedirect(route('login'));
        $user->forceFill(['account_status' => 'inactive'])->save();
        $this->actingAs($user)->post(route('verification.code'), $payload)->assertRedirect(route('login'));
        $user->forceFill(['account_status' => 'active'])->save();
        $this->actingAs($user)->withSession(['password_hash_web' => 'obsolete-password-hash'])
            ->post(route('verification.code'), $payload)->assertRedirect(route('login'));
        $this->assertSame($before, $this->state($user));
    }

    public function test_existing_code_remains_usable_during_mail_outage_but_unverified_workflows_stay_gated(): void
    {
        $user = $this->account();
        $payload = $this->issued($user);
        config(['authentication.email_enabled' => false]);
        $this->actingAs($user)->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('Verification email is currently unavailable.')
            ->assertSee('name="verification_code"', false)->assertSee('Verify email');
        $this->post(route('verification.send'))->assertSessionHas('status', 'Email verification is currently unavailable. Contact administration.');
        $this->post(route('verification.code'), $payload)->assertSessionHasNoErrors();
        // A browser's next request hydrates the updated user instead of the test guard's cached instance.
        $this->actingAs($user->fresh())->get(route('student.dashboard'))->assertOk();
    }

    public function test_unrecognized_method_refuses_verification_without_disabling_password_recovery(): void
    {
        config(['authentication.email_verification_method' => 'unknown']);
        $user = $this->account();
        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('status', 'Email verification is currently unavailable. Contact administration.');
        $this->get(route('verification.notice'))->assertOk()->assertDontSee('name="verification_code"', false);
        $this->assertDatabaseCount('email_verification_challenges', 0);
        $this->assertTrue(app(AccountEmailService::class)->available());
        Auth::logout();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        Notification::assertSentTo($user, AccountPasswordReset::class);
    }

    public function test_missing_code_table_has_a_controlled_unavailable_form_and_link_mode_still_works(): void
    {
        Schema::drop('email_verification_challenges');
        $user = $this->account();
        $this->actingAs($user)->get(route('verification.notice'))->assertOk()->assertSee('currently unavailable');
        $this->post(route('verification.send'))->assertSessionHas('status', 'Email verification is currently unavailable. Contact administration.');
        config(['authentication.email_verification_method' => 'link']);
        $this->post(route('verification.send'))->assertSessionHas('status', 'Verification email sent.');
        Notification::assertSentTo($user, AccountVerifyEmail::class);
    }

    public function test_registration_sends_code_without_self_granting_role_or_verification(): void
    {
        $this->post(route('register'), ['name' => 'Fictional Code Student', 'school_id_number' => '98765432',
            'email' => 'new.code@example.test', 'password' => 'registration-pass123',
            'password_confirmation' => 'registration-pass123', 'role' => User::ROLE_ADMIN,
            'email_verified_at' => now()->toDateTimeString()])->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'new.code@example.test')->sole();
        $this->assertSame(User::ROLE_STUDENT, $user->role);
        $this->assertSame('active', $user->account_status);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, AccountVerifyEmailCode::class);
        $this->assertDatabaseCount('email_verification_challenges', 1);
        $this->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_admin_email_a_b_a_revokes_code_without_resetting_budget(): void
    {
        $user = $this->account();
        $admin = $this->account(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $payload = $this->issued($user);
        $history = $this->state($user)['issuance_history'];
        $originalEmail = $user->email;
        foreach (['changed.code@example.test', $originalEmail] as $email) {
            $this->actingAs($admin)->put(route('admin.users.update', $user), ['name' => $user->name,
                'institutional_id' => $user->institutional_id, 'email' => $email,
                'account_revision' => $this->revision($user)])->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertSame($history, $this->state($user)['issuance_history']);
        $this->assertNull($this->state($user)['code_digest']);
        $this->actingAs($user->fresh())->withSession(['password_hash_web' => $user->fresh()->password])
            ->post(route('verification.code'), $payload)->assertSessionHasErrors('verification_code');
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame('throttled', app(AccountEmailService::class)->sendVerification($user->fresh()));
    }

    public function test_admin_deactivate_reactivate_and_delete_revoke_without_budget_reset(): void
    {
        $user = $this->account();
        $admin = $this->account(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $payload = $this->issued($user);
        $history = $this->state($user)['issuance_history'];
        $this->actingAs($admin);
        for ($i = 0; $i < 2; $i++) {
            $this->post(route('admin.users.toggle', $user), ['account_revision' => $this->revision($user)])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertNull($this->state($user)['code_digest']);
        $this->assertSame($history, $this->state($user)['issuance_history']);
        $this->delete(route('admin.users.destroy', $user), ['account_revision' => $this->revision($user)])
            ->assertSessionHasNoErrors();
        $this->assertSoftDeleted($user);
        $this->assertSame($history, $this->state($user)['issuance_history']);
        $this->assertSame('outdated', app(EmailVerificationCodeService::class)->verify($user, $payload['challenge_id'], $payload['verification_code']));
    }

    public function test_signed_link_remains_compatible_and_consumes_optional_code(): void
    {
        $user = $this->account();
        $payload = $this->issued($user);
        $history = $this->state($user)['issuance_history'];
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(),
            ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);
        $this->actingAs($user)->get($url)->assertRedirect(route('verification.notice'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNull($this->state($user)['code_digest']);
        $this->assertSame($history, $this->state($user)['issuance_history']);
        $this->get($url)->assertRedirect();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'account.email_verified')->count());
    }
}
