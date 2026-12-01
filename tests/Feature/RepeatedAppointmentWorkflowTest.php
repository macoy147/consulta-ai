<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, ConsultationCase, ConsultationRequest, Referral, User};
use App\Services\{CaseLifecycleService, SmartSchedulingService};
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RepeatedAppointmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $faculty;
    private User $student;
    private ConsultationRequest $request;
    private ConsultationCase $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->faculty = User::where('email', 'faculty@consulta.ai')->sole();
        $this->student = User::where('email', 'student@consulta.ai')->sole();
        $this->request = ConsultationRequest::where('request_number', 'CR-DEMO-001')->sole();
        $this->approveIntakeFixture($this->request);
        $this->request->update(['request_status'=>'faculty_review', 'reviewed_at'=>now(),
            'reviewed_by'=>$this->faculty->id, 'faculty_note'=>'Original request note.']);
        $this->case = $this->request->consultationCase;
    }

    private function signIn(User $user): void
    {
        $this->flushSession();
        $this->actingAs($user);
    }

    private function finishFirst(): AppointmentSchedule
    {
        $service = app(SmartSchedulingService::class);
        $key = $service->recommendSlots($this->request->fresh())->first()->key;
        $first = $service->propose($this->request->fresh(), $key, $this->faculty, 'Original request note.', 0, 0);
        app(CaseLifecycleService::class)->confirm($first, $this->student, $first->revision);
        $first->refresh();
        $this->travelTo($first->scheduled_end->copy()->addMinute());
        $this->signIn($this->faculty);
        $this->post(route('workflow.appointments.attendance', $first), [
            'outcome'=>'completed', 'reason'=>'First consultation completed.',
            'appointment_revision'=>$first->revision,
        ])->assertSessionHasNoErrors()->assertRedirect();
        return $first->fresh();
    }

    private function followUpData(AppointmentSchedule $head): array
    {
        return ['candidate_key'=>app(SmartSchedulingService::class)->recommendFollowUpSlots($this->request->fresh())->first()->key,
            'reason'=>'Review the agreed academic tasks.', 'appointment_revision'=>$head->revision,
            'current_appointment_id'=>$head->id];
    }

    private function proposeFollowUp(AppointmentSchedule $head): AppointmentSchedule
    {
        $this->signIn($this->faculty);
        $this->post(route('faculty.cases.appointments.store', $this->case), $this->followUpData($head))
            ->assertSessionHasNoErrors()->assertRedirect(route('faculty.cases.show', $this->case));
        return $this->case->fresh()->appointment;
    }

    public function test_follow_up_form_history_and_student_confirmation_preserve_first_meeting(): void
    {
        $first = $this->finishFirst();
        $before = $first->getRawOriginal();
        $this->get(route('faculty.cases.show', $this->case))->assertOk()
            ->assertSee('Schedule follow-up')->assertSee('name="current_appointment_id" value="'.$first->id.'"', false)
            ->assertSee('Meeting 1')->assertSee('Appointment history');
        $next = $this->proposeFollowUp($first);
        $this->assertSame(2, $next->meeting_number);
        $this->signIn($this->student);
        $this->get(route('student.cases.show', $this->case))->assertOk()
            ->assertSee('Meeting 1')->assertSee('Meeting 2')->assertDontSee('Propose follow-up')
            ->assertDontSee('Review the agreed academic tasks.');
        $page = $this->get(route('student.appointments.index'))->assertOk();
        $page->assertSee('data-appointment-id="'.$first->id.'"', false)
            ->assertSee('data-appointment-id="'.$next->id.'"', false)
            ->assertDontSee(route('student.appointments.confirm', $first), false)
            ->assertSee(route('student.appointments.confirm', $next), false);
        $this->post(route('student.appointments.confirm', $next), ['appointment_revision'=>$next->revision])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('confirmed', $next->fresh()->status);
        $this->assertSame($before, $first->fresh()->getRawOriginal());
        $this->assertSame('Original request note.', $this->request->fresh()->faculty_note);
        $this->assertSame(1, ConsultationRequest::count());
        $this->assertSame(1, ConsultationCase::count());
    }

    public function test_equal_revision_different_head_rejects_old_case_form_without_mutation(): void
    {
        $first = $this->finishFirst();
        $next = $this->proposeFollowUp($first);
        $next->update(['revision'=>$first->revision]);
        $before = $next->getRawOriginal();
        $this->patch(route('workflow.cases.update', $this->case), [
            'case_status'=>'closed', 'resolution_summary'=>'Reviewed all progress.',
            'appointment_revision'=>$first->revision, 'current_appointment_id'=>$first->id,
        ])->assertSessionHasErrors('current_appointment_id');
        $this->assertSame($before, $next->fresh()->getRawOriginal());
        $this->assertSame('scheduled', $this->case->fresh()->case_status);
        $this->post(route('faculty.cases.appointments.store', $this->case), $this->followUpData($first))
            ->assertSessionHasErrors('current_appointment_id');
        $this->assertSame(2, AppointmentSchedule::count());
    }

    public function test_follow_up_requires_current_identity_reason_and_available_candidate(): void
    {
        $first = $this->finishFirst();
        $valid = $this->followUpData($first);
        foreach (['current_appointment_id', 'appointment_revision', 'reason', 'candidate_key'] as $field) {
            $data = $valid;
            unset($data[$field]);
            $this->post(route('faculty.cases.appointments.store', $this->case), $data)->assertSessionHasErrors($field);
            $this->assertSame(1, AppointmentSchedule::count());
            $this->flushSession();
        }
        $this->post(route('faculty.cases.appointments.store', $this->case), array_replace($valid, ['candidate_key'=>'expired-slot']))->assertStatus(422);
        $this->assertSame(1, AppointmentSchedule::count());
    }

    public function test_limited_referral_cannot_view_meeting_history_or_propose(): void
    {
        $first = $this->finishFirst();
        $guidance = User::where('email', 'guidance@consulta.ai')->sole();
        Referral::create(['referral_number'=>'RF-HISTORY-SCOPE', 'consultation_case_id'=>$this->case->id,
            'referred_by'=>$this->faculty->id, 'target_role'=>$guidance->role, 'target_user_id'=>$guidance->id,
            'reason'=>'Private referral reason.', 'minimum_necessary_summary'=>'Only this referral summary is shared.',
            'status'=>'accepted', 'referred_at'=>now()]);
        $this->signIn($guidance);
        $this->get(route('guidance.cases.show', $this->case))->assertOk()->assertSee('Only this referral summary is shared.')
            ->assertDontSee('Appointment history')->assertDontSee('Meeting 1')->assertDontSee('Propose follow-up');
        $this->post(route('faculty.cases.appointments.store', $this->case), $this->followUpData($first))->assertForbidden();
        $this->signIn(User::where('email', 'faculty2@consulta.ai')->sole());
        $this->get(route('faculty.cases.show', $this->case))->assertForbidden();
        $this->post(route('faculty.cases.appointments.store', $this->case), $this->followUpData($first))->assertForbidden();
        $this->assertSame(1, AppointmentSchedule::count());
    }

    public function test_initial_proposal_requires_explicit_zero_head_and_terminal_reopen_requires_identity(): void
    {
        $this->signIn($this->faculty);
        $key = app(SmartSchedulingService::class)->recommendSlots($this->request->fresh())->first()->key;
        $this->post(route('faculty.requests.propose', $this->request), ['candidate_key'=>$key, 'appointment_revision'=>0])
            ->assertSessionHasErrors('current_appointment_id');
        $this->assertSame(0, AppointmentSchedule::count());
        $this->flushSession();
        $this->post(route('faculty.requests.propose', $this->request), [
            'candidate_key'=>$key, 'appointment_revision'=>0, 'current_appointment_id'=>0,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $head = $this->case->fresh()->appointment;
        $this->patch(route('workflow.cases.update', $this->case), [
            'case_status'=>'closed', 'resolution_summary'=>'The student no longer needs this meeting.',
            'appointment_revision'=>$head->revision, 'current_appointment_id'=>$head->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $head->refresh();
        $this->post(route('workflow.cases.reopen', $this->case), ['reason'=>'New support is needed.'])
            ->assertSessionHasErrors(['current_appointment_id', 'appointment_revision']);
        $this->assertSame('closed', $this->case->fresh()->case_status);
        $this->flushSession();
        $this->post(route('workflow.cases.reopen', $this->case), [
            'reason'=>'New support is needed.', 'appointment_revision'=>$head->revision, 'current_appointment_id'=>$head->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('in_progress', $this->case->fresh()->case_status);
        $this->assertSame($head->id, $this->case->fresh()->current_appointment_id);
        $this->get(route('faculty.cases.show', $this->case))->assertOk()->assertSee('Schedule follow-up');
    }
}
