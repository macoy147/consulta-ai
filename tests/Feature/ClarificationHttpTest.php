<?php

namespace Tests\Feature;

use App\Models\{ConsultationRequest, RequestClarification, SystemNotification, User};
use App\Services\{ClarificationService, ConcernReviewService};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClarificationHttpTest extends TestCase
{
    use RefreshDatabase;

    private ConsultationRequest $record;
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        $this->record = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
    }

    private function url(string $action, ?RequestClarification $round = null): string
    {
        return route(($action === 'reply' ? 'student' : 'faculty').'.requests.clarifications.'.$action,
            $round ? [$this->record, $round] : $this->record);
    }
    private function ask(): RequestClarification
    {
        return app(ClarificationService::class)->ask($this->record, $this->record->faculty,
            ['text' => 'Which fictional project requirement needs clarification?', 'expected_clarification_id' => 0, 'revision' => 0]);
    }
    private function answer(RequestClarification $round): void
    {
        app(ClarificationService::class)->reply($this->record, $round, $this->record->student,
            ['text' => 'I need clarification about the fictional output format.', 'revision' => 1]);
    }
    private function snapshot(): array
    {
        return collect(['consultation_requests', 'consultation_cases', 'appointments', 'ai_assessments'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    public function test_complete_http_exchange_preserves_parents_then_allows_current_review_and_links_notices(): void
    {
        $before = $this->snapshot();
        $facultyPage = route('faculty.requests.show', $this->record);
        $studentPage = route('student.requests.show', $this->record);
        $this->actingAs($this->record->faculty)->get($facultyPage)->assertOk()->assertSee('id="clarification-ask-form"', false);
        $this->post($this->url('ask'), ['text' => 'Which fictional topic needs more explanation?', 'expected_clarification_id' => 0, 'revision' => 0])
            ->assertRedirect($facultyPage)->assertSessionHasNoErrors();
        $round = RequestClarification::sole();
        $this->assertSame($before, $this->snapshot());
        $this->get(route('faculty.queue.index'))->assertOk()->assertSee('Awaiting response')->assertDontSee($round->question);
        $this->get($facultyPage)->assertOk()->assertSee('Awaiting response')->assertSee('id="clarification-cancel-form"', false)
            ->assertDontSee('id="concern-ai-review"', false)->assertDontSee('Accept automated suggestion');
        $this->actingAs($this->record->student)->get($studentPage)->assertOk()->assertSee('id="clarification-reply-form"', false);
        $this->get(route('student.requests.index'))->assertOk()->assertSee('Awaiting response')->assertDontSee($round->question);
        $notice = SystemNotification::where('notification_type', 'clarification')->sole();
        $this->assertSame(parse_url($studentPage, PHP_URL_PATH).'#request-clarifications', $notice->actionPath());
        $this->post($this->url('reply', $round), ['text' => 'I need help with the fictional final output.', 'revision' => 1])
            ->assertRedirect($studentPage)->assertSessionHasNoErrors();
        $this->assertSame($before, $this->snapshot());
        $this->actingAs($this->record->faculty)->get($facultyPage)->assertOk()->assertSee('I need help with the fictional final output.')
            ->assertSee('Accept automated suggestion');
        $notice = SystemNotification::where('notification_type', 'clarification')->whereNull('invalidated_at')->sole();
        $this->assertSame(parse_url($facultyPage, PHP_URL_PATH).'#request-clarifications', $notice->actionPath());
        $this->post(route('faculty.requests.accept', $this->record), ['assessment_revision' => $this->assessmentRevision($this->record), 'clarification_id' => $round->id, 'clarification_revision' => 2])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($this->record->fresh()->reviewed_at);
        $this->assertSame('answered', $round->fresh()->status);
    }

    public function test_pending_question_blocks_review_rejection_ai_schedule_and_case_status_changes(): void
    {
        $round = $this->ask(); $before = $this->snapshot();
        $this->actingAs($this->record->faculty);
        $tokens = ['assessment_revision' => $this->assessmentRevision($this->record), 'clarification_id' => $round->id, 'clarification_revision' => 1];
        $review = ['concern_category_id' => $this->record->concern_category_id, 'priority' => 'Normal', 'review_notes' => 'A checked fictional decision.'];
        foreach (['accept' => [], 'review' => $review, 'reject' => ['reason' => 'A fictional rejection reason.']] as $action => $payload) {
            $this->post(route('faculty.requests.'.$action, $this->record), $payload+$tokens)->assertSessionHasErrors('clarification');
        }
        $this->mock(ConcernReviewService::class)->shouldNotReceive('analyze');
        $this->postJson(route('faculty.requests.analyze', $this->record))->assertStatus(409)->assertJsonMissingPath('sentiment');
        $this->post(route('faculty.requests.propose', $this->record), ['candidate_key' => 'unavailable', 'appointment_revision' => 0, 'current_appointment_id' => 0])
            ->assertSessionHasErrors('clarification');
        foreach (['in_progress', 'resolved', 'rejected'] as $status) {
            $this->patch(route('workflow.cases.update', $this->record->consultationCase), ['case_status' => $status,
                'resolution_summary' => 'A fictional closure reason.', 'appointment_revision' => 0, 'current_appointment_id' => 0])
                ->assertSessionHasErrors('clarification');
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('awaiting_response', $round->fresh()->status);
    }

    public function test_an_answered_round_invalidates_all_old_review_forms_even_without_pending_question(): void
    {
        $round = $this->ask(); $this->answer($round); $before = $this->snapshot();
        $this->actingAs($this->record->faculty);
        foreach (['accept' => [], 'review' => ['concern_category_id' => $this->record->concern_category_id, 'priority' => 'Normal', 'review_notes' => 'An older fictional review.'],
            'reject' => ['reason' => 'An older fictional rejection.']] as $action => $payload) {
            $this->post(route('faculty.requests.'.$action, $this->record), $payload + ['assessment_revision' => $this->assessmentRevision($this->record)])->assertSessionHasErrors('revision');
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_ai_result_is_discarded_if_question_is_asked_and_answered_during_analysis(): void
    {
        $this->mock(ConcernReviewService::class)->shouldReceive('analyze')->once()->andReturnUsing(function () {
            $round = $this->ask(); $this->answer($round);
            return ['sentiment' => 'must not return stale inference'];
        });
        $this->actingAs($this->record->faculty)->postJson(route('faculty.requests.analyze', $this->record))
            ->assertStatus(409)->assertHeader('Cache-Control', 'no-store, private')->assertJsonMissingPath('sentiment');
        $this->assertNull($this->record->fresh()->reviewed_at);
    }

    public function test_guest_wrong_roles_other_student_and_unassigned_faculty_cannot_mutate_or_read_text(): void
    {
        $this->post($this->url('ask'))->assertRedirect(route('login'));
        $round = $this->ask();
        foreach (['admin', 'dean', 'guidance', 'faculty2'] as $role) {
            $actor = User::where('email', $role.'@consulta.ai')->firstOrFail();
            $this->actingAs($actor)->get(route('faculty.requests.show', $this->record))->assertForbidden()->assertDontSee($round->question);
            $this->post($this->url('ask'), ['text' => 'A forged private question.', 'expected_clarification_id' => 0, 'revision' => 0])->assertForbidden();
            $this->post($this->url('reply', $round), ['text' => 'A forged private reply.', 'revision' => 1])->assertForbidden();
        }
        $other = User::where('role', 'student')->whereKeyNot($this->record->student_id)->firstOrFail();
        $this->actingAs($other)->get(route('student.requests.show', $this->record))->assertForbidden()->assertDontSee($round->question);
        $this->post($this->url('reply', $round), ['text' => 'A forged private reply.', 'revision' => 1])->assertForbidden();
        $this->assertSame('awaiting_response', $round->fresh()->status);
    }

    public function test_invalid_input_is_bounded_and_only_redisplayed_in_the_same_form(): void
    {
        $this->actingAs($this->record->faculty)->post($this->url('ask'), ['text' => str_repeat('A', 3001), 'expected_clarification_id' => 0, 'revision' => 0])
            ->assertSessionHasErrors('text')->assertSessionHas('_old_input.text', str_repeat('A', 2000))
            ->assertSessionMissing('_old_input.expected_clarification_id');
        $this->get(route('faculty.requests.show', $this->record))->assertOk();
        $this->post($this->url('ask'), ['text' => ['bad'], 'expected_clarification_id' => 0, 'revision' => 0])
            ->assertSessionHasErrors('text')->assertSessionHas('_old_input.text', '');
        $this->get(route('faculty.requests.show', $this->record))->assertOk();
        $this->post($this->url('ask'), ['text' => 'A valid fictional question.', 'expected_clarification_id' => 0, 'revision' => 0, 'student_id' => $this->record->student_id])
            ->assertSessionHasErrors('clarification');
        $this->assertSame(0, RequestClarification::count());
    }

    public function test_stale_answer_is_not_carried_to_a_new_question_and_markup_is_escaped(): void
    {
        $first = $this->ask();
        app(ClarificationService::class)->cancel($this->record, $first, $this->record->faculty, ['reason' => 'The fictional topic has changed.', 'revision' => 1]);
        $second = app(ClarificationService::class)->ask($this->record, $this->record->faculty,
            ['text' => '<script>alert("fictional")</script> Which other requirement?', 'expected_clarification_id' => $first->id, 'revision' => 2]);
        $this->actingAs($this->record->student)->post($this->url('reply', $first), ['text' => 'OLD_ANSWER_MUST_NOT_MOVE', 'revision' => 1])
            ->assertSessionHasErrors('revision');
        $this->get(route('student.requests.show', $this->record))->assertOk()->assertDontSee('OLD_ANSWER_MUST_NOT_MOVE')
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("fictional")</script>', false);
        $this->assertNull($second->fresh()->response);
    }

    public function test_reasoned_cancel_keeps_history_and_requires_new_head_before_next_question(): void
    {
        $round = $this->ask(); $before = $this->snapshot();
        $this->actingAs($this->record->faculty)->post($this->url('cancel', $round), ['reason' => 'The original concern is sufficient.', 'revision' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $round->fresh()->status);
        $this->assertSame($before, $this->snapshot());
        $this->post($this->url('ask'), ['text' => 'Another fictional question.', 'expected_clarification_id' => 0, 'revision' => 0])->assertSessionHasErrors('revision');
        $this->post($this->url('ask'), ['text' => 'Another fictional question.', 'expected_clarification_id' => $round->id, 'revision' => 2])->assertSessionHasNoErrors();
        $this->assertSame(2, RequestClarification::count());
    }

    public function test_review_rechecks_faculty_eligibility_at_the_locked_boundary(): void
    {
        $before = $this->snapshot();
        $faculty = $this->record->faculty;
        $this->app->instance(\App\Services\CaseLifecycleService::class, new class($faculty->id) extends \App\Services\CaseLifecycleService {
            public function __construct(private readonly int $facultyId) {}
            public function withLockedCase(\App\Models\ConsultationCase $case, callable $action, array $additionalParticipantIds = []): mixed
            {
                User::whereKey($this->facultyId)->update(['account_status' => 'inactive']);
                return parent::withLockedCase($case, $action, $additionalParticipantIds);
            }
        });
        foreach (['accept' => [], 'review' => ['concern_category_id' => $this->record->concern_category_id, 'priority' => 'Normal', 'review_notes' => 'A fictional review decision.'],
            'reject' => ['reason' => 'A fictional rejection decision.']] as $action => $payload) {
            $faculty->update(['account_status' => 'active']);
            $this->actingAs($faculty)->post(route('faculty.requests.'.$action, $this->record), $payload + ['assessment_revision' => $this->assessmentRevision($this->record)])->assertForbidden();
            $this->assertSame('inactive', $faculty->fresh()->account_status);
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_completed_exchange_remains_readable_after_an_authorized_policy_category_review(): void
    {
        $round = $this->ask(); $this->answer($round);
        $question = $round->question; $answer = $round->fresh()->response;
        $policyId = \App\Models\ConcernCategory::where('category_code', 'policy_exception')->value('id');
        $this->actingAs($this->record->faculty)->post(route('faculty.requests.review', $this->record), ['assessment_revision' => $this->assessmentRevision($this->record),
            'concern_category_id' => $policyId, 'priority' => 'Normal', 'review_notes' => 'Review this academic policy question.',
            'clarification_id' => $round->id, 'clarification_revision' => 2,
        ])->assertSessionHasNoErrors();
        $this->assertSame($policyId, $this->record->fresh()->concern_category_id);
        foreach ([$this->record->faculty, $this->record->student] as $actor) {
            $this->actingAs($actor)->get(route(($actor->isStudent() ? 'student' : 'faculty').'.requests.show', $this->record))
                ->assertOk()->assertSee($question)->assertSee($answer)->assertDontSee('id="clarification-ask-form"', false)
                ->assertDontSee('id="clarification-reply-form"', false);
        }
        $this->assertSame('answered', $round->fresh()->status);
        $this->record->update(['request_type' => 'policy']);
        $this->actingAs($this->record->student)->get(route('student.requests.show', $this->record))
            ->assertOk()->assertDontSee($question)->assertDontSee($answer);
    }
}
