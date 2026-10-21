<?php

namespace Tests\Feature;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfilePasswordSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('These account checks require an isolated in-memory database.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['authentication.require_verified_email' => false, 'authentication.email_enabled' => false]);
    }

    private function account(string $role = User::ROLE_STUDENT): User
    {
        return User::factory()->create(['email' => 'account@example.test', 'role' => $role,
            'password' => 'OriginalPassword9', 'remember_token' => 'original-remember-token']);
    }

    private function payload(mixed $current = 'OriginalPassword9'): array
    {
        return ['current_password' => $current, 'password' => 'UpdatedPassword9',
            'password_confirmation' => 'UpdatedPassword9'];
    }

    private function interleave(Closure $change): void
    {
        // A deterministic write after the route's authentication checks, not a native race test.
        $this->app->instance(ProfilePasswordInterleave::class, new ProfilePasswordInterleave($change));
        Route::getRoutes()->getByName('profile.password.update')->middleware(ProfilePasswordInterleave::class);
    }

    public function test_array_current_password_returns_validation_error_without_flashing_credentials(): void
    {
        $user = $this->account();
        $before = $user->password;
        $this->actingAs($user)->from(route('profile.edit'))
            ->put(route('profile.password.update'), $this->payload(['invalid']))
            ->assertRedirect(route('profile.edit'))->assertSessionHasErrors('current_password')
            ->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');
        $this->assertSame($before, $user->fresh()->password);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('system_notifications', 0);
    }

    public function test_password_reset_after_authentication_cannot_be_overwritten_with_the_old_password(): void
    {
        $user = $this->account();
        $replacement = Hash::make('ResetPassword9');
        $this->interleave(function () use ($user, $replacement): void {
            DB::table('users')->where('id', $user->id)->update(['password' => $replacement,
                'remember_token' => 'reset-remember-token']);
        });

        $this->actingAs($user)->from(route('profile.edit'))
            ->put(route('profile.password.update'), $this->payload())
            ->assertSessionHasErrors('current_password')
            ->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');
        $this->assertSame($replacement, $user->fresh()->password);
        $this->assertSame('reset-remember-token', $user->fresh()->remember_token);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('system_notifications', 0);
    }

    public static function revocations(): array
    {
        return ['deactivated' => [false], 'deleted' => [true]];
    }

    #[DataProvider('revocations')]
    public function test_revoked_account_cannot_change_password_after_passing_middleware(bool $deleted): void
    {
        $user = $this->account();
        $before = $user->password;
        $token = Password::broker()->createToken($user);
        $this->interleave(function () use ($user, $deleted): void {
            DB::table('users')->where('id', $user->id)->update($deleted
                ? ['deleted_at' => now()] : ['account_status' => 'inactive']);
        });

        $this->actingAs($user)->put(route('profile.password.update'), $this->payload())->assertForbidden();
        $retained = User::withTrashed()->findOrFail($user->id);
        $this->assertSame($before, $retained->password);
        $this->assertSame('original-remember-token', $retained->remember_token);
        $this->assertTrue(Password::broker()->tokenExists($retained, $token));
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('system_notifications', 0);
    }

    public function test_changed_email_uses_current_address_for_reset_token_revocation(): void
    {
        $user = $this->account();
        $oldToken = Password::broker()->createToken($user);
        $this->interleave(function () use ($user): void {
            DB::table('users')->where('id', $user->id)->update(['email' => 'replacement@example.test']);
            Password::broker()->createToken($user->fresh());
        });

        $this->actingAs($user)->put(route('profile.password.update'), $this->payload())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('replacement@example.test', Auth::user()->email);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'replacement@example.test']);
        // A credential change must not consume state belonging to the old address.
        $this->assertTrue(Password::broker()->tokenExists($user, $oldToken));
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public static function roles(): array
    {
        return array_map(fn ($role) => [$role], User::ROLES);
    }

    #[DataProvider('roles')]
    public function test_success_keeps_current_session_and_invalidates_previous_password_session(string $role): void
    {
        $user = $this->account($role);
        $oldHash = $user->password;
        $token = Password::broker()->createToken($user);
        $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.password.update'), $this->payload())
            ->assertRedirect(route('profile.edit'))->assertSessionHasNoErrors();
        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('UpdatedPassword9', $fresh->password));
        $this->assertNotSame('original-remember-token', $fresh->remember_token);
        $this->assertFalse(Password::broker()->tokenExists($fresh, $token));
        $this->assertSame($fresh->password, Auth::user()->password);
        $this->get(route('profile.edit'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.password_changed', 'subject_id' => $user->id]);
        $this->actingAs($fresh)->withSession(['password_hash_web' => $oldHash])
            ->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_audit_failure_restores_password_token_notifications_and_request_identity(): void
    {
        $user = $this->account();
        $oldHash = $user->password;
        $token = Password::broker()->createToken($user);
        DB::unprepared("CREATE TRIGGER reject_profile_password_audit BEFORE INSERT ON audit_logs
            WHEN NEW.action = 'account.password_changed'
            BEGIN SELECT RAISE(ABORT, 'fictional account audit fault'); END");

        $this->actingAs($user)->put(route('profile.password.update'), $this->payload())->assertStatus(500);
        $fresh = $user->fresh();
        $this->assertSame($oldHash, $fresh->password);
        $this->assertSame($oldHash, Auth::user()->password);
        $this->assertSame('original-remember-token', $fresh->remember_token);
        $this->assertTrue(Password::broker()->tokenExists($fresh, $token));
        $this->assertDatabaseCount('system_notifications', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->get(route('profile.edit'))->assertOk();
    }
}

class ProfilePasswordInterleave
{
    public function __construct(private readonly Closure $change) {}

    public function handle(Request $request, Closure $next): mixed
    {
        ($this->change)($request);
        return $next($request);
    }
}
