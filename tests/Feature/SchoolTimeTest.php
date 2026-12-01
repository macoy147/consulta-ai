<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AppointmentSchedule, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAvailability, StudyLoad, User};
use App\Services\{NotificationService, SmartSchedulingService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolTimeTest extends TestCase
{
    use RefreshDatabase;
    private User $student;
    private User $faculty;
    private ConsultationRequest $requestRecord;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-16 16:05:00', 'UTC')); // September 17, 00:05 in Manila.
        $this->seed(ConsultaDemoSeeder::class);
        $this->student = User::where('email', 'student@consulta.ai')->firstOrFail();
        $this->faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
        $this->requestRecord = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
    }

    public function test_existing_utc_appointment_keeps_its_instant_and_displays_the_local_date(): void
    {
        $appointment = $this->appointment('2026-09-16 16:30:00', '2026-09-16 17:00:00');
        $before = $appointment->getRawOriginal('scheduled_start');
        $this->assertSame('2026-09-17 00:30', SchoolTime::display($appointment->scheduled_start, 'Y-m-d H:i'));
        $this->assertSame('2026-09-17', $appointment->scheduled_date->toDateString());
        $this->assertSame('00:30:00', $appointment->start_time);
        $this->assertSame('UTC', $appointment->scheduled_start->timezoneName);
        $this->assertSame($before, $appointment->fresh()->getRawOriginal('scheduled_start'));
        $this->actingAs($this->student)->get(route('student.appointments.index'))->assertOk()
            ->assertSee('Philippine time (UTC+8)')->assertSee('Sep 17, 2026')->assertSee('12:30 AM');
    }

    public function test_local_midnight_candidate_is_saved_in_utc_and_old_utc_candidate_keys_are_rejected(): void
    {
        $this->window();
        $this->approveIntakeFixture($this->requestRecord);
        $this->requestRecord->update(['request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>$this->faculty->id,
            'preferred_date'=>'2026-09-17','preferred_time'=>'00:30']);
        $candidate = app(SmartSchedulingService::class)->recommendSlots($this->requestRecord->fresh())->first();
        $this->assertSame('2026-09-17 00:30', $candidate->start->format('Y-m-d H:i'));
        $this->assertSame('Asia/Manila', $candidate->start->timezoneName);
        $this->actingAs($this->faculty)->post(route('faculty.requests.propose', $this->requestRecord), ['current_appointment_id' => $this->requestRecord->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $this->requestRecord->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key'=>substr($candidate->key, 4)])->assertUnprocessable();
        $this->post(route('faculty.requests.propose', $this->requestRecord), ['current_appointment_id' => $this->requestRecord->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $this->requestRecord->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key'=>$candidate->key])->assertRedirect();
        $appointment = $this->requestRecord->fresh()->appointmentSchedule;
        $this->assertSame('2026-09-16 16:30:00', $appointment->getRawOriginal('scheduled_start'));
        $this->assertSame('2026-09-16 17:00:00', $appointment->getRawOriginal('scheduled_end'));
        $this->actingAs($this->student)->get(route('student.cases.show', $appointment->consultationCase))->assertOk()
            ->assertSee('2026-09-17 00:30')->assertSee('Philippine time (UTC+8)');
    }

    public function test_replacement_history_uses_the_local_date_and_time_for_both_schedules(): void
    {
        $this->window();
        $appointment = $this->appointment('2026-09-16 16:30:00', '2026-09-16 17:00:00');
        $this->approveIntakeFixture($this->requestRecord);
        $this->actingAs($this->student)->post(route('student.appointments.reschedule', $appointment), [
            'appointment_revision' => $appointment->fresh()->revision,
            'requested_date'=>'2026-09-17', 'requested_time'=>'01:00', 'reason'=>'A later sample meeting is needed.',
        ])->assertRedirect();
        $candidate = app(SmartSchedulingService::class)->recommendSlots($this->requestRecord->fresh())->first();
        $this->assertSame('2026-09-17 01:00', $candidate->start->format('Y-m-d H:i'));
        $this->actingAs($this->faculty)->post(route('faculty.requests.propose', $this->requestRecord), [
            'current_appointment_id' => $this->requestRecord->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $this->requestRecord->fresh()->appointmentSchedule?->revision ?? 0,
            'candidate_key'=>$candidate->key, 'faculty_note'=>'The later time is available.',
        ])->assertRedirect();
        $history = \App\Models\CaseEvent::where('event_type', 'appointment_replaced')->sole()->metadata;
        $this->assertSame('Asia/Manila', $history['schedule_timezone']);
        $this->assertSame('2026-09-17 00:30–01:00', $history['previous_schedule']);
        $this->assertSame('2026-09-17 01:00–01:30', $history['new_schedule']);
        $this->assertSame('2026-09-16 17:00:00', $appointment->fresh()->getRawOriginal('scheduled_start'));
        $this->actingAs($this->student)->get(route('student.cases.show', $appointment->consultationCase))->assertOk()
            ->assertSee('2026-09-17 00:30')->assertSee('2026-09-17 01:00')->assertSee('Philippine time (UTC+8)');
    }

    public function test_utc_bookings_block_equivalent_local_slots_but_allow_adjacent_slots(): void
    {
        $this->window();
        $other = $this->requestRecord->replicate();
        $other->request_number = 'CR-TIME-OTHER';
        $other->save();
        $otherCase = $this->requestRecord->consultationCase->replicate();
        $otherCase->case_number = 'CASE-TIME-OTHER';
        $otherCase->consultation_request_id = $other->id;
        $otherCase->save();
        $this->appointment('2026-09-16 16:30:00','2026-09-16 17:00:00',$otherCase);
        $candidates = app(SmartSchedulingService::class)->recommendSlots($this->requestRecord->fresh(), 50);
        $this->assertFalse($candidates->contains(fn($slot)=>$slot->start->format('Y-m-d H:i')==='2026-09-17 00:30'));
        $this->assertTrue($candidates->contains(fn($slot)=>$slot->start->format('Y-m-d H:i')==='2026-09-17 01:00'));
        $preview = app(SmartSchedulingService::class)->previewFacultySlots($this->faculty->id, 50);
        $this->assertSame('booked', $preview->firstWhere('start_time','00:30:00')->slot_status);
        $this->assertSame('available', $preview->firstWhere('start_time','01:00:00')->slot_status);
    }

    public function test_class_clocks_and_effective_dates_use_the_local_calendar(): void
    {
        $this->window();
        $offering = $this->requestRecord->studyLoadItem->classOffering;
        $offering->update(['status'=>'active','day_of_week'=>'Thursday','start_time'=>'00:30:00','end_time'=>'01:00:00']);
        $offering->meetings()->update(['day_of_week'=>'Thursday','start_time'=>'00:30:00','end_time'=>'01:00:00']);
        $slots = app(SmartSchedulingService::class)->recommendSlots($this->requestRecord->fresh(), 50);
        $this->assertFalse($slots->contains(fn($slot)=>$slot->start->format('H:i')==='00:30'));
        $this->assertTrue($slots->contains(fn($slot)=>$slot->start->format('H:i')==='01:00'));
        $this->assertTrue($slots->every(fn($slot)=>$slot->start->toDateString()==='2026-09-17'));
    }

    public function test_faculty_today_includes_the_previous_utc_date_and_excludes_next_local_midnight(): void
    {
        $appointment = $this->appointment('2026-09-16 16:30:00','2026-09-16 17:00:00');
        $this->actingAs($this->faculty)->get(route('faculty.dashboard'))->assertOk()->assertViewHas('todayAppointments',1);
        $appointment->update(['scheduled_start'=>'2026-09-17 16:00:00','scheduled_end'=>'2026-09-17 16:30:00']);
        $this->get(route('faculty.dashboard'))->assertOk()->assertViewHas('todayAppointments',0);
    }

    public function test_local_yesterday_is_rejected_for_request_and_reschedule_preferences(): void
    {
        $this->actingAs($this->student)->post(route('student.requests.store'), [
            'concern_title'=>'A sample subject question','concern_description'=>'Please help me review the sample project requirements.',
            'preferred_date'=>'2026-09-16','preferred_mode'=>'Either','privacy_acknowledgment'=>1,
        ])->assertSessionHasErrors('preferred_date');
        $appointment = $this->appointment('2026-09-16 17:00:00','2026-09-16 17:30:00');
        $this->post(route('student.appointments.reschedule',$appointment), [
            'appointment_revision' => $appointment->fresh()->revision,
            'requested_date'=>'2026-09-16','reason'=>'A different day is needed.',
        ])->assertSessionHasErrors('requested_date');
    }

    public function test_term_start_and_end_are_inclusive_local_dates(): void
    {
        $term = AcademicTerm::where('is_active',true)->firstOrFail();
        $term->update(['start_date'=>'2026-09-17','end_date'=>'2026-09-18']);
        $this->assertTrue(StudyLoad::currentVerified()->where('student_user_id',$this->student->id)->exists());
        $this->travelTo(Carbon::parse('2026-09-18 15:59:00','UTC'));
        $this->assertTrue(StudyLoad::currentVerified()->where('student_user_id',$this->student->id)->exists());
        $this->travelTo(Carbon::parse('2026-09-18 16:00:00','UTC'));
        $this->assertFalse(StudyLoad::currentVerified()->where('student_user_id',$this->student->id)->exists());
    }

    public function test_reminders_display_local_time_but_keep_utc_deduplication_and_delivery_instants(): void
    {
        $this->appointment('2026-09-16 17:00:00','2026-09-16 17:30:00');
        $service = app(NotificationService::class);
        $this->assertSame(2,$service->sendDueReminders());
        $this->assertSame(0,$service->sendDueReminders());
        $notice = \App\Models\SystemNotification::where('user_id',$this->student->id)->sole();
        $this->assertStringContainsString('Sep 17, 2026 1:00 AM Philippine time (UTC+8)', $notice->message);
        $this->assertSame('2026-09-16 16:05:00',$notice->getRawOriginal('delivered_at'));
        $this->actingAs($this->student)->get(route('student.notifications.index'))->assertOk()->assertSee('12:05:00 AM');
    }

    private function window(): void
    {
        FacultyAvailability::where('staff_user_id',$this->faculty->id)->delete();
        ClassOffering::query()->update(['status'=>'inactive']);
        FacultyAvailability::create(['staff_user_id'=>$this->faculty->id,'availability_type'=>'specific_date',
            'available_date'=>'2026-09-17','start_time'=>'00:30:00','end_time'=>'02:00:00','slot_duration_minutes'=>30,
            'mode'=>'Online','effective_from'=>'2026-09-17','effective_until'=>'2026-09-17','is_active'=>true]);
    }

    private function appointment(string $start, string $end, ?ConsultationCase $case=null): AppointmentSchedule
    {
        $case ??= $this->requestRecord->consultationCase;
        $case->update(['case_status'=>'appointment_confirmed']);
        $case->request->update(['request_status'=>'appointment_confirmed']);
        $appointment = AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>1,'student_id'=>$this->student->id,
            'provider_user_id'=>$this->faculty->id,'proposed_by'=>$this->faculty->id,
            'scheduled_start'=>$start,'scheduled_end'=>$end,'mode'=>'Online','status'=>'confirmed','student_confirmed_at'=>now()]);
        $case->update(['current_appointment_id'=>$appointment->id]);
        return $appointment;
    }
}
