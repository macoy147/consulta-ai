<?php

namespace App\Services;

use App\Models\{AcademicTerm, AppointmentSchedule, ClassOffering, ClassOfferingMeeting, FacultyAssignment, FacultyAvailability, StudyLoad, StudyLoadItem, Subject, User};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Illuminate\Encryption\Encrypter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentSlotPreferenceService
{
    private const PURPOSE = 'student-slot-preference-v1';
    private const TTL = 900;
    private const MODES = ['Either', 'Face-to-face', 'Online'];
    private const ACTIVE = ['pending_student_confirmation', 'confirmed', 'reschedule_requested', 'rescheduled'];

    public function preview(User $student, int $itemId, string $date, string $mode = 'Either'): array
    {
        try {
        $this->date($date);
        if (!in_array($mode, self::MODES, true)) $this->invalid('mode');
        $observed = StudyLoadItem::find($itemId);
        if (!$observed || !StudyLoad::whereKey($observed->study_load_id)->where('student_user_id', $student->id)->exists()) $this->invalid();
        $ids = array_unique(array_merge([$student->id], FacultyAssignment::where('class_offering_id', $observed->class_offering_id)
            ->where('is_active', true)->pluck('faculty_user_id')->all()));
        sort($ids, SORT_NUMERIC);

        return DB::transaction(function () use ($student, $itemId, $date, $mode, $ids) {
            $users = User::withTrashed()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $terms = AcademicTerm::orderBy('id')->sharedLock()->get();
            $context = $this->contextLocked($student, $itemId, $users, $terms, $date);
            // Obtain time after all locks, including policy, windows and appointment reads.
            $now = SchoolTime::now();
            $this->assertCurrentDay($context, $terms, $now);
            $slots = app(SmartSchedulingService::class)->availablePreferenceSlots($context, $now);
            if ($mode !== 'Either') $slots = $slots->where('mode', $mode)->values();
            $distinct = $slots->unique(fn ($slot) => $slot['start'].'|'.$slot['end'].'|'.$slot['mode'])->values();
            return ['date'=>$date, 'timezone'=>'Asia/Manila', 'slots'=>$distinct->take(250)->map(function ($slot) use ($context, $now) {
                $window = collect($context->windows)->firstWhere('id', $slot['availability_id']);
                $claims = ['purpose'=>self::PURPOSE, 'instance'=>$this->instance(), 'issued'=>$now->timestamp, 'expires'=>$now->timestamp+self::TTL,
                    'student_id'=>$context->studentId, 'item_id'=>$context->itemId, 'faculty_id'=>$context->facultyId,
                    'binding'=>$this->digest($context->binding), 'window_id'=>$window['id'], 'window'=>$this->digest($window),
                    'start'=>$slot['start'], 'end'=>$slot['end'], 'mode'=>$slot['mode']];
                return ['selection'=>$this->encrypter()->encryptString(json_encode($claims, JSON_THROW_ON_ERROR)),
                    'start'=>$slot['start'], 'end'=>$slot['end'], 'mode'=>$slot['mode']];
            })->all(), 'truncated'=>$distinct->count()>250];
        }, 3);
        } catch (QueryException $error) { $this->rethrowContention($error,'date'); }
    }

    /** Caller holds the complete sorted user union followed by all current term shared locks. */
    public function contextLocked(User $student, int $itemId, Collection $users, Collection $terms, string $date): StudentSchedulingContext
    {
        if (DB::transactionLevel()<1) throw new \LogicException('A scheduling context requires a transaction.');
        $student = $users->get($student->id);
        abort_unless($student && !$student->trashed() && $student->isStudent() && $student->account_status==='active', 403);
        abort_if(app(AccountEmailService::class)->verificationRequired() && !$student->hasVerifiedEmail(), 403);
        $day = $this->date($date);
        $current = $this->currentTerm($terms, SchoolTime::today()->toDateString());
        $loads = StudyLoad::where('student_user_id', $student->id)->orderBy('id')->sharedLock()->get()->keyBy('id');
        $items = StudyLoadItem::whereIn('study_load_id', $loads->keys())->orderBy('id')->sharedLock()->get();
        $item = $items->firstWhere('id', $itemId);
        $load = $item ? $loads->get($item->study_load_id) : null;
        if (!$item || !$load || $item->enrollment_status!=='enrolled' || $load->enrollment_status!=='officially_enrolled'
            || !$load->verified_at || (int)$load->academic_term_id!==(int)$current->id) $this->invalid();

        $selectedAssignments = FacultyAssignment::where('class_offering_id', $item->class_offering_id)->where('is_active', true)
            ->orderBy('id')->sharedLock()->get();
        $assignment = $selectedAssignments->count()===1 ? $selectedAssignments->first() : null;
        $faculty = $assignment ? $users->get($assignment->faculty_user_id) : null;
        if (!$assignment || $assignment->assignment_type!=='instructor' || !$faculty || $faculty->trashed()
            || !$faculty->isFaculty() || $faculty->account_status!=='active') $this->invalid();

        $coveringTermIds = $terms->filter(fn ($term) => $term->is_active && $term->start_date->toDateString()<=$date
            && $term->end_date->toDateString()>=$date)->pluck('id')->all();
        $busyLoadIds = $loads->filter(fn ($row) => $row->enrollment_status==='officially_enrolled' && $row->verified_at
            && in_array($row->academic_term_id, $coveringTermIds))->keys()->all();
        $studentOfferingIds = $items->where('enrollment_status', 'enrolled')->whereIn('study_load_id', $busyLoadIds)->pluck('class_offering_id');
        $facultyAssignments = FacultyAssignment::where('faculty_user_id', $faculty->id)->where('is_active', true)
            ->orderBy('id')->sharedLock()->get();
        $ids = $studentOfferingIds->merge($facultyAssignments->pluck('class_offering_id'))->push($item->class_offering_id)->unique()->sort()->values();
        // All academic reads are shared; never take one exclusive offering before this union.
        $offerings = ClassOffering::whereIn('id', $ids)->orderBy('id')->sharedLock()->get()->keyBy('id');
        $subjects = Subject::whereIn('id', $offerings->pluck('subject_id'))->orderBy('id')->sharedLock()->get()->keyBy('id');
        $allAssignments = FacultyAssignment::whereIn('class_offering_id', $ids)->where('is_active', true)->orderBy('id')->sharedLock()->get();
        $meetings = ClassOfferingMeeting::whereIn('class_offering_id', $ids)->orderBy('class_offering_id')->orderBy('position')->orderBy('id')
            ->sharedLock()->get()->groupBy('class_offering_id');
        $offering = $offerings->get($item->class_offering_id);
        $subject = $offering ? $subjects->get($offering->subject_id) : null;
        $freshAssignments = $allAssignments->where('class_offering_id', $item->class_offering_id)->values();
        if (!$offering || (int)$offering->academic_term_id!==(int)$current->id || $offering->status!=='active' || !$subject?->is_active
            || $freshAssignments->count()!==1 || $freshAssignments->first()->id!==$assignment->id) $this->invalid();
        $policy = app(SchedulingPolicyService::class)->current(true);
        $windows = FacultyAvailability::where('staff_user_id', $faculty->id)->where('is_active', true)->orderBy('id')->sharedLock()->get()
            ->map(fn ($window) => SmartSchedulingService::preferenceWindow($window))->all();
        $appointments = AppointmentSchedule::whereIn('status', self::ACTIVE)
            ->where(fn ($query) => $query->where('student_id', $student->id)->orWhere('provider_user_id', $faculty->id))
            ->where('scheduled_start', '<', SchoolTime::utc($day->copy()->addDay()))->where('scheduled_end', '>', SchoolTime::utc($day))
            ->orderBy('id')->sharedLock()->get()->map(fn ($row) => ['start'=>$row->scheduled_start->timestamp, 'end'=>$row->scheduled_end->timestamp])->all();
        $classes = $offerings->filter(fn ($row) => $row->status==='active' && in_array($row->academic_term_id, $coveringTermIds)
            && ($studentOfferingIds->contains($row->id) || $facultyAssignments->contains('class_offering_id', $row->id)))
            ->map(fn ($row) => $meetings->get($row->id, collect())->map(fn ($meeting) => SmartSchedulingService::schedulingMeeting($meeting))->all())->values()->all();
        $binding = ['student_id'=>(int)$student->id, 'item_id'=>(int)$item->id,
            'load'=>['id'=>(int)$load->id, 'revision'=>(int)$load->enrollment_revision, 'verified_at'=>$load->verified_at->toISOString(), 'status'=>$load->enrollment_status],
            'term'=>['id'=>(int)$current->id, 'start'=>$current->start_date->toDateString(), 'end'=>$current->end_date->toDateString(), 'active'=>(bool)$current->is_active],
            'offering'=>$offering->only(['id','academic_term_id','subject_id','edp_code','schedule_revision','status']),
            'subject'=>$subject->only(['id','subject_code','subject_title','is_active']),
            'assignment'=>$assignment->only(['id','class_offering_id','faculty_user_id','assignment_type','is_active']), 'policy_revision'=>(int)$policy->revision];
        return new StudentSchedulingContext((int)$student->id, (int)$faculty->id, (int)$item->id, $date, $binding,
            ['revision'=>(int)$policy->revision, 'horizon'=>(int)$policy->appointment_suggestion_days, 'weekday_mask'=>(int)$policy->allowed_weekday_mask],
            $windows, $classes, $appointments);
    }

    /** Final caller has finished category/routing locks; this method performs no SQL or late user lock. */
    public function validateLocked(StudentSchedulingContext $context, string $selection, array $input, User $recipient, Collection $terms): array
    {
        if (DB::transactionLevel()<1) throw new \LogicException('A selected preference requires a transaction.');
        $claims = $this->decode($selection);
        $now = SchoolTime::now();
        try { $this->assertCurrentDay($context, $terms, $now); } catch (ValidationException) { $this->stale(); }
        if ($claims['issued']>$now->timestamp || $claims['expires']<=$now->timestamp
            || $claims['student_id']!==$context->studentId || $claims['item_id']!==$context->itemId || $claims['faculty_id']!==$context->facultyId
            || !$recipient->isFaculty() || (int)$recipient->id!==$context->facultyId
            || !hash_equals($claims['binding'], $this->digest($context->binding))) $this->stale();
        $window = collect($context->windows)->firstWhere('id', $claims['window_id']);
        if (!$window || !hash_equals($claims['window'], $this->digest($window))) $this->stale();
        $expected = ['preferred_date'=>substr($claims['start'],0,10), 'preferred_time'=>substr($claims['start'],11,5), 'preferred_mode'=>$claims['mode']];
        foreach ($expected as $key=>$value) if (($input[$key]??null)!==$value) $this->stale();
        $slots = app(SmartSchedulingService::class)->availablePreferenceSlots($context, $now, $claims['window_id']);
        if (!$slots->contains(fn ($slot) => $slot['start']===$claims['start'] && $slot['end']===$claims['end'] && $slot['mode']===$claims['mode'])) $this->stale();
        return $expected;
    }

    public function decode(string $selection): array
    {
        try {
            if ($selection==='' || strlen($selection)>8192) $this->stale();
            $data = json_decode($this->encrypter()->decryptString($selection), true, 16, JSON_THROW_ON_ERROR);
            $keys = ['purpose','instance','issued','expires','student_id','item_id','faculty_id','binding','window_id','window','start','end','mode'];
            if (!is_array($data) || count($data)!==count($keys) || array_diff($keys,array_keys($data))) $this->stale();
            foreach (['issued','expires','student_id','item_id','faculty_id','window_id'] as $key) if (!is_int($data[$key]) || $data[$key]<1) $this->stale();
            foreach (['purpose','instance','binding','window','start','end','mode'] as $key) if (!is_string($data[$key])) $this->stale();
            if ($data['purpose']!==self::PURPOSE || $data['instance']!==$this->instance() || $data['expires']-$data['issued']!==self::TTL
                || !preg_match('/\A[0-9a-f]{64}\z/', $data['binding']) || !preg_match('/\A[0-9a-f]{64}\z/', $data['window'])
                || !in_array($data['mode'], ['Face-to-face','Online'], true)) $this->stale();
            foreach (['start','end'] as $key) {
                if (!preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2})T(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $data[$key], $parts)) $this->stale();
                $this->date($parts[1]);
            }
            if (substr($data['start'],0,10)!==substr($data['end'],0,10) || $data['end']<=$data['start']) $this->stale();
            return $data;
        } catch (\Throwable $error) {
            if ($error instanceof ValidationException && array_key_exists('preferred_slot_selection', $error->errors())) throw $error;
            $this->stale();
        }
    }

    private function assertCurrentDay(StudentSchedulingContext $context, Collection $terms, Carbon $now): void
    {
        $term = $this->currentTerm($terms, $now->toDateString());
        if ((int)$term->id!==$context->binding['term']['id'] || $context->date<$now->toDateString()
            || $context->date>$now->copy()->startOfDay()->addDays($context->policy['horizon'])->toDateString()) $this->invalid('date');
    }

    private function currentTerm(Collection $terms, string $today): AcademicTerm
    {
        $current = $terms->filter(fn ($term) => $term->is_active && $term->start_date->toDateString()<=$today && $term->end_date->toDateString()>=$today);
        if ($current->count()!==1) $this->invalid();
        return $current->first();
    }

    private function date(string $date): Carbon
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts) || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) $this->invalid('date');
        return SchoolTime::at($date);
    }

    private function encrypter(): Encrypter
    {
        $key = (string)config('app.key');
        if (str_starts_with($key,'base64:')) $key = base64_decode(substr($key,7),true);
        if (!is_string($key) || !Encrypter::supported($key,(string)config('app.cipher'))) abort(503,'Scheduling is unavailable. Try again later.');
        return new Encrypter($key,(string)config('app.cipher'));
    }

    private function instance(): string { return hash('sha256',(string)config('app.name').'|'.(string)config('session.cookie')); }
    private function digest(array $data): string { return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR)); }
    private function invalid(string $field='study_load_item_id'): never { throw ValidationException::withMessages([$field=>'Choose a current enrolled subject and an available scheduling date.']); }
    public function stale(): never { throw ValidationException::withMessages(['preferred_slot_selection'=>'That preferred time has changed. Choose another time or enter a preference.']); }

    /** Map only structured driver contention codes, never words echoed from private SQL bindings. */
    public function rethrowContention(QueryException $error, string $field='preferred_slot_selection'): never
    {
        $info=$error->errorInfo ?? [];
        $state=$info[0]??null;$code=$info[1]??null;
        $driver=DB::connection($error->getConnectionName())->getDriverName();
        $native=is_int($code) || (is_string($code) && ctype_digit($code)) ? (int)$code : null;
        $contention=$state==='40001'
            || ($driver==='mysql' && $state==='HY000' && in_array($native,[1205,1213],true))
            || ($driver==='sqlite' && $state==='HY000' && $native!==null && in_array($native & 255,[5,6],true));
        if ($contention) throw ValidationException::withMessages([$field=>'Available times are being updated. Try again.']);
        throw $error;
    }
}
