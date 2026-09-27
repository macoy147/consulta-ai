<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, ConsultationCase, ConsultationRequest, ConcernCategory, Referral, User};
use App\Services\{CaseLifecycleService, SessionTranscriptionAccess, SessionTranscriptionReader};
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\{DB, Process, Storage};
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeout;
use Symfony\Component\Process\Process as SymfonyProcess;

class SessionTranscriptionTest extends TestCase
{
    use RefreshDatabase;
    private ConsultationCase $case;
    private User $faculty;
    private AppointmentSchedule $meeting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-24 05:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->case = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail()->consultationCase;
        $this->faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
        $this->meeting = $this->meeting(1);
        Storage::fake('local');
        Process::preventStrayProcesses();
        $disk = Storage::disk('local');
        $entries = [];
        foreach (SessionTranscriptionReader::REQUIRED_FILES as $filename) {
            $contents = 'Mock model file '.$filename;
            $disk->put('transcription/model/'.$filename, $contents);
            $entries[] = ['name' => $filename, 'bytes' => strlen($contents), 'sha256' => hash('sha256', $contents)];
        }
        $disk->put('transcription/model-manifest.json', json_encode(['model_id' => SessionTranscriptionReader::MODEL,
            'revision' => SessionTranscriptionReader::REVISION, 'files' => $entries]));
        config(['session_transcription.enabled' => true, 'session_transcription.python' => PHP_BINARY,
            'session_transcription.model_directory' => $disk->path('transcription/model'),
            'session_transcription.manifest' => $disk->path('transcription/model-manifest.json'),
            'session_transcription.timeout' => 210, 'session_transcription.threads' => 2]);
        // Boundary loops exercise validation independently of the separately verified production rate limit.
        $this->withoutMiddleware(ThrottleRequests::class);
        Process::fake(fn () => Process::result(json_encode($this->workerResult())));
    }

    private function meeting(int $number, array $updates = [], bool $head = true): AppointmentSchedule
    {
        $row = AppointmentSchedule::create($updates + ['consultation_case_id' => $this->case->id,
            'student_id' => $this->case->student_id, 'provider_user_id' => $this->faculty->id,
            'proposed_by' => $this->faculty->id, 'meeting_number' => $number, 'revision' => 1,
            'mode' => 'Face-to-face', 'location_or_link' => 'Fictional test room', 'status' => 'completed',
            'scheduled_start' => now()->subDays(2)->addHours($number), 'scheduled_end' => now()->subDays(2)->addHours($number)->addMinutes(30),
            'student_confirmed_at' => now()->subDays(3), 'completed_at' => now()->subDay()]);
        if ($head) $this->case->update(['current_appointment_id' => $row->id]);
        return $row;
    }

    private function url(): string { return route('workflow.cases.transcription.preview', $this->case); }
    private function data(array $overrides = []): array
    {
        return $overrides + ['audio' => UploadedFile::fake()->createWithContent('private-original-name.wav', 'RIFF mocked only in isolated process tests'),
            'appointment_id' => $this->meeting->id, 'appointment_revision' => $this->meeting->revision, 'recording_permission' => true];
    }
    private function workerResult(): array
    {
        return ['ok' => true, 'engine' => 'whisper', 'model' => SessionTranscriptionReader::MODEL,
            'revision' => SessionTranscriptionReader::REVISION, 'language' => 'en', 'duration_ms' => 3000,
            'text' => 'We did not change the grade.', 'elapsed_ms' => 1000,
            'chunks' => [['start_ms' => 0, 'end_ms' => 3000, 'text' => 'We did not change the grade.', 'status' => 'transcribed']]];
    }
    private function snapshot(): array
    {
        return collect(['users', 'appointments', 'consultation_cases', 'consultation_requests', 'case_notes', 'case_events', 'audit_logs', 'system_notifications'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    public function test_case_page_lists_only_eligible_meetings_and_keeps_audio_out_of_the_notes_form(): void
    {
        $this->meeting(2, ['status' => 'confirmed', 'completed_at' => null]);
        $response = $this->actingAs($this->faculty)->get(route('faculty.cases.show', $this->case));
        $response->assertOk()->assertSee('id="session-transcription"', false)
            ->assertSee('id="transcription-audio"', false)->assertSee('Meeting 1')
            ->assertDontSee('name="audio"', false)->assertDontSee('name="recording_permission"', false);
        $meetings = $response->viewData('transcriptionAppointments');
        $this->assertSame([$this->meeting->id], $meetings->pluck('id')->all());
        $this->assertTrue($response->viewData('transcriptionAvailable'));
        config(['session_transcription.enabled' => false]);
        $this->get(route('faculty.cases.show', $this->case))->assertOk()->assertDontSee('id="session-transcription"', false);
        Process::assertNothingRan();
    }

    public function test_student_page_and_closed_case_have_no_transcription_controls(): void
    {
        $student = User::findOrFail($this->case->student_id);
        $this->actingAs($student)->get(route('student.cases.show', $this->case))->assertOk()
            ->assertDontSee('id="session-transcription"', false)->assertDontSee('js/session-transcription.js', false);
        $this->case->update(['case_status' => 'closed', 'closed_at' => now()]);
        $this->actingAs($this->faculty)->get(route('faculty.cases.show', $this->case))->assertOk()
            ->assertDontSee('id="session-transcription"', false);
        Process::assertNothingRan();
    }

    public function test_production_preview_obeys_email_verification_and_active_account_middleware(): void
    {
        config(['authentication.require_verified_email' => true]);
        $this->faculty->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertRedirect(route('verification.notice'));
        $this->faculty->forceFill(['email_verified_at' => now(), 'account_status' => 'inactive'])->save();
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertRedirect(route('login'));
        Process::assertNothingRan();
    }

    public function test_production_route_limits_attempts_without_launching_a_seventh_process(): void
    {
        $this->withMiddleware(ThrottleRequests::class)->actingAs($this->faculty);
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson($this->url(), $this->data())->assertOk();
        }
        $this->postJson($this->url(), $this->data())->assertStatus(429)->assertHeader('Retry-After');
        Process::assertRanTimes(fn () => true, 6);
        $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
    }

    public function test_preview_uses_fixed_offline_command_without_locks_and_persists_nothing(): void
    {
        $before = $this->snapshot(); $depth = DB::transactionLevel();
        Process::fake(function ($process) use ($depth) {
            $this->assertSame($depth, DB::transactionLevel());
            $this->assertSame(PHP_BINARY, $process->command[0]);
            $this->assertSame(base_path('tools/transcription/worker.py'), $process->command[1]);
            $this->assertSame(['--audio', '--model-dir', '--manifest', '--threads'], [$process->command[2], $process->command[4], $process->command[6], $process->command[8]]);
            $this->assertSame('2', $process->command[9]);
            $this->assertMatchesRegularExpression('/[0-9a-f-]{36}\.wav$/D', $process->command[3]);
            $this->assertStringNotContainsString('private-original-name', implode(' ', $process->command));
            $this->assertFileExists($process->command[3]);
            $this->assertSame('1', $process->environment['HF_HUB_OFFLINE']);
            $this->assertSame('1', $process->environment['TRANSFORMERS_OFFLINE']);
            $this->assertFalse($process->environment['HF_TOKEN']);
            $this->assertFalse($process->environment['HUGGING_FACE_HUB_TOKEN']);
            return Process::result(json_encode($this->workerResult()));
        });
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('review_required', true)
            ->assertJsonPath('appointment_id', $this->meeting->id)->assertJsonPath('text', 'We did not change the grade.')
            ->assertJsonMissingPath('elapsed_ms')->assertJsonMissingPath('ok');
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
    }

    public function test_guest_and_other_roles_and_unrelated_faculty_cannot_read_audio(): void
    {
        $this->postJson($this->url(), $this->data())->assertRedirect(route('login'));
        foreach (['student', 'admin', 'dean', 'guidance', 'faculty2'] as $name) {
            $this->app['session']->flush();
            $user = User::where('email', $name.'@consulta.ai')->firstOrFail();
            $this->actingAs($user)->postJson($this->url(), $this->data())->assertForbidden();
            $this->assertCount(0, app(SessionTranscriptionAccess::class)->appointments($this->case, $user));
        }
        Process::assertNothingRan();
    }

    public function test_exact_completed_historical_provider_can_read_but_other_history_is_not_listed(): void
    {
        $other = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $this->meeting(2, ['provider_user_id' => $other->id]);
        $third = $this->meeting(3, ['status' => 'confirmed', 'completed_at' => null, 'scheduled_start' => now()->addDays(2), 'scheduled_end' => now()->addDays(2)->addMinutes(30)]);
        $list = app(SessionTranscriptionAccess::class)->appointments($this->case, $this->faculty);
        $this->assertSame([$this->meeting->id], $list->pluck('id')->all());
        $this->assertSame(['id', 'revision', 'meeting_number', 'scheduled_date', 'scheduled_start_label'], array_keys($list->first()));
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertOk();
        $this->postJson($this->url(), $this->data(['appointment_id' => $third->id]))->assertUnprocessable();
    }

    public function test_invalid_completed_evidence_is_rejected_before_inference(): void
    {
        $original = $this->meeting->getAttributes();
        $other = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $this->actingAs($this->faculty);
        foreach ([['status' => 'confirmed'], ['student_confirmed_at' => null], ['completed_at' => null],
            ['completed_at' => now()->addHour()], ['scheduled_end' => now()->addHour()], ['cancelled_at' => now()],
            ['provider_user_id' => $other->id], ['student_id' => $other->id]] as $changes) {
            $this->meeting->forceFill($original)->save();
            $this->meeting->update($changes);
            $this->postJson($this->url(), $this->data())->assertUnprocessable();
        }
        Process::assertNothingRan();
    }

    public function test_stale_meeting_revision_and_closed_case_fail_without_model(): void
    {
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data(['appointment_revision' => 999]))->assertStatus(409);
        $this->case->update(['case_status' => 'closed', 'closed_at' => now()]);
        $this->postJson($this->url(), $this->data())->assertUnprocessable();
        $this->assertCount(0, app(SessionTranscriptionAccess::class)->appointments($this->case, $this->faculty));
        Process::assertNothingRan();
    }

    public function test_cross_case_meeting_is_rejected_without_inference(): void
    {
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data(['appointment_id' => 999999]))->assertUnprocessable();
        $request = $this->case->request->replicate(); $request->fill(['request_number' => 'CR-TRANSCRIPTION-FOREIGN', 'study_load_item_id' => null])->save();
        $foreign = $this->case->replicate(); $foreign->fill(['case_number' => 'CASE-TRANSCRIPTION-FOREIGN', 'consultation_request_id' => $request->id, 'current_appointment_id' => null])->save();
        $meeting = $this->meeting(1, ['consultation_case_id' => $foreign->id], false);
        $this->postJson($this->url(), $this->data(['appointment_id' => $meeting->id]))->assertUnprocessable();
        Process::assertNothingRan();
    }

    public function test_request_ownership_welfare_and_inactive_student_are_checked_fresh(): void
    {
        $this->actingAs($this->faculty);
        $request = $this->case->request;
        $original = $request->getAttributes();
        $request->update(['assigned_faculty_id' => User::where('email', 'faculty2@consulta.ai')->value('id')]);
        $this->postJson($this->url(), $this->data())->assertForbidden();
        $request->forceFill($original)->save();
        $request->update(['concern_category_id' => ConcernCategory::where('category_code', 'student_welfare')->value('id')]);
        $this->postJson($this->url(), $this->data())->assertForbidden();
        $request->forceFill($original)->save();
        $this->case->student->update(['account_status' => 'inactive']);
        $this->postJson($this->url(), $this->data())->assertForbidden();
        Process::assertNothingRan();
    }

    public function test_accepted_referral_does_not_grant_audio_permission(): void
    {
        $guidance = User::where('email', 'guidance@consulta.ai')->firstOrFail();
        Referral::create(['referral_number' => 'REF-TRANSCRIPTION', 'consultation_case_id' => $this->case->id,
            'referred_by' => $this->faculty->id, 'target_role' => User::ROLE_GUIDANCE_SAO, 'target_user_id' => $guidance->id,
            'reason' => 'Fictional referral.', 'minimum_necessary_summary' => 'Fictional minimum.', 'status' => 'accepted', 'referred_at' => now()]);
        $this->actingAs($guidance)->postJson($this->url(), $this->data())->assertForbidden();
        Process::assertNothingRan();
    }

    public function test_permission_unknown_fields_and_invalid_uploads_are_rejected(): void
    {
        $this->actingAs($this->faculty);
        foreach ([['recording_permission' => false], ['recording_permission' => null], ['appointment_id' => []],
            ['appointment_revision' => 0], ['prompt' => 'Invent a transcript'], ['language' => 'tl'], ['student_id' => 1],
            ['audio' => UploadedFile::fake()->create('file.mp3', 1)], ['audio' => UploadedFile::fake()->create('file.wav', 8193)], ['audio' => null]] as $changes) {
            $this->postJson($this->url(), $this->data($changes))->assertUnprocessable()->assertHeader('Cache-Control', 'no-store, private');
        }
        Process::assertNothingRan();
    }

    public function test_authority_and_case_changes_during_inference_discard_text(): void
    {
        $this->actingAs($this->faculty);
        $originalCase = $this->case->getAttributes();
        $originalRequest = $this->case->request->getAttributes();
        $originalMeeting = $this->meeting->getAttributes();
        $other = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $mutations = [
            fn () => $this->faculty->update(['account_status' => 'inactive']),
            fn () => $this->faculty->update(['role' => User::ROLE_DEAN]),
            fn () => $this->case->student->update(['account_status' => 'inactive']),
            fn () => $this->case->update(['case_status' => 'closed', 'closed_at' => now()]),
            fn () => $this->case->update(['assigned_user_id' => $other->id]),
            fn () => $this->case->request->update(['assigned_faculty_id' => $other->id]),
            fn () => $this->meeting->update(['revision' => $this->meeting->revision + 1]),
            fn () => $this->meeting->update(['provider_user_id' => $other->id]),
        ];
        foreach ($mutations as $mutation) {
            $this->faculty->update(['account_status' => 'active', 'role' => User::ROLE_FACULTY]);
            $this->case->student->update(['account_status' => 'active']);
            $this->case->forceFill($originalCase)->save(); $this->case->request->forceFill($originalRequest)->save();
            $this->meeting->forceFill($originalMeeting)->save();
            Process::fake(function () use ($mutation) { $mutation(); return Process::result(json_encode($this->workerResult())); });
            $this->postJson($this->url(), $this->data())->assertStatus(409)->assertJsonMissingPath('text');
            $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
        }
    }

    public function test_new_current_head_during_inference_discards_historical_preview(): void
    {
        Process::fake(function () { $this->meeting(2); return Process::result(json_encode($this->workerResult())); });
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertStatus(409)->assertJsonMissingPath('text');
    }

    public function test_soft_deleted_participants_after_inference_discard_text(): void
    {
        $this->actingAs($this->faculty);
        foreach ([$this->faculty->id, $this->case->student_id] as $id) {
            Process::fake(function () use ($id) {
                DB::table('users')->where('id', $id)->update(['deleted_at' => now()]);
                return Process::result(json_encode($this->workerResult()));
            });
            $this->postJson($this->url(), $this->data())->assertStatus(409)->assertJsonMissingPath('text');
            DB::table('users')->where('id', $id)->update(['deleted_at' => null]);
        }
        $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
    }

    public function test_new_unlocked_participant_fails_without_late_user_lock(): void
    {
        $actual = app(CaseLifecycleService::class);
        $lifecycle = \Mockery::mock(CaseLifecycleService::class);
        $lifecycle->shouldReceive('withLockedCase')->once()->andReturnUsing(function ($case, $callback) use ($actual) {
            return $actual->withLockedCase($case, function ($request, $locked, $head, $participants) use ($callback) {
                $participants->forget($this->faculty->id);
                return $callback($request, $locked, $head, $participants);
            });
        });
        $this->app->instance(CaseLifecycleService::class, $lifecycle);
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertStatus(409);
        Process::assertNothingRan();
    }

    public function test_disabled_missing_or_wrong_manifest_never_runs_process(): void
    {
        $this->actingAs($this->faculty);
        config(['session_transcription.enabled' => false]);
        $this->postJson($this->url(), $this->data())->assertStatus(503);
        config(['session_transcription.enabled' => true]);
        Storage::disk('local')->delete('transcription/model/config.json');
        $this->postJson($this->url(), $this->data())->assertStatus(503);
        Storage::disk('local')->put('transcription/model-manifest.json', '{"model_id":"other"}');
        $this->postJson($this->url(), $this->data())->assertStatus(503);
        Process::assertNothingRan();
    }

    public function test_lock_prevents_overlap_and_preserves_unrelated_files(): void
    {
        $disk = Storage::disk('local'); $disk->makeDirectory('transcription-runtime');
        $disk->put('transcription-runtime/unrelated.wav', 'Keep this unrelated file.');
        $disk->put('transcription-runtime/11111111-2222-3333-4444-555555555555.wav', 'Old interrupted upload.');
        $lock = fopen($disk->path('transcription-runtime/reader.lock'), 'c'); flock($lock, LOCK_EX | LOCK_NB);
        try {
            $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertStatus(429)->assertHeader('Retry-After', '10');
            $disk->assertExists('transcription-runtime/11111111-2222-3333-4444-555555555555.wav');
            Process::assertNothingRan();
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        $this->postJson($this->url(), $this->data())->assertOk();
        $disk->assertMissing('transcription-runtime/11111111-2222-3333-4444-555555555555.wav');
        $disk->assertExists('transcription-runtime/unrelated.wav');
    }

    public function test_worker_error_messages_are_allowlisted_and_upload_is_removed(): void
    {
        $this->actingAs($this->faculty);
        foreach (['no_speech' => 422, 'unclear_audio' => 422, 'unsupported_language' => 422, 'invalid_audio' => 422,
            'audio_too_large' => 422, 'too_much_text' => 422, 'model_unavailable' => 503, 'invented_code' => 503] as $code => $status) {
            Process::fake(fn () => Process::result(json_encode(['ok' => false, 'error' => ['code' => $code, 'message' => 'PRIVATE_AUDIO_PATH_AND_TEXT']]), 'SECRET STDERR', 2));
            $this->postJson($this->url(), $this->data())->assertStatus($status)->assertDontSee('PRIVATE_AUDIO_PATH_AND_TEXT')->assertDontSee('SECRET STDERR');
            $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
        }
    }

    public function test_failed_stale_upload_cleanup_aborts_before_model_and_releases_lock(): void
    {
        $disk = Storage::disk('local');
        $stale = 'transcription-runtime/11111111-2222-3333-4444-555555555555.wav';
        $disk->put($stale, 'Interrupted private recording.');
        $proxy = \Mockery::mock($disk);
        $proxy->shouldReceive('delete')->with($stale)->once()->andReturnFalse();
        Storage::shouldReceive('disk')->with('local')->andReturn($proxy);
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertStatus(503)->assertJsonMissingPath('text');
        Process::assertNothingRan();
        $disk->assertExists($stale);
        $this->assertCount(2, $disk->files('transcription-runtime'));
        $lock = fopen($disk->path('transcription-runtime/reader.lock'), 'c');
        try { $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB)); }
        finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public function test_fabricated_unknown_noncontiguous_or_oversized_response_fails_closed(): void
    {
        $base = $this->workerResult(); $variants = [];
        foreach (['engine' => 'other', 'revision' => 'main', 'language' => 'tl', 'duration_ms' => 180001, 'elapsed_ms' => -1,
            'text' => str_repeat('x', 5001), 'diagnostic' => 'PRIVATE_RAW'] as $field => $value) { $bad = $base; $bad[$field] = $value; $variants[] = $bad; }
        foreach (['start_ms' => 1, 'end_ms' => 3001, 'status' => 'uncertain', 'text' => 'Invented text', 'speaker' => 'Student'] as $field => $value) {
            $bad = $base; $bad['chunks'][0][$field] = $value; $variants[] = $bad;
        }
        $bad = $base; $bad['chunks'][0]['status'] = 'silence'; $variants[] = $bad;
        $bad = $base; $bad['chunks'][0]['end_ms'] = 31000; $bad['duration_ms'] = 31000; $variants[] = $bad;
        $bad = $base; $bad['chunks'][] = $base['chunks'][0]; $variants[] = $bad;
        $this->actingAs($this->faculty);
        foreach ($variants as $variant) {
            Process::fake(fn () => Process::result(json_encode($variant)));
            $this->postJson($this->url(), $this->data())->assertStatus(503)->assertJsonMissingPath('text')->assertDontSee('PRIVATE_RAW');
            $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
        }
    }

    public function test_valid_silent_window_and_real_repetition_survive_reader_validation(): void
    {
        $result = $this->workerResult();
        $result['duration_ms'] = 9000; $result['text'] .= ' '.$result['text'];
        $result['chunks'][] = ['start_ms' => 3000, 'end_ms' => 6000, 'text' => '', 'status' => 'silence'];
        $result['chunks'][] = ['start_ms' => 6000, 'end_ms' => 9000, 'text' => 'We did not change the grade.', 'status' => 'transcribed'];
        Process::fake(fn () => Process::result(json_encode($result)));
        $this->actingAs($this->faculty)->postJson($this->url(), $this->data())->assertOk()->assertJsonPath('text', $result['text'])->assertJsonCount(3, 'chunks');
    }

    public function test_timeout_and_start_failure_clean_upload_restore_limit_and_release_lock(): void
    {
        $this->actingAs($this->faculty); $limit = ini_get('max_execution_time');
        Process::fake(function () {
            throw new ProcessTimedOutException(new SymfonyTimeout(new SymfonyProcess(['PRIVATE_AUDIO_COMMAND']), SymfonyTimeout::TYPE_GENERAL), Process::result());
        });
        $this->postJson($this->url(), $this->data())->assertStatus(504)->assertDontSee('PRIVATE_AUDIO_COMMAND');
        $this->assertSame($limit, ini_get('max_execution_time'));
        $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
        Process::fake(fn () => throw new \RuntimeException('PRIVATE_MODEL_PATH'));
        $this->postJson($this->url(), $this->data())->assertStatus(503)->assertDontSee('PRIVATE_MODEL_PATH');
        $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
        Process::fake(fn () => Process::result(json_encode($this->workerResult())));
        $this->postJson($this->url(), $this->data())->assertOk();
    }

    public function test_truncated_nonjson_oversized_and_failed_success_payloads_are_rejected(): void
    {
        $this->actingAs($this->faculty);
        foreach (['{', '{}', 'null', str_repeat('x', 150001)] as $output) {
            Process::fake(fn () => Process::result($output));
            $this->postJson($this->url(), $this->data())->assertStatus(503)->assertJsonMissingPath('text');
        }
        Process::fake(fn () => Process::result(json_encode($this->workerResult()), '', 3));
        $this->postJson($this->url(), $this->data())->assertStatus(503)->assertJsonMissingPath('text');
        Process::fake(fn () => Process::result(json_encode(['ok' => false, 'error' => ['code' => 'no_speech', 'message' => 'PRIVATE', 'extra' => 'PRIVATE']]), '', 2));
        $this->postJson($this->url(), $this->data())->assertStatus(503)->assertDontSee('PRIVATE');
        $this->assertSame(['transcription-runtime/reader.lock'], Storage::disk('local')->files('transcription-runtime'));
    }
}
