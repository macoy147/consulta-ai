<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_logins_limit_even_a_correct_password_until_the_window_expires(): void
    {
        $user = $this->account();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login($user->email, 'wrong-password')
                ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        }

        $this->login($user->email)->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many sign-in attempts.', session('errors')->first('email'));
        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);

        $this->travel(61)->seconds();
        $this->login($user->email)->assertRedirect(route('dashboard.redirect'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_email_case_and_whitespace_share_one_attempt_bucket(): void
    {
        $user = $this->account();
        foreach (['Alex.Sample@example.test', 'ALEX.SAMPLE@EXAMPLE.TEST', ' alex.sample@example.test ', 'alex.sample@EXAMPLE.TEST', 'Alex.Sample@Example.Test'] as $email) {
            $this->login($email, 'wrong-password')->assertSessionHasErrors('email');
        }

        $this->login($user->email)->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many sign-in attempts.', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_another_email_at_the_same_ip_is_not_locked_out(): void
    {
        $locked = $this->account();
        $other = $this->account(['email' => 'another.sample@example.test']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login($locked->email, 'wrong-password');
        }

        $this->login($other->email)->assertRedirect(route('dashboard.redirect'));
        $this->assertAuthenticatedAs($other);
    }

    public function test_the_same_email_at_another_ip_has_an_independent_limit(): void
    {
        $user = $this->account();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login($user->email, 'wrong-password', '192.0.2.10');
        }

        $this->login($user->email, 'password123', '192.0.2.11')->assertRedirect(route('dashboard.redirect'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_success_clears_previous_failures_and_regenerates_session_and_token(): void
    {
        $user = $this->account(['email' => 'Alex.Sample@Example.Test']);
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->login('alex.sample@example.test', 'wrong-password');
        }
        $this->withSession(['existing_marker' => 'retained']);
        $oldId = session()->getId();
        $oldToken = session()->token();

        $this->login(' ALEX.SAMPLE@example.test ')
            ->assertRedirect(route('dashboard.redirect'))
            ->assertSessionHas('existing_marker', 'retained');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNotSame($oldToken, session()->token());

        $this->post(route('logout'))->assertRedirect(route('landing'));
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->login('alex.sample@example.test', 'wrong-password')
                ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        }
        $this->login('alex.sample@example.test')->assertRedirect(route('dashboard.redirect'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_missing_account_and_wrong_password_have_the_same_error_and_do_not_flash_passwords(): void
    {
        $user = $this->account();
        foreach ([$user->email, 'missing.sample@example.test'] as $email) {
            $this->login($email, 'wrong-secret')
                ->assertSessionHasErrors(['email' => 'Invalid email or password.'])
                ->assertSessionHasInput('email', $email)
                ->assertSessionMissing('_old_input.password');
            $this->assertGuest();
        }
    }

    public function test_inactive_account_is_denied_and_its_session_is_invalidated(): void
    {
        $user = $this->account(['account_status' => 'inactive']);
        $this->withSession(['existing_marker' => 'remove']);
        $oldId = session()->getId();
        $oldToken = session()->token();

        $this->login($user->email)
            ->assertSessionHasErrors(['email' => 'This account is inactive.'])
            ->assertSessionMissing('existing_marker')
            ->assertSessionMissing('_old_input.password');
        $this->assertGuest();
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_registration_normalizes_email_and_regenerates_session_without_accepting_privileged_role(): void
    {
        $this->withSession(['existing_marker' => 'retained']);
        $oldId = session()->getId();
        $oldToken = session()->token();
        $this->post(route('register.submit'), [
            'name' => 'Taylor Sample', 'school_id_number' => '20000009',
            'email' => ' Taylor.Sample@Example.Test ', 'role' => 'admin',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect(route('student.dashboard'));

        $user = User::where('email', 'taylor.sample@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_STUDENT, $user->role);
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNotSame($oldToken, session()->token());
    }

    public function test_registration_does_not_duplicate_an_existing_mixed_case_email(): void
    {
        $this->account(['email' => 'Taylor.Sample@Example.Test']);
        $this->post(route('register.submit'), [
            'name' => 'Taylor Sample', 'school_id_number' => '20000009',
            'email' => 'taylor.sample@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    }

    public function test_login_rejects_array_passwords_and_oversized_email_without_authentication(): void
    {
        $this->post(route('login.submit'), [
            'email' => 'alex.sample@example.test', 'password' => ['not-a-string'],
        ])->assertSessionHasErrors('password');
        $this->post(route('login.submit'), [
            'email' => str_repeat('a', 250).'@example.test', 'password' => 'password123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_registration_rejects_passwords_that_cannot_be_safely_hashed(): void
    {
        foreach ([['not-a-string'], str_repeat('a', 73), str_repeat('é', 40), "sample\0password"] as $password) {
            $this->post(route('register.submit'), [
                'name' => 'Taylor Sample', 'school_id_number' => '20000009',
                'email' => 'taylor.sample@example.test',
                'password' => $password, 'password_confirmation' => $password,
            ])->assertSessionHasErrors('password');
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    private function account(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'email' => 'alex.sample@example.test',
            'password' => 'password123',
            'role' => User::ROLE_STUDENT,
            'account_status' => 'active',
        ]);
    }

    private function login(string $email, string $password = 'password123', string $ip = '192.0.2.10'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->from(route('login'))
            ->post(route('login.submit'), compact('email', 'password'));
    }
}
