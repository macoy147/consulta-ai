<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, ClassOffering, ConsultationRequest, FacultyAvailability, SystemNotification, User};
use App\Services\{CaseLifecycleService, NotificationService, SchedulingPolicyService, SmartSchedulingService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SchedulingPolicyConsumersTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $faculty;
    private User $student;
    private ConsultationRequest $requestRecord;
    private SchedulingPolicyService $policies;
    private SmartSchedulingService $scheduler;

    protected function setUp(): void
    {
        parent::setUp();$this->travelTo(Carbon::parse('2026-09-21 00:00:00','UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        ClassOffering::query()->update(['status'=>'inactive']);FacultyAvailability::query()->update(['is_active'=>false]);
        $this->requestRecord=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
        $this->approveIntakeFixture($this->requestRecord);
        $this->requestRecord->update(['request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>$this->requestRecord->assigned_faculty_id]);
        $this->faculty=$this->requestRecord->faculty;$this->student=$this->requestRecord->student;
        $this->admin=User::where('role','admin')->sole();
        $this->policies=app(SchedulingPolicyService::class);$this->scheduler=app(SmartSchedulingService::class);
    }

    private function change(array $values): void
    {
        $policy=$this->policies->current();
        $this->policies->save($this->admin,array_replace($policy->only(['availability_preview_days','appointment_suggestion_days',
            'default_slot_duration_minutes','appointment_reminder_hours','revision'])+['allowed_weekdays'=>$this->policies->allowedDays($policy)],$values));
    }

    private function window(int $offset): void
    {
        FacultyAvailability::create(['staff_user_id'=>$this->faculty->id,'availability_type'=>'specific_date',
            'available_date'=>SchoolTime::today()->addDays($offset)->toDateString(),'start_time'=>'13:00','end_time'=>'13:30',
            'slot_duration_minutes'=>30,'mode'=>'Face-to-face','location_or_link'=>'Fictional policy room','is_active'=>true]);
    }

    private function slots(): \Illuminate\Support\Collection { return $this->scheduler->recommendSlots($this->requestRecord->fresh(),250); }
    private function academicSnapshot(): array
    {
        $out=[];foreach(['availability_slots','class_offerings','class_offering_meetings','appointments','consultation_requests','consultation_cases','case_events','system_notifications'] as $table){
            $out[$table]=DB::table($table)->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();
        }return $out;
    }

    public function test_current_defaults_preserve_distinct_inclusive_twenty_one_and_twenty_eight_day_horizons(): void
    {
        foreach([0,21,22,28,29] as $offset)$this->window($offset);
        $preview=$this->scheduler->previewFacultySlots($this->faculty->id,250)->map(fn($row)=>$row->slot_date->toDateString())->all();
        $recommend=$this->slots()->map(fn($row)=>$row->start->toDateString())->all();
        $this->assertEqualsCanonicalizing(['2026-09-21','2026-10-12'],$preview);
        $this->assertEqualsCanonicalizing(['2026-09-21','2026-10-12','2026-10-13','2026-10-19'],$recommend);
    }

    public function test_changed_horizons_and_weekdays_change_candidates_without_mutating_any_academic_record(): void
    {
        foreach([1,2,3] as $offset)$this->window($offset);
        $before=$this->academicSnapshot();
        $this->change(['availability_preview_days'=>1,'appointment_suggestion_days'=>2,'allowed_weekdays'=>['Tuesday','Wednesday']]);
        $this->assertCount(1,$this->scheduler->previewFacultySlots($this->faculty->id,250));
        $this->assertCount(2,$this->slots());$this->assertSame($before,$this->academicSnapshot());
        $this->change(['allowed_weekdays'=>['Wednesday']]);$this->assertCount(0,$this->scheduler->previewFacultySlots($this->faculty->id,250));
        $this->assertSame('Wednesday',$this->slots()->sole()->start->format('l'));$this->assertSame($before,$this->academicSnapshot());
    }

    #[DataProvider('candidateRestrictions')]
    public function test_displayed_candidate_is_rechecked_against_current_policy_before_proposal(array $restriction): void
    {
        $this->window(8);$candidate=$this->slots()->sole();$this->change($restriction);$before=$this->academicSnapshot();
        try{$this->scheduler->propose($this->requestRecord->fresh(),$candidate->key,$this->faculty,null,0,0);$this->fail('Old candidate accepted.');}
        catch(HttpException $error){$this->assertSame(422,$error->getStatusCode());}
        $this->assertSame($before,$this->academicSnapshot());
    }

    public static function candidateRestrictions(): array { return [[['appointment_suggestion_days'=>2]],[['allowed_weekdays'=>['Monday']]]]; }

    public function test_unrelated_reminder_or_new_duration_changes_do_not_invalidate_a_still_valid_candidate(): void
    {
        $this->window(1);$candidate=$this->slots()->sole();$this->change(['appointment_reminder_hours'=>1,'default_slot_duration_minutes'=>120]);
        $appointment=$this->scheduler->propose($this->requestRecord->fresh(),$candidate->key,$this->faculty,null,0,0);
        $this->assertSame('pending_student_confirmation',$appointment->status);
        $this->assertEquals(30,$appointment->scheduled_start->diffInMinutes($appointment->scheduled_end));
    }

    public function test_an_existing_proposal_can_be_confirmed_after_its_day_or_horizon_is_disabled(): void
    {
        $this->window(8);$candidate=$this->slots()->sole();
        $appointment=$this->scheduler->propose($this->requestRecord->fresh(),$candidate->key,$this->faculty,null,0,0)->fresh();
        $start=$appointment->scheduled_start->toISOString();$this->change(['appointment_suggestion_days'=>1,'allowed_weekdays'=>['Monday']]);
        app(CaseLifecycleService::class)->confirm($appointment,$this->student,$appointment->revision);
        $this->assertSame('confirmed',$appointment->fresh()->status);$this->assertSame($start,$appointment->fresh()->scheduled_start->toISOString());
    }

    public function test_follow_up_generation_and_save_use_current_policy(): void
    {
        $case=$this->requestRecord->consultationCase;
        $head=AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>1,'student_id'=>$this->student->id,
            'provider_user_id'=>$this->faculty->id,'proposed_by'=>$this->faculty->id,'scheduled_start'=>now()->subDays(2),
            'scheduled_end'=>now()->subDays(2)->addMinutes(30),'mode'=>'Face-to-face','status'=>'completed','completed_at'=>now()->subDay()])->fresh();
        $case->update(['current_appointment_id'=>$head->id,'case_status'=>'in_progress']);$this->requestRecord->update(['request_status'=>'completed']);
        $this->window(8);$candidate=$this->scheduler->recommendFollowUpSlots($this->requestRecord->fresh(),250)->sole();
        $this->change(['appointment_suggestion_days'=>2]);$before=$this->academicSnapshot();
        $this->assertCount(0,$this->scheduler->recommendFollowUpSlots($this->requestRecord->fresh(),250));
        try{$this->scheduler->proposeFollowUp($case->fresh(),$candidate->key,$this->faculty,'Review the next lesson.',$head->revision,$head->id);$this->fail('Stale follow-up accepted.');}
        catch(HttpException $error){$this->assertSame(422,$error->getStatusCode());}
        $this->assertSame($before,$this->academicSnapshot());
    }

    private function appointment(int $hours): AppointmentSchedule
    {
        $case=$this->requestRecord->consultationCase;
        $appointment=AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>1,'student_id'=>$this->student->id,
            'provider_user_id'=>$this->faculty->id,'proposed_by'=>$this->faculty->id,'scheduled_start'=>now()->addHours($hours),
            'scheduled_end'=>now()->addHours($hours)->addMinutes(30),'mode'=>'Face-to-face','status'=>'confirmed','student_confirmed_at'=>now()->subHour()]);
        $case->update(['current_appointment_id'=>$appointment->id,'case_status'=>'appointment_confirmed']);
        $this->requestRecord->update(['request_status'=>'appointment_confirmed']);return $appointment;
    }

    public function test_reminder_uses_updated_policy_each_run_and_never_duplicates_prior_delivery(): void
    {
        $appointment=$this->appointment(30);$service=app(NotificationService::class);
        $this->assertSame(0,$service->sendDueReminders());
        $this->change(['appointment_reminder_hours'=>30]);$this->assertSame(2,$service->sendDueReminders());
        $before=SystemNotification::where('appointment_id',$appointment->id)->get()->toArray();
        $this->change(['appointment_reminder_hours'=>1]);$this->assertSame(0,$service->sendDueReminders());
        $this->change(['appointment_reminder_hours'=>168]);$this->assertSame(0,$service->sendDueReminders());
        $this->assertSame($before,SystemNotification::where('appointment_id',$appointment->id)->get()->toArray());
    }

    public function test_one_reminder_run_keeps_its_window_snapshot_when_policy_changes_mid_run(): void
    {
        $this->appointment(2);$changed=false;
        DB::listen(function($query)use(&$changed){
            $sql=strtolower($query->sql);
            if(!$changed && str_contains($sql,'appointments') && str_contains($sql,'scheduled_start') && str_contains($sql,'order by')){
                $changed=true;$this->change(['appointment_reminder_hours'=>1]);
            }
        });
        $this->assertSame(2,app(NotificationService::class)->sendDueReminders());
        $this->assertTrue($changed);$this->assertSame(1,$this->policies->current()->appointment_reminder_hours);
        $this->assertSame(0,app(NotificationService::class)->sendDueReminders());
    }
}
