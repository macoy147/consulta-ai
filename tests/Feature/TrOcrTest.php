<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TrOcrReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

class TrOcrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Process::preventStrayProcesses();
        $disk = Storage::disk('local');
        $disk->put('model/model.safetensors', 'fake weights: process is mocked');
        foreach (TrOcrReader::REQUIRED_FILES as $file) {
            $disk->put('model/'.$file, 'fake local model file: process is mocked');
        }
        $disk->put('model/consulta-model.json', json_encode(['model' => TrOcrReader::MODEL, 'revision' => TrOcrReader::REVISION]));
        config(['ocr.trocr.enabled' => true, 'ocr.trocr.python' => PHP_BINARY, 'ocr.trocr.model_directory' => $disk->path('model')]);
    }

    public function test_real_upload_uses_private_temporary_path_and_returns_review_without_saving_records(): void
    {
        $student = User::factory()->create();
        Process::fake(function ($process) {
            $this->assertIsArray($process->command);
            $this->assertSame('--image', $process->command[2]);
            $path = $process->command[3];
            $this->assertStringStartsWith(Storage::disk('local')->path('ocr-runtime/'), $path);
            $this->assertFileExists($path);
            $this->assertSame(hash_file('sha256', base_path('public/samples/study-load-sample.png')), hash_file('sha256', $path));
            $this->assertSame('1', $process->environment['HF_HUB_OFFLINE']);
            $this->assertFalse($process->environment['HF_TOKEN']);

            return Process::result(json_encode($this->workerResult()));
        });
        $this->actingAs($student)->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('engine', 'trocr')->assertJsonPath('model', TrOcrReader::MODEL)
            ->assertJsonPath('fields.student_id', '20000001')->assertJsonCount(3, 'subjects');
        Process::assertRanTimes(fn () => true, 1);
        $this->assertNoTemporaryImages();
        Storage::disk('local')->assertMissing('ocr/study-load/'.$student->id.'/draft.json');
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('study_load_items', 0);
        $this->assertDatabaseCount('class_offerings', 0);
    }

    public function test_guest_wrong_roles_and_inactive_accounts_cannot_execute_model(): void
    {
        Process::fake();
        $this->post(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])->assertRedirect(route('login'));
        foreach ([User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO, User::ROLE_ADMIN] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['account_status' => 'inactive']))
            ->post(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])->assertRedirect(route('login'));
        Process::assertNothingRan();
    }

    public function test_missing_invalid_oversized_or_excessive_pixel_images_never_start_model(): void
    {
        Process::fake();
        $this->actingAs(User::factory()->create());
        $largeHeader = file_get_contents(base_path('public/samples/study-load-sample.png'));
        $largeHeader = substr_replace($largeHeader, pack('NN', 12000, 12000), 16, 8);
        foreach ([null, 'C:/private/image.png', UploadedFile::fake()->createWithContent('file.png', 'not an image'),
            UploadedFile::fake()->createWithContent('file.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->create('large.png', 8193, 'image/png'),
            UploadedFile::fake()->createWithContent('wide.png', $largeHeader)] as $file) {
            $this->postJson(route('student.study-load.ocr.recognize'), ['image' => $file])
                ->assertUnprocessable()->assertJsonValidationErrors('image');
        }
        Process::assertNothingRan();
        $this->assertNoTemporaryImages();
    }

    public function test_unavailable_reader_returns_concise_error_and_disabled_option(): void
    {
        Process::fake();
        config(['ocr.trocr.enabled' => false]);
        $this->actingAs(User::factory()->create())->get(route('student.study-load.ocr'))
            ->assertOk()->assertViewHas('trocrAvailable', false)->assertSee('TrOCR unavailable');
        $this->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])
            ->assertStatus(503)->assertJsonPath('message', 'TrOCR is unavailable. Choose Standard or try again later.');
        Process::assertNothingRan();
        $this->assertNoTemporaryImages();
    }

    public function test_wrong_model_revision_and_missing_weights_are_unavailable(): void
    {
        $reader = app(TrOcrReader::class);
        $this->assertTrue($reader->available());
        Storage::disk('local')->put('model/consulta-model.json', '{"model":"untrusted","revision":"other"}');
        $this->assertFalse($reader->available());
        Storage::disk('local')->delete('model/model.safetensors');
        $this->assertFalse($reader->available());
    }

    public function test_busy_reader_does_not_start_another_process_or_retain_image(): void
    {
        Process::fake();
        Storage::disk('local')->makeDirectory('ocr-runtime');
        $lock = fopen(Storage::disk('local')->path('ocr-runtime/reader.lock'), 'c');
        flock($lock, LOCK_EX | LOCK_NB);
        try {
            $this->actingAs(User::factory()->create())->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])
                ->assertStatus(429)->assertHeader('Retry-After', '10');
            Process::assertNothingRan();
            $this->assertNoTemporaryImages();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function test_invalid_worker_response_is_not_exposed_and_upload_is_always_deleted(): void
    {
        $badResults = ['SECRET invalid json', json_encode($this->workerResult(['model' => 'wrong'])),
            json_encode($this->workerResult(['revision' => 'wrong'])), json_encode($this->workerResult(['engine' => 'tesseract'])),
            json_encode($this->workerResult(['text' => ['SECRET']])), json_encode($this->workerResult(['text' => str_repeat('x', 40001)]))];
        foreach ($badResults as $output) {
            Process::fake(fn () => Process::result($output, 'SECRET worker diagnostic'));
            $this->actingAs(User::factory()->create())->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])
                ->assertStatus(503)->assertDontSee('SECRET');
            $this->assertNoTemporaryImages();
        }
    }

    public function test_worker_failure_and_start_failure_clean_up_and_release_lock(): void
    {
        $this->actingAs(User::factory()->create());
        Process::fake(fn () => Process::result('{"ok":false,"error":{"code":"model_error","message":"SECRET"}}', 'SECRET', 1));
        $this->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])->assertStatus(503)->assertDontSee('SECRET');
        $this->assertNoTemporaryImages();
        Process::fake(function () { throw new \RuntimeException('SECRET model path'); });
        $this->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])->assertStatus(503)->assertDontSee('SECRET');
        $this->assertNoTemporaryImages();
        Process::fake(fn () => Process::result(json_encode($this->workerResult())));
        $this->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])->assertOk();
    }

    public function test_blank_page_is_validation_failure_without_fallback(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['blank_image', 'no_text', 'too_much_text', 'too_many_lines'] as $index => $code) {
            Process::fake(fn () => Process::result(json_encode(['ok' => false, 'error' => ['code' => $code, 'message' => 'PRIVATE']]), '', 2));
            $this->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])
                ->assertUnprocessable()->assertDontSee('PRIVATE');
            Process::assertRanTimes(fn () => true, $index + 1);
            $this->assertNoTemporaryImages();
        }
    }

    public function test_interrupted_uploads_are_removed_without_deleting_unrelated_files(): void
    {
        Storage::disk('local')->put('ocr-runtime/11111111-1111-4111-8111-111111111111.image', 'stale private bytes');
        Storage::disk('local')->put('ocr-runtime/retained.txt', 'unrelated');
        $previousLimit = ini_get('max_execution_time');
        Process::fake(function () {
            $this->assertGreaterThan(210, (int) ini_get('max_execution_time'));
            Storage::disk('local')->assertMissing('ocr-runtime/11111111-1111-4111-8111-111111111111.image');
            return Process::result(json_encode($this->workerResult()));
        });
        $this->actingAs(User::factory()->create())->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])->assertOk();
        $this->assertNoTemporaryImages();
        Storage::disk('local')->assertExists('ocr-runtime/retained.txt');
        $this->assertSame($previousLimit, ini_get('max_execution_time'));
    }

    public function test_timeout_returns_safe_status_and_releases_temporary_image(): void
    {
        Process::fake(function () {
            throw new ProcessTimedOutException(new SymfonyTimeout(new SymfonyProcess(['private-command']), SymfonyTimeout::TYPE_GENERAL), Process::result());
        });
        $this->actingAs(User::factory()->create())->postJson(route('student.study-load.ocr.recognize'), ['image' => $this->sample()])
            ->assertStatus(504)->assertDontSee('private-command');
        $this->assertNoTemporaryImages();
    }

    public function test_reader_metadata_is_unverified_and_old_drafts_are_still_supported(): void
    {
        $student = User::factory()->create();
        $text = $this->workerResult()['text'];
        $payload = app(\App\Services\StudyLoadOcrParser::class)->parse($text)
            + ['raw_text' => $text, 'reader' => 'trocr', 'review_confirmed' => true, 'is_sample' => true];
        $this->actingAs($student)->postJson(route('student.study-load.ocr.draft'), $payload)
            ->assertOk()->assertJsonPath('draft.reader', 'trocr')->assertJsonPath('draft.verified', false);
        unset($payload['reader']);
        $this->postJson(route('student.study-load.ocr.draft'), $payload)->assertOk()->assertJsonPath('draft.reader', 'unknown');
        $payload['reader'] = 'invented-model';
        $this->postJson(route('student.study-load.ocr.draft'), $payload)->assertUnprocessable()->assertJsonValidationErrors('reader');
    }

    private function workerResult(array $overrides = []): array
    {
        return array_replace(['ok' => true, 'engine' => 'trocr', 'model' => TrOcrReader::MODEL, 'revision' => TrOcrReader::REVISION,
            'text' => file_get_contents(base_path('tests/Fixtures/study-load-sample.txt'))], $overrides);
    }

    private function sample(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('untrusted-client-filename.png', file_get_contents(base_path('public/samples/study-load-sample.png')));
    }

    private function assertNoTemporaryImages(): void
    {
        $images = array_filter(Storage::disk('local')->files('ocr-runtime'), fn ($path) => str_ends_with($path, '.image'));
        $this->assertSame([], array_values($images));
    }
}
