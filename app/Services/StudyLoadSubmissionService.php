<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\StudyLoad;
use App\Models\User;
use App\Support\SchoolTime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudyLoadSubmissionService
{
    private const MAX_DOCUMENT_BYTES = 8388608;

    private const DOCUMENT_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(
        private readonly ReviewedStudyLoadDraft $drafts,
        private readonly StudyLoadImportMatcher $matcher,
        private readonly AcademicEnrollmentService $enrollments,
        private readonly AuditService $audit,
    ) {}

    public function savedDraft(User $actor): array
    {
        $actor = $this->actor($actor, 'student');
        $path = $this->draftPath($actor);
        if (! Storage::disk('local')->exists($path)) {
            return ['draft' => null, 'draftRevision' => null];
        }
        $bytes = $this->draftBytes($actor);

        return ['draft' => $this->canonicalDraft($bytes), 'draftRevision' => hash('sha256', $bytes)];
    }

    public function submit(User $actor, array $input, UploadedFile $document): StudyLoad
    {
        $this->actor($actor, 'student');
        $data = Validator::make($input, [
            'draft_revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'review_confirmed' => ['required', 'accepted'],
        ])->validate();
        Validator::make(['document' => $document], ['document' => ['required', 'file', 'max:8192',
            'mimetypes:application/pdf,image/jpeg,image/png,image/webp']])->validate();
        $mime = $document->getMimeType();
        $bytes = $document->get();
        $this->validateDocument($bytes, $mime);
        $submissionId = (string) Str::uuid();
        $path = 'ocr/study-load/'.$actor->id.'/submissions/'.$submissionId.'.'.self::DOCUMENT_TYPES[$mime];
        try {
            if (! Storage::disk('local')->put($path, $bytes, ['visibility' => 'private'])) {
                throw ValidationException::withMessages(['document' => 'The document could not be saved. Please try again.']);
            }

            return DB::transaction(function () use ($actor, $data, $document, $mime, $bytes, $path, $submissionId) {
                $student = User::whereKey($actor->id)->lockForUpdate()->first();
                $this->assertActor($student, 'student');
                $terms = AcademicTerm::orderBy('id')->lockForUpdate()->get();
                $today = SchoolTime::today()->toDateString();
                $current = $terms->filter(fn ($term) => $term->is_active && $term->start_date->toDateString() <= $today
                    && $term->end_date->toDateString() >= $today);
                if ($current->count() !== 1) {
                    $this->invalid('draft', 'Exactly one current academic term is required.');
                }
                $term = $current->first();
                $savedBytes = $this->draftBytes($student);
                if (! hash_equals($data['draft_revision'], hash('sha256', $savedBytes))) {
                    $this->staleDraft();
                }
                $draft = $this->canonicalDraft($savedBytes);
                $this->assertDraftIdentity($draft, $student, $term);
                $load = StudyLoad::where('student_user_id', $student->id)->where('academic_term_id', $term->id)->lockForUpdate()->first();
                if ($load?->submission_status === 'pending') {
                    $this->invalid('draft', 'A study load is already awaiting review.');
                }
                if (! $load) {
                    $load = new StudyLoad(['student_user_id' => $student->id, 'academic_term_id' => $term->id,
                        'program_code' => $draft['fields']['program'], 'program_name' => $draft['fields']['program'],
                        'year_level' => $draft['fields']['year_level'], 'section_code' => $draft['fields']['section'],
                        'enrollment_status' => 'unverified', 'verified_at' => null, 'enrollment_revision' => 1]);
                }
                // Existing approved fields and enrollment items are not changed by a submission.
                $load->submission_status = 'pending';
                $load->verification_submission = ['id' => $submissionId, 'draft' => $draft,
                    'document' => ['path' => $path, 'name' => $this->documentName($document), 'mime' => $mime,
                        'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)],
                    'submitted_at' => now()->toIso8601String(), 'reviewed_at' => null, 'reviewed_by' => null, 'review_notes' => null];
                $load->save();
                $this->audit->log('academic.study_load_submitted', $student, $load,
                    ['academic_term_id' => $term->id, 'student_user_id' => $student->id, 'item_count' => count($draft['subjects']), 'status' => 'pending']);
                app(NotificationService::class)->studyLoadSubmitted($load, $submissionId);

                return $load->fresh(['student', 'term']);
            }, 3);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function review(User $actor, StudyLoad $load): array
    {
        $this->actor($actor, 'admin');
        $load = StudyLoad::with(['student', 'term'])->findOrFail($load->id);
        $snapshot = $this->snapshot($load);
        $preview = $load->submission_status === 'pending' && $load->student
            ? $this->matcher->preview($load->student, $this->matchInput($snapshot['draft'])) : null;

        return ['submission' => $load, 'snapshot' => $snapshot, 'preview' => $preview];
    }

    public function approve(User $actor, StudyLoad $load, array $input): StudyLoad
    {
        $actor = $this->actor($actor, 'admin');
        foreach (['program_name', 'source_reference'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = trim($input[$field]);
            }
        }
        $data = Validator::make($input, [
            'submission_id' => ['required', 'uuid'], 'review_fingerprint' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'program_name' => ['required', 'string', 'max:255'], 'source_reference' => ['required', 'string', 'max:255'],
            'verified' => ['required', 'accepted'], 'restore_dropped_offering_ids' => ['present', 'array', 'max:40'],
            'restore_dropped_offering_ids.*' => ['required', 'integer', 'distinct'],
        ])->validate();
        $load = StudyLoad::with('student')->findOrFail($load->id);
        $snapshot = $this->pending($load, $data['submission_id']);
        $this->assertActor($load->student, 'student');
        $preview = $this->matcher->preview($load->student, $this->matchInput($snapshot['draft']));
        if (! $preview['ready'] || ! hash_equals((string) $preview['fingerprint'], $data['review_fingerprint'])) {
            $this->staleSubmission();
        }
        $snapshotHash = $this->snapshotHash($snapshot);
        $fields = $snapshot['draft']['fields'];

        // The enrollment service takes participant locks before the StudyLoad lock.
        // Its callback executes inside both transactions, before any enrollment is committed.
        return DB::transaction(function () use ($actor, $load, $data, $preview, $snapshotHash, $fields) {
            $saved = $this->enrollments->save($load, [
                'student_user_id' => $load->student_user_id, 'academic_term_id' => $load->academic_term_id,
                'enrollment_revision' => $preview['enrollment_revision'], 'class_offering_ids' => $preview['class_offering_ids'],
                'program_code' => $fields['program'], 'year_level' => $fields['year_level'], 'section_code' => $fields['section'],
                'program_name' => $data['program_name'], 'source_reference' => $data['source_reference'], 'verified' => $data['verified'],
                'restore_dropped_offering_ids' => $data['restore_dropped_offering_ids'],
            ], $actor, true, function (array $context) use ($actor, $data, $preview, $snapshotHash) {
                $locked = $context['enrollment'];
                if (! $locked) {
                    $this->staleSubmission();
                }
                $snapshot = $this->pending($locked, $data['submission_id']);
                if (! hash_equals($snapshotHash, $this->snapshotHash($snapshot))) {
                    $this->staleSubmission();
                }
                $this->source($locked, $snapshot);
                $this->matcher->recheck($preview, $context);
                $snapshot['reviewed_at'] = now()->toIso8601String();
                $snapshot['reviewed_by'] = (int) $actor->id;
                $snapshot['review_notes'] = null;
                $locked->submission_status = 'approved';
                $locked->verification_submission = $snapshot;
                $locked->save();
            });
            $this->audit->log('academic.study_load_approved', $actor, $saved,
                ['academic_term_id' => $saved->academic_term_id, 'student_user_id' => $saved->student_user_id,
                    'item_count' => count($preview['class_offering_ids']), 'status' => 'verified']);
            app(NotificationService::class)->studyLoadReviewed($saved, $data['submission_id'], 'approved');

            return $saved;
        }, 3);
    }

    public function returnForCorrection(User $actor, StudyLoad $load, array $input): StudyLoad
    {
        $this->actor($actor, 'admin');
        if (is_string($input['review_notes'] ?? null)) {
            $input['review_notes'] = trim($input['review_notes']);
        }
        $data = Validator::make($input, ['submission_id' => ['required', 'uuid'],
            'review_notes' => ['required', 'string', 'min:5', 'max:1000']])->validate();
        $observed = StudyLoad::findOrFail($load->id);

        return DB::transaction(function () use ($actor, $observed, $data) {
            $users = User::whereIn('id', [$actor->id, $observed->student_user_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $admin = $users->get($actor->id);
            $this->assertActor($admin, 'admin');
            $this->assertActor($users->get($observed->student_user_id), 'student');
            $locked = StudyLoad::whereKey($observed->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->student_user_id !== (int) $observed->student_user_id) {
                $this->staleSubmission();
            }
            $snapshot = $this->pending($locked, $data['submission_id']);
            $snapshot['reviewed_at'] = now()->toIso8601String();
            $snapshot['reviewed_by'] = (int) $admin->id;
            $snapshot['review_notes'] = $data['review_notes'];
            $locked->submission_status = 'returned';
            $locked->verification_submission = $snapshot;
            $locked->save();
            $this->audit->log('academic.study_load_returned', $admin, $locked,
                ['academic_term_id' => $locked->academic_term_id, 'student_user_id' => $locked->student_user_id, 'status' => 'returned']);
            app(NotificationService::class)->studyLoadReviewed($locked, $data['submission_id'], 'returned');

            return $locked->fresh(['student', 'term']);
        }, 3);
    }

    public function document(User $actor, StudyLoad $load, string $submissionId): array
    {
        $actor = User::find($actor->id);
        abort_unless($actor && $actor->account_status === 'active', 403);
        $load = StudyLoad::findOrFail($load->id);
        abort_unless($actor->isAdmin() || ($actor->isStudent() && (int) $load->student_user_id === (int) $actor->id), 403);
        $snapshot = $this->snapshot($load);
        abort_unless(hash_equals($snapshot['id'], $submissionId), 404);

        return ['content' => $this->source($load, $snapshot), 'name' => $snapshot['document']['name'], 'mime' => $snapshot['document']['mime']];
    }

    private function canonicalDraft(string $bytes): array
    {
        try {
            $saved = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->invalid('draft', 'Save a valid reviewed study-load draft first.');
        }
        if (! is_array($saved) || array_is_list($saved) || ($saved['verified'] ?? null) !== false) {
            $this->invalid('draft', 'Save a valid reviewed study-load draft first.');
        }
        // Adapt the private saved-draft format to the same bounded export decoder.
        $draft = array_intersect_key($saved, array_flip(['fields', 'subjects', 'raw_text', 'reader', 'is_sample', 'verified', 'truncated']));
        $draft += ['reader' => 'unknown', 'status' => 'unverified_review_draft', 'exported_at' => '1970-01-01T00:00:00.000Z'];

        return $this->drafts->decode(json_encode($draft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function assertDraftIdentity(array $draft, User $student, AcademicTerm $term): void
    {
        if ($draft['is_sample'] || $draft['truncated']) {
            $this->invalid('draft', 'Submit a complete study load rather than a sample or truncated draft.');
        }
        $fields = $draft['fields'];
        if (preg_match('/\A[0-9]{8}\z/', (string) $student->institutional_id) !== 1
            || trim($fields['student_id']) !== (string) $student->institutional_id
            || StudyLoadImportMatcher::normalize($fields['student_name']) !== StudyLoadImportMatcher::normalize((string) $student->name)) {
            $this->invalid('draft', 'The study-load name and student ID must match your account.');
        }
        if (! $this->semester($fields['semester']) || $this->semester($fields['semester']) !== $this->semester((string) $term->semester)
            || ! $this->schoolYear($fields['school_year']) || $this->schoolYear($fields['school_year']) !== $this->schoolYear((string) $term->academic_year)) {
            $this->invalid('draft', 'The semester and school year must match the current academic term.');
        }
        Validator::make($fields, ['program' => ['required', 'string', 'max:30'], 'year_level' => ['required', 'string', 'max:30'],
            'section' => ['nullable', 'string', 'max:30']])->validate();
    }

    private function draftBytes(User $student): string
    {
        $disk = Storage::disk('local');
        $path = $this->draftPath($student);
        if (! $disk->exists($path) || $disk->size($path) > ReviewedStudyLoadDraft::MAX_BYTES) {
            $this->staleDraft();
        }
        $bytes = $disk->get($path);
        if (! is_string($bytes) || strlen($bytes) > ReviewedStudyLoadDraft::MAX_BYTES) {
            $this->staleDraft();
        }

        return $bytes;
    }

    private function snapshot(StudyLoad $load): array
    {
        abort_unless(in_array($load->submission_status, ['pending', 'returned', 'approved'], true), 404);
        $snapshot = $load->verification_submission;
        if (! is_array($snapshot) || ! Str::isUuid($snapshot['id'] ?? '') || ! is_array($snapshot['draft'] ?? null)
            || ! is_array($snapshot['document'] ?? null)) {
            $this->invalid('submission', 'This submission requires a fresh review.');
        }

        return $snapshot;
    }

    private function pending(StudyLoad $load, string $id): array
    {
        $snapshot = $this->snapshot($load);
        if ($load->submission_status !== 'pending' || ! hash_equals($snapshot['id'], $id)) {
            $this->staleSubmission();
        }

        return $snapshot;
    }

    private function source(StudyLoad $load, array $snapshot): string
    {
        $file = $snapshot['document'];
        $extension = self::DOCUMENT_TYPES[$file['mime'] ?? ''] ?? null;
        $expectedPath = 'ocr/study-load/'.$load->student_user_id.'/submissions/'.$snapshot['id'].'.'.$extension;
        $disk = Storage::disk('local');
        if (! $extension || ($file['path'] ?? null) !== $expectedPath || ! is_int($file['size'] ?? null)
            || $file['size'] < 1 || $file['size'] > self::MAX_DOCUMENT_BYTES || ! is_string($file['sha256'] ?? null)
            || ! preg_match('/\A[a-f0-9]{64}\z/', $file['sha256']) || ! $disk->exists($expectedPath)
            || $disk->size($expectedPath) !== $file['size']) {
            $this->invalid('document', 'The submitted document is missing or changed. Return the submission for correction.');
        }
        $bytes = $disk->get($expectedPath);
        if (! is_string($bytes) || strlen($bytes) !== $file['size'] || ! hash_equals($file['sha256'], hash('sha256', $bytes))) {
            $this->invalid('document', 'The submitted document is missing or changed. Return the submission for correction.');
        }

        return $bytes;
    }

    private function validateDocument(mixed $bytes, ?string $mime): void
    {
        if (! is_string($bytes) || strlen($bytes) < 1 || strlen($bytes) > self::MAX_DOCUMENT_BYTES || ! isset(self::DOCUMENT_TYPES[$mime ?? ''])) {
            $this->invalid('document', 'Choose a PDF, JPG, PNG or WebP document up to 8 MB.');
        }
        if ($mime === 'application/pdf') {
            if (! str_starts_with($bytes, '%PDF-')) {
                $this->invalid('document', 'Choose a valid PDF document.');
            }

            return;
        }
        $size = @getimagesizefromstring($bytes);
        if (! $size || ($size['mime'] ?? null) !== $mime || $size[0] < 1 || $size[1] < 1
            || $size[0] > 12000 || $size[1] > 12000 || $size[0] * $size[1] > 24000000) {
            $this->invalid('document', 'Choose a valid image below 24 megapixels and 12,000 pixels per side.');
        }
    }

    private function actor(User $actor, string $role): User
    {
        $fresh = User::find($actor->id);
        $this->assertActor($fresh, $role);

        return $fresh;
    }

    private function assertActor(?User $actor, string $role): void
    {
        abort_unless($actor && $actor->role === $role && $actor->account_status === 'active' && ! $actor->trashed(), 403);
    }

    private function documentName(UploadedFile $document): string
    {
        $name = basename(str_replace('\\', '/', $document->getClientOriginalName()));

        return mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: 'study-load', 0, 150);
    }

    private function semester(string $value): ?string
    {
        return match (StudyLoadImportMatcher::normalize($value)) {
            'FIRST SEMESTER', '1ST SEMESTER', 'FIRST SEM', '1ST SEM' => 'first',
            'SECOND SEMESTER', '2ND SEMESTER', 'SECOND SEM', '2ND SEM' => 'second', 'SUMMER' => 'summer', default => null,
        };
    }

    private function schoolYear(string $value): ?string
    {
        if (! preg_match('/\A([0-9]{4})\s*[-\x{2013}]\s*([0-9]{4})\z/u', StudyLoadImportMatcher::normalize($value), $match)
            || (int) $match[2] !== (int) $match[1] + 1) {
            return null;
        }

        return $match[1].'-'.$match[2];
    }

    private function matchInput(array $draft): array
    {
        return array_intersect_key($draft, array_flip(['fields', 'subjects', 'is_sample', 'truncated']));
    }

    private function snapshotHash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    private function draftPath(User $student): string
    {
        return 'ocr/study-load/'.$student->id.'/draft.json';
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function staleDraft(): never
    {
        $this->invalid('draft_revision', 'The saved draft changed. Reload and review it before submitting.');
    }

    private function staleSubmission(): never
    {
        $this->invalid('submission_id', 'This submission or its academic matches changed. Reload the review.');
    }
}
