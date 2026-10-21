<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountVerifyEmailCode;
use App\Services\AccountEmailService;
use App\Services\EmailVerificationCodeService;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\{Auth, DB, Notification};
use Tests\TestCase;

class AuthenticationPolicyTest extends TestCase
{
    private const ENVIRONMENT_KEYS = [
        'AUTH_EMAIL_ENABLED',
        'AUTH_EMAIL_VERIFICATION_METHOD',
        'AUTH_REQUIRE_VERIFIED_EMAIL',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('', DB::selectOne('PRAGMA database_list')->file);
        $this->assertSame(0, DB::transactionLevel());
        // Delivery reserves its code outside a wrapping test transaction.
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        config([
            'authentication' => $this->authenticationConfiguration(),
            'app.key' => 'base64:'.base64_encode(str_repeat('p', 32)),
            'app.url' => 'http://localhost',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'mail.fixture.example.test',
            'mail.from.address' => 'noreply@example.test',
        ]);
        app()->forgetInstance('encrypter');
        Notification::fake();
    }

    public function test_unconfigured_install_requires_email_codes_before_workflow_access(): void
    {
        $this->assertSame([
            'email_verification_method' => 'code',
            'email_enabled' => true,
            'require_verified_email' => true,
        ], config('authentication'));
        $this->assertSame('code', app(AccountEmailService::class)->verificationMethod());
        $this->assertTrue(app(AccountEmailService::class)->verificationRequired());
        $this->assertTrue(app(AccountEmailService::class)->verificationAvailable());
    }

    public function test_explicit_legacy_configuration_remains_an_override(): void
    {
        config(['authentication' => $this->authenticationConfiguration([
            'AUTH_EMAIL_ENABLED' => 'false',
            'AUTH_EMAIL_VERIFICATION_METHOD' => 'link',
            'AUTH_REQUIRE_VERIFIED_EMAIL' => 'false',
        ])]);
        $this->assertSame('link', app(AccountEmailService::class)->verificationMethod());
        $this->assertFalse(app(AccountEmailService::class)->verificationRequired());
        $this->assertFalse(app(AccountEmailService::class)->verificationAvailable());
        $user = $this->account();
        $this->actingAs($user)->get(route('student.dashboard'))->assertOk();
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_default_registration_stays_blocked_through_login_until_its_code_is_verified(): void
    {
        $this->post(route('register.submit'), [
            'name' => 'Fictional Verification Student',
            'school_id_number' => '98765432',
            'email' => 'new.student@example.test',
            'password' => 'registration-pass123',
            'password_confirmation' => 'registration-pass123',
            'role' => User::ROLE_ADMIN,
            'email_verified_at' => now()->toDateTimeString(),
        ])->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'new.student@example.test')->sole();
        $this->assertSame(User::ROLE_STUDENT, $user->role);
        $this->assertNull($user->email_verified_at);
        $this->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('student.requests.create'))->assertRedirect(route('verification.notice'));
        $this->get(route('profile.edit'))->assertOk();
        $payload = $this->deliveredCode($user);

        $this->post(route('logout'))->assertRedirect(route('landing'));
        $this->assertGuest();
        $this->post(route('login.submit'), [
            'email' => $user->email, 'password' => 'registration-pass123',
        ])->assertRedirect(route('dashboard.redirect'));
        $this->get(route('dashboard.redirect'))->assertRedirect(route('verification.notice'));
        $this->post(route('verification.code'), $payload)
            ->assertRedirect(route('verification.notice'))->assertSessionHasNoErrors();
        $fresh = $user->fresh();
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertSame(User::ROLE_STUDENT, $fresh->role);
        $this->assertSame('active', $fresh->account_status);
        // The next real request rehydrates the account after verification.
        $this->actingAs($fresh)->get(route('student.dashboard'))->assertOk();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'account.email_verified')->count());
    }

    public function test_default_policy_gates_all_five_roles_without_granting_another_role(): void
    {
        $dashboards = [
            User::ROLE_STUDENT => 'student.dashboard',
            User::ROLE_FACULTY => 'faculty.dashboard',
            User::ROLE_DEAN => 'dean.dashboard',
            User::ROLE_GUIDANCE_SAO => 'guidance.dashboard',
            User::ROLE_ADMIN => 'admin.dashboard',
        ];
        foreach ($dashboards as $role => $route) {
            $user = $this->account(['role' => $role]);
            $this->actingAs($user)->get(route($route))->assertRedirect(route('verification.notice'));
            $this->get(route('verification.notice'))->assertOk();
            $this->get(route('profile.edit'))->assertOk();
            $this->post(route('verification.send'))->assertSessionHas('status', 'Verification email sent.');
            $this->post(route('verification.code'), $this->deliveredCode($user))
                ->assertRedirect(route('verification.notice'))->assertSessionHasNoErrors();
            $fresh = $user->fresh();
            $this->assertSame($role, $fresh->role);
            $this->assertSame('active', $fresh->account_status);
            $this->assertNotNull($fresh->email_verified_at);
            $this->actingAs($fresh)->get(route($route))->assertOk();
            $otherRoute = $role === User::ROLE_STUDENT ? 'faculty.dashboard' : 'student.dashboard';
            $this->get(route($otherRoute))->assertForbidden();
            Auth::logout();
            session()->invalidate();
        }
        $this->assertSame(5, DB::table('audit_logs')->where('action', 'account.email_verified')->count());
    }

    public function test_default_policy_stays_required_when_email_delivery_is_unavailable(): void
    {
        config(['mail.default' => 'log']);
        $this->assertTrue(app(AccountEmailService::class)->verificationRequired());
        $this->assertFalse(app(AccountEmailService::class)->verificationAvailable());
        $this->post(route('register.submit'), [
            'name' => 'Fictional Pending Student',
            'school_id_number' => '87654321',
            'email' => 'pending.student@example.test',
            'password' => 'registration-pass123',
            'password_confirmation' => 'registration-pass123',
        ])->assertRedirect(route('verification.notice'));
        $user = User::where('email', 'pending.student@example.test')->sole();
        $this->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('currently unavailable');
        $this->post(route('verification.send'))->assertSessionHas(
            'status', 'Email verification is currently unavailable. Contact administration.',
        );
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertDatabaseCount('email_verification_challenges', 0);
        Notification::assertNothingSent();
    }

    public function test_default_verification_cannot_reactivate_an_inactive_account(): void
    {
        $user = $this->account();
        $this->assertSame('sent', app(AccountEmailService::class)->sendVerification($user));
        $payload = $this->deliveredCode($user);
        $user->forceFill(['account_status' => 'inactive'])->save();
        $this->actingAs($user)->post(route('verification.code'), $payload)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('outdated', app(EmailVerificationCodeService::class)->verify(
            $user, $payload['challenge_id'], $payload['verification_code'],
        ));
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame('inactive', $user->fresh()->account_status);
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'account.email_verified')->count());
    }

    private function account(array $attributes = []): User
    {
        return User::factory()->create([
            'email' => 'policy.'.bin2hex(random_bytes(5)).'@example.test',
            'email_verified_at' => null,
            ...$attributes,
        ]);
    }

    private function deliveredCode(User $user): array
    {
        $notification = Notification::sent($user, AccountVerifyEmailCode::class)->last();
        $this->assertNotNull($notification);
        $code = collect($notification->toMail($user)->introLines)
            ->first(fn ($line) => is_string($line) && preg_match('/\A[0-9]{8}\z/', $line));
        $this->assertMatchesRegularExpression('/\A[0-9]{8}\z/', $code);
        $challenge = app(EmailVerificationCodeService::class)->challengeFor($user);
        $this->assertNotNull($challenge);
        return ['challenge_id' => $challenge['challenge_id'], 'verification_code' => $code];
    }

    private function authenticationConfiguration(array $overrides = []): array
    {
        $snapshot = [];
        try {
            foreach (self::ENVIRONMENT_KEYS as $key) {
                $snapshot[$key] = [
                    'env_present' => array_key_exists($key, $_ENV),
                    'env' => $_ENV[$key] ?? null,
                    'server_present' => array_key_exists($key, $_SERVER),
                    'server' => $_SERVER[$key] ?? null,
                    'process' => getenv($key),
                ];
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
                if (array_key_exists($key, $overrides)) {
                    $_ENV[$key] = $_SERVER[$key] = $overrides[$key];
                    putenv($key.'='.$overrides[$key]);
                } else {
                    $this->assertFalse(Env::getRepository()->has($key));
                }
            }
            return require base_path('config/authentication.php');
        } finally {
            foreach ($snapshot as $key => $values) {
                if ($values['env_present']) $_ENV[$key] = $values['env'];
                else unset($_ENV[$key]);
                if ($values['server_present']) $_SERVER[$key] = $values['server'];
                else unset($_SERVER[$key]);
                putenv($values['process'] === false ? $key : $key.'='.$values['process']);
            }
        }
    }
}
