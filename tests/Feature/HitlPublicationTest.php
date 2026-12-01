<?php

namespace Tests\Feature;

use App\Models\{ConsultationRequest, User};
use App\Services\{ActionPlanService, ConsultationRequestService, GuidanceIntakeReviewService, OfficeRecordService};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HitlPublicationTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_DATABASE') !== ':memory:') throw new \RuntimeException('In-memory tests only.');
        parent::setUp(); $this->seed(ConsultaDemoSeeder::class);
    }

    public function test_action_plan_can_be_drafted_but_requires_review_before_publication(): void
    {
        $request = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
        $service = app(ActionPlanService::class);
        $plan = $service->createDraft($request->consultationCase, $request->faculty, ['title' => 'Fictional manual plan',
            'items' => [['text' => 'Fictional next step discussed by staff.', 'due_on' => today()->addDays(2)->toDateString()]]]);
        try { $service->publish($plan, $request->faculty, 1); $this->fail('Pending assessment cannot publish an intervention.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('case_status', $error->errors()); }
        $this->assertSame('draft', $plan->fresh()->status);
        $this->approveIntakeFixture($request);
        $this->assertSame('published', $service->publish($plan, $request->faculty, 1)->status);
    }

    public function test_office_draft_remains_available_but_publication_requires_explicit_review(): void
    {
        $student = User::where('email', 'student@consulta.ai')->firstOrFail();
        $request = app(ConsultationRequestService::class)->submit($student, ['concern_title' => 'Fictional personal support concern',
            'concern_description' => 'I need personal support with a fictional family problem affecting my studies.',
            'preferred_mode' => 'Either', 'privacy_acknowledgment' => true]);
        $owner = $request->faculty; $case = $request->consultationCase; $service = app(OfficeRecordService::class);
        $record = $service->createDraft($case, $owner, ['record_type' => 'guidance_intervention', 'title' => 'Fictional support documentation',
            'outcome' => 'support_provided', 'recorded_on' => today()->toDateString(), 'private_details' => 'Fictional immediate assistance documented privately.']);
        try { $service->publish($record, $owner, 1); $this->fail('Pending assessment cannot publish an ordinary intervention.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('case_status', $error->errors()); }
        $review = app(GuidanceIntakeReviewService::class); $context = $review->forCase($case->fresh(), $owner);
        $review->review($case, $owner, ['decision' => 'accepted', 'priority' => $request->triageLog->suggested_priority, 'assessment_revision' => $context['revision']]);
        $this->assertSame('completed', $service->publish($record, $owner, 1)->status);
    }
}
