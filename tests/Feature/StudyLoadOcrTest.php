<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\StudyLoadOcrParser;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudyLoadOcrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_student_can_parse_sample_text_without_saving_or_changing_enrollment(): void
    {
        $student = User::factory()->create();
        $this->actingAs($student)->postJson(route('student.study-load.ocr.parse'), ['raw_text' => $this->sampleText()])
            ->assertOk()
            ->assertJsonPath('fields.student_name', 'Alex Sample')
            ->assertJsonPath('fields.student_id', '20000001')
            ->assertJsonPath('subjects.1.edp_code', 'EDP-312-A')
            ->assertJsonCount(3, 'subjects');

        Storage::disk('local')->assertMissing('ocr/study-load/'.$student->id.'/draft.json');
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('study_load_items', 0);
    }

    public function test_saved_reviewed_draft_is_private_unverified_and_does_not_change_official_records(): void
    {
        $this->seed(ConsultaDemoSeeder::class);
        $student = User::where('email', 'student@consulta.ai')->firstOrFail();
        $tables = ['users', 'student_profiles', 'study_loads', 'study_load_items', 'class_offerings', 'faculty_assignments'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        $payload = $this->draftPayload();
        $payload['verified'] = true;
        $payload['student_user_id'] = 9999;
        $response = $this->actingAs($student)->postJson(route('student.study-load.ocr.draft'), $payload)
            ->assertOk()
            ->assertJsonPath('draft.verified', false)
            ->assertJsonPath('draft.is_sample', true)
            ->assertJsonPath('draft.raw_text', $this->sampleText())
            ->assertJsonPath('draft.fields.student_id', '20000001');

        $path = 'ocr/study-load/'.$student->id.'/draft.json';
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        // POSIX visibility bits are unavailable on Windows; privacy there
        // comes from the local disk being outside the public web directory.
        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame('private', Storage::disk('local')->getVisibility($path));
        }
        $this->assertSame($response->json('draft'), json_decode(Storage::disk('local')->get($path), true));
        Storage::disk('local')->assertMissing('ocr/study-load/9999/draft.json');
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson(), $table.' must remain unchanged');
        }
    }

    public function test_draft_is_visible_only_to_its_owner_and_replaced_only_within_that_account(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->actingAs($first)->postJson(route('student.study-load.ocr.draft'), $this->draftPayload())->assertOk();
        $this->actingAs($second)->get(route('student.study-load.ocr'))->assertOk()->assertViewHas('draft', null);

        $payload = $this->draftPayload();
        $payload['fields']['student_name'] = 'Second sample';
        $this->postJson(route('student.study-load.ocr.draft'), $payload)->assertOk();
        $this->actingAs($first)->get(route('student.study-load.ocr'))->assertOk()
            ->assertViewHas('draft', fn ($draft) => $draft['fields']['student_name'] === 'Alex Sample');

        $payload['fields']['student_name'] = 'First sample corrected';
        $this->postJson(route('student.study-load.ocr.draft'), $payload)->assertOk();
        $this->assertCount(1, Storage::disk('local')->files('ocr/study-load/'.$first->id));
        $this->actingAs($second)->get(route('student.study-load.ocr'))->assertOk()
            ->assertViewHas('draft', fn ($draft) => $draft['fields']['student_name'] === 'Second sample');
    }

    public function test_guests_other_roles_and_inactive_students_cannot_access_ocr(): void
    {
        $this->get(route('student.study-load.ocr'))->assertRedirect(route('login'));
        foreach ([User::ROLE_FACULTY, User::ROLE_ADMIN, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->get(route('student.study-load.ocr'))->assertForbidden();
            $this->postJson(route('student.study-load.ocr.parse'), ['raw_text' => $this->sampleText()])->assertForbidden();
            $this->postJson(route('student.study-load.ocr.draft'), $this->draftPayload())->assertForbidden();
        }

        $inactive = User::factory()->create(['account_status' => 'inactive']);
        $this->actingAs($inactive)->get(route('student.study-load.ocr'))->assertRedirect(route('login'));
        $this->actingAs($inactive)->postJson(route('student.study-load.ocr.draft'), $this->draftPayload())->assertRedirect(route('login'));
        $this->assertSame([], Storage::disk('local')->allFiles('ocr'));
    }

    public function test_invalid_or_oversized_text_returns_json_validation_errors(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['', ['not' => 'text'], str_repeat('x', 40001)] as $text) {
            $this->postJson(route('student.study-load.ocr.parse'), ['raw_text' => $text])
                ->assertUnprocessable()->assertJsonValidationErrors('raw_text');
        }
    }

    public function test_draft_requires_review_identity_subjects_and_bounded_fields(): void
    {
        $student = User::factory()->create();
        $this->actingAs($student);
        $cases = [
            ['review_confirmed', false],
            ['fields.student_name', ''],
            ['fields.student_id', ''],
            ['fields.program', str_repeat('x', 256)],
            ['subjects', []],
            ['subjects.0.edp_code', ''],
            ['subjects.0.subject_code', ''],
            ['subjects.0.room', str_repeat('x', 101)],
            ['raw_text', str_repeat('x', 40001)],
            ['is_sample', 'not-a-boolean'],
        ];
        foreach ($cases as [$field, $value]) {
            $payload = $this->draftPayload();
            data_set($payload, $field, $value);
            $this->postJson(route('student.study-load.ocr.draft'), $payload)
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $payload = $this->draftPayload();
        $payload['subjects'] = array_fill(0, 41, $payload['subjects'][0]);
        $this->postJson(route('student.study-load.ocr.draft'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('subjects');
        Storage::disk('local')->assertMissing('ocr/study-load/'.$student->id.'/draft.json');
    }

    private function sampleText(): string
    {
        return file_get_contents(base_path('tests/Fixtures/study-load-sample.txt'));
    }

    private function draftPayload(): array
    {
        $parsed = (new StudyLoadOcrParser)->parse($this->sampleText());

        return ['fields' => $parsed['fields'], 'subjects' => $parsed['subjects'], 'raw_text' => $this->sampleText(), 'is_sample' => true, 'review_confirmed' => true];
    }
}
