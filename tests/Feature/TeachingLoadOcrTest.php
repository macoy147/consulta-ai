<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TeachingLoadOcrParser;
use App\Services\TrOcrReader;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TeachingLoadOcrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        config(['ocr.trocr.enabled' => false]);
    }

    public function test_faculty_can_parse_text_without_saving_or_changing_academic_data(): void
    {
        $faculty = $this->faculty();
        $this->actingAs($faculty)->postJson(route('faculty.teaching-load.ocr.parse'), ['raw_text' => $this->sampleText()])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('fields.faculty_name', 'Jordan Example')
            ->assertJsonPath('fields.faculty_id', 'SAMPLE-FAC-01')
            ->assertJsonPath('subjects.0.section', '4A')->assertJsonCount(2, 'subjects');
        Storage::disk('local')->assertMissing('ocr/teaching-load/'.$faculty->id.'/draft.json');
        foreach (['class_offerings', 'faculty_assignments', 'availability_slots', 'study_loads', 'study_load_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_reviewed_save_is_owned_private_unverified_and_preserves_all_official_records(): void
    {
        $this->seed(ConsultaDemoSeeder::class);
        $faculty = User::where('role', User::ROLE_FACULTY)->firstOrFail();
        $tables = ['users', 'staff_profiles', 'academic_terms', 'subjects', 'class_offerings', 'faculty_assignments', 'availability_slots', 'study_loads', 'study_load_items'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $payload = $this->draftPayload();
        $payload['verified'] = true;
        $payload['document_type'] = 'study_load';
        $payload['faculty_user_id'] = 99999;
        $payload['fields']['faculty_id'] = '../99999';
        $payload['raw_text'] = "  \n".$this->sampleText()."\n  ";
        $response = $this->actingAs($faculty)->postJson(route('faculty.teaching-load.ocr.draft'), $payload)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('draft.verified', false)->assertJsonPath('draft.document_type', 'teaching_load')
            ->assertJsonPath('draft.raw_text', $payload['raw_text'])->assertJsonPath('draft.reader', 'tesseract');
        $path = 'ocr/teaching-load/'.$faculty->id.'/draft.json';
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        Storage::disk('local')->assertMissing('ocr/teaching-load/99999/draft.json');
        Storage::disk('local')->assertMissing('ocr/study-load/'.$faculty->id.'/draft.json');
        $this->assertSame($response->json('draft'), json_decode(Storage::disk('local')->get($path), true));
        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame('private', Storage::disk('local')->getVisibility($path));
        }
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson(), $table.' must not change');
        }
    }

    public function test_each_faculty_can_only_reopen_and_replace_their_own_draft(): void
    {
        $first = $this->faculty();
        $second = $this->faculty();
        $this->actingAs($first)->postJson(route('faculty.teaching-load.ocr.draft'), $this->draftPayload())->assertOk();
        $this->actingAs($second)->get(route('faculty.teaching-load.ocr'))->assertOk()->assertViewHas('draft', null);
        $payload = $this->draftPayload();
        $payload['fields']['faculty_name'] = 'Second Example';
        $this->postJson(route('faculty.teaching-load.ocr.draft'), $payload)->assertOk();
        $this->actingAs($first)->get(route('faculty.teaching-load.ocr'))->assertOk()
            ->assertViewHas('draft', fn ($draft) => $draft['fields']['faculty_name'] === 'Jordan Example');
        $payload['fields']['faculty_name'] = 'Corrected Example';
        $this->postJson(route('faculty.teaching-load.ocr.draft'), $payload)->assertOk();
        $this->assertCount(1, Storage::disk('local')->files('ocr/teaching-load/'.$first->id));
        $this->actingAs($second)->get(route('faculty.teaching-load.ocr'))->assertOk()
            ->assertViewHas('draft', fn ($draft) => $draft['fields']['faculty_name'] === 'Second Example');
    }

    public function test_guests_other_roles_and_inactive_faculty_cannot_access_any_ocr_endpoint(): void
    {
        $this->mock(TrOcrReader::class, fn (MockInterface $mock) => $mock->shouldNotReceive('readTeachingLoad'));
        $endpoints = ['parse' => ['raw_text' => $this->sampleText()], 'draft' => $this->draftPayload(), 'recognize' => ['image' => $this->sampleImage()]];
        $this->get(route('faculty.teaching-load.ocr'))->assertRedirect(route('login'));
        foreach ($endpoints as $action => $payload) {
            $this->post(route('faculty.teaching-load.ocr.'.$action), $payload)->assertRedirect(route('login'));
        }
        foreach ([User::ROLE_STUDENT, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO, User::ROLE_ADMIN] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('faculty.teaching-load.ocr'))->assertForbidden();
            foreach ($endpoints as $action => $payload) {
                $this->postJson(route('faculty.teaching-load.ocr.'.$action), $payload)->assertForbidden();
            }
        }
        $inactive = $this->faculty(['account_status' => 'inactive']);
        $this->actingAs($inactive)->get(route('faculty.teaching-load.ocr'))->assertRedirect(route('login'));
        foreach ($endpoints as $action => $payload) {
            $this->actingAs($inactive)->post(route('faculty.teaching-load.ocr.'.$action), $payload)->assertRedirect(route('login'));
        }
        $this->assertSame([], Storage::disk('local')->allFiles('ocr'));
    }

    public function test_invalid_review_identity_reader_or_bounds_cannot_overwrite_a_saved_draft(): void
    {
        $faculty = $this->faculty();
        $this->actingAs($faculty)->postJson(route('faculty.teaching-load.ocr.draft'), $this->draftPayload())->assertOk();
        $path = 'ocr/teaching-load/'.$faculty->id.'/draft.json';
        $saved = Storage::disk('local')->get($path);
        $cases = [
            ['review_confirmed', false], ['fields.faculty_name', ''], ['fields.faculty_id', ''],
            ['fields.faculty_name', str_repeat('x', 151)], ['fields.faculty_id', str_repeat('x', 51)],
            ['fields.department', str_repeat('x', 151)], ['fields.semester', str_repeat('x', 81)],
            ['fields.school_year', str_repeat('x', 41)], ['fields.unknown_field', 'injected'],
            ['subjects', []], ['subjects.0.edp_code', ''], ['subjects.0.subject_code', ''],
            ['subjects.0.section', str_repeat('x', 81)], ['subjects.0.room', str_repeat('x', 101)],
            ['subjects.0.verified', true], ['raw_text', str_repeat('x', 40001)],
            ['is_sample', 'invalid'], ['reader', 'invented-model'],
        ];
        foreach ($cases as [$field, $value]) {
            $payload = $this->draftPayload();
            data_set($payload, $field, $value);
            $this->postJson(route('faculty.teaching-load.ocr.draft'), $payload)->assertUnprocessable();
            $this->assertSame($saved, Storage::disk('local')->get($path), $field);
        }
        $payload = $this->draftPayload();
        $payload['subjects'] = array_fill(0, 41, $payload['subjects'][0]);
        $this->postJson(route('faculty.teaching-load.ocr.draft'), $payload)->assertUnprocessable()->assertJsonValidationErrors('subjects');
        $this->assertSame($saved, Storage::disk('local')->get($path));
    }

    public function test_invalid_raw_text_returns_bounded_validation_errors(): void
    {
        $this->actingAs($this->faculty());
        foreach (['', ['not' => 'text'], str_repeat('x', 40001)] as $text) {
            $this->postJson(route('faculty.teaching-load.ocr.parse'), ['raw_text' => $text])
                ->assertUnprocessable()->assertJsonValidationErrors('raw_text');
        }
    }

    public function test_recognition_uses_shared_reader_and_returns_faculty_fields_without_saving(): void
    {
        $this->mock(TrOcrReader::class, function (MockInterface $mock) {
            $mock->shouldReceive('readTeachingLoad')->once()->withArgs(fn ($image) => $image instanceof UploadedFile)
                ->andReturn(['text' => $this->sampleText(), 'engine' => 'trocr', 'model' => TrOcrReader::MODEL, 'revision' => TrOcrReader::REVISION]);
        });
        $faculty = $this->faculty();
        $this->actingAs($faculty)->postJson(route('faculty.teaching-load.ocr.recognize'), ['image' => $this->sampleImage()])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('engine', 'trocr')
            ->assertJsonPath('fields.faculty_name', 'Jordan Example')->assertJsonCount(2, 'subjects');
        Storage::disk('local')->assertMissing('ocr/teaching-load/'.$faculty->id.'/draft.json');
        $this->assertDatabaseCount('faculty_assignments', 0);
        $this->assertDatabaseCount('availability_slots', 0);
    }

    public function test_invalid_images_never_reach_reader_and_unavailable_reader_preserves_draft(): void
    {
        $faculty = $this->faculty();
        $this->actingAs($faculty)->postJson(route('faculty.teaching-load.ocr.draft'), $this->draftPayload())->assertOk();
        $path = 'ocr/teaching-load/'.$faculty->id.'/draft.json';
        $saved = Storage::disk('local')->get($path);
        $this->mock(TrOcrReader::class, function (MockInterface $mock) {
            $mock->shouldReceive('readTeachingLoad')->once()->andThrow(new HttpException(503, 'TrOCR is unavailable. Choose Standard or try again later.'));
        });
        $huge = file_get_contents(base_path('public/samples/study-load-sample.png'));
        $huge = substr_replace($huge, pack('NN', 12000, 12000), 16, 8);
        foreach ([null, '../secret.png', UploadedFile::fake()->createWithContent('bad.png', 'not an image'),
            UploadedFile::fake()->create('oversized.png', 8193, 'image/png'),
            UploadedFile::fake()->createWithContent('huge.png', $huge)] as $image) {
            $this->postJson(route('faculty.teaching-load.ocr.recognize'), ['image' => $image])->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        $this->travel(61)->seconds();
        $this->postJson(route('faculty.teaching-load.ocr.recognize'), ['image' => $this->sampleImage()])
            ->assertStatus(503)->assertJsonPath('message', 'TrOCR is unavailable. Choose Standard or try again later.');
        $this->assertSame($saved, Storage::disk('local')->get($path));
    }

    private function faculty(array $attributes = []): User
    {
        return User::factory()->create(['role' => User::ROLE_FACULTY] + $attributes);
    }

    private function sampleText(): string
    {
        return "FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD\nFaculty name: Jordan Example\nFaculty ID: SAMPLE-FAC-01\nDepartment: Sample Computing Department\nSemester: First Semester\nSchool year: 2026-2027\nEDP CODE SUBJECT TYPE UNITS SECTION DAYS TIME ROOM\nEDP-401-A IT401 LEC 3 4A MWF 08:00-09:00 R-401\nEDP-401-A IT401 LEC 3 4A SAT 10:00-11:00 R-401";
    }

    private function draftPayload(): array
    {
        $parsed = (new TeachingLoadOcrParser)->parse($this->sampleText());

        return ['fields' => $parsed['fields'], 'subjects' => $parsed['subjects'], 'raw_text' => $this->sampleText(), 'is_sample' => true, 'reader' => 'tesseract', 'review_confirmed' => true];
    }

    private function sampleImage(): UploadedFile
    {
        return new UploadedFile(base_path('public/samples/study-load-sample.png'), 'fictional-load.png', 'image/png', null, true);
    }
}
