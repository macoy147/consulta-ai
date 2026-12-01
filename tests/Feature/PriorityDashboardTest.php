<?php

namespace Tests\Feature;

use App\Models\{ConsultationCase, ConsultationRequest, HitlRecord, User};
use App\Services\PriorityAiService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Process, Storage};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PriorityDashboardTest extends TestCase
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
        $this->record->update(['concern_description' => 'A fictional required project is blocked today.']);
        Storage::fake('local');
        config(['priority_ai.enabled' => true, 'priority_ai.python' => PHP_BINARY]);
        Process::preventStrayProcesses();
        Process::fake(fn () => Process::result(json_encode($this->payload())));
        $this->actingAs($this->record->faculty);
    }

    private function payload(string $label = 'High'): array
    {
        $raw = $effective = [];
        foreach (PriorityAiService::FIELDS as $field) { $raw[$field] = ['value'=>false,'evidence'=>'']; $effective[$field] = false; }
        // Deliberately unsupported and conflicting evidence must survive unchanged for review.
        $raw[PriorityAiService::FIELDS[0]] = ['value'=>true,'evidence'=>'<script>unsupported excerpt</script>'];
        return ['status'=>'ok','priority'=>$label,'possible_urgent'=>true,'raw_evidence'=>$raw,'effective_flags'=>$effective,
            'resolved'=>['priority'=>$label,'possible_urgent'=>true,'effective_flags'=>$effective,'raw_contradiction'=>true,'consistency_failures'=>['routine_only_with_current_impact']],
            'evidence_issues'=>[['field'=>PriorityAiService::FIELDS[0],'issue'=>'true_excerpt_not_verbatim']],
            'model'=>PriorityAiService::MODEL,'model_digest'=>PriorityAiService::DIGEST,'prompt_sha256'=>PriorityAiService::PROMPT,
            'classifier_version'=>'hybrid-rubric-v0.2','rubric_version'=>'v2.1','input_sha256'=>hash('sha256',$this->record->concern_description),
            'timestamp'=>now('UTC')->toIso8601String(),'duration_seconds'=>1,'human_validation_required'=>true];
    }

    private function endpoint(string $action): string { return route('faculty.requests.priority.'.$action, $this->record); }
    private function review(array $changes = []): array
    {
        return array_replace(['revision'=>1,'input_sha256'=>hash('sha256',$this->record->concern_description),
            'decision'=>'accepted','priority'=>'High','possible_urgent'=>true],$changes);
    }

    public function test_detail_panel_and_case_link_are_assigned_faculty_only_and_get_does_not_run_inference(): void
    {
        $page = $this->get(route('faculty.requests.show',$this->record))->assertOk()
            ->assertSee('id="priority-ai-review"',false)->assertSee('Category and sentiment preview')
            ->assertSee('A fictional required project is blocked today.')->assertSee('js/priority-review.js');
        $this->get(route('faculty.cases.show',$this->record->consultationCase))->assertOk()->assertSee('#priority-ai-review',false);
        $this->getJson($this->endpoint('show'))->assertOk()->assertJsonPath('can_analyze',true)->assertJsonPath('can_review',false);
        Process::assertNothingRan();
        $this->actingAs($this->record->student);
        $this->get(route('student.requests.show',$this->record))->assertOk()->assertDontSee('id="priority-ai-review"',false)->assertDontSee('js/priority-review.js');
        foreach (['faculty2','dean','guidance','admin','student'] as $email) {
            $this->actingAs(User::where('email',$email.'@consulta.ai')->firstOrFail());
            $this->getJson($this->endpoint('show'))->assertForbidden();
            $this->postJson($this->endpoint('review'),$this->review())->assertForbidden();
        }
    }

    public static function labels(): array { return [['Low','Low'],['Moderate','Normal'],['High','High']]; }

    #[DataProvider('labels')]
    public function test_explicit_acceptance_preserves_evidence_and_displays_recorded_identity_on_reload(string $label,string $stored): void
    {
        Process::fake(fn () => Process::result(json_encode($this->payload($label))));
        $before = [$this->record->priority,$this->record->consultationCase->priority,DB::table('referrals')->count()];
        $this->postJson($this->endpoint('analyze'))->assertOk()->assertJsonPath('can_review',true)
            ->assertJsonPath('suggestion.raw_evidence.'.PriorityAiService::FIELDS[0].'.evidence','<script>unsupported excerpt</script>');
        $this->assertSame($before,[$this->record->fresh()->priority,$this->record->consultationCase->fresh()->priority,DB::table('referrals')->count()]);
        $original = $this->record->fresh()->triageLog->getRawOriginal('priority_ai_payload');
        $this->postJson($this->endpoint('review'),$this->review(['priority'=>$label]))->assertOk()
            ->assertJsonPath('reviewer_name',$this->record->faculty->name)->assertJsonPath('can_review',false)->assertJsonPath('can_analyze',false);
        $this->assertSame($stored,$this->record->fresh()->priority);
        $this->assertSame($original,$this->record->fresh()->triageLog->getRawOriginal('priority_ai_payload'));
        $this->getJson($this->endpoint('show'))->assertOk()->assertJsonPath('faculty_decision.priority',$label)
            ->assertJsonPath('faculty_decision.reviewed_by',$this->record->assigned_faculty_id);
        $this->get(route('faculty.requests.show',$this->record))->assertOk()->assertSee('Separately validated priority; amendment is unavailable here.');
        $this->postJson($this->endpoint('review'),$this->review(['priority'=>$label]))->assertStatus(409);
        $this->assertSame(1,HitlRecord::where('kind','priority_review')->count());
        $this->assertSame($before[2],DB::table('referrals')->count());
        $this->assertNull($this->record->fresh()->reviewed_at);
    }

    public function test_unsuitable_ai_manual_review_requires_reason_even_for_identical_values(): void
    {
        $this->postJson($this->endpoint('analyze'))->assertOk();
        $this->postJson($this->endpoint('review'),$this->review(['decision'=>'manual']))->assertUnprocessable();
        $this->postJson($this->endpoint('review'),$this->review(['decision'=>'manual','review_notes'=>'Original excerpts are unsupported; independently reviewed the concern.']))->assertOk();
        $this->assertSame('manual',$this->record->fresh()->triageLog->priority_ai_review['decision']);
        $this->assertSame($this->payload()['raw_evidence'],$this->record->fresh()->triageLog->priority_ai_payload['raw_evidence']);
    }

    public function test_override_queue_filter_order_case_and_report_follow_human_value(): void
    {
        $this->postJson($this->endpoint('analyze'))->assertOk();
        $this->postJson($this->endpoint('review'),$this->review(['decision'=>'overridden','priority'=>'Moderate','possible_urgent'=>false]))->assertUnprocessable();
        $this->postJson($this->endpoint('review'),$this->review(['decision'=>'overridden','priority'=>'Moderate','possible_urgent'=>false,'review_notes'=>'Current impact permits recovery after faculty review.']))->assertOk();
        $other = $this->record->replicate();
        $other->forceFill(['request_number'=>'CR-3B-PENDING','priority'=>'Urgent','reviewed_at'=>null,'reviewed_by'=>null])->save();
        $otherCase = $this->record->consultationCase->replicate();
        $otherCase->forceFill(['case_number'=>'CASE-3B-PENDING','consultation_request_id'=>$other->id,'priority'=>'Urgent'])->save();
        $assessment = $this->record->triageLog->replicate();
        $assessment->forceFill(['consultation_request_id'=>$other->id,'suggested_priority'=>'Low','priority_ai_payload'=>null,'priority_ai_review'=>null,'priority_ai_revision'=>0])->save();
        // A raw legacy Urgent value must not sort/filter as human-approved Urgent.
        $this->get(route('faculty.queue.index'))->assertOk()->assertSeeInOrder([$this->record->request_number,$other->request_number]);
        $this->get(route('faculty.queue.index',['priority'=>'Normal']))->assertOk()->assertSee($this->record->request_number)->assertDontSee($other->request_number);
        $this->get(route('faculty.queue.index',['priority'=>'High']))->assertOk()->assertDontSee($this->record->request_number);
        $this->get(route('faculty.queue.index',['priority'=>'Urgent']))->assertOk()->assertDontSee($other->request_number);
        $this->get(route('faculty.queue.index',['priority'=>'Low']))->assertOk()->assertSee($other->request_number)->assertSee('Pending review');
        $this->get(route('faculty.cases.show',$this->record->consultationCase))->assertOk()->assertSee('Moderate');
        $this->assertSame('Normal',$this->record->fresh()->consultationCase->validatedPriority());
        $this->get(route('faculty.reports.index'))->assertOk()->assertSee('Moderate');
    }

    public function test_stale_evidence_and_closed_or_pending_clarification_have_no_review_controls(): void
    {
        $this->postJson($this->endpoint('analyze'))->assertOk();
        $old = $this->review();
        $this->record->update(['concern_description'=>'A different fictional concern.']);
        $this->getJson($this->endpoint('show'))->assertOk()->assertJsonPath('status','stale')->assertJsonPath('can_review',false);
        $this->postJson($this->endpoint('review'),$old)->assertStatus(409);
        $this->record->consultationCase->update(['case_status'=>'closed']);
        $this->getJson($this->endpoint('show'))->assertOk()->assertJsonPath('can_analyze',false)->assertJsonPath('can_review',false);
        $this->postJson($this->endpoint('analyze'))->assertStatus(409);
    }

    public function test_disabled_and_unavailable_analysis_never_invent_a_priority_and_preserve_manual_review(): void
    {
        config(['priority_ai.enabled'=>false]);
        $this->getJson($this->endpoint('show'))->assertOk()->assertJsonPath('status','disabled')->assertJsonPath('suggestion',null)->assertJsonPath('can_analyze',false);
        $this->postJson($this->endpoint('review'),$this->review(['decision'=>'manual','review_notes'=>'Independent faculty assessment.']))->assertStatus(409);
        config(['priority_ai.enabled'=>true]);
        Process::fake(fn () => Process::result('invalid model response'));
        $this->postJson($this->endpoint('analyze'))->assertOk()->assertJsonPath('suggestion.status','unavailable')->assertJsonPath('suggestion.priority',null)->assertJsonPath('can_review',true);
        $this->postJson($this->endpoint('review'),$this->review())->assertUnprocessable();
        $this->postJson($this->endpoint('review'),$this->review(['decision'=>'manual','priority'=>'Low','possible_urgent'=>false,'review_notes'=>'Independent faculty assessment without model output.']))->assertOk();
    }
}
