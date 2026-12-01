<?php

namespace App\Services;

use App\Models\AppointmentSchedule;
use App\Models\ClassOffering;
use App\Models\ClassOfferingMeeting;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\FacultyAssignment;
use App\Models\FacultyAvailability;
use App\Models\StudyLoadItem;
use App\Models\SchedulingPolicy;
use App\Models\User;
use App\Support\CaseAccess;
use App\Support\SchoolTime;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class SmartSchedulingService
{
    private const ACTIVE = ['pending_student_confirmation', 'confirmed', 'reschedule_requested', 'rescheduled'];

    public function __construct(private readonly CaseLifecycleService $lifecycle) {}

    public function previewFacultySlots(int $facultyId, int $limit = 40): Collection
    {
        $policies = app(SchedulingPolicyService::class);
        $policy = $policies->current();
        $offeringIds=FacultyAssignment::where('faculty_user_id',$facultyId)->where('is_active',true)->pluck('class_offering_id');
        $slots=collect();
        foreach(FacultyAvailability::where('staff_user_id',$facultyId)->where('is_active',true)->get() as $window){
            for($offset=0;$offset<=$policy->availability_preview_days;$offset++){
                $date=SchoolTime::today()->addDays($offset);
                if (!$policies->allowsDay($policy, $date->format('l'))) continue;
                if($window->availability_type==='recurring' && $date->format('l')!==$window->day_of_week)continue;
                if($window->availability_type==='specific_date' && (!$window->available_date || $window->available_date->toDateString() !== $date->toDateString()))continue;
                if($window->effective_from && $date->toDateString() < $window->effective_from->toDateString())continue;
                if($window->effective_until && $date->toDateString() > $window->effective_until->toDateString())continue;
                $cursor=SchoolTime::at($date->toDateString(), $window->start_time); $endWindow=SchoolTime::at($date->toDateString(), $window->end_time);
                while($cursor->copy()->addMinutes($window->slot_duration_minutes)->lte($endWindow)){
                    $end=$cursor->copy()->addMinutes($window->slot_duration_minutes);
                    if($cursor->isFuture() && !$this->classConflict($offeringIds,$cursor,$end)){
                        $booked=AppointmentSchedule::where('provider_user_id',$facultyId)->whereIn('status',self::ACTIVE)->where('scheduled_start','<',SchoolTime::utc($end))->where('scheduled_end','>',SchoolTime::utc($cursor))->exists();
                        $slots->push((object)['slot_date'=>$cursor->copy()->startOfDay(),'start_time'=>$cursor->format('H:i:s'),'end_time'=>$end->format('H:i:s'),'consultation_mode'=>$window->mode,'location_or_link'=>$window->location_or_link,'slot_status'=>$booked?'booked':'available']);
                    }
                    $cursor=$end;
                }
            }
        }
        return $slots->sortBy(fn($slot)=>$slot->slot_date->format('Ymd').$slot->start_time)->take($limit)->values();
    }

    public function recommendSlots(ConsultationRequest $request, int $limit = 8): Collection
    {
        return $this->candidates($request, $limit, false);
    }

    public function recommendFollowUpSlots(ConsultationRequest $request, int $limit = 8, ?string $followUpDate = null): Collection
    {
        return $this->candidates($request, $limit, true, false, $followUpDate);
    }

    public static function preferenceWindow(FacultyAvailability $window): array
    {
        $duration=$window->getRawOriginal('slot_duration_minutes');
        $valid=(is_int($duration) || (is_string($duration) && preg_match('/\A(?:0|[1-9][0-9]*)\z/',$duration)))
            && filter_var($duration,FILTER_VALIDATE_INT,['options'=>['min_range'=>15,'max_range'=>120]])!==false;
        $dates=[];
        foreach (['available_date','effective_from','effective_until'] as $field) {
            $raw=$window->getRawOriginal($field);
            if ($raw===null) { $dates[$field]=null; continue; }
            if (!is_string($raw) || !preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})(?: 00:00:00)?\z/',$raw,$parts)
                || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) { $valid=false;$dates[$field]=null;continue; }
            $dates[$field]=$parts[1].'-'.$parts[2].'-'.$parts[3];
        }
        return ['id'=>(int)$window->id,'staff_user_id'=>(int)$window->staff_user_id,'is_active'=>(bool)$window->is_active,'valid'=>(bool)$valid,
            'availability_type'=>$window->availability_type,'day_of_week'=>$window->day_of_week,
            'available_date'=>$dates['available_date'],'effective_from'=>$dates['effective_from'],
            'effective_until'=>$dates['effective_until'],'start_time'=>$window->start_time,'end_time'=>$window->end_time,
            'slot_duration_minutes'=>$valid?(int)$duration:0,'mode'=>$window->mode,'location_or_link'=>$window->location_or_link];
    }

    /** All input is already current and locked; enumeration performs no database reads. */
    public function availablePreferenceSlots(StudentSchedulingContext $context, Carbon $now, ?int $windowId = null): Collection
    {
        $date = SchoolTime::at($context->date);
        $slots = collect();
        foreach ($context->windows as $window) {
            if ($windowId!==null && $window['id']!==$windowId) continue;
            foreach ($this->windowIntervals($window,$date,$context->policy['weekday_mask'],true) as [$start,$end]) {
                if (!$start->gt($now)) continue;
                $busy = false;
                foreach ($context->appointments as $appointment) {
                    if ($appointment['start']<$end->timestamp && $appointment['end']>$start->timestamp) { $busy=true; break; }
                }
                if ($busy) continue;
                foreach ($context->classes as $meetings) if ($this->meetingConflict($meetings,$start,$end)) { $busy=true; break; }
                if (!$busy) $slots->push(['availability_id'=>$window['id'],'start'=>$start->format('Y-m-d\TH:i'),
                    'end'=>$end->format('Y-m-d\TH:i'),'mode'=>$window['mode']]);
            }
        }
        return $slots->sort(fn ($a,$b) => strcmp($a['start'],$b['start']) ?: strcmp($a['end'],$b['end'])
            ?: strcmp($a['mode'],$b['mode']) ?: ($a['availability_id']<=>$b['availability_id']))->values();
    }

    /** Shared calendar/window interpretation; new minute-precision selections do not round legacy seconds. */
    private function windowIntervals(array $window, Carbon $date, int $weekdayMask, bool $minuteOnly = false): iterable
    {
        $weekday = array_search($date->format('l'),SchedulingPolicyService::DAYS,true);
        if ($weekday===false || ($weekdayMask & (1<<$weekday))===0 || !$window['is_active'] || !$window['valid']
            || !in_array($window['mode'],['Face-to-face','Online'],true)
            || !in_array($window['availability_type'],['recurring','specific_date'],true)
            || $window['slot_duration_minutes']<15 || $window['slot_duration_minutes']>120
            || !$this->validClassClock($window['start_time']) || !$this->validClassClock($window['end_time'])) return;
        if ($minuteOnly && ((strlen($window['start_time'])===8 && substr($window['start_time'],-2)!=='00')
            || (strlen($window['end_time'])===8 && substr($window['end_time'],-2)!=='00'))) return;
        if ($window['availability_type']==='specific_date' && $window['available_date']!==$date->toDateString()) return;
        if ($window['availability_type']==='recurring' && $window['day_of_week']!==$date->format('l')) return;
        if ($window['effective_from'] && $date->toDateString()<$window['effective_from']) return;
        if ($window['effective_until'] && $date->toDateString()>$window['effective_until']) return;
        $cursor=SchoolTime::at($date->toDateString(),$window['start_time']);
        $endWindow=SchoolTime::at($date->toDateString(),$window['end_time']);
        while ($cursor->copy()->addMinutes($window['slot_duration_minutes'])->lte($endWindow)) {
            $end=$cursor->copy()->addMinutes($window['slot_duration_minutes']);
            yield [$cursor->copy(),$end];
            $cursor=$end;
        }
    }

    private function candidates(ConsultationRequest $request, int $limit, bool $followUp, bool $forWrite = false,
        ?string $followUpDate = null, ?int $followUpAvailabilityId = null): Collection
    {
        if (! $request->assigned_faculty_id) return collect();

        $policies = app(SchedulingPolicyService::class);
        $policy = $policies->current($forWrite);
        $selectedDay = $followUp && $followUpDate !== null ? $this->followUpDate($followUpDate, $policy) : null;
        $candidates = collect();
        $head = $request->appointmentSchedule;
        $reschedule = !$followUp && $head?->status === 'reschedule_requested' ? $head : null;
        $preferredDate = $followUp ? null : ($reschedule ? $reschedule->requested_date : $request->preferred_date);
        $preferredTime = $followUp ? null : ($reschedule ? $reschedule->requested_time : $request->preferred_time);
        $windows = FacultyAvailability::where('staff_user_id', $request->assigned_faculty_id)->where('is_active', true)
            ->when($followUp && $followUpAvailabilityId !== null, fn ($query) => $query->whereKey($followUpAvailabilityId))
            ->when($forWrite, fn ($query) => $query->sharedLock())->get();

        foreach ($windows as $window) {
            for ($offset = 0; $offset <= ($selectedDay ? 0 : $policy->appointment_suggestion_days); $offset++) {
                $date = $selectedDay?->copy() ?? SchoolTime::today()->addDays($offset);
                foreach ($this->windowIntervals(self::preferenceWindow($window),$date,(int)$policy->allowed_weekday_mask) as [$cursor,$end]) {
                    if ($cursor->isFuture() && ! $this->hasConflict($request, $cursor, $end, $reschedule, $forWrite)) {
                        $score = 100;
                        $reasons = ['No class or appointment conflict'];
                        if ($preferredDate) {
                            $difference = (int) abs(SchoolTime::at($preferredDate->toDateString())->diffInDays($date, false));
                            $score -= min($difference * 4, 36);
                            if ($difference === 0) { $score += 20; $reasons[] = 'preferred date'; }
                        }
                        if ($preferredTime && substr((string) $preferredTime, 0, 5) === $cursor->format('H:i')) { $score += 12; $reasons[] = 'preferred time'; }
                        if (!$followUp && ($request->preferred_mode === 'Either' || strcasecmp($request->preferred_mode, $window->mode) === 0)) { $score += 8; $reasons[] = 'preferred mode'; }
                        $candidates->push((object) [
                            'key' => 'ph1|'.$window->id.'|'.$cursor->format('YmdHi'), 'availability_id' => $window->id,
                            'start' => $cursor->copy(), 'end' => $end, 'mode' => $window->mode,
                            'location_or_link' => $window->location_or_link, 'score' => $score,
                            'reason' => implode(' · ', $reasons),
                        ]);
                    }
                }
            }
        }

        if ($followUp) {
            return $candidates->sort(fn ($first, $second) =>
                ($first->start->getTimestamp() <=> $second->start->getTimestamp())
                ?: ($first->end->getTimestamp() <=> $second->end->getTimestamp())
                ?: ($first->availability_id <=> $second->availability_id))->take($limit)->values();
        }

        return $candidates->sortByDesc('score')->take($limit)->values();
    }

    private function followUpDate(string $date, SchedulingPolicy $policy): Carbon
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw ValidationException::withMessages(['follow_up_date' => 'Choose a valid follow-up date.']);
        }
        $day = SchoolTime::at($date);
        $today = SchoolTime::today();
        if ($day->lt($today) || $day->gt($today->copy()->addDays($policy->appointment_suggestion_days))) {
            throw ValidationException::withMessages(['follow_up_date' => 'Choose a date within the available scheduling period.']);
        }
        return $day;
    }

    /** A key identifies a saved availability window and an exact local start. */
    private function followUpKey(string $key): array
    {
        $valid = preg_match('/\Aph1\|([1-9][0-9]*)\|([0-9]{4})([0-9]{2})([0-9]{2})([0-9]{2})([0-9]{2})\z/', $key, $parts);
        $availabilityId = $valid ? filter_var($parts[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if (!$valid || $availabilityId === false || !checkdate((int) $parts[3], (int) $parts[4], (int) $parts[2])
            || (int) $parts[5] > 23 || (int) $parts[6] > 59) {
            abort(422, 'That schedule is no longer available. Choose another recommendation.');
        }
        return ['availability_id' => $availabilityId, 'date' => $parts[2].'-'.$parts[3].'-'.$parts[4]];
    }

    public function propose(ConsultationRequest $request, string $candidateKey, User $faculty, ?string $note, int $expectedRevision, int $expectedHeadId): AppointmentSchedule
    {
        $case = $request->consultationCase;
        abort_unless($case, 422, 'This request needs a case record before scheduling.');
        return $this->lifecycle->withLockedCase($case, function ($locked, $case, $appointment) use ($candidateKey, $faculty, $note, $expectedRevision, $expectedHeadId) {
            $faculty = User::whereKey($faculty->id)->where('account_status', 'active')->lockForUpdate()->firstOrFail();
            abort_unless($faculty->isFaculty() && $locked->assigned_faculty_id === $faculty->id && CaseAccess::canManage($case, $faculty), 403);
            $this->lifecycle->assertAppointmentHead($appointment, $expectedHeadId, $expectedRevision);
            $this->lifecycle->assertOpen($case);
            app(ClarificationService::class)->assertNoPending($locked);
            abort_unless($locked->reviewed_at, 422, 'Review the automated suggestion before proposing a schedule.');
            app(HitlReviewService::class)->assertComplete($locked);
            abort_unless(in_array($locked->request_status, ['faculty_review', 'reschedule_requested'], true), 422, 'This request is not awaiting a schedule proposal.');
            abort_if($appointment && $appointment->status !== 'reschedule_requested', 422, 'The existing appointment cannot be replaced.');
            $candidate = $this->candidates($locked, 250, false, true)->firstWhere('key', $candidateKey);
            abort_unless($candidate, 422, 'That schedule is no longer available. Choose another recommendation.');
            $before = $this->lifecycle->snapshot($locked, $case, $appointment);
            $previousSchedule = $appointment ? $appointment->local_scheduled_start->format('Y-m-d H:i').'–'.$appointment->local_scheduled_end->format('H:i') : null;
            $values = [
                'revision' => ($appointment?->revision ?? 0) + 1,
                'availability_slot_id' => $candidate->availability_id,
                'student_id' => $locked->student_id, 'provider_user_id' => $faculty->id,
                'scheduled_start' => SchoolTime::utc($candidate->start), 'scheduled_end' => SchoolTime::utc($candidate->end),
                'mode' => $candidate->mode, 'location_or_link' => $candidate->location_or_link,
                'status' => 'pending_student_confirmation', 'proposed_by' => $faculty->id,
                'faculty_note' => $note, 'reschedule_decision_note' => $previousSchedule ? $note : null,
                'student_confirmed_at' => null, 'requested_date' => null, 'requested_time' => null,
                'reschedule_reason' => null, 'cancelled_at' => null, 'cancellation_reason' => null, 'completed_at' => null,
            ];
            if ($appointment) {
                $appointment->fill($values)->save();
            } else {
                $appointment = AppointmentSchedule::create($values + ['consultation_case_id' => $case->id, 'meeting_number' => 1]);
            }
            $requestChanges = ['request_status' => 'schedule_proposed'];
            if ($appointment->meeting_number === 1) $requestChanges['faculty_note'] = $note;
            $locked->update($requestChanges);
            $case->update(['case_status' => 'scheduled', 'current_appointment_id' => $appointment->id]);
            $this->lifecycle->record($locked, $case, $appointment, $faculty,
                $previousSchedule ? 'appointment_replaced' : 'appointment_proposed',
                $previousSchedule ? 'Appointment schedule replaced' : 'Appointment proposed', $before, $note, 'student_visible',
                ['schedule_timezone' => SchoolTime::ZONE, 'previous_schedule' => $previousSchedule, 'new_schedule' => $candidate->start->format('Y-m-d H:i').'–'.$candidate->end->format('H:i')]);
            return $appointment;
        });
    }

    public function proposeFollowUp(ConsultationCase $case, string $candidateKey, User $faculty, string $reason, int $expectedRevision, int $expectedHeadId): AppointmentSchedule
    {
        $reason = trim($reason);
        \Illuminate\Support\Facades\Validator::make(['follow_up_reason' => $reason], [
            'follow_up_reason' => ['required', 'string', 'min:5', 'max:2000'],
        ])->validate();
        return $this->lifecycle->withLockedCase($case, function ($request, $case, $head, $participants) use ($candidateKey, $faculty, $reason, $expectedRevision, $expectedHeadId) {
            $faculty = $participants->get($faculty->id);
            abort_unless($faculty && !$faculty->trashed() && $faculty->account_status === 'active'
                && $faculty->isFaculty() && $case->assigned_role === User::ROLE_FACULTY
                && $case->assigned_user_id === $faculty->id && $request->assigned_faculty_id === $faculty->id
                && CaseAccess::canManage($case, $faculty), 403);
            $this->lifecycle->assertAppointmentHead($head, $expectedHeadId, $expectedRevision);
            $this->lifecycle->assertOpen($case);
            app(HitlReviewService::class)->assertComplete($request);
            app(ClarificationService::class)->assertNoPending($request);
            abort_unless($request->reviewed_at && $head && in_array($head->status, ['completed', 'no_show', 'cancelled'], true)
                && $head->provider_user_id === $faculty->id, 422, 'Finish the current meeting before proposing a follow-up.');
            abort_if($case->appointments->contains(fn ($meeting) => in_array($meeting->status, self::ACTIVE, true)), 422,
                'Finish the active meeting before proposing a follow-up.');
            $selected = $this->followUpKey($candidateKey);
            try {
                $candidate = $this->candidates($request, 250, true, true, $selected['date'], $selected['availability_id'])->firstWhere('key', $candidateKey);
            } catch (ValidationException $error) {
                // A previously displayed key can expire when the day or policy changes.
                abort(422, 'That schedule is no longer available. Choose another recommendation.');
            }
            abort_unless($candidate, 422, 'That schedule is no longer available. Choose another recommendation.');
            $before = $this->lifecycle->snapshot($request, $case, $head);
            $appointment = AppointmentSchedule::create([
                'consultation_case_id' => $case->id, 'meeting_number' => $case->appointments->max('meeting_number') + 1, 'revision' => 1,
                'availability_slot_id' => $candidate->availability_id, 'student_id' => $case->student_id, 'provider_user_id' => $faculty->id,
                'scheduled_start' => SchoolTime::utc($candidate->start), 'scheduled_end' => SchoolTime::utc($candidate->end),
                'mode' => $candidate->mode, 'location_or_link' => $candidate->location_or_link,
                'status' => 'pending_student_confirmation', 'proposed_by' => $faculty->id, 'faculty_note' => $reason,
            ]);
            $request->update(['request_status' => 'schedule_proposed']);
            $case->update(['case_status' => 'scheduled', 'current_appointment_id' => $appointment->id]);
            $this->lifecycle->record($request, $case, $appointment, $faculty, 'appointment_proposed', 'Follow-up appointment proposed',
                $before, $reason, 'student_visible', ['meeting_number' => $appointment->meeting_number, 'previous_appointment_id' => $head->id,
                    'schedule_timezone' => SchoolTime::ZONE, 'new_schedule' => $candidate->start->format('Y-m-d H:i').'–'.$candidate->end->format('H:i')]);
            return $appointment;
        });
    }

    public function confirm(AppointmentSchedule $appointment, User $student, int $expectedRevision): void
    {
        $this->lifecycle->confirm($appointment, $student, $expectedRevision);
    }

    public function requestReschedule(AppointmentSchedule $appointment, User $student, array $data, int $expectedRevision): void
    {
        $this->lifecycle->requestReschedule($appointment, $student, $data, $expectedRevision);
    }

    public function rejectReschedule(AppointmentSchedule $appointment, User $faculty, string $reason, int $expectedRevision): void
    {
        $this->lifecycle->rejectReschedule($appointment, $faculty, $reason, $expectedRevision);
    }

    private function hasConflict(ConsultationRequest $request, Carbon $start, Carbon $end, ?AppointmentSchedule $currentAppointment = null, bool $forWrite = false): bool
    {
        if ($currentAppointment && $currentAppointment->status === 'reschedule_requested' && $currentAppointment->scheduled_start->equalTo($start)) return true;
        $appointmentConflict = AppointmentSchedule::whereIn('status', self::ACTIVE)
            ->where(fn ($q) => $q->where('student_id', $request->student_id)->orWhere('provider_user_id', $request->assigned_faculty_id))
            ->where('scheduled_start', '<', SchoolTime::utc($end))->where('scheduled_end', '>', SchoolTime::utc($start))
            ->when($currentAppointment, fn ($q, $appointment) => $q->where('id', '!=', $appointment->id))
            // Current reads are essential after a participant-lock wait under MySQL REPEATABLE READ.
            ->when($forWrite, fn ($query) => $query->sharedLock())->exists();
        if ($appointmentConflict) return true;

        $studentOfferingIds = StudyLoadItem::where('enrollment_status', 'enrolled')->whereHas('studyLoad', fn ($q) => $q
            ->where('student_user_id', $request->student_id)->where('enrollment_status', 'officially_enrolled')->whereNotNull('verified_at')
            ->when($forWrite, fn ($query) => $query->sharedLock())
            ->whereHas('term', fn ($term) => $term->where('is_active', true)->whereDate('start_date', '<=', $start->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())->when($forWrite, fn ($query) => $query->sharedLock())))
            ->when($forWrite, fn ($query) => $query->sharedLock())
            ->pluck('class_offering_id');
        if ($this->classConflict($studentOfferingIds, $start, $end, $forWrite)) return true;
        $facultyOfferingIds = FacultyAssignment::where('faculty_user_id', $request->assigned_faculty_id)->where('is_active', true)
            ->when($forWrite, fn ($query) => $query->sharedLock())->pluck('class_offering_id');
        return $this->classConflict($facultyOfferingIds, $start, $end, $forWrite);
    }

    private function classConflict($offeringIds, Carbon $start, Carbon $end, bool $forWrite = false): bool
    {
        $offerings = ClassOffering::whereIn('id', $offeringIds)->where('status', 'active')
            ->whereHas('term', fn ($term) => $term->where('is_active', true)->whereDate('start_date', '<=', $start->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())->when($forWrite, fn ($query) => $query->sharedLock()))
            ->with(['meetings' => fn ($query) => $query->when($forWrite, fn ($meeting) => $meeting->sharedLock())])
            ->when($forWrite, fn ($query) => $query->sharedLock())->get();
        foreach ($offerings as $offering) {
            if ($this->meetingConflict($offering->meetings->map(fn ($meeting) => self::schedulingMeeting($meeting))->all(),$start,$end)) return true;
        }
        return false;
    }

    private function meetingConflict(array $meetings, Carbon $start, Carbon $end): bool
    {
            // An incomplete or malformed verified schedule cannot mean that the participant is free.
            if ($meetings===[] || count($meetings)>AcademicOfferingService::MAX_MEETINGS
                || array_column($meetings,'position')!==range(1,count($meetings))) return true;
            foreach ($meetings as $meeting) {
                if ($meeting['position'] < 1 || !in_array($meeting['day_of_week'], AcademicOfferingService::DAYS, true)
                    || !$this->validClassClock($meeting['start_time']) || !$this->validClassClock($meeting['end_time'])) return true;
                $blockStart = strlen($meeting['start_time']) === 5 ? $meeting['start_time'].':00' : $meeting['start_time'];
                $blockEnd = strlen($meeting['end_time']) === 5 ? $meeting['end_time'].':00' : $meeting['end_time'];
                if ($blockEnd <= $blockStart) return true;
                if ($meeting['day_of_week'] === $start->format('l') && $blockStart < $end->format('H:i:s') && $blockEnd > $start->format('H:i:s')) return true;
            }
        return false;
    }

    public static function schedulingMeeting(ClassOfferingMeeting $meeting): array
    {
        $raw=$meeting->getRawOriginal('position');
        $position=(is_int($raw) || (is_string($raw) && preg_match('/\A[1-9][0-9]*\z/',$raw)))
            ? filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>AcademicOfferingService::MAX_MEETINGS]]) : false;
        return ['position'=>$position===false?0:$position,'day_of_week'=>$meeting->day_of_week,
            'start_time'=>$meeting->start_time,'end_time'=>$meeting->end_time];
    }

    private function validClassClock(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D', $value) === 1;
    }
}
