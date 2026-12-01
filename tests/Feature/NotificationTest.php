<?php

namespace Tests\Feature;

use App\Models\AppointmentSchedule;
use App\Models\CaseEvent;
use App\Models\ConcernCategory;
use App\Models\ConsultationCase;
use App\Models\Referral;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\CaseLifecycleService;
use App\Services\NotificationService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $faculty;
    private User $dean;
    private User $guidance;
    private User $admin;
    private ConsultationCase $case;
    private NotificationService $notifications;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 9, 16)->setTime(10, 0));
        $this->seed(ConsultaDemoSeeder::class);
        foreach (['student', 'faculty', 'dean', 'guidance', 'admin'] as $role) {
            $this->{$role} = User::where('email', $role.'@consulta.ai')->firstOrFail();
        }
        $this->case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($this->case->request);
        $this->notifications = app(NotificationService::class);
    }

    public function test_all_five_roles_have_persisted_account_notifications_in_their_inbox(): void
    {
        foreach (['student', 'faculty', 'dean', 'guidance', 'admin'] as $role) {
            $user = $this->{$role};
            $this->notifications->accountChanged($user, 'password_changed', $user);
            $notification = SystemNotification::where('user_id', $user->id)->sole();
            $this->assertSame($user->role, $notification->recipient_role);
            $this->assertNotNull($notification->delivered_at);
            $this->assertFalse($notification->is_read);
            $this->actingAs($user)->get(route($role.'.notifications.index'))
                ->assertOk()->assertSee($notification->title)
                ->assertViewHas('notifications', fn ($items) => $items->count() === 1 && $items->first()->id === $notification->id);
            $this->assertSafePath($notification->actionPath());
        }
        $this->assertSame(5, SystemNotification::count());
    }

    #[DataProvider('intakeOwners')]
    public function test_submission_is_delivered_once_to_only_the_student_and_exact_owner(string $role, string $category): void
    {
        $owner = $this->{$role};
        $this->case->update(['assigned_user_id' => $owner->id, 'assigned_role' => $owner->role]);
        $this->case->request->update(['concern_category_id' => ConcernCategory::where('category_code', $category)->value('id'), 'assigned_faculty_id' => $role === 'faculty' ? $owner->id : null]);
        $this->notifications->requestSubmitted($this->case->fresh());
        $this->notifications->requestSubmitted($this->case->fresh());
        $alerts = SystemNotification::where('consultation_case_id', $this->case->id)->get();
        $this->assertEqualsCanonicalizing([$this->student->id, $owner->id], $alerts->pluck('user_id')->all());
        $this->assertSame(2, $alerts->pluck('delivery_key')->unique()->count());
        foreach ($alerts as $alert) {
            $recipient = User::findOrFail($alert->user_id);
            $this->assertTrue(SystemNotification::visibleTo($recipient)->whereKey($alert->id)->exists());
            $this->actingAs($recipient);
            $this->assertSafePath($alert->actionPath());
        }
    }

    public static function intakeOwners(): array
    {
        return [['faculty', 'subject_consultation'], ['dean', 'policy_exception'], ['guidance', 'student_welfare']];
    }

    public function test_case_event_alerts_are_generic_deduplicated_and_do_not_notify_the_actor(): void
    {
        $this->case->request->update(['concern_title' => 'ConfidentialTitleFixture', 'concern_description' => 'ConfidentialDescriptionFixture']);
        $this->student->update(['name' => 'ConfidentialStudentNameFixture']);
        $event = $this->event('case_closed', $this->faculty);
        $this->notifications->caseEvent($event);
        $this->notifications->caseEvent($event);
        $alert = SystemNotification::where('case_event_id', $event->id)->sole();
        $this->assertSame($this->student->id, $alert->user_id);
        $payload = json_encode($alert->getAttributes());
        foreach (['ConfidentialTitleFixture', 'ConfidentialDescriptionFixture', 'ConfidentialStudentNameFixture', 'PrivateReasonFixture', 'PrivateLabelFixture', 'PrivateMetadataFixture'] as $privateText) {
            $this->assertStringNotContainsString($privateText, $payload);
        }
        $this->actingAs($this->student)->get(route('student.notifications.index'))->assertOk()
            ->assertDontSee('ConfidentialTitleFixture')->assertDontSee('PrivateReasonFixture');
    }

    public function test_assessment_events_only_notify_authorized_staff_and_never_the_student(): void
    {
        $event = $this->event('assessment_modified', $this->dean);
        $this->notifications->caseEvent($event);
        $this->assertEquals([$this->faculty->id], SystemNotification::where('case_event_id', $event->id)->pluck('user_id')->all());
    }

    public function test_referral_creation_and_response_notify_only_the_exact_counterparty(): void
    {
        $referral = $this->referral();
        $created = $this->event('referral_created', $this->faculty, ['referral_id' => $referral->id, 'referral_number' => $referral->referral_number]);
        $this->notifications->caseEvent($created);
        $incoming = SystemNotification::where('case_event_id', $created->id)->sole();
        $this->assertSame($this->guidance->id, $incoming->user_id);
        $this->assertSame($referral->id, $incoming->referral_id);
        $this->assertTrue(SystemNotification::visibleTo($this->guidance)->whereKey($incoming->id)->exists());
        $this->actingAs($this->guidance);
        $this->assertSafePath($incoming->actionPath());
        $this->assertStringNotContainsString('PrivateReferralFixture', json_encode($incoming->getAttributes()));
        $referral->update(['status' => 'accepted']);
        $responded = $this->event('referral_updated', $this->guidance, ['referral_id' => $referral->id, 'referral_number' => $referral->referral_number]);
        $this->notifications->caseEvent($responded);
        $outgoing = SystemNotification::where('case_event_id', $responded->id)->sole();
        $this->assertSame($this->faculty->id, $outgoing->user_id);
        $this->assertSame($referral->id, $outgoing->referral_id);
        $this->assertSame(0, SystemNotification::where('user_id', $this->student->id)->count());
    }

    public function test_reassigned_referral_revokes_the_previous_recipients_alert_and_read_access(): void
    {
        $referral = $this->referral();
        $event = $this->event('referral_created', $this->faculty, ['referral_id' => $referral->id, 'referral_number' => $referral->referral_number]);
        $this->notifications->caseEvent($event);
        $alert = SystemNotification::where('case_event_id', $event->id)->sole();
        $replacement = User::create(['name' => 'Sample Replacement', 'email' => 'replacement-office@example.test', 'institutional_id' => 'TEST-REPLACEMENT', 'password' => 'password123', 'role' => User::ROLE_GUIDANCE_SAO, 'account_status' => 'active']);
        $referral->update(['target_user_id' => $replacement->id]);
        $this->assertFalse(SystemNotification::visibleTo($this->guidance)->whereKey($alert->id)->exists());
        $this->actingAs($this->guidance)->post(route('notifications.read', $alert))->assertForbidden();
        $this->assertFalse($alert->fresh()->is_read);
    }

    public function test_case_reassignment_revokes_old_owner_alerts_but_preserves_the_students_inbox(): void
    {
        $this->notifications->requestSubmitted($this->case);
        $alert = SystemNotification::where('user_id', $this->faculty->id)->sole();
        $replacement = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $this->case->update(['assigned_user_id' => $replacement->id]);
        $this->case->request->update(['assigned_faculty_id' => $replacement->id]);
        $this->assertFalse(SystemNotification::visibleTo($this->faculty)->whereKey($alert->id)->exists());
        $this->assertSame(1, SystemNotification::visibleTo($this->student)->count());
        $this->actingAs($this->faculty)->post(route('notifications.read', $alert))->assertForbidden();
    }

    public function test_role_changes_and_inactive_accounts_hide_previously_delivered_alerts(): void
    {
        $this->notifications->accountChanged($this->faculty, 'password_changed', $this->faculty);
        $alert = SystemNotification::where('user_id', $this->faculty->id)->sole();
        $this->faculty->update(['role' => User::ROLE_DEAN]);
        $this->assertFalse(SystemNotification::visibleTo($this->faculty->fresh())->whereKey($alert->id)->exists());
        $this->actingAs($this->faculty->fresh())->post(route('notifications.read', $alert))->assertForbidden();
        $this->faculty->update(['role' => User::ROLE_FACULTY, 'account_status' => 'inactive']);
        $this->assertFalse(SystemNotification::visibleTo($this->faculty->fresh())->whereKey($alert->id)->exists());
    }

    public function test_only_the_recipient_can_mark_read_and_the_first_read_time_is_preserved(): void
    {
        $this->notifications->accountChanged($this->student, 'password_changed', $this->student);
        $alert = SystemNotification::where('user_id', $this->student->id)->sole();
        $this->actingAs($this->faculty)->post(route('notifications.read', $alert))->assertForbidden();
        $this->assertNull($alert->fresh()->read_at);
        $this->actingAs($this->student)->post(route('notifications.read', $alert))->assertRedirect();
        $this->assertTrue($alert->fresh()->is_read);
        $firstRead = $alert->fresh()->read_at->toDateTimeString();
        $this->travel(2)->minutes();
        $this->post(route('notifications.read', $alert))->assertRedirect();
        $this->assertSame($firstRead, $alert->fresh()->read_at->toDateTimeString());
    }

    public function test_unread_filter_excludes_read_and_other_users_alerts(): void
    {
        $this->notifications->accountChanged($this->student, 'password_changed', $this->student);
        $read = SystemNotification::where('user_id', $this->student->id)->sole();
        $read->update(['is_read' => true, 'read_at' => now()]);
        $this->travel(1)->minute();
        $this->notifications->accountChanged($this->student, 'profile_updated', $this->student);
        $this->notifications->accountChanged($this->faculty, 'profile_updated', $this->faculty);
        $unread = SystemNotification::where('user_id', $this->student->id)->where('is_read', false)->sole();
        $this->actingAs($this->student)->get(route('student.notifications.index', ['unread' => 1]))->assertOk()
            ->assertViewHas('notifications', fn ($items) => $items->pluck('id')->all() === [$unread->id]);
        $this->get(route('student.notifications.index'))->assertOk()
            ->assertViewHas('notifications', fn ($items) => $items->count() === 2);
    }

    public function test_mark_all_reads_only_visible_owned_alerts_and_preserves_previous_read_times(): void
    {
        $this->notifications->accountChanged($this->faculty, 'password_changed', $this->faculty);
        $read = SystemNotification::where('user_id', $this->faculty->id)->sole();
        $read->update(['is_read' => true, 'read_at' => now()]);
        $firstRead = $read->fresh()->read_at->toDateTimeString();
        $this->travel(2)->minutes();
        $this->notifications->accountChanged($this->faculty, 'profile_updated', $this->faculty);
        $visible = SystemNotification::where('user_id', $this->faculty->id)->where('is_read', false)->sole();
        $this->notifications->requestSubmitted($this->case);
        $revoked = SystemNotification::where('user_id', $this->faculty->id)->where('consultation_case_id', $this->case->id)->sole();
        $other = SystemNotification::where('user_id', $this->student->id)->sole();
        $this->case->update(['assigned_user_id' => User::where('email', 'faculty2@consulta.ai')->value('id')]);
        $this->actingAs($this->faculty)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertTrue($visible->fresh()->is_read);
        $this->assertFalse($revoked->fresh()->is_read);
        $this->assertFalse($other->fresh()->is_read);
        $this->assertSame($firstRead, $read->fresh()->read_at->toDateTimeString());
    }

    public function test_due_reminders_are_persisted_once_for_exact_student_and_provider(): void
    {
        $appointment = $this->appointment();
        $this->assertSame(2, $this->notifications->sendDueReminders());
        $this->assertSame(0, $this->notifications->sendDueReminders());
        $alerts = $this->reminders($appointment)->get();
        $this->assertEqualsCanonicalizing([$this->student->id, $this->faculty->id], $alerts->pluck('user_id')->all());
        foreach ($alerts as $alert) {
            $this->assertNotNull($alert->delivered_at);
            $this->assertNull($alert->invalidated_at);
            $this->assertFalse($alert->is_read);
        }
    }

    #[DataProvider('excludedReminderStates')]
    public function test_reminders_exclude_ineligible_dates_appointments_and_closed_cases(string $appointmentStatus, string $caseStatus, int $minutes): void
    {
        $appointment = $this->appointment($appointmentStatus, $minutes);
        $this->case->update(['case_status' => $caseStatus]);
        $this->assertSame(0, $this->notifications->sendDueReminders());
        $this->assertSame(0, $this->reminders($appointment)->count());
    }

    public static function excludedReminderStates(): array
    {
        return [
            'outside window' => ['confirmed', 'appointment_confirmed', 1441],
            'starting now' => ['confirmed', 'appointment_confirmed', 0],
            'already started' => ['confirmed', 'appointment_confirmed', -1],
            'not confirmed' => ['pending_student_confirmation', 'scheduled', 60],
            'rescheduling' => ['reschedule_requested', 'reschedule_requested', 60],
            'cancelled appointment' => ['cancelled', 'in_progress', 60],
            'completed appointment' => ['completed', 'in_progress', 60],
            'no show' => ['no_show', 'awaiting_student', 60],
            'closed case' => ['confirmed', 'closed', 60],
            'resolved case' => ['confirmed', 'resolved', 60],
            'rejected case' => ['confirmed', 'rejected', 60],
            'cancelled case' => ['confirmed', 'cancelled', 60],
        ];
    }

    public function test_reminder_window_includes_exactly_twenty_four_hours_ahead(): void
    {
        $this->appointment('confirmed', 1440);
        $this->assertSame(2, $this->notifications->sendDueReminders());
    }

    public function test_inactive_and_reassigned_staff_never_receive_appointment_reminders(): void
    {
        $appointment = $this->appointment();
        $this->faculty->update(['account_status' => 'inactive']);
        $this->notifications->sendDueReminders();
        $this->assertFalse($this->reminders($appointment)->where('user_id', $this->faculty->id)->exists());
        $this->faculty->update(['account_status' => 'active']);
        $replacement = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $this->case->update(['assigned_user_id' => $replacement->id]);
        $this->case->request->update(['assigned_faculty_id' => $replacement->id]);
        $this->notifications->sendDueReminders();
        $this->assertFalse($this->reminders($appointment)->where('user_id', $this->faculty->id)->exists());
        $this->assertFalse($this->reminders($appointment)->where('user_id', $replacement->id)->exists());
    }

    public function test_rescheduling_invalidates_reminders_and_reconfirmation_creates_a_new_delivery_version(): void
    {
        $appointment = $this->appointment();
        $this->assertSame(2, $this->notifications->sendDueReminders());
        $oldIds = $this->reminders($appointment)->pluck('id')->all();
        app(CaseLifecycleService::class)->requestReschedule($appointment, $this->student, ['requested_date' => today()->addDays(3)->toDateString(), 'requested_time' => '14:00', 'reason' => 'An academic activity conflicts with the date.'], $appointment->fresh()->revision);
        $this->assertSame(2, SystemNotification::whereIn('id', $oldIds)->whereNotNull('invalidated_at')->count());
        $this->assertSame(0, SystemNotification::visibleTo($this->student)->whereIn('id', $oldIds)->count());
        $this->assertSame(0, $this->notifications->sendDueReminders());
        app(CaseLifecycleService::class)->rejectReschedule($appointment->fresh(), $this->faculty, 'The original date remains available.', $appointment->fresh()->revision);
        $this->travel(1)->minute();
        app(CaseLifecycleService::class)->confirm($appointment->fresh(), $this->student, $appointment->fresh()->revision);
        $this->assertSame(2, $this->notifications->sendDueReminders());
        $this->assertSame(0, $this->notifications->sendDueReminders());
        $this->assertSame(4, $this->reminders($appointment)->count());
        $this->assertSame(2, $this->reminders($appointment)->whereNull('invalidated_at')->count());
    }

    public function test_cancellation_invalidates_existing_reminders_and_notifies_only_the_provider(): void
    {
        $appointment = $this->appointment();
        $this->notifications->sendDueReminders();
        $oldIds = $this->reminders($appointment)->pluck('id')->all();
        app(CaseLifecycleService::class)->cancel($appointment, $this->student, 'PrivateCancellationFixture', $appointment->fresh()->revision);
        $this->assertSame(2, SystemNotification::whereIn('id', $oldIds)->whereNotNull('invalidated_at')->count());
        $this->assertSame(0, $this->notifications->sendDueReminders());
        $event = CaseEvent::where('event_type', 'appointment_cancelled')->sole();
        $alert = SystemNotification::where('case_event_id', $event->id)->sole();
        $this->assertSame($this->faculty->id, $alert->user_id);
        $this->assertStringNotContainsString('PrivateCancellationFixture', json_encode($alert->getAttributes()));
        $this->actingAs($this->student)->post(route('notifications.read', $oldIds[0]))->assertForbidden();
    }

    public function test_failed_notification_delivery_rolls_back_cancellation_and_its_case_event(): void
    {
        $appointment = $this->appointment();
        DB::statement("CREATE TRIGGER fail_notification BEFORE INSERT ON system_notifications BEGIN SELECT RAISE(ABORT, 'fixture delivery failure'); END");
        try {
            app(CaseLifecycleService::class)->cancel($appointment, $this->student, 'A cancellation used to verify atomic delivery.', $appointment->fresh()->revision);
            $this->fail('The isolated notification write must fail.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('fixture delivery failure', $exception->getMessage());
        }
        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->assertSame('appointment_confirmed', $this->case->fresh()->case_status);
        $this->assertSame('appointment_confirmed', $this->case->request->fresh()->request_status);
        $this->assertNull($appointment->fresh()->cancelled_at);
        $this->assertSame(0, CaseEvent::count());
        $this->assertSame(0, SystemNotification::count());
    }

    public function test_scheduled_reminder_command_is_callable_and_deduplicates_successive_runs(): void
    {
        $appointment = $this->appointment();
        $this->artisan('consulta:send-reminders')->assertExitCode(0);
        $this->assertSame(2, $this->reminders($appointment)->count());
        $this->artisan('consulta:send-reminders')->assertExitCode(0);
        $this->assertSame(2, $this->reminders($appointment)->count());
    }

    public function test_real_account_updates_deliver_alerts_without_storing_personal_values(): void
    {
        foreach (['student', 'faculty', 'dean', 'guidance', 'admin'] as $role) {
            $this->flushSession(); // Password changes belong to separate account sessions.
            $user = $this->{$role};
            $this->actingAs($user)->put(route('profile.update'), ['name' => 'PrivateProfileValueFixture'])->assertRedirect();
            $this->assertSame(1, SystemNotification::visibleTo($user)->count());
            $this->put(route('profile.password.update'), ['current_password' => 'password123',
                'password' => 'NewPrivatePassword123', 'password_confirmation' => 'NewPrivatePassword123'])->assertRedirect();
            $this->assertSame(2, SystemNotification::visibleTo($user)->count());
        }
        $stored = SystemNotification::all()->toJson();
        $this->assertStringNotContainsString('PrivateProfileValueFixture', $stored);
        $this->assertStringNotContainsString('NewPrivatePassword123', $stored);
    }

    public function test_student_cannot_open_a_reminder_after_its_provider_is_inactive_or_reassigned(): void
    {
        $appointment = $this->appointment();
        $this->notifications->sendDueReminders();
        $alert = $this->reminders($appointment)->where('user_id', $this->student->id)->sole();
        $this->faculty->update(['account_status' => 'inactive']);
        $this->assertFalse(SystemNotification::visibleTo($this->student)->whereKey($alert->id)->exists());
        $this->faculty->update(['account_status' => 'active']);
        $this->case->update(['assigned_user_id' => User::where('email', 'faculty2@consulta.ai')->value('id')]);
        $this->assertFalse(SystemNotification::visibleTo($this->student)->whereKey($alert->id)->exists());
        $this->actingAs($this->student)->post(route('notifications.read', $alert))->assertForbidden();
    }

    public function test_failed_delivery_rolls_back_a_password_update(): void
    {
        $original = $this->student->getRawOriginal('password');
        DB::statement("CREATE TRIGGER fail_notification BEFORE INSERT ON system_notifications BEGIN SELECT RAISE(ABORT, 'fixture delivery failure'); END");
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->student)->put(route('profile.password.update'), ['current_password' => 'password123',
                'password' => 'NewPrivatePassword123', 'password_confirmation' => 'NewPrivatePassword123']);
            $this->fail('Notification failure must roll back the account update.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('fixture delivery failure', $exception->getMessage());
        }
        $this->assertSame($original, $this->student->fresh()->getRawOriginal('password'));
        $this->assertSame(0, SystemNotification::count());
    }

    private function appointment(string $status = 'confirmed', int $minutesAhead = 60): AppointmentSchedule
    {
        $this->case->update(['case_status' => 'appointment_confirmed', 'closed_at' => null]);
        $this->case->request->update(['request_status' => 'appointment_confirmed', 'reviewed_at' => now(), 'reviewed_by' => $this->faculty->id]);
        $appointment = AppointmentSchedule::create([
            'consultation_case_id' => $this->case->id, 'meeting_number' => 1, 'student_id' => $this->student->id,
            'provider_user_id' => $this->faculty->id, 'proposed_by' => $this->faculty->id,
            'scheduled_start' => now()->addMinutes($minutesAhead), 'scheduled_end' => now()->addMinutes($minutesAhead + 30),
            'mode' => 'Face-to-face', 'location_or_link' => 'PrivateMeetingLocationFixture', 'status' => $status,
            'student_confirmed_at' => $status === 'confirmed' ? now()->subHour() : null,
        ]);
        $this->case->update(['current_appointment_id' => $appointment->id]);
        return $appointment;
    }

    private function event(string $type, User $actor, array $metadata = []): CaseEvent
    {
        return CaseEvent::create(['consultation_case_id' => $this->case->id, 'actor_user_id' => $actor->id,
            'event_type' => $type, 'label' => 'PrivateLabelFixture', 'reason' => 'PrivateReasonFixture',
            'visibility_scope' => 'case_team', 'metadata' => $metadata + ['private' => 'PrivateMetadataFixture'], 'occurred_at' => now()]);
    }

    private function referral(): Referral
    {
        return Referral::create(['referral_number' => 'RF-NOTIFICATION-001', 'consultation_case_id' => $this->case->id,
            'referred_by' => $this->faculty->id, 'target_role' => $this->guidance->role, 'target_user_id' => $this->guidance->id,
            'reason' => 'PrivateReferralFixture', 'minimum_necessary_summary' => 'PrivateReferralSummaryFixture', 'status' => 'pending', 'referred_at' => now()]);
    }

    private function reminders(AppointmentSchedule $appointment)
    {
        return SystemNotification::where('appointment_id', $appointment->id)->where('notification_type', 'appointment_reminder');
    }

    private function assertSafePath(?string $path): void
    {
        $this->assertNotNull($path);
        $this->assertStringStartsWith('/', $path);
        $this->assertFalse(str_starts_with($path, '//'));
        $this->assertNull(parse_url($path, PHP_URL_HOST));
    }
}
