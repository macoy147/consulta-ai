<?php
namespace Tests\Feature;

use App\Models\{AppointmentSchedule, AuditLog, ConsultationRequest, User};
use App\Services\CaseLifecycleService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditWorkflowTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void { parent::setUp(); $this->seed(ConsultaDemoSeeder::class); }

    public function test_routed_request_records_actor_and_owner_without_copying_the_concern(): void
    {
        $student = User::where('email','student@consulta.ai')->firstOrFail();
        $source = ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
        $this->actingAs($student)->post(route('student.requests.store'), [
            'study_load_item_id'=>$source->study_load_item_id,'concern_title'=>'Private audit title fixture',
            'concern_description'=>'Private audit description fixture about sample academic requirements.',
            'preferred_mode'=>'Either','privacy_acknowledgment'=>1,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $record = ConsultationRequest::latest('id')->firstOrFail();
        $audit = AuditLog::where('action','request.created')->sole();
        $this->assertSame($student->id,$audit->actor_user_id);
        $this->assertSame($record->id,$audit->subject_id);
        $this->assertSame($record->assigned_faculty_id,$audit->facts['assigned_user_id']);
        $this->assertStringNotContainsString('Private audit', $audit->toJson());
    }

    public function test_confirmation_logs_the_actor_and_case_event_in_the_same_transaction(): void
    {
        [$appointment,$student] = $this->appointment();
        app(CaseLifecycleService::class)->confirm($appointment,$student, $appointment->fresh()->revision);
        $audit = AuditLog::where('action','case.appointment_confirmed')->sole();
        $this->assertSame($student->id,$audit->actor_user_id);
        $this->assertSame($appointment->consultation_case_id,$audit->subject_id);
        $this->assertSame('appointment_confirmed',$audit->facts['case_status']);
        $this->assertDatabaseHas('case_events',['id'=>$audit->facts['case_event_id'],'event_type'=>'appointment_confirmed']);
    }

    public function test_audit_write_failure_rolls_back_appointment_event_and_notification_together(): void
    {
        [$appointment,$student] = $this->appointment();
        DB::unprepared("CREATE TRIGGER fail_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'audit fixture failure'); END");
        try {
            app(CaseLifecycleService::class)->confirm($appointment,$student, $appointment->fresh()->revision);
            $this->fail('The audit fixture must reject insertion.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('audit fixture failure',$error->getMessage());
        }
        $this->assertSame('pending_student_confirmation',$appointment->fresh()->status);
        $this->assertSame('schedule_proposed',$appointment->consultationCase->request->fresh()->request_status);
        $this->assertDatabaseCount('case_events',0);
        $this->assertDatabaseCount('system_notifications',0);
        $this->assertDatabaseCount('audit_logs',0);
    }

    private function appointment(): array
    {
        $request = ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
        $request->update(['request_status'=>'schedule_proposed']);
        $this->approveIntakeFixture($request);
        $case = $request->consultationCase;
        $case->update(['case_status'=>'scheduled']);
        $appointment = AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>1,'student_id'=>$request->student_id,
            'provider_user_id'=>$request->assigned_faculty_id,'proposed_by'=>$request->assigned_faculty_id,
            'scheduled_start'=>now()->addHours(2),'scheduled_end'=>now()->addHours(3),
            'mode'=>'Online','status'=>'pending_student_confirmation']);
        $case->update(['current_appointment_id'=>$appointment->id]);
        return [$appointment,$request->student];
    }
}
