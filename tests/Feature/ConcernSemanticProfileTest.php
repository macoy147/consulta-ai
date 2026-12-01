<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\ConcernCategory;
use App\Models\ConsultationRequest;
use App\Models\StudyLoadItem;
use App\Models\User;
use App\Services\ConcernModelReader;
use App\Services\FacultyConsultationRequestService;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConcernSemanticProfileTest extends TestCase
{
    use RefreshDatabase;

    private ConsultationRequest $requestRecord;
    private User $faculty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 04:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->requestRecord = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
        $this->faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
        Storage::fake('local');
        foreach (ConcernModelReader::MODELS as $task => $model) {
            Storage::disk('local')->put('models/'.$task.'/config.json', '{}');
            Storage::disk('local')->put('models/'.$task.'/model.safetensors', 'Mocked process fixture only.');
        }
        Storage::disk('local')->put('models/manifest.json', json_encode(['schema_version' => 1, 'models' => ConcernModelReader::MODELS]));
        config(['concern_ai.enabled' => true, 'concern_ai.profile' => 'semantic-v1',
            'concern_ai.python' => PHP_BINARY, 'concern_ai.model_directory' => Storage::disk('local')->path('models')]);
        Process::preventStrayProcesses();
        $this->fakeResult($this->semanticResult());
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public static function semanticMappings(): array
    {
        return [
            'academic' => ['academic', 'subject_consultation', null, true],
            'attendance' => ['attendance', 'subject_consultation', null, true],
            'performance' => ['performance', 'subject_consultation', null, true],
            'advising' => ['advising', 'academic_advising', null, true],
            'other' => ['other', 'general_consultation', null, true],
            'welfare' => ['welfare', 'student_welfare', 'referral_required', false],
            'behavioral' => ['behavioral', null, 'manual_category', false],
            'referral' => ['referral', null, 'referral_required', false],
        ];
    }

    #[DataProvider('semanticMappings')]
    public function test_semantic_label_is_separate_from_the_bounded_operational_candidate(
        string $label, ?string $candidate, ?string $reason, bool $usable
    ): void {
        $before = $this->recordSnapshot();
        $this->fakeResult($this->semanticResult($label));
        $this->analyze()->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('profile', 'semantic-v1')->assertJsonPath('semantic_category.code', $label)
            ->assertJsonPath('semantic_category.name', ConcernModelReader::SEMANTIC_CATEGORIES[$label])
            ->assertJsonPath('semantic_category.uncertain', false)
            ->assertJsonPath('category.code', $candidate)->assertJsonPath('category.mapping_reason', $reason)
            ->assertJsonPath('usable_category', $usable)->assertJsonPath('review_required', true)
            ->assertJsonPath('priority.label', 'Normal')->assertJsonPath('priority.display_label', 'Moderate');
        $this->assertSame($before, $this->recordSnapshot());
    }

    public function test_worker_receives_only_stored_text_and_explicit_candidate_profile(): void
    {
        Process::fake(function ($process) {
            $this->assertSame(['title' => $this->requestRecord->concern_title,
                'description' => $this->requestRecord->concern_description], json_decode($process->input, true));
            $this->assertSame(['--profile', 'semantic-v1'], array_slice($process->command, -2));
            $this->assertSame('1', $process->environment['HF_HUB_OFFLINE']);
            $this->assertFalse($process->environment['HF_TOKEN']);
            return Process::result(json_encode($this->semanticResult()));
        });
        $this->analyze()->assertOk();
    }

    public function test_semantic_profile_rejects_legacy_mismatched_and_malformed_output(): void
    {
        $valid = $this->semanticResult();
        $cases = [];
        $cases['missing profile'] = $valid; unset($cases['missing profile']['profile']);
        $cases['wrong profile'] = array_replace($valid, ['profile' => 'routing-v1']);
        $cases['null profile'] = array_replace($valid, ['profile' => null]);
        $cases['routing label'] = $valid;
        unset($cases['routing label']['classification']['semantic_label']);
        $cases['routing label']['classification']['category_code'] = 'subject_consultation';
        $cases['mixed label keys'] = $valid; $cases['mixed label keys']['classification']['category_code'] = 'subject_consultation';
        $cases['extra score'] = $valid; $cases['extra score']['classification']['scores']['policy_exception'] = 0;
        $cases['missing score'] = $valid; unset($cases['missing score']['classification']['scores']['referral']);
        $cases['wrong winner'] = $valid; $cases['wrong winner']['classification']['semantic_label'] = 'welfare';
        $cases['non numeric score'] = $valid; $cases['non numeric score']['classification']['scores']['other'] = '0.01';
        $cases['unnormalized'] = $valid; $cases['unnormalized']['classification']['scores']['other'] = 0.1;
        $before = $this->recordSnapshot();
        foreach ($cases as $name => $result) {
            $this->travel(61)->seconds();
            $this->fakeResult($result);
            $this->analyze()->assertStatus(503)->assertJsonPath('message', ConcernModelReader::UNAVAILABLE);
            $this->assertSame($before, $this->recordSnapshot(), $name);
        }
    }

    public function test_default_routing_profile_accepts_versioned_and_unversioned_legacy_output_only(): void
    {
        config(['concern_ai.profile' => 'routing-v1']);
        $result = $this->semanticResult();
        $result['profile'] = 'routing-v1';
        $result['classification'] = ['category_code' => 'subject_consultation', 'score' => 0.88,
            'scores' => ['subject_consultation' => 0.88, 'academic_advising' => 0.03,
                'policy_exception' => 0.03, 'student_welfare' => 0.03, 'general_consultation' => 0.03]];
        foreach ([true, false] as $versioned) {
            $legacy = $result;
            if (! $versioned) unset($legacy['profile']);
            $this->fakeResult($legacy);
            $this->analyze()->assertOk()->assertJsonPath('profile', 'routing-v1')
                ->assertJsonPath('semantic_category', null)->assertJsonPath('category.code', 'subject_consultation')
                ->assertJsonPath('usable_category', true);
        }
        $this->fakeResult($this->semanticResult());
        $this->analyze()->assertStatus(503);
        $result['profile'] = null;
        $this->fakeResult($result);
        $this->analyze()->assertStatus(503);
    }

    public function test_invalid_config_profile_fails_before_any_process(): void
    {
        config(['concern_ai.profile' => 'semantic-latest']);
        $this->analyze()->assertStatus(503);
        Process::assertNothingRan();
    }

    public function test_weak_close_or_truncated_semantics_cannot_populate_the_review_form(): void
    {
        $weak = $this->semanticResult();
        $weak['classification'] = ['semantic_label' => 'academic', 'score' => 0.7,
            'scores' => array_replace(array_fill_keys(array_keys(ConcernModelReader::SEMANTIC_CATEGORIES), 0.025),
                ['academic' => 0.7, 'performance' => 0.15])];
        $close = $this->semanticResult();
        $close['classification'] = ['semantic_label' => 'academic', 'score' => 0.46,
            'scores' => array_replace(array_fill_keys(array_keys(ConcernModelReader::SEMANTIC_CATEGORIES), 0.02),
                ['academic' => 0.46, 'performance' => 0.42])];
        $truncated = array_replace($this->semanticResult(), ['truncated' => true]);
        foreach ([$weak, $close, $truncated] as $result) {
            $this->fakeResult($result);
            $this->analyze()->assertOk()->assertJsonPath('semantic_category.uncertain', true)
                ->assertJsonPath('category.uncertain', true)->assertJsonPath('usable_category', false);
        }
    }

    public function test_academic_mapping_requires_a_current_verified_enrolled_link_for_this_student_and_term(): void
    {
        $item = $this->requestRecord->studyLoadItem;
        $load = $item->studyLoad;
        $originalRequest = $this->requestRecord->getAttributes();
        $originalLoad = $load->getAttributes();
        $otherStudentItem = StudyLoadItem::whereHas('studyLoad',
            fn ($query) => $query->where('student_user_id', User::where('email', 'student2@consulta.ai')->value('id')))
            ->firstOrFail();
        $this->assertNotSame($item->study_load_id, $otherStudentItem->study_load_id);
        $checks = [
            fn () => $this->requestRecord->update(['request_type' => 'general']),
            fn () => $this->requestRecord->update(['study_load_item_id' => null]),
            fn () => $item->update(['enrollment_status' => 'dropped']),
            fn () => $load->update(['verified_at' => null]),
            fn () => $this->requestRecord->update(['study_load_item_id' => $otherStudentItem->id]),
            fn () => $this->requestRecord->update(['academic_term_id' => AcademicTerm::create([
                'term_name' => 'Different inactive term', 'academic_year' => '2025-2026', 'semester' => 'First Semester',
                'start_date' => '2025-06-01', 'end_date' => '2025-10-01', 'is_active' => false])->id]),
        ];
        foreach ($checks as $change) {
            $change();
            $this->analyze()->assertOk()->assertJsonPath('category.code', null)
                ->assertJsonPath('category.mapping_reason', 'subject_required')->assertJsonPath('usable_category', false);
            $this->requestRecord->setRawAttributes($originalRequest)->save();
            $load->setRawAttributes($originalLoad)->save();
            $item->update(['enrollment_status' => 'enrolled']);
        }
    }

    public function test_ambiguous_current_terms_prevent_subject_mapping(): void
    {
        AcademicTerm::create(['term_name' => 'Overlapping current term', 'academic_year' => '2026-2027',
            'semester' => 'Second Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-01', 'is_active' => true]);
        $this->analyze()->assertOk()->assertJsonPath('category.mapping_reason', 'subject_required')
            ->assertJsonPath('usable_category', false);
    }

    public function test_subject_change_during_inference_is_rechecked_before_mapping(): void
    {
        Process::fake(function () {
            $this->requestRecord->studyLoadItem()->update(['enrollment_status' => 'dropped']);
            return Process::result(json_encode($this->semanticResult('attendance')));
        });
        $this->analyze()->assertOk()->assertJsonPath('category.mapping_reason', 'subject_required')
            ->assertJsonPath('usable_category', false);
    }

    public function test_inactive_candidate_requires_manual_selection_without_replacing_policy_choice(): void
    {
        ConcernCategory::where('category_code', 'academic_advising')->update(['is_active' => false]);
        $this->fakeResult($this->semanticResult('advising'));
        $this->analyze()->assertOk()->assertJsonPath('category.mapping_reason', 'category_unavailable')
            ->assertJsonPath('category.id', null)->assertJsonPath('usable_category', false);
        $this->assertTrue(ConcernCategory::where('category_code', 'policy_exception')->where('is_active', true)->exists());
    }

    public function test_faculty_authored_semantics_never_use_or_return_student_sentiment(): void
    {
        $service = app(FacultyConsultationRequestService::class);
        $selection = $service->selection($this->faculty, $this->requestRecord->student_id,
            'class', $this->requestRecord->study_load_item_id);
        $this->requestRecord = $service->submit($this->faculty, [
            'student_id' => $this->requestRecord->student_id, 'context' => 'class',
            'study_load_item_id' => $this->requestRecord->study_load_item_id,
            'context_version' => $selection['context_version'],
            'concern_title' => 'Coursework progress review',
            'concern_description' => 'I would like to discuss the fictional student coursework and lesson progress.',
            'student_visibility_acknowledgment' => true,
        ]);
        $this->requestRecord->update(['priority' => 'Low']);
        $this->requestRecord->triageLog->update(['suggested_priority' => 'Low']);
        $before = $this->analyze()->assertOk()->assertJsonPath('input_source', 'faculty')
            ->assertJsonPath('sentiment', null)->json('priority');
        $result = $this->semanticResult('performance');
        $result['sentiment'] = ['label' => 'negative', 'score' => 0.98, 'scores' => ['negative' => 0.98, 'neutral' => 0.01, 'positive' => 0.01]];
        $this->fakeResult($result);
        $this->analyze()->assertOk()->assertJsonPath('sentiment', null)->assertJsonPath('priority', $before)
            ->assertJsonPath('priority.label', 'Low')->assertJsonPath('priority.display_label', 'Low');
        $this->assertStringNotContainsString('Negative sentiment', implode(' ', $before['factors']));
    }

    public function test_existing_urgent_is_not_relabeled_or_lowered_by_semantic_candidate(): void
    {
        $this->requestRecord->update(['priority' => 'Urgent']);
        $this->requestRecord->triageLog->update(['suggested_priority' => 'Urgent']);
        $this->analyze()->assertOk()->assertJsonPath('priority.label', 'Urgent')
            ->assertJsonPath('priority.display_label', 'Urgent')->assertJsonPath('priority.score', 100);
    }

    private function semanticResult(string $label = 'academic'): array
    {
        $scores = array_fill_keys(array_keys(ConcernModelReader::SEMANTIC_CATEGORIES), 0.01);
        $scores[$label] = 0.93;
        return ['engine' => 'local_transformers', 'profile' => 'semantic-v1',
            'models' => ConcernModelReader::MODELS, 'truncated' => false,
            'classification' => ['semantic_label' => $label, 'score' => 0.93, 'scores' => $scores],
            'sentiment' => ['label' => 'positive', 'score' => 0.8, 'scores' => ['negative' => 0.1, 'neutral' => 0.1, 'positive' => 0.8]]];
    }

    private function fakeResult(array $result): void
    {
        Process::fake(fn () => Process::result(json_encode($result)));
    }

    private function analyze()
    {
        return $this->actingAs($this->faculty)->postJson(route('faculty.requests.analyze', $this->requestRecord));
    }

    private function recordSnapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(),
            ['consultation_requests', 'consultation_cases', 'ai_assessments', 'routing_decisions', 'appointments']);
    }
}
