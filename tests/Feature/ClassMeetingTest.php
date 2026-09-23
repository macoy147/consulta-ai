<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AppointmentSchedule, AuditLog, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAssignment, StudyLoad, StudyLoadItem, Subject, User};
use App\Services\{AcademicOfferingService, AuditService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ClassMeetingTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $faculty;
    private AcademicTerm $term;
    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00','UTC'));
        $this->admin = $this->user('admin', 'CM-ADMIN');
        $this->faculty = $this->user('faculty', 'CM-FACULTY');
        $this->term = AcademicTerm::create(['term_name'=>'Meeting fixture term','academic_year'=>'2026-2027',
            'semester'=>'First Semester','start_date'=>'2026-06-01','end_date'=>'2026-12-31','is_active'=>true]);
        $this->subject = Subject::create(['subject_code'=>'CM101','subject_title'=>'Fictional class','units'=>3,'is_active'=>true]);
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2026_09_21_000040_add_class_offering_meetings.php');
    }

    private function user(string $role, string $id): User
    {
        return User::forceCreate(['institutional_id'=>$id,'name'=>'Fictional '.$id,'email'=>strtolower($id).'@example.test',
            'password'=>'password123','role'=>$role,'account_status'=>'active','email_verified_at'=>now()]);
    }

    private function block(string $day = 'Monday', string $start = '09:00', string $end = '10:00'): array
    {
        return ['day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,'room_or_link'=>'Private room fixture','delivery_mode'=>'Face-to-face'];
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['academic_term_id'=>$this->term->id,'subject_id'=>$this->subject->id,'edp_code'=>'CM-101',
            'program_code'=>'BSIT','section_code'=>'1A','status'=>'active','schedule_revision'=>0,
            'meetings'=>[$this->block(), $this->block('Wednesday','11:00','12:00')]], $overrides);
    }

    private function save(array $overrides = [], ?ClassOffering $offering = null): ClassOffering
    {
        return app(AcademicOfferingService::class)->save($offering ?? new ClassOffering, $this->payload($overrides), $this->admin);
    }

    private function invalid(callable $operation, string $field): void
    {
        try { $operation(); $this->fail('Expected validation rejection for '.$field); }
        catch (ValidationException $exception) { $this->assertArrayHasKey($field, $exception->errors()); }
    }

    private function booking(User $student, User $provider, string $start = '2026-09-23 14:15', string $end = '2026-09-23 14:45', string $status = 'confirmed'): AppointmentSchedule
    {
        $number = ConsultationRequest::count() + 1;
        $request = ConsultationRequest::create(['request_number'=>'CR-CM-'.$number,'student_id'=>$student->id,'academic_term_id'=>$this->term->id,
            'assigned_faculty_id'=>$provider->id,'request_type'=>'general','concern_title'=>'Fictional consultation',
            'concern_description'=>'Fictional private consultation fixture.','preferred_mode'=>'Either','request_status'=>'schedule_proposed','submitted_at'=>now()]);
        $case = ConsultationCase::create(['case_number'=>'CASE-CM-'.$number,'consultation_request_id'=>$request->id,'student_id'=>$student->id,
            'assigned_user_id'=>$provider->id,'assigned_role'=>'faculty','case_status'=>'scheduled','priority'=>'Normal','opened_at'=>now()]);
        $meeting = AppointmentSchedule::create(['consultation_case_id'=>$case->id,'student_id'=>$student->id,'provider_user_id'=>$provider->id,
            'scheduled_start'=>SchoolTime::utc(SchoolTime::at(substr($start,0,10),substr($start,11))),
            'scheduled_end'=>SchoolTime::utc(SchoolTime::at(substr($end,0,10),substr($end,11))),
            'mode'=>'Online','status'=>$status,'proposed_by'=>$provider->id,'meeting_number'=>1,'revision'=>1]);
        $case->update(['current_appointment_id'=>$meeting->id]);
        return $meeting;
    }

    private function enroll(ClassOffering $offering, User $student, array $loadChanges = [], array $itemChanges = []): StudyLoad
    {
        $load = StudyLoad::create(array_replace(['student_user_id'=>$student->id,'academic_term_id'=>$this->term->id,
            'program_code'=>'BSIT','program_name'=>'Fictional program','year_level'=>'1','verified_at'=>now(),'enrollment_status'=>'officially_enrolled'],$loadChanges));
        StudyLoadItem::create(array_replace(['study_load_id'=>$load->id,'class_offering_id'=>$offering->id,'enrollment_status'=>'enrolled'],$itemChanges));
        return $load;
    }

    public function test_schedule_change_cannot_introduce_provider_booking_conflict_or_mutate_booking(): void
    {
        $offering = $this->save();
        $offering = app(AcademicOfferingService::class)->assignInstructor($offering,$this->faculty->id,1,$this->admin);
        $student = $this->user('student','CM-BOOKING');
        $appointment = $this->booking($student,$this->faculty);
        $before = $appointment->fresh()->getAttributes();
        $this->invalid(fn () => $this->save(['schedule_revision'=>2,'meetings'=>[$this->block(),$this->block('Wednesday','14:00','15:00')]],$offering),'meetings');
        $this->assertSame(2,$offering->fresh()->schedule_revision);
        $this->assertSame('11:00:00',$offering->meetings()->where('day_of_week','Wednesday')->sole()->start_time);
        $this->assertSame($before,$appointment->fresh()->getAttributes());
        $this->assertSame($appointment->id,$appointment->consultationCase->fresh()->current_appointment_id);
    }

    public function test_schedule_change_checks_verified_enrolled_student_booking_with_another_provider(): void
    {
        $offering = $this->save();
        $student = $this->user('student','CM-ENROLLED');
        $this->enroll($offering,$student);
        $appointment = $this->booking($student,$this->faculty,'2026-09-23 14:15','2026-09-23 14:45','pending_student_confirmation');
        $this->invalid(fn () => $this->save(['schedule_revision'=>1,'meetings'=>[$this->block('Wednesday','14:00','15:00')]],$offering),'meetings');
        $this->assertSame(1,$offering->fresh()->schedule_revision);
        $this->assertSame('pending_student_confirmation',$appointment->fresh()->status);
    }

    public function test_unverified_dropped_wrong_term_and_inactive_student_records_do_not_grant_current_enrollment(): void
    {
        $offering = $this->save();
        $oldTerm = AcademicTerm::create(['term_name'=>'Old fixture','academic_year'=>'2025-2026','semester'=>'First Semester',
            'start_date'=>'2025-06-01','end_date'=>'2025-12-31','is_active'=>false]);
        foreach ([['verified_at'=>null],[],['academic_term_id'=>$oldTerm->id],[]] as $index=>$loadChanges) {
            $student = $this->user('student','CM-EXCLUDED-'.$index);
            $this->enroll($offering,$student,$loadChanges,$index===1 ? ['enrollment_status'=>'dropped'] : []);
            $this->booking($student,$this->faculty);
            if ($index===3) $student->update(['account_status'=>'inactive']);
        }
        $saved = $this->save(['schedule_revision'=>1,'meetings'=>[$this->block('Wednesday','14:00','15:00')]],$offering);
        $this->assertSame(2,$saved->schedule_revision);
        $this->assertSame(4,AppointmentSchedule::where('status','confirmed')->count());
    }

    public function test_reassignment_to_booked_instructor_is_rejected_and_terminal_booking_is_ignored(): void
    {
        $service = app(AcademicOfferingService::class);
        $offering = $service->assignInstructor($this->save(),$this->faculty->id,1,$this->admin);
        $other = $this->user('faculty','CM-NEW-TEACHER');
        $appointment = $this->booking($this->user('student','CM-UNRELATED'),$other,'2026-09-23 11:15','2026-09-23 11:45','reschedule_requested');
        $this->invalid(fn () => $service->assignInstructor($offering,$other->id,2,$this->admin),'faculty_user_id');
        $this->assertSame($this->faculty->id,$offering->facultyAssignments()->where('is_active',true)->sole()->faculty_user_id);
        $appointment->update(['status'=>'cancelled']);
        $changed = $service->assignInstructor($offering,$other->id,2,$this->admin);
        $this->assertSame(3,$changed->schedule_revision);
        $this->assertSame('cancelled',$appointment->fresh()->status);
    }

    public function test_inactive_class_activation_rechecks_bookings_but_inactive_term_does_not_block(): void
    {
        $offering = $this->save(['status'=>'inactive']);
        $offering = app(AcademicOfferingService::class)->assignInstructor($offering,$this->faculty->id,1,$this->admin);
        $this->booking($this->user('student','CM-ACTIVATE'),$this->faculty,'2026-09-23 11:15','2026-09-23 11:45');
        $this->invalid(fn () => $this->save(['schedule_revision'=>2,'status'=>'active'],$offering),'meetings');
        $this->assertSame('inactive',$offering->fresh()->status);
        $this->term->update(['is_active'=>false]);
        $this->assertSame(3,$this->save(['schedule_revision'=>2,'status'=>'active'],$offering)->schedule_revision);
    }

    public function test_bookings_outside_term_and_completed_or_past_bookings_do_not_block_change(): void
    {
        $offering = app(AcademicOfferingService::class)->assignInstructor($this->save(),$this->faculty->id,1,$this->admin);
        $student = $this->user('student','CM-HISTORY');
        $this->booking($student,$this->faculty,'2026-09-16 14:15','2026-09-16 14:45');
        $this->booking($student,$this->faculty,'2026-09-23 14:15','2026-09-23 14:45','completed');
        $this->booking($student,$this->faculty,'2027-01-06 14:15','2027-01-06 14:45');
        $saved = $this->save(['schedule_revision'=>2,'meetings'=>[$this->block('Wednesday','14:00','15:00')]],$offering);
        $this->assertSame(3,$saved->schedule_revision);
        $this->assertSame(3,AppointmentSchedule::count());
    }

    public function test_cross_midnight_booking_blocks_next_day_class_but_allows_exact_adjacency(): void
    {
        $offering = app(AcademicOfferingService::class)->assignInstructor($this->save(),$this->faculty->id,1,$this->admin);
        $appointment = $this->booking($this->user('student','CM-MIDNIGHT'),$this->faculty,'2026-09-24 23:45','2026-09-25 00:15');
        $this->invalid(fn () => $this->save(['schedule_revision'=>2,'meetings'=>[$this->block('Friday','00:00','01:00')]],$offering),'meetings');
        $saved = $this->save(['schedule_revision'=>2,'meetings'=>[$this->block('Friday','00:15','01:00')]],$offering);
        $this->assertSame(3,$saved->schedule_revision);
        $this->assertSame('confirmed',$appointment->fresh()->status);
    }

    public function test_ongoing_booking_guard_counts_only_its_future_portion(): void
    {
        $offering = app(AcademicOfferingService::class)->assignInstructor($this->save(),$this->faculty->id,1,$this->admin);
        $this->booking($this->user('student','CM-ONGOING'),$this->faculty,'2026-09-24 23:45','2026-09-25 00:45');
        $this->travelTo(Carbon::parse('2026-09-24 16:20:00','UTC')); // Friday 00:20 Philippine time.
        $saved = $this->save(['schedule_revision'=>2,'meetings'=>[$this->block('Thursday','23:50','23:59')]],$offering);
        $this->assertSame(3,$saved->schedule_revision);
        $this->invalid(fn () => $this->save(['schedule_revision'=>3,'meetings'=>[$this->block('Friday','00:30','01:00')]],$saved),'meetings');
    }

    public function test_legacy_booking_conflict_allows_metadata_only_edit_but_cannot_be_worsened(): void
    {
        $offering = app(AcademicOfferingService::class)->assignInstructor($this->save(),$this->faculty->id,1,$this->admin);
        $appointment = $this->booking($this->user('student','CM-LEGACY-OVERLAP'),$this->faculty,'2026-09-23 11:50','2026-09-23 12:30');
        $meetings = [$this->block(),array_replace($this->block('Wednesday','11:00','12:00'),['room_or_link'=>'Updated room','delivery_mode'=>'Online'])];
        $saved = $this->save(['schedule_revision'=>2,'meetings'=>$meetings],$offering);
        $this->assertSame(3,$saved->schedule_revision);
        $this->invalid(fn () => $this->save(['schedule_revision'=>3,'meetings'=>[$this->block(),$this->block('Wednesday','11:00','12:15')]],$saved),'meetings');
        $this->assertSame('12:00:00',$saved->fresh()->meetings()->where('day_of_week','Wednesday')->sole()->end_time);
        $this->assertSame('confirmed',$appointment->fresh()->status);
    }

    public function test_new_offering_has_authoritative_blocks_and_first_block_projection(): void
    {
        $offering = $this->save(['meetings'=>[$this->block('Friday','13:15:27','14:30:41'),$this->block('Monday')]]);
        $this->assertSame(1, $offering->schedule_revision);
        $this->assertSame(['Friday','Monday'], $offering->meetings->pluck('day_of_week')->all());
        $this->assertSame([1,2], $offering->meetings->pluck('position')->all());
        $this->assertSame('Friday', $offering->day_of_week);
        $this->assertSame('13:15:27', $offering->start_time);
        $this->assertSame('14:30:41', $offering->end_time);
        $log = AuditLog::where('action','academic.offering_created')->sole();
        $expectedFacts = ['status'=>'active','academic_term_id'=>$this->term->id,'item_count'=>2,'record_revision'=>1];
        $actualFacts = $log->facts;
        ksort($expectedFacts);
        ksort($actualFacts);
        $this->assertSame($expectedFacts, $actualFacts);
        $this->assertSame($this->admin->id, $log->actor_user_id);
        $this->assertStringNotContainsString('Private room', $log->toJson());
    }

    public function test_schedule_edit_is_atomic_replaces_blocks_and_rejects_stale_revision(): void
    {
        $offering = $this->save();
        $changed = $this->save(['schedule_revision'=>1,'meetings'=>[$this->block('Tuesday','08:00','09:00')]], $offering);
        $this->assertSame(2, $changed->schedule_revision);
        $this->assertSame('Tuesday', $changed->day_of_week);
        $this->assertSame(1, $changed->meetings()->count());
        $this->invalid(fn () => $this->save(['schedule_revision'=>1], $offering), 'schedule_revision');
        $this->assertSame('Tuesday', $offering->fresh()->meetings()->sole()->day_of_week);
        $this->assertSame(2, AuditLog::count());
    }

    public function test_invalid_duplicate_overlapping_and_empty_blocks_write_nothing(): void
    {
        $cases = [
            [[], 'meetings'],
            [[array_replace($this->block(), ['day_of_week'=>'MWF'])], 'meetings.0.day_of_week'],
            [[$this->block('Monday','25:00','26:00')], 'meetings.0.start_time'],
            [[$this->block('Monday','10:00','09:00')], 'meetings.0.end_time'],
            [[$this->block('Monday','10:00','10:00')], 'meetings.0.end_time'],
            [[$this->block(), $this->block()], 'meetings.1.start_time'],
            [[$this->block(), $this->block('Monday','09:59','11:00')], 'meetings.1.start_time'],
            [[array_replace($this->block(), ['delivery_mode'=>'invented'])], 'meetings.0.delivery_mode'],
            [[array_replace($this->block(), ['class_offering_id'=>999])], 'meetings.0'],
            [array_fill(0,29,$this->block()), 'meetings'],
        ];
        foreach ($cases as [$meetings,$field]) $this->invalid(fn () => $this->save(['meetings'=>$meetings]), $field);
        $this->assertDatabaseCount('class_offerings',0);
        $this->assertDatabaseCount('class_offering_meetings',0);
        $this->assertDatabaseCount('audit_logs',0);
    }

    public function test_adjacent_blocks_and_same_time_on_different_days_are_valid(): void
    {
        $offering = $this->save(['meetings'=>[$this->block(),$this->block('Monday','10:00','11:00'),$this->block('Friday')]]);
        $this->assertSame(3,$offering->meetings()->count());
    }

    public function test_missing_revision_and_legacy_flat_input_do_not_silently_create_meetings(): void
    {
        $data = $this->payload(); unset($data['schedule_revision']);
        $this->invalid(fn () => app(AcademicOfferingService::class)->save(new ClassOffering,$data,$this->admin),'schedule_revision');
        $this->invalid(fn () => $this->save(['schedule_revision'=>1]),'schedule_revision');
        $this->invalid(fn () => $this->save(['day_of_week'=>'Monday']),'day_of_week');
        $this->assertDatabaseCount('class_offerings',0);
    }

    public function test_instructor_conflict_checks_nonfirst_block_and_adjacency(): void
    {
        $service = app(AcademicOfferingService::class);
        $first = $this->save();
        $service->assignInstructor($first,$this->faculty->id,1,$this->admin);
        $second = $this->save(['edp_code'=>'CM-102','meetings'=>[$this->block('Tuesday'),$this->block('Wednesday','11:30','12:30')]]);
        $this->invalid(fn () => $service->assignInstructor($second,$this->faculty->id,1,$this->admin),'faculty_user_id');
        $this->assertSame(0,$second->facultyAssignments()->count());
        $second = $this->save(['edp_code'=>'CM-102','schedule_revision'=>1,'meetings'=>[$this->block('Wednesday','12:00','13:00')]],$second);
        $assigned = $service->assignInstructor($second,$this->faculty->id,2,$this->admin);
        $this->assertSame(3,$assigned->schedule_revision);
        $this->assertSame(1,$assigned->facultyAssignments()->where('is_active',true)->count());
    }

    public function test_schedule_update_rechecks_assigned_instructor_conflicts(): void
    {
        $service = app(AcademicOfferingService::class);
        $first = $this->save(); $service->assignInstructor($first,$this->faculty->id,1,$this->admin);
        $second = $this->save(['edp_code'=>'CM-102','meetings'=>[$this->block('Tuesday')]]);
        $second = $service->assignInstructor($second,$this->faculty->id,1,$this->admin);
        $this->invalid(fn () => $this->save(['edp_code'=>'CM-102','schedule_revision'=>2,
            'meetings'=>[$this->block('Tuesday'),$this->block('Wednesday','11:15','11:45')]],$second),'faculty_user_id');
        $this->assertSame(2,$second->fresh()->schedule_revision);
        $this->assertSame('Tuesday',$second->meetings()->sole()->day_of_week);
    }

    public function test_instructor_edit_invalidates_old_schedule_and_preserves_assignment_history(): void
    {
        $service = app(AcademicOfferingService::class);
        $offering = $this->save();
        $service->assignInstructor($offering,$this->faculty->id,1,$this->admin);
        $old = $offering->facultyAssignments()->sole();
        $other = $this->user('faculty','CM-OTHER');
        $this->invalid(fn () => $service->assignInstructor($offering,$other->id,1,$this->admin),'schedule_revision');
        $this->invalid(fn () => $this->save(['schedule_revision'=>1],$offering),'schedule_revision');
        $changed = $service->assignInstructor($offering,$other->id,2,$this->admin);
        $this->assertFalse($old->fresh()->is_active);
        $this->assertSame(2,$changed->facultyAssignments()->count());
        $service->assignInstructor($changed,null,3,$this->admin);
        $this->assertSame(0,$changed->facultyAssignments()->where('is_active',true)->count());
        $this->assertSame(2,$changed->facultyAssignments()->count());
        $this->assertSame(4,$changed->fresh()->schedule_revision);
    }

    public function test_missing_authoritative_blocks_never_fall_back_to_legacy_columns(): void
    {
        $offering = $this->save(); $offering->meetings()->delete();
        $this->invalid(fn () => app(AcademicOfferingService::class)->assignInstructor($offering,$this->faculty->id,1,$this->admin),'meetings');
        $this->assertSame(0,$offering->facultyAssignments()->count());
        $this->assertSame(1,$offering->fresh()->schedule_revision);
    }

    public function test_other_instructor_class_with_missing_blocks_blocks_conflict_clearance(): void
    {
        $service = app(AcademicOfferingService::class);
        $first = $this->save(); $service->assignInstructor($first,$this->faculty->id,1,$this->admin);
        $first->meetings()->delete();
        $second = $this->save(['edp_code'=>'CM-102','meetings'=>[$this->block('Sunday')]]);
        $this->invalid(fn () => $service->assignInstructor($second,$this->faculty->id,1,$this->admin),'faculty_user_id');
        $this->assertSame(0,$second->facultyAssignments()->count());
    }

    public function test_referenced_offering_identity_and_enrollment_items_are_preserved(): void
    {
        $offering = $this->save();
        $student = $this->user('student','CM-STUDENT');
        $load = StudyLoad::create(['student_user_id'=>$student->id,'academic_term_id'=>$this->term->id,
            'program_code'=>'BSIT','program_name'=>'Fictional program','year_level'=>'1','verified_at'=>now()]);
        $item = StudyLoadItem::create(['study_load_id'=>$load->id,'class_offering_id'=>$offering->id]);
        $this->invalid(fn () => $this->save(['edp_code'=>'RENAMED','schedule_revision'=>1],$offering),'edp_code');
        $changed = $this->save(['schedule_revision'=>1,'meetings'=>[$this->block('Saturday')]],$offering);
        $this->assertSame($offering->id,$changed->id);
        $this->assertSame($offering->id,$item->fresh()->class_offering_id);
        $this->assertSame('CM-101',$changed->edp_code);
    }

    public function test_other_assigned_class_with_malformed_blocks_blocks_conflict_clearance(): void
    {
        $service = app(AcademicOfferingService::class);
        $first = $this->save(); $service->assignInstructor($first,$this->faculty->id,1,$this->admin);
        $second = $this->save(['edp_code'=>'CM-102','meetings'=>[$this->block('Sunday')]]);
        $block = $first->meetings()->firstOrFail();
        foreach ([['day_of_week'=>'MWF'],['start_time'=>'25:00'],['end_time'=>'08:00'],['position'=>0]] as $bad) {
            $before = $block->only(array_keys($bad));
            $block->update($bad);
            $this->invalid(fn () => $service->assignInstructor($second,$this->faculty->id,1,$this->admin),'faculty_user_id');
            $block->update($before);
        }
        $first->meetings()->create($this->block('Monday','09:30','10:30') + ['position'=>3]);
        $this->invalid(fn () => $service->assignInstructor($second,$this->faculty->id,1,$this->admin),'faculty_user_id');
        $this->assertSame(0,$second->facultyAssignments()->count());
        $this->assertSame(1,$second->fresh()->schedule_revision);
    }

    public function test_inactive_other_class_does_not_conflict_but_reactivation_rechecks(): void
    {
        $service = app(AcademicOfferingService::class);
        $first = $this->save(); $service->assignInstructor($first,$this->faculty->id,1,$this->admin);
        $second = $this->save(['edp_code'=>'CM-102','status'=>'inactive']);
        $second = $service->assignInstructor($second,$this->faculty->id,1,$this->admin);
        $this->invalid(fn () => $this->save(['edp_code'=>'CM-102','schedule_revision'=>2,'status'=>'active'],$second),'faculty_user_id');
        $this->assertSame('inactive',$second->fresh()->status);
    }

    public function test_service_rechecks_active_admin_and_active_instructor(): void
    {
        $offering = $this->save();
        $this->faculty->update(['account_status'=>'inactive']);
        $this->invalid(fn () => app(AcademicOfferingService::class)->assignInstructor($offering,$this->faculty->id,1,$this->admin),'faculty_user_id');
        $this->admin->update(['account_status'=>'inactive']);
        try { $this->save(['schedule_revision'=>1],$offering); $this->fail('Inactive admin accepted'); }
        catch (HttpException $error) { $this->assertSame(403,$error->getStatusCode()); }
        $this->assertSame(1,$offering->fresh()->schedule_revision);
    }

    public function test_offering_and_assignment_audit_failures_roll_back_all_mutations(): void
    {
        $offering = $this->save();
        $before = $offering->meetings()->get()->toJson();
        $audit = Mockery::mock(AuditService::class);
        $audit->shouldReceive('log')->andThrow(new RuntimeException('Fictional audit failure'));
        $this->app->instance(AuditService::class,$audit);
        $service = new AcademicOfferingService($audit);
        foreach ([fn () => $service->save($offering,$this->payload(['schedule_revision'=>1,'meetings'=>[$this->block('Sunday')]]),$this->admin),
            fn () => $service->assignInstructor($offering,$this->faculty->id,1,$this->admin)] as $operation) {
            try { $operation(); $this->fail('Expected audit rollback'); }
            catch (RuntimeException $error) { $this->assertSame('Fictional audit failure',$error->getMessage()); }
            $this->assertSame(1,$offering->fresh()->schedule_revision);
            $this->assertSame($before,$offering->meetings()->get()->toJson());
            $this->assertSame(0,$offering->facultyAssignments()->count());
        }
        $this->assertSame(1,AuditLog::count());
    }

    public function test_http_offering_and_instructor_routes_require_new_contract_and_admin(): void
    {
        $this->actingAs($this->faculty)->post(route('admin.academic.offerings.store'),$this->payload())->assertForbidden();
        $this->flushSession(); // Separate accounts use separate browser sessions.
        $this->actingAs($this->admin)->post(route('admin.academic.offerings.store'),$this->payload())->assertRedirect()->assertSessionHasNoErrors();
        $offering = ClassOffering::sole();
        $this->put(route('admin.academic.offerings.instructor',$offering),['faculty_user_id'=>$this->faculty->id])->assertSessionHasErrors('schedule_revision');
        $this->put(route('admin.academic.offerings.instructor',$offering),['faculty_user_id'=>$this->faculty->id,'schedule_revision'=>1])->assertRedirect()->assertSessionHasNoErrors();
        $this->patch(route('admin.academic.offerings.update',$offering),$this->payload(['schedule_revision'=>1]))->assertSessionHasErrors('schedule_revision');
        $this->assertSame(2,$offering->fresh()->schedule_revision);
    }

    public function test_migration_backfills_exact_legacy_schedule_and_preserves_original_record(): void
    {
        $migration = $this->migration(); $migration->down();
        $id = DB::table('class_offerings')->insertGetId(['academic_term_id'=>$this->term->id,'subject_id'=>$this->subject->id,
            'edp_code'=>'LEGACY-1','program_code'=>'BSIT','section_code'=>'1A','day_of_week'=>'Friday',
            'start_time'=>'13:15:27','end_time'=>'14:16:42','room_or_link'=>null,'delivery_mode'=>'Online','status'=>'inactive',
            'created_at'=>'2024-02-01 12:00:00','updated_at'=>'2025-03-02 13:00:00']);
        $before = (array) DB::table('class_offerings')->where('id',$id)->first();
        $migration->up();
        $after = (array) DB::table('class_offerings')->where('id',$id)->first();
        $this->assertSame(1,$after['schedule_revision']); unset($after['schedule_revision']);
        $this->assertSame($before,$after);
        $meeting = DB::table('class_offering_meetings')->where('class_offering_id',$id)->sole();
        $this->assertSame(1,$meeting->position);
        foreach (['day_of_week','start_time','end_time','room_or_link','delivery_mode','created_at','updated_at'] as $field) {
            $this->assertSame($before[$field],$meeting->$field);
        }
        $migration->down();
        $this->assertSame($before,(array)DB::table('class_offerings')->where('id',$id)->first());
        $this->assertFalse(Schema::hasTable('class_offering_meetings'));
    }

    public function test_migration_preflight_refuses_ambiguous_legacy_day_without_partial_schema(): void
    {
        $migration = $this->migration(); $migration->down();
        DB::table('class_offerings')->insert(['academic_term_id'=>$this->term->id,'subject_id'=>$this->subject->id,
            'edp_code'=>'LEGACY-BAD','day_of_week'=>'MWF','start_time'=>'09:00','end_time'=>'10:00','delivery_mode'=>'Face-to-face','status'=>'active']);
        try { $migration->up(); $this->fail('Expected preflight refusal'); }
        catch (RuntimeException $error) { $this->assertStringContainsString('legacy class schedules',$error->getMessage()); }
        $this->assertFalse(Schema::hasTable('class_offering_meetings'));
        $this->assertFalse(Schema::hasColumn('class_offerings','schedule_revision'));
        $this->assertSame('MWF',DB::table('class_offerings')->sole()->day_of_week);
    }

    public function test_rollback_refuses_multiple_missing_or_divergent_blocks_before_ddl(): void
    {
        $offering = $this->save();
        foreach (['multiple','missing','divergent'] as $condition) {
            if ($condition === 'missing') $offering->meetings()->delete();
            if ($condition === 'divergent') $offering->meetings()->create($this->block('Sunday') + ['position'=>1]);
            try { $this->migration()->down(); $this->fail('Expected rollback refusal for '.$condition); }
            catch (RuntimeException) { $this->assertTrue(Schema::hasTable('class_offering_meetings')); }
            $this->assertTrue(Schema::hasColumn('class_offerings','schedule_revision'));
            $this->assertDatabaseHas('class_offerings',['id'=>$offering->id]);
        }
    }
}
