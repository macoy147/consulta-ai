<?php

namespace App\Services;

use App\Models\{AcademicTerm, AppointmentSchedule, ClassOffering, ClassOfferingMeeting, FacultyAssignment, StudyLoadItem, Subject, User};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};

class AcademicOfferingService
{
    public const DAYS = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
    public const MODES = ['Face-to-face','Online','Hybrid'];
    public const MAX_MEETINGS = 28;
    private const MEETING_FIELDS = ['day_of_week','start_time','end_time','room_or_link','delivery_mode'];

    public function __construct(private readonly AuditService $audit) {}

    public function save(ClassOffering $offering, array $input, User $actor): ClassOffering
    {
        if (is_string($input['edp_code'] ?? null)) $input['edp_code'] = strtoupper(trim($input['edp_code']));
        $data = Validator::make($input, [
            'academic_term_id' => ['required','integer','exists:academic_terms,id'],
            'subject_id' => ['required','integer','exists:subjects,id'],
            'edp_code' => ['required','string','max:50','regex:/^[A-Z0-9][A-Z0-9._\/-]*$/D'],
            'program_code' => ['nullable','string','max:30'],
            'section_code' => ['nullable','string','max:30'],
            'status' => ['required',Rule::in(['active','inactive'])],
            'schedule_revision' => ['required','integer','min:0','max:4294967294'],
            'day_of_week' => ['prohibited'], 'start_time' => ['prohibited'], 'end_time' => ['prohibited'],
            'room_or_link' => ['prohibited'], 'delivery_mode' => ['prohibited'],
        ] + $this->meetingRules())->validate();
        $meetings = $this->normalizeMeetings($data['meetings']);
        $participantIds = $this->participantIds($offering, $actor);

        return DB::transaction(function () use ($offering, $data, $meetings, $actor, $participantIds) {
            $participants = $this->lockParticipants($participantIds, $actor);
            $actor = $participants->get($actor->id);
            $termIds = array_values(array_unique(array_filter([$offering->academic_term_id, (int) $data['academic_term_id']])));
            $terms = AcademicTerm::whereIn('id', $termIds)->orderBy('id')->lockForUpdate()->get();
            if (!$terms->contains('id', (int) $data['academic_term_id'])) {
                throw ValidationException::withMessages(['academic_term_id' => 'Choose an available academic term.']);
            }
            $saved = $offering->exists ? ClassOffering::whereKey($offering->id)->lockForUpdate()->firstOrFail() : $offering;
            $this->assertRevision($saved, (int) $data['schedule_revision']);
            if ($saved->exists && !$terms->contains('id', (int) $saved->academic_term_id)) $this->stale();

            $subject = Subject::whereKey($data['subject_id'])->lockForUpdate()->first();
            if (!$subject || ($data['status'] === 'active' && !$subject->is_active)) {
                throw ValidationException::withMessages(['subject_id' => 'Choose an active subject for an active class.']);
            }
            if ($saved->exists && StudyLoadItem::where('class_offering_id', $saved->id)->sharedLock()->exists()
                && ((int) $saved->academic_term_id !== (int) $data['academic_term_id']
                    || (int) $saved->subject_id !== (int) $data['subject_id'] || $saved->edp_code !== $data['edp_code'])) {
                throw ValidationException::withMessages(['edp_code' => 'Term, subject and EDP cannot change after enrollment is recorded.']);
            }
            if (ClassOffering::where('academic_term_id', $data['academic_term_id'])->where('edp_code', $data['edp_code'])
                ->when($saved->exists, fn ($q) => $q->whereKeyNot($saved->id))->sharedLock()->exists()) {
                throw ValidationException::withMessages(['edp_code' => 'This EDP already exists in the selected term.']);
            }

            $assignments = $saved->exists ? FacultyAssignment::where('class_offering_id', $saved->id)
                ->where('is_active', true)->orderBy('faculty_user_id')->lockForUpdate()->get() : collect();
            if ($assignments->pluck('faculty_user_id')->diff($participantIds)->isNotEmpty()) $this->stale();
            $students = $saved->exists ? $this->enrolledStudentIds($saved->id, (int) $data['academic_term_id'], true) : collect();
            if ($students->diff($participantIds)->isNotEmpty()) $this->stale();
            if ($data['status'] === 'active') {
                foreach ($assignments as $assignment) {
                    $faculty = $participants->get($assignment->faculty_user_id);
                    if (!$faculty?->isFaculty() || $faculty->account_status !== 'active') {
                        throw ValidationException::withMessages(['faculty_user_id' => 'Review this class\'s active instructor before activating or changing its schedule.']);
                    }
                    $this->assertFacultySchedule($faculty->id, (int) $data['academic_term_id'], $meetings, $saved->id);
                }
                $previous = $saved->exists && $saved->status === 'active' ? $this->previousMeetings($saved) : [];
                $this->assertNoNewBookedConflict($terms->firstWhere('id', (int) $data['academic_term_id']), $meetings,
                    $assignments->pluck('faculty_user_id')->all(), $students, $participants,
                    $saved->exists ? $terms->firstWhere('id', (int) $saved->academic_term_id) : null,
                    $previous, $assignments->pluck('faculty_user_id')->all(), 'meetings');
            }

            $creating = !$saved->exists;
            $saved->fill(collect($data)->only(['academic_term_id','subject_id','edp_code','program_code','section_code','status'])->all());
            // Compatibility projection only. Every authoritative consumer must read meetings.
            $saved->fill($meetings[0]);
            $saved->schedule_revision = $creating ? 1 : $saved->schedule_revision + 1;
            $saved->save();
            // Meeting IDs have no external references; the reviewed schedule is replaced atomically.
            $saved->meetings()->delete();
            foreach ($meetings as $index => $meeting) $saved->meetings()->create($meeting + ['position' => $index + 1]);
            $this->audit->log('academic.offering_'.($creating ? 'created' : 'updated'), $actor, $saved, [
                'status' => $saved->status, 'academic_term_id' => (int) $saved->academic_term_id,
                'item_count' => count($meetings), 'record_revision' => $saved->schedule_revision,
            ]);

            return $saved->load('meetings');
        }, 3);
    }

    public function assignInstructor(ClassOffering $offering, ?int $facultyId, int $expectedRevision, User $actor): ClassOffering
    {
        $participantIds = $this->participantIds($offering, $actor, $facultyId);
        return DB::transaction(function () use ($offering, $facultyId, $expectedRevision, $actor, $participantIds) {
            $participants = $this->lockParticipants($participantIds, $actor);
            $actor = $participants->get($actor->id);
            $term = AcademicTerm::whereKey($offering->academic_term_id)->lockForUpdate()->firstOrFail();
            $saved = ClassOffering::whereKey($offering->id)->lockForUpdate()->firstOrFail();
            $this->assertRevision($saved, $expectedRevision);
            if ((int) $saved->academic_term_id !== (int) $offering->academic_term_id) $this->stale();
            $assignedIds = FacultyAssignment::where('class_offering_id', $saved->id)->where('is_active', true)
                ->lockForUpdate()->pluck('faculty_user_id');
            if ($assignedIds->diff($participantIds)->isNotEmpty()) $this->stale();
            $students = $this->enrolledStudentIds($saved->id, (int) $saved->academic_term_id, true);
            if ($students->diff($participantIds)->isNotEmpty()) $this->stale();
            $rows = $saved->meetings()->lockForUpdate()->get();
            if ($rows->isEmpty() || $rows->pluck('position')->all() !== range(1, $rows->count())) {
                throw ValidationException::withMessages(['meetings' => 'Review this class\'s meeting blocks before assigning an instructor.']);
            }
            $input = ['meetings' => $rows->map(fn ($row) => $row->only(self::MEETING_FIELDS))->all()];
            Validator::make($input, $this->meetingRules())->validate();
            $meetings = $this->normalizeMeetings($input['meetings']);
            if ($facultyId !== null) {
                $faculty = $participants->get($facultyId);
                if (!$faculty?->isFaculty() || $faculty->account_status !== 'active') {
                    throw ValidationException::withMessages(['faculty_user_id' => 'Choose an active faculty account.']);
                }
                if ($saved->status === 'active') $this->assertFacultySchedule($faculty->id, $saved->academic_term_id, $meetings, $saved->id);
            }
            if ($saved->status === 'active') $this->assertNoNewBookedConflict($term, $meetings,
                $facultyId === null ? [] : [$facultyId], $students, $participants,
                $term, $meetings, $assignedIds->all(), 'faculty_user_id');
            FacultyAssignment::where('class_offering_id', $saved->id)->where('is_active', true)->update(['is_active' => false]);
            if ($facultyId !== null) FacultyAssignment::updateOrCreate([
                'class_offering_id' => $saved->id, 'faculty_user_id' => $facultyId,
            ], ['assignment_type' => 'instructor', 'is_active' => true, 'source_reference' => null,
                'verified_by' => null, 'verified_at' => null, 'verified_schedule_revision' => null]);
            $saved->schedule_revision++;
            $saved->save();
            $this->audit->log('academic.instructor_assigned', $actor, $saved, [
                'faculty_user_id' => $facultyId, 'record_revision' => $saved->schedule_revision, 'source_kind' => 'authorized_manual_entry',
            ]);
            return $saved->load('meetings');
        }, 3);
    }

    /** All IDs/revisions and the matcher callback come from the encrypted server-owned review. */
    public function assignReviewedTeachingLoad(User $faculty, array $reviewedOfferings, array $verification, User $actor, callable $lockedReview): \Illuminate\Support\Collection
    {
        if (array_diff(array_keys($verification), ['source_reference', 'verified', 'restore_offering_ids'])) {
            throw ValidationException::withMessages(['document' => 'The reviewed document contains unsupported fields.']);
        }
        $data = Validator::make(['offerings' => $reviewedOfferings] + $verification, [
            'offerings' => ['required', 'array', 'min:1', 'max:40'],
            'offerings.*' => ['required', 'array:offering_id,schedule_revision'],
            'offerings.*.offering_id' => ['required', 'integer', 'min:1', 'distinct'],
            'offerings.*.schedule_revision' => ['required', 'integer', 'min:1', 'max:4294967294'],
            'source_reference' => ['required', 'string', 'max:255'], 'verified' => ['required', 'accepted'],
            'restore_offering_ids' => ['present', 'array', 'max:40'],
            'restore_offering_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();
        $expected = collect($data['offerings'])->mapWithKeys(fn ($row) => [(int) $row['offering_id'] => (int) $row['schedule_revision']]);
        $observed = ClassOffering::whereKey($expected->keys())->orderBy('id')->get();
        if ($observed->count() !== $expected->count()) $this->stale();
        $participantIds = [$actor->id, $faculty->id];
        foreach ($observed as $offering) $participantIds = array_merge($participantIds, $this->participantIds($offering, $actor, $faculty->id));
        $participantIds = array_values(array_unique($participantIds));
        $edps = $observed->map(fn ($offering) => strtoupper((string) $offering->edp_code))->unique()->values()->all();

        return DB::transaction(function () use ($faculty, $actor, $data, $expected, $participantIds, $edps, $lockedReview) {
            $participants = $this->lockParticipants($participantIds, $actor);
            $actor = $participants->get($actor->id);
            $faculty = $participants->get($faculty->id);
            if (!$faculty?->isFaculty() || $faculty->account_status !== 'active' || trim((string) $faculty->institutional_id) === '') {
                throw ValidationException::withMessages(['faculty_user_id' => 'Choose an active Faculty account with an institutional ID.']);
            }
            $allTerms = AcademicTerm::orderBy('id')->lockForUpdate()->get();
            $today = SchoolTime::today()->toDateString();
            $currentTerms = $allTerms->filter(fn ($term) => $term->is_active && $term->start_date->toDateString() <= $today && $term->end_date->toDateString() >= $today)->values();
            if ($currentTerms->count() !== 1) throw ValidationException::withMessages(['academic_term_id' => 'Choose the current active academic term.']);
            $term = $currentTerms->first();
            // Lock all current EDP candidates, rejecting added aliases rather than silently selecting one.
            $offerings = ClassOffering::where('academic_term_id', $term->id)->whereIn(DB::raw('UPPER(edp_code)'), $edps)
                ->orderBy('id')->lockForUpdate()->get();
            if ($offerings->count() !== $expected->count() || $offerings->pluck('id')->diff($expected->keys())->isNotEmpty()) $this->stale();
            $subjects = Subject::whereKey($offerings->pluck('subject_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $assignments = FacultyAssignment::whereIn('class_offering_id', $offerings->modelKeys())
                ->orderBy('class_offering_id')->orderBy('id')->lockForUpdate()->get();
            $meetings = ClassOfferingMeeting::whereIn('class_offering_id', $offerings->modelKeys())
                ->orderBy('class_offering_id')->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $profile = DB::table('staff_profiles')->where('user_id', $faculty->id)->lockForUpdate()->first();
            if ($profile && (string) $profile->employee_number !== (string) $faculty->institutional_id) {
                throw ValidationException::withMessages(['faculty_user_id' => 'Review the Faculty account identifier before importing.']);
            }
            $restores = [];
            $plans = [];
            foreach ($offerings as $offering) {
                $this->assertRevision($offering, $expected->get($offering->id));
                $subject = $subjects->get($offering->subject_id);
                if ($offering->status !== 'active' || !$subject?->is_active) throw ValidationException::withMessages(['offerings' => 'Each class and subject must be active.']);
                $classAssignments = $assignments->where('class_offering_id', $offering->id)->values();
                $active = $classAssignments->where('is_active', true)->values();
                if ($active->pluck('faculty_user_id')->diff($participantIds)->isNotEmpty()) $this->stale();
                if ($active->count() > 1 || ($active->count() === 1 && ((int) $active->first()->faculty_user_id !== $faculty->id || $active->first()->assignment_type !== 'instructor'))) {
                    throw ValidationException::withMessages(['offerings' => 'Review the current instructor separately before importing this class.']);
                }
                $pair = $classAssignments->first(fn ($assignment) => (int) $assignment->faculty_user_id === $faculty->id);
                if ($pair && !$pair->is_active) $restores[] = (int) $offering->id;
                $students = $this->enrolledStudentIds($offering->id, $term->id, true);
                if ($students->diff($participantIds)->isNotEmpty()) $this->stale();
                $blocks = $meetings->where('class_offering_id', $offering->id)->values();
                if ($blocks->isEmpty() || $blocks->pluck('position')->all() !== range(1, $blocks->count())) {
                    throw ValidationException::withMessages(['meetings' => 'Review complete ordered class meetings before importing.']);
                }
                $input = ['meetings' => $blocks->map(fn ($row) => $row->only(self::MEETING_FIELDS))->all()];
                Validator::make($input, $this->meetingRules())->validate();
                $normalized = $this->normalizeMeetings($input['meetings']);
                foreach ($classAssignments as $assignment) $assignment->setRelation('faculty', $participants->get($assignment->faculty_user_id));
                $offering->setRelation('subject', $subject)->setRelation('meetings', $blocks)->setRelation('facultyAssignments', $classAssignments);
                $plans[$offering->id] = ['offering' => $offering, 'meetings' => $normalized, 'students' => $students, 'pair' => $pair, 'active' => $active];
            }
            $choices = array_map('intval', $data['restore_offering_ids']); sort($choices, SORT_NUMERIC); sort($restores, SORT_NUMERIC);
            if ($choices !== $restores) throw ValidationException::withMessages(['restore_offering_ids' => 'Confirm every previously inactive assignment shown in this review.']);
            $omissions = FacultyAssignment::where('faculty_user_id', $faculty->id)->where('is_active', true)
                ->whereNotIn('class_offering_id', $offerings->modelKeys())->whereHas('classOffering', fn ($query) => $query->where('academic_term_id', $term->id))
                ->orderBy('class_offering_id')->sharedLock()->pluck('class_offering_id')->map(fn ($id) => (int) $id)->all();
            $lockedReview(['faculty' => $faculty, 'faculty_profile' => $profile ? (array) $profile : null, 'term' => $term,
                'current_terms' => $currentTerms, 'offerings' => $offerings, 'omitted_active_offering_ids' => $omissions]);

            // Validate every row and every within-batch conflict before the first assignment write.
            foreach ($plans as $id => $plan) {
                $this->assertFacultySchedule($faculty->id, $term->id, $plan['meetings'], $id);
                foreach ($plans as $otherId => $other) {
                    if ($otherId >= $id) continue;
                    foreach ($plan['meetings'] as $block) foreach ($other['meetings'] as $earlier) {
                        if ($block['day_of_week'] === $earlier['day_of_week'] && $block['start_time'] < $earlier['end_time'] && $block['end_time'] > $earlier['start_time']) {
                            throw ValidationException::withMessages(['offerings' => 'Two imported classes overlap. Review the complete teaching schedule.']);
                        }
                    }
                }
                $this->assertNoNewBookedConflict($term, $plan['meetings'], [$faculty->id], $plan['students'], $participants,
                    $term, $plan['meetings'], $plan['active']->pluck('faculty_user_id')->all(), 'offerings');
            }
            foreach ($plans as $plan) {
                $offering = $plan['offering'];
                $offering->schedule_revision++;
                $offering->save();
                FacultyAssignment::updateOrCreate(['class_offering_id' => $offering->id, 'faculty_user_id' => $faculty->id], [
                    'assignment_type' => 'instructor', 'is_active' => true, 'source_reference' => $data['source_reference'],
                    'verified_by' => $actor->id, 'verified_at' => now('UTC'), 'verified_schedule_revision' => $offering->schedule_revision,
                ]);
                $this->audit->log('academic.instructor_assigned', $actor, $offering, ['faculty_user_id' => $faculty->id,
                    'academic_term_id' => $term->id, 'record_revision' => $offering->schedule_revision, 'source_kind' => 'ocr_review']);
            }
            return $offerings->load(['subject', 'meetings', 'facultyAssignments.verifier']);
        }, 3);
    }

    private function meetingRules(): array
    {
        $clock = 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D';
        return [
            'meetings' => ['required','array','min:1','max:'.self::MAX_MEETINGS],
            'meetings.*' => ['required','array:'.implode(',', self::MEETING_FIELDS)],
            'meetings.*.day_of_week' => ['required',Rule::in(self::DAYS)],
            'meetings.*.start_time' => ['required','string',$clock],
            'meetings.*.end_time' => ['required','string',$clock],
            'meetings.*.room_or_link' => ['nullable','string','max:255'],
            'meetings.*.delivery_mode' => ['required',Rule::in(self::MODES)],
        ];
    }

    private function normalizeMeetings(array $input): array
    {
        $meetings = array_map(function ($row) {
            foreach (['start_time','end_time'] as $clock) if (strlen($row[$clock]) === 5) $row[$clock] .= ':00';
            $row['room_or_link'] = $row['room_or_link'] ?? null;
            return $row;
        }, array_values($input));
        foreach ($meetings as $index => $meeting) {
            if ($meeting['end_time'] <= $meeting['start_time']) {
                throw ValidationException::withMessages(['meetings.'.$index.'.end_time' => 'End time must be after start time on the same day.']);
            }
            foreach (array_slice($meetings, 0, $index) as $previous) {
                if ($previous['day_of_week'] === $meeting['day_of_week']
                    && $previous['start_time'] < $meeting['end_time'] && $previous['end_time'] > $meeting['start_time']) {
                    throw ValidationException::withMessages(['meetings.'.$index.'.start_time' => 'Meeting blocks for this class must not overlap.']);
                }
            }
        }
        return $meetings;
    }

    private function assertFacultySchedule(int $facultyId, int $termId, array $meetings, int $offeringId): void
    {
        // Current reads avoid a stale pre-lock snapshot under MySQL REPEATABLE READ.
        $offeringIds = FacultyAssignment::where('faculty_user_id', $facultyId)->where('is_active', true)
            ->where('class_offering_id', '!=', $offeringId)->sharedLock()->pluck('class_offering_id');
        $activeIds = ClassOffering::whereIn('id', $offeringIds)->where('academic_term_id', $termId)
            ->where('status', 'active')->sharedLock()->pluck('id');
        $blocks = ClassOfferingMeeting::whereIn('class_offering_id', $activeIds)->orderBy('class_offering_id')
            ->orderBy('position')->orderBy('id')->sharedLock()->get();
        if ($blocks->pluck('class_offering_id')->unique()->count() !== $activeIds->count()) {
            throw ValidationException::withMessages(['faculty_user_id' => 'Review the instructor\'s incomplete class schedules before continuing.']);
        }
        foreach ($blocks->groupBy('class_offering_id') as $classBlocks) {
            try {
                if ($classBlocks->pluck('position')->all() !== range(1, $classBlocks->count())) {
                    throw ValidationException::withMessages(['meetings' => 'Invalid meeting order.']);
                }
                $input = ['meetings' => $classBlocks->map(fn ($block) => $block->only(self::MEETING_FIELDS))->all()];
                Validator::make($input, $this->meetingRules())->validate();
                $this->normalizeMeetings($input['meetings']);
            } catch (ValidationException) {
                throw ValidationException::withMessages(['faculty_user_id' => 'Review the instructor\'s invalid class schedules before continuing.']);
            }
        }
        foreach ($meetings as $meeting) {
            foreach ($blocks as $block) {
                $start = strlen($block->start_time) === 5 ? $block->start_time.':00' : $block->start_time;
                $end = strlen($block->end_time) === 5 ? $block->end_time.':00' : $block->end_time;
                if ($block->day_of_week === $meeting['day_of_week'] && $start < $meeting['end_time'] && $end > $meeting['start_time']) {
                    throw ValidationException::withMessages(['faculty_user_id' => 'This instructor has another class during a meeting block.']);
                }
            }
        }
    }

    private function participantIds(ClassOffering $offering, User $actor, ?int $newFacultyId = null): array
    {
        // Snapshot only chooses locks. Fresh assignments are checked against this set after locking.
        $ids = $offering->exists ? FacultyAssignment::where('class_offering_id', $offering->id)
            ->where('is_active', true)->pluck('faculty_user_id')->all() : [];
        if ($offering->exists) $ids = array_merge($ids, $this->enrolledStudentIds($offering->id, (int) $offering->academic_term_id)->all());
        return array_values(array_unique(array_filter(array_merge([$actor->id, $newFacultyId], $ids))));
    }

    private function enrolledStudentIds(int $offeringId, int $termId, bool $forWrite = false): \Illuminate\Support\Collection
    {
        return DB::table('study_load_items as items')->join('study_loads as loads', 'loads.id', '=', 'items.study_load_id')
            ->where('items.class_offering_id', $offeringId)->where('items.enrollment_status', 'enrolled')
            ->where('loads.academic_term_id', $termId)->where('loads.enrollment_status', 'officially_enrolled')
            ->whereNotNull('loads.verified_at')->when($forWrite, fn ($q) => $q->sharedLock())
            ->pluck('loads.student_user_id')->unique()->values();
    }

    private function previousMeetings(ClassOffering $offering): array
    {
        $rows = $offering->meetings()->lockForUpdate()->get();
        $input = ['meetings' => $rows->map(fn ($row) => $row->only(self::MEETING_FIELDS))->all()];
        try {
            Validator::make($input, $this->meetingRules())->validate();
            return $this->normalizeMeetings($input['meetings']);
        } catch (ValidationException) {
            // A malformed old schedule cannot justify introducing a booking conflict.
            return [];
        }
    }

    private function assertNoNewBookedConflict(AcademicTerm $term, array $meetings, array $facultyIds,
        \Illuminate\Support\Collection $students, \Illuminate\Support\Collection $participants,
        ?AcademicTerm $previousTerm, array $previousMeetings, array $previousFacultyIds, string $field): void
    {
        if (!$term->is_active) return;
        $canonical = fn (array $blocks) => collect($blocks)->map(fn ($block) => $block['day_of_week'].'|'.$block['start_time'].'|'.$block['end_time'])->sort()->values()->all();
        $facultySet = fn (array $ids) => collect($ids)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        if ($previousTerm && $previousTerm->id === $term->id && $previousTerm->is_active === $term->is_active
            && $previousTerm->start_date->equalTo($term->start_date) && $previousTerm->end_date->equalTo($term->end_date)
            && $canonical($meetings) === $canonical($previousMeetings) && $facultySet($facultyIds) === $facultySet($previousFacultyIds)) {
            // A room/mode-only edit does not add occupied time. Schedule/participant changes get a full recheck.
            return;
        }
        $studentIds = $students->filter(function ($id) use ($participants) {
            $student = $participants->get($id);
            return $student?->isStudent() && $student->account_status === 'active';
        })->all();
        if (!$facultyIds && !$studentIds) return;
        $termStart = SchoolTime::at($term->start_date->toDateString());
        $termEnd = SchoolTime::at($term->end_date->toDateString())->addDay();
        $appointments = AppointmentSchedule::whereIn('status', CaseLifecycleService::ACTIVE_APPOINTMENTS)
            ->where('scheduled_end', '>', SchoolTime::utc(SchoolTime::now()))
            ->where('scheduled_start', '<', SchoolTime::utc($termEnd))->where('scheduled_end', '>', SchoolTime::utc($termStart))
            ->where(fn ($q) => $q->whereIn('provider_user_id', $facultyIds)->orWhereIn('student_id', $studentIds))
            ->orderBy('id')->sharedLock()->get();
        foreach ($appointments as $appointment) {
            $start = SchoolTime::local($appointment->scheduled_start);
            $end = SchoolTime::local($appointment->scheduled_end);
            if ($start < SchoolTime::now()) $start = SchoolTime::now();
            if ($end <= $start || $this->overlapsTermMeetings($term, $meetings, $start, $end)) {
                throw ValidationException::withMessages([$field => 'This change conflicts with an existing consultation. Review the class schedule or booking before saving.']);
            }
        }
    }

    private function overlapsTermMeetings(AcademicTerm $term, array $meetings, Carbon $start, Carbon $end): bool
    {
        if (!$term->is_active || !$meetings) return false;
        $termStart = SchoolTime::at($term->start_date->toDateString());
        $termEnd = SchoolTime::at($term->end_date->toDateString())->addDay();
        $from = $start->greaterThan($termStart) ? $start->copy() : $termStart;
        $until = $end->lessThan($termEnd) ? $end->copy() : $termEnd;
        if ($until <= $from) return false;
        foreach ($meetings as $meeting) {
            $weekday = array_search($meeting['day_of_week'], self::DAYS, true) + 1;
            $date = $from->copy()->startOfDay()->addDays(($weekday - $from->isoWeekday() + 7) % 7);
            $blockStart = SchoolTime::at($date->toDateString(), $meeting['start_time']);
            $blockEnd = SchoolTime::at($date->toDateString(), $meeting['end_time']);
            if ($blockEnd <= $from) { $blockStart->addWeek(); $blockEnd->addWeek(); }
            if ($blockStart < $until && $blockEnd > $from) return true;
        }
        return false;
    }

    private function lockParticipants(array $ids, User $actor): \Illuminate\Support\Collection
    {
        // Match lifecycle/scheduling order: users first, then academic records. Never acquire a new user later.
        $participants = User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $current = $participants->get($actor->id);
        abort_unless($current?->isAdmin() && $current->account_status === 'active', 403);
        return $participants;
    }

    private function assertRevision(ClassOffering $offering, int $expected): void
    {
        if ($expected < 0 || $expected > 4294967294 || ($offering->exists ? $offering->schedule_revision : 0) !== $expected) $this->stale();
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['schedule_revision' => 'This class has changed. Refresh the page and review its schedule and instructor.']);
    }
}
