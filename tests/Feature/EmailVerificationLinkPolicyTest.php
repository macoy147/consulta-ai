<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountVerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmailVerificationLinkPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('', DB::selectOne('PRAGMA database_list')->file);
        $this->assertSame(0, DB::transactionLevel());
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        config([
            'authentication.email_verification_method' => 'link',
            'authentication.email_enabled' => true,
            'authentication.require_verified_email' => true,
            'cache.default' => 'array',
            'app.key' => 'base64:'.base64_encode(str_repeat('l', 32)),
            'app.url' => 'https://exhibit.example.test',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.fixture.example.test',
            'mail.from.address' => 'noreply@consulta.test',
        ]);
        app()->forgetInstance('encrypter');
        Notification::fake();
    }

    public function test_registration_offers_verify_now_and_later_without_unlocking_workflows(): void
    {
        $this->post(route('register.submit'), [
            'name' => 'Fictional Exhibit Student',
            'school_id_number' => '12345678',
            'email' => 'judge.student@gmail.com',
            'password' => 'registration-pass123',
            'password_confirmation' => 'registration-pass123',
            'role' => User::ROLE_ADMIN,
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'judge.student@gmail.com')->sole();
        $this->assertSame('12345678', $user->institutional_id);
        $this->assertSame(User::ROLE_STUDENT, $user->role);
        $this->assertSame('active', $user->account_status);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, AccountVerifyEmail::class);

        $this->get(route('verification.notice'))->assertOk()
            ->assertSee('Verify now')
            ->assertSee('Verify later')
            ->assertSee('A secure verification link will be sent to this registered email address.')
            ->assertSee('Sending the email does not verify your account')
            ->assertSee('Consultation workflows will remain unavailable until your email is verified.')
            ->assertSee('action="'.route('verification.send').'"', false)
            ->assertSee('href="'.route('profile.edit').'"', false)
            ->assertDontSee('Open dashboard');

        $this->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->post(route('student.requests.store'), [])->assertRedirect(route('verification.notice'));
        $this->get(route('profile.edit'))->assertOk();
        $this->assertNull($user->fresh()->email_verified_at);

        $this->travel(61)->seconds();
        $this->post(route('verification.send'))->assertSessionHas('status', 'Verification email sent.');
        Notification::assertSentToTimes($user, AccountVerifyEmail::class, 2);
        $this->post(route('verification.send'))->assertSessionHas(
            'status',
            'Please wait one minute before requesting another verification email.',
        );
        $this->get(route('verification.notice'))->assertSee('Please wait one minute before requesting another verification email.');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_signed_links_work_without_the_code_challenge_table_and_preserve_role_and_status(): void
    {
        Schema::drop('email_verification_challenges');
        $this->assertFalse(Schema::hasTable('email_verification_challenges'));

        foreach ([User::ROLE_FACULTY, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create([
                'email' => $role.'.exhibit@example.test',
                'role' => $role,
                'account_status' => 'active',
                'email_verified_at' => null,
            ]);

            $this->actingAs($user)->from(route('verification.notice'))
                ->post(route('verification.send'))
                ->assertRedirect(route('verification.notice'))
                ->assertSessionHas('status', 'Verification email sent.');

            $notification = Notification::sent($user, AccountVerifyEmail::class)->last();
            $this->assertNotNull($notification);
            $url = $notification->toMail($user)->actionUrl;
            $this->assertStringStartsWith('https://exhibit.example.test/verify-email/', $url);
            $this->assertFalse(Schema::hasTable('email_verification_challenges'));

            $this->actingAs($user)->get($url)->assertRedirect(route('verification.notice'));
            $verified = $user->fresh();
            $this->assertNotNull($verified->email_verified_at);
            $this->assertSame($role, $verified->role);
            $this->assertSame('active', $verified->account_status);

            auth()->logout();
            $this->flushSession();
        }

    }

    public function test_failed_signed_link_delivery_does_not_verify_or_unlock_the_student(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new \RuntimeException('private transport detail'));

        $this->post(route('register.submit'), [
            'name' => 'Fictional Mail Failure Student',
            'school_id_number' => '87654321',
            'email' => 'mail.failure@gmail.com',
            'password' => 'registration-pass123',
            'password_confirmation' => 'registration-pass123',
        ])->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status', 'The verification email could not be sent. Try again from your profile.');

        $user = User::where('email', 'mail.failure@gmail.com')->sole();
        $this->assertNull($user->email_verified_at);
        $this->get(route('verification.notice'))->assertOk()
            ->assertSee('The verification email could not be sent. Try again from your profile.')
            ->assertDontSee('private transport detail');
        $this->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->post(route('student.requests.store'), [])->assertRedirect(route('verification.notice'));
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame(User::ROLE_STUDENT, $user->fresh()->role);
        $this->assertSame('active', $user->fresh()->account_status);
    }

    public function test_registration_rejects_invalid_or_duplicate_student_ids(): void
    {
        foreach (['1234567', '123456789', 'abcdefgh'] as $studentId) {
            $this->post(route('register.submit'), [
                'name' => 'Invalid Student ID',
                'school_id_number' => $studentId,
                'email' => 'invalid.'.bin2hex(random_bytes(4)).'@gmail.com',
                'password' => 'registration-pass123',
                'password_confirmation' => 'registration-pass123',
            ])->assertSessionHasErrors('school_id_number');
        }
        $this->assertDatabaseCount('users', 0);

        $this->post(route('register.submit'), [
            'name' => 'Fictional First Student',
            'school_id_number' => '20000001',
            'email' => 'first.student@gmail.com',
            'password' => 'registration-pass123',
            'password_confirmation' => 'registration-pass123',
        ])->assertRedirect(route('verification.notice'));
        $this->post(route('logout'));

        $this->post(route('register.submit'), [
            'name' => 'Fictional Duplicate Student',
            'school_id_number' => '20000001',
            'email' => 'second.student@gmail.com',
            'password' => 'registration-pass123',
            'password_confirmation' => 'registration-pass123',
        ])->assertSessionHasErrors('school_id_number');
        $this->assertDatabaseCount('users', 1);
    }
}
