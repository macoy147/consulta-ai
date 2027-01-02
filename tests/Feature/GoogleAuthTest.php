<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        config([
            'services.google' => [
                'enabled' => true,
                'client_id' => 'test-client-id.apps.googleusercontent.com',
                'client_secret' => 'test-client-secret',
                'redirect' => 'http://127.0.0.1:8002/auth/google/callback',
                'allowed_domains' => [],
            ],
            'authentication.require_verified_email' => true,
            'authentication.email_enabled' => true,
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'mail.fixture.example.test',
            'mail.from.address' => 'noreply@example.test',
        ]);
        Notification::fake();
    }

    public function test_redirect_returns_clean_error_when_google_not_configured(): void
    {
        config(['services.google.client_id' => '']);

        $this->get(route('auth.google.redirect'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
    }

    public function test_callback_handles_oauth_cancellation_and_invalid_state_without_500(): void
    {
        $this->get(route('auth.google.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get(route('auth.google.callback', ['code' => 'expired-code']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.google_login_rejected']);
    }

    public function test_callback_logs_unexpected_provider_transport_errors_and_redirects_cleanly(): void
    {
        Log::spy();

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andThrow(new \RuntimeException('cURL error 60: SSL certificate problem'));
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'Google OAuth callback failed.'
                && ($context['exception'] ?? null) === \RuntimeException::class
                && str_contains((string) ($context['message'] ?? ''), 'cURL error 60'));

        $audit = DB::table('audit_logs')
            ->where('action', 'account.google_login_rejected')
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame('provider_error', json_decode((string) $audit->facts, true)['rejection_reason'] ?? null);
    }

    public function test_callback_rejects_unverified_google_email(): void
    {
        $this->mockGoogleCallback(
            sub: 'google-sub-unverified',
            email: 'unverified@gmail.com',
            name: 'Unverified Person',
            emailVerified: false,
        );

        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.google_login_rejected']);
    }

    public static function allRoles(): array
    {
        return [
            [User::ROLE_STUDENT, 'student'],
            [User::ROLE_FACULTY, 'faculty'],
            [User::ROLE_DEAN, 'dean'],
            [User::ROLE_GUIDANCE_SAO, 'guidance'],
            [User::ROLE_ADMIN, 'admin'],
        ];
    }

    #[DataProvider('allRoles')]
    public function test_pre_provisioned_roles_link_google_and_route_to_assigned_dashboard(string $role, string $prefix): void
    {
        $user = User::factory()->create([
            'email' => "{$prefix}.member@uclm.edu.ph",
            'role' => $role,
            'account_status' => 'active',
            'email_verified_at' => null,
        ]);
        $user->forceFill([
            'google_sub' => null,
            'auth_provider' => 'google',
            'has_local_password' => false,
        ])->save();

        $this->mockGoogleCallback(
            sub: "google-sub-{$prefix}",
            email: "  {$prefix}.MEMBER@UCLM.EDU.PH ",
            name: $user->name,
            emailVerified: true,
        );

        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('dashboard.redirect'))
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
        $fresh = $user->fresh();
        $this->assertSame("google-sub-{$prefix}", $fresh->google_sub);
        $this->assertNotNull($fresh->google_linked_at);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertNotNull($fresh->last_login_at);
        $this->assertSame('google', $fresh->auth_provider);
        $this->assertFalse($fresh->has_local_password);

        $this->get(route('dashboard.redirect'))->assertRedirect(route("{$prefix}.dashboard"));
        $this->get(route("{$prefix}.dashboard"))->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'account.google_linked', 'subject_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.login_succeeded', 'subject_id' => $user->id]);
    }

    public function test_returning_linked_user_signs_in_by_google_sub_and_blocks_inactive_or_deleted(): void
    {
        $active = User::factory()->create([
            'email' => 'returning.faculty@uclm.edu.ph',
            'role' => User::ROLE_FACULTY,
            'account_status' => 'active',
            'email_verified_at' => now(),
        ]);
        $active->forceFill([
            'google_sub' => 'sub-active-fac',
            'google_linked_at' => now()->subDay(),
            'auth_provider' => 'google',
            'has_local_password' => false,
        ])->save();

        $this->mockGoogleCallback('sub-active-fac', 'returning.faculty@uclm.edu.ph', $active->name, true);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('dashboard.redirect'));
        $this->assertAuthenticatedAs($active);

        $this->post(route('logout'));

        $active->forceFill(['account_status' => 'inactive'])->save();
        $this->mockGoogleCallback('sub-active-fac', 'returning.faculty@uclm.edu.ph', $active->name, true);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();

        $active->forceFill(['account_status' => 'active'])->save();
        $active->delete();
        $this->mockGoogleCallback('sub-active-fac', 'returning.faculty@uclm.edu.ph', $active->name, true);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_callback_rejects_google_sub_conflict_on_already_linked_email(): void
    {
        $user = User::factory()->create([
            'email' => 'dean@uclm.edu.ph',
            'role' => User::ROLE_DEAN,
            'account_status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->forceFill([
            'google_sub' => 'original-sub-1',
            'google_linked_at' => now()->subDay(),
            'auth_provider' => 'google',
            'has_local_password' => false,
        ])->save();

        $this->mockGoogleCallback('different-sub-2', 'dean@uclm.edu.ph', 'Impostor', true);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        $this->assertSame('original-sub-1', $user->fresh()->google_sub);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.google_conflict', 'subject_id' => $user->id]);
    }

    public function test_unverified_local_account_neutralizes_unverified_password_and_enforces_domain_allowlist(): void
    {
        config(['services.google.allowed_domains' => ['uclm.edu.ph']]);

        $blockedLocal = User::factory()->create([
            'email' => 'outsider@gmail.com',
            'password' => Hash::make('AttackerPass123'),
            'email_verified_at' => null,
        ]);

        $this->mockGoogleCallback('sub-outsider', 'outsider@gmail.com', 'Outsider', true);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertNull($blockedLocal->fresh()->google_sub);
        $this->assertNull($blockedLocal->fresh()->email_verified_at);

        $victim = User::factory()->create([
            'email' => 'victim@uclm.edu.ph',
            'password' => Hash::make('AttackerPass123'),
            'email_verified_at' => null,
        ]);

        $this->mockGoogleCallback('sub-victim', 'victim@uclm.edu.ph', 'Real Victim', true);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('dashboard.redirect'));

        $this->assertAuthenticatedAs($victim);
        $fresh = $victim->fresh();
        $this->assertSame('sub-victim', $fresh->google_sub);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertFalse($fresh->has_local_password);
        $this->assertSame('google', $fresh->auth_provider);
        $this->assertFalse(Hash::check('AttackerPass123', $fresh->password));
    }

    public function test_verified_local_account_links_google_as_hybrid_preserving_password(): void
    {
        $user = User::factory()->create([
            'email' => 'verified.faculty@uclm.edu.ph',
            'role' => User::ROLE_FACULTY,
            'password' => Hash::make('KeepMyPass123'),
            'email_verified_at' => now()->subDay(),
        ]);

        $this->mockGoogleCallback('sub-hybrid-fac', 'verified.faculty@uclm.edu.ph', $user->name, true);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('dashboard.redirect'));

        $fresh = $user->fresh();
        $this->assertSame('sub-hybrid-fac', $fresh->google_sub);
        $this->assertSame('hybrid', $fresh->auth_provider);
        $this->assertTrue($fresh->has_local_password);
        $this->assertTrue(Hash::check('KeepMyPass123', $fresh->password));
    }

    public function test_new_google_user_respects_domain_allowlist_and_completes_student_onboarding(): void
    {
        config(['services.google.allowed_domains' => ['uclm.edu.ph']]);

        $this->mockGoogleCallback('sub-new-blocked', 'student@gmail.com', 'Blocked Student', true);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.google_domain_rejected']);

        config(['services.google.allowed_domains' => []]);
        $this->mockGoogleCallback('sub-new-student', 'Fresh.Student@gmail.com', 'Fresh Student', true);

        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('auth.google.onboarding'));

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);

        $this->get(route('auth.google.onboarding'))
            ->assertOk()
            ->assertSee('fresh.student@gmail.com');

        $this->post(route('auth.google.onboarding.store'), [
            'name' => 'Fresh Student',
            'school_id_number' => '20269901',
            'role' => User::ROLE_ADMIN,
        ])->assertRedirect(route('student.dashboard'))
            ->assertSessionHasNoErrors();

        $created = User::where('email', 'fresh.student@gmail.com')->sole();
        $this->assertAuthenticatedAs($created);
        $this->assertSame(User::ROLE_STUDENT, $created->role);
        $this->assertSame('20269901', $created->institutional_id);
        $this->assertSame('sub-new-student', $created->google_sub);
        $this->assertSame('google', $created->auth_provider);
        $this->assertFalse($created->has_local_password);
        $this->assertNotNull($created->email_verified_at);
        $this->assertDatabaseCount('student_profiles', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.registered_google', 'subject_id' => $created->id]);

        $this->get(route('student.dashboard'))->assertOk();
        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_onboarding_rejects_duplicate_student_id_expired_session_and_replayed_google_sub(): void
    {
        $existing = User::factory()->create(['institutional_id' => '20261111']);
        $existing->delete();

        $this->withSession([
            'google_pending_registration' => [
                'google_sub' => 'sub-dup-check',
                'email' => 'dup.student@gmail.com',
                'name' => 'Dup Student',
                'avatar' => null,
                'expires_at' => now()->addMinutes(10)->timestamp,
            ],
        ])->post(route('auth.google.onboarding.store'), [
            'name' => 'Dup Student',
            'school_id_number' => '20261111',
        ])->assertSessionHasErrors('school_id_number');
        $this->assertGuest();

        $this->withSession([
            'google_pending_registration' => [
                'google_sub' => 'sub-expired',
                'email' => 'expired@gmail.com',
                'name' => 'Expired Student',
                'avatar' => null,
                'expires_at' => now()->subMinute()->timestamp,
            ],
        ])->post(route('auth.google.onboarding.store'), [
            'name' => 'Expired Student',
            'school_id_number' => '20262222',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $alreadyLinked = User::factory()->create(['institutional_id' => '20263333']);
        $alreadyLinked->forceFill(['google_sub' => 'sub-already-used'])->save();

        $this->withSession([
            'google_pending_registration' => [
                'google_sub' => 'sub-already-used',
                'email' => 'replay@gmail.com',
                'name' => 'Replay Student',
                'avatar' => null,
                'expires_at' => now()->addMinutes(10)->timestamp,
            ],
        ])->post(route('auth.google.onboarding.store'), [
            'name' => 'Replay Student',
            'school_id_number' => '20264444',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_onboarding_cancel_clears_pending_session_and_returns_to_login(): void
    {
        $this->withSession([
            'google_pending_registration' => [
                'google_sub' => 'sub-cancel',
                'email' => 'cancel@gmail.com',
                'name' => 'Cancel Student',
                'avatar' => null,
                'expires_at' => now()->addMinutes(10)->timestamp,
            ],
        ])->post(route('auth.google.onboarding.cancel'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('google_pending_registration');
    }

    public function test_google_only_account_cannot_use_forgot_password_or_reset_token(): void
    {
        $user = User::factory()->create([
            'email' => 'google.faculty@uclm.edu.ph',
            'role' => User::ROLE_FACULTY,
            'account_status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->forceFill([
            'google_sub' => 'sub-no-reset',
            'auth_provider' => 'google',
            'has_local_password' => false,
        ])->save();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseCount(config('auth.passwords.users.table'), 0);
        Notification::assertNothingSent();

        $token = Password::broker()->createToken($user);
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertSessionHasErrors('email');

        $this->assertFalse($user->fresh()->has_local_password);
        $this->assertFalse(Hash::check('NewPassword123', $user->fresh()->password));
    }

    public function test_callback_rejects_string_false_email_verified_claim(): void
    {
        $socialiteUser = new SocialiteUser;
        $socialiteUser->map([
            'id' => 'google-sub-str-false',
            'name' => 'String False',
            'email' => 'string.false@gmail.com',
        ]);
        $socialiteUser->setRaw([
            'sub' => 'google-sub-str-false',
            'email' => 'string.false@gmail.com',
            'email_verified' => 'false',
            'name' => 'String False',
        ]);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_onboarding_translates_concurrent_unique_constraint_collision_into_validation_error(): void
    {
        $pending = [
            'google_sub' => 'sub-race-student',
            'email' => 'race.student@gmail.com',
            'name' => 'Race Student',
            'avatar' => null,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ];

        // Simulate a concurrent writer inserting the same institutional_id between the exists() pre-check and User::save().
        User::creating(function (User $model): void {
            if ($model->email === 'race.student@gmail.com') {
                DB::table('users')->insert([
                    'institutional_id' => '20268888',
                    'name' => 'Concurrent Winner',
                    'display_name' => 'Concurrent Winner',
                    'email' => 'winner@gmail.com',
                    'password' => Hash::make('ConcurrentPass123'),
                    'role' => User::ROLE_STUDENT,
                    'account_status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        try {
            $this->withSession(['google_pending_registration' => $pending])
                ->post(route('auth.google.onboarding.store'), [
                    'name' => 'Race Student',
                    'school_id_number' => '20268888',
                ])
                ->assertSessionHasErrors('school_id_number');
        } finally {
            User::flushEventListeners();
        }
    }

    public function test_onboarding_double_submit_is_rejected_while_lock_is_held(): void
    {
        $pending = [
            'google_sub' => 'google-sub-locked-onboarding',
            'email' => 'locked.student@gmail.com',
            'name' => 'Locked Student',
            'avatar' => null,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ];

        $lock = Cache::lock('google-onboarding:'.sha1($pending['google_sub']), 10);
        $this->assertTrue($lock->get());

        try {
            $this->withSession(['google_pending_registration' => $pending])
                ->post(route('auth.google.onboarding.store'), [
                    'name' => 'Locked Student',
                    'school_id_number' => '20267777',
                ])
                ->assertRedirect(route('auth.google.onboarding'))
                ->assertSessionHasErrors('google')
                ->assertSessionHas('google_pending_registration', $pending);

            $this->assertGuest();
            $this->assertDatabaseCount('users', 0);
        } finally {
            $lock->release();
        }
    }

    public function test_faculty_dashboard_displays_suggested_pending_review_below_priority_pill(): void
    {
        $this->seed(ConsultaDemoSeeder::class);
        $faculty = User::where('email', 'faculty@consulta.ai')->sole();
        $faculty->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($faculty)->get(route('faculty.dashboard'))
            ->assertOk()
            ->assertSee('Suggested &middot; Pending review', false)
            ->assertDontSee('Moderate · Pending review');
    }

    private function mockGoogleCallback(string $sub, string $email, string $name, bool $emailVerified, ?string $avatar = null): void
    {
        $socialiteUser = new SocialiteUser;
        $socialiteUser->map([
            'id' => $sub,
            'name' => $name,
            'email' => $email,
            'avatar' => $avatar,
        ]);
        $socialiteUser->setRaw([
            'sub' => $sub,
            'email' => $email,
            'email_verified' => $emailVerified,
            'name' => $name,
            'picture' => $avatar,
        ]);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    }
}
