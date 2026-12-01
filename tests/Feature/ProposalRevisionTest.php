<?php
namespace Tests\Feature;

use App\Models\{AppointmentSchedule, AuditLog, CaseEvent, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAvailability, User};
use App\Services\{CaseLifecycleService, SmartSchedulingService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProposalRevisionTest extends TestCase
{
    use RefreshDatabase;
    private User $student;
    private User $faculty;
    private ConsultationRequest $record;
    private ConsultationCase $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-18 00:00:00','UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->student=User::where('email','student@consulta.ai')->firstOrFail();
        $this->faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
        $this->record=ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($this->record);
        $this->record->update(['request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>$this->faculty->id]);
        $this->case=$this->record->consultationCase;
        $this->case->update(['case_status'=>'in_progress']);
        $this->case->referrals()->update(['status'=>'resolved','resolved_at'=>now()]);
        FacultyAvailability::where('staff_user_id',$this->faculty->id)->update(['is_active'=>false]);
        ClassOffering::query()->update(['status'=>'inactive']);
        FacultyAvailability::create(['staff_user_id'=>$this->faculty->id,'availability_type'=>'specific_date',
            'available_date'=>SchoolTime::today()->addDay()->toDateString(),'start_time'=>'14:00:00','end_time'=>'17:00:00',
            'slot_duration_minutes'=>30,'mode'=>'Online','location_or_link'=>'Sample room','is_active'=>true]);
    }

    private function propose(?int $revision=null): AppointmentSchedule
    {
        $record=$this->record->fresh();
        $key=app(SmartSchedulingService::class)->recommendSlots($record)->first()->key;
        return app(SmartSchedulingService::class)->propose($record,$key,$this->faculty,null,$revision ?? ($record->appointmentSchedule?->revision ?? 0),$record->consultationCase?->current_appointment_id ?? 0);
    }
    private function reschedule(AppointmentSchedule $appointment): void
    {
        app(CaseLifecycleService::class)->requestReschedule($appointment,$this->student,$this->rescheduleData(),$appointment->fresh()->revision);
    }
    private function rescheduleData(): array
    {
        return ['requested_date'=>SchoolTime::today()->addDay()->toDateString(),'requested_time'=>'15:00','reason'=>'A different time is required.'];
    }
    private function checksum(): string
    {
        $rows=[];
        foreach(['appointments','consultation_requests','consultation_cases','case_events','system_notifications','audit_logs'] as $table) $rows[$table]=DB::table($table)->orderBy('id')->get()->toArray();
        return hash('sha256',serialize($rows));
    }
    private function assertStale($response, string $before, string $field='appointment_revision'): void
    {
        $response->assertRedirect()->assertSessionHasErrors([$field=>'This appointment has changed. Refresh the page and try again.']);
        $this->assertSame($before,$this->checksum(),'Stale response changed records, history, notifications or audit.');
    }

    public function test_existing_appointments_receive_initial_revision_without_schedule_changes(): void
    {
        $appointment=$this->propose();
        $this->assertSame($appointment->id,$this->case->fresh()->current_appointment_id);
        $before=DB::table('appointments')->get()->map(fn($row)=>collect((array)$row)->except('revision')->all())->all();
        Schema::table('appointments',fn($table)=>$table->dropColumn('revision'));
        (require database_path('migrations/2026_09_18_120000_add_appointment_revision.php'))->up();
        foreach(DB::table('appointments')->get() as $row) $this->assertSame(1,$row->revision);
        $this->assertSame($before,DB::table('appointments')->get()->map(fn($row)=>collect((array)$row)->except('revision')->all())->all());
    }

    public function test_old_student_page_cannot_confirm_reschedule_or_cancel_a_replacement(): void
    {
        $old=$this->propose();
        $this->reschedule($old);
        $replacement=$this->propose();
        $this->assertSame(3,$replacement->revision);
        $this->assertNotEquals($old->scheduled_start,$replacement->scheduled_start);
        $before=$this->checksum();
        $this->actingAs($this->student);
        $this->assertStale($this->post(route('student.appointments.confirm',$old),['appointment_revision'=>$old->revision]),$before);
        $this->assertStale($this->post(route('student.appointments.reschedule',$old),$this->rescheduleData()+['appointment_revision'=>$old->revision]),$before);
        $this->assertStale($this->post(route('student.appointments.cancel',$old),['reason'=>'Cancel the original time.','appointment_revision'=>$old->revision]),$before);
        $this->post(route('student.appointments.confirm',$replacement),['appointment_revision'=>$replacement->revision])->assertSessionHasNoErrors();
        $this->assertSame('confirmed',$replacement->fresh()->status);
        $this->assertSame(4,$replacement->fresh()->revision);
    }

    public function test_reproposing_the_original_time_requires_a_new_student_response(): void
    {
        $old=$this->propose();
        $this->reschedule($old);
        app(CaseLifecycleService::class)->rejectReschedule($old,$this->faculty,'The original time remains available.',$old->fresh()->revision);
        $current=$old->fresh();
        $this->assertSame(3,$current->revision);
        $this->assertEquals($old->scheduled_start,$current->scheduled_start);
        $before=$this->checksum();
        $this->actingAs($this->student);
        $this->assertStale($this->post(route('student.appointments.confirm',$old),['appointment_revision'=>1]),$before);
        $this->post(route('student.appointments.confirm',$current),['appointment_revision'=>3])->assertSessionHasNoErrors();
        $this->assertSame(4,$current->fresh()->revision);
    }

    public function test_faculty_response_to_an_earlier_reschedule_cycle_cannot_replace_or_decline_a_new_one(): void
    {
        $appointment=$this->propose();
        $this->reschedule($appointment);
        $old=$appointment->fresh(); // Faculty tab showing the first reschedule request.
        $key=app(SmartSchedulingService::class)->recommendSlots($this->record->fresh())->first()->key;
        app(CaseLifecycleService::class)->rejectReschedule($old,$this->faculty,'Keep the original time for now.',$old->revision);
        $this->reschedule($appointment);
        $this->assertSame(4,$appointment->fresh()->revision);
        $before=$this->checksum();
        $this->actingAs($this->faculty);
        $this->assertStale($this->post(route('faculty.requests.propose',$this->record),['candidate_key'=>$key,'current_appointment_id'=>$old->id,'appointment_revision'=>$old->revision]),$before,'current_appointment_id');
        $this->assertStale($this->post(route('faculty.appointments.reject-reschedule',$old),['reason'=>'Decline the older request.','appointment_revision'=>$old->revision]),$before);
        $this->post(route('faculty.requests.propose',$this->record),['candidate_key'=>$key,'current_appointment_id'=>$appointment->id,'appointment_revision'=>4])->assertSessionHasNoErrors();
        $this->assertSame(5,$appointment->fresh()->revision);
    }

    public function test_stale_case_page_cannot_cancel_a_new_or_changed_appointment(): void
    {
        $appointment=$this->propose();
        $payload=['case_status'=>'closed','resolution_summary'=>'The consultation request was withdrawn.'];
        $before=$this->checksum();
        $this->actingAs($this->faculty);
        $this->assertStale($this->patch(route('workflow.cases.update',$this->case),$payload+['current_appointment_id'=>0,'appointment_revision'=>0]),$before,'current_appointment_id');
        app(CaseLifecycleService::class)->confirm($appointment,$this->student,1);
        $before=$this->checksum();
        $this->assertStale($this->patch(route('workflow.cases.update',$this->case),$payload+['current_appointment_id'=>$appointment->id,'appointment_revision'=>1]),$before,'current_appointment_id');
        $this->patch(route('workflow.cases.update',$this->case),$payload+['current_appointment_id'=>$appointment->id,'appointment_revision'=>2])->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$appointment->fresh()->status);
        $this->assertSame(3,$appointment->fresh()->revision);
    }

    public function test_repeated_response_has_no_duplicate_history_delivery_or_audit(): void
    {
        $appointment=$this->propose();
        $payload=['appointment_revision'=>1];
        $this->actingAs($this->student)->post(route('student.appointments.confirm',$appointment),$payload)->assertSessionHasNoErrors();
        $before=$this->checksum();
        $this->assertStale($this->post(route('student.appointments.confirm',$appointment),$payload),$before);
        $event=CaseEvent::where('event_type','appointment_confirmed')->sole();
        $this->assertSame(1,$event->metadata['before']['appointment_revision']);
        $this->assertSame(2,$event->metadata['after']['appointment_revision']);
        $this->assertSame(1,AuditLog::where('action','case.appointment_confirmed')->count());
    }

    public function test_missing_or_invalid_revisions_never_bypass_validation(): void
    {
        $appointment=$this->propose();
        $before=$this->checksum();
        $this->actingAs($this->student);
        foreach([[],['appointment_revision'=>null],['appointment_revision'=>0],['appointment_revision'=>-1],['appointment_revision'=>'1.5'],['appointment_revision'=>[1]]] as $revision) {
            $this->assertStale($this->post(route('student.appointments.confirm',$appointment),$revision),$before);
        }
        $this->assertStale($this->post(route('student.appointments.reschedule',$appointment),$this->rescheduleData()),$before);
        $this->assertStale($this->post(route('student.appointments.cancel',$appointment),['reason'=>'Cancel the appointment.']),$before);
        $this->actingAs($this->faculty);
        $this->assertStale($this->post(route('faculty.appointments.reject-reschedule',$appointment),['reason'=>'Keep the original time.']),$before);
        $this->assertStale($this->post(route('workflow.appointments.attendance',$appointment),['outcome'=>'completed','reason'=>'The student attended.']),$before);
        $this->assertStale($this->patch(route('workflow.cases.update',$this->case),['current_appointment_id'=>$appointment->id,'case_status'=>'closed','resolution_summary'=>'The student withdrew.']),$before);
    }

    public function test_initial_proposal_requires_explicit_zero_and_forms_carry_current_revision(): void
    {
        $candidate=app(SmartSchedulingService::class)->recommendSlots($this->record->fresh())->first();
        $this->actingAs($this->faculty)->get(route('faculty.requests.show',$this->record))->assertOk()
            ->assertSee('name="appointment_revision" value="0"',false)->assertSee('name="current_appointment_id" value="0"',false);
        $before=$this->checksum();
        $this->assertStale($this->post(route('faculty.requests.propose',$this->record),['candidate_key'=>$candidate->key,'current_appointment_id'=>0]),$before);
        $this->post(route('faculty.requests.propose',$this->record),['candidate_key'=>$candidate->key,'current_appointment_id'=>'0','appointment_revision'=>'0'])->assertSessionHasNoErrors();
        $this->actingAs($this->student)->get(route('student.appointments.index'))->assertOk()->assertSee('name="appointment_revision" value="1"',false);
        $appointment=$this->record->fresh()->appointmentSchedule;
        $this->reschedule($appointment);
        $this->actingAs($this->faculty)->get(route('faculty.requests.show',$this->record))->assertOk()
            ->assertSee('name="appointment_revision" value="2"',false)->assertSee('name="current_appointment_id" value="'.$appointment->id.'"',false);
        $this->get(route('faculty.cases.show',$this->case))->assertOk()
            ->assertSee('name="appointment_revision" value="2"',false)->assertSee('name="current_appointment_id" value="'.$appointment->id.'"',false);
    }

    public function test_attendance_requires_current_revision_and_increments_it(): void
    {
        $appointment=$this->propose();
        app(CaseLifecycleService::class)->confirm($appointment,$this->student,1);
        $this->travelTo($appointment->scheduled_end->copy()->addMinute());
        $before=$this->checksum();
        $this->actingAs($this->faculty);
        $data=['outcome'=>'completed','reason'=>'The student attended the meeting.'];
        $this->assertStale($this->post(route('workflow.appointments.attendance',$appointment),$data+['appointment_revision'=>1]),$before);
        $this->get(route('faculty.cases.show',$this->case))->assertOk()->assertSee('name="appointment_revision" value="2"',false);
        $this->post(route('workflow.appointments.attendance',$appointment),$data+['appointment_revision'=>2])->assertSessionHasNoErrors();
        $this->assertSame(3,$appointment->fresh()->revision);
        $this->assertSame('completed',$appointment->fresh()->status);
    }

    public function test_revision_and_all_related_changes_roll_back_when_audit_write_fails(): void
    {
        $appointment=$this->propose();
        $before=$this->checksum();
        DB::unprepared("CREATE TRIGGER proposal_revision_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'revision audit test failure'); END");
        $this->actingAs($this->student)->post(route('student.appointments.confirm',$appointment),['appointment_revision'=>1])->assertStatus(500);
        $this->assertSame($before,$this->checksum());
        $this->assertSame(1,$appointment->fresh()->revision);
    }

    public function test_service_compares_against_locked_revision_not_the_stale_bound_model(): void
    {
        $old=$this->propose();
        $this->reschedule($old);
        $this->propose();
        $before=$this->checksum();
        try {
            app(CaseLifecycleService::class)->confirm($old,$this->student,$old->revision);
            $this->fail('The stale bound model confirmed a replacement.');
        } catch (\Illuminate\Validation\ValidationException $error) {
            $this->assertArrayHasKey('appointment_revision',$error->errors());
        }
        $this->assertSame($before,$this->checksum());
    }

    public function test_failed_replacement_keeps_original_schedule_revision_and_reschedule_request(): void
    {
        $appointment=$this->propose();
        $this->reschedule($appointment);
        $candidate=app(SmartSchedulingService::class)->recommendSlots($this->record->fresh())->first();
        $before=$this->checksum();
        DB::unprepared("CREATE TRIGGER proposal_revision_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'revision audit test failure'); END");
        $this->actingAs($this->faculty)->post(route('faculty.requests.propose',$this->record),['candidate_key'=>$candidate->key,'current_appointment_id'=>$appointment->id,'appointment_revision'=>2])->assertStatus(500);
        $this->assertSame($before,$this->checksum());
        $this->assertSame(2,$appointment->fresh()->revision);
        $this->assertSame('reschedule_requested',$appointment->fresh()->status);
    }
}
