<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\ClassOffering;
use App\Models\ConsultationRequest;
use App\Models\FacultyAssignment;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AcademicRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
    }

    private function admin(): User
    {
        return User::where('role', User::ROLE_ADMIN)->firstOrFail();
    }

    private function termData(array $overrides = []): array
    {
        return array_replace([
            'term_name' => 'Second Semester 2026-2027', 'academic_year' => '2026-2027',
            'semester' => 'Second Semester', 'start_date' => '2027-01-05', 'end_date' => '2027-05-28', 'is_active' => 0,
        ], $overrides);
    }

    private function offeringData(array $overrides = []): array
    {
        $data = array_replace([
            'academic_term_id' => AcademicTerm::firstOrFail()->id, 'subject_id' => Subject::firstOrFail()->id,
            'edp_code' => 'TEST-EDP-101', 'program_code' => 'BSIT', 'section_code' => '3C',
            'day_of_week' => 'Tuesday', 'start_time' => '08:00', 'end_time' => '09:30',
            'room_or_link' => 'Room 101', 'delivery_mode' => 'Face-to-face', 'status' => 'active',
        ], $overrides);
        $meeting = collect($data)->only(['day_of_week','start_time','end_time','room_or_link','delivery_mode'])->all();
        return collect($data)->except(array_keys($meeting))->all() + ['meetings'=>[$meeting], 'schedule_revision'=>0];
    }

    private function offeringPayload(ClassOffering $offering, array $overrides = []): array
    {
        $offering = $offering->fresh('meetings');
        $meeting = $offering->meetings->sole();
        return $this->offeringData(array_replace($offering->only([
            'academic_term_id','subject_id','edp_code','program_code','section_code','status',
        ]), $meeting->only(['day_of_week','start_time','end_time','room_or_link','delivery_mode']),
            ['schedule_revision'=>$offering->schedule_revision], $overrides));
    }

    public function test_academic_records_and_edits_are_admin_only(): void
    {
        $this->get(route('admin.academic.index'))->assertRedirect(route('login'));
        $offering = ClassOffering::firstOrFail();
        foreach (User::where('role', '!=', User::ROLE_ADMIN)->get()->unique('role') as $user) {
            $this->actingAs($user)->get(route('admin.academic.index'))->assertForbidden();
            $this->post(route('admin.academic.terms.store'), $this->termData())->assertForbidden();
            $this->post(route('admin.academic.offerings.store'), $this->offeringData())->assertForbidden();
            $this->put(route('admin.academic.offerings.instructor', $offering), ['faculty_user_id' => null, 'schedule_revision'=>$offering->fresh()->schedule_revision])->assertForbidden();
        }
        $this->actingAs($this->admin());
        foreach (['terms' => AcademicTerm::firstOrFail(), 'subjects' => Subject::firstOrFail(), 'offerings' => $offering] as $tab => $record) {
            $this->get(route('admin.academic.index', ['tab' => $tab]))->assertOk()->assertDontSee('Coming soon');
            $this->get(route('admin.academic.index', ['tab' => $tab, 'edit' => $record->id]))->assertOk();
        }
    }

    public function test_current_term_switch_preserves_existing_records_and_current_term_edits_keep_it_active(): void
    {
        $old = AcademicTerm::firstOrFail();
        $before = DB::table('study_load_items')->orderBy('id')->get()->toArray();
        $this->actingAs($this->admin())->post(route('admin.academic.terms.store'), $this->termData(['is_active' => 1]))->assertSessionHasNoErrors();
        $new = AcademicTerm::where('semester', 'Second Semester')->firstOrFail();
        $this->assertFalse($old->fresh()->is_active);
        $this->assertTrue($new->is_active);
        $this->assertSame(1, AcademicTerm::where('is_active', true)->count());
        $this->patch(route('admin.academic.terms.update', $new), $this->termData(['is_active' => 1, 'term_name' => 'Updated term title']))->assertSessionHasNoErrors();
        $this->assertTrue($new->fresh()->is_active);
        $this->assertEquals($before, DB::table('study_load_items')->orderBy('id')->get()->toArray());
        $this->assertDatabaseHas('study_loads', ['academic_term_id' => $old->id]);
    }

    public function test_term_dates_year_duplicates_and_recorded_identity_are_validated(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.academic.terms.store'), $this->termData(['end_date' => '2027-01-04']))->assertSessionHasErrors('end_date');
        $this->post(route('admin.academic.terms.store'), $this->termData(['academic_year' => '2026-2028']))->assertSessionHasErrors('academic_year');
        $this->post(route('admin.academic.terms.store'), $this->termData(['semester' => 'First Semester']))->assertSessionHasErrors('semester');
        $existing = AcademicTerm::firstOrFail();
        $this->patch(route('admin.academic.terms.update', $existing), $this->termData(['is_active' => 1]))->assertSessionHasErrors('semester');
        $this->assertSame('First Semester', $existing->fresh()->semester);
        $this->assertTrue($existing->fresh()->is_active);
        $this->assertSame(1, AcademicTerm::count());
    }

    public function test_subjects_can_be_created_edited_and_deactivated_without_changing_recorded_codes(): void
    {
        $this->actingAs($this->admin());
        $data = ['subject_code' => ' new101 ', 'subject_title' => 'New subject', 'units' => 3, 'is_active' => 1];
        $this->post(route('admin.academic.subjects.store'), $data)->assertSessionHasNoErrors();
        $subject = Subject::where('subject_code', 'NEW101')->firstOrFail();
        $this->patch(route('admin.academic.subjects.update', $subject), array_replace($data, ['subject_title' => 'Edited subject', 'units' => 2.5, 'is_active' => 0]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'subject_title' => 'Edited subject', 'units' => 2.5, 'is_active' => false]);
        $this->post(route('admin.academic.subjects.store'), $data)->assertSessionHasErrors('subject_code');
        $this->post(route('admin.academic.subjects.store'), array_replace($data, ['subject_code' => ['invalid']]))->assertSessionHasErrors('subject_code');
        $this->post(route('admin.academic.subjects.store'), array_replace($data, ['subject_code' => 'NEW102', 'units' => -1]))->assertSessionHasErrors('units');
        $used = Subject::firstOrFail();
        $this->patch(route('admin.academic.subjects.update', $used), array_replace($data, ['subject_code' => 'REPLACED']))->assertSessionHasErrors('subject_code');
        $this->assertSame('IT311', $used->fresh()->subject_code);
    }

    public function test_edp_is_unique_within_term_and_can_repeat_in_another_term(): void
    {
        $this->actingAs($this->admin());
        $data = $this->offeringData(['edp_code' => ' edp-new-a ']);
        $this->post(route('admin.academic.offerings.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('class_offerings', ['edp_code' => 'EDP-NEW-A', 'academic_term_id' => $data['academic_term_id']]);
        $this->post(route('admin.academic.offerings.store'), $data)->assertSessionHasErrors('edp_code');
        $term = AcademicTerm::create($this->termData());
        $this->post(route('admin.academic.offerings.store'), array_replace($data, ['academic_term_id' => $term->id]))->assertSessionHasNoErrors();
        $this->assertSame(2, ClassOffering::where('edp_code', 'EDP-NEW-A')->count());
    }

    public function test_class_validation_rejects_missing_references_invalid_days_and_invalid_times(): void
    {
        $this->actingAs($this->admin());
        foreach ([['academic_term_id' => 9999], ['subject_id' => 9999], ['day_of_week' => 'MWF'], ['end_time' => '08:00'], ['start_time' => '25:00'], ['edp_code' => ['invalid']]] as $bad) {
            $this->post(route('admin.academic.offerings.store'), $this->offeringData($bad))->assertSessionHasErrors(in_array(array_key_first($bad), ['day_of_week','start_time','end_time'], true) ? 'meetings.0.'.array_key_first($bad) : array_key_first($bad));
        }
        $subject = Subject::firstOrFail();
        $subject->update(['is_active' => false]);
        $this->post(route('admin.academic.offerings.store'), $this->offeringData(['subject_id' => $subject->id]))->assertSessionHasErrors('subject_id');
        $this->assertSame(5, ClassOffering::count());
    }

    public function test_recorded_offering_identity_is_immutable_and_schedule_updates_keep_references(): void
    {
        $this->actingAs($this->admin());
        $offering = ClassOffering::firstOrFail();
        $items = DB::table('study_load_items')->where('class_offering_id', $offering->id)->orderBy('id')->get()->toArray();
        $term = AcademicTerm::create($this->termData());
        foreach ([['academic_term_id' => $term->id], ['subject_id' => Subject::whereKeyNot($offering->subject_id)->firstOrFail()->id], ['edp_code' => 'REPLACED-EDP']] as $bad) {
            $this->patch(route('admin.academic.offerings.update', $offering), $this->offeringPayload($offering, $bad))->assertSessionHasErrors('edp_code');
        }
        $this->patch(route('admin.academic.offerings.update', $offering), $this->offeringPayload($offering, ['room_or_link' => 'Room 999', 'status' => 'inactive']))->assertSessionHasNoErrors();
        $this->assertSame('EDP-311-A', $offering->fresh()->edp_code);
        $this->assertSame('inactive', $offering->fresh()->status);
        $this->assertSame('Room 999', $offering->fresh()->room_or_link);
        $this->assertEquals($items, DB::table('study_load_items')->where('class_offering_id', $offering->id)->orderBy('id')->get()->toArray());
    }

    public function test_instructor_reassignment_keeps_previous_rows_and_does_not_reassign_existing_requests(): void
    {
        $this->actingAs($this->admin());
        $offering = ClassOffering::firstOrFail();
        $oldAssignment = FacultyAssignment::where('class_offering_id', $offering->id)->firstOrFail();
        $other = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $request = ConsultationRequest::firstOrFail();
        $route = route('admin.academic.offerings.instructor', $offering);
        $this->put($route, ['faculty_user_id' => $other->id, 'schedule_revision'=>$offering->fresh()->schedule_revision])->assertSessionHasNoErrors();
        $this->assertFalse($oldAssignment->fresh()->is_active);
        $this->assertSame(1, FacultyAssignment::where('class_offering_id', $offering->id)->where('is_active', true)->count());
        $this->assertDatabaseHas('faculty_assignments', ['class_offering_id' => $offering->id, 'faculty_user_id' => $other->id, 'is_active' => true]);
        $this->assertSame($request->assigned_faculty_id, $request->fresh()->assigned_faculty_id);
        $this->put($route, ['faculty_user_id' => $oldAssignment->faculty_user_id, 'schedule_revision'=>$offering->fresh()->schedule_revision])->assertSessionHasNoErrors();
        $this->put($route, ['faculty_user_id' => $oldAssignment->faculty_user_id, 'schedule_revision'=>$offering->fresh()->schedule_revision])->assertSessionHasNoErrors();
        $this->assertSame(2, FacultyAssignment::where('class_offering_id', $offering->id)->count());
        $this->put($route, ['faculty_user_id' => null, 'schedule_revision'=>$offering->fresh()->schedule_revision])->assertSessionHasNoErrors();
        $this->assertSame(0, FacultyAssignment::where('class_offering_id', $offering->id)->where('is_active', true)->count());
        $this->assertSame(2, FacultyAssignment::where('class_offering_id', $offering->id)->count());
    }

    public function test_only_active_faculty_accounts_can_be_assigned(): void
    {
        $this->actingAs($this->admin());
        $offering = ClassOffering::firstOrFail();
        $route = route('admin.academic.offerings.instructor', $offering);
        $old = $offering->activeFacultyAssignment;
        $student = User::where('role', User::ROLE_STUDENT)->firstOrFail();
        $inactive = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $inactive->update(['account_status' => 'inactive']);
        $deleted = User::where('email', 'faculty3@consulta.ai')->firstOrFail();
        $deleted->delete();
        foreach ([$student->id, $inactive->id, $deleted->id, 99999] as $id) {
            $this->put($route, ['faculty_user_id' => $id, 'schedule_revision'=>$offering->fresh()->schedule_revision])->assertSessionHasErrors('faculty_user_id');
        }
        $this->put($route, [])->assertSessionHasErrors('faculty_user_id');
        $this->assertTrue($old->fresh()->is_active);
        $this->assertSame(1, FacultyAssignment::where('class_offering_id', $offering->id)->count());
    }

    public function test_instructor_schedule_overlap_is_rejected_but_adjacent_classes_are_allowed(): void
    {
        $this->actingAs($this->admin());
        $offering = ClassOffering::firstOrFail(); // Monday 09:00-10:30.
        $facultyId = $offering->activeFacultyAssignment->faculty_user_id;
        $second = app(\App\Services\AcademicOfferingService::class)->save(new ClassOffering, $this->offeringData(['day_of_week' => 'Monday', 'start_time' => '10:00', 'end_time' => '11:00']), $this->admin());
        $route = route('admin.academic.offerings.instructor', $second);
        $this->put($route, ['faculty_user_id' => $facultyId, 'schedule_revision'=>$second->fresh()->schedule_revision])->assertSessionHasErrors('faculty_user_id');
        $this->assertSame(0, FacultyAssignment::where('class_offering_id', $second->id)->count());
        $second = app(\App\Services\AcademicOfferingService::class)->save($second, $this->offeringPayload($second, ['start_time'=>'10:30','end_time'=>'11:30']), $this->admin());
        $this->put($route, ['faculty_user_id' => $facultyId, 'schedule_revision'=>$second->fresh()->schedule_revision])->assertSessionHasNoErrors();
        $this->patch(route('admin.academic.offerings.update', $second), $this->offeringPayload($second, ['start_time' => '10:15']))->assertSessionHasErrors('faculty_user_id');
        $this->assertSame('10:30', substr($second->fresh()->start_time, 0, 5));
        $nextTerm = AcademicTerm::create($this->termData());
        $future = app(\App\Services\AcademicOfferingService::class)->save(new ClassOffering, $this->offeringData(['academic_term_id' => $nextTerm->id, 'day_of_week' => 'Monday', 'start_time' => '09:00', 'end_time' => '10:30']), $this->admin());
        $this->put(route('admin.academic.offerings.instructor', $future), ['faculty_user_id' => $facultyId, 'schedule_revision'=>$future->fresh()->schedule_revision])->assertSessionHasNoErrors();
    }
}
