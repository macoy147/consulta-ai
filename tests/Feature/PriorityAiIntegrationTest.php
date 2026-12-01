<?php

namespace Tests\Feature;

use App\Models\{AiTriageLog, ConsultationRequest, User};
use App\Services\{AuditService, ClarificationService, PriorityAiService};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Process, Storage};
use Tests\TestCase;

class PriorityAiIntegrationTest extends TestCase
{
    use RefreshDatabase;
    private ConsultationRequest $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->seed(ConsultaDemoSeeder::class);
        $this->record = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
        $this->record->update(['concern_description' => 'A fictional concern about an inaccessible required project workspace.']);
        Storage::fake('local');
        config(['priority_ai.enabled' => true, 'priority_ai.python' => PHP_BINARY]);
        Process::preventStrayProcesses();
        Process::fake(fn () => Process::result(json_encode($this->workerResult())));
        $this->actingAs($this->record->faculty);
    }

    private function url(string $action = 'analyze'): string { return route('faculty.requests.priority.'.$action, $this->record); }

    private function workerResult(): array
    {
        $raw = $effective = [];
        foreach (PriorityAiService::FIELDS as $field) { $raw[$field] = ['value' => false, 'evidence' => '']; $effective[$field] = false; }
        $raw[PriorityAiService::FIELDS[0]] = ['value' => true, 'evidence' => 'fictional concern'];
        $effective[PriorityAiService::FIELDS[0]] = true;
        return ['status' => 'ok', 'priority' => 'High', 'possible_urgent' => true, 'raw_evidence' => $raw,
            'resolved' => ['priority' => 'High', 'possible_urgent' => true, 'effective_flags' => $effective],
            'effective_flags' => $effective, 'evidence_issues' => [], 'model' => PriorityAiService::MODEL,
            'model_digest' => PriorityAiService::DIGEST, 'prompt_sha256' => PriorityAiService::PROMPT,
            'classifier_version' => 'hybrid-rubric-v0.2', 'rubric_version' => 'v2.1',
            'input_sha256' => hash('sha256', $this->record->concern_description),
            'timestamp' => now('UTC')->toIso8601String(), 'duration_seconds' => 1.5, 'human_validation_required' => true];
    }

    private function review(array $changes = []): array
    {
        return array_replace(['revision' => 1, 'input_sha256' => hash('sha256', $this->record->concern_description),
            'decision' => 'accepted', 'priority' => 'High', 'possible_urgent' => true], $changes);
    }

    public function test_pending_prediction_is_encrypted_and_does_not_change_final_case_or_initial_triage(): void
    {
        $before = [$this->record->getAttributes(), $this->record->consultationCase->getAttributes(), $this->record->triageLog->suggested_priority];
        Process::fake(function ($process) {
            $this->assertSame(['concern_text' => $this->record->concern_description], json_decode($process->input, true));
            $this->assertStringNotContainsString($this->record->concern_description, implode(' ', $process->command));
            $this->assertSame('http://127.0.0.1:11438', $process->environment['PRIORITY_AI_URL']);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->postJson($this->url(), ['concern_text' => 'Spoofed text', 'priority' => 'Low'])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('suggestion.priority', 'High')->assertJsonPath('faculty_decision', null);
        $fresh = $this->record->fresh();
        $this->assertSame($before, [$fresh->getAttributes(), $fresh->consultationCase->getAttributes(), $fresh->triageLog->suggested_priority]);
        $this->assertStringNotContainsString('fictional concern', DB::table('ai_assessments')->where('consultation_request_id', $fresh->id)->value('priority_ai_payload'));
        $this->assertArrayNotHasKey('priority_ai_payload',$fresh->triageLog->toArray());
        $this->assertArrayNotHasKey('priority_ai_review',$fresh->triageLog->toArray());
        $this->getJson($this->url('show'))->assertOk()->assertJsonPath('revision', 1)->assertJsonPath('suggestion.model_digest', PriorityAiService::DIGEST);
        $this->postJson($this->url())->assertOk();
        Process::assertRanTimes(fn () => true, 1);
    }

    public function test_only_active_assigned_faculty_can_read_analyze_or_review(): void
    {
        foreach (['student','admin','dean','guidance','faculty2'] as $name) {
            $this->actingAs(User::where('email', $name.'@consulta.ai')->firstOrFail());
            $this->getJson($this->url('show'))->assertForbidden();
            $this->postJson($this->url())->assertForbidden();
            $this->postJson($this->url('review'), $this->review())->assertForbidden();
        }
        Process::assertNothingRan();
    }

    public function test_acceptance_is_explicit_separate_and_does_not_route_or_complete_category_review(): void
    {
        $this->postJson($this->url())->assertOk();
        $this->assertNull($this->record->fresh()->reviewed_at);
        $before = DB::table('referrals')->count();
        $this->postJson($this->url('review'), $this->review())->assertOk()
            ->assertJsonPath('faculty_decision.decision', 'accepted')->assertJsonPath('faculty_decision.possible_urgent', true);
        $fresh = $this->record->fresh();
        $this->assertSame('High', $fresh->priority);$this->assertSame('High', $fresh->consultationCase->priority);
        $this->assertSame($fresh->faculty->id, $fresh->triageLog->priority_ai_review['reviewed_by']);
        $this->assertNull($fresh->reviewed_at);$this->assertSame($before, DB::table('referrals')->count());
        $this->postJson($this->url('review'), $this->review())->assertStatus(409);
        $this->postJson($this->url())->assertStatus(409);
    }

    public function test_modified_priority_maps_moderate_to_existing_normal_and_preserves_suggestion(): void
    {
        $this->postJson($this->url())->assertOk();
        $this->postJson($this->url('review'), $this->review(['decision'=>'modified','priority'=>'Moderate','possible_urgent'=>false,'review_notes'=>'Reviewed the current academic impact.']))->assertOk();
        $fresh = $this->record->fresh();
        $this->assertSame('Normal', $fresh->priority);$this->assertSame('Normal', $fresh->consultationCase->priority);
        $this->assertSame('High', $fresh->triageLog->priority_ai_payload['priority']);
        $this->assertFalse($fresh->triageLog->priority_ai_review['possible_urgent']);
        $this->post(route('faculty.requests.accept', $fresh), ['assessment_revision' => $this->assessmentRevision($fresh)])->assertRedirect();
        $this->assertSame('Normal', $fresh->fresh()->priority);
        $this->assertStringContainsString('separately validated priority',$fresh->fresh()->triageLog->review_notes);
    }

    public function test_invalid_label_acceptance_and_stale_revision_or_hash_are_rejected(): void
    {
        $this->postJson($this->url())->assertOk();
        $this->postJson($this->url('review'), $this->review(['priority'=>'Urgent']))->assertUnprocessable();
        $this->postJson($this->url('review'), $this->review(['priority'=>'Low']))->assertUnprocessable();
        $this->postJson($this->url('review'), $this->review(['revision'=>2]))->assertStatus(409);
        $this->postJson($this->url('review'), $this->review(['input_sha256'=>str_repeat('0',64)]))->assertStatus(409);
        $this->assertNull($this->record->fresh()->triageLog->priority_ai_review);
    }

    public function test_unavailable_service_is_explicit_preserves_request_and_allows_manual_decision(): void
    {
        Process::fake(fn () => Process::result(json_encode(['status'=>'unavailable','priority'=>null,'possible_urgent'=>null,'error'=>['code'=>'unavailable']]), '', 2));
        $this->postJson($this->url())->assertOk()->assertJsonPath('suggestion.status','unavailable')->assertJsonPath('suggestion.priority',null)->assertJsonPath('suggestion.possible_urgent',null);
        $this->assertDatabaseHas('consultation_requests', ['id'=>$this->record->id]);
        $this->postJson($this->url('review'), $this->review(['decision'=>'manual','priority'=>'Moderate','possible_urgent'=>false,'review_notes'=>'Manually reviewed without AI availability.']))->assertOk();
        $this->assertSame('Normal',$this->record->fresh()->priority);
    }

    public function test_malformed_output_wrong_model_or_invalid_labels_do_not_become_predictions(): void
    {
        foreach (['priority'=>'Urgent','model_digest'=>'wrong','input_sha256'=>str_repeat('0',64)] as $field=>$value) {
            $output=$this->workerResult();$output[$field]=$value;
            Process::fake(fn () => Process::result(json_encode($output)));
            $result=app(PriorityAiService::class)->classifyPriority($this->record->concern_description);
            $this->assertSame('unavailable',$result['status']);$this->assertNull($result['priority']);
        }
    }

    public function test_changed_concern_during_inference_discards_result(): void
    {
        Process::fake(function () {
            $output=$this->workerResult();$this->record->update(['concern_description'=>'A changed fictional concern while processing.']);
            return Process::result(json_encode($output));
        });
        $this->postJson($this->url())->assertStatus(409);
        $this->assertNull($this->record->fresh()->triageLog->priority_ai_payload);
    }

    public function test_lost_authority_during_inference_discards_result(): void
    {
        Process::fake(function () {
            $other=User::where('email','faculty2@consulta.ai')->firstOrFail();
            $this->record->update(['assigned_faculty_id'=>$other->id]);$this->record->consultationCase->update(['assigned_user_id'=>$other->id]);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->postJson($this->url())->assertForbidden();
        $this->assertNull($this->record->fresh()->triageLog->priority_ai_payload);
    }

    public function test_pending_clarification_and_closed_case_block_inference(): void
    {
        app(ClarificationService::class)->ask($this->record,$this->record->faculty,['text'=>'Which fictional requirement needs clarification?','expected_clarification_id'=>0,'revision'=>0]);
        $this->postJson($this->url())->assertStatus(409);Process::assertNothingRan();
    }

    public function test_feature_disabled_is_explicit_without_running_worker(): void
    {
        config(['priority_ai.enabled'=>false]);
        $this->postJson($this->url())->assertStatus(503);
        $this->getJson($this->url('show'))->assertOk()->assertJsonPath('status','disabled');
        Process::assertNothingRan();
    }

    public function test_busy_reader_is_explicit_and_does_not_start_another_process(): void
    {
        $disk=Storage::disk('local');$disk->makeDirectory('priority-ai-runtime');
        $lock=fopen($disk->path('priority-ai-runtime/reader.lock'),'c');flock($lock,LOCK_EX);
        try {
            $this->postJson($this->url())->assertOk()->assertJsonPath('suggestion.status','unavailable')->assertJsonPath('suggestion.error.code','busy')->assertJsonPath('suggestion.priority',null);
            Process::assertNothingRan();
        } finally { flock($lock,LOCK_UN);fclose($lock); }
    }

    public function test_closed_case_and_revoked_account_block_analysis(): void
    {
        $this->record->consultationCase->update(['case_status'=>'closed']);
        $this->postJson($this->url())->assertStatus(409);Process::assertNothingRan();
        $this->getJson($this->url('show'))->assertOk();
        $this->record->consultationCase->update(['case_status'=>'open']);
        $this->record->faculty->update(['account_status'=>'inactive']);
        $this->postJson($this->url())->assertRedirect(route('login'));Process::assertNothingRan();
    }

    public function test_legacy_manual_review_cannot_overwrite_a_validated_priority(): void
    {
        $this->postJson($this->url())->assertOk();
        $this->postJson($this->url('review'),$this->review(['decision'=>'overridden','priority'=>'Low','possible_urgent'=>false,'review_notes'=>'Faculty reviewed the actual current impact.']))->assertOk();
        $this->postJson(route('faculty.requests.review',$this->record), ['assessment_revision' => $this->assessmentRevision($this->record),
            'priority'=>'High','concern_category_id'=>$this->record->concern_category_id,'review_notes'=>'A stale category correction form.',
        ])->assertStatus(409);
        $this->assertSame('Low',$this->record->fresh()->priority);
    }

    public function test_competing_analysis_revision_cannot_be_overwritten(): void
    {
        Process::fake(function () {
            $this->record->triageLog->update(['priority_ai_revision'=>1,'priority_ai_payload'=>$this->workerResult()]);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->postJson($this->url())->assertStatus(409);
        $this->assertSame(1,$this->record->fresh()->triageLog->priority_ai_revision);
    }

    public function test_changed_text_marks_stored_suggestion_stale_and_refuses_acceptance(): void
    {
        $this->postJson($this->url())->assertOk();$old=$this->review();
        $this->record->update(['concern_description'=>'A different fictional concern after the saved analysis.']);
        $this->getJson($this->url('show'))->assertOk()->assertJsonPath('status','stale');
        $this->postJson($this->url('review'),$old)->assertStatus(409);
        $this->assertNull($this->record->fresh()->triageLog->priority_ai_review);
    }

    public function test_audit_failure_rolls_back_both_final_priority_and_faculty_decision(): void
    {
        $this->postJson($this->url())->assertOk();$before=$this->record->fresh()->priority;
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('log')->andThrow(new \RuntimeException('Isolated audit failure')));
        $this->postJson($this->url('review'),$this->review())->assertStatus(503);
        $fresh=$this->record->fresh();$this->assertSame($before,$fresh->priority);
        $this->assertSame($before,$fresh->consultationCase->priority);$this->assertNull($fresh->triageLog->priority_ai_review);
    }

    public function test_additive_migration_preserves_all_existing_initial_assessment_values(): void
    {
        $migration=require database_path('migrations/2026_11_13_000120_add_frozen_priority_review_to_ai_assessments.php');
        $migration->down();$before=DB::table('ai_assessments')->orderBy('id')->get()->map(fn($r)=>(array)$r)->all();
        $migration->up();$after=DB::table('ai_assessments')->orderBy('id')->get()->map(fn($r)=>array_diff_key((array)$r,array_flip(['priority_ai_payload','priority_ai_review','priority_ai_revision','priority_ai_generated_at'])))->all();
        $this->assertSame($before,$after);
    }

    public function test_retry_appends_new_evidence_without_overwriting_original_payload(): void
    {
        $attempt = 0;
        Process::fake(function () use (&$attempt) {
            if ($attempt++ === 0) return Process::result(json_encode(['status'=>'unavailable','priority'=>null,'possible_urgent'=>null,'error'=>['code'=>'unavailable']]), '', 2);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->postJson($this->url())->assertOk()->assertJsonPath('suggestion.status', 'unavailable');
        $original = DB::table('ai_assessments')->where('consultation_request_id', $this->record->id)->value('priority_ai_payload');
        $this->postJson($this->url())->assertOk()->assertJsonPath('suggestion.priority', 'High')->assertJsonPath('revision', 2);
        $this->assertSame($original, DB::table('ai_assessments')->where('consultation_request_id', $this->record->id)->value('priority_ai_payload'));
        $this->getJson($this->url('show'))->assertOk()->assertJsonPath('suggestion.status', 'ok');
        $this->postJson($this->url('review'), $this->review(['revision'=>2]))->assertOk()->assertJsonPath('faculty_decision.decision', 'accepted');
        $this->assertSame(2, \App\Models\HitlRecord::where('kind', 'priority_evidence')->count());
    }

    public function test_new_pending_priority_evidence_blocks_formal_progress_even_after_initial_human_review(): void
    {
        $this->post(route('faculty.requests.accept', $this->record), ['assessment_revision'=>$this->assessmentRevision($this->record)])->assertSessionHasNoErrors();
        $this->postJson($this->url())->assertOk();
        $payload = ['case_status'=>'closed','resolution_summary'=>'Fictional authorized closure after all assessments.', 'appointment_revision'=>0,'current_appointment_id'=>0];
        $this->patch(route('workflow.cases.update', $this->record->consultationCase), $payload)->assertSessionHasErrors('case_status');
        $this->postJson($this->url('review'), $this->review())->assertOk();
        $this->patch(route('workflow.cases.update', $this->record->consultationCase), $payload)->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->record->fresh()->consultationCase->case_status);
        $this->assertSame(1, \App\Models\HitlRecord::where('kind', 'initial_review')->count());
        $this->assertSame(1, \App\Models\HitlRecord::where('kind', 'priority_review')->count());
    }
}
