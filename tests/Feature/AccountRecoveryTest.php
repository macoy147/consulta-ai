<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountPasswordReset;
use App\Notifications\AccountVerifyEmail;
use App\Services\AccountEmailService;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'authentication.email_enabled' => true,
            'authentication.require_verified_email' => false,
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'mail.example.test',
            'mail.from.address' => 'noreply@consulta.test',
            'app.url' => 'http://localhost',
        ]);
        Mail::fake();
        Notification::fake();
    }

    public function test_recovery_uses_identical_response_for_active_missing_inactive_and_deleted_accounts(): void
    {
        $active = $this->account();
        $inactive = $this->account(['email' => 'inactive@example.test', 'account_status' => 'inactive']);
        $deleted = $this->account(['email' => 'deleted@example.test']);
        $deleted->delete();
        $statuses = [];
        foreach ([$active->email, $inactive->email, $deleted->email, 'missing@example.test'] as $email) {
            $this->from(route('password.request'))->post(route('password.email'), ['email' => $email])
                ->assertRedirect(route('password.request'))->assertSessionHasNoErrors()->assertSessionHas('status');
            $statuses[] = session('status');
        }
        $this->assertCount(1, array_unique($statuses));
        Notification::assertSentTo($active, AccountPasswordReset::class);
        Notification::assertNotSentTo($inactive, AccountPasswordReset::class);
        Notification::assertNotSentTo($deleted, AccountPasswordReset::class);
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_reset_link_supports_legacy_email_case_and_uses_configured_site_origin(): void
    {
        $user = $this->account(['email' => 'Alex.Sample@Example.Test']);
        $this->withServerVariables(['HTTP_HOST' => 'untrusted.example.test'])
            ->post(route('password.email'), ['email' => ' ALEX.SAMPLE@example.test '])->assertRedirect();
        $notice = Notification::sent($user, AccountPasswordReset::class)->sole();
        $url = $notice->toMail($user)->actionUrl;
        $this->assertStringStartsWith('http://localhost/reset-password/', $url);
        $this->assertStringNotContainsString('untrusted', $url);
        $stored = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        $this->assertNotSame($notice->token, $stored->token);
        $this->assertTrue(Hash::check($notice->token, $stored->token));
    }

    public function test_reset_changes_only_credentials_rotates_remember_token_and_consumes_token(): void
    {
        $user = $this->account(['remember_token' => 'previous-remember-token']);
        $token = Password::broker()->createToken($user);
        $this->withSession(['old_marker' => 'remove']);
        $oldSession = session()->getId();
        $this->reset($user, $token)->assertRedirect(route('login'))->assertSessionHas('status')->assertSessionMissing('old_marker');
        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('new-password123', $fresh->password));
        $this->assertNotSame('previous-remember-token', $fresh->remember_token);
        $this->assertNotSame($oldSession, session()->getId());
        $this->assertSame('active', $fresh->account_status);
        $this->assertSame(User::ROLE_STUDENT, $fresh->role);
        $this->assertNull($fresh->email_verified_at);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.password_reset', 'subject_id' => $user->id]);
        $this->reset($user, $token, 'another-password123')->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('new-password123', $user->fresh()->password));
        $audit = DB::table('audit_logs')->first();
        $this->assertStringNotContainsString($token, json_encode($audit));
        $this->assertStringNotContainsString('new-password123', json_encode($audit));
    }

    public function test_expired_token_wrong_token_and_wrong_account_cannot_change_passwords(): void
    {
        $user = $this->account();
        $other = $this->account(['email' => 'other@example.test']);
        $token = Password::broker()->createToken($user);
        $original = $user->password;
        $this->reset($other, $token)->assertSessionHasErrors('email');
        $this->reset($user, str_repeat('a', 64))->assertSessionHasErrors('email');
        $this->travel(61)->minutes();
        $this->reset($user, $token)->assertSessionHasErrors('email');
        $this->assertSame($original, $user->fresh()->password);
        $this->assertTrue(Hash::check('password123', $other->fresh()->password));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_disabled_or_deleted_account_cannot_use_previously_issued_token(): void
    {
        foreach (['inactive', 'deleted'] as $index => $status) {
            $user = $this->account(['email' => "restricted{$index}@example.test"]);
            $token = Password::broker()->createToken($user);
            $hash = $user->password;
            if ($status === 'deleted') $user->delete();
            else $user->update(['account_status' => 'inactive']);
            $this->reset($user, $token)->assertSessionHasErrors('email');
            $this->assertSame($hash, User::withTrashed()->findOrFail($user->id)->password);
        }
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_reset_audit_failure_rolls_back_password_and_keeps_token_valid(): void
    {
        $user = $this->account();
        $token = Password::broker()->createToken($user);
        $original = $user->password;
        $this->mock(AuditService::class)->shouldReceive('log')->once()->andThrow(new \RuntimeException('Test audit failure'));
        $this->reset($user, $token)->assertStatus(500);
        $this->assertSame($original, $user->fresh()->password);
        $this->assertTrue(Password::broker()->tokenExists($user, $token));
    }

    public function test_reset_rejects_unsafe_passwords_without_flashing_secrets(): void
    {
        $user = $this->account();
        $token = Password::broker()->createToken($user);
        foreach ([['array'], str_repeat('a', 73), str_repeat('é', 40), "unsafe\0password"] as $password) {
            $this->post(route('password.update'), [
                'email' => $user->email, 'token' => $token,
                'password' => $password, 'password_confirmation' => $password,
            ])->assertSessionHasErrors('password')
                ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
            $this->assertNull(session('_old_input.token'));
        }
        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
    }

    public function test_unconfigured_mail_is_honest_and_does_not_create_tokens_or_enable_verification_policy(): void
    {
        $user = $this->account();
        config(['authentication.require_verified_email' => false]);
        foreach (['log', 'array'] as $mailer) {
            config(['mail.default' => $mailer]);
            $this->get(route('password.request'))->assertOk()->assertSee('currently unavailable')->assertSee('disabled', false);
            $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors('email');
            $this->assertFalse(app(AccountEmailService::class)->verificationRequired());
        }
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->get(route('verification.notice'))->assertOk()->assertSee('Pending email verification')->assertSee('currently unavailable');
        $this->post(route('verification.send'))->assertSessionHas('status', 'Email verification is currently unavailable. Contact administration.');
        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_explicit_verification_policy_stays_enforced_during_delivery_outage(): void
    {
        $user = $this->account();
        config(['authentication.require_verified_email' => true, 'mail.default' => 'log']);
        $this->assertTrue(app(AccountEmailService::class)->verificationRequired());
        $this->actingAs($user)->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('currently unavailable');
        $this->get(route('profile.edit'))->assertOk();
        $user->markEmailAsVerified();
        $this->actingAs($user->fresh())->get(route('dashboard.redirect'))->assertRedirect(route('student.dashboard'));
        $this->post(route('logout'))->assertRedirect(route('landing'));
        Notification::assertNothingSent();
    }

    public function test_unknown_delivery_transport_and_missing_sender_are_unavailable(): void
    {
        config(['mail.default' => 'failover']);
        $this->assertFalse(app(AccountEmailService::class)->available());
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hello@example.com']);
        $this->assertFalse(app(AccountEmailService::class)->available());
        config(['mail.from.address' => 'noreply@consulta.test', 'authentication.email_enabled' => false]);
        $this->assertFalse(app(AccountEmailService::class)->available());
    }

    public function test_recovery_is_limited_by_ip_and_normalized_account(): void
    {
        $user = $this->account();
        for ($i = 0; $i < 4; $i++) {
            $this->travel(61)->seconds();
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($i + 1)])
                ->post(route('password.email'), ['email' => ' ALEX.SAMPLE@EXAMPLE.TEST '])->assertRedirect();
        }
        Notification::assertSentToTimes($user, AccountPasswordReset::class, 3);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55']);
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('password.email'), ['email' => "missing{$i}@example.test"])->assertRedirect();
        }
        $this->post(route('password.email'), ['email' => 'final@example.test'])->assertStatus(429);
    }

    public function test_verification_requires_matching_account_signed_hash_and_nonexpired_link(): void
    {
        $user = $this->account();
        $other = $this->account(['email' => 'other@example.test']);
        $url = $this->verificationUrl($user);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->flushSession();
        $this->actingAs($user)->get(str_replace('hash=', 'invalid=', $url).'x')->assertForbidden();
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => str_repeat('a', 40)], absolute: false))->assertForbidden();
        $this->travel(61)->minutes();
        $this->get($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_verified_timestamp_and_audit_are_written_once_without_changing_role_or_status(): void
    {
        $user = $this->account();
        $url = $this->verificationUrl($user);
        $this->actingAs($user)->get($url)->assertRedirect(route('verification.notice'));
        $timestamp = $user->fresh()->email_verified_at;
        $this->assertNotNull($timestamp);
        $this->travel(1)->minutes();
        $this->actingAs($user->fresh())->get($url)->assertRedirect(route('verification.notice'));
        $this->assertTrue($timestamp->equalTo($user->fresh()->email_verified_at));
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertSame(User::ROLE_STUDENT, $user->fresh()->role);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.email_verified', 'subject_id' => $user->id]);
    }

    public function test_old_email_link_is_invalid_after_email_changes(): void
    {
        $user = $this->account();
        $url = $this->verificationUrl($user);
        $user->update(['email' => 'changed@example.test']);
        $this->actingAs($user->fresh())->get($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verification_audit_failure_rolls_back_timestamp(): void
    {
        $user = $this->account();
        $this->mock(AuditService::class)->shouldReceive('log')->once()->andThrow(new \RuntimeException('Test audit failure'));
        $this->actingAs($user)->get($this->verificationUrl($user))->assertStatus(500);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_signed_verification_cannot_reactivate_disabled_account(): void
    {
        $user = $this->account(['account_status' => 'inactive']);
        $this->actingAs($user)->get($this->verificationUrl($user))->assertRedirect(route('login'));
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame('inactive', $user->fresh()->account_status);
    }

    public function test_resend_is_limited_and_link_uses_configured_origin(): void
    {
        $user = $this->account();
        $this->actingAs($user)->from(route('verification.notice'))->post(route('verification.send'))->assertSessionHas('status', 'Verification email sent.');
        $this->post(route('verification.send'))->assertSessionHas('status', 'Please wait one minute before requesting another verification email.');
        Notification::assertSentToTimes($user, AccountVerifyEmail::class, 1);
        $url = Notification::sent($user, AccountVerifyEmail::class)->sole()->toMail($user)->actionUrl;
        $this->assertStringStartsWith('http://localhost/verify-email/', $url);
        $this->assertStringContainsString('expires=', $url);
        $this->assertStringContainsString('signature=', $url);
        $this->travel(61)->seconds();
        $this->post(route('verification.send'))->assertSessionHas('status', 'Verification email sent.');
        Notification::assertSentToTimes($user, AccountVerifyEmail::class, 2);
    }

    public function test_verification_enforcement_is_explicit_preserves_profile_logout_and_stops_after_verifying(): void
    {
        $user = $this->account();
        config(['authentication.require_verified_email' => true]);
        $this->actingAs($user)->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('profile.edit'))->assertOk();
        $this->get($this->verificationUrl($user))->assertRedirect(route('verification.notice'));
        $this->actingAs($user->fresh())->get(route('dashboard.redirect'))->assertRedirect(route('student.dashboard'));
        $this->post(route('logout'))->assertRedirect(route('landing'));
        $this->assertGuest();
    }

    public function test_registration_with_configured_verification_keeps_unverified_user_out_of_workflows(): void
    {
        config(['authentication.require_verified_email' => true]);
        $this->post(route('register.submit'), [
            'name' => 'Taylor Sample', 'school_id_number' => '20000009', 'email' => 'taylor@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123', 'role' => User::ROLE_ADMIN,
        ])->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'taylor@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_STUDENT, $user->role);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, AccountVerifyEmail::class);
        $this->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_mail_failure_is_generic_for_recovery_and_preserves_registration_for_retry(): void
    {
        $user = $this->account();
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('SECRET transport password'));
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect()->assertSessionHas('status');
        $this->assertStringNotContainsString('SECRET', session('status'));
        config(['authentication.require_verified_email' => true]);
        $this->post(route('register.submit'), [
            'name' => 'Taylor Sample', 'school_id_number' => '20000009', 'email' => 'taylor@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('verification.notice'))->assertSessionHas('status', 'The verification email could not be sent. Try again from your profile.');
        $this->assertDatabaseHas('users', ['email' => 'taylor@example.test', 'email_verified_at' => null]);
    }

    public function test_previous_authenticated_session_is_rejected_after_password_reset(): void
    {
        $user = $this->account();
        $oldHash = $user->password;
        $token = Password::broker()->createToken($user);
        $this->reset($user, $token)->assertRedirect(route('login'));
        $this->actingAs($user->fresh())->withSession(['password_hash_web' => $oldHash])
            ->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_authentication_pages_are_private_and_do_not_echo_reset_secrets_as_status(): void
    {
        $this->get(route('password.request'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('password.reset', ['token' => str_repeat('a', 64), 'email' => 'alex@example.test']))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('type="password"', false);
        $this->get(route('verification.notice'))->assertRedirect(route('login'));
    }

    public function test_guest_verification_link_resumes_after_login(): void
    {
        $user = $this->account();
        $url = $this->verificationUrl($user);
        $this->get($url)->assertRedirect(route('login'));
        $intended = session('url.intended');
        $this->post(route('login.submit'), ['email' => $user->email, 'password' => 'password123'])
            ->assertRedirect($intended);
        $this->get($url)->assertRedirect(route('verification.notice'));
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_profile_password_change_revokes_reset_link_and_keeps_current_session_usable(): void
    {
        $user = $this->account(['remember_token' => 'old-token']);
        $oldHash = $user->password;
        $token = Password::broker()->createToken($user);
        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.password.update'), [
            'current_password' => 'password123', 'password' => 'UpdatedPassword9',
            'password_confirmation' => 'UpdatedPassword9',
        ])->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
        $this->assertNotSame('old-token', $user->fresh()->remember_token);
        $this->get(route('profile.edit'))->assertOk();
        $this->actingAs($user->fresh())->withSession(['password_hash_web' => $oldHash])
            ->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_resetting_one_account_does_not_revoke_another_accounts_session(): void
    {
        $user = $this->account();
        $other = $this->account(['email' => 'other@example.test', 'password' => 'anotherPassword9']);
        $otherHash = $other->password;
        $this->reset($user, Password::broker()->createToken($user))->assertRedirect(route('login'));
        $this->actingAs($other)->withSession(['password_hash_web' => $otherHash])->get(route('profile.edit'))->assertOk();
        $this->assertAuthenticatedAs($other);
    }

    private function account(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['email' => 'alex.sample@example.test', 'password' => 'password123', 'account_status' => 'active', 'role' => User::ROLE_STUDENT]);
    }

    private function reset(User $user, string $token, string $password = 'new-password123')
    {
        return $this->post(route('password.update'), ['email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password]);
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false);
    }
}
