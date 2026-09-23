<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\ClassOffering;
use App\Models\ConsultationRequest;
use App\Models\StudyLoad;
use App\Models\User;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_malformed_enrollment_old_input_redisplays_errors_without_writes_or_server_error(): void
    {
        $student = $this->newStudent();
        $url = route('admin.academic.index', ['tab' => 'enrollments']);
        $snapshot = static function (): array {
            $rows = [];
            foreach (['study_loads', 'study_load_items', 'class_offerings', 'faculty_assignments', 'student_profiles', 'audit_logs'] as $table) {
                $rows[$table] = \Illuminate\Support\Facades\DB::table($table)->orderBy('id')->get()->toJson();
            }
            return $rows;
        };
        $before = $snapshot();
        $this->withCookie(config('session.cookie'), \Illuminate\Support\Str::random(40));
        $this->actingAs($this->admin());
        foreach (['not-an-array', [['nested-value']]] as $classIds) {
            $malformed = array_replace($this->payload($student), ['class_offering_ids' => $classIds,
                'enrollment_revision' => ['invalid'], 'student_user_id' => ['invalid'], 'program_code' => ['invalid'],
                'program_name' => ['invalid'], 'year_level' => ['invalid'], 'section_code' => ['invalid'], 'source_reference' => ['invalid']]);
            $this->from($url)->post(route('admin.academic.enrollments.store'), $malformed)->assertRedirect($url)
                ->assertSessionHasErrors(['enrollment_revision', 'student_user_id', 'program_code', 'program_name', 'year_level', 'section_code', 'source_reference']);
            $this->get($url)->assertOk()->assertSee('Verify enrollment')->assertSee('The enrollment revision field must be an integer.');
            $this->assertSame($before, $snapshot());
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
    }

    private function admin(): User { return User::where('role', User::ROLE_ADMIN)->firstOrFail(); }

    private function newStudent(): User
    {
        return User::create(['name' => 'New Sample Student', 'email' => 'newstudent@example.test', 'institutional_id' => '29999999', 'password' => 'password123', 'role' => User::ROLE_STUDENT, 'account_status' => 'active']);
    }

    private function payload(User $student): array
    {
        return ['enrollment_revision' => StudyLoad::where('student_user_id',$student->id)->first()?->enrollment_revision ?? 0, 'student_user_id' => $student->id, 'academic_term_id' => AcademicTerm::firstOrFail()->id,
            'program_code' => 'BSIT', 'program_name' => 'Bachelor of Science in Information Technology', 'year_level' => '3', 'section_code' => '3A',
            'source_reference' => 'FICTIONAL enrollment fixture 2026-001', 'verified' => '1', 'class_offering_ids' => ClassOffering::orderBy('id')->take(2)->pluck('id')->all()];
    }

    public function test_enrollment_pages_and_writes_are_admin_only(): void
    {
        $load = StudyLoad::firstOrFail();
        $url = route('admin.academic.index', ['tab' => 'enrollments']);
        $this->get($url)->assertRedirect(route('login'));
        foreach (User::where('role', '!=', User::ROLE_ADMIN)->get()->unique('role') as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
            $this->post(route('admin.academic.enrollments.store'), [])->assertForbidden();
            $this->patch(route('admin.academic.enrollments.update', $load), [])->assertForbidden();
        }
        $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('Save verified enrollment');
        $this->get(route('admin.academic.index', ['tab' => 'enrollments', 'edit' => $load->id]))->assertOk()->assertSee('Enrollment record');
    }

    public function test_verified_encoding_enables_exact_subject_routing_for_a_new_student(): void
    {
        $student = $this->newStudent();
        $data = $this->payload($student);
        $this->actingAs($this->admin())->post(route('admin.academic.enrollments.store'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $load = StudyLoad::currentVerified()->where('student_user_id', $student->id)->firstOrFail();
        $this->assertSame(2, $load->items()->count());
        $this->assertSame($data['source_reference'], $load->source_reference);
        $item = $load->items()->firstOrFail();
        $this->flushSession(); // The student uses a different browser session from the administrator.
        $this->actingAs($student)->get(route('student.study-load'))->assertOk()->assertSee($item->classOffering->edp_code);
        $this->post(route('student.requests.store'), ['study_load_item_id' => $item->id, 'concern_title' => 'Review my class project',
            'concern_description' => 'Please help me review the scope of my class project.', 'preferred_mode' => 'Either', 'privacy_acknowledgment' => '1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('consultation_requests', ['student_id' => $student->id, 'study_load_item_id' => $item->id,
            'assigned_faculty_id' => $item->classOffering->activeFacultyAssignment->faculty_user_id]);
    }

    public function test_update_preserves_referenced_items_as_dropped_and_reuses_them_on_reenrollment(): void
    {
        $request = ConsultationRequest::firstOrFail();
        $item = $request->studyLoadItem;
        $load = $item->studyLoad;
        $data = $this->payload($load->student);
        $data['class_offering_ids'] = $load->items()->whereKeyNot($item->id)->pluck('class_offering_id')->all();
        $url = route('admin.academic.enrollments.update', $load);
        $count = $load->items()->count();
        $this->actingAs($this->admin())->patch($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('dropped', $item->fresh()->enrollment_status);
        $this->assertSame($item->id, $request->fresh()->study_load_item_id);
        $this->assertSame($count, $load->items()->count());
        $data['class_offering_ids'][] = $item->class_offering_id;
        $data['enrollment_revision'] = $load->fresh()->enrollment_revision;
        $this->patch($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('enrolled', $item->fresh()->enrollment_status);
        $this->assertSame($count, $load->items()->count());
    }

    public function test_verification_source_and_active_student_are_required(): void
    {
        $student = $this->newStudent();
        $data = $this->payload($student);
        $url = route('admin.academic.enrollments.store');
        $this->actingAs($this->admin());
        foreach (['verified' => '0', 'source_reference' => '', 'class_offering_ids' => [], 'student_user_id' => $this->admin()->id] as $field => $value) {
            $this->post($url, array_replace($data, [$field => $value]))->assertSessionHasErrors($field);
        }
        $student->update(['account_status' => 'inactive']);
        $this->post($url, $data)->assertSessionHasErrors('student_user_id');
        $this->assertDatabaseMissing('study_loads', ['student_user_id' => $student->id]);
    }

    public function test_wrong_term_inactive_classes_and_inactive_subjects_are_rejected_without_partial_writes(): void
    {
        $student = $this->newStudent();
        $data = $this->payload($student);
        $class = ClassOffering::findOrFail($data['class_offering_ids'][0]);
        $term = AcademicTerm::create(['term_name' => 'Historical fixture', 'academic_year' => '2025-2026', 'semester' => 'First Semester', 'start_date' => today()->subYear(), 'end_date' => today()->subMonth(), 'is_active' => false]);
        $this->actingAs($this->admin());
        $url = route('admin.academic.enrollments.store');
        $class->update(['academic_term_id' => $term->id]);
        $this->post($url, $data)->assertSessionHasErrors('class_offering_ids');
        $class->update(['academic_term_id' => $data['academic_term_id'], 'status' => 'inactive']);
        $this->post($url, $data)->assertSessionHasErrors('class_offering_ids');
        $class->update(['status' => 'active']);
        $class->subject->update(['is_active' => false]);
        $this->post($url, $data)->assertSessionHasErrors('class_offering_ids');
        $this->assertDatabaseMissing('study_loads', ['student_user_id' => $student->id]);
    }

    public function test_enrollment_requires_current_term_and_cannot_duplicate_or_change_student_identity(): void
    {
        $load = StudyLoad::firstOrFail();
        $data = $this->payload($load->student);
        $this->actingAs($this->admin())->post(route('admin.academic.enrollments.store'), $data)->assertSessionHasErrors('enrollment_revision');
        $other = $this->newStudent();
        $this->patch(route('admin.academic.enrollments.update', $load), array_replace($data, ['student_user_id' => $other->id]))->assertSessionHasErrors('student_user_id');
        $term = $load->term;
        foreach ([['is_active' => false], ['is_active' => true, 'end_date' => \App\Support\SchoolTime::today()->subDay()], ['end_date' => \App\Support\SchoolTime::today()->addMonth(), 'start_date' => \App\Support\SchoolTime::today()->addDay()]] as $change) {
            $term->update($change);
            $this->post(route('admin.academic.enrollments.store'), $this->payload($other))->assertSessionHasErrors('academic_term_id');
        }
        $this->assertDatabaseMissing('study_loads', ['student_user_id' => $other->id]);
    }
}
