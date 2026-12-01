<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, AuditLog, CaseEvent, ConsultationCase, ConsultationRequest, FacultyAvailability, SystemNotification, User};
use App\Services\{AuditService, CaseLifecycleService, SmartSchedulingService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RepeatedAppointmentTest extends TestCase
{
    use RefreshDatabase;
    private User $student;
    private User $faculty;
    private ConsultationRequest $request;
    private ConsultationCase $case;
    private SmartSchedulingService $scheduler;
    private CaseLifecycleService $lifecycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 08:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->student = User::where('email', 'student@consulta.ai')->sole();
        $this->faculty = User::where('email', 'faculty@consulta.ai')->sole();
        $this->request = ConsultationRequest::where('request_number', 'CR-DEMO-001')->sole();
        $this->approveIntakeFixture($this->request);
        $this->request->update(['request_status'=>'faculty_review', 'reviewed_at'=>now(), 'reviewed_by'=>$this->faculty->id]);
        $this->case = $this->request->consultationCase;
        $this->scheduler = app(SmartSchedulingService::class);
        $this->lifecycle = app(CaseLifecycleService::class);
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_09_21_000030_add_repeated_appointments.php');
    }
    private function first(): AppointmentSchedule
    {
        $slot = $this->scheduler->recommendSlots($this->request->fresh(), 250)->first();
        $this->assertNotNull($slot);
        return $this->scheduler->propose($this->request->fresh(), $slot->key, $this->faculty, 'First meeting note', 0, 0);
    }
    private function finish(string $outcome = 'completed'): AppointmentSchedule
    {
        $meeting = $this->first();
        $this->lifecycle->confirm($meeting, $this->student, $meeting->revision);
        $meeting->refresh();
        $this->travelTo($meeting->scheduled_end->copy()->addMinute());
        $this->lifecycle->attendance($meeting, $this->faculty, $outcome, 'Attendance verified.', $meeting->revision);
        return $meeting->fresh();
    }
    private function followUp(AppointmentSchedule $head, ?User $actor = null, string $reason = 'Review progress from the previous meeting.'): AppointmentSchedule
    {
        $slot = $this->scheduler->recommendFollowUpSlots($this->request->fresh(), 250)->first();
        $this->assertNotNull($slot);
        return $this->scheduler->proposeFollowUp($this->case->fresh(), $slot->key, $actor ?? $this->faculty, $reason, $head->revision, $head->id);
    }
    private function state(): array
    {
        $state = [];
        foreach (['appointments','consultation_cases','consultation_requests','case_events','system_notifications','audit_logs'] as $table) {
            $state[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array)$row)->all();
        }
        return $state;
    }
    private function rejectWithoutWrites(callable $action): void
    {
        $before = $this->state();
        try { $action(); $this->fail('This action must reject the stale or unauthorized state.'); }
        catch (ValidationException|HttpException $error) {}
        $this->assertSame($before, $this->state());
    }

    public function test_completed_meeting_follow_up_preserves_history_and_original_review(): void
    {
        $first = $this->finish();
        $row = $first->getRawOriginal();
        $review = \Illuminate\Support\Arr::only($this->request->fresh()->getRawOriginal(), ['reviewed_at','reviewed_by','assigned_faculty_id','concern_category_id','faculty_note']);
        $next = $this->followUp($first);
        $this->assertSame(2, $next->meeting_number);
        $this->assertSame(1, $next->revision);
        $this->assertSame($row, $first->fresh()->getRawOriginal());
        $this->assertSame($review, \Illuminate\Support\Arr::only($this->request->fresh()->getRawOriginal(), array_keys($review)));
        $this->assertSame($next->id, $this->case->fresh()->current_appointment_id);
        $this->assertNull($next->student_confirmed_at);
        $this->assertNull($next->completed_at);
        $this->assertNull($next->cancelled_at);
        $this->lifecycle->confirm($next, $this->student, 1);
        $this->assertSame('confirmed', $next->fresh()->status);
        $this->assertSame($row, $first->fresh()->getRawOriginal());
        $this->assertSame(1, ConsultationCase::count());
        $this->assertSame(1, ConsultationRequest::count());
        $this->assertSame(2, $this->request->fresh()->appointments()->count());
    }

    public function test_current_relations_agree_for_lazy_eager_and_where_has_history_queries(): void
    {
        $first = $this->finish();
        $next = $this->followUp($first);
        foreach ([$this->case->fresh(), ConsultationCase::with(['appointment','currentAppointment','appointments'])->findOrFail($this->case->id)] as $case) {
            $this->assertSame($next->id, $case->appointment->id);
            $this->assertSame($next->id, $case->currentAppointment->id);
            $this->assertSame([$first->id,$next->id], $case->appointments->pluck('id')->all());
        }
        $this->assertSame($next->id, ConsultationRequest::with('appointmentSchedule')->findOrFail($this->request->id)->appointmentSchedule->id);
        $this->assertSame(0, ConsultationCase::whereHas('appointment', fn ($q) => $q->where('status','completed'))->count());
        $this->assertSame(1, ConsultationCase::whereHas('appointments', fn ($q) => $q->where('status','completed'))->count());
        $this->assertSame(1, ConsultationRequest::whereHas('appointmentSchedule', fn ($q) => $q->whereKey($next->id))->count());
    }

    public function test_first_proposal_requires_exact_zero_head_and_zero_revision(): void
    {
        $slot = $this->scheduler->recommendSlots($this->request, 250)->first();
        foreach ([[0,1],[1,0],[999,1]] as [$head,$revision]) $this->rejectWithoutWrites(fn () =>
            $this->scheduler->propose($this->request, $slot->key, $this->faculty, null, $revision, $head));
        $first = $this->first();
        $this->assertSame(1, $first->meeting_number);
        $this->assertSame($first->id, $this->case->fresh()->current_appointment_id);
    }

    public function test_no_show_and_reopened_case_retain_previous_meeting(): void
    {
        $first = $this->finish('no_show');
        $this->lifecycle->updateCase($this->case->fresh(), $this->faculty, 'closed', 'Case closed after review.', $first->revision, $first->id);
        $this->rejectWithoutWrites(fn () => $this->followUp($first));
        $this->rejectWithoutWrites(fn () => $this->lifecycle->reopen($this->case->fresh(), $this->faculty, 'Reopen for follow-up.', $first->revision, 0));
        $this->lifecycle->reopen($this->case->fresh(), $this->faculty, 'Reopen for follow-up.', $first->revision, $first->id);
        $this->assertSame(1, AppointmentSchedule::count());
        $next = $this->followUp($first);
        $this->assertSame('no_show', $first->fresh()->status);
        $this->assertSame(2, $next->meeting_number);
    }

    public function test_old_meeting_actions_cannot_mutate_a_new_head_even_with_equal_revisions(): void
    {
        $old = $this->finish();
        $old->update(['revision'=>1]); // Valid imported terminal history with a reused per-row revision.
        $next = $this->followUp($old);
        $this->assertSame($old->revision, $next->revision);
        foreach ([
            fn () => $this->lifecycle->confirm($old,$this->student,1),
            fn () => $this->lifecycle->cancel($old,$this->student,'Cancel this meeting.',1),
            fn () => $this->lifecycle->requestReschedule($old,$this->student,['reason'=>'Move this meeting.','requested_date'=>'2026-09-24','requested_time'=>'13:00'],1),
            fn () => $this->lifecycle->rejectReschedule($old,$this->faculty,'Keep the original time.',1),
            fn () => $this->lifecycle->attendance($old,$this->faculty,'completed','Attendance verified.',1),
        ] as $action) $this->rejectWithoutWrites($action);
    }

    public function test_stale_case_form_and_duplicate_follow_up_submission_reject_without_writes(): void
    {
        $old = $this->finish();
        $old->update(['revision'=>1]);
        $next = $this->followUp($old);
        $this->rejectWithoutWrites(fn () => $this->lifecycle->updateCase($this->case->fresh(), $this->faculty, 'closed', 'Close the case now.', 1, $old->id));
        $this->rejectWithoutWrites(fn () => $this->followUp($old));
        $this->assertSame(2, AppointmentSchedule::count());
        $this->assertSame($next->id, $this->case->fresh()->current_appointment_id);
    }

    public function test_active_head_blocks_follow_up_without_touching_first_meeting(): void
    {
        $first = $this->first();
        $this->rejectWithoutWrites(fn () => $this->followUp($first));
        $this->assertSame(1, AppointmentSchedule::count());
    }

    public function test_non_head_active_row_and_missing_head_fail_closed(): void
    {
        $first = $this->finish();
        $other = $first->replicate();
        $other->fill(['meeting_number'=>2,'revision'=>1,'status'=>'pending_student_confirmation'])->save();
        $this->rejectWithoutWrites(fn () => $this->followUp($first));
        $other->update(['status'=>'cancelled']);
        $this->case->fresh()->update(['current_appointment_id'=>null]);
        $this->assertNull($this->case->fresh()->appointment);
        $this->rejectWithoutWrites(fn () => $this->lifecycle->withLockedCase($this->case->fresh(), fn () => null));
    }

    public function test_wrong_case_pointer_is_not_returned_by_lazy_eager_or_request_relations(): void
    {
        $first = $this->finish();
        $request = $this->request->replicate(); $request->request_number='REPEAT-OTHER'; $request->save();
        $case = $this->case->replicate(); $case->fill(['consultation_request_id'=>$request->id,'case_number'=>'REPEAT-OTHER','current_appointment_id'=>null])->save();
        $foreign = $first->replicate(); $foreign->consultation_case_id=$case->id; $foreign->save();
        $this->case->update(['current_appointment_id'=>$foreign->id]);
        $this->assertNull($this->case->fresh()->appointment);
        $this->assertNull(ConsultationCase::with('appointment')->findOrFail($this->case->id)->appointment);
        $this->assertNull(ConsultationRequest::with('appointmentSchedule')->findOrFail($this->request->id)->appointmentSchedule);
        $this->rejectWithoutWrites(fn () => $this->lifecycle->withLockedCase($this->case->fresh(), fn () => null));
    }

    public function test_follow_up_requires_assigned_active_faculty_and_an_explicit_reason(): void
    {
        $first = $this->finish();
        foreach (['student@consulta.ai','faculty2@consulta.ai','dean@consulta.ai','guidance@consulta.ai','admin@consulta.ai'] as $email) {
            $this->rejectWithoutWrites(fn () => $this->followUp($first, User::where('email',$email)->sole()));
        }
        $this->rejectWithoutWrites(fn () => $this->followUp($first, reason:''));
        $this->request->update(['reviewed_at'=>null]);
        $this->rejectWithoutWrites(fn () => $this->followUp($first));
    }

    public function test_follow_up_candidates_ignore_initial_and_reschedule_preferences(): void
    {
        $first = $this->finish();
        $before = $this->scheduler->recommendFollowUpSlots($this->request->fresh(),250)->map(fn ($slot) => [$slot->key,$slot->score])->all();
        $this->request->update(['preferred_date'=>'2026-10-15','preferred_time'=>'09:30','preferred_mode'=>'Online']);
        $first->update(['requested_date'=>'2026-10-20','requested_time'=>'15:00']);
        $after = $this->scheduler->recommendFollowUpSlots($this->request->fresh(),250)->map(fn ($slot) => [$slot->key,$slot->score])->all();
        $this->assertNotEmpty($before);
        $this->assertSame($before,$after);
    }

    public function test_stale_follow_up_candidate_rechecks_current_availability(): void
    {
        $first = $this->finish();
        $slot = $this->scheduler->recommendFollowUpSlots($this->request->fresh(),250)->first();
        FacultyAvailability::whereKey($slot->availability_id)->update(['is_active'=>false]);
        $this->rejectWithoutWrites(fn () => $this->scheduler->proposeFollowUp($this->case->fresh(),$slot->key,$this->faculty,'Follow up progress.',$first->revision,$first->id));
    }

    public function test_follow_up_rechecks_other_case_bookings_for_the_same_provider(): void
    {
        $first=$this->finish();
        $slot=$this->scheduler->recommendFollowUpSlots($this->request->fresh(),250)->first();
        $student=User::where('email','student2@consulta.ai')->sole();
        $request=$this->request->fresh()->replicate();
        $request->fill(['request_number'=>'REPEAT-BOOKED','student_id'=>$student->id,'study_load_item_id'=>null,'request_status'=>'faculty_review'])->save();
        $case=$this->case->fresh()->replicate();
        $case->fill(['consultation_request_id'=>$request->id,'case_number'=>'REPEAT-BOOKED','student_id'=>$student->id,'current_appointment_id'=>null,'case_status'=>'open'])->save();
        $this->scheduler->propose($request->fresh(),$slot->key,$this->faculty,'Another reviewed case.',0,0);
        $this->rejectWithoutWrites(fn () => $this->scheduler->proposeFollowUp($this->case->fresh(),$slot->key,$this->faculty,'Follow up progress.',$first->revision,$first->id));
    }

    public function test_rollback_refuses_a_missing_singleton_head_before_schema_changes(): void
    {
        $this->first();
        $this->case->fresh()->update(['current_appointment_id'=>null]);
        $before=$this->state();
        try { $this->migration()->down(); $this->fail('An inconsistent head must prevent rollback.'); } catch (\RuntimeException $error) {}
        $this->assertTrue(Schema::hasColumn('appointments','meeting_number'));
        $this->assertSame($before,$this->state());
    }

    public function test_rescheduling_second_meeting_keeps_its_identity_and_prior_history(): void
    {
        $first = $this->finish();
        $history = $first->getRawOriginal();
        $originalReview = \Illuminate\Support\Arr::only($this->request->fresh()->getRawOriginal(), ['faculty_note','reviewed_at','reviewed_by','concern_category_id']);
        $next = $this->followUp($first);
        $this->lifecycle->requestReschedule($next,$this->student,['reason'=>'Please move the follow-up.','requested_date'=>'2026-09-24','requested_time'=>'13:00'],1);
        $next->refresh();
        $slot = $this->scheduler->recommendSlots($this->request->fresh(),250)->first();
        $updated = $this->scheduler->propose($this->request->fresh(),$slot->key,$this->faculty,'A revised follow-up time.',$next->revision,$next->id);
        $this->assertSame($next->id,$updated->id);
        $this->assertSame(2,$updated->meeting_number);
        $this->assertSame($next->revision+1,$updated->revision);
        $this->assertSame($history,$first->fresh()->getRawOriginal());
        $this->assertSame($originalReview,\Illuminate\Support\Arr::only($this->request->fresh()->getRawOriginal(),array_keys($originalReview)));
        $this->assertSame('A revised follow-up time.',$updated->faculty_note);
        $this->assertSame('A revised follow-up time.',CaseEvent::where('appointment_id',$updated->id)->latest('id')->firstOrFail()->reason);
        $this->assertSame(2,AppointmentSchedule::count());
    }

    public function test_cancelling_follow_up_keeps_case_open_and_completed_history(): void
    {
        $first = $this->finish();
        $history = $first->getRawOriginal();
        $next = $this->followUp($first);
        $this->lifecycle->cancel($next,$this->student,'Cancel this follow-up.',1);
        $this->assertSame('in_progress',$this->case->fresh()->case_status);
        $this->assertNull($this->case->fresh()->closed_at);
        $this->assertSame('follow_up',$this->request->fresh()->request_status);
        $this->assertSame($history,$first->fresh()->getRawOriginal());
    }

    public function test_first_cancellation_retains_prior_case_closure_behavior(): void
    {
        $first=$this->first();
        $this->lifecycle->cancel($first,$this->student,'Cancel the first meeting.',1);
        $this->assertSame('cancelled',$this->case->fresh()->case_status);
        $this->assertNotNull($this->case->fresh()->closed_at);
        $this->assertSame($first->id,$this->case->fresh()->current_appointment_id);
    }

    public function test_closure_cancels_only_future_head_and_started_confirmed_head_requires_attendance(): void
    {
        $first=$this->finish();
        $history=$first->getRawOriginal();
        $next=$this->followUp($first);
        $this->lifecycle->confirm($next,$this->student,1);
        $next->refresh();
        $this->travelTo($next->scheduled_start->copy()->addMinute());
        $this->rejectWithoutWrites(fn () => $this->lifecycle->updateCase($this->case->fresh(),$this->faculty,'closed','Close with explanation.',$next->revision,$next->id));
        $this->travelTo($next->scheduled_start->copy()->subMinute());
        $this->lifecycle->updateCase($this->case->fresh(),$this->faculty,'closed','Close with explanation.',$next->revision,$next->id);
        $this->assertSame('cancelled',$next->fresh()->status);
        $this->assertSame($history,$first->fresh()->getRawOriginal());
    }

    public function test_follow_up_audit_failure_rolls_back_new_row_head_status_events_and_notifications(): void
    {
        $first=$this->finish();
        $before=$this->state();
        $this->mock(AuditService::class)->shouldReceive('log')->once()->andThrow(new \RuntimeException('Audit unavailable.'));
        try { $this->followUp($first); $this->fail('Audit failure must abort the proposal.'); }
        catch (\RuntimeException $error) { $this->assertSame('Audit unavailable.',$error->getMessage()); }
        $this->assertSame($before,$this->state());
    }

    public function test_rollback_refuses_repeated_or_inconsistent_history_before_schema_changes(): void
    {
        $first=$this->finish();
        $this->followUp($first);
        $before=$this->state();
        try { $this->migration()->down(); $this->fail('Repeated history must prevent rollback.'); } catch (\RuntimeException $error) {}
        $this->assertTrue(Schema::hasColumn('appointments','meeting_number'));
        $this->assertTrue(Schema::hasColumn('consultation_cases','current_appointment_id'));
        $this->assertSame($before,$this->state());
    }
}
