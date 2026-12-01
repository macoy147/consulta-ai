<?php

namespace Tests\Feature;

use App\Models\{ConcernCategory, ConsultationRequest, HitlRecord, Referral, User};
use App\Services\{AuditService, ConsultationRequestService, HitlReviewService};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HitlEnforcementTest extends TestCase
{
    use RefreshDatabase;
    private ConsultationRequest $record;
    private User $faculty;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_DATABASE') !== ':memory:') throw new \RuntimeException('Isolated in-memory tests only.');
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-09-21 04:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->record = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
        $this->faculty = $this->record->faculty;
        $this->actingAs($this->faculty);
    }

    protected function tearDown(): void { $this->travelBack(); parent::tearDown(); }
    private function revision(): string
    {
        $record = $this->record->fresh();
        return app(HitlReviewService::class)->revision($record, $record->consultationCase);
    }
    private function approve(): void
    {
        $this->post(route('faculty.requests.accept', $this->record), ['assessment_revision' => $this->revision()])->assertSessionHasNoErrors();
    }
    private function referral(array $extra = []): array
    {
        return $extra + ['target_role' => User::ROLE_GUIDANCE_SAO,
            'target_user_id' => User::where('email', 'guidance@consulta.ai')->value('id'),
            'reason' => 'Fictional specialist handoff requested.', 'minimum_necessary_summary' => 'Fictional minimum necessary context.'];
    }
    private function transition(string $status): array
    {
        return ['case_status' => $status, 'resolution_summary' => 'Fictional authorized case disposition.', 'appointment_revision' => 0, 'current_appointment_id' => 0];
    }

    public function test_submission_delivers_intake_without_validating_any_suggested_value(): void
    {
        $student = User::where('email', 'student@consulta.ai')->firstOrFail();
        $record = app(ConsultationRequestService::class)->submit($student, [
            'concern_title' => 'Fictional emergency personal support',
            'concern_description' => 'I need personal support for a fictional immediate danger and family problem.',
            'preferred_mode' => 'Either', 'privacy_acknowledgment' => true, 'priority' => 'Low',
        ]);
        $this->assertNull($record->priority); $this->assertNull($record->concern_category_id);
        $this->assertNull($record->consultationCase->priority);
        $this->assertSame('Urgent', $record->triageLog->suggested_priority);
        $this->assertSame('pending', $record->triageLog->review_status);
        $this->assertTrue($record->faculty->isGuidanceSao());
        $this->assertFalse($record->routingDecisions()->sole()->is_final);
        $this->assertNull($record->routingDecisions()->sole()->validated_by);
        $this->assertDatabaseHas('system_notifications', ['user_id' => $record->assigned_faculty_id]);
        $this->actingAs($record->faculty)->get(route('guidance.cases.show', $record->consultationCase))
            ->assertOk()->assertSee('Pending review')->assertSee('Urgent');
    }

    public function test_pending_high_suggestion_remains_visible_in_attention_filter_without_becoming_validated(): void
    {
        $record = app(ConsultationRequestService::class)->submit($this->record->student, [
            'study_load_item_id'=>$this->record->study_load_item_id, 'concern_title'=>'Urgent academic project clarification',
            'concern_description'=>'I need urgent clarification about the required academic project output.',
            'preferred_mode'=>'Either','privacy_acknowledgment'=>true]);
        $this->assertNull($record->priority); $this->assertSame('High', $record->triageLog->suggested_priority);
        $this->get(route('faculty.queue.index', ['priority'=>'High']))->assertOk()->assertSee($record->request_number)
            ->assertSee('Suggested')->assertSee('Pending review');
        $this->assertNull($record->fresh()->validatedPriority());
    }

    public static function formalStates(): array { return array_map(fn ($state) => [$state], ['in_progress', 'awaiting_student', 'resolved', 'closed', 'rejected']); }
    #[DataProvider('formalStates')]
    public function test_pending_assessment_blocks_every_ordinary_generic_transition(string $status): void
    {
        $before = $this->record->consultationCase->getAttributes();
        $this->patch(route('workflow.cases.update', $this->record->consultationCase), $this->transition($status))->assertSessionHasErrors('case_status');
        $this->assertSame($before, $this->record->fresh()->consultationCase->getAttributes());
        $this->assertSame(0, HitlRecord::count());
    }

    public function test_approval_validates_values_and_appends_route_without_rewriting_intake_evidence(): void
    {
        $assessment = $this->record->triageLog;
        $route = $this->record->routingDecisions()->sole(); $routeBefore = $route->getAttributes();
        $this->approve(); $fresh = $this->record->fresh();
        $this->assertSame($assessment->suggested_priority, $fresh->validatedPriority());
        $this->assertSame($assessment->suggested_category_id, $fresh->concern_category_id);
        $this->assertSame($routeBefore, $route->fresh()->getAttributes());
        $human = $fresh->routingDecisions()->where('routing_method', 'human_validated')->sole();
        $this->assertTrue($human->is_final); $this->assertSame($this->faculty->id, $human->validated_by);
        $history = HitlRecord::sole(); $this->assertSame('accepted', $history->payload['decision']);
        $this->assertSame($assessment->suggested_priority, data_get($history->payload, 'evidence.initial.suggested_priority'));
        $this->patch(route('workflow.cases.update', $fresh->consultationCase), $this->transition('closed'))->assertSessionHasNoErrors();
        $this->assertSame('closed', $fresh->consultationCase->fresh()->case_status);
    }

    public function test_override_requires_reason_and_records_suggestion_separately_from_human_values(): void
    {
        $input = ['assessment_revision' => $this->revision(), 'concern_category_id' => ConcernCategory::where('category_code', 'academic_advising')->value('id'), 'priority' => 'High'];
        $this->post(route('faculty.requests.review', $this->record), $input)->assertSessionHasErrors('review_notes');
        $this->post(route('faculty.requests.review', $this->record), $input + ['review_notes' => 'Fictional reviewed academic circumstances.'])->assertSessionHasNoErrors();
        $fresh = $this->record->fresh(); $this->assertSame('High', $fresh->priority);
        $this->assertSame('Normal', $fresh->triageLog->suggested_priority);
        $this->assertSame($this->faculty->id, $fresh->triageLog->reviewed_by);
        $this->assertSame('modified', HitlRecord::sole()->payload['decision']);
        $this->get(route('faculty.queue.index'))->assertOk()->assertSee('High');
    }

    public function test_rejection_is_an_explicit_disposition_without_approving_tags_or_routing(): void
    {
        $beforeRoutes = $this->record->routingDecisions()->count();
        $this->post(route('faculty.requests.reject', $this->record), ['assessment_revision' => $this->revision(), 'reason' => 'Fictional request rejected after owner review.'])->assertSessionHasNoErrors();
        $fresh = $this->record->fresh();
        $this->assertSame('rejected', $fresh->triageLog->review_status); $this->assertSame('rejected', $fresh->consultationCase->case_status);
        $this->assertNull($fresh->validatedPriority());
        $this->assertSame($beforeRoutes, $fresh->routingDecisions()->count());
        $this->assertFalse(HitlRecord::sole()->payload['route']['validated']);
        $this->get(route('faculty.requests.show', $fresh))->assertOk()->assertSee('No priority approved.')
            ->assertDontSee('Official priority: Moderate.');
    }

    public function test_stale_missing_and_duplicate_reviews_cannot_change_decisions(): void
    {
        $stale = $this->revision(); $this->record->update(['concern_description' => 'Fictional concern changed after the review form was opened.']);
        $this->post(route('faculty.requests.accept', $this->record), ['assessment_revision' => $stale])->assertStatus(409);
        $this->post(route('faculty.requests.accept', $this->record))->assertSessionHasErrors('assessment_revision');
        $this->approve(); $decision = HitlRecord::sole()->getAttributes();
        $this->post(route('faculty.requests.accept', $this->record), ['assessment_revision' => $this->revision()])->assertStatus(409);
        $this->assertSame($decision, HitlRecord::sole()->getAttributes());
    }

    public function test_ordinary_referral_is_blocked_until_review_and_then_uses_explicit_staff_action(): void
    {
        $url = route('workflow.cases.referrals.store', $this->record->consultationCase);
        $this->post($url, $this->referral())->assertSessionHasErrors('referral'); $this->assertSame(0, Referral::count());
        $this->approve(); $this->post($url, $this->referral())->assertSessionHasNoErrors();
        $this->assertSame($this->faculty->id, Referral::sole()->referred_by);
    }

    public function test_limited_referral_view_shares_validated_priority_without_original_concern_or_evidence(): void
    {
        $this->approve();
        $this->post(route('workflow.cases.referrals.store', $this->record->consultationCase), $this->referral())->assertSessionHasNoErrors();
        $recipient = Referral::sole()->targetUser;
        $this->actingAs($recipient)->get(route('guidance.cases.show', $this->record->consultationCase))
            ->assertOk()->assertSee('Validated priority')->assertSee('Moderate')->assertSee('Fictional minimum necessary context.')
            ->assertDontSee($this->record->concern_description)->assertDontSee('Automatically suggested category')
            ->assertDontSee('Intake recipient to confirm')->assertDontSee('Update case');
    }

    public function test_safety_handoff_is_scoped_audited_and_never_approves_pending_tags(): void
    {
        $url = route('workflow.cases.referrals.store', $this->record->consultationCase);
        $data = $this->referral(['safety_exception' => true, 'safety_reason' => 'Fictional immediate assistance requires a specialist handoff.',
            'safety_procedure' => 'Fictional institutional procedure S-1', 'assessment_revision' => $this->revision()]);
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertStatus(409);
        $referral = Referral::sole(); $fresh = $this->record->fresh();
        $this->assertSame('pending', $fresh->triageLog->review_status); $this->assertNull($fresh->validatedPriority());
        $history = HitlRecord::sole(); $this->assertSame($referral->referral_number, data_get($history->payload, 'action.referral_number'));
        $this->assertFalse($history->payload['category_priority_approved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'case.safety_exception_recorded', 'actor_user_id' => $this->faculty->id]);
        $this->actingAs($referral->targetUser)->patch(route('workflow.referrals.update', $referral), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame(1, HitlRecord::where('kind', 'safety_handoff_response')->count());
        $this->patch(route('workflow.referrals.update', $referral), ['status' => 'resolved'])->assertSessionHasErrors('status');
        $this->actingAs($this->faculty)->patch(route('workflow.cases.update', $fresh->consultationCase), $this->transition('closed'))->assertSessionHasErrors('case_status');
        $this->get(route('faculty.requests.show', $fresh))->assertOk()->assertSee('Accept automated suggestion');
    }

    public function test_safety_exception_requires_current_revision_reason_procedure_and_case_authority(): void
    {
        $url = route('workflow.cases.referrals.store', $this->record->consultationCase);
        $this->post($url, $this->referral(['safety_exception' => true]))->assertSessionHasErrors(['safety_reason', 'safety_procedure', 'assessment_revision']);
        $valid = $this->referral(['safety_exception' => true, 'safety_reason' => 'Fictional immediate safety assistance.', 'safety_procedure' => 'Fictional procedure S-1', 'assessment_revision' => $this->revision()]);
        $this->record->update(['concern_title' => 'Fictional changed concern title']);
        $this->post($url, $valid)->assertStatus(409);
        $valid['assessment_revision'] = $this->revision();
        $other = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $this->actingAs($other)->post($url, $valid)->assertForbidden();
        $this->assertSame(0, HitlRecord::count()); $this->assertSame(0, Referral::count());
    }

    public function test_authorized_department_manager_can_help_when_intake_owner_is_inactive_without_approving_tags(): void
    {
        $this->faculty->update(['account_status' => 'inactive']);
        $dean = User::where('email', 'dean@consulta.ai')->firstOrFail();
        $this->actingAs($dean)->post(route('workflow.cases.referrals.store', $this->record->consultationCase),
            $this->referral(['safety_exception' => true, 'safety_reason' => 'Fictional immediate assistance while the owner is unavailable.',
                'safety_procedure' => 'Fictional institutional procedure S-1', 'assessment_revision' => $this->revision()]))->assertSessionHasNoErrors();
        $this->assertSame($dean->id, HitlRecord::sole()->actor_user_id);
        $this->assertSame('pending', $this->record->fresh()->triageLog->review_status);
    }

    #[DataProvider('unauthorizedRoles')]
    public function test_other_roles_cannot_validate_or_use_safety_disposition(string $email): void
    {
        $this->actingAs(User::where('email', $email.'@consulta.ai')->firstOrFail());
        $this->post(route('faculty.requests.accept', $this->record), ['assessment_revision' => $this->revision()])->assertForbidden();
        $this->assertSame(0, HitlRecord::count());
    }
    public static function unauthorizedRoles(): array { return [['student'], ['admin'], ['guidance'], ['faculty2']]; }

    public function test_history_is_encrypted_and_database_guards_refuse_mutation_or_replacement(): void
    {
        $this->approve(); $history = HitlRecord::sole(); $raw = DB::table('hitl_records')->where('id', $history->id)->first();
        $this->assertStringNotContainsString('Faculty accepted', $raw->payload);
        foreach (['update', 'delete', 'replace'] as $action) {
            try {
                if ($action === 'update') DB::table('hitl_records')->where('id', $history->id)->update(['kind' => 'tampered']);
                elseif ($action === 'delete') DB::table('hitl_records')->where('id', $history->id)->delete();
                else DB::statement('INSERT OR REPLACE INTO hitl_records (id, consultation_request_id, actor_user_id, kind, input_sha256, payload, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', array_values((array) $raw));
                $this->fail('History mutation must fail.');
            } catch (\Illuminate\Database\QueryException) {}
            $this->assertSame((array) $raw, (array) DB::table('hitl_records')->where('id', $history->id)->first());
        }
    }

    public function test_audit_failure_rolls_back_values_routing_and_history_together(): void
    {
        $revision = $this->revision(); $before = $this->record->fresh()->getAttributes();
        $this->mock(AuditService::class)->shouldReceive('log')->andThrow(new \RuntimeException('Fictional audit failure'));
        $this->withoutExceptionHandling();
        try { $this->post(route('faculty.requests.accept', $this->record), ['assessment_revision' => $revision]); $this->fail('Expected audit failure.'); }
        catch (\RuntimeException $error) { $this->assertSame('Fictional audit failure', $error->getMessage()); }
        $this->assertSame($before, $this->record->fresh()->getAttributes());
        $this->assertSame(0, HitlRecord::count());
        $this->assertSame(0, $this->record->routingDecisions()->where('routing_method', 'human_validated')->count());
    }

    public function test_recipient_eligibility_is_rechecked_inside_the_locked_referral_action(): void
    {
        $targetId = (int) $this->referral()['target_user_id'];
        $this->app->instance(\App\Services\CaseLifecycleService::class, new class($targetId) extends \App\Services\CaseLifecycleService {
            public function __construct(private readonly int $targetId) {}
            public function withLockedCase(\App\Models\ConsultationCase $case, callable $action, array $additionalParticipantIds = []): mixed
            {
                User::whereKey($this->targetId)->update(['account_status' => 'inactive']);
                return parent::withLockedCase($case, $action, $additionalParticipantIds);
            }
        });
        $this->postJson(route('workflow.cases.referrals.store', $this->record->consultationCase),
            $this->referral(['safety_exception'=>true, 'safety_reason'=>'Fictional immediate safety assistance.',
                'safety_procedure'=>'Fictional procedure S-1','assessment_revision'=>$this->revision()]))->assertUnprocessable();
        $this->assertSame(0, Referral::count()); $this->assertSame(0, HitlRecord::count());
    }

    public function test_safety_audit_failure_rolls_back_the_handoff_and_disposition(): void
    {
        $data = $this->referral(['safety_exception'=>true, 'safety_reason'=>'Fictional immediate safety assistance.',
            'safety_procedure'=>'Fictional procedure S-1','assessment_revision'=>$this->revision()]);
        $this->mock(AuditService::class)->shouldReceive('log')->andThrow(new \RuntimeException('Fictional safety audit failure'));
        $this->withoutExceptionHandling();
        try { $this->post(route('workflow.cases.referrals.store', $this->record->consultationCase), $data); $this->fail('Expected audit failure.'); }
        catch (\RuntimeException $error) { $this->assertSame('Fictional safety audit failure', $error->getMessage()); }
        $this->assertSame('open', $this->record->fresh()->consultationCase->case_status);
        $this->assertSame(0, Referral::count()); $this->assertSame(0, HitlRecord::count());
    }
}
