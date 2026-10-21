<?php

namespace App\Services;

use App\Models\{AcademicTerm, AppointmentSchedule, ClassOffering, ClassOfferingMeeting, FacultyAssignment, StudyLoad, StudyLoadItem, Subject, User};
use App\Support\SchoolTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class AcademicEnrollmentService
{
    public function __construct(private readonly AuditService $audit) {}

    /** The mode and optional locked reviewer are server-owned arguments, never request-selected behavior. */
    public function save(StudyLoad $enrollment, array $input, User $actor, bool $mergeOnly = false, ?callable $lockedReview = null): StudyLoad
    {
        $data = Validator::make($input, [
            'student_user_id'=>['required','integer','exists:users,id'],
            'academic_term_id'=>['required','integer','exists:academic_terms,id'],
            'enrollment_revision'=>['required','integer','min:0','max:4294967294'],
            'program_code'=>['required','string','max:30'], 'program_name'=>['required','string','max:255'],
            'year_level'=>['required','string','max:30'], 'section_code'=>['nullable','string','max:30'],
            'source_reference'=>['required','string','max:255'], 'verified'=>['required','accepted'],
            'class_offering_ids'=>['required','array','min:1','max:40'],
            'class_offering_ids.*'=>['required','integer','distinct','exists:class_offerings,id'],
            'restore_dropped_offering_ids'=>[$mergeOnly ? 'sometimes' : 'prohibited','array','max:40'],
            'restore_dropped_offering_ids.*'=>['required','integer','distinct'],
            'merge_only'=>['prohibited'], 'locked_review'=>['prohibited'], 'source_kind'=>['prohibited'],
        ])->validate();
        $ids = array_map('intval', $data['class_offering_ids']);
        $restored = array_map('intval', $data['restore_dropped_offering_ids'] ?? []);
        if (array_diff($restored, $ids)) throw ValidationException::withMessages(['restore_dropped_offering_ids'=>'Choose restorations only from the reviewed classes.']);
        // This read only chooses participants to lock. All authoritative values are rechecked below.
        $observedCodes = ClassOffering::whereIn('id',$ids)->pluck('edp_code')->map(fn ($code) => strtoupper($code))->all();
        $catalogIds = $lockedReview ? ClassOffering::where('academic_term_id',$data['academic_term_id'])
            ->whereIn(DB::raw('UPPER(edp_code)'),$observedCodes)->pluck('id')->all() : $ids;
        $participantIds = array_values(array_unique(array_filter(array_merge(
            [$actor->id, (int) $data['student_user_id'], $enrollment->student_user_id],
            FacultyAssignment::whereIn('class_offering_id',$catalogIds)->where('is_active',true)->pluck('faculty_user_id')->all()
        ))));

        return DB::transaction(function () use ($enrollment,$data,$ids,$restored,$actor,$participantIds,$mergeOnly,$lockedReview,$catalogIds) {
            $participants = User::whereIn('id',$participantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $participants->get($actor->id);
            abort_unless($actor?->isAdmin() && $actor->account_status === 'active',403);
            $student = $participants->get((int)$data['student_user_id']);
            if (!$student?->isStudent() || $student->account_status !== 'active') {
                throw ValidationException::withMessages(['student_user_id'=>'Choose an active student account.']);
            }
            $identityCandidates = collect([$student]);
            if ($lockedReview && preg_match('/^[0-9]{8}$/D',(string)$student->institutional_id)!==1)
                throw ValidationException::withMessages(['student_user_id'=>'Review the student institutional ID before importing this document.']);
            $terms = AcademicTerm::orderBy('id')->lockForUpdate()->get();
            $current = $terms->filter(fn ($term) => $term->is_active && $term->start_date->toDateString() <= SchoolTime::today()->toDateString()
                && $term->end_date->toDateString() >= SchoolTime::today()->toDateString());
            $term = $current->count() === 1 ? $current->first() : null;
            if (!$term || (int)$term->id !== (int)$data['academic_term_id']) {
                throw ValidationException::withMessages(['academic_term_id'=>'Choose the current active academic term.']);
            }
            $saved = $enrollment->exists ? StudyLoad::whereKey($enrollment->id)->lockForUpdate()->firstOrFail() : new StudyLoad;
            $expected = (int)$data['enrollment_revision'];
            if (($saved->exists ? (int)$saved->enrollment_revision : 0) !== $expected) $this->stale();
            if ($saved->exists && ((int)$saved->student_user_id !== $student->id || (int)$saved->academic_term_id !== $term->id)) {
                throw ValidationException::withMessages(['student_user_id'=>'The student and term cannot change after enrollment is saved.']);
            }
            if (!$saved->exists && StudyLoad::where('student_user_id',$student->id)->where('academic_term_id',$term->id)->sharedLock()->exists()) $this->stale();

            $offerings = ClassOffering::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
            $catalog = $lockedReview ? ClassOffering::where('academic_term_id',$term->id)
                ->whereIn(DB::raw('UPPER(edp_code)'),$offerings->pluck('edp_code')->map(fn ($code) => strtoupper($code)))
                ->orderBy('id')->lockForUpdate()->get() : $offerings;
            if ($catalog->pluck('id')->diff($catalogIds)->isNotEmpty()) $this->stale();
            $subjects = Subject::whereIn('id',$catalog->pluck('subject_id'))->orderBy('id')->sharedLock()->get()->keyBy('id');
            $assignments = FacultyAssignment::whereIn('class_offering_id',$catalog->pluck('id'))->where('is_active',true)->orderBy('id')->lockForUpdate()->get();
            if ($assignments->pluck('faculty_user_id')->diff($participantIds)->isNotEmpty()) $this->stale();
            $meetings = ClassOfferingMeeting::whereIn('class_offering_id',$catalog->pluck('id'))->orderBy('class_offering_id')->orderBy('position')->orderBy('id')->sharedLock()->get()->groupBy('class_offering_id');
            foreach ($catalog as $candidate) {
                $teachers = $assignments->where('class_offering_id',$candidate->id)->values();
                foreach ($teachers as $assignment) $assignment->setRelation('faculty',$participants->get($assignment->faculty_user_id));
                $candidate->setRelation('facultyAssignments',$teachers)->setRelation('meetings',$meetings->get($candidate->id,collect()))
                    ->setRelation('subject',$subjects->get($candidate->subject_id));
            }
            if ($offerings->count() !== count($ids)) $this->invalidClasses();
            foreach ($offerings as $offering) {
                if ((int)$offering->academic_term_id !== $term->id || $offering->status !== 'active' || !$subjects->get($offering->subject_id)?->is_active) $this->invalidClasses();
                $teachers = $assignments->where('class_offering_id',$offering->id)->values();
                $teacher = $teachers->count() === 1 ? $participants->get($teachers->first()->faculty_user_id) : null;
                if (!$teacher?->isFaculty() || $teacher->account_status !== 'active' || $teachers->first()->assignment_type !== 'instructor') {
                    throw ValidationException::withMessages(['class_offering_ids'=>'Every selected class needs exactly one active assigned instructor.']);
                }
                $blocks = $meetings->get($offering->id,collect());
                $this->assertValidMeetings($blocks);
                $teachers->first()->setRelation('faculty',$teacher);
                $offering->setRelation('facultyAssignments',$teachers)->setRelation('meetings',$blocks)->setRelation('subject',$subjects->get($offering->subject_id));
            }
            $items = $saved->exists ? $saved->items()->orderBy('id')->lockForUpdate()->get() : collect();
            $saved->setRelation('items',$items);
            $enrolled = $items->where('enrollment_status','enrolled')->pluck('class_offering_id')->map(fn ($id)=>(int)$id)->all();
            $dropped = $items->where('enrollment_status','dropped')->pluck('class_offering_id')->map(fn ($id)=>(int)$id)->all();
            if ($mergeOnly && array_diff(array_intersect($ids,$dropped),$restored)) {
                throw ValidationException::withMessages(['restore_dropped_offering_ids'=>'Confirm each dropped class that should be restored.']);
            }
            if ($mergeOnly && array_diff($restored,$dropped)) {
                throw ValidationException::withMessages(['restore_dropped_offering_ids'=>'Only previously dropped classes can be restored.']);
            }
            $wasVerified = $saved->exists && $saved->enrollment_status === 'officially_enrolled' && $saved->verified_at !== null;
            if ($mergeOnly && !$wasVerified && array_diff($enrolled,$ids)) {
                throw ValidationException::withMessages(['class_offering_ids'=>'Review all active classes before verifying this enrollment.']);
            }
            $finalIds = $mergeOnly ? array_values(array_unique(array_merge($enrolled,$ids))) : $ids;
            if (count($finalIds)>40) throw ValidationException::withMessages(['class_offering_ids'=>'An enrollment can contain at most 40 active classes.']);
            $newIds = $wasVerified ? array_diff($ids,$enrolled) : $ids;
            $this->assertNoBookedConflict($student,$term,$offerings->whereIn('id',$newIds));

            // The trusted caller may recheck its reviewed fingerprint while all authoritative rows remain locked.
            if ($lockedReview) $lockedReview(['enrollment'=>$saved->exists ? $saved : null,'student'=>$student,'term'=>$term,'offerings'=>$catalog,
                'current_terms'=>$current->values(),'identity_candidates'=>$identityCandidates]);

            $saved->fill(collect($data)->only(['student_user_id','academic_term_id','program_code','program_name','year_level','section_code','source_reference'])->all());
            $saved->enrollment_status = 'officially_enrolled';
            $saved->verified_at = now();
            $saved->enrollment_revision = $expected + 1;
            $saved->save();
            $droppedCount = $mergeOnly ? 0 : $saved->items()->where('enrollment_status','enrolled')->whereNotIn('class_offering_id',$ids)->update(['enrollment_status'=>'dropped']);
            foreach ($ids as $id) StudyLoadItem::updateOrCreate(['study_load_id'=>$saved->id,'class_offering_id'=>$id],['enrollment_status'=>'enrolled']);
            $this->syncAcademicProfile($saved);
            $this->audit->log('academic.enrollment_verified',$actor,$saved,['academic_term_id'=>$term->id,'item_count'=>count($finalIds),
                'dropped_count'=>$droppedCount,'record_revision'=>$saved->enrollment_revision,'source_kind'=>$mergeOnly ? 'ocr_review' : 'authorized_manual_entry']);
            return $saved->fresh(['items','student','term']);
        },3);
    }

    private function syncAcademicProfile(StudyLoad $enrollment): void
    {
        // The Student and current verified load are already locked in this transaction.
        // This is the last approved academic snapshot; current-term eligibility still comes from StudyLoad.
        $query = DB::table('student_profiles')->where('user_id', $enrollment->student_user_id);
        $profile = $query->lockForUpdate()->first();
        $academic = $enrollment->only(['program_code', 'program_name', 'year_level', 'section_code']);
        if (! $profile) {
            DB::table('student_profiles')->insert($academic + ['user_id' => $enrollment->student_user_id,
                'created_at' => now(), 'updated_at' => now()]);
            return;
        }
        $changed = array_filter($academic, fn ($value, $key) => $profile->{$key} !== $value, ARRAY_FILTER_USE_BOTH);
        if ($changed) $query->update($changed + ['updated_at' => now()]);
        // Existing standing, identity and creation timestamp are not inferred from an enrollment document.
    }

    private function assertValidMeetings(Collection $meetings): void
    {
        $valid = $meetings->isNotEmpty() && $meetings->count()<=AcademicOfferingService::MAX_MEETINGS && $meetings->pluck('position')->all()===range(1,$meetings->count());
        $checked=[];
        foreach ($meetings as $meeting) {
            $valid = $valid && in_array($meeting->day_of_week,AcademicOfferingService::DAYS,true)
                && in_array($meeting->delivery_mode,AcademicOfferingService::MODES,true)
                && is_string($meeting->start_time) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D',$meeting->start_time)===1
                && is_string($meeting->end_time) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D',$meeting->end_time)===1;
            if (!$valid) break;
            $start=$this->clock($meeting->start_time); $end=$this->clock($meeting->end_time);
            if ($end<=$start) { $valid=false; break; }
            foreach ($checked as [$day,$from,$until]) if ($day===$meeting->day_of_week && $from<$end && $until>$start) $valid=false;
            $checked[]=[$meeting->day_of_week,$start,$end];
        }
        if (!$valid) throw ValidationException::withMessages(['class_offering_ids'=>'Review incomplete or invalid class meeting schedules before verifying enrollment.']);
    }

    private function assertNoBookedConflict(User $student, AcademicTerm $term, Collection $newOfferings): void
    {
        if ($newOfferings->isEmpty()) return;
        $termStart=SchoolTime::at($term->start_date->toDateString()); $termEnd=SchoolTime::at($term->end_date->toDateString())->addDay();
        $appointments=AppointmentSchedule::where('student_id',$student->id)->whereIn('status',CaseLifecycleService::ACTIVE_APPOINTMENTS)
            ->where('scheduled_end','>',SchoolTime::utc(SchoolTime::now()))->where('scheduled_start','<',SchoolTime::utc($termEnd))
            ->where('scheduled_end','>',SchoolTime::utc($termStart))->orderBy('id')->sharedLock()->get();
        foreach ($appointments as $appointment) {
            $start=SchoolTime::local($appointment->scheduled_start); $end=SchoolTime::local($appointment->scheduled_end);
            if ($end<=$start) throw ValidationException::withMessages(['class_offering_ids'=>'Review an invalid consultation schedule before verifying enrollment.']);
            if ($start<SchoolTime::now()) $start=SchoolTime::now();
            if ($start<$termStart) $start=$termStart->copy(); if ($end>$termEnd) $end=$termEnd->copy();
            if ($end<=$start) continue;
            foreach ($newOfferings as $offering) foreach ($offering->meetings as $meeting) {
                $weekday=array_search($meeting->day_of_week,AcademicOfferingService::DAYS,true)+1;
                $date=$start->copy()->startOfDay()->addDays(($weekday-$start->isoWeekday()+7)%7);
                $from=SchoolTime::at($date->toDateString(),$meeting->start_time); $until=SchoolTime::at($date->toDateString(),$meeting->end_time);
                if ($until<=$start) { $from->addWeek(); $until->addWeek(); }
                if ($from<$end && $until>$start) throw ValidationException::withMessages(['class_offering_ids'=>'A selected class conflicts with an existing consultation. Review the class or booking before verifying enrollment.']);
            }
        }
    }

    private function clock(string $value): string { return strlen($value)===5 ? $value.':00' : $value; }
    private function stale(): never { throw ValidationException::withMessages(['enrollment_revision'=>'This enrollment has changed. Refresh the page and review its classes.']); }
    private function invalidClasses(): never { throw ValidationException::withMessages(['class_offering_ids'=>'Choose active classes from the selected academic term.']); }
}
