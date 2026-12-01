<?php

namespace Tests\Feature;

use App\Models\AppointmentSchedule;
use App\Models\ConcernCategory;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\User;
use App\Services\ConcernModelReader;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

class ConcernAnalysisHistoryTest extends TestCase
{
    use RefreshDatabase;

    private ConsultationRequest $requestRecord;
    private User $faculty;
    private array $modelResult;
    private int $historyNumber = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 04:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->requestRecord = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
        $this->faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
        $this->modelResult = [
            'engine' => 'local_transformers', 'models' => ConcernModelReader::MODELS, 'truncated' => false,
            'classification' => ['category_code' => 'subject_consultation', 'score' => 0.88, 'scores' => [
                'subject_consultation' => 0.88, 'academic_advising' => 0.03, 'policy_exception' => 0.03,
                'student_welfare' => 0.03, 'general_consultation' => 0.03,
            ]],
            'sentiment' => ['label' => 'positive', 'score' => 0.8, 'scores' => ['negative' => 0.1, 'neutral' => 0.1, 'positive' => 0.8]],
        ];
        Process::preventStrayProcesses();
        $this->mock(ConcernModelReader::class, function (MockInterface $mock): void {
            $mock->shouldReceive('analyze')
                ->with($this->requestRecord->concern_title, $this->requestRecord->concern_description)
                ->andReturnUsing(fn () => $this->modelResult);
        });
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_negative_sentiment_without_history_cannot_make_low_or_normal_priority_high_or_urgent(): void
    {
        $this->negativeSentiment();
        foreach (['Low' => 15, 'Normal' => 35] as $priority => $score) {
            $this->requestRecord->update(['priority' => $priority]);
        $this->requestRecord->triageLog->update(['suggested_priority' => $priority]);
            $response = $this->analyze()->assertJsonPath('priority.label', $priority)->assertJsonPath('priority.score', $score);
            $this->assertCount(2, $response->json('priority.factors'));
            $this->assertSame($priority, $this->requestRecord->fresh()->priority);
        }
    }

    public function test_guidance_and_other_faculty_history_cannot_influence_or_reveal_the_priority_preview(): void
    {
        $before = $this->analyze()->json('priority');
        $guidance = User::where('email', 'guidance@consulta.ai')->firstOrFail();
        $otherFaculty = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $this->history($guidance, 'open', 2, 'no_show');
        $this->history($otherFaculty, 'open', 3, 'no_show');
        // Even an academic-role assignment must not reveal a welfare-category record.
        $this->history($this->faculty, 'open', 4, 'no_show', categoryCode: 'student_welfare');

        $response = $this->analyze();
        $this->assertSame($before, $response->json('priority'));
        $response->assertJsonPath('priority.score', 20)->assertJsonPath('priority.label', 'Normal');
    }

    public function test_same_faculty_history_for_another_student_does_not_change_this_students_priority(): void
    {
        $otherStudent = User::where('email', 'student2@consulta.ai')->firstOrFail();
        $this->history($this->faculty, 'open', 2, 'no_show', $otherStudent);
        $this->history($this->faculty, 'open', 3, 'no_show', $otherStudent);

        $response = $this->analyze()->assertJsonPath('priority.score', 20)->assertJsonPath('priority.label', 'Normal');
        $this->assertCount(1, $response->json('priority.factors'));
    }

    public function test_an_accessible_recent_unresolved_case_contributes_without_inventing_a_missed_appointment(): void
    {
        $this->history($this->faculty, 'open', 3);
        $response = $this->analyze()->assertJsonPath('priority.score', 35)->assertJsonPath('priority.label', 'Normal');
        $this->assertSame([
            'Review baseline: Moderate (20 points).',
            'Another accessible case is unresolved (+15).',
        ], $response->json('priority.factors'));
    }

    public function test_a_recent_missed_appointment_contributes_even_when_its_accessible_case_is_closed(): void
    {
        $this->history($this->faculty, 'closed', 4, 'no_show');
        $response = $this->analyze()->assertJsonPath('priority.score', 40)->assertJsonPath('priority.label', 'Normal');
        $this->assertSame([
            'Review baseline: Moderate (20 points).',
            'A recent accessible appointment was missed (+20).',
        ], $response->json('priority.factors'));
    }

    public function test_two_accessible_recent_closed_cases_contribute_recurrence_without_unresolved_or_missed_factors(): void
    {
        $this->history($this->faculty, 'closed', 5, 'completed');
        $this->history($this->faculty, 'resolved', 6, 'completed');
        $response = $this->analyze()->assertJsonPath('priority.score', 30)->assertJsonPath('priority.label', 'Normal');
        $this->assertSame([
            'Review baseline: Moderate (20 points).',
            'Two or more recent accessible cases (+10).',
        ], $response->json('priority.factors'));
    }

    public function test_combined_accessible_history_can_suggest_high_but_does_not_create_urgent_or_change_records(): void
    {
        $this->negativeSentiment();
        $this->history($this->faculty, 'open', 7, 'no_show');
        $this->history($this->faculty, 'closed', 8, 'completed');
        $response = $this->analyze()->assertJsonPath('priority.score', 80)->assertJsonPath('priority.label', 'High');
        $this->assertCount(5, $response->json('priority.factors'));
        $this->assertSame('Normal', $this->requestRecord->fresh()->priority);
        $this->assertNull($this->requestRecord->fresh()->reviewed_at);
    }

    public function test_history_older_than_ninety_days_is_excluded_even_when_unresolved_or_missed(): void
    {
        $this->history($this->faculty, 'open', 91, 'no_show');
        $this->history($this->faculty, 'open', 120, 'no_show');
        $response = $this->analyze()->assertJsonPath('priority.score', 20)->assertJsonPath('priority.label', 'Normal');
        $this->assertCount(1, $response->json('priority.factors'));
    }

    public function test_ninety_day_cutoff_includes_the_boundary_and_excludes_a_case_one_second_older(): void
    {
        $case = $this->history($this->faculty, 'open', 90);
        $this->analyze()->assertJsonPath('priority.score', 35);
        $case->update(['opened_at' => now()->subDays(90)->subSecond()]);
        $response = $this->analyze()->assertJsonPath('priority.score', 20);
        $this->assertCount(1, $response->json('priority.factors'));
    }

    public function test_positive_sentiment_never_lowers_existing_high_or_urgent_priority(): void
    {
        foreach (['High' => 60, 'Urgent' => 100] as $priority => $score) {
            $this->requestRecord->update(['priority' => $priority]);
        $this->requestRecord->triageLog->update(['suggested_priority' => $priority]);
            $this->analyze()->assertJsonPath('priority.label', $priority)->assertJsonPath('priority.score', $score);
        }
    }

    public function test_truncated_negative_prediction_adds_no_sentiment_points_but_keeps_authorized_history(): void
    {
        $this->negativeSentiment();
        $this->modelResult['truncated'] = true;
        $this->history($this->faculty, 'open', 2);
        $response = $this->analyze()->assertJsonPath('priority.score', 35)
            ->assertJsonPath('priority.label', 'Normal')->assertJsonPath('usable_category', false)
            ->assertJsonPath('category.uncertain', true)->assertJsonPath('truncated', true);
        $this->assertSame([
            'Review baseline: Moderate (20 points).',
            'Another accessible case is unresolved (+15).',
        ], $response->json('priority.factors'));
    }

    public function test_score_cap_does_not_turn_an_existing_high_priority_into_urgent(): void
    {
        $this->requestRecord->update(['priority' => 'High']);
        $this->requestRecord->triageLog->update(['suggested_priority' => 'High']);
        $this->negativeSentiment();
        $this->history($this->faculty, 'open', 2, 'no_show');
        $this->history($this->faculty, 'open', 3, 'completed');
        $this->analyze()->assertJsonPath('priority.score', 100)->assertJsonPath('priority.label', 'High');
    }

    private function negativeSentiment(): void
    {
        $this->modelResult['sentiment'] = [
            'label' => 'negative', 'score' => 0.98,
            'scores' => ['negative' => 0.98, 'neutral' => 0.01, 'positive' => 0.01],
        ];
    }

    private function analyze(): TestResponse
    {
        $before = $this->recordSnapshot();
        $response = $this->actingAs($this->faculty)
            ->postJson(route('faculty.requests.analyze', $this->requestRecord))->assertOk()
            ->assertJsonPath('review_required', true);
        $this->assertSame($before, $this->recordSnapshot(), 'Analysis must not persist its priority suggestion or alter history.');

        return $response;
    }

    private function history(User $owner, string $status, int $daysAgo, ?string $appointmentStatus = null, ?User $student = null, ?string $categoryCode = null): ConsultationCase
    {
        $number = ++$this->historyNumber;
        $request = $this->requestRecord->replicate();
        $request->fill([
            'request_number' => 'CR-HISTORY-'.$number,
            'student_id' => $student?->id ?? $this->requestRecord->student_id,
            'assigned_faculty_id' => $owner->isFaculty() ? $owner->id : null,
            'study_load_item_id' => null,
            'request_type' => $owner->isGuidanceSao() ? 'welfare' : 'general',
            'concern_category_id' => ConcernCategory::where('category_code', $categoryCode ?? ($owner->isGuidanceSao() ? 'student_welfare' : 'subject_consultation'))->value('id'),
        ]);
        $request->save();
        $case = $this->requestRecord->consultationCase->replicate();
        $case->fill([
            'case_number' => 'CASE-HISTORY-'.$number,
            'consultation_request_id' => $request->id, 'student_id' => $request->student_id,
            'assigned_user_id' => $owner->id, 'assigned_role' => $owner->role,
            'case_status' => $status, 'opened_at' => now()->subDays($daysAgo),
            'closed_at' => in_array($status, ['resolved', 'closed'], true) ? now()->subDays($daysAgo)->addHour() : null,
        ]);
        $case->save();
        if ($appointmentStatus !== null) {
            $appointment = AppointmentSchedule::create([
                'consultation_case_id' => $case->id, 'meeting_number' => 1, 'student_id' => $request->student_id,
                'provider_user_id' => $owner->id, 'proposed_by' => $owner->id,
                'scheduled_start' => now()->subDays($daysAgo)->addMinutes(15),
                'scheduled_end' => now()->subDays($daysAgo)->addMinutes(45),
                'mode' => 'Face-to-face', 'location_or_link' => 'Fictional consultation room',
                'status' => $appointmentStatus,
            ]);
            $case->update(['current_appointment_id' => $appointment->id]);
        }

        return $case;
    }

    private function recordSnapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(), [
            'consultation_requests', 'consultation_cases', 'ai_assessments', 'routing_decisions', 'appointments',
        ]);
    }
}
