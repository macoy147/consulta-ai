<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AuditLog, IntakeRoute, StudentAdviserAssignment, User};
use App\Services\{AuditService, ManagedAccountService, StudentAdviserAssignmentService};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IntakeAccountMutationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $this->admin = $this->user('admin');
        $this->actingAs($this->admin);
    }

    private function user(string $role, ?string $title = null): User
    {
        $number = User::withTrashed()->count() + 1;
        return User::forceCreate(['name' => 'Fictional account '.$number, 'institutional_id' => str_pad((string) $number, 8, '0', STR_PAD_LEFT),
            'email' => 'adviser-account-'.$number.'@example.test', 'password' => 'password123', 'role' => $role,
            'account_status' => 'active', 'position_title' => $title, 'department_name' => $role === 'student' ? null : 'Fictional department']);
    }

    private function revision(User $user): array
    {
        return ['account_revision' => app(ManagedAccountService::class)->revision($user->fresh())];
    }

    private function fields(User $user): array
    {
        return ['name' => $user->name, 'email' => $user->email, 'institutional_id' => $user->institutional_id] + $this->revision($user);
    }

    public static function managedRoles(): array
    {
        return [['faculty', 'faculty_adviser'], ['dean', 'dean'], ['guidance_sao', 'guidance_sao'], ['student', null]];
    }

    #[DataProvider('managedRoles')]
    public function test_supported_creation_increments_only_its_recipient_generation(string $role, ?string $slot): void
    {
        $data = ['name' => 'Fictional created account', 'email' => 'new-account@example.test', 'institutional_id' => '00123456',
            'role' => $role, 'password' => 'Password1234', 'password_confirmation' => 'Password1234',
            'department_name' => 'Fictional department', 'program_code' => 'BSIT', 'year_level' => '4'];
        $this->post(route('admin.users.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('admin.users.index'));
        foreach (IntakeRoute::all() as $route) $this->assertSame($route->route_code === $slot ? 1 : 0, $route->revision);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.created']);
    }

    public function test_admin_title_edit_changes_generation_but_contact_edit_does_not(): void
    {
        $faculty = $this->user('faculty', 'Faculty Member');
        $route = IntakeRoute::where('route_code', 'faculty_adviser')->sole();
        $this->put(route('admin.users.update', $faculty), $this->fields($faculty) + ['position_title' => 'Faculty Adviser'])->assertSessionHasNoErrors();
        $this->assertSame(1, $route->fresh()->revision);
        $this->assertSame('Faculty Adviser', $faculty->fresh()->position_title);
        $this->put(route('admin.users.update', $faculty), $this->fields($faculty) + ['contact_number' => '09000000000'])->assertSessionHasNoErrors();
        $this->assertSame(1, $route->fresh()->revision);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    #[DataProvider('managedRoles')]
    public function test_status_and_deletion_mutations_invalidate_the_relevant_snapshot(string $role, ?string $slot): void
    {
        $target = $this->user($role, $role === 'faculty' ? 'Faculty Adviser' : null);
        $this->post(route('admin.users.toggle', $target), $this->revision($target))->assertSessionHasNoErrors();
        $this->assertSame('inactive', $target->fresh()->account_status);
        $this->post(route('admin.users.toggle', $target), $this->revision($target))->assertSessionHasNoErrors();
        $this->delete(route('admin.users.destroy', $target), $this->revision($target))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('users', ['id' => $target->id]);
        foreach (IntakeRoute::all() as $route) $this->assertSame($route->route_code === $slot ? 3 : 0, $route->revision);
        $this->assertDatabaseCount('audit_logs', 3);
    }

    public function test_audit_failure_rolls_back_account_status_and_generation(): void
    {
        $target = $this->user('faculty', 'Faculty Adviser');
        $before = $target->fresh()->getAttributes();
        $this->mock(AuditService::class)->shouldReceive('log')->once()->andThrow(new \RuntimeException('Fictional audit failure'));
        $this->post(route('admin.users.toggle', $target), $this->revision($target))->assertServerError();
        $this->assertSame($before, $target->fresh()->getAttributes());
        $this->assertSame(0, IntakeRoute::where('route_code', 'faculty_adviser')->sole()->revision);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_missing_intake_slot_prevents_membership_mutation_without_partial_user_changes(): void
    {
        $target = $this->user('faculty', 'Faculty Adviser');
        IntakeRoute::where('route_code', 'faculty_adviser')->delete();
        $this->post(route('admin.users.toggle', $target), $this->revision($target))->assertSessionHasErrors('account');
        $this->assertSame('active', $target->fresh()->account_status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_active_student_and_adviser_cannot_be_deleted_until_assignment_is_explicitly_cleared(): void
    {
        $student = $this->user('student');
        $faculty = $this->user('faculty');
        $term = AcademicTerm::create(['term_name' => 'Fictional current term', 'academic_year' => '2026-2027', 'semester' => 'First Semester',
            'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $assignment = app(StudentAdviserAssignmentService::class)->save($student, $term,
            ['mode' => 'assigned', 'faculty_user_id' => $faculty->id, 'revision' => 0], $this->admin);
        foreach ([$student, $faculty] as $target) {
            $this->delete(route('admin.users.destroy', $target), $this->revision($target))->assertSessionHasErrors('account');
            $this->assertNotNull($target->fresh());
        }
        $this->assertSame(0, IntakeRoute::where('route_code', 'faculty_adviser')->sole()->revision);
        app(StudentAdviserAssignmentService::class)->save($student, $term, ['mode' => 'global_default', 'revision' => 1], $this->admin);
        $this->delete(route('admin.users.destroy', $faculty), $this->revision($faculty))->assertSessionHasNoErrors();
        $this->assertSoftDeleted('users', ['id' => $faculty->id]);
        $this->assertSame('global_default', $assignment->fresh()->mode);
        $this->assertSame(2, $assignment->fresh()->revision);
    }

    public function test_audit_retains_only_bounded_adviser_facts(): void
    {
        $assignment = new StudentAdviserAssignment(['student_user_id' => 123]);
        $assignment->id = 999;
        $audit = app(AuditService::class)->log('academic.adviser_updated', $this->admin, $assignment,
            ['student_user_id' => 123, 'academic_term_id' => 4, 'faculty_user_id' => null, 'record_revision' => 1,
                'adviser_mode' => 'global_default', 'student_name' => 'Private name', 'concern_description' => 'Private text', 'raw_text' => 'Private OCR']);
        $this->assertSame('student_adviser_assignment', $audit->subject_type);
        $this->assertSame(['student_user_id' => 123, 'academic_term_id' => 4, 'faculty_user_id' => null,
            'record_revision' => 1, 'adviser_mode' => 'global_default'], $audit->facts);
        $invalid = app(AuditService::class)->log('academic.adviser_updated', $this->admin, null,
            ['student_user_id' => -1, 'adviser_mode' => 'private text', 'record_revision' => 'not-a-number']);
        $this->assertSame([], $invalid->facts);
    }
}
