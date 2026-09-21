<?php

namespace Tests\Feature;

use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\Referral;
use App\Models\User;
use App\Services\SessionSummaryReader;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SessionSummaryTest extends TestCase
{
    use RefreshDatabase;

    private ConsultationCase $case;
    private User $faculty;
    private string $notes = "The student asked about the project rubric.\nWe reviewed the rubric together.\nThe student will revise the outline.\nNo follow-up date was agreed.";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        $this->case = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail()->consultationCase;
        $this->faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
        Storage::fake('local');
        Process::preventStrayProcesses();
        $disk = Storage::disk('local');
        $disk->put('summary/model.gguf', 'Mocked test process; no model inference.');
        $disk->put('summary/runtime/llama-completion.exe', 'Mocked test runtime.');
        $disk->put('summary/manifest.json', json_encode(['schema_version' => 1, 'model' => SessionSummaryReader::MODEL,
            'runtime' => ['id' => 'ggml-org/llama.cpp', 'revision' => 'b11067']]));
        config(['session_summary.enabled' => true, 'session_summary.python' => PHP_BINARY,
            'session_summary.runtime_directory' => $disk->path('summary')]);
        Process::fake(fn () => Process::result(json_encode($this->workerResult())));
    }

    public function test_staff_notes_are_the_only_model_input_and_preview_saves_nothing(): void
    {
        $before = $this->snapshot();
        Process::fake(function ($process) {
            $this->assertSame(['notes' => $this->notes], json_decode($process->input, true));
            $this->assertStringNotContainsString($this->notes, implode(' ', $process->command));
            $this->assertSame('1', $process->environment['HF_HUB_OFFLINE']);
            $this->assertFalse($process->environment['HF_TOKEN']);
            return Process::result(json_encode($this->workerResult() + ['diagnostic' => 'PRIVATE_DIAGNOSTIC']));
        });
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes, 'student_id' => 999])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('review_required', true)
            ->assertJsonPath('selected_count', 4)->assertJsonPath('model', SessionSummaryReader::MODEL)
            ->assertJsonMissingPath('diagnostic');
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(['summary-runtime/reader.lock'], Storage::disk('local')->files('summary-runtime'));
    }

    public function test_guest_student_admin_and_unrelated_staff_cannot_draft(): void
    {
        $this->postJson($this->url(), ['notes' => $this->notes])->assertRedirect(route('login'));
        foreach (['student', 'admin', 'faculty2', 'guidance'] as $email) {
            $this->app['session']->flush();
            $this->actingAs(User::where('email', $email.'@consulta.ai')->firstOrFail())
                ->postJson($this->url(), ['notes' => $this->notes])->assertForbidden();
        }
        Process::assertNothingRan();
    }

    public function test_exact_accepted_referral_recipient_can_draft_from_only_their_input(): void
    {
        $guidance = User::where('email', 'guidance@consulta.ai')->firstOrFail();
        $referral = Referral::create(['referral_number' => 'REF-SUMMARY-1', 'consultation_case_id' => $this->case->id,
            'referred_by' => $this->faculty->id, 'target_role' => User::ROLE_GUIDANCE_SAO, 'target_user_id' => $guidance->id,
            'reason' => 'Fictional limited referral.', 'minimum_necessary_summary' => 'Shared minimum only.',
            'status' => 'pending', 'referred_at' => now()]);
        $this->actingAs($guidance)->postJson($this->url(), ['notes' => $this->notes])->assertForbidden();
        $referral->update(['status' => 'accepted']);
        $this->postJson($this->url(), ['notes' => $this->notes])->assertOk();
        $referral->update(['status' => 'resolved']);
        $this->postJson($this->url(), ['notes' => $this->notes])->assertForbidden();
    }

    public function test_assigned_office_staff_and_same_department_dean_use_existing_documentation_scope(): void
    {
        $dean = User::where('email', 'dean@consulta.ai')->firstOrFail();
        $this->actingAs($dean)->postJson($this->url(), ['notes' => $this->notes])->assertOk();
        $guidance = User::where('email', 'guidance@consulta.ai')->firstOrFail();
        $this->case->update(['assigned_role' => User::ROLE_GUIDANCE_SAO, 'assigned_user_id' => $guidance->id]);
        $this->app['session']->flush();
        $this->actingAs($guidance)->postJson($this->url(), ['notes' => $this->notes])->assertOk();
        $this->app['session']->flush();
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])->assertForbidden();
    }

    public function test_revoked_or_inactive_authority_after_inference_does_not_return_notes(): void
    {
        Process::fake(function () {
            $this->faculty->update(['account_status' => 'inactive']);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])
            ->assertForbidden()->assertJsonMissingPath('content');
    }

    public function test_changed_case_during_inference_discards_draft(): void
    {
        Process::fake(function () {
            $this->case->update(['case_status' => 'closed']);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])
            ->assertStatus(409)->assertJsonMissingPath('content');
    }

    public function test_missing_malformed_and_oversized_notes_never_launch_model(): void
    {
        $this->actingAs($this->faculty);
        foreach ([null, '', 'no', ['x'], str_repeat('x', 5001), "Valid\0notes"] as $notes) {
            $this->postJson($this->url(), ['notes' => $notes])->assertUnprocessable();
        }
        Process::assertNothingRan();
    }

    public function test_disabled_missing_or_changed_models_fail_without_launch(): void
    {
        $this->actingAs($this->faculty);
        config(['session_summary.enabled' => false]);
        $this->postJson($this->url(), ['notes' => $this->notes])->assertStatus(503);
        config(['session_summary.enabled' => true]);
        Storage::disk('local')->put('summary/manifest.json', '{"schema_version":1,"model":{"id":"other"}}');
        $this->postJson($this->url(), ['notes' => $this->notes])->assertStatus(503);
        Process::assertNothingRan();
    }

    public function test_fabricated_duplicate_truncated_or_malformed_worker_output_is_rejected(): void
    {
        $base = $this->workerResult();
        $variants = [];
        $bad = $base; $bad['sections']['follow_up'] = ['The student will return next Tuesday.']; $variants[] = $bad;
        $bad = $base; $bad['sections']['follow_up'] = $base['sections']['actions']; $variants[] = $bad;
        $bad = $base; $bad['truncated'] = true; $variants[] = $bad;
        $bad = $base; $bad['model']['revision'] = 'unapproved'; $variants[] = $bad;
        $bad = $base; $bad['selected_count'] = 0; $variants[] = $bad;
        $bad = $base; $bad['sections']['secret'] = ['Extra text']; $variants[] = $bad;
        $this->actingAs($this->faculty);
        foreach ($variants as $variant) {
            Process::fake(fn () => Process::result(json_encode($variant)));
            $this->postJson($this->url(), ['notes' => $this->notes])->assertStatus(503)->assertJsonMissingPath('content');
        }
        $this->assertSame(0, DB::table('case_notes')->count());
    }

    public function test_absent_follow_up_stays_empty_and_is_not_invented(): void
    {
        $result = $this->workerResult();
        $result['sections']['discussion'][] = $result['sections']['follow_up'][0];
        $result['sections']['follow_up'] = [];
        $result['selected_source_ids']['discussion'] = [2, 4];
        $result['selected_source_ids']['follow_up'] = [];
        Process::fake(fn () => Process::result(json_encode($result)));
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])
            ->assertOk()->assertJsonPath('sections.follow_up', [])->assertDontSee('Follow-up\\n', false);
    }

    public function test_context_overflow_timeout_and_unreliable_selection_have_safe_errors(): void
    {
        $this->actingAs($this->faculty);
        foreach ([4 => 422, 5 => 422, 6 => 504, 3 => 503] as $exit => $status) {
            Process::fake(fn () => Process::result('', 'PRIVATE_NOTES_DIAGNOSTIC', $exit));
            $this->postJson($this->url(), ['notes' => $this->notes])->assertStatus($status)->assertDontSee('PRIVATE_NOTES_DIAGNOSTIC');
        }
    }

    public function test_reader_lock_rejects_overlapping_summary_requests(): void
    {
        $disk = Storage::disk('local'); $disk->makeDirectory('summary-runtime');
        $lock = fopen($disk->path('summary-runtime/reader.lock'), 'c'); flock($lock, LOCK_EX | LOCK_NB);
        try {
            $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])
                ->assertStatus(429)->assertHeader('Retry-After', '10');
            Process::assertNothingRan();
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public function test_missing_qualification_cannot_be_hidden_by_false_worker_counts(): void
    {
        $result = $this->workerResult();
        $result['source_count'] = 3; $result['selected_count'] = 3;
        $result['sections']['follow_up'] = []; $result['selected_source_ids']['follow_up'] = [];
        Process::fake(fn () => Process::result(json_encode($result)));
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])
            ->assertStatus(503)->assertJsonMissingPath('content');
    }

    public function test_repeated_source_sentences_are_preserved_with_distinct_source_ids(): void
    {
        $this->notes = "No meeting was agreed.\nNo meeting was agreed.";
        $result = $this->workerResult();
        $result['source_count'] = 2; $result['selected_count'] = 2;
        $result['sections'] = ['concern' => [], 'discussion' => [], 'actions' => [],
            'follow_up' => ['No meeting was agreed.', 'No meeting was agreed.']];
        $result['selected_source_ids'] = ['concern' => [], 'discussion' => [], 'actions' => [], 'follow_up' => [1, 2]];
        Process::fake(fn () => Process::result(json_encode($result)));
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])
            ->assertOk()->assertJsonPath('selected_count', 2)->assertJsonPath('sections.follow_up', $result['sections']['follow_up']);
    }

    public function test_source_order_within_a_section_cannot_reverse_a_later_cancellation(): void
    {
        $result = $this->workerResult();
        $lines = explode("\n", $this->notes);
        $result['sections']['actions'] = [];
        $result['sections']['follow_up'] = [$lines[3], $lines[2]];
        $result['selected_source_ids']['actions'] = [];
        $result['selected_source_ids']['follow_up'] = [4, 3];
        Process::fake(fn () => Process::result(json_encode($result)));
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])->assertStatus(503);
    }

    public function test_failed_worker_leaves_no_prompt_files_in_private_storage(): void
    {
        Process::fake(function ($process) {
            $index = array_search('--work-directory', $process->command, true);
            $this->assertNotFalse($index);
            $directory = $process->command[$index + 1];
            $this->assertStringContainsString('summary-runtime', $directory);
            file_put_contents($directory.'/prompt.txt', $this->notes);
            return Process::result('', 'Worker diagnostic omitted', 3);
        });
        $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])->assertStatus(503);
        $this->assertSame([], Storage::disk('local')->directories('summary-runtime/jobs'));
        $this->assertSame([], Storage::disk('local')->allFiles('summary-runtime/jobs'));
    }

    public function test_draft_remains_temporary_until_existing_documentation_save(): void
    {
        $response = $this->actingAs($this->faculty)->postJson($this->url(), ['notes' => $this->notes])->assertOk();
        $this->assertDatabaseCount('case_notes', 0);
        $this->post(route('workflow.cases.notes.store', $this->case), [
            'note_type' => 'consultation', 'visibility_scope' => 'restricted', 'title' => 'Reviewed summary',
            'content' => $response->json('content'),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('case_notes', ['consultation_case_id' => $this->case->id,
            'author_user_id' => $this->faculty->id, 'visibility_scope' => 'restricted', 'content' => $response->json('content')]);
        $this->app['session']->flush();
        $this->actingAs($this->case->student)->get(route('student.cases.show', $this->case))
            ->assertOk()->assertDontSee('Reviewed summary')->assertDontSee('id="session-summary"', false);
    }

    private function url(): string { return route('workflow.cases.summary.preview', $this->case); }
    private function workerResult(): array
    {
        $lines = array_pad(explode("\n", $this->notes), 4, '');
        return ['engine' => 'local_qwen', 'model' => SessionSummaryReader::MODEL, 'truncated' => false,
            'mode' => 'organize_notes', 'policy_version' => 'organize-all-sources-v1',
            'selected_source_ids' => ['concern' => [1], 'discussion' => [2], 'actions' => [3], 'follow_up' => [4]],
            'source_count' => 4, 'selected_count' => 4, 'sections' => [
                'concern' => [$lines[0]], 'discussion' => [$lines[1]], 'actions' => [$lines[2]], 'follow_up' => [$lines[3]],
            ]];
    }
    private function snapshot(): array
    {
        $tables = ['consultation_cases', 'consultation_requests', 'case_notes', 'audit_logs', 'case_events', 'system_notifications'];
        return collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }
}
