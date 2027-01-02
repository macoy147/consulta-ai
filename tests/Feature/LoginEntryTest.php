<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config([
            'authentication.require_verified_email' => true,
            'authentication.email_enabled' => false,
            'services.google' => [
                'enabled' => true,
                'client_id' => 'fixture-client-id.apps.googleusercontent.com',
                'client_secret' => 'fixture-client-secret',
                'redirect' => 'http://127.0.0.1:8002/auth/google/callback',
                'allowed_domains' => [],
            ],
        ]);
    }

    public function test_public_navigation_and_landing_expose_unified_sign_in_and_role_access_faq(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('images/consulta-logo.jpg')
            ->assertSee('rel="icon"', false)
            ->assertSee('favicon.ico')
            ->assertSee('Sign in')
            ->assertSee(route('login'))
            ->assertSee('Get started')
            ->assertSee(route('register'))
            ->assertSee('<footer class="site-footer">', false)
            ->assertSee('Faculty, Dean and Guidance / SAO accounts are created by an administrator.')
            ->assertSee('Administrator access requires an existing institutionally authorized account; contact the system owner for access.');
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public static function entries(): array
    {
        return [
            ['student.login', 'Student sign in'],
            ['staff.login', 'Staff sign in'],
            ['login', 'Sign in'],
        ];
    }

    #[DataProvider('entries')]
    public function test_each_entry_renders_enterprise_google_sign_in_and_csrf_password_fallback(string $route, string $heading): void
    {
        $response = $this->get(route($route))
            ->assertOk()
            ->assertSee('images/consulta-logo.jpg')
            ->assertSee('rel="icon"', false)
            ->assertSee('<h1>'.$heading.'</h1>', false)
            ->assertSee('Continue with Google')
            ->assertSee(route('auth.google.redirect'))
            ->assertSee('Sign in with password')
            ->assertSee('action="'.route('login.submit').'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('for="email"', false)
            ->assertSee('id="email"', false)
            ->assertSee('for="password"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('aria-describedby="login-audience"', false)
            ->assertSee(route('password.request'))
            ->assertDontSee('name="role"', false);

        if ($route === 'staff.login') {
            foreach (['Faculty', 'Dean', 'Guidance / SAO', 'Admin'] as $label) {
                $response->assertSee($label);
            }
            $response->assertSee('#account-access')->assertDontSee('Create a student account');
        } else {
            $response->assertSee('Create a student account')->assertSee(route('register'));
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_unconfigured_google_hides_google_cta_and_shows_local_password_form(): void
    {
        config(['services.google.client_id' => '']);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee(route('auth.google.redirect'))
            ->assertSee('Google sign-in is not configured in this local environment.')
            ->assertSee('action="'.route('login.submit').'"', false);
    }

    public static function accounts(): array
    {
        return [
            [User::ROLE_STUDENT, 'student', 'student.login'],
            [User::ROLE_FACULTY, 'faculty', 'staff.login'],
            [User::ROLE_DEAN, 'dean', 'staff.login'],
            [User::ROLE_GUIDANCE_SAO, 'guidance', 'staff.login'],
            [User::ROLE_ADMIN, 'admin', 'staff.login'],
        ];
    }

    #[DataProvider('accounts')]
    public function test_assigned_account_role_controls_login_and_dashboard_regardless_of_submitted_role(string $role, string $prefix, string $entry): void
    {
        $account = User::factory()->create(['role' => $role, 'account_status' => 'active', 'email_verified_at' => now(), 'password' => 'LoginFixture123']);
        $this->from(route($entry))->post(route('login.submit'), ['email' => $account->email, 'password' => 'LoginFixture123', 'role' => 'admin'])
            ->assertRedirect(route('dashboard.redirect'))->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($account);
        $this->assertSame($role, $account->fresh()->role);
        $this->get(route('dashboard.redirect'))->assertRedirect(route($prefix.'.dashboard'));
        $this->get(route($prefix.'.dashboard'))->assertOk();
        if ($role !== User::ROLE_ADMIN) {
            $this->get(route('admin.dashboard'))->assertForbidden();
        }
    }

    #[DataProvider('accounts')]
    public function test_required_verification_still_blocks_every_role(string $role, string $prefix, string $entry): void
    {
        $account = User::factory()->create(['role' => $role, 'account_status' => 'active', 'email_verified_at' => null, 'password' => 'LoginFixture123']);
        $this->from(route($entry))->post(route('login.submit'), ['email' => $account->email, 'password' => 'LoginFixture123'])->assertRedirect(route('dashboard.redirect'));
        $this->get(route('dashboard.redirect'))->assertRedirect(route('verification.notice'));
        $this->get(route($prefix.'.dashboard'))->assertRedirect(route('verification.notice'));
        $this->assertNull($account->fresh()->email_verified_at);
    }

    #[DataProvider('accounts')]
    public function test_inactive_accounts_still_fail_login_from_their_entry(string $role, string $prefix, string $entry): void
    {
        $account = User::factory()->create(['role' => $role, 'account_status' => 'inactive', 'password' => 'LoginFixture123']);
        $this->from(route($entry))->post(route('login.submit'), ['email' => $account->email, 'password' => 'LoginFixture123'])
            ->assertRedirect(route($entry))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNull($account->fresh()->last_login_at);
    }

    public function test_staff_error_returns_to_staff_form_without_flashing_password(): void
    {
        $response = $this->from(route('staff.login'))->post(route('login.submit'), ['email' => 'fictional@example.test', 'password' => 'WrongFixture123'])
            ->assertRedirect(route('staff.login'))->assertSessionHasErrors('email')->assertSessionMissing('_old_input.password');
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));
        $this->assertNotNull($cookie);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->get(route('staff.login'))
            ->assertOk()
            ->assertSee('<h1>Staff sign in</h1>', false)
            ->assertSee('action="'.route('login.submit').'"', false)
            ->assertSee('Invalid email or password.');
        $this->assertGuest();
    }

    public function test_forgot_password_renders_clean_showcase_heading_without_double_escaping(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Let&#039;s get you back in.', false)
            ->assertDontSee('&amp;#039;', false);
    }

    public function test_public_registration_stays_student_only_and_returns_to_student_signin(): void
    {
        $this->get(route('register'))->assertOk()->assertSee(route('login'));
        $this->post(route('register.submit'), ['name' => 'Fictional New Student', 'school_id_number' => '28990001', 'email' => 'new.fixture@example.test',
            'password' => 'RegistrationFixture123', 'password_confirmation' => 'RegistrationFixture123', 'role' => User::ROLE_ADMIN, 'email_verified_at' => now()])
            ->assertRedirect(route('verification.notice'));
        $account = User::where('email', 'new.fixture@example.test')->sole();
        $this->assertSame(User::ROLE_STUDENT, $account->role);
        $this->assertNull($account->email_verified_at);
        $this->assertSame(0, User::whereIn('role', [User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO, User::ROLE_ADMIN])->count());
    }
}
