<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, CaseEvent, ConsultationCase, ConsultationRequest, ConcernCategory, Referral, SystemNotification, User};
use App\Services\{ActionPlanService, AftercareReminderService, CaseLifecycleService, ConcernModelReader, NotificationService, OfficeRecordService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Mockery;
use Tests\TestCase;

class RepeatedAppointmentConsumersTest extends TestCase
{
    use RefreshDatabase;

    private ConsultationCase $case;
    private User $student;
    private User $faculty;
    private int $sequence=0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 04:00:00','UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->case=ConsultationCase::where('case_number','CASE-DEMO-001')->firstOrFail();
        $this->student=User::where('email','student@consulta.ai')->firstOrFail();
        $this->faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
        Process::preventStrayProcesses();
    }

    private function meeting(ConsultationCase $case,string $status,int $number,bool $head=true): AppointmentSchedule
    {
        $start=in_array($status,['completed','no_show','cancelled'],true) ? now()->subDays(2)->addHours($number) : now()->addHours($number);
        $appointment=AppointmentSchedule::create([
            'consultation_case_id'=>$case->id,'student_id'=>$case->student_id,
            'provider_user_id'=>$case->assigned_user_id,'proposed_by'=>$case->assigned_user_id,
            'meeting_number'=>$number,'revision'=>1,'mode'=>'Face-to-face','location_or_link'=>'Fictional meeting room',
            'status'=>$status,'scheduled_start'=>$start,'scheduled_end'=>$start->copy()->addMinutes(30),
            'student_confirmed_at'=>$status==='confirmed' ? now() : null,
        ]);
        if ($head) $case->update(['current_appointment_id'=>$appointment->id]);
        return $appointment;
    }

    private function historyCase(User $owner): ConsultationCase
    {
        $number=++$this->sequence;
        $request=$this->case->request->replicate();
        $request->fill(['request_number'=>'CR-MEETING-HISTORY-'.$number,'assigned_faculty_id'=>$owner->isFaculty() ? $owner->id : null,
            'study_load_item_id'=>null,'concern_category_id'=>ConcernCategory::where('category_code',$owner->isGuidanceSao() ? 'student_welfare':'subject_consultation')->value('id')])->save();
        $case=$this->case->replicate();
        $case->fill(['case_number'=>'CASE-MEETING-HISTORY-'.$number,'consultation_request_id'=>$request->id,
            'assigned_user_id'=>$owner->id,'assigned_role'=>$owner->role,'case_status'=>'closed','opened_at'=>now()->subDays(10),
            'closed_at'=>now()->subDay(),'current_appointment_id'=>null])->save();
        return $case;
    }

    private function modelResult(): array
    {
        return ['models'=>ConcernModelReader::MODELS,'truncated'=>false,
            'classification'=>['category_code'=>'subject_consultation','score'=>0.9,'scores'=>[
                'subject_consultation'=>0.9,'academic_advising'=>0.025,'policy_exception'=>0.025,'student_welfare'=>0.025,'general_consultation'=>0.025]],
            'sentiment'=>['label'=>'positive','score'=>0.9]];
    }

    private function fakeReader(?callable $callback=null): void
    {
        $reader=Mockery::mock(ConcernModelReader::class);
        $reader->shouldReceive('analyze')->once()->andReturnUsing($callback ?? fn()=>$this->modelResult());
        $this->app->instance(ConcernModelReader::class,$reader);
    }

    public function test_each_confirmed_meeting_gets_its_own_reminders_and_old_rows_keep_their_read_state(): void
    {
        $first=$this->meeting($this->case,'confirmed',1);
        $service=app(NotificationService::class);
        $this->assertSame(2,$service->sendDueReminders());
        $old=SystemNotification::where('appointment_id',$first->id)->where('user_id',$this->student->id)->sole();
        $old->update(['is_read'=>true,'read_at'=>now()]);
        $this->travel(2)->hours();
        $first->update(['status'=>'completed','completed_at'=>now()]);
        $second=$this->meeting($this->case,'confirmed',2);
        $this->assertSame(2,$service->sendDueReminders());
        $this->assertSame(0,$service->sendDueReminders());
        $this->assertSame(4,SystemNotification::where('notification_type','appointment_reminder')->count());
        $this->assertTrue($old->fresh()->is_read);
        $this->assertNull($old->fresh()->invalidated_at);
        $this->assertSame([$second->id],SystemNotification::visibleTo($this->student)->where('notification_type','appointment_reminder')->pluck('appointment_id')->all());
        $this->assertSame([$second->id],SystemNotification::visibleTo($this->faculty)->where('notification_type','appointment_reminder')->pluck('appointment_id')->all());
        $this->assertSame('completed',$first->fresh()->status);
    }

    public function test_a_stale_reminder_iterator_cannot_send_for_a_different_current_meeting(): void
    {
        $first=$this->meeting($this->case,'confirmed',1);
        $actual=app(CaseLifecycleService::class); $second=null;
        $locked=Mockery::mock(CaseLifecycleService::class);
        $locked->shouldReceive('withLockedCase')->once()->andReturnUsing(function($case,$callback) use($first,$actual,&$second) {
            // The worker selected meeting1; another transaction advanced the head before its lock.
            $first->update(['status'=>'cancelled','cancelled_at'=>now()]);
            $second=$this->meeting($this->case,'confirmed',2);
            return $actual->withLockedCase($case,$callback);
        });
        $this->app->instance(CaseLifecycleService::class,$locked);
        $this->assertSame(0,app(NotificationService::class)->sendDueReminders());
        $this->assertSame(0,SystemNotification::where('notification_type','appointment_reminder')->count());
        $this->app->instance(CaseLifecycleService::class,$actual);
        $this->assertSame(2,app(NotificationService::class)->sendDueReminders());
        $this->assertSame([$second->id],SystemNotification::where('notification_type','appointment_reminder')->distinct()->pluck('appointment_id')->all());
    }

    public function test_old_confirmed_rows_and_cross_case_notification_links_never_appear_as_current_reminders(): void
    {
        $first=$this->meeting($this->case,'confirmed',1);
        app(NotificationService::class)->sendDueReminders();
        $old=SystemNotification::where('appointment_id',$first->id)->where('user_id',$this->student->id)->sole();
        $first->update(['status'=>'completed']);
        $this->meeting($this->case,'confirmed',2);
        // Simulate inconsistent legacy status without changing the authoritative head.
        $first->update(['status'=>'confirmed']);
        $this->assertFalse(SystemNotification::visibleTo($this->student)->whereKey($old->id)->exists());
        $this->actingAs($this->student)->post(route('notifications.read',$old))->assertForbidden();
        $other=$this->historyCase($this->faculty); $other->update(['case_status'=>'in_progress']);
        $foreign=$this->meeting($other,'confirmed',1);
        $old->update(['appointment_id'=>$foreign->id]);
        $this->assertFalse(SystemNotification::visibleTo($this->student)->whereKey($old->id)->exists());
        $this->assertFalse($old->fresh()->is_read);
    }

    public function test_a_historical_event_invalidates_only_its_own_meetings_reminder(): void
    {
        $first=$this->meeting($this->case,'confirmed',1); $service=app(NotificationService::class);
        $service->sendDueReminders();
        $this->travel(2)->hours();
        $first->update(['status'=>'completed']);
        $second=$this->meeting($this->case,'confirmed',2); $service->sendDueReminders();
        $event=CaseEvent::create(['consultation_case_id'=>$this->case->id,'appointment_id'=>$first->id,'actor_user_id'=>$this->faculty->id,
            'event_type'=>'attendance_completed','label'=>'Consultation completed','visibility_scope'=>'student_visible','occurred_at'=>now()]);
        $service->caseEvent($event);
        $this->assertSame(2,SystemNotification::where('appointment_id',$first->id)->where('notification_type','appointment_reminder')->whereNotNull('invalidated_at')->count());
        $this->assertSame(2,SystemNotification::where('appointment_id',$second->id)->where('notification_type','appointment_reminder')->whereNull('invalidated_at')->count());
        $this->assertTrue(SystemNotification::visibleTo($this->student)->where('case_event_id',$event->id)->exists());
    }

    public function test_a_previous_missed_meeting_still_contributes_once_after_the_head_advances(): void
    {
        $history=$this->historyCase($this->faculty);
        $this->meeting($history,'no_show',1,false); $this->meeting($history,'no_show',2,false); $this->meeting($history,'completed',3);
        $this->fakeReader();
        $this->actingAs($this->faculty)->postJson(route('faculty.requests.analyze',$this->case->request))->assertOk()
            ->assertJsonPath('priority.score',40)->assertJsonPath('priority.label','Normal')
            ->assertJsonCount(2,'priority.factors');
        $this->assertSame(3,$history->appointments()->count());
    }

    public function test_private_other_owner_meeting_history_does_not_influence_concern_analysis(): void
    {
        foreach (['guidance','faculty2'] as $role) {
            $history=$this->historyCase(User::where('email',$role.'@consulta.ai')->firstOrFail());
            $this->meeting($history,'no_show',1,false); $this->meeting($history,'completed',2);
        }
        $this->fakeReader();
        $this->actingAs($this->faculty)->postJson(route('faculty.requests.analyze',$this->case->request))->assertOk()
            ->assertJsonPath('priority.score',20)->assertJsonCount(1,'priority.factors');
    }

    public function test_an_old_case_with_many_meetings_does_not_gain_new_case_recurrence_points(): void
    {
        $history=$this->historyCase($this->faculty); $history->update(['opened_at'=>now()->subDays(91)]);
        $this->meeting($history,'no_show',1,false); $this->meeting($history,'completed',2);
        $this->fakeReader();
        $this->actingAs($this->faculty)->postJson(route('faculty.requests.analyze',$this->case->request))->assertOk()
            ->assertJsonPath('priority.score',20)->assertJsonCount(1,'priority.factors');
    }

    public function test_initial_analysis_rejects_meeting_history_even_when_the_head_is_missing(): void
    {
        $this->meeting($this->case,'completed',1,false);
        $reader=Mockery::mock(ConcernModelReader::class); $reader->shouldNotReceive('analyze');
        $this->app->instance(ConcernModelReader::class,$reader);
        $this->actingAs($this->faculty)->postJson(route('faculty.requests.analyze',$this->case->request))->assertStatus(409);
        $this->assertNull($this->case->fresh()->current_appointment_id);
    }

    public function test_analysis_rechecks_new_history_after_inference_before_returning_results(): void
    {
        $this->fakeReader(function() { $this->meeting($this->case,'completed',1,false); return $this->modelResult(); });
        $this->actingAs($this->faculty)->postJson(route('faculty.requests.analyze',$this->case->request))->assertStatus(409)
            ->assertJsonMissingPath('priority');
    }

    public function test_case_wide_task_and_office_reminders_do_not_duplicate_when_the_head_advances(): void
    {
        $this->approveIntakeFixture($this->case->request);
        $first=$this->meeting($this->case,'completed',1);
        $plans=app(ActionPlanService::class);
        $plan=$plans->createDraft($this->case,$this->faculty,['title'=>'Fictional plan','items'=>[['text'=>'Fictional task','due_on'=>SchoolTime::today()->toDateString()]]]);
        $plans->publish($plan,$this->faculty,1);
        $guidance=User::where('email','guidance@consulta.ai')->firstOrFail();
        $referral=Referral::create(['referral_number'=>'RF-MEETING-AFTERCARE','consultation_case_id'=>$this->case->id,'referred_by'=>$this->faculty->id,
            'target_role'=>$guidance->role,'target_user_id'=>$guidance->id,'reason'=>'Fictional reason','minimum_necessary_summary'=>'Fictional referral',
            'status'=>'accepted','referred_at'=>now()]);
        $offices=app(OfficeRecordService::class);
        $office=$offices->createDraft($this->case,$guidance,['record_type'=>'guidance_intervention','referral_id'=>$referral->id,
            'title'=>'Fictional office task','private_details'=>'Fictional private detail','outcome'=>'follow_up_planned',
            'recorded_on'=>SchoolTime::today()->toDateString(),'follow_up_on'=>SchoolTime::today()->toDateString()]);
        $offices->publish($office,$guidance,1);
        $service=app(AftercareReminderService::class);
        $this->assertSame(3,$service->sendDueReminders());
        $before=SystemNotification::whereIn('notification_type',AftercareReminderService::TYPES)->orderBy('id')->get()->toJson();
        $this->meeting($this->case,'pending_student_confirmation',2);
        $this->assertSame(0,$service->sendDueReminders());
        $this->assertSame($before,SystemNotification::whereIn('notification_type',AftercareReminderService::TYPES)->orderBy('id')->get()->toJson());
        $this->assertSame(1,SystemNotification::visibleTo($guidance)->where('notification_type','office_follow_up_reminder')->count());
        $this->assertSame(1,SystemNotification::visibleTo($this->student)->where('notification_type','action_task_reminder')->count());
        $this->assertSame('completed',$first->fresh()->status);
    }
}
