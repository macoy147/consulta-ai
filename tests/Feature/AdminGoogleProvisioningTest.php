<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ManagedAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminGoogleProvisioningTest extends TestCase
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
        ]);
    }

    public static function staffRoles(): array
    {
        return [
            [User::ROLE_FACULTY, 'faculty', 'FAC-2026-901'],
            [User::ROLE_DEAN, 'dean', 'DEA-2026-901'],
            [User::ROLE_GUIDANCE_SAO, 'guidance', 'GUI-2026-901'],
        ];
    }

    #[DataProvider('staffRoles')]
    public function test_admin_can_provision_google_only_staff_without_password_and_staff_can_sign_in_with_google(
        string $role,
        string $prefix,
        string $employeeId,
    ): void {
        $admin = $this->verifiedAdmin();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'role' => $role,
            'access_mode' => 'google',
            'name' => "Prof. {$prefix} Google",
            'institutional_id' => $employeeId,
            'email' => "{$prefix}.google@uclm.edu.ph",
            'department_name' => 'Computing Studies',
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $staff = User::where('email', "{$prefix}.google@uclm.edu.ph")->sole();
        $this->assertSame($role, $staff->role);
        $this->assertSame('google', $staff->auth_provider);
        $this->assertFalse($staff->has_local_password);
        $this->assertNull($staff->google_sub);
        $this->assertSame('Google · Awaiting sign-in', $staff->authMethodLabel());

        Auth::logout();
        session()->invalidate();

        $this->post(route('login.submit'), [
            'email' => $staff->email,
            'password' => 'password123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->mockGoogleCallback("sub-staff-{$prefix}", $staff->email, $staff->name);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('dashboard.redirect'))
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($staff);
        $fresh = $staff->fresh();
        $this->assertSame("sub-staff-{$prefix}", $fresh->google_sub);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertSame('Google', $fresh->authMethodLabel());
        $this->get(route("{$prefix}.dashboard"))->assertOk();
    }

    public function test_admin_legacy_password_creation_without_access_mode_still_requires_password(): void
    {
        $admin = $this->verifiedAdmin();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'role' => User::ROLE_FACULTY,
            'name' => 'Missing Password Faculty',
            'institutional_id' => 'FAC-2026-902',
            'email' => 'missing.pass@uclm.edu.ph',
            'department_name' => 'Computing Studies',
        ])->assertSessionHasErrors('password');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'role' => User::ROLE_FACULTY,
            'name' => 'Password Faculty',
            'institutional_id' => 'FAC-2026-903',
            'email' => 'local.pass@uclm.edu.ph',
            'department_name' => 'Computing Studies',
            'password' => 'LocalPass123',
            'password_confirmation' => 'LocalPass123',
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $staff = User::where('email', 'local.pass@uclm.edu.ph')->sole();
        $this->assertSame('local', $staff->auth_provider);
        $this->assertTrue($staff->has_local_password);
        $this->assertTrue(Hash::check('LocalPass123', $staff->password));
    }

    public function test_admin_email_change_unlinks_google_sub_so_old_google_account_loses_access(): void
    {
        $admin = $this->verifiedAdmin();
        $faculty = User::factory()->create([
            'role' => User::ROLE_FACULTY,
            'institutional_id' => 'FAC-2026-904',
            'email' => 'old.faculty@uclm.edu.ph',
            'department_name' => 'Computing Studies',
            'email_verified_at' => now(),
        ]);
        $faculty->forceFill([
            'google_sub' => 'sub-old-faculty',
            'google_avatar' => 'https://example.test/old.png',
            'google_linked_at' => now()->subDay(),
            'auth_provider' => 'google',
            'has_local_password' => false,
        ])->save();

        $revision = app(ManagedAccountService::class)->revision($faculty);

        $this->actingAs($admin)->put(route('admin.users.update', $faculty), [
            'account_revision' => $revision,
            'name' => $faculty->name,
            'institutional_id' => $faculty->institutional_id,
            'email' => 'new.faculty@uclm.edu.ph',
        ])->assertRedirect(route('admin.users.edit', $faculty))
            ->assertSessionHasNoErrors();

        $fresh = $faculty->fresh();
        $this->assertSame('new.faculty@uclm.edu.ph', $fresh->email);
        $this->assertNull($fresh->google_sub);
        $this->assertNull($fresh->google_avatar);
        $this->assertNull($fresh->google_linked_at);
        $this->assertNull($fresh->email_verified_at);
        $this->assertSame('google', $fresh->auth_provider);

        Auth::logout();
        session()->invalidate();

        $this->mockGoogleCallback('sub-old-faculty', 'old.faculty@uclm.edu.ph', $faculty->name);
        $this->get(route('auth.google.callback', ['code' => 'ok']))
            ->assertRedirect(route('auth.google.onboarding'));
        $this->assertGuest();
    }

    public function test_google_only_user_can_set_backup_password_on_profile_while_local_user_still_needs_current_password(): void
    {
        $googleUser = User::factory()->create([
            'role' => User::ROLE_STUDENT,
            'email_verified_at' => now(),
        ]);
        $googleUser->forceFill([
            'google_sub' => 'sub-profile-student',
            'google_linked_at' => now(),
            'auth_provider' => 'google',
            'has_local_password' => false,
        ])->save();

        $this->actingAs($googleUser)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Set backup password')
            ->assertDontSee('name="current_password"', false);

        $this->actingAs($googleUser)->put(route('profile.password.update'), [
            'password' => 'BackupPass123',
            'password_confirmation' => 'BackupPass123',
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $fresh = $googleUser->fresh();
        $this->assertTrue($fresh->has_local_password);
        $this->assertSame('hybrid', $fresh->auth_provider);
        $this->assertTrue(Hash::check('BackupPass123', $fresh->password));

        // Now that has_local_password is true, changing password again requires current_password.
        $this->actingAs($fresh)->put(route('profile.password.update'), [
            'password' => 'AnotherPass123',
            'password_confirmation' => 'AnotherPass123',
        ])->assertSessionHasErrors('current_password');
    }

    private function verifiedAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'institutional_id' => 'ADM-2026-999',
            'account_status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function mockGoogleCallback(string $sub, string $email, string $name): void
    {
        $socialiteUser = new SocialiteUser;
        $socialiteUser->map([
            'id' => $sub,
            'name' => $name,
            'email' => $email,
        ]);
        $socialiteUser->setRaw([
            'sub' => $sub,
            'email' => $email,
            'email_verified' => true,
            'name' => $name,
        ]);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
    }
}
