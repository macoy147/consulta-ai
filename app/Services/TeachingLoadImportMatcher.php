<?php

namespace App\Services;

use App\Models\{AcademicTerm, ClassOffering, ClassOfferingMeeting, FacultyAssignment, User};
use App\Support\SchoolTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

/** Matches corrected teaching-load text to existing academic authority; never writes. */
class TeachingLoadImportMatcher
{
    public static function normalize(string $value): string
    {
        return StudyLoadImportMatcher::normalize($value);
    }

    public function preview(User $selectedFaculty, array $input): array
    {
        $input = $this->validatedInput($input);
        $faculty = User::withTrashed()->find($selectedFaculty->id);
        if (!$faculty) $this->stale();
        $today = SchoolTime::today()->toDateString();
        $terms = AcademicTerm::where('is_active', true)->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)->orderBy('id')->get();
        $term = $terms->count() === 1 ? $terms->first() : null;
        $edps = array_values(array_unique(array_map(fn ($row) => strtoupper(trim($row['edp_code'])), $input['subjects'])));
        $offerings = $term ? ClassOffering::where('academic_term_id', $term->id)->whereIn(DB::raw('UPPER(edp_code)'), $edps)
            ->with(['subject', 'meetings', 'facultyAssignments.faculty'])->orderBy('id')->get() : collect();
        $profile = DB::table('staff_profiles')->where('user_id', $faculty->id)->first();
        $omissions = $term ? FacultyAssignment::where('faculty_user_id', $faculty->id)->where('is_active', true)
            ->whereNotIn('class_offering_id', $offerings->modelKeys())
            ->whereHas('classOffering', fn ($query) => $query->where('academic_term_id', $term->id))
            ->orderBy('class_offering_id')->pluck('class_offering_id')->map(fn ($id) => (int) $id)->all() : [];

        return $this->match($input, ['faculty' => $faculty, 'faculty_profile' => $profile ? (array) $profile : null,
            'term' => $term, 'current_terms' => $terms, 'offerings' => $offerings, 'omitted_active_offering_ids' => $omissions]);
    }

    /** Uses only the already loaded and locked context supplied by the batch service. */
    public function recheck(array $storedPreview, array $lockedContext): array
    {
        $this->assertContext($lockedContext);
        if (($storedPreview['ready'] ?? null) !== true || !is_array($storedPreview['input'] ?? null)
            || !is_string($storedPreview['fingerprint'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $storedPreview['fingerprint'])
            || (int) ($storedPreview['faculty_id'] ?? 0) !== (int) $lockedContext['faculty']->id
            || (int) ($storedPreview['academic_term_id'] ?? 0) !== (int) $lockedContext['term']?->id) $this->stale();
        $fresh = $this->match($this->validatedInput($storedPreview['input']), $lockedContext);
        if (!$fresh['ready'] || !hash_equals($storedPreview['fingerprint'], (string) $fresh['fingerprint'])
            || ($storedPreview['reviewed_offerings'] ?? null) !== $fresh['reviewed_offerings']
            || ($storedPreview['restore_required_ids'] ?? null) !== $fresh['restore_required_ids']) $this->stale();

        return $fresh;
    }

    private function validatedInput(array $input): array
    {
        if (array_diff(array_keys($input), ['fields', 'subjects', 'truncated', 'is_sample'])) {
            throw ValidationException::withMessages(['document' => 'The reviewed document contains unsupported fields.']);
        }
        $fields = TeachingLoadOcrParser::FIELD_LIMITS; $rows = TeachingLoadOcrParser::SUBJECT_LIMITS;
        $rules = ['fields' => ['required', 'array:'.implode(',', array_keys($fields))],
            'subjects' => ['required', 'array', 'min:1', 'max:40'],
            'subjects.*' => ['required', 'array:'.implode(',', array_keys($rows))],
            'truncated' => ['sometimes', 'boolean'], 'is_sample' => ['sometimes', 'boolean']];
        foreach ($fields as $key => $limit) $rules['fields.'.$key] = ['sometimes', 'nullable', 'string', 'max:'.$limit];
        foreach ($rows as $key => $limit) $rules['subjects.*.'.$key] = ['sometimes', 'nullable', 'string', 'max:'.$limit];
        $validated = Validator::make($input, $rules)->validate();
        $fields = array_map(fn ($key) => (string) ($validated['fields'][$key] ?? ''), array_combine(array_keys($fields), array_keys($fields)));
        $subjects = array_map(fn ($row) => array_map(fn ($key) => (string) ($row[$key] ?? ''), array_combine(array_keys($rows), array_keys($rows))), array_values($validated['subjects']));
        $sample = (bool) ($validated['is_sample'] ?? false) || (bool) preg_match('/\b(?:FICTIONAL\s+SAMPLE|SAMPLE\s+(?:ONLY|DOCUMENT)|NOT\s+AN\s+OFFICIAL|FOR\s+OCR\s+TESTING|DEMONSTRATION\s+DOCUMENT)\b/iu',
            implode(' ', array_merge(array_values($fields), array_merge(...array_map('array_values', $subjects)))));

        return ['fields' => $fields, 'subjects' => $subjects, 'truncated' => (bool) ($validated['truncated'] ?? false), 'is_sample' => $sample];
    }

    private function assertContext(array $context): void
    {
        foreach (['faculty', 'faculty_profile', 'term', 'current_terms', 'offerings', 'omitted_active_offering_ids'] as $key) {
            if (!array_key_exists($key, $context)) $this->stale();
        }
        if (!$context['faculty'] instanceof User || ($context['term'] !== null && !$context['term'] instanceof AcademicTerm)
            || !$context['current_terms'] instanceof Collection || !$context['offerings'] instanceof Collection
            || ($context['faculty_profile'] !== null && !is_array($context['faculty_profile']))
            || !is_array($context['omitted_active_offering_ids'])) $this->stale();
        foreach ($context['current_terms'] as $term) if (!$term instanceof AcademicTerm) $this->stale();
        foreach ($context['omitted_active_offering_ids'] as $id) if (!is_int($id) || $id < 1) $this->stale();
        foreach ($context['offerings'] as $offering) {
            if (!$offering instanceof ClassOffering || !$offering->relationLoaded('subject')
                || !$offering->relationLoaded('meetings') || !$offering->relationLoaded('facultyAssignments')) $this->stale();
            foreach ($offering->getRelation('meetings') as $meeting) if (!$meeting instanceof ClassOfferingMeeting) $this->stale();
            foreach ($offering->getRelation('facultyAssignments') as $assignment) {
                if (!$assignment instanceof FacultyAssignment || ($assignment->is_active && !$assignment->relationLoaded('faculty'))) $this->stale();
            }
        }
    }

    private function match(array $input, array $context): array
    {
        $this->assertContext($context);
        ['faculty' => $faculty, 'faculty_profile' => $profile, 'term' => $term, 'offerings' => $offerings] = $context;
        $fields = $input['fields']; $issues = []; $today = SchoolTime::today()->toDateString();
        if ($faculty->role !== 'faculty' || $faculty->account_status !== 'active' || $faculty->deleted_at !== null
            || trim((string) $faculty->institutional_id) === '' || mb_strlen((string) $faculty->institutional_id) > 50) {
            $issues[] = 'Select an active Faculty account with an institutional ID.';
        }
        if (trim($fields['faculty_id']) === '' || trim($fields['faculty_id']) !== (string) $faculty->institutional_id) {
            $issues[] = 'The Faculty ID does not match the selected account.';
        }
        if (self::normalize($fields['faculty_name']) === '' || self::normalize($fields['faculty_name']) !== self::normalize((string) $faculty->name)) {
            $issues[] = 'The Faculty name does not match the selected account.';
        }
        if ($profile !== null && ((int) ($profile['user_id'] ?? 0) !== (int) $faculty->id
            || (string) ($profile['employee_number'] ?? '') !== (string) $faculty->institutional_id)) {
            $issues[] = 'Review the Faculty account identifier before importing.';
        }
        $department = self::normalize((string) $faculty->department_name);
        $profileDepartment = self::normalize((string) ($profile['department_name'] ?? ''));
        if (($fields['department'] !== '' && $department !== '' && self::normalize($fields['department']) !== $department)
            || ($profileDepartment !== '' && $department !== '' && $profileDepartment !== $department)) {
            $issues[] = 'The department requires review against the selected account.';
        }
        $termValid = $term && $context['current_terms']->count() === 1 && (int) $context['current_terms']->first()->id === (int) $term->id
            && $term->is_active && $term->start_date && $term->end_date && $term->start_date->toDateString() <= $today && $term->end_date->toDateString() >= $today;
        if (!$termValid) $issues[] = 'Exactly one current active academic term is required.';
        elseif ($this->semester($fields['semester']) === null || $this->schoolYear($fields['school_year']) === null
            || $this->semester($fields['semester']) !== $this->semester((string) $term->semester)
            || $this->schoolYear($fields['school_year']) !== $this->schoolYear((string) $term->academic_year)) {
            $issues[] = 'The semester and school year do not match the current term.';
        }
        if ($input['is_sample']) $issues[] = 'Sample documents cannot verify teaching assignments.';
        if ($input['truncated']) $issues[] = 'Review every source row before matching this document.';

        $rows = []; $grouped = [];
        foreach ($input['subjects'] as $index => $source) {
            $edp = strtoupper(trim($source['edp_code']));
            $rows[$index] = ['index' => $index, 'status' => 'matched', 'issues' => [], 'extracted' => $source, 'offering_id' => null, 'group_index' => null];
            $grouped[$edp][] = $index;
        }
        $groups = []; $matched = collect(); $restores = [];
        foreach ($grouped as $edp => $indices) {
            $edp = (string) $edp;
            $group = ['edp_code' => $edp, 'source_row_indices' => $indices, 'status' => 'matched', 'issues' => [],
                'offering_id' => null, 'schedule_revision' => null, 'instructor' => null, 'meetings' => [], 'change' => null,
                'catalog_units' => null, 'source_units' => null, 'unit_catalog_difference' => false,
                'units_review' => 'institutional_source', 'type_review' => 'institutional_source'];
            $candidates = $termValid ? $offerings->filter(fn ($offering) => (int) $offering->academic_term_id === (int) $term->id
                && strtoupper((string) $offering->edp_code) === $edp) : collect();
            if (!preg_match('/\A[A-Z0-9][A-Z0-9._\/-]*\z/', $edp)) $this->issue($group, 'unsupported', 'Enter an exact EDP code without internal spaces.');
            elseif ($candidates->isEmpty()) $this->issue($group, 'missing', 'No exact EDP match exists in the current term.');
            elseif ($candidates->count() !== 1) $this->issue($group, 'ambiguous', 'More than one offering matches this EDP code.');
            else {
                $offering = $candidates->first(); $subject = $offering->getRelation('subject');
                $group['offering_id'] = (int) $offering->id; $group['schedule_revision'] = (int) $offering->schedule_revision;
                $group['catalog_units'] = $subject ? (string) $subject->units : null;
                $group['source_units'] = $input['subjects'][$indices[0]]['units'];
                $group['unit_catalog_difference'] = $subject && $this->unitValue((string) $subject->units) !== null
                    && $this->unitValue($group['source_units']) !== null
                    && $this->unitValue($group['source_units']) !== $this->unitValue((string) $subject->units);
                $group['meetings'] = $this->meetingDisplay($offering);
                if ($offering->status !== 'active' || !$subject?->is_active || (int) $offering->schedule_revision < 1 || (int) $offering->schedule_revision > 4294967294) {
                    $this->issue($group, 'conflicting', 'The offering and subject require an active, valid record.');
                }
                $sourceBlocks = []; $allSourceValid = true; $first = $input['subjects'][$indices[0]];
                foreach ($indices as $index) {
                    $source = $input['subjects'][$index];
                    if (self::normalize($source['subject_code']) === '' || !$subject
                        || self::normalize($source['subject_code']) !== self::normalize((string) $subject->subject_code)
                        || self::normalize($source['subject_code']) !== self::normalize($first['subject_code'])) {
                        $this->issue($group, 'conflicting', 'Every source row must match the same exact subject code.');
                    }
                    if (self::normalize($source['section']) !== self::normalize((string) $offering->section_code)
                        || self::normalize($source['section']) !== self::normalize($first['section'])) {
                        $this->issue($group, 'conflicting', 'Every source row must match the offering section.');
                    }
                    if ($this->unitValue($source['units']) === null) $this->issue($group, 'unsupported', 'Review numeric units for every source row.');
                    elseif ($this->unitValue($source['units']) !== $this->unitValue($first['units'])) $this->issue($group, 'conflicting', 'Repeated rows for one EDP must show the same units.');
                    $expanded = $this->sourceBlocks($source['days'], $source['time'], $source['room']);
                    if ($expanded === null) $allSourceValid = false;
                    else $sourceBlocks = array_merge($sourceBlocks, $expanded);
                }
                $official = $this->officialBlocks($offering);
                if (!$allSourceValid || !$this->validBlocks($sourceBlocks)) $this->issue($group, 'unsupported', 'Enter complete, nonoverlapping weekdays and explicit time ranges for every source row.');
                elseif ($official === null) $this->issue($group, 'conflicting', 'The offering requires valid complete meeting blocks.');
                elseif ($this->canonical($sourceBlocks) !== $this->canonical($official)) $this->issue($group, 'conflicting', 'The complete weekday, time and room schedule does not match the offering.');

                $assignments = $offering->getRelation('facultyAssignments');
                $active = $assignments->filter(fn ($assignment) => $assignment->is_active)->values();
                $pair = $assignments->filter(fn ($assignment) => (int) $assignment->faculty_user_id === (int) $faculty->id)->values();
                if ($assignments->contains(fn ($assignment) => (int) $assignment->class_offering_id !== (int) $offering->id) || $pair->count() > 1 || $active->count() > 1) {
                    $this->issue($group, 'ambiguous', 'Review the existing instructor assignments before importing.');
                } elseif ($active->isNotEmpty()) {
                    $current = $active->first(); $instructor = $current->getRelation('faculty');
                    $group['instructor'] = $instructor ? ['id' => (int) $instructor->id, 'name' => $instructor->name, 'institutional_id' => $instructor->institutional_id] : null;
                    if ((int) $current->faculty_user_id !== (int) $faculty->id || $current->assignment_type !== 'instructor'
                        || !$instructor || (int) $instructor->id !== (int) $faculty->id || $instructor->role !== 'faculty'
                        || $instructor->account_status !== 'active' || $instructor->deleted_at !== null) {
                        $this->issue($group, 'conflicting', 'Review the current instructor separately before importing this class.');
                    } else $group['change'] = 'retain';
                } else $group['change'] = $pair->isEmpty() ? 'add' : 'restore';
                if ($group['status'] === 'matched') {
                    $matched->push($offering);
                    if ($group['change'] === 'restore') $restores[] = (int) $offering->id;
                }
            }
            $group['issues'] = array_values(array_unique($group['issues']));
            foreach ($indices as $index) $rows[$index] = array_replace($rows[$index], ['status' => $group['status'], 'issues' => $group['issues'],
                'offering_id' => $group['offering_id'], 'group_index' => count($groups)]);
            $groups[] = $group;
        }
        $matched = $matched->sortBy('id')->values(); sort($restores, SORT_NUMERIC);
        $omissions = array_values(array_unique($context['omitted_active_offering_ids'])); sort($omissions, SORT_NUMERIC);
        $ready = !$issues && count($rows) === count($input['subjects']) && collect($groups)->every(fn ($group) => $group['status'] === 'matched');

        return ['ready' => $ready, 'issues' => array_values(array_unique($issues)), 'rows' => array_values($rows), 'groups' => $groups,
            'source_row_count' => count($rows), 'faculty_id' => (int) $faculty->id, 'academic_term_id' => $termValid ? (int) $term->id : null,
            'class_offering_ids' => $matched->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'reviewed_offerings' => $matched->map(fn ($offering) => ['offering_id' => (int) $offering->id, 'schedule_revision' => (int) $offering->schedule_revision])->all(),
            'restore_required_ids' => $restores, 'preserved_omission_ids' => $omissions, 'input' => $input,
            'fingerprint' => $ready ? $this->fingerprint($input, $context, $matched) : null];
    }

    private function issue(array &$group, string $status, string $message): void
    {
        if ($group['status'] === 'matched') $group['status'] = $status;
        $group['issues'][] = $message;
    }

    private function semester(string $value): ?string
    {
        return match (self::normalize($value)) {
            'FIRST SEMESTER', '1ST SEMESTER', 'FIRST SEM', '1ST SEM' => 'first',
            'SECOND SEMESTER', '2ND SEMESTER', 'SECOND SEM', '2ND SEM' => 'second', 'SUMMER' => 'summer', default => null,
        };
    }

    private function schoolYear(string $value): ?string
    {
        if (!preg_match('/\A([0-9]{4})\s*[-\x{2013}]\s*([0-9]{4})\z/u', self::normalize($value), $match)
            || (int) $match[2] !== (int) $match[1] + 1) return null;
        return $match[1].'-'.$match[2];
    }

    private function sourceBlocks(string $days, string $time, string $room): ?array
    {
        $tokens = preg_split('/[\s,;\/&]+/u', self::normalize($days), -1, PREG_SPLIT_NO_EMPTY);
        $aliases = ['M' => ['Monday'], 'MON' => ['Monday'], 'MONDAY' => ['Monday'],
            'T' => ['Tuesday'], 'TUE' => ['Tuesday'], 'TUES' => ['Tuesday'], 'TUESDAY' => ['Tuesday'],
            'W' => ['Wednesday'], 'WED' => ['Wednesday'], 'WEDNESDAY' => ['Wednesday'],
            'TH' => ['Thursday'], 'THU' => ['Thursday'], 'THUR' => ['Thursday'], 'THURS' => ['Thursday'], 'THURSDAY' => ['Thursday'],
            'F' => ['Friday'], 'FRI' => ['Friday'], 'FRIDAY' => ['Friday'], 'SAT' => ['Saturday'], 'SATURDAY' => ['Saturday'],
            'SUN' => ['Sunday'], 'SUNDAY' => ['Sunday'], 'MWF' => ['Monday', 'Wednesday', 'Friday'], 'TTH' => ['Tuesday', 'Thursday']];
        if (!$tokens || ($range = $this->timeRange($time)) === null) return null;
        $expanded = [];
        foreach ($tokens as $token) {
            if (!isset($aliases[$token])) return null;
            foreach ($aliases[$token] as $day) {
                if (in_array($day, $expanded, true)) return null;
                $expanded[] = $day;
            }
        }
        return array_map(fn ($day) => [$day, $range[0], $range[1], self::normalize($room)], $expanded);
    }

    private function unitValue(string $value): ?int
    {
        // Compare repeated source values, without treating course units as component authority.
        if (!preg_match('/\A([0-9]{1,3})(?:\.([0-9]{1,2}))?\z/', trim($value), $parts)) return null;
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    private function timeRange(string $value): ?array
    {
        $value = self::normalize($value); $separator = '\s*(?:[-\x{2013}\x{2014}]|TO)\s*';
        $twelve = '([0-9]{1,2}(?::[0-9]{2}(?::[0-9]{2})?)?)\s*(AM|PM)';
        if (preg_match('/\A'.$twelve.$separator.$twelve.'\z/u', $value, $parts)) {
            $start = $this->twelveClock($parts[1], $parts[2]); $end = $this->twelveClock($parts[3], $parts[4]);
        } elseif (preg_match('/\A([0-9]{1,2}:[0-9]{2}(?::[0-9]{2})?)'.$separator.'([0-9]{1,2}:[0-9]{2}(?::[0-9]{2})?)\z/u', $value, $parts)) {
            $start = $this->clock($parts[1]); $end = $this->clock($parts[2]);
        } else return null;
        return $start !== null && $end !== null && $end > $start ? [$start, $end] : null;
    }

    private function twelveClock(string $value, string $period): ?string
    {
        $parts = explode(':', $value); $hour = (int) $parts[0]; $minute = (int) ($parts[1] ?? 0); $second = (int) ($parts[2] ?? 0);
        if ($hour < 1 || $hour > 12 || $minute > 59 || $second > 59) return null;
        return sprintf('%02d:%02d:%02d', ($hour % 12) + ($period === 'PM' ? 12 : 0), $minute, $second);
    }

    private function clock(string $value): ?string
    {
        if (!preg_match('/\A([0-9]{1,2}):([0-9]{2})(?::([0-9]{2}))?\z/', $value, $parts)
            || (int) $parts[1] > 23 || (int) $parts[2] > 59 || (int) ($parts[3] ?? 0) > 59) return null;
        return sprintf('%02d:%02d:%02d', (int) $parts[1], (int) $parts[2], (int) ($parts[3] ?? 0));
    }

    private function validBlocks(array $blocks): bool
    {
        if (!$blocks || count($blocks) > AcademicOfferingService::MAX_MEETINGS) return false;
        foreach ($blocks as $index => [$day, $start, $end]) foreach (array_slice($blocks, 0, $index) as [$previousDay, $previousStart, $previousEnd]) {
            if ($day === $previousDay && $start < $previousEnd && $end > $previousStart) return false;
        }
        return true;
    }

    private function officialBlocks(ClassOffering $offering): ?array
    {
        $meetings = $offering->getRelation('meetings'); $blocks = []; $positions = [];
        foreach ($meetings as $meeting) {
            $start = $this->clock((string) $meeting->start_time); $end = $this->clock((string) $meeting->end_time);
            if (!in_array($meeting->day_of_week, AcademicOfferingService::DAYS, true) || $start === null || $end === null || $end <= $start
                || !in_array($meeting->delivery_mode, AcademicOfferingService::MODES, true)
                || !preg_match('/\A[0-9]{2}:[0-9]{2}(?::[0-9]{2})?\z/', (string) $meeting->start_time)
                || !preg_match('/\A[0-9]{2}:[0-9]{2}(?::[0-9]{2})?\z/', (string) $meeting->end_time)
                || (int) $meeting->class_offering_id !== (int) $offering->id) return null;
            $positions[] = (int) $meeting->position;
            $blocks[] = [$meeting->day_of_week, $start, $end, self::normalize((string) $meeting->room_or_link)];
        }
        sort($positions, SORT_NUMERIC);
        return $this->validBlocks($blocks) && $positions === range(1, count($blocks)) ? $blocks : null;
    }

    private function canonical(array $blocks): array
    {
        // Encode each tuple so punctuation in a room can never collide with field delimiters.
        $values = array_map(fn ($block) => json_encode($block, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $blocks);
        sort($values, SORT_STRING);
        return $values;
    }

    private function meetingDisplay(ClassOffering $offering): array
    {
        return $offering->getRelation('meetings')->sortBy([['position', 'asc'], ['id', 'asc']])->map(fn ($meeting) => [
            'id' => (int) $meeting->id, 'position' => (int) $meeting->position, 'day_of_week' => $meeting->day_of_week,
            'start_time' => $meeting->start_time, 'end_time' => $meeting->end_time, 'room_or_link' => $meeting->room_or_link,
            'delivery_mode' => $meeting->delivery_mode])->values()->all();
    }

    private function fingerprint(array $input, array $context, Collection $matched): string
    {
        $userState = fn ($user) => $user ? ['id' => (int) $user->id, 'institutional_id' => $user->institutional_id, 'name' => $user->name,
            'department_name' => $user->department_name, 'role' => $user->role, 'account_status' => $user->account_status,
            'deleted_at' => $user->deleted_at?->toISOString()] : null;
        $termState = fn ($term) => ['id' => (int) $term->id, 'academic_year' => $term->academic_year, 'semester' => $term->semester,
            'is_active' => (bool) $term->is_active, 'start_date' => $term->start_date?->toDateString(), 'end_date' => $term->end_date?->toDateString()];
        $profile = $context['faculty_profile']; $omissions = $context['omitted_active_offering_ids']; sort($omissions, SORT_NUMERIC);
        $state = ['version' => 1, 'date' => SchoolTime::today()->toDateString(), 'input' => $input, 'faculty' => $userState($context['faculty']),
            'profile' => $profile ? array_intersect_key($profile, array_flip(['id', 'user_id', 'employee_number', 'department_name'])) : null,
            'current_terms' => $context['current_terms']->sortBy('id')->map($termState)->values()->all(),
            'term' => $termState($context['term']), 'omissions' => $omissions,
            'offerings' => $matched->sortBy('id')->map(function ($offering) use ($userState) {
                $subject = $offering->getRelation('subject');
                return ['id' => (int) $offering->id, 'academic_term_id' => (int) $offering->academic_term_id, 'edp_code' => $offering->edp_code,
                    'status' => $offering->status, 'schedule_revision' => (int) $offering->schedule_revision, 'section_code' => $offering->section_code,
                    'subject' => ['id' => (int) $subject->id, 'subject_code' => $subject->subject_code, 'subject_title' => $subject->subject_title,
                        'units' => (string) $subject->units, 'is_active' => (bool) $subject->is_active],
                    'meetings' => $this->meetingDisplay($offering),
                    'assignments' => $offering->getRelation('facultyAssignments')->sortBy('id')->map(fn ($assignment) => [
                        'id' => (int) $assignment->id, 'faculty_user_id' => (int) $assignment->faculty_user_id,
                        'class_offering_id' => (int) $assignment->class_offering_id, 'assignment_type' => $assignment->assignment_type,
                        'is_active' => (bool) $assignment->is_active, 'source_reference' => $assignment->source_reference,
                        'verified_by' => $assignment->verified_by, 'verified_at' => $assignment->verified_at?->toISOString(),
                        'verified_schedule_revision' => $assignment->verified_schedule_revision,
                        'faculty' => $assignment->is_active ? $userState($assignment->getRelation('faculty')) : null])->values()->all()];
            })->values()->all()];
        return hash('sha256', json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['preview_token' => 'The academic records changed. Review and match the document again.']);
    }
}
