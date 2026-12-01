<?php

namespace Tests\PriorityAiLive;

use App\Models\ConsultationRequest;
use App\Services\PriorityAiService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Factory;
use Illuminate\Support\Facades\{DB, Process, Storage};
use Tests\TestCase;

/** Explicitly selected real backend/worker smoke; never part of default discovery. */
class PriorityAiLiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_backend_model_persistence_and_explicit_faculty_acceptance(): void
    {
        $this->assertSame('sqlite',DB::connection()->getDriverName());
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        $this->seed(ConsultaDemoSeeder::class);Storage::fake('local');Process::swap(new Factory);
        config(['priority_ai.enabled'=>true,'priority_ai.python'=>base_path('.tmp/priority-model-experiment/venv/Scripts/python.exe')]);
        $record=ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
        $record->update(['concern_description'=>'Sir, I am arranging my reading schedule for next term. Could we discuss which introductory chapters would help me prepare for the elective?']);
        $before=$record->priority;
        $this->actingAs($record->faculty);
        $response=$this->postJson(route('faculty.requests.priority.analyze',$record))->assertOk()->assertHeader('Cache-Control','no-store, private');
        $suggestion=$response->json('suggestion');
        $this->assertSame('ok',$suggestion['status']);$this->assertSame(PriorityAiService::DIGEST,$suggestion['model_digest']);
        $this->assertContains($suggestion['priority'],PriorityAiService::LABELS);$this->assertIsBool($suggestion['possible_urgent']);
        $this->assertCount(11,$suggestion['raw_evidence']);$this->assertCount(11,$suggestion['effective_flags']);
        $this->assertSame($before,$record->fresh()->priority);
        $this->getJson(route('faculty.requests.priority.show',$record))->assertOk()->assertJsonPath('suggestion',$suggestion);
        $this->postJson(route('faculty.requests.priority.review',$record),[
            'revision'=>$response->json('revision'),'input_sha256'=>$suggestion['input_sha256'],'decision'=>'accepted',
            'priority'=>$suggestion['priority'],'possible_urgent'=>$suggestion['possible_urgent'],
        ])->assertOk()->assertJsonPath('faculty_decision.decision','accepted');
        $fresh=$record->fresh();$stored=$suggestion['priority']==='Moderate'?'Normal':$suggestion['priority'];
        $this->assertSame($stored,$fresh->priority);$this->assertSame($stored,$fresh->consultationCase->priority);
        $this->assertSame($suggestion['possible_urgent'],$fresh->triageLog->priority_ai_review['possible_urgent']);
        $this->assertStringNotContainsString('evidence',DB::table('ai_assessments')->where('consultation_request_id',$record->id)->value('priority_ai_payload'));
        $path=base_path('.tmp/priority-ai-integration-20261113/phase3-live-backend.json');
        $this->assertFileDoesNotExist($path);
        file_put_contents($path,json_encode(['new_fictional_input_only'=>true,'database'=>'SQLite in memory',
            'worker_mocked'=>false,'suggestion'=>$suggestion,'faculty_decision'=>$fresh->triageLog->priority_ai_review,
            'api_persistence_retrieval_acceptance_passed'=>true,'working_database_used'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    }
}
