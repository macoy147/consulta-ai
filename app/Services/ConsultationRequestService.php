<?php

namespace App\Services;

use App\Models\{AcademicTerm, AiTriageLog, ClassOffering, ConcernCategory, ConsultationCase, ConsultationRequest, FacultyAssignment, RoutingDecision, StudyLoad, StudyLoadItem, Subject, User};
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};

class ConsultationRequestService
{
    public function __construct(private readonly IntakeRoutingService $routing, private readonly AutomatedTriageService $triage) {}

    public function submit(User $student, array $input): ConsultationRequest
    {
        if (array_intersect(array_keys($input), ['initiation_source', 'initiated_by'])) throw ValidationException::withMessages(['initiation_source' => 'The consultation author is recorded by the system.']);
        $data = Validator::make($input, [
            'study_load_item_id' => ['nullable', 'integer', 'exists:study_load_items,id'],
            'concern_title' => ['required', 'string', 'min:5', 'max:180'],
            'concern_description' => ['required', 'string', 'min:15', 'max:3000'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:'.SchoolTime::today()->toDateString()],
            'preferred_time' => ['nullable', 'date_format:H:i'],
            'preferred_mode' => ['required', Rule::in(['Face-to-face', 'Online', 'Either'])],
            'preferred_slot_selection' => ['nullable', 'string', 'max:8192'],
            'privacy_acknowledgment' => ['accepted'],
        ])->validate();
        $selection = $data['preferred_slot_selection'] ?? null;
        if ($selection !== null && $selection !== '') {
            $claims = app(StudentSlotPreferenceService::class)->decode($selection);
            if ($claims['student_id']!==(int)$student->id || $claims['item_id']!==(int)($data['study_load_item_id']??0)
                || empty($data['preferred_date']) || empty($data['preferred_time'])) app(StudentSlotPreferenceService::class)->stale();
        }

        // Reads here choose lock participants only. All academic authority is read again under locks.
        $observedTerm = $this->currentTerm(AcademicTerm::orderBy('id')->get());
        $observedItem = ! empty($data['study_load_item_id']) ? StudyLoadItem::findOrFail($data['study_load_item_id']) : null;
        $assessment = $this->triage->assessAutomatically($data['concern_title'], $data['concern_description'], (bool) $observedItem);
        $officeRole = match ($assessment['request_type']) {
            'welfare' => User::ROLE_GUIDANCE_SAO, 'policy' => User::ROLE_DEAN, default => null,
        };
        $snapshot = $officeRole || ! $observedItem
            ? $this->routing->snapshotForStudent($student, $observedTerm, $officeRole ?? User::ROLE_FACULTY,
                in_array($assessment['request_type'], ['general', 'advising'], true)) : null;
        $teacherIds = $observedItem && (! $officeRole || $selection)
            ? FacultyAssignment::where('class_offering_id', $observedItem->class_offering_id)->where('is_active', true)->pluck('faculty_user_id')->all() : [];
        $participantIds = array_values(array_unique(array_merge([$student->id], $snapshot['participant_ids'] ?? [], $teacherIds)));
        sort($participantIds, SORT_NUMERIC);

        try {
        return DB::transaction(function () use ($student, $data, $selection, $observedTerm, $observedItem, $assessment, $officeRole, $snapshot, $participantIds) {
            $users = User::withTrashed()->whereKey($participantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $student = $users->get($student->id);
            abort_unless($student && ! $student->trashed() && $student->isStudent() && $student->account_status === 'active', 403);
            $terms = AcademicTerm::orderBy('id')->sharedLock()->get();
            $term = $this->currentTerm($terms);
            if ($term->id !== $observedTerm->id) $this->invalidSubject('The academic term changed. Refresh the page and try again.');
            if (! empty($data['preferred_date']) && SchoolTime::at($data['preferred_date'])->lt(SchoolTime::today())) {
                throw ValidationException::withMessages(['preferred_date' => 'Choose today or a future date.']);
            }

            $item = null;
            $faculty = null;
            $slotContext = null;
            if ($selection && $observedItem) {
                try {
                    $slotContext = app(StudentSlotPreferenceService::class)->contextLocked($student,(int)$observedItem->id,$users,$terms,$data['preferred_date']);
                } catch (ValidationException) { app(StudentSlotPreferenceService::class)->stale(); }
                $faculty = $users->get($slotContext->facultyId);
            } elseif ($observedItem) {
                $load = StudyLoad::whereKey($observedItem->study_load_id)->lockForUpdate()->first();
                if (! $load) $this->invalidSubject();
                abort_unless((int) $load->student_user_id === $student->id, 403);
                $offering = ClassOffering::whereKey($observedItem->class_offering_id)->lockForUpdate()->first();
                $subject = $offering ? Subject::whereKey($offering->subject_id)->sharedLock()->first() : null;
                $assignments = $offering && ! $officeRole
                    ? FacultyAssignment::where('class_offering_id', $offering->id)->where('is_active', true)->orderBy('id')->lockForUpdate()->get() : collect();
                $item = StudyLoadItem::whereKey($observedItem->id)->lockForUpdate()->first();
                if (! $item || $item->study_load_id !== $observedItem->study_load_id || $item->class_offering_id !== $observedItem->class_offering_id
                    || $load->enrollment_status !== 'officially_enrolled' || ! $load->verified_at || (int) $load->academic_term_id !== $term->id
                    || $item->enrollment_status !== 'enrolled' || ! $offering || (int) $offering->academic_term_id !== $term->id
                    || $offering->status !== 'active' || ! $subject?->is_active) $this->invalidSubject();
                if (! $officeRole) {
                    $assignment = $assignments->count() === 1 ? $assignments->first() : null;
                    $faculty = $assignment ? $users->get($assignment->faculty_user_id) : null;
                    if (! $assignment || $assignment->assignment_type !== 'instructor' || ! $faculty || $faculty->trashed()
                        || ! $faculty->isFaculty() || $faculty->account_status !== 'active') {
                        $this->invalidSubject('This class needs one active assigned faculty member. Contact academic administration.');
                    }
                }
            }
            $decision = $snapshot ? $this->routing->resolveForStudentLocked($snapshot, $student, $term, $users) : null;
            if ($decision) $faculty = $decision['recipient'];
            $category = ConcernCategory::where('category_code', $assessment['category_code'])->sharedLock()->firstOrFail();
            if ($slotContext) {
                $data = array_replace($data, app(StudentSlotPreferenceService::class)->validateLocked($slotContext,$selection,$data,$faculty,$terms));
            }
            $itemId = $slotContext?->itemId ?? $item?->id;
            // Use the database-assigned ID, not max(id)+1. The temporary reference never leaves this transaction.
            $consultation = ConsultationRequest::create([
                'request_number' => 'PENDING-'.Str::ulid(), 'initiation_source' => 'student', 'initiated_by' => $student->id, 'student_id' => $student->id, 'academic_term_id' => $term->id,
                'study_load_item_id' => $itemId, 'concern_category_id' => null, 'assigned_faculty_id' => $faculty->id,
                'request_type' => $assessment['request_type'], 'concern_title' => $data['concern_title'],
                'concern_description' => $data['concern_description'], 'priority' => null,
                'preferred_date' => $data['preferred_date'] ?? null, 'preferred_time' => $data['preferred_time'] ?? null,
                'preferred_mode' => $data['preferred_mode'], 'request_status' => 'submitted', 'submitted_at' => now(),
            ]);
            $reference = SchoolTime::now()->format('ymd').'-'.str_pad((string) $consultation->id, 4, '0', STR_PAD_LEFT);
            $consultation->update(['request_number' => 'CR-'.$reference]);
            $reason = match (true) {
                $faculty->isGuidanceSao() => 'Directed to Guidance / SAO for human review of the support concern.',
                $faculty->isDean() => 'Directed to the Dean for human review of the policy concern.',
                $itemId !== null => 'Matched through the current verified study load, EDP code, and active faculty assignment.',
                ($decision['source'] ?? null) === 'student_adviser' => 'Directed to the student\'s designated adviser for the current academic term.',
                default => 'Directed to the configured Faculty Adviser intake recipient for general review.',
            };
            RoutingDecision::create(['consultation_request_id' => $consultation->id, 'target_role' => $faculty->role,
                'routing_method' => 'provisional_intake', 'is_final' => false,
                'target_user_id' => $faculty->id, 'routing_reason' => $reason, 'confidence_score' => $itemId !== null && $faculty->isFaculty() ? 100 : null]);
            AiTriageLog::create(['consultation_request_id' => $consultation->id, 'assessment_method' => $assessment['rule'],
                'suggested_category_id' => $category->id, 'suggested_priority' => $assessment['priority'], 'explanation' => $assessment['reason']]);
            $case = ConsultationCase::create(['case_number' => 'CASE-'.$reference, 'consultation_request_id' => $consultation->id,
                'student_id' => $student->id, 'assigned_user_id' => $faculty->id, 'assigned_role' => $faculty->role,
                'case_status' => 'open', 'priority' => null, 'opened_at' => now()]);
            app(NotificationService::class)->requestSubmitted($case);
            app(AuditService::class)->log('request.created', $student, $consultation,
                ['assigned_user_id' => $faculty->id, 'assigned_role' => $faculty->role, 'academic_term_id' => $term->id, 'initiation_source' => 'student', 'initiated_by' => $student->id]);
            return $consultation;
        }, 3);
        } catch (\Illuminate\Database\QueryException $error) {
            if ($selection) app(StudentSlotPreferenceService::class)->rethrowContention($error);
            throw $error;
        }
    }

    private function currentTerm(\Illuminate\Support\Collection $terms): AcademicTerm
    {
        $today = SchoolTime::today()->toDateString();
        $current = $terms->filter(fn ($term) => $term->is_active && $term->start_date->toDateString() <= $today && $term->end_date->toDateString() >= $today);
        if ($current->count() !== 1) $this->invalidSubject('No unique current academic term is available. Contact academic administration.');
        return $current->first();
    }

    private function invalidSubject(string $message = 'Choose an enrolled subject from your current verified study load.'): never
    {
        throw ValidationException::withMessages(['study_load_item_id' => $message]);
    }
}
