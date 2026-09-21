<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsultationCase;
use App\Models\IntakeRoute;
use App\Models\User;
use App\Services\AuditService;
use App\Services\IntakeRoutingService;
use App\Services\ManagedAccountService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ManagedAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
    }

    private function admin(): User { return User::where('role', User::ROLE_ADMIN)->firstOrFail(); }
    private function staff(string $role = User::ROLE_DEAN): User { return User::where('role', $role)->firstOrFail(); }
    private function revision(User $user): array { return ['account_revision' => app(ManagedAccountService::class)->revision($user->fresh())]; }
    private function fields(User $user): array
    {
        return ['name' => $user->name, 'email' => $user->email, 'institutional_id' => $user->institutional_id] + $this->revision($user);
    }
    private function creation(string $role): array
    {
        return ['role' => $role, 'name' => 'Fictional New Account', 'email' => 'NEW-'.$role.'@example.test',
            'institutional_id' => $role === 'student' ? '29001234' : 'NEW-'.$role,
            'password' => 'accountPassword123', 'password_confirmation' => 'accountPassword123',
            'program_code' => 'BSIT', 'year_level' => 'Fourth Year', 'section_code' => '4A',
            'department_name' => 'Computing Studies', 'office_location' => 'Office 201', 'contact_number' => '09000000000'];
    }

    public static function manageableRoles(): array
    {
        return [['student'], ['faculty'], ['dean'], ['guidance_sao']];
    }

    #[DataProvider('manageableRoles')]
    public function test_admin_creates_all_managed_roles_with_correct_profile_and_safe_audit(string $role): void
    {
        Mail::fake();
        Notification::fake();
        $data = $this->creation($role);
        $this->actingAs($this->admin())->post(route('admin.users.store'), $data)->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors();
        $user = User::where('email', strtolower($data['email']))->sole();
        $this->assertSame($role, $user->role);
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->assertNull($user->email_verified_at);
        if ($role === 'student') {
            $this->assertDatabaseHas('student_profiles', ['user_id' => $user->id, 'program_code' => 'BSIT', 'year_level' => 'Fourth Year']);
            $this->assertDatabaseMissing('staff_profiles', ['user_id' => $user->id]);
            $this->assertNull($user->department_name);
        } else {
            $this->assertDatabaseHas('staff_profiles', ['user_id' => $user->id, 'employee_number' => $data['institutional_id'],
                'department_name' => 'Computing Studies', 'office_name' => 'Office 201', 'can_accept_consultations' => $role === 'faculty']);
            $this->assertDatabaseMissing('student_profiles', ['user_id' => $user->id]);
        }
        $audit = AuditLog::where('action', 'account.created')->sole();
        $this->assertSame(['role' => $role, 'account_status' => 'active'], $audit->facts);
        $this->assertSame($user->id, $audit->subject_id);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_management_list_and_edit_render_all_four_roles_without_private_case_content(): void
    {
        $dean = $this->staff();
        $this->actingAs($this->admin())->get(route('admin.users.index'))->assertOk()
            ->assertSee('Guidance / SAO')->assertSee($dean->email)->assertSee(route('admin.users.edit', $dean))
            ->assertDontSee(ConsultationCase::first()->request->concern_description);
        $this->get(route('admin.users.index', ['role' => 'guidance_sao']))->assertOk()->assertDontSee($dean->email);
        $this->get(route('admin.users.edit', $dean))->assertOk()->assertSee('name="account_revision"', false)
            ->assertDontSee('name="role"', false)->assertDontSee('name="department_name"', false);
    }

    #[DataProvider('manageableRoles')]
    public function test_other_roles_cannot_view_or_change_accounts(string $role): void
    {
        $actor = $this->staff($role);
        $target = $this->staff();
        $this->actingAs($actor)->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.users.edit', $target))->assertForbidden();
        $this->put(route('admin.users.update', $target), $this->fields($target))->assertForbidden();
        $this->post(route('admin.users.store'), $this->creation('faculty'))->assertForbidden();
        $this->post(route('admin.users.toggle', $target), $this->revision($target))->assertForbidden();
        $this->delete(route('admin.users.destroy', $target), $this->revision($target))->assertForbidden();
    }

    public function test_admin_cannot_create_modify_delete_or_deactivate_admin_accounts(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.users.store'), $this->creation('admin'))->assertSessionHasErrors('role');
        $this->get(route('admin.users.edit', $admin))->assertForbidden();
        $this->put(route('admin.users.update', $admin), $this->fields($admin))->assertForbidden();
        $this->post(route('admin.users.toggle', $admin), $this->revision($admin))->assertForbidden();
        $this->delete(route('admin.users.destroy', $admin), $this->revision($admin))->assertForbidden();
        $this->assertSame('active', $admin->fresh()->account_status);
    }

    public function test_staff_details_synchronize_and_email_change_revokes_both_reset_links_without_mail(): void
    {
        Mail::fake();
        Notification::fake();
        $user = $this->staff();
        $user->forceFill(['email_verified_at' => now(), 'remember_token' => 'old-token'])->save();
        $oldEmail = $user->email;
        $newEmail = 'updated-dean@example.test';
        foreach ([$oldEmail, $newEmail, 'unrelated@example.test'] as $email) DB::table('password_reset_tokens')->insert(['email' => strtoupper($email), 'token' => 'fictional-reset-token', 'created_at' => now()]);
        $data = array_replace($this->fields($user), ['name' => 'Fictional Updated Dean', 'email' => strtoupper($newEmail),
            'institutional_id' => 'DEAN-EDITED', 'position_title' => 'Department Dean', 'office_location' => 'Office 302', 'contact_number' => '09111111111']);
        $this->actingAs($this->admin())->put(route('admin.users.update', $user), $data)->assertRedirect(route('admin.users.edit', $user))->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame($newEmail, $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame('old-token', $user->remember_token);
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'UNRELATED@EXAMPLE.TEST']);
        $this->assertDatabaseHas('staff_profiles', ['user_id' => $user->id, 'employee_number' => 'DEAN-EDITED', 'office_name' => 'Office 302', 'can_accept_consultations' => false]);
        $audit = AuditLog::where('action', 'account.updated')->sole();
        $this->assertContains('email', $audit->facts['changed_fields']);
        $this->assertContains('institutional_id', $audit->facts['changed_fields']);
        $serialized = json_encode($audit->facts);
        foreach ([$newEmail, $oldEmail, 'Fictional Updated Dean', 'DEAN-EDITED', '09111111111', 'old-token'] as $private) $this->assertStringNotContainsString($private, $serialized);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_role_department_and_office_scope_cannot_be_reassigned_through_edit(): void
    {
        $user = $this->staff();
        $oldDepartment = $user->department_name;
        $oldOfficeType = $user->office_type;
        $this->actingAs($this->admin())->put(route('admin.users.update', $user), array_replace($this->fields($user), ['role' => 'admin']))->assertSessionHasErrors('role');
        $this->put(route('admin.users.update', $user), array_replace($this->fields($user), ['department_name' => 'Another Department']))->assertSessionHasErrors('account');
        $this->put(route('admin.users.update', $user), $this->fields($user) + ['office_type' => 'student_affairs', 'password' => 'not-allowed'])->assertSessionHasNoErrors();
        $this->assertSame('dean', $user->fresh()->role);
        $this->assertSame($oldDepartment, $user->fresh()->department_name);
        $this->assertSame($oldOfficeType, $user->fresh()->office_type);
        $this->assertTrue(Hash::check('password123', $user->fresh()->password));
    }

    public function test_student_update_preserves_verified_academic_profile_and_staff_permissions(): void
    {
        $user = $this->staff('student');
        $before = DB::table('student_profiles')->where('user_id', $user->id)->first();
        $this->actingAs($this->admin())->put(route('admin.users.update', $user), $this->fields($user) + [
            'program_code' => 'BAD', 'year_level' => 'BAD', 'position_title' => 'Faculty Adviser', 'office_location' => 'Dean Office',
        ])->assertSessionHasNoErrors();
        $this->assertEquals($before, DB::table('student_profiles')->where('user_id', $user->id)->first());
        $this->assertNull($user->fresh()->position_title);
        $this->assertDatabaseMissing('staff_profiles', ['user_id' => $user->id]);
    }

    public function test_stale_edit_toggle_and_delete_do_not_overwrite_new_account_changes(): void
    {
        $user = $this->staff();
        $old = $this->fields($user);
        $user->update(['office_location' => 'Office 707']);
        $this->actingAs($this->admin())->put(route('admin.users.update', $user), $old)->assertSessionHasErrors('account_revision');
        $this->post(route('admin.users.toggle', $user), $old)->assertSessionHasErrors('account_revision');
        $this->delete(route('admin.users.destroy', $user), $old)->assertSessionHasErrors('account_revision');
        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertSame('Office 707', $user->fresh()->office_location);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'account.updated']);
    }

    public function test_duplicate_email_and_identifier_errors_are_generic_and_case_insensitive(): void
    {
        $existing = $this->staff();
        $data = array_replace($this->creation('guidance_sao'), ['email' => strtoupper($existing->email)]);
        $this->actingAs($this->admin())->post(route('admin.users.store'), $data)->assertSessionHasErrors('email');
        $this->assertStringNotContainsString($existing->email, session('errors')->first('email'));
        $data = array_replace($this->creation('guidance_sao'), ['institutional_id' => strtolower($existing->institutional_id)]);
        $this->post(route('admin.users.store'), $data)->assertSessionHasErrors('institutional_id');
        $this->assertStringNotContainsString($existing->institutional_id, session('errors')->first('institutional_id'));
    }

    public function test_designated_intake_user_cannot_be_deleted_and_deactivation_never_falls_back(): void
    {
        $user = $this->staff();
        $slot = IntakeRoute::where('route_code', 'dean')->sole();
        $slot->update(['mode' => 'assigned', 'recipient_user_id' => $user->id]);
        $this->actingAs($this->admin())->delete(route('admin.users.destroy', $user), $this->revision($user))->assertSessionHasErrors('account');
        $this->post(route('admin.users.store'), $this->creation('dean'))->assertSessionHasNoErrors();
        $this->post(route('admin.users.toggle', $user), $this->revision($user))->assertSessionHasNoErrors();
        $this->assertSame('inactive', $user->fresh()->account_status);
        $this->assertSame($user->id, $slot->fresh()->recipient_user_id);
        $this->expectException(ValidationException::class);
        app(IntakeRoutingService::class)->resolve('dean');
    }

    public function test_two_active_office_accounts_require_explicit_intake_assignment(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), $this->creation('guidance_sao'))->assertSessionHasNoErrors();
        $this->expectException(ValidationException::class);
        app(IntakeRoutingService::class)->resolve('guidance_sao');
    }

    public function test_active_case_and_teaching_assignments_prevent_soft_delete(): void
    {
        $faculty = $this->staff('faculty');
        $student = $this->staff('student');
        $this->actingAs($this->admin())->delete(route('admin.users.destroy', $faculty), $this->revision($faculty))->assertSessionHasErrors('account');
        $this->delete(route('admin.users.destroy', $student), $this->revision($student))->assertSessionHasErrors('account');
        $this->assertNotNull($faculty->fresh());
        $this->assertNotNull($student->fresh());
    }

    public function test_unused_office_account_can_be_soft_deleted_without_removing_profile_history(): void
    {
        $this->actingAs($this->admin())->post(route('admin.users.store'), $this->creation('guidance_sao'))->assertSessionHasNoErrors();
        $user = User::where('email', 'new-guidance_sao@example.test')->sole();
        $this->delete(route('admin.users.destroy', $user), $this->revision($user))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('users', ['id' => $user->id, 'account_status' => 'inactive']);
        $this->assertDatabaseHas('staff_profiles', ['user_id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.deleted', 'subject_id' => $user->id]);
    }

    public function test_inactive_actor_is_rechecked_inside_account_write_lock(): void
    {
        $actor = $this->admin();
        $user = $this->staff();
        $revision = $this->revision($user)['account_revision'];
        User::whereKey($actor->id)->update(['account_status' => 'inactive']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        DB::transaction(fn () => app(ManagedAccountService::class)->lockTarget($actor, $user, $revision));
    }

    public function test_audit_failure_rolls_back_account_and_staff_profile_creation(): void
    {
        $before = User::count();
        $this->mock(AuditService::class)->shouldReceive('log')->once()->andThrow(new \RuntimeException('Audit unavailable.'));
        $this->actingAs($this->admin())->post(route('admin.users.store'), $this->creation('dean'))->assertServerError();
        $this->assertSame($before, User::count());
        $this->assertDatabaseMissing('staff_profiles', ['employee_number' => 'NEW-dean']);
    }
}
