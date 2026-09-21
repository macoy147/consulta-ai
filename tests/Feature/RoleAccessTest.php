<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_is_redirected_to_its_own_dashboard(): void
    {
        $destinations = [
            User::ROLE_ADMIN => 'admin.dashboard',
            User::ROLE_STUDENT => 'student.dashboard',
            User::ROLE_FACULTY => 'faculty.dashboard',
            User::ROLE_DEAN => 'dean.dashboard',
            User::ROLE_GUIDANCE_SAO => 'guidance.dashboard',
        ];

        foreach ($destinations as $role => $routeName) {
            $user = User::factory()->create([
                'role' => $role,
                'account_status' => 'active',
            ]);

            $this->actingAs($user)
                ->get(route('dashboard.redirect'))
                ->assertRedirect(route($routeName));
        }
    }

    public function test_each_role_can_open_only_its_own_dashboard(): void
    {
        $destinations = [
            User::ROLE_ADMIN => 'admin.dashboard',
            User::ROLE_STUDENT => 'student.dashboard',
            User::ROLE_FACULTY => 'faculty.dashboard',
            User::ROLE_DEAN => 'dean.dashboard',
            User::ROLE_GUIDANCE_SAO => 'guidance.dashboard',
        ];

        foreach ($destinations as $role => $ownRoute) {
            $user = User::factory()->create([
                'role' => $role,
                'account_status' => 'active',
            ]);

            $this->actingAs($user)
                ->get(route($ownRoute))
                ->assertOk();

            foreach ($destinations as $otherRole => $otherRoute) {
                if ($otherRole === $role) {
                    continue;
                }

                $this->actingAs($user)
                    ->get(route($otherRoute))
                    ->assertForbidden();
            }
        }
    }

    public function test_database_rejects_an_unknown_role(): void
    {
        $this->expectException(QueryException::class);
        $user = User::factory()->create([
            'role' => 'unknown',
            'account_status' => 'active',
        ]);
    }

    public function test_deactivated_account_loses_access_even_with_an_existing_session(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_STUDENT,
            'account_status' => 'inactive',
        ]);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_every_role_can_securely_change_its_own_password(): void
    {
        foreach (User::ROLES as $index => $role) {
            $user = User::factory()->create([
                'role' => $role,
                'account_status' => 'active',
                'password' => 'password123',
            ]);
            $newPassword = 'Updated'.$index.'Password9';
            $this->flushSession(); // Each account owns an independent authenticated session.

            $this->actingAs($user)
                ->put(route('profile.password.update'), [
                    'current_password' => 'password123',
                    'password' => $newPassword,
                    'password_confirmation' => $newPassword,
                ])
                ->assertSessionHasNoErrors()
                ->assertRedirect();

            $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
        }
    }

    public function test_password_change_rejects_wrong_current_or_mismatched_confirmation(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_STUDENT,
            'account_status' => 'active',
            'password' => 'password123',
        ]);

        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'NewPassword9',
                'password_confirmation' => 'DifferentPassword9',
            ])
            ->assertSessionHasErrors(['current_password', 'password']);

        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
    }
}
