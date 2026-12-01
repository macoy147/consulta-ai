<?php

namespace Tests\Feature;

use App\Models\{CaseActionPlan, ConsultationCase, OfficeCaseRecord, Referral, SystemNotification, User};
use App\Services\{ActionPlanService, AftercareReminderService, OfficeRecordService};
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AftercareReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $faculty;
    private User $guidance;
    private ConsultationCase $case;
    private AftercareReminderService $reminders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-20 16:05:00', 'UTC')); // September 21 in Manila.
        $this->seed(ConsultaDemoSeeder::class);
        foreach (['student', 'faculty', 'guidance'] as $role) $this->{$role} = User::where('email', $role.'@consulta.ai')->firstOrFail();
        $this->case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($this->case->request);
        $this->reminders = app(AftercareReminderService::class);
    }

    public function test_tasks_notify_only_student_and_current_owner_once_with_generic_content(): void
    {
        $this->plan();
        $this->assertSame(2, $this->reminders->sendDueReminders());
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $notices = $this->notices()->get();
        $this->assertEqualsCanonicalizing([$this->student->id, $this->faculty->id], $notices->pluck('user_id')->all());
        foreach ($notices as $notice) {
            $this->assertLessThanOrEqual(180, strlen($notice->delivery_key));
            $this->assertSame('Action-plan task due today', $notice->title);
            $this->assertTrue(SystemNotification::visibleTo(User::findOrFail($notice->user_id))->whereKey($notice->id)->exists());
        }
        foreach (['PrivatePlanMarker', 'PrivateTaskMarker', 'PrivateOfficeMarker', 'StudentSummaryMarker'] as $private) {
            $this->assertStringNotContainsString($private, $notices->toJson());
        }
    }

    public function test_due_and_overdue_phases_follow_philippine_midnight_and_do_not_repeat_daily(): void
    {
        $this->plan('2026-09-22');
        $this->travelTo(Carbon::parse('2026-09-21 15:59:59', 'UTC'));
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $this->travelTo(Carbon::parse('2026-09-21 16:00:00', 'UTC'));
        $this->assertSame(2, $this->reminders->sendDueReminders());
        $todayIds = $this->notices()->pluck('id');
        $this->travelTo(Carbon::parse('2026-09-22 16:00:00', 'UTC'));
        $this->assertSame(0, SystemNotification::visibleTo($this->student)->whereIn('id', $todayIds)->count());
        $this->assertSame(2, $this->reminders->sendDueReminders());
        $this->assertSame('Action-plan task overdue', SystemNotification::visibleTo($this->student)->whereIn('notification_type', AftercareReminderService::TYPES)->sole()->title);
        $this->travel(3)->days();
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $this->assertSame(4, $this->notices()->count());
    }

    public function test_published_acknowledgment_does_not_duplicate_an_unchanged_due_task(): void
    {
        $plan = $this->plan();
        $this->reminders->sendDueReminders();
        app(ActionPlanService::class)->acknowledge($plan, $this->student, $plan->revision);
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $this->assertSame(1, SystemNotification::visibleTo($this->student)->whereIn('notification_type', AftercareReminderService::TYPES)->count());
    }

    public function test_completed_tasks_vanish_from_list_counts_and_read_actions_without_deleting_history(): void
    {
        $plan = $this->plan();
        $this->reminders->sendDueReminders();
        $notice = $this->notices()->where('user_id', $this->student->id)->sole();
        app(ActionPlanService::class)->setTaskStatus($plan->items->first(), $this->faculty, 'completed', 'Private completed result.', $plan->revision);
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $this->assertFalse(SystemNotification::visibleTo($this->student)->whereKey($notice->id)->exists());
        $this->actingAs($this->student)->post(route('notifications.read', $notice))->assertForbidden();
        $this->post(route('notifications.read-all'))->assertRedirect();
        $this->assertFalse($notice->fresh()->is_read);
        $this->assertSame(2, $this->notices()->count());
    }

    public function test_cancelling_and_replacing_a_plan_postpones_reminders_without_reusing_old_keys(): void
    {
        $plan = $this->plan();
        $this->reminders->sendDueReminders();
        $ids = $this->notices()->pluck('id');
        app(ActionPlanService::class)->retire($plan, $this->faculty, 'Rescheduled with a revised plan.', $plan->revision);
        $this->plan('2026-09-23');
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $this->assertFalse(SystemNotification::visibleTo($this->faculty)->whereIn('id', $ids)->exists());
        $this->travelTo(Carbon::parse('2026-09-22 16:00:00', 'UTC'));
        $this->assertSame(2, $this->reminders->sendDueReminders());
        $this->assertSame(4, $this->notices()->count());
    }

    public function test_drafts_and_terminal_tasks_or_cases_never_generate_due_notices(): void
    {
        $plan = $this->plan(publish: false);
        $this->assertSame(0, $this->reminders->sendDueReminders());
        app(ActionPlanService::class)->publish($plan, $this->faculty, $plan->revision);
        $this->case->update(['case_status' => 'closed']);
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $this->case->update(['case_status' => 'in_progress']);
        $plan->refresh();
        app(ActionPlanService::class)->setTaskStatus($plan->items->first(), $this->faculty, 'cancelled', 'Task cancelled after review.', $plan->revision);
        $this->assertSame(0, $this->reminders->sendDueReminders());
    }

    public function test_reassignment_removes_old_owner_notice_and_notifies_only_the_new_owner(): void
    {
        $this->plan();
        $this->reminders->sendDueReminders();
        $replacement = User::factory()->create(['role' => User::ROLE_FACULTY, 'account_status' => 'active']);
        $this->case->update(['assigned_user_id' => $replacement->id]);
        $this->case->request->update(['assigned_faculty_id' => $replacement->id]);
        $this->assertSame(0, SystemNotification::visibleTo($this->faculty)->whereIn('notification_type', AftercareReminderService::TYPES)->count());
        $this->assertSame(1, $this->reminders->sendDueReminders());
        $this->assertSame(1, SystemNotification::visibleTo($replacement)->whereIn('notification_type', AftercareReminderService::TYPES)->count());
        $this->assertSame(1, SystemNotification::visibleTo($this->student)->whereIn('notification_type', AftercareReminderService::TYPES)->count());
    }

    public function test_inactive_deleted_or_changed_role_recipients_receive_no_visible_reminder(): void
    {
        $this->plan();
        $this->student->update(['account_status' => 'inactive']);
        $this->assertSame(1, $this->reminders->sendDueReminders());
        $this->assertSame(0, $this->notices()->where('user_id', $this->student->id)->count());
        $this->faculty->update(['role' => User::ROLE_ADMIN]);
        $this->assertSame(0, SystemNotification::visibleTo($this->faculty->fresh())->whereIn('notification_type', AftercareReminderService::TYPES)->count());
        $this->student->delete();
        $this->assertSame(0, $this->reminders->sendDueReminders());
    }

    public function test_office_reminders_only_reach_exact_current_guidance_writer_even_when_summaries_shared(): void
    {
        $record = $this->office();
        $this->assertSame(1, $this->reminders->sendDueReminders());
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $notice = $this->notices()->sole();
        $this->assertSame($this->guidance->id, $notice->user_id);
        $this->assertSame($record->referral_id, $notice->referral_id);
        $this->assertTrue(SystemNotification::visibleTo($this->guidance)->whereKey($notice->id)->exists());
        foreach (['PrivateOfficeMarker', 'StudentSummaryMarker', 'StaffSummaryMarker'] as $private) $this->assertStringNotContainsString($private, $notice->toJson());
        foreach ([$this->student, $this->faculty] as $other) $this->assertFalse(SystemNotification::visibleTo($other)->whereKey($notice->id)->exists());
    }

    public function test_office_drafts_do_not_remind_and_completion_hides_delivered_notices(): void
    {
        $record = $this->office(publish: false);
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $record = app(OfficeRecordService::class)->publish($record, $this->guidance, $record->revision);
        $this->assertSame(1, $this->reminders->sendDueReminders());
        $notice = $this->notices()->sole();
        app(OfficeRecordService::class)->completeFollowUp($record, $this->guidance, 'Private follow-up outcome.', $record->revision);
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $this->assertFalse(SystemNotification::visibleTo($this->guidance)->whereKey($notice->id)->exists());
    }

    public function test_office_cancellation_and_replacement_with_future_date_postpones_delivery(): void
    {
        $record = $this->office();
        $this->reminders->sendDueReminders();
        $notice = $this->notices()->sole();
        app(OfficeRecordService::class)->cancel($record, $this->guidance, 'Follow-up postponed to a later date.', $record->revision);
        $replacement = $this->office('2026-09-23', referral: $record->referral);
        $this->assertFalse(SystemNotification::visibleTo($this->guidance)->whereKey($notice->id)->exists());
        $this->assertSame(0, $this->reminders->sendDueReminders());
        $this->travelTo(Carbon::parse('2026-09-23 16:00:00', 'UTC'));
        $this->assertSame(1, $this->reminders->sendDueReminders());
        $this->assertSame('Office follow-up overdue', SystemNotification::visibleTo($this->guidance)->whereIn('notification_type', AftercareReminderService::TYPES)->sole()->title);
        $this->assertSame('published', $replacement->fresh()->status);
    }

    public function test_referral_reassignment_or_resolution_invalidates_followup_recipient(): void
    {
        $record = $this->office();
        $this->reminders->sendDueReminders();
        $replacement = User::factory()->create(['role' => User::ROLE_GUIDANCE_SAO, 'account_status' => 'active']);
        $record->referral->update(['target_user_id' => $replacement->id]);
        $this->assertFalse(SystemNotification::visibleTo($this->guidance)->whereIn('notification_type', AftercareReminderService::TYPES)->exists());
        $this->assertSame(1, $this->reminders->sendDueReminders());
        $this->assertTrue(SystemNotification::visibleTo($replacement)->whereIn('notification_type', AftercareReminderService::TYPES)->exists());
        $record->referral->update(['status' => 'resolved']);
        $this->assertFalse(SystemNotification::visibleTo($replacement)->whereIn('notification_type', AftercareReminderService::TYPES)->exists());
        $this->assertSame(0, $this->reminders->sendDueReminders());
    }

    public function test_owned_guidance_followup_without_referral_uses_current_case_owner(): void
    {
        $this->case->update(['assigned_user_id' => $this->guidance->id, 'assigned_role' => User::ROLE_GUIDANCE_SAO]);
        $this->office(owned: true);
        $this->assertSame(1, $this->reminders->sendDueReminders());
        $notice = $this->notices()->sole();
        $this->assertNull($notice->referral_id);
        $this->assertTrue(SystemNotification::visibleTo($this->guidance)->whereKey($notice->id)->exists());
        $this->case->update(['case_status' => 'closed']);
        $this->assertFalse(SystemNotification::visibleTo($this->guidance)->whereKey($notice->id)->exists());
        $this->assertSame(0, $this->reminders->sendDueReminders());
    }

    public function test_source_date_changes_cannot_leave_an_old_reminder_visible(): void
    {
        $plan = $this->plan();
        $this->reminders->sendDueReminders();
        // Maintenance-style source changes are also guarded; ordinary published content is immutable in the UI.
        DB::table('case_action_plan_items')->where('id', $plan->items->first()->id)->update(['due_on' => '2026-09-25']);
        $this->assertFalse(SystemNotification::visibleTo($this->student)->whereIn('notification_type', AftercareReminderService::TYPES)->exists());
        $this->assertSame(0, $this->reminders->sendDueReminders());
    }

    public function test_delivery_failure_rolls_back_all_recipients_for_a_task_and_keeps_source_unchanged(): void
    {
        $plan = $this->plan();
        DB::unprepared("CREATE TRIGGER fail_aftercare_notice BEFORE INSERT ON system_notifications WHEN NEW.notification_type = 'action_task_reminder' AND NEW.user_id = {$this->faculty->id} BEGIN SELECT RAISE(ABORT, 'fixture delivery failure'); END");
        try { $this->reminders->sendDueReminders(); $this->fail('Delivery failure must propagate.'); }
        catch (QueryException) { $this->assertSame(0, $this->notices()->count()); }
        $this->assertSame('pending', $plan->items->first()->fresh()->status);
        $this->assertSame('published', $plan->fresh()->status);
    }

    public function test_existing_scheduler_command_includes_aftercare_and_is_idempotent(): void
    {
        $this->plan();
        $this->artisan('consulta:send-reminders')->assertSuccessful();
        $this->assertSame(2, $this->notices()->count());
        $this->artisan('consulta:send-reminders')->expectsOutput('Delivered 0 in-app reminder(s).')->assertSuccessful();
        $this->assertSame(2, $this->notices()->count());
        $this->actingAs($this->student)->get(route('student.notifications.index'))->assertOk()->assertSee('Action-plan task due today');
    }

    private function notices()
    {
        return SystemNotification::whereIn('notification_type', AftercareReminderService::TYPES);
    }

    private function plan(string $due = '2026-09-21', bool $publish = true): CaseActionPlan
    {
        $plan = app(ActionPlanService::class)->createDraft($this->case->fresh(), $this->faculty, [
            'title' => 'PrivatePlanMarker', 'items' => [['text' => 'PrivateTaskMarker', 'due_on' => $due]],
        ]);
        return $publish ? app(ActionPlanService::class)->publish($plan, $this->faculty, $plan->revision) : $plan;
    }

    private function office(string $due = '2026-09-21', bool $publish = true, ?Referral $referral = null, bool $owned = false): OfficeCaseRecord
    {
        if (!$owned && !$referral) $referral = Referral::create([
            'referral_number' => 'REF-AFTERCARE-'.(Referral::count() + 1), 'consultation_case_id' => $this->case->id,
            'referred_by' => $this->faculty->id, 'target_role' => User::ROLE_GUIDANCE_SAO, 'target_user_id' => $this->guidance->id,
            'target_office' => 'Guidance', 'reason' => 'Fictional referral reason.', 'minimum_necessary_summary' => 'Fictional limited referral.',
            'status' => 'accepted', 'referred_at' => now(),
        ]);
        $record = app(OfficeRecordService::class)->createDraft($this->case->fresh(), $this->guidance, [
            'record_type' => 'guidance_intervention', 'title' => 'PrivateOfficeMarker', 'outcome' => 'follow_up_planned',
            'recorded_on' => '2026-09-21', 'follow_up_on' => $due, 'private_details' => 'PrivateOfficeDetailsMarker',
            'student_summary' => 'StudentSummaryMarker', 'staff_summary' => 'StaffSummaryMarker',
        ] + ($referral ? ['referral_id' => $referral->id] : []));
        return $publish ? app(OfficeRecordService::class)->publish($record, $this->guidance, $record->revision) : $record;
    }
}
