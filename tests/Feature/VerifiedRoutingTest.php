<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AppointmentSchedule;
use App\Models\ClassOffering;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\FacultyAssignment;
use App\Models\StudyLoad;
use App\Models\StudyLoadItem;
use App\Models\User;
use App\Services\SmartSchedulingService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VerifiedRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
    }

    private function student(): User { return User::where('email', 'student@consulta.ai')->firstOrFail(); }
    private function item(): StudyLoadItem { return StudyLoadItem::whereHas('studyLoad', fn ($q) => $q->where('student_user_id', $this->student()->id))->firstOrFail(); }
    private function payload(?StudyLoadItem $item = null): array
    {
        return ['study_load_item_id' => $item?->id, 'concern_title' => 'Review the project outline',
            'concern_description' => 'Please help me review the outline for our class project.',
            'preferred_mode' => 'Either', 'privacy_acknowledgment' => '1'];
    }

    public static function invalidEnrollmentCases(): array
    {
        return array_map(fn ($value) => [$value], ['unverified', 'unofficial', 'inactive_term', 'expired_term', 'dropped', 'inactive_class', 'inactive_subject', 'missing_teacher', 'inactive_teacher', 'ambiguous_teacher', 'wrong_term']);
    }

    #[DataProvider('invalidEnrollmentCases')]
    public function test_invalid_academic_records_cannot_route_to_a_fallback_teacher(string $reason): void
    {
        $item = $this->item();
        $load = $item->studyLoad;
        $offering = $item->classOffering;
        switch ($reason) {
            case 'unverified': $load->update(['verified_at' => null]); break;
            case 'unofficial': $load->update(['enrollment_status' => 'pending']); break;
            case 'inactive_term': $load->term->update(['is_active' => false]); break;
            case 'expired_term': $load->term->update(['end_date' => today()->subDay()]); break;
            case 'dropped': $item->update(['enrollment_status' => 'dropped']); break;
            case 'inactive_class': $offering->update(['status' => 'inactive']); break;
            case 'inactive_subject': $offering->subject->update(['is_active' => false]); break;
            case 'missing_teacher': $offering->facultyAssignments()->update(['is_active' => false]); break;
            case 'inactive_teacher': $offering->activeFacultyAssignment->faculty->update(['account_status' => 'inactive']); break;
            case 'ambiguous_teacher': FacultyAssignment::create(['class_offering_id' => $offering->id, 'faculty_user_id' => User::where('email', 'faculty2@consulta.ai')->value('id'), 'is_active' => true]); break;
            case 'wrong_term':
                $other = AcademicTerm::create(['term_name' => 'Other term', 'academic_year' => '2025-2026', 'semester' => 'First Semester', 'start_date' => today()->subYear(), 'end_date' => today()->subMonth(), 'is_active' => false]);
                $offering->update(['academic_term_id' => $other->id]);
                break;
        }
        $before = ConsultationRequest::count();
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload($item))->assertSessionHasErrors('study_load_item_id');
        $this->assertSame($before, ConsultationRequest::count());
    }

    public function test_another_students_subject_is_forbidden(): void
    {
        $other = StudyLoadItem::whereHas('studyLoad', fn ($q) => $q->where('student_user_id', '!=', $this->student()->id))->firstOrFail();
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload($other))->assertForbidden();
    }

    public function test_wrong_term_items_are_hidden_from_current_study_load_and_request_choices(): void
    {
        $item = $this->item();
        $other = AcademicTerm::create(['term_name' => 'Archived fixture', 'academic_year' => '2025-2026', 'semester' => 'First Semester', 'start_date' => today()->subYear(), 'end_date' => today()->subMonth(), 'is_active' => false]);
        $item->classOffering->update(['academic_term_id' => $other->id]);
        foreach (['student.study-load', 'student.requests.create'] as $route) {
            $this->actingAs($this->student())->get(route($route))->assertOk()->assertViewHas('studyLoad', fn ($load) => !$load->items->contains('id', $item->id));
        }
    }

    public function test_review_cannot_reopen_finished_or_scheduled_requests_and_keeps_case_priority_in_sync(): void
    {
        $request = ConsultationRequest::firstOrFail();
        $this->actingAs($request->faculty);
        $data = ['assessment_revision' => $this->assessmentRevision($request), 'concern_category_id' => $request->concern_category_id, 'priority' => 'High', 'review_notes' => 'Verified academic concern needs prompt follow-up.'];
        foreach (['completed', 'cancelled', 'rejected', 'schedule_proposed', 'appointment_confirmed', 'reschedule_requested'] as $status) {
            $request->update(['request_status' => $status]);
            $this->post(route('faculty.requests.accept', $request), ['assessment_revision' => $this->assessmentRevision($request)])->assertUnprocessable();
            $this->post(route('faculty.requests.review', $request), $data)->assertUnprocessable();
            $this->post(route('faculty.requests.reject', $request), ['assessment_revision' => $this->assessmentRevision($request), 'reason' => 'Recorded reason'])->assertUnprocessable();
            $this->assertSame($status, $request->fresh()->request_status);
        }
        $this->travel(2)->seconds(); // Exercise the updated_at boundary deterministically.
        $request->update(['request_status' => 'submitted']);
        $welfare = \App\Models\ConcernCategory::where('category_code', 'student_welfare')->value('id');
        $this->post(route('faculty.requests.review', $request), array_replace($data, ['concern_category_id' => $welfare]))->assertSessionHasErrors('concern_category_id');
        // The simulated status changes invalidate the earlier HITL fingerprint, even
        // when restoring submitted. A current form must bind the new updated_at value.
        $data['assessment_revision'] = $this->assessmentRevision($request);
        $this->post(route('faculty.requests.review', $request), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('High', $request->fresh()->priority);
        $this->assertSame('High', $request->consultationCase->fresh()->priority);
    }

    public function test_expired_and_future_availability_windows_do_not_appear_in_preview_or_recommendations(): void
    {
        $request = ConsultationRequest::firstOrFail();
        $scheduler = app(SmartSchedulingService::class);
        $this->assertNotEmpty($scheduler->previewFacultySlots($request->assigned_faculty_id));
        \App\Models\FacultyAvailability::where('staff_user_id', $request->assigned_faculty_id)->update(['effective_until' => today()->subDay()]);
        $this->assertEmpty($scheduler->previewFacultySlots($request->assigned_faculty_id));
        $this->assertEmpty($scheduler->recommendSlots($request));
        \App\Models\FacultyAvailability::where('staff_user_id', $request->assigned_faculty_id)->update(['effective_from' => today()->addMonths(2), 'effective_until' => null]);
        $this->assertEmpty($scheduler->previewFacultySlots($request->assigned_faculty_id));
        $this->assertEmpty($scheduler->recommendSlots($request));
    }

    public function test_unverified_load_is_not_offered_as_verified_data(): void
    {
        $this->item()->studyLoad->update(['verified_at' => null]);
        foreach (['student.study-load', 'student.requests.create'] as $route) {
            $this->actingAs($this->student())->get(route($route))->assertOk()->assertViewHas('studyLoad', null);
        }
    }

    public function test_welfare_and_policy_intake_reach_the_correct_office_and_not_the_faculty_queue(): void
    {
        foreach ([['Personal support request', 'I need personal support with a family problem affecting my studies.', User::ROLE_GUIDANCE_SAO],
            ['Policy exception request', 'I would like a policy exception reviewed by the dean.', User::ROLE_DEAN]] as [$title, $description, $role]) {
            $this->actingAs($this->student())->post(route('student.requests.store'), array_replace($this->payload(), ['concern_title' => $title, 'concern_description' => $description]))->assertSessionHasNoErrors();
            $request = ConsultationRequest::where('concern_title', $title)->firstOrFail();
            $this->assertSame($role, $request->faculty->role);
            $this->assertSame($role, $request->consultationCase->assigned_role);
            $this->assertSame($role, $request->routingDecisions->first()->target_role);
            $this->actingAs($request->faculty)->get(route(($role === User::ROLE_DEAN ? 'dean' : 'guidance').'.cases.show', $request->consultationCase))->assertOk()->assertSee($title);
            $faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
            $this->actingAs($faculty)->get(route('faculty.queue.index'))->assertDontSee($title);
            $this->actingAs($faculty)->get(route('faculty.requests.show', $request))->assertForbidden();
        }
    }

    public function test_missing_or_ambiguous_intake_recipient_does_not_pick_an_arbitrary_account(): void
    {
        $adviser = User::where('position_title', 'Faculty Adviser')->firstOrFail();
        $adviser->update(['account_status' => 'inactive']);
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload())->assertSessionHasErrors('concern_description');
        $guidance = User::where('role', User::ROLE_GUIDANCE_SAO)->firstOrFail();
        $second = $guidance->replicate();
        $second->fill(['email' => 'second-office@example.test', 'institutional_id' => 'OFFICE-TEST-2'])->save();
        $this->post(route('student.requests.store'), array_replace($this->payload(), ['concern_title' => 'Personal support request']))->assertSessionHasErrors('concern_description');
    }

    public function test_legacy_welfare_record_is_hidden_from_faculty_even_if_it_was_assigned_to_them(): void
    {
        $request = ConsultationRequest::firstOrFail();
        $request->update(['concern_category_id' => \App\Models\ConcernCategory::where('category_code', 'student_welfare')->value('id')]);
        $faculty = $request->faculty;
        foreach (['faculty.dashboard', 'faculty.queue.index', 'faculty.notifications.index'] as $route) {
            $this->actingAs($faculty)->get(route($route))->assertOk()->assertDontSee($request->concern_title);
        }
        $this->get(route('faculty.requests.show', $request))->assertForbidden();
        $this->post(route('faculty.requests.accept', $request), ['assessment_revision' => $this->assessmentRevision($request)])->assertForbidden();
        $this->post(route('faculty.requests.propose', $request), ['current_appointment_id' => $request->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $request->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key' => '1|202609171300'])->assertForbidden();
    }

    public function test_archived_class_meetings_do_not_block_current_slots(): void
    {
        $request = ConsultationRequest::firstOrFail();
        $scheduler = app(SmartSchedulingService::class);
        $slot = $scheduler->recommendSlots($request, 100)->first();
        $this->assertNotNull($slot);
        $history = AcademicTerm::create(['term_name' => 'Archived term', 'academic_year' => '2025-2026', 'semester' => 'First Semester', 'start_date' => today()->subYear(), 'end_date' => today()->subMonth(), 'is_active' => false]);
        $class = ClassOffering::create(['academic_term_id' => $history->id, 'subject_id' => $this->item()->classOffering->subject_id, 'edp_code' => 'ARCHIVED-01', 'day_of_week' => $slot->start->format('l'), 'start_time' => $slot->start->format('H:i:s'), 'end_time' => $slot->end->format('H:i:s'), 'status' => 'active']);
        $class->meetings()->create($class->only(['day_of_week','start_time','end_time']) + ['position'=>1,'delivery_mode'=>'Face-to-face']);
        FacultyAssignment::create(['class_offering_id' => $class->id, 'faculty_user_id' => $request->assigned_faculty_id, 'is_active' => true]);
        $this->assertNotNull($scheduler->recommendSlots($request->fresh(), 100)->firstWhere('key', $slot->key));
        $class->update(['academic_term_id' => $request->academic_term_id]);
        $this->assertNull($scheduler->recommendSlots($request->fresh(), 100)->firstWhere('key', $slot->key));
    }

    public function test_reschedule_recommendations_use_the_new_requested_date_and_time(): void
    {
        $request = ConsultationRequest::firstOrFail();
        $this->approveIntakeFixture($request);
        $scheduler = app(SmartSchedulingService::class);
        $slots = $scheduler->recommendSlots($request->fresh(), 100);
        $original = $slots->first();
        $desired = $slots->first(fn ($slot) => $slot->start->toDateString() !== $original->start->toDateString());
        $this->assertNotNull($desired);
        $appointment = $scheduler->propose($request->fresh(), $original->key, $request->faculty, null, $request->fresh()->appointmentSchedule?->revision ?? 0, $request->fresh()->consultationCase?->current_appointment_id ?? 0);
        $scheduler->requestReschedule($appointment, $this->student(), ['requested_date' => $desired->start->toDateString(), 'requested_time' => $desired->start->format('H:i'), 'reason' => 'A required activity overlaps the original time.'], $appointment->fresh()->revision);
        $next = $scheduler->recommendSlots($request->fresh(), 100)->first();
        $this->assertSame($desired->start->toDateTimeString(), $next->start->toDateTimeString());
    }

    public function test_a_stale_slot_cannot_double_book_a_provider_or_reschedule_a_closed_request(): void
    {
        $first = ConsultationRequest::firstOrFail();
        $this->approveIntakeFixture($first);
        $second = $first->replicate();
        $second->fill(['request_number' => 'CR-SECOND', 'student_id' => User::where('email', 'student2@consulta.ai')->value('id'), 'study_load_item_id' => null])->save();
        ConsultationCase::create(['case_number' => 'CASE-SECOND', 'consultation_request_id' => $second->id, 'student_id' => $second->student_id, 'assigned_user_id' => $second->assigned_faculty_id, 'assigned_role' => User::ROLE_FACULTY, 'case_status' => 'open', 'priority' => 'Normal', 'opened_at' => now()]);
        $scheduler = app(SmartSchedulingService::class);
        $slot = $scheduler->recommendSlots($first, 100)->first();
        $this->assertNotNull($scheduler->recommendSlots($second, 100)->firstWhere('key', $slot->key));
        $scheduler->propose($first->fresh(), $slot->key, $first->faculty, null, $first->fresh()->appointmentSchedule?->revision ?? 0, $first->fresh()->consultationCase?->current_appointment_id ?? 0);
        $this->actingAs($second->faculty)->post(route('faculty.requests.propose', $second), ['current_appointment_id' => $second->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $second->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key' => $slot->key])->assertUnprocessable();
        $this->assertSame(1, AppointmentSchedule::count());
        $second->update(['request_status' => 'completed']);
        $remaining = $scheduler->recommendSlots($second->fresh(), 100)->first();
        $this->post(route('faculty.requests.propose', $second), ['current_appointment_id' => $second->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $second->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key' => $remaining->key])->assertUnprocessable();
        $this->assertSame(1, AppointmentSchedule::count());
    }
}
