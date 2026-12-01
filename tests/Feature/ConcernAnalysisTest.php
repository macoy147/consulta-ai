<?php

namespace Tests\Feature;

use App\Models\ConcernCategory;
use App\Models\ConsultationRequest;
use App\Models\User;
use App\Services\ConcernModelReader;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

class ConcernAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private ConsultationRequest $requestRecord;
    private User $faculty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        $this->requestRecord = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
        $this->faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
        Storage::fake('local');
        Process::preventStrayProcesses();
        $disk = Storage::disk('local');
        foreach (ConcernModelReader::MODELS as $task => $model) {
            $disk->put('models/'.$task.'/config.json', '{}');
            $disk->put('models/'.$task.'/model.safetensors', 'Test placeholder; process is mocked.');
        }
        $disk->put('models/manifest.json', json_encode(['schema_version' => 1, 'models' => ConcernModelReader::MODELS]));
        config(['concern_ai.enabled' => true, 'concern_ai.python' => PHP_BINARY, 'concern_ai.model_directory' => $disk->path('models')]);
        Process::fake(fn () => Process::result(json_encode($this->workerResult())));
    }

    public function test_analysis_uses_stored_text_offline_and_does_not_change_records(): void
    {
        $before = $this->recordSnapshot();
        Process::fake(function ($process) {
            $this->assertSame(['title' => $this->requestRecord->concern_title, 'description' => $this->requestRecord->concern_description], json_decode($process->input, true));
            $this->assertIsArray($process->command);
            $this->assertStringNotContainsString($this->requestRecord->concern_description, implode(' ', $process->command));
            $this->assertSame('1', $process->environment['HF_HUB_OFFLINE']);
            $this->assertFalse($process->environment['HF_TOKEN']);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->actingAs($this->faculty)->postJson($this->url(), ['title' => 'Spoofed title', 'description' => 'Spoofed text'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('category.code', 'subject_consultation')->assertJsonPath('category.uncertain', false)
            ->assertJsonPath('review_required', true)->assertJsonPath('usable_category', true)
            ->assertJsonPath('models', ConcernModelReader::MODELS);
        $this->assertSame($before, $this->recordSnapshot());
        $this->assertSame(['concern-ai-runtime/reader.lock'], Storage::disk('local')->files('concern-ai-runtime'));
    }

    public function test_wrong_roles_and_unassigned_faculty_cannot_analyze_or_see_controls(): void
    {
        $this->postJson($this->url())->assertRedirect(route('login'));
        foreach (['student', 'admin', 'dean', 'guidance', 'faculty2'] as $email) {
            $this->actingAs(User::where('email', $email.'@consulta.ai')->firstOrFail())->postJson($this->url())->assertForbidden();
        }
        Process::assertNothingRan();
        $this->actingAs($this->requestRecord->student)->get(route('student.requests.show', $this->requestRecord))
            ->assertOk()->assertDontSee('id="concern-ai-review"', false);
    }

    public function test_inactive_faculty_and_welfare_ownership_are_denied(): void
    {
        $this->faculty->update(['account_status' => 'inactive']);
        $this->actingAs($this->faculty)->postJson($this->url())->assertRedirect(route('login'));
        $this->faculty->update(['account_status' => 'active']);
        $this->requestRecord->consultationCase->update(['assigned_role' => User::ROLE_GUIDANCE_SAO]);
        $this->actingAs($this->faculty)->postJson($this->url())->assertForbidden();
        Process::assertNothingRan();
    }

    public function test_reviewed_and_terminal_requests_cannot_be_analyzed(): void
    {
        $this->actingAs($this->faculty);
        $this->requestRecord->update(['reviewed_at' => now()]);
        $this->postJson($this->url())->assertStatus(409);
        $this->requestRecord->update(['reviewed_at' => null]);
        $this->requestRecord->consultationCase->update(['case_status' => 'cancelled']);
        $this->postJson($this->url())->assertStatus(409);
        Process::assertNothingRan();
    }

    public function test_permission_revoked_during_model_execution_discards_result(): void
    {
        Process::fake(function () {
            $this->requestRecord->consultationCase->update(['assigned_user_id' => User::where('email', 'faculty2@consulta.ai')->value('id')]);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->actingAs($this->faculty)->postJson($this->url())->assertForbidden()->assertJsonMissingPath('sentiment');
    }

    public function test_changed_concern_during_execution_discards_result(): void
    {
        Process::fake(function () {
            $this->requestRecord->update(['concern_description' => 'Changed while the model was reading.']);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->actingAs($this->faculty)->postJson($this->url())->assertStatus(409)->assertJsonMissingPath('sentiment');
    }

    public function test_truncated_low_score_and_close_results_require_manual_category_selection(): void
    {
        $this->actingAs($this->faculty);
        $results = [$this->workerResult(), $this->workerResult(), $this->workerResult()];
        $results[0]['truncated'] = true;
        $results[1]['classification'] = ['category_code' => 'subject_consultation', 'score' => 0.4,
            'scores' => ['subject_consultation' => 0.4, 'academic_advising' => 0.3, 'policy_exception' => 0.1, 'student_welfare' => 0.1, 'general_consultation' => 0.1]];
        $results[2]['classification'] = ['category_code' => 'subject_consultation', 'score' => 0.55,
            'scores' => ['subject_consultation' => 0.55, 'academic_advising' => 0.42, 'policy_exception' => 0.01, 'student_welfare' => 0.01, 'general_consultation' => 0.01]];
        foreach ($results as $result) {
            Process::fake(fn () => Process::result(json_encode($result)));
            $this->postJson($this->url())->assertOk()->assertJsonPath('category.uncertain', true)->assertJsonPath('usable_category', false);
        }
    }

    public function test_welfare_result_cannot_be_applied_through_faculty_category_form(): void
    {
        $result = $this->workerResult();
        $result['classification']['category_code'] = 'student_welfare';
        $result['classification']['scores']['subject_consultation'] = 0.03;
        $result['classification']['scores']['student_welfare'] = 0.88;
        Process::fake(fn () => Process::result(json_encode($result)));
        $this->actingAs($this->faculty)->postJson($this->url())->assertOk()->assertJsonPath('usable_category', false);
        $this->post(route('faculty.requests.review', $this->requestRecord), ['assessment_revision' => $this->assessmentRevision($this->requestRecord), 'concern_category_id' => ConcernCategory::where('category_code', 'student_welfare')->value('id'), 'priority' => 'High', 'review_notes' => 'Reviewed the suggestion.'])
            ->assertSessionHasErrors('concern_category_id');
    }

    public function test_negative_sentiment_alone_cannot_make_low_priority_high_or_urgent(): void
    {
        $this->requestRecord->update(['priority' => 'Low']);
        $this->requestRecord->triageLog->update(['suggested_priority' => 'Low']);
        $result = $this->workerResult();
        $result['sentiment'] = ['label' => 'negative', 'score' => 0.9, 'scores' => ['negative' => 0.9, 'neutral' => 0.05, 'positive' => 0.05]];
        Process::fake(fn () => Process::result(json_encode($result)));
        $this->actingAs($this->faculty)->postJson($this->url())->assertOk()->assertJsonPath('priority.label', 'Low')->assertJsonPath('priority.score', 15);
        $this->assertSame('Low', $this->requestRecord->fresh()->priority);
    }

    public function test_existing_high_or_urgent_priority_is_not_lowered_by_positive_sentiment(): void
    {
        $this->actingAs($this->faculty);
        foreach (['High', 'Urgent'] as $priority) {
            $this->requestRecord->update(['priority' => $priority]);
        $this->requestRecord->triageLog->update(['suggested_priority' => $priority]);
            $this->postJson($this->url())->assertOk()->assertJsonPath('priority.label', $priority);
        }
    }

    public function test_marginal_category_and_ambiguous_sentiment_are_presented_as_uncertain(): void
    {
        $result = $this->workerResult();
        $result['classification'] = ['category_code' => 'subject_consultation', 'score' => 0.70,
            'scores' => ['subject_consultation' => 0.70, 'academic_advising' => 0.15, 'policy_exception' => 0.05, 'student_welfare' => 0.05, 'general_consultation' => 0.05]];
        $result['sentiment'] = ['label' => 'positive', 'score' => 0.35, 'scores' => ['negative' => 0.32, 'neutral' => 0.33, 'positive' => 0.35]];
        Process::fake(fn () => Process::result(json_encode($result)));
        $this->actingAs($this->faculty)->postJson($this->url())->assertOk()
            ->assertJsonPath('category.uncertain', true)->assertJsonPath('usable_category', false)
            ->assertJsonPath('sentiment.uncertain', true);
    }

    public function test_missing_or_wrong_revision_models_fail_honestly_without_rules_fallback(): void
    {
        $this->actingAs($this->faculty);
        config(['concern_ai.enabled' => false]);
        $this->postJson($this->url())->assertStatus(503)->assertJsonPath('message', ConcernModelReader::UNAVAILABLE);
        config(['concern_ai.enabled' => true]);
        Storage::disk('local')->put('models/manifest.json', '{"schema_version":1,"models":{}}');
        $this->postJson($this->url())->assertStatus(503);
        Process::assertNothingRan();
    }

    public function test_runtime_storage_failure_returns_generic_error_without_process_or_record_changes(): void
    {
        $before = $this->recordSnapshot();
        Storage::disk('local')->put('concern-ai-runtime', 'A file obstructs the runtime directory.');
        $this->actingAs($this->faculty)->postJson($this->url())->assertStatus(503)
            ->assertJsonPath('message', ConcernModelReader::UNAVAILABLE)->assertDontSee('ErrorException');
        Process::assertNothingRan();
        $this->assertSame($before, $this->recordSnapshot());
    }

    public function test_invalid_output_and_worker_details_are_never_exposed(): void
    {
        $cases = ['PRIVATE ERROR', $this->workerResult(), $this->workerResult(), $this->workerResult(), $this->workerResult(), $this->workerResult()];
        $cases[1]['models']['sentiment']['revision'] = 'wrong';
        $cases[2]['classification']['score'] = '0.88';
        $cases[3]['sentiment']['scores']['positive'] = 2;
        $cases[4]['classification']['scores']['subject_consultation'] = -1;
        $cases[5]['sentiment']['label'] = 'diagnosis';
        foreach ($cases as $case) {
            Process::fake(fn () => Process::result(is_array($case) ? json_encode($case) : $case, 'PRIVATE ERROR'));
            try {
                app(ConcernModelReader::class)->analyze('Fictional test', 'Fictional concern text for testing.');
                $this->fail('Invalid model response accepted.');
            } catch (HttpException $exception) {
                $this->assertSame(503, $exception->getStatusCode());
                $this->assertSame(ConcernModelReader::UNAVAILABLE, $exception->getMessage());
            }
        }
    }

    public function test_busy_timeout_and_worker_failure_leave_request_unchanged_and_release_lock(): void
    {
        $this->actingAs($this->faculty);
        $before = $this->recordSnapshot();
        Storage::disk('local')->makeDirectory('concern-ai-runtime');
        $lock = fopen(Storage::disk('local')->path('concern-ai-runtime/reader.lock'), 'c');
        flock($lock, LOCK_EX);
        try { $this->postJson($this->url())->assertStatus(429)->assertHeader('Retry-After', '10'); }
        finally { flock($lock, LOCK_UN); fclose($lock); }
        Process::fake(function () {
            throw new ProcessTimedOutException(new SymfonyTimeout(new SymfonyProcess(['PRIVATE']), SymfonyTimeout::TYPE_GENERAL), Process::result());
        });
        $this->postJson($this->url())->assertStatus(504)->assertDontSee('PRIVATE');
        Process::fake(fn () => Process::result('PRIVATE', 'PRIVATE', 1));
        $this->postJson($this->url())->assertStatus(503)->assertDontSee('PRIVATE');
        Process::fake(fn () => Process::result(json_encode($this->workerResult())));
        $this->postJson($this->url())->assertOk();
        $this->assertSame($before, $this->recordSnapshot());
    }

    public function test_analysis_preview_still_requires_explicit_human_review_to_save(): void
    {
        $this->actingAs($this->faculty)->postJson($this->url())->assertOk();
        $this->assertNull($this->requestRecord->fresh()->reviewed_at);
        $category = ConcernCategory::where('category_code', 'academic_advising')->firstOrFail();
        $this->post(route('faculty.requests.review', $this->requestRecord), ['assessment_revision' => $this->assessmentRevision($this->requestRecord), 'concern_category_id' => $category->id, 'priority' => 'Normal', 'review_notes' => 'Faculty checked and corrected the suggested category.'])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($this->requestRecord->fresh()->reviewed_at);
        $this->assertSame($category->id, $this->requestRecord->fresh()->concern_category_id);
        $this->postJson($this->url())->assertStatus(409);
    }

    private function url(): string { return route('faculty.requests.analyze', $this->requestRecord); }

    public function test_unicode_input_fits_the_worker_byte_limit_without_losing_content(): void
    {
        $description = str_repeat('🙂', 3000);
        Process::fake(function ($process) use ($description) {
            $this->assertLessThanOrEqual(32768, strlen($process->input));
            $this->assertSame($description, json_decode($process->input, true)['description']);
            return Process::result(json_encode($this->workerResult()));
        });
        $result = app(ConcernModelReader::class)->analyze('Unicode input', $description);
        $this->assertSame('subject_consultation', $result['classification']['category_code']);
    }

    public function test_an_older_review_or_accept_submission_cannot_replace_a_saved_review(): void
    {
        $this->actingAs($this->faculty);
        $payload = ['assessment_revision' => $this->assessmentRevision($this->requestRecord), 'concern_category_id' => ConcernCategory::where('category_code', 'academic_advising')->value('id'),
            'priority' => 'High', 'review_notes' => 'First reviewer confirmed this category and priority.'];
        $this->post(route('faculty.requests.review', $this->requestRecord), $payload)->assertSessionHasNoErrors();
        $before = $this->recordSnapshot();
        $this->post(route('faculty.requests.review', $this->requestRecord), array_replace($payload, ['priority' => 'Low', 'review_notes' => 'An outdated tab attempted a different decision.']))->assertStatus(409);
        $this->post(route('faculty.requests.accept', $this->requestRecord), ['assessment_revision' => $this->assessmentRevision($this->requestRecord)])->assertStatus(409);
        $this->assertSame($before, $this->recordSnapshot());
    }

    private function workerResult(): array
    {
        return ['engine' => 'local_transformers', 'models' => ConcernModelReader::MODELS, 'truncated' => false,
            'classification' => ['category_code' => 'subject_consultation', 'score' => 0.88, 'scores' => [
                'subject_consultation' => 0.88, 'academic_advising' => 0.03, 'policy_exception' => 0.03, 'student_welfare' => 0.03, 'general_consultation' => 0.03]],
            'sentiment' => ['label' => 'positive', 'score' => 0.8, 'scores' => ['negative' => 0.1, 'neutral' => 0.1, 'positive' => 0.8]]];
    }

    private function recordSnapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(), ['consultation_requests', 'consultation_cases', 'ai_assessments', 'routing_decisions', 'appointments']);
    }
}
