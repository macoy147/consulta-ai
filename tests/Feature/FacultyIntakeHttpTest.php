<?php

namespace Tests\Feature;

use App\Models\{ConsultationRequest, FacultyAssignment, IntakeRoute, StudyLoad, StudyLoadItem, StudentAdviserAssignment, SystemNotification, User};
use App\Services\FacultyConsultationRequestService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FacultyIntakeHttpTest extends TestCase
{
    use RefreshDatabase;
    private ConsultationRequest $original;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        $this->original = ConsultationRequest::where('request_number', 'CR-DEMO-001')->sole();

    }
    private function identity(string $context = 'class'): array
    {
        return ['student_id' => $this->original->student_id, 'context' => $context]
            + ($context === 'class' ? ['study_load_item_id' => $this->original->study_load_item_id] : []);
    }
    private function payload(string $context = 'class'): array
    {
        $data = $this->identity($context);
        $selected = app(FacultyConsultationRequestService::class)->selection($this->original->faculty, $data['student_id'], $context, $data['study_load_item_id'] ?? null);
        return $data + ['context_version' => $selected['context_version'], 'concern_title' => 'Fictional learning progress',
            'concern_description' => 'Please discuss the fictional course learning requirements together.', 'student_visibility_acknowledgment' => '1'];
    }
    private function selectionUrl(array $override = []): string { return route('faculty.requests.selection', array_replace($this->identity(), $override)); }
    private function createUrl(array $override = []): string
    {
        return route('faculty.requests.create', array_replace(['context' => 'class', 'class_offering_id' => $this->original->studyLoadItem->class_offering_id], $override));
    }
    private function snapshot(): array
    {
        return collect(['consultation_requests','consultation_cases','routing_decisions','ai_assessments','case_events','system_notifications','audit_logs'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    public function test_static_routes_select_only_current_class_students_without_database_writes(): void
    {
        $before = $this->snapshot();
        $this->actingAs($this->original->faculty)->get(route('faculty.requests.create'))->assertOk()->assertSee('Find eligible students')
            ->assertDontSee('No eligible students found.');
        $page = $this->get($this->createUrl())->assertOk()->assertSee($this->original->student->name)->assertSee(route('faculty.requests.selection', ['context' => 'class', 'student_id' => $this->original->student_id, 'study_load_item_id' => $this->original->study_load_item_id]));
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $selection = $this->get($this->selectionUrl())->assertOk()->assertSee('Faculty concern')->assertSee('name="context_version"', false)
            ->assertSee('I confirm this academic concern may be shared with the student.')->assertDontSee('privacy_acknowledgment');
        $this->assertStringContainsString('no-store', $selection->headers->get('Cache-Control'));
        $this->assertSame($before, $this->snapshot());
        $this->get(route('faculty.queue.index'))->assertOk()->assertSee(route('faculty.requests.create'), false);
    }

    public function test_real_submission_keeps_author_origin_review_and_student_confirmation_boundaries(): void
    {
        $payload = $this->payload();
        $this->actingAs($this->original->faculty)->post(route('faculty.requests.store'), $payload)->assertSessionHasNoErrors();
        $record = ConsultationRequest::where('initiation_source', 'faculty')->sole();
        $this->assertSame('submitted', $record->request_status); $this->assertNull($record->reviewed_at);
        $this->assertSame(0, $record->appointments()->count());
        $this->get(route('faculty.requests.show', $record))->assertOk()->assertSee('Initiated by Faculty')->assertSee('Faculty concern')->assertSee('Accept automated suggestion')
            ->assertDontSee('Preferred schedule')->assertDontSee('Propose appointment');
        $this->actingAs($record->student)->get(route('student.requests.show', $record))->assertOk()->assertSee('Initiated by Faculty')
            ->assertSee($payload['concern_description'])->assertSee($record->initiatedBy->name)->assertDontSee('Accept automated suggestion');
        $notice = SystemNotification::where('user_id', $record->student_id)->where('consultation_case_id', $record->consultationCase->id)->sole();
        $this->assertSame('Consultation initiated', $notice->title);
        $this->actingAs($record->faculty)->post(route('faculty.requests.propose', $record), ['candidate_key' => 'not-reviewed', 'current_appointment_id' => 0, 'appointment_revision' => 0])
            ->assertStatus(422);
        $this->assertSame(0, $record->appointments()->count());
        $this->post(route('faculty.requests.accept', $record), ['assessment_revision' => $this->assessmentRevision($record), 'clarification_id' => 0, 'clarification_revision' => 0])->assertSessionHasNoErrors();
        $this->assertNotNull($record->fresh()->reviewed_at);
        $this->assertSame('faculty_review', $record->fresh()->request_status);
        $this->assertSame('faculty', $record->fresh()->initiation_source);
    }

    public function test_guests_other_roles_and_unrelated_faculty_cannot_list_select_or_submit(): void
    {
        $payload = $this->payload(); $before = $this->snapshot();
        $this->get($this->createUrl())->assertRedirect(route('login'));
        foreach (['student', 'admin', 'dean', 'guidance'] as $prefix) {
            $actor = User::where('email', $prefix.'@consulta.ai')->firstOrFail();
            $this->actingAs($actor)->get($this->createUrl())->assertForbidden();
            $this->get($this->selectionUrl())->assertForbidden();
            $this->post(route('faculty.requests.store'), $payload)->assertForbidden();
        }
        $other = User::where('email', 'faculty2@consulta.ai')->sole();
        $this->actingAs($other)->get($this->createUrl())->assertForbidden();
        $this->get($this->selectionUrl())->assertForbidden();
        $this->post(route('faculty.requests.store'), $payload)->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_lookup_is_paginated_and_excludes_unrelated_students_even_when_searched_by_exact_name(): void
    {
        $load = $this->original->studyLoadItem->studyLoad;
        for ($i=0; $i<22; $i++) {
            $student = User::factory()->create(['role' => 'student', 'account_status' => 'active', 'name' => 'Fictional eligible '.str_pad((string)$i, 2, '0', STR_PAD_LEFT)]);
            $copy = $load->replicate(); $copy->student_user_id = $student->id; $copy->save();
            $item = $this->original->studyLoadItem->replicate(); $item->study_load_id = $copy->id; $item->save();
        }
        $unrelated = User::factory()->create(['role' => 'student', 'account_status' => 'active', 'name' => 'Unrelated private student']);
        $before = $this->snapshot();
        $this->actingAs($this->original->faculty)->get($this->createUrl())->assertOk()->assertSee('Fictional eligible 00')->assertDontSee('Fictional eligible 21')->assertSee('page=2', false);
        $this->get($this->createUrl(['page' => 2]))->assertOk()->assertSee('Fictional eligible 21')->assertDontSee('Fictional eligible 00');
        $this->get($this->createUrl(['search' => $unrelated->name]))->assertOk()->assertSee('No eligible students found.')->assertDontSee('Select<span', false);
        $this->get($this->selectionUrl(['student_id' => $unrelated->id]))->assertRedirect()->assertSessionHasErrors('context');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_advising_requires_explicit_current_assignment_and_enabled_channel(): void
    {
        $faculty = $this->original->faculty;
        $this->actingAs($faculty)->get($this->selectionUrl(['context' => 'advising', 'study_load_item_id' => null]))->assertForbidden();
        StudentAdviserAssignment::create(['student_user_id' => $this->original->student_id, 'academic_term_id' => $this->original->academic_term_id,
            'mode' => 'assigned', 'faculty_user_id' => $faculty->id, 'revision' => 1]);
        $this->get($this->createUrl(['context' => 'advising']))->assertOk()->assertSee('My assigned advisees')->assertSee($this->original->student->name);
        $this->get($this->selectionUrl(['context' => 'advising', 'study_load_item_id' => null]))->assertOk()->assertSee('Assigned advisee');
        $payload = $this->payload('advising');
        IntakeRoute::where('route_code', 'faculty_adviser')->update(['mode' => 'disabled']);
        $before = $this->snapshot();
        $this->post(route('faculty.requests.store'), $payload)->assertRedirect(route('faculty.requests.create'))->assertSessionHasErrors();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_failed_form_retains_only_its_own_text_and_cannot_restore_into_another_context(): void
    {
        $payload = $this->payload(); unset($payload['student_visibility_acknowledgment']);
        $this->actingAs($this->original->faculty)->post(route('faculty.requests.store'), $payload)->assertRedirect($this->selectionUrl())
            ->assertSessionHasErrors('student_visibility_acknowledgment')->assertSessionHasInput('concern_description', $payload['concern_description']);
        $old = session()->getOldInput();
        $this->assertArrayNotHasKey('context_version', $old); $this->assertArrayNotHasKey('student_id', $old);
        $this->get($this->selectionUrl())->assertOk()->assertSee($payload['concern_description']);
        StudentAdviserAssignment::create(['student_user_id' => $this->original->student_id, 'academic_term_id' => $this->original->academic_term_id,
            'mode' => 'assigned', 'faculty_user_id' => $this->original->assigned_faculty_id, 'revision' => 1]);
        $this->withSession(['_old_input' => $old])->get($this->selectionUrl(['context' => 'advising', 'study_load_item_id' => null]))
            ->assertOk()->assertDontSee($payload['concern_description']);
    }

    public function test_stale_enrollment_requires_refreshed_selection_and_forged_origin_fields_are_rejected(): void
    {
        $payload = $this->payload(); $before = $this->snapshot();
        $this->original->studyLoadItem->studyLoad->increment('enrollment_revision');
        $this->actingAs($this->original->faculty)->post(route('faculty.requests.store'), $payload)
            ->assertSessionHasErrors('context_version')->assertSessionHasInput('concern_title', $payload['concern_title']);
        $this->assertSame($before, $this->snapshot());
        $this->post(route('faculty.requests.store'), $this->payload() + ['initiation_source' => 'student', 'initiated_by' => $this->original->student_id])
            ->assertSessionHasErrors('consultation');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_current_authority_is_rechecked_after_selection_and_legacy_source_is_not_inferred(): void
    {
        $this->actingAs($this->original->faculty)->get(route('faculty.requests.show', $this->original))->assertOk()->assertSee('Origin not recorded');
        $payload = $this->payload(); $before = $this->snapshot();
        FacultyAssignment::where('class_offering_id', $this->original->studyLoadItem->class_offering_id)->update(['is_active' => false]);
        $this->post(route('faculty.requests.store'), $payload)->assertForbidden();
        $this->get($this->selectionUrl())->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }
}
