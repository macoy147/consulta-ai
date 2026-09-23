<?php

namespace App\Services;

use App\Models\{AcademicTerm, ClassOffering, StudyLoad, User};
use App\Support\SchoolTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Matches corrected text to references. This service never writes academic records. */
class StudyLoadImportMatcher
{
    private const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public static function normalize(string $value): string
    {
        return mb_strtoupper(trim(preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? ''), 'UTF-8');
    }

    public function preview(User $selectedStudent, array $input): array
    {
        $input = $this->validatedInput($input);
        // The selected account is authoritative; OCR text never selects another account.
        $student = User::withTrashed()->find($selectedStudent->id);
        if (!$student) $this->stale();
        $today = SchoolTime::today()->toDateString();
        $terms = AcademicTerm::where('is_active', true)->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)->orderBy('id')->get();
        $term = $terms->count() === 1 ? $terms->first() : null;
        $candidates = collect([$student]);
        $edps = array_values(array_unique(array_map(fn ($row) => strtoupper(trim($row['edp_code'])), $input['subjects'])));
        $offerings = $term ? ClassOffering::where('academic_term_id', $term->id)->whereIn(DB::raw('UPPER(edp_code)'), $edps)->with([
            'subject', 'meetings', 'facultyAssignments' => fn ($query) => $query->where('is_active', true),
            'facultyAssignments.faculty',
        ])->orderBy('id')->get() : collect();
        $enrollment = $term ? StudyLoad::where('student_user_id', $student->id)->where('academic_term_id', $term->id)
            ->with('items')->first() : null;

        return $this->match($input, compact('student', 'term', 'offerings', 'enrollment') + [
            'current_terms' => $terms, 'identity_candidates' => $candidates,
        ]);
    }

    /** The enrollment service supplies complete, current, locked authority snapshots. */
    public function recheck(array $storedPreview, array $lockedContext): array
    {
        $this->assertContext($lockedContext);
        if (($storedPreview['ready'] ?? null) !== true || !is_array($storedPreview['input'] ?? null)
            || !is_string($storedPreview['fingerprint'] ?? null)
            || !preg_match('/\A[a-f0-9]{64}\z/', $storedPreview['fingerprint'])
            || (int) ($storedPreview['student_id'] ?? 0) !== (int) $lockedContext['student']->id
            || (int) ($storedPreview['academic_term_id'] ?? 0) !== (int) $lockedContext['term']?->id) {
            $this->stale();
        }
        $fresh = $this->match($this->validatedInput($storedPreview['input']), $lockedContext);
        if (!$fresh['ready'] || !hash_equals($storedPreview['fingerprint'], (string) $fresh['fingerprint'])) $this->stale();

        return $fresh;
    }

    private function validatedInput(array $input): array
    {
        $fieldLimits = StudyLoadOcrParser::FIELD_LIMITS;
        $rowLimits = StudyLoadOcrParser::SUBJECT_LIMITS + ['instructor' => 255];
        $rules = [
            'fields' => ['required', 'array:'.implode(',', array_keys($fieldLimits))],
            'subjects' => ['required', 'array', 'min:1', 'max:40'],
            'subjects.*' => ['required', 'array:'.implode(',', array_keys($rowLimits))],
            'truncated' => ['sometimes', 'boolean'],
            'is_sample' => ['sometimes', 'boolean'],
        ];
        if (array_diff(array_keys($input), ['fields', 'subjects', 'truncated', 'is_sample'])) {
            throw ValidationException::withMessages(['document' => 'The reviewed document contains unsupported fields.']);
        }
        foreach ($fieldLimits as $name => $limit) $rules['fields.'.$name] = ['sometimes', 'nullable', 'string', 'max:'.$limit];
        foreach ($rowLimits as $name => $limit) $rules['subjects.*.'.$name] = ['sometimes', 'nullable', 'string', 'max:'.$limit];
        $validated = Validator::make($input, $rules)->validate();
        $fields = [];
        foreach ($fieldLimits as $name => $limit) $fields[$name] = (string) ($validated['fields'][$name] ?? '');
        $rows = [];
        foreach (array_values($validated['subjects']) as $row) {
            $value = [];
            foreach ($rowLimits as $name => $limit) $value[$name] = (string) ($row[$name] ?? '');
            $rows[] = $value;
        }

        return ['fields' => $fields, 'subjects' => $rows, 'truncated' => (bool) ($validated['truncated'] ?? false), 'is_sample' => (bool) ($validated['is_sample'] ?? false)];
    }

    private function assertContext(array $context): void
    {
        foreach (['student', 'term', 'current_terms', 'identity_candidates', 'enrollment', 'offerings'] as $key) {
            if (!array_key_exists($key, $context)) $this->stale();
        }
        if (!$context['student'] instanceof User || ($context['term'] !== null && !$context['term'] instanceof AcademicTerm)
            || !$context['current_terms'] instanceof Collection || !$context['identity_candidates'] instanceof Collection
            || !$context['offerings'] instanceof Collection
            || ($context['enrollment'] !== null && !$context['enrollment'] instanceof StudyLoad)) $this->stale();
        foreach ($context['current_terms'] as $term) if (!$term instanceof AcademicTerm) $this->stale();
        foreach ($context['identity_candidates'] as $user) if (!$user instanceof User) $this->stale();
        if ($context['enrollment'] && !$context['enrollment']->relationLoaded('items')) $this->stale();
        foreach ($context['offerings'] as $offering) {
            if (!$offering instanceof ClassOffering || !$offering->relationLoaded('subject')
                || !$offering->relationLoaded('meetings') || !$offering->relationLoaded('facultyAssignments')) $this->stale();
            foreach ($offering->getRelation('facultyAssignments') as $assignment) {
                if (!$assignment->relationLoaded('faculty')) $this->stale();
            }
        }
    }

    private function match(array $input, array $context): array
    {
        $this->assertContext($context);
        ['student' => $student, 'term' => $term, 'enrollment' => $enrollment, 'offerings' => $offerings] = $context;
        $fields = $input['fields'];
        $issues = [];
        $currentTerms = $context['current_terms'];
        $candidates = $context['identity_candidates'];
        $today = SchoolTime::today()->toDateString();
        if (!$this->activeStudent($student) || !preg_match('/\A[0-9]{8}\z/', (string) $student->institutional_id)) {
            $issues[] = 'Select an active student with an institutional ID.';
        }
        if ($candidates->count() !== 1 || (int) $candidates->first()?->id !== (int) $student->id
            || !$candidates->every(fn ($candidate) => $this->activeStudent($candidate)
                && (string) $candidate->institutional_id === (string) $student->institutional_id)) {
            $issues[] = 'The institutional ID must identify exactly one active student.';
        }
        if (!preg_match('/\A[0-9]{8}\z/', trim($fields['student_id']))
            || trim($fields['student_id']) !== (string) $student->institutional_id) {
            $issues[] = 'The student ID does not match the selected account.';
        }
        if (self::normalize($fields['student_name']) === ''
            || self::normalize($fields['student_name']) !== self::normalize((string) $student->name)) {
            $issues[] = 'The student name does not match the selected account.';
        }
        $termValid = $term && $currentTerms->count() === 1 && (int) $currentTerms->first()->id === (int) $term->id
            && $term->is_active && $term->start_date && $term->end_date
            && $term->start_date->toDateString() <= $today && $term->end_date->toDateString() >= $today;
        if (!$termValid) {
            $issues[] = 'Exactly one current active academic term is required.';
        } elseif ($this->semester($fields['semester']) === null || $this->schoolYear($fields['school_year']) === null
            || $this->semester($fields['semester']) !== $this->semester((string) $term->semester)
            || $this->schoolYear($fields['school_year']) !== $this->schoolYear((string) $term->academic_year)) {
            $issues[] = 'The semester and school year do not match the current term.';
        }
        if ($input['is_sample']) $issues[] = 'Sample documents cannot verify enrollment.';
        if ($input['truncated']) $issues[] = 'Review every source row before matching this document.';
        if ($enrollment && ((int) $enrollment->student_user_id !== (int) $student->id
            || (int) $enrollment->academic_term_id !== (int) $term?->id || (int) $enrollment->enrollment_revision < 1)) {
            $issues[] = 'The enrollment record requires a fresh review.';
        }
        $rows = [];
        $edpCounts = array_count_values(array_map(fn ($row) => strtoupper(trim($row['edp_code'])), $input['subjects']));
        $matched = [];
        $restore = [];
        $items = $enrollment?->getRelation('items') ?? collect();
        foreach ($input['subjects'] as $index => $extracted) {
            $row = ['index' => $index, 'status' => 'matched', 'issues' => [], 'extracted' => $extracted,
                'offering_id' => null, 'instructor' => null, 'meetings' => [], 'change' => null];
            $edp = strtoupper(trim($extracted['edp_code']));
            $matching = $termValid ? $offerings->filter(fn ($offering) => (int) $offering->academic_term_id === (int) $term->id
                && strtoupper((string) $offering->edp_code) === $edp) : collect();
            if (!preg_match('/\A[A-Z0-9][A-Z0-9._\/-]*\z/', $edp)) {
                $this->rowIssue($row, 'unsupported', 'Enter an exact EDP code without internal spaces.');
            } elseif ($edpCounts[$edp] > 1) {
                $this->rowIssue($row, 'duplicate', 'This EDP code appears more than once.');
            } elseif ($edp === '' || $matching->isEmpty()) {
                $this->rowIssue($row, 'missing', 'No exact EDP match exists in the current term.');
            } elseif ($matching->count() !== 1) {
                $this->rowIssue($row, 'ambiguous', 'More than one offering matches this EDP code.');
            } else {
                $offering = $matching->first();
                $subject = $offering->getRelation('subject');
                $row['offering_id'] = (int) $offering->id;
                $row['meetings'] = $this->meetingDisplay($offering);
                if ($offering->status !== 'active' || !$subject || !$subject->is_active || (int) $offering->schedule_revision < 1) {
                    $this->rowIssue($row, 'conflicting', 'The offering and subject must both be active.');
                }
                if (self::normalize($extracted['subject_code']) === '' || !$subject
                    || self::normalize($extracted['subject_code']) !== self::normalize((string) $subject->subject_code)) {
                    $this->rowIssue($row, 'conflicting', 'The subject code does not match the offering.');
                }
                $assignments = $offering->getRelation('facultyAssignments')->filter(fn ($assignment) => (bool) $assignment->is_active);
                if ($assignments->count() !== 1) {
                    $this->rowIssue($row, $assignments->count() > 1 ? 'ambiguous' : 'missing', 'Exactly one active instructor assignment is required.');
                } else {
                    $assignment = $assignments->first();
                    $faculty = $assignment->getRelation('faculty');
                    if ($assignment->assignment_type !== 'instructor' || !$faculty || $faculty->role !== 'faculty'
                        || $faculty->account_status !== 'active' || $faculty->deleted_at !== null) {
                        $this->rowIssue($row, 'conflicting', 'The assigned instructor must be an active Faculty account.');
                    } else {
                        $row['instructor'] = ['id' => (int) $faculty->id, 'name' => $faculty->name, 'institutional_id' => $faculty->institutional_id];
                        if (self::normalize($extracted['instructor']) !== ''
                            && self::normalize($extracted['instructor']) !== self::normalize((string) $faculty->name)) {
                            $this->rowIssue($row, 'conflicting', 'The printed instructor does not match the assigned instructor.');
                        }
                    }
                }
                $sourceBlocks = $this->sourceBlocks($extracted['days'], $extracted['time']);
                $officialBlocks = $this->officialBlocks($offering);
                if ($sourceBlocks === null) {
                    $this->rowIssue($row, 'unsupported', 'Enter all weekdays and one complete, explicit time range.');
                } elseif ($officialBlocks === null) {
                    $this->rowIssue($row, 'conflicting', 'The offering requires valid complete meeting blocks.');
                } elseif ($sourceBlocks !== $officialBlocks) {
                    $this->rowIssue($row, 'conflicting', 'The complete weekday and time schedule does not match the offering.');
                }
                if ($row['status'] === 'matched') {
                    $existing = $items->firstWhere('class_offering_id', $offering->id);
                    if ($existing && !in_array($existing->enrollment_status, ['enrolled', 'dropped'], true)) {
                        $this->rowIssue($row, 'conflicting', 'The existing enrollment item requires a fresh review.');
                    } else {
                        $matched[] = $offering;
                        $row['change'] = !$existing ? 'add' : ($existing->enrollment_status === 'enrolled' ? 'already_enrolled' : 'restore');
                        if ($row['change'] === 'restore') $restore[] = (int) $offering->id;
                    }
                }
            }
            $rows[] = $row;
        }
        $ids = array_values(array_map(fn ($offering) => (int) $offering->id, $matched));
        $omissions = $items->filter(fn ($item) => $item->enrollment_status === 'enrolled' && !in_array((int) $item->class_offering_id, $ids, true))
            ->pluck('class_offering_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        if ($enrollment && ($enrollment->enrollment_status !== 'officially_enrolled' || $enrollment->verified_at === null) && $omissions) {
            $issues[] = 'Review every active class before verifying this enrollment.';
        }
        if (count(array_unique(array_merge($ids, $omissions))) > 40) $issues[] = 'An enrollment can contain at most 40 active classes.';
        $ready = !$issues && count(array_filter($rows, fn ($row) => $row['status'] !== 'matched')) === 0;

        return ['ready' => $ready, 'issues' => $issues, 'rows' => $rows, 'student_id' => (int) $student->id,
            'academic_term_id' => $termValid ? (int) $term->id : null, 'enrollment_revision' => $enrollment ? (int) $enrollment->enrollment_revision : 0,
            'class_offering_ids' => $ids, 'restore_required_ids' => $restore, 'preserved_omission_ids' => $omissions,
            'fingerprint' => $ready ? $this->fingerprint($input, $context, collect($matched)) : null, 'input' => $input];
    }

    private function activeStudent(User $student): bool
    {
        return $student->role === 'student' && $student->account_status === 'active' && $student->deleted_at === null;
    }

    private function rowIssue(array &$row, string $status, string $message): void
    {
        if ($row['status'] === 'matched') $row['status'] = $status;
        $row['issues'][] = $message;
    }

    private function semester(string $value): ?string
    {
        return match (self::normalize($value)) {
            'FIRST SEMESTER', '1ST SEMESTER', 'FIRST SEM', '1ST SEM' => 'first',
            'SECOND SEMESTER', '2ND SEMESTER', 'SECOND SEM', '2ND SEM' => 'second',
            'SUMMER' => 'summer',
            default => null,
        };
    }

    private function schoolYear(string $value): ?string
    {
        if (!preg_match('/\A([0-9]{4})\s*[-\x{2013}]\s*([0-9]{4})\z/u', self::normalize($value), $match)
            || (int) $match[2] !== (int) $match[1] + 1) return null;
        return $match[1].'-'.$match[2];
    }

    private function sourceBlocks(string $days, string $time): ?array
    {
        $tokens = preg_split('/[\s,;\/]+/u', self::normalize($days), -1, PREG_SPLIT_NO_EMPTY);
        if (!$tokens) return null;
        $aliases = [
            'M' => ['Monday'], 'MON' => ['Monday'], 'MONDAY' => ['Monday'],
            'T' => ['Tuesday'], 'TUE' => ['Tuesday'], 'TUES' => ['Tuesday'], 'TUESDAY' => ['Tuesday'],
            'W' => ['Wednesday'], 'WED' => ['Wednesday'], 'WEDNESDAY' => ['Wednesday'],
            'TH' => ['Thursday'], 'THU' => ['Thursday'], 'THUR' => ['Thursday'], 'THURS' => ['Thursday'], 'THURSDAY' => ['Thursday'],
            'F' => ['Friday'], 'FRI' => ['Friday'], 'FRIDAY' => ['Friday'],
            'SAT' => ['Saturday'], 'SATURDAY' => ['Saturday'], 'SUN' => ['Sunday'], 'SUNDAY' => ['Sunday'],
            'MWF' => ['Monday', 'Wednesday', 'Friday'], 'TTH' => ['Tuesday', 'Thursday'],
        ];
        $expanded = [];
        foreach ($tokens as $token) {
            if (!isset($aliases[$token])) return null;
            foreach ($aliases[$token] as $day) {
                if (in_array($day, $expanded, true)) return null;
                $expanded[] = $day;
            }
        }
        $range = $this->timeRange($time);
        if ($range === null) return null;
        $blocks = array_map(fn ($day) => $day.'|'.$range[0].'|'.$range[1], $expanded);
        sort($blocks, SORT_STRING);
        return $blocks;
    }

    private function timeRange(string $value): ?array
    {
        $value = self::normalize($value);
        $twelve = '([0-9]{1,2}(?::[0-9]{2}(?::[0-9]{2})?)?)\s*(AM|PM)';
        if (preg_match('/\A'.$twelve.'\s*[-\x{2013}\x{2014}]\s*'.$twelve.'\z/u', $value, $parts)) {
            $start = $this->twelveClock($parts[1], $parts[2]);
            $end = $this->twelveClock($parts[3], $parts[4]);
        } elseif (preg_match('/\A([0-9]{1,2}:[0-9]{2}(?::[0-9]{2})?)\s*[-\x{2013}\x{2014}]\s*([0-9]{1,2}:[0-9]{2}(?::[0-9]{2})?)\z/u', $value, $parts)) {
            $start = $this->clock($parts[1]);
            $end = $this->clock($parts[2]);
        } else return null;
        return $start !== null && $end !== null && $end > $start ? [$start, $end] : null;
    }

    private function twelveClock(string $value, string $period): ?string
    {
        $parts = explode(':', $value);
        $hour = (int) $parts[0]; $minute = (int) ($parts[1] ?? 0); $second = (int) ($parts[2] ?? 0);
        if ($hour < 1 || $hour > 12 || $minute > 59 || $second > 59) return null;
        return sprintf('%02d:%02d:%02d', ($hour % 12) + ($period === 'PM' ? 12 : 0), $minute, $second);
    }

    private function clock(string $value): ?string
    {
        if (!preg_match('/\A([0-9]{1,2}):([0-9]{2})(?::([0-9]{2}))?\z/', $value, $parts)
            || (int) $parts[1] > 23 || (int) $parts[2] > 59 || (int) ($parts[3] ?? 0) > 59) return null;
        return sprintf('%02d:%02d:%02d', (int) $parts[1], (int) $parts[2], (int) ($parts[3] ?? 0));
    }

    private function officialBlocks(ClassOffering $offering): ?array
    {
        $meetings = $offering->getRelation('meetings');
        if ($meetings->isEmpty() || $meetings->count() > AcademicOfferingService::MAX_MEETINGS) return null;
        $blocks = []; $positions = []; $byDay = [];
        foreach ($meetings as $meeting) {
            $start = $this->clock((string) $meeting->start_time); $end = $this->clock((string) $meeting->end_time);
            $position = (int) $meeting->position;
            if (!in_array($meeting->day_of_week, self::DAYS, true) || $start === null || $end === null || $end <= $start
                || !in_array($meeting->delivery_mode, AcademicOfferingService::MODES, true)
                || !preg_match('/\A[0-9]{2}:[0-9]{2}(?::[0-9]{2})?\z/', (string) $meeting->start_time)
                || !preg_match('/\A[0-9]{2}:[0-9]{2}(?::[0-9]{2})?\z/', (string) $meeting->end_time)
                || $position < 1 || in_array($position, $positions, true) || (int) $meeting->class_offering_id !== (int) $offering->id) return null;
            foreach ($byDay[$meeting->day_of_week] ?? [] as [$priorStart, $priorEnd]) {
                if ($start < $priorEnd && $end > $priorStart) return null;
            }
            $positions[] = $position;
            $byDay[$meeting->day_of_week][] = [$start, $end];
            $blocks[] = $meeting->day_of_week.'|'.$start.'|'.$end;
        }
        sort($positions, SORT_NUMERIC);
        if ($positions !== range(1, count($positions))) return null;
        sort($blocks, SORT_STRING);
        return $blocks;
    }

    private function meetingDisplay(ClassOffering $offering): array
    {
        return $offering->getRelation('meetings')->sortBy([['position', 'asc'], ['id', 'asc']])->map(fn ($meeting) => [
            'id' => (int) $meeting->id, 'position' => (int) $meeting->position, 'day_of_week' => $meeting->day_of_week,
            'start_time' => $meeting->start_time, 'end_time' => $meeting->end_time,
            'room_or_link' => $meeting->room_or_link, 'delivery_mode' => $meeting->delivery_mode,
        ])->values()->all();
    }

    private function fingerprint(array $input, array $context, Collection $matched): string
    {
        $userState = fn ($user) => $user ? ['id' => (int) $user->id, 'institutional_id' => $user->institutional_id,
            'name' => $user->name, 'role' => $user->role, 'account_status' => $user->account_status,
            'deleted_at' => $user->deleted_at?->toISOString()] : null;
        $termState = fn ($term) => ['id' => (int) $term->id, 'academic_year' => $term->academic_year,
            'semester' => $term->semester, 'is_active' => (bool) $term->is_active,
            'start_date' => $term->start_date?->toDateString(), 'end_date' => $term->end_date?->toDateString()];
        $enrollment = $context['enrollment'];
        $state = ['version' => 1, 'date' => SchoolTime::today()->toDateString(), 'input' => $input,
            'student' => $userState($context['student']),
            'identity_candidates' => $context['identity_candidates']->sortBy('id')->map($userState)->values()->all(),
            'current_terms' => $context['current_terms']->sortBy('id')->map($termState)->values()->all(),
            'term' => $termState($context['term']),
            'enrollment' => $enrollment ? ['id' => (int) $enrollment->id, 'revision' => (int) $enrollment->enrollment_revision,
                'student_user_id' => (int) $enrollment->student_user_id, 'academic_term_id' => (int) $enrollment->academic_term_id,
                'enrollment_status' => $enrollment->enrollment_status, 'verified_at' => $enrollment->verified_at?->toISOString(),
                'items' => $enrollment->getRelation('items')->sortBy('id')->map(fn ($item) => ['id' => (int) $item->id,
                    'class_offering_id' => (int) $item->class_offering_id, 'enrollment_status' => $item->enrollment_status])->values()->all()] : null,
            'offerings' => $matched->sortBy('id')->map(function ($offering) use ($userState) {
                $subject = $offering->getRelation('subject');
                return ['id' => (int) $offering->id, 'academic_term_id' => (int) $offering->academic_term_id,
                    'edp_code' => $offering->edp_code, 'status' => $offering->status, 'schedule_revision' => (int) $offering->schedule_revision,
                    'subject' => ['id' => (int) $subject->id, 'subject_code' => $subject->subject_code,
                        'subject_title' => $subject->subject_title, 'is_active' => (bool) $subject->is_active],
                    'meetings' => $this->meetingDisplay($offering),
                    'assignments' => $offering->getRelation('facultyAssignments')->filter(fn ($assignment) => (bool) $assignment->is_active)
                        ->sortBy('id')->map(fn ($assignment) => ['id' => (int) $assignment->id,
                            'class_offering_id' => (int) $assignment->class_offering_id, 'faculty_user_id' => (int) $assignment->faculty_user_id,
                            'assignment_type' => $assignment->assignment_type, 'is_active' => (bool) $assignment->is_active,
                            'faculty' => $userState($assignment->getRelation('faculty'))])->values()->all(),
                ];
            })->values()->all(),
        ];
        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['preview_token' => 'The academic records changed. Review and match the document again.']);
    }
}
