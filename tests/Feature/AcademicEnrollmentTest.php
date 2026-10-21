<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AppointmentSchedule, AuditLog, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAssignment, StudyLoad, StudyLoadItem, Subject, User};
use App\Services\{AcademicEnrollmentService, AuditService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AcademicEnrollmentTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $student;
    private User $faculty;
    private AcademicTerm $term;
    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00','UTC'));
        $this->admin=$this->user('admin','EN-ADMIN');
        $this->student=$this->user('student','00123456');
        $this->faculty=$this->user('faculty','EN-FACULTY');
        $this->term=AcademicTerm::create(['term_name'=>'Fictional first term','academic_year'=>'2026-2027','semester'=>'First Semester',
            'start_date'=>'2026-06-01','end_date'=>'2026-12-31','is_active'=>true]);
        $this->subject=Subject::create(['subject_code'=>'EN101','subject_title'=>'Fictional subject','units'=>3,'is_active'=>true]);
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2026_09_21_000050_add_enrollment_revision.php');
    }
    private function user(string $role,string $id): User
    {
        return User::forceCreate(['institutional_id'=>$id,'name'=>'Fictional '.$id,'email'=>strtolower($id).'@example.test',
            'password'=>'password123','role'=>$role,'account_status'=>'active','email_verified_at'=>now()]);
    }
    private function block(string $day='Wednesday',string $start='14:00',string $end='15:00'): array
    {
        return ['position'=>1,'day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,'room_or_link'=>'Fictional room','delivery_mode'=>'Face-to-face'];
    }
    private function offering(array $blocks=[],array $changes=[]): ClassOffering
    {
        $blocks=$blocks ?: [$this->block()];
        $offering=ClassOffering::create(array_replace(['academic_term_id'=>$this->term->id,'subject_id'=>$this->subject->id,'edp_code'=>'EN-'.(ClassOffering::count()+1),
            'program_code'=>'BSIT','section_code'=>'1A','status'=>'active','schedule_revision'=>1],collect($blocks[0])->except('position')->all(),$changes));
        foreach ($blocks as $index=>$block) $offering->meetings()->create(array_replace($block,['position'=>$index+1]));
        FacultyAssignment::create(['class_offering_id'=>$offering->id,'faculty_user_id'=>$this->faculty->id,'assignment_type'=>'instructor','is_active'=>true]);
        return $offering;
    }
    private function payload(array $ids,array $changes=[]): array
    {
        return array_replace(['student_user_id'=>$this->student->id,'academic_term_id'=>$this->term->id,'enrollment_revision'=>0,
            'program_code'=>'BSIT','program_name'=>'Fictional program','year_level'=>'1','section_code'=>'1A',
            'source_reference'=>'FICTIONAL-REGISTRAR-001','verified'=>'1','class_offering_ids'=>$ids],$changes);
    }
    private function save(array $ids,array $changes=[],?StudyLoad $load=null,bool $merge=false,?callable $review=null): StudyLoad
    {
        return app(AcademicEnrollmentService::class)->save($load ?? new StudyLoad,$this->payload($ids,$changes),$this->admin,$merge,$review);
    }
    private function invalid(callable $operation,string $field): void
    {
        try { $operation(); $this->fail('Expected validation rejection for '.$field); }
        catch (ValidationException $e) { $this->assertArrayHasKey($field,$e->errors()); }
    }
    private function booking(string $start='2026-09-23 14:15',string $end='2026-09-23 14:45',string $status='confirmed'): AppointmentSchedule
    {
        $provider=$this->user('faculty','EN-PROVIDER-'.ConsultationRequest::count());
        $request=ConsultationRequest::create(['request_number'=>'CR-EN-'.(ConsultationRequest::count()+1),'student_id'=>$this->student->id,'academic_term_id'=>$this->term->id,
            'assigned_faculty_id'=>$provider->id,'request_type'=>'general','concern_title'=>'Fictional consultation','concern_description'=>'Fictional private content.',
            'preferred_mode'=>'Either','request_status'=>'schedule_proposed','submitted_at'=>now()]);
        $case=ConsultationCase::create(['case_number'=>'CASE-EN-'.$request->id,'consultation_request_id'=>$request->id,'student_id'=>$this->student->id,
            'assigned_user_id'=>$provider->id,'assigned_role'=>'faculty','case_status'=>'scheduled','priority'=>'Normal','opened_at'=>now()]);
        $appointment=AppointmentSchedule::create(['consultation_case_id'=>$case->id,'student_id'=>$this->student->id,'provider_user_id'=>$provider->id,
            'scheduled_start'=>SchoolTime::utc(SchoolTime::at(substr($start,0,10),substr($start,11))),
            'scheduled_end'=>SchoolTime::utc(SchoolTime::at(substr($end,0,10),substr($end,11))),
            'mode'=>'Online','status'=>$status,'proposed_by'=>$provider->id,'meeting_number'=>1,'revision'=>1]);
        $case->update(['current_appointment_id'=>$appointment->id]);
        return $appointment;
    }

    public function test_create_records_verified_revision_and_private_audit_facts(): void
    {
        $class=$this->offering(); $load=$this->save([$class->id]);
        $this->assertSame(1,(int)$load->enrollment_revision);
        $this->assertSame('officially_enrolled',$load->enrollment_status);
        $this->assertNotNull($load->verified_at);
        $this->assertSame('00123456',$load->student->institutional_id);
        $this->assertSame([$class->id],$load->items->pluck('class_offering_id')->all());
        $facts=AuditLog::where('action','academic.enrollment_verified')->sole()->facts;
        $expectedFacts=['academic_term_id'=>$this->term->id,'item_count'=>1,'dropped_count'=>0,'record_revision'=>1,'source_kind'=>'authorized_manual_entry'];
        ksort($expectedFacts);
        ksort($facts);
        $this->assertSame($expectedFacts,$facts);
        $this->assertStringNotContainsString('FICTIONAL-REGISTRAR',json_encode($facts));
    }
    public function test_manual_replacement_drops_and_restores_original_item_without_history_loss(): void
    {
        $a=$this->offering();$b=$this->offering();$load=$this->save([$a->id,$b->id]);
        $original=$load->items->keyBy('class_offering_id')->map->id->all();
        $load=$this->save([$b->id],['enrollment_revision'=>1],$load);
        $this->assertSame('dropped',$load->items->firstWhere('class_offering_id',$a->id)->enrollment_status);
        $this->assertSame(1,AuditLog::where('action','academic.enrollment_verified')->latest('id')->first()->facts['dropped_count']);
        $load=$this->save([$a->id,$b->id],['enrollment_revision'=>2],$load);
        $this->assertSame($original,$load->items->keyBy('class_offering_id')->map->id->all());
        $this->assertSame(['enrolled','enrolled'],$load->items->pluck('enrollment_status')->all());
    }
    public function test_merge_preserves_omitted_verified_classes(): void
    {
        $a=$this->offering();$b=$this->offering();$load=$this->save([$a->id]);
        $load=$this->save([$b->id],['enrollment_revision'=>1],$load,true);
        $this->assertCount(2,$load->items->where('enrollment_status','enrolled'));
        $this->assertSame(0,AuditLog::where('action','academic.enrollment_verified')->latest('id')->first()->facts['dropped_count']);
        $this->assertSame('ocr_review',AuditLog::where('action','academic.enrollment_verified')->latest('id')->first()->facts['source_kind']);
    }
    public function test_merge_requires_explicit_dropped_restoration_and_reuses_item(): void
    {
        $a=$this->offering();$b=$this->offering();$load=$this->save([$a->id,$b->id]);$item=$load->items->firstWhere('class_offering_id',$a->id)->id;
        $load=$this->save([$b->id],['enrollment_revision'=>1],$load);
        $this->invalid(fn ()=>$this->save([$a->id],['enrollment_revision'=>2],$load,true),'restore_dropped_offering_ids');
        $this->assertSame(2,(int)$load->fresh()->enrollment_revision);
        $load=$this->save([$a->id],['enrollment_revision'=>2,'restore_dropped_offering_ids'=>[$a->id]],$load,true);
        $this->assertSame($item,$load->items->firstWhere('class_offering_id',$a->id)->id);
        $this->assertCount(2,$load->items->where('enrollment_status','enrolled'));
    }
    public function test_restoration_cannot_target_unselected_or_non_dropped_classes(): void
    {
        $a=$this->offering();$b=$this->offering();
        $this->invalid(fn ()=>$this->save([$a->id],['restore_dropped_offering_ids'=>[$b->id]],null,true),'restore_dropped_offering_ids');
        $this->invalid(fn ()=>$this->save([$a->id],['restore_dropped_offering_ids'=>[$a->id]],null,true),'restore_dropped_offering_ids');
        $this->assertDatabaseCount('study_loads',0);
    }
    public function test_unverified_merge_must_review_every_existing_active_row(): void
    {
        $a=$this->offering();$b=$this->offering();$load=$this->save([$a->id]);$load->update(['verified_at'=>null,'enrollment_status'=>'unverified']);
        $this->invalid(fn ()=>$this->save([$b->id],['enrollment_revision'=>1],$load,true),'class_offering_ids');
        $this->assertNull($load->fresh()->verified_at);
        $this->assertSame([$a->id],$load->items()->pluck('class_offering_id')->all());
        $this->assertNotNull($this->save([$a->id,$b->id],['enrollment_revision'=>1],$load,true)->verified_at);
    }
    public function test_explicit_revision_and_concurrent_first_create_guards(): void
    {
        $a=$this->offering();
        $this->invalid(fn ()=>$this->save([$a->id],['enrollment_revision'=>null]),'enrollment_revision');
        $this->invalid(fn ()=>$this->save([$a->id],['enrollment_revision'=>1]),'enrollment_revision');
        $load=$this->save([$a->id]);
        $this->invalid(fn ()=>$this->save([$a->id]),'enrollment_revision');
        $this->invalid(fn ()=>$this->save([$a->id],['enrollment_revision'=>0],$load),'enrollment_revision');
        $this->assertDatabaseCount('study_loads',1);
        $this->assertSame(1,(int)$load->fresh()->enrollment_revision);
    }
    public function test_existing_student_identity_cannot_be_reassigned(): void
    {
        $a=$this->offering();$load=$this->save([$a->id]);$other=$this->user('student','00123457');
        $this->invalid(fn ()=>$this->save([$a->id],['enrollment_revision'=>1,'student_user_id'=>$other->id],$load),'student_user_id');
        $this->assertSame($this->student->id,$load->fresh()->student_user_id);
    }
    public function test_actor_and_student_are_rechecked_from_current_rows(): void
    {
        $a=$this->offering();$this->student->update(['account_status'=>'inactive']);
        $this->invalid(fn ()=>$this->save([$a->id]),'student_user_id');
        $this->student->update(['account_status'=>'active']);$this->admin->update(['account_status'=>'inactive']);
        try { $this->save([$a->id]); $this->fail('Inactive admin must be rejected.'); }
        catch (HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        $this->assertDatabaseCount('study_loads',0);
    }
    public function test_current_term_must_be_unique_active_and_in_philippine_date_range(): void
    {
        $a=$this->offering();$this->term->update(['start_date'=>'2026-09-22']);
        $this->invalid(fn ()=>$this->save([$a->id]),'academic_term_id');
        $this->term->update(['start_date'=>'2026-09-21','end_date'=>'2026-09-21']);
        $this->travelTo(Carbon::parse('2026-09-20 16:00:00','UTC'));
        $this->assertNotNull($this->save([$a->id])->verified_at);
        $other=$this->term->replicate();$other->term_name='Ambiguous current term';$other->save();
        $this->invalid(fn ()=>$this->save([$a->id]),'academic_term_id');
    }
    public function test_invalid_offering_or_subject_rejects_all_rows_atomically(): void
    {
        $a=$this->offering();$b=$this->offering([],['status'=>'inactive']);
        $this->invalid(fn ()=>$this->save([$a->id,$b->id]),'class_offering_ids');
        $b->update(['status'=>'active']);$this->subject->update(['is_active'=>false]);
        $this->invalid(fn ()=>$this->save([$a->id,$b->id]),'class_offering_ids');
        $this->assertDatabaseCount('study_loads',0);$this->assertDatabaseCount('study_load_items',0);
    }
    public function test_exactly_one_active_faculty_instructor_is_required(): void
    {
        $a=$this->offering();$assignment=$a->facultyAssignments()->sole();$assignment->update(['is_active'=>false]);
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $assignment->update(['is_active'=>true]);$other=$this->user('faculty','EN-OTHER');
        $extra=FacultyAssignment::create(['class_offering_id'=>$a->id,'faculty_user_id'=>$other->id,'assignment_type'=>'instructor','is_active'=>true]);
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $extra->update(['is_active'=>false]);$this->faculty->update(['account_status'=>'inactive']);
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $this->faculty->update(['account_status'=>'active','role'=>'dean']);
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $this->assertDatabaseCount('study_loads',0);
    }
    public function test_missing_and_malformed_child_meetings_fail_closed(): void
    {
        $a=$this->offering();$a->meetings()->delete();
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $a->meetings()->create($this->block('Wednesday','16:00','15:00'));
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $a->meetings()->update(['start_time'=>'14:00','end_time'=>'15:00','position'=>2]);
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $this->assertDatabaseCount('study_loads',0);
    }
    public function test_trusted_review_gets_current_relations_and_case_equivalent_edp_candidates_before_writes(): void
    {
        $a=$this->offering([],['edp_code'=>'EDP-001']);
        $duplicate=DB::getDriverName()==='sqlite' ? $this->offering([],['edp_code'=>'edp-001']) : null;
        $unrelated=$this->offering();
        $called=false;
        $load=$this->save([$a->id],[],null,true,function (array $context) use ($a,$duplicate,$unrelated,&$called) {
            $called=true;
            $this->assertNull($context['enrollment']);
            $this->assertSame([$this->student->id],$context['identity_candidates']->pluck('id')->all());
            $this->assertSame([$this->term->id],$context['current_terms']->pluck('id')->all());
            $this->assertSame($duplicate ? [$a->id,$duplicate->id] : [$a->id],$context['offerings']->pluck('id')->all());
            foreach ($context['offerings'] as $candidate) {
                $this->assertTrue($candidate->relationLoaded('subject'));
                $this->assertTrue($candidate->relationLoaded('meetings'));
                $this->assertTrue($candidate->relationLoaded('facultyAssignments'));
                $this->assertTrue($candidate->facultyAssignments->sole()->relationLoaded('faculty'));
            }
            $this->assertDatabaseCount('study_loads',0);
        });
        $this->assertTrue($called);$this->assertSame([$a->id],$load->items->pluck('class_offering_id')->all());
    }
    public function test_locked_review_receives_existing_enrolled_and_dropped_items(): void
    {
        $a=$this->offering();$b=$this->offering();$load=$this->save([$a->id,$b->id]);$load=$this->save([$b->id],['enrollment_revision'=>1],$load);
        $this->save([$b->id],['enrollment_revision'=>2],$load,true,function(array $context) use($load,$a,$b): void {
            $this->assertSame($load->id,$context['enrollment']->id);
            $this->assertTrue($context['enrollment']->relationLoaded('items'));
            $this->assertSame('dropped',$context['enrollment']->items->firstWhere('class_offering_id',$a->id)->enrollment_status);
            $this->assertSame('enrolled',$context['enrollment']->items->firstWhere('class_offering_id',$b->id)->enrollment_status);
        });
    }
    public function test_trusted_review_exception_rolls_back_without_private_data_audit(): void
    {
        $a=$this->offering();
        $this->invalid(fn ()=>$this->save([$a->id],[],null,true,fn () => throw ValidationException::withMessages(['preview'=>'The academic references changed.'])),'preview');
        $this->assertDatabaseCount('study_loads',0);$this->assertDatabaseCount('study_load_items',0);
        $this->assertDatabaseCount('audit_logs',0);
    }
    public function test_import_requires_exact_eight_digit_stored_identity_and_http_mode_cannot_be_forged(): void
    {
        $a=$this->offering();$this->student->update(['institutional_id'=>' 00123456']);
        $this->invalid(fn ()=>$this->save([$a->id],[],null,true,fn () => null),'student_user_id');
        $this->student->update(['institutional_id'=>'00123456']);
        $this->invalid(fn ()=>$this->save([$a->id],['merge_only'=>true]),'merge_only');
        $this->invalid(fn ()=>$this->save([$a->id],['locked_review'=>'anything']),'locked_review');
        $this->invalid(fn ()=>$this->save([$a->id],['source_kind'=>'ocr_review']),'source_kind');
        $this->invalid(fn ()=>$this->save([$a->id],['restore_dropped_offering_ids'=>[$a->id]]),'restore_dropped_offering_ids');
    }
    public function test_audit_failure_rolls_back_enrollment_and_items(): void
    {
        $a=$this->offering();$audit=Mockery::mock(AuditService::class);$audit->shouldReceive('log')->once()->andThrow(new RuntimeException('Fictional audit outage'));
        $this->app->instance(AuditService::class,$audit);
        $new=new StudyLoad;
        try { $this->save([$a->id],[],$new); $this->fail('Expected audit failure.'); } catch (RuntimeException $e) { $this->assertSame('Fictional audit outage',$e->getMessage()); }
        $this->assertFalse($new->exists);
        $this->assertDatabaseCount('study_loads',0);$this->assertDatabaseCount('study_load_items',0);
        $this->assertDatabaseMissing('student_profiles',['user_id'=>$this->student->id]);
    }
    public function test_failed_update_keeps_revision_source_and_every_item_state(): void
    {
        $a=$this->offering();$b=$this->offering();$load=$this->save([$a->id]);$before=$load->getAttributes();$items=$load->items->map->getAttributes()->all();
        $profile = (array) DB::table('student_profiles')->where('user_id', $this->student->id)->sole();
        $audit=Mockery::mock(AuditService::class);$audit->shouldReceive('log')->once()->andThrow(new RuntimeException('Fictional update audit outage'));
        $this->app->instance(AuditService::class,$audit);
        try { $this->save([$b->id],['enrollment_revision'=>1,'source_reference'=>'FICTIONAL-OTHER','program_code'=>'BSCS','year_level'=>'2'],$load);$this->fail('Expected rollback.'); }
        catch (RuntimeException $e) { $this->assertSame('Fictional update audit outage',$e->getMessage()); }
        $this->assertSame($before,$load->fresh()->getAttributes());$this->assertSame($items,$load->items()->get()->map->getAttributes()->all());
        $this->assertSame($profile, (array) DB::table('student_profiles')->where('user_id', $this->student->id)->sole());
        $this->assertSame(1,AuditLog::where('action','academic.enrollment_verified')->count());
    }
    public function test_verified_enrollment_creates_only_the_students_academic_profile(): void
    {
        $class = $this->offering();
        $this->student->update(['contact_number' => '09170000000', 'display_name' => 'Chosen display name']);
        $identity = $this->student->fresh()->getAttributes();
        $load = $this->save([$class->id], ['section_code' => null, 'student_status' => 'graduated',
            'role' => 'admin', 'contact_number' => 'untrusted']);

        $profile = DB::table('student_profiles')->sole();
        $this->assertSame($this->student->id, $profile->user_id);
        foreach (['program_code', 'program_name', 'year_level', 'section_code'] as $field) {
            $this->assertSame($load->{$field}, $profile->{$field}, $field);
        }
        $this->assertSame('enrolled', $profile->student_status);
        $this->assertSame($identity, $this->student->fresh()->getAttributes());
        $this->assertDatabaseCount('staff_profiles', 0);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_reviewed_merge_updates_academic_snapshot_and_preserves_existing_standing_and_creation(): void
    {
        $created = '2025-01-01 00:00:00';
        $profileId = DB::table('student_profiles')->insertGetId(['user_id' => $this->student->id,
            'program_code' => 'OLD', 'program_name' => 'Prior program', 'year_level' => 'Old year',
            'section_code' => 'Old section', 'student_status' => 'withdrawn',
            'created_at' => $created, 'updated_at' => $created]);
        $identity = $this->student->fresh()->getAttributes();
        $class = $this->offering();
        $load = $this->save([$class->id], ['program_code' => 'BSCS', 'program_name' => 'Verified program',
            'year_level' => '4', 'section_code' => null], null, true, fn () => null);

        $profile = DB::table('student_profiles')->where('user_id', $this->student->id)->sole();
        $this->assertSame($profileId, $profile->id);
        $this->assertSame($created, $profile->created_at);
        $this->assertSame('withdrawn', $profile->student_status);
        foreach (['program_code', 'program_name', 'year_level', 'section_code'] as $field) {
            $this->assertSame($load->{$field}, $profile->{$field}, $field);
        }
        $this->assertSame($identity, $this->student->fresh()->getAttributes());
        $this->assertSame('ocr_review', AuditLog::sole()->facts['source_kind']);
    }

    public function test_unchanged_snapshot_keeps_its_timestamp_and_repeated_verification_does_not_duplicate_profile(): void
    {
        $class = $this->offering();
        $load = $this->save([$class->id]);
        $profile = (array) DB::table('student_profiles')->sole();
        $this->travel(5)->minutes();
        $this->save([$class->id], ['enrollment_revision' => 1, 'source_reference' => 'Verified second source'], $load);

        $this->assertSame($profile, (array) DB::table('student_profiles')->sole());
        $this->assertSame(2, $load->fresh()->enrollment_revision);
    }

    public function test_expired_term_cannot_change_snapshot_and_next_current_term_can_refresh_it(): void
    {
        $oldClass = $this->offering();
        $oldLoad = $this->save([$oldClass->id]);
        $profile = (array) DB::table('student_profiles')->sole();
        $this->travelTo(Carbon::parse('2027-01-05 00:00:00', 'UTC'));
        $this->invalid(fn () => $this->save([$oldClass->id], ['enrollment_revision' => 1, 'year_level' => '2'], $oldLoad), 'academic_term_id');
        $this->assertSame($profile, (array) DB::table('student_profiles')->sole());

        $this->term->update(['is_active' => false]);
        $this->term = AcademicTerm::create(['term_name' => 'Next fictional term', 'academic_year' => '2026-2027',
            'semester' => 'Second Semester', 'start_date' => '2027-01-01', 'end_date' => '2027-05-31', 'is_active' => true]);
        $newClass = $this->offering();
        $this->save([$newClass->id], ['year_level' => '2', 'section_code' => '2B']);
        $next = DB::table('student_profiles')->sole();

        $this->assertSame($profile['id'], $next->id);
        $this->assertSame($profile['created_at'], $next->created_at);
        $this->assertSame('2', $next->year_level);
        $this->assertSame('2B', $next->section_code);
        $this->assertSame('1', $oldLoad->fresh()->year_level);
        $this->assertDatabaseCount('study_loads', 2);
    }

    public function test_rejected_review_or_revoked_account_never_creates_an_academic_profile(): void
    {
        $class = $this->offering();
        $this->invalid(fn () => $this->save([$class->id], [], null, true,
            fn () => throw ValidationException::withMessages(['preview' => 'References changed.'])), 'preview');
        $this->assertDatabaseCount('student_profiles', 0);
        $this->student->update(['account_status' => 'inactive']);
        $this->invalid(fn () => $this->save([$class->id]), 'student_user_id');
        $this->assertDatabaseCount('student_profiles', 0);
        $this->student->update(['account_status' => 'active']);
        $this->admin->update(['account_status' => 'inactive']);
        try { $this->save([$class->id]); $this->fail('Revoked administrator must be refused.'); }
        catch (HttpException $exception) { $this->assertSame(403, $exception->getStatusCode()); }
        $this->assertDatabaseCount('student_profiles', 0);
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('study_load_items', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_profile_insert_failure_rolls_back_verified_enrollment_and_items(): void
    {
        if (DB::getDriverName() !== 'sqlite') $this->markTestSkipped('Fault injection uses an isolated SQLite temporary trigger.');
        $class = $this->offering();
        DB::statement("CREATE TEMP TRIGGER reject_academic_profile BEFORE INSERT ON student_profiles BEGIN SELECT RAISE(ABORT, 'Fictional profile write failure'); END");
        try { $this->save([$class->id]); $this->fail('Expected profile write failure.'); }
        catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('Fictional profile write failure', $exception->getMessage());
        } finally {
            DB::statement('DROP TRIGGER reject_academic_profile');
        }
        $this->assertDatabaseCount('student_profiles', 0);
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('study_load_items', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }
    public function test_restoring_dropped_class_is_a_new_booking_conflict_check(): void
    {
        $a=$this->offering();$b=$this->offering([$this->block('Monday','09:00','10:00')]);$load=$this->save([$a->id,$b->id]);
        $load=$this->save([$b->id],['enrollment_revision'=>1],$load);$booking=$this->booking();
        $this->invalid(fn ()=>$this->save([$a->id],['enrollment_revision'=>2,'restore_dropped_offering_ids'=>[$a->id]],$load,true),'class_offering_ids');
        $this->assertSame('dropped',$load->items()->where('class_offering_id',$a->id)->sole()->enrollment_status);
        $this->assertSame(2,$load->fresh()->enrollment_revision);$this->assertSame('confirmed',$booking->fresh()->status);
    }
    public function test_another_term_offering_and_wrong_assignment_type_cannot_be_verified(): void
    {
        $a=$this->offering();$other=$this->term->replicate();$other->term_name='Old fictional term';$other->is_active=false;$other->save();
        $a->update(['academic_term_id'=>$other->id]);$this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $a->update(['academic_term_id'=>$this->term->id]);$a->facultyAssignments()->update(['assignment_type'=>'adviser']);
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');$this->assertDatabaseCount('study_loads',0);
    }
    public function test_overlapping_child_blocks_cannot_be_promoted_to_verified(): void
    {
        $a=$this->offering([$this->block(),$this->block('Wednesday','14:30','15:30')]);
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');$this->assertDatabaseCount('study_loads',0);
    }
    public function test_new_class_second_block_conflict_preserves_existing_consultation(): void
    {
        $a=$this->offering([$this->block('Monday','09:00','10:00'),$this->block()]);$booking=$this->booking(status:'pending_student_confirmation');$before=$booking->fresh()->getAttributes();
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $this->assertDatabaseCount('study_loads',0);$this->assertSame($before,$booking->fresh()->getAttributes());
    }
    public function test_class_after_philippine_midnight_conflicts_with_spanning_booking(): void
    {
        $a=$this->offering([$this->block('Wednesday','00:00','01:00')]);$booking=$this->booking('2026-09-22 23:45','2026-09-23 00:15');
        $this->invalid(fn ()=>$this->save([$a->id]),'class_offering_ids');
        $this->assertSame('confirmed',$booking->fresh()->status);
    }
    public function test_unchanged_existing_enrolled_class_does_not_gain_new_booking_conflict(): void
    {
        $a=$this->offering();$load=$this->save([$a->id]);$booking=$this->booking();
        $load=$this->save([$a->id],['enrollment_revision'=>1,'source_reference'=>'FICTIONAL-UPDATED'],$load);
        $this->assertSame(2,(int)$load->enrollment_revision);$this->assertSame('confirmed',$booking->fresh()->status);
    }
    public function test_terminal_past_and_out_of_term_bookings_do_not_block_new_class(): void
    {
        $a=$this->offering();$this->booking(status:'cancelled');$this->booking('2026-09-16 14:15','2026-09-16 14:45');$this->booking('2027-01-06 14:15','2027-01-06 14:45');
        $this->assertNotNull($this->save([$a->id])->verified_at);
    }
    public function test_adjacent_consultation_and_class_are_not_overlapping(): void
    {
        $a=$this->offering();$this->booking('2026-09-23 15:00','2026-09-23 15:30');
        $this->assertNotNull($this->save([$a->id])->verified_at);
    }
    public function test_merge_cannot_exceed_forty_active_classes(): void
    {
        $classes=collect(range(1,41))->map(fn ()=>$this->offering());$load=$this->save($classes->take(40)->pluck('id')->all());
        $this->invalid(fn ()=>$this->save([$classes->last()->id],['enrollment_revision'=>1],$load,true),'class_offering_ids');
        $this->assertSame(40,$load->items()->where('enrollment_status','enrolled')->count());
    }
    public function test_migration_preserves_existing_columns_and_refuses_loss_of_updated_revision(): void
    {
        if(DB::getDriverName()!=='sqlite') $this->markTestSkipped('Native DDL commits are verified by the standalone guarded migration probe.');
        $a=$this->offering();$load=$this->save([$a->id]);$before=$load->fresh()->getAttributes();unset($before['enrollment_revision']);
        $this->migration()->down();$this->assertFalse(Schema::hasColumn('study_loads','enrollment_revision'));
        $this->assertSame($before,$load->fresh()->getAttributes());
        $this->migration()->up();$this->assertSame(1,(int)$load->fresh()->enrollment_revision);
        $after=$load->fresh()->getAttributes();unset($after['enrollment_revision']);$this->assertSame($before,$after);
        $load->update(['enrollment_revision'=>2]);
        try { $this->migration()->down();$this->fail('Updated revisions must not disappear.'); }
        catch (RuntimeException $e) { $this->assertStringContainsString('cannot be rolled back',$e->getMessage()); }
        $this->assertSame(2,(int)$load->fresh()->enrollment_revision);
    }
}
