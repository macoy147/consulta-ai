<?php

namespace App\Services;

use App\Models\AppointmentSchedule;
use App\Models\ClassOffering;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\FacultyAssignment;
use App\Models\FacultyAvailability;
use App\Models\StudyLoadItem;
use App\Models\User;
use App\Support\CaseAccess;
use App\Support\SchoolTime;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SmartSchedulingService
{
    private const ACTIVE = ['pending_student_confirmation', 'confirmed', 'reschedule_requested', 'rescheduled'];

    public function __construct(private readonly CaseLifecycleService $lifecycle) {}

    public function previewFacultySlots(int $facultyId, int $limit = 40): Collection
    {
        $offeringIds=FacultyAssignment::where('faculty_user_id',$facultyId)->where('is_active',true)->pluck('class_offering_id');
        $slots=collect();
        foreach(FacultyAvailability::where('staff_user_id',$facultyId)->where('is_active',true)->get() as $window){
            for($offset=0;$offset<=21;$offset++){
                $date=SchoolTime::today()->addDays($offset);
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
        if (! $request->assigned_faculty_id) return collect();

        $candidates = collect();
        $reschedule = $request->appointmentSchedule;
        $preferredDate = $reschedule?->status === 'reschedule_requested' ? $reschedule->requested_date : $request->preferred_date;
        $preferredTime = $reschedule?->status === 'reschedule_requested' ? $reschedule->requested_time : $request->preferred_time;
        $windows = FacultyAvailability::where('staff_user_id', $request->assigned_faculty_id)->where('is_active', true)->get();

        foreach ($windows as $window) {
            for ($offset = 0; $offset <= 28; $offset++) {
                $date = SchoolTime::today()->addDays($offset);
                if ($window->availability_type === 'specific_date' && (! $window->available_date || $window->available_date->toDateString() !== $date->toDateString())) continue;
                if ($window->availability_type === 'recurring' && $date->format('l') !== $window->day_of_week) continue;
                if ($window->effective_from && $date->toDateString() < $window->effective_from->toDateString()) continue;
                if ($window->effective_until && $date->toDateString() > $window->effective_until->toDateString()) continue;

                $cursor = SchoolTime::at($date->toDateString(), $window->start_time);
                $windowEnd = SchoolTime::at($date->toDateString(), $window->end_time);
                while ($cursor->copy()->addMinutes($window->slot_duration_minutes)->lte($windowEnd)) {
                    $end = $cursor->copy()->addMinutes($window->slot_duration_minutes);
                    if ($cursor->isFuture() && ! $this->hasConflict($request, $cursor, $end)) {
                        $score = 100;
                        $reasons = ['No class or appointment conflict'];
                        if ($preferredDate) {
                            $difference = (int) abs(SchoolTime::at($preferredDate->toDateString())->diffInDays($date, false));
                            $score -= min($difference * 4, 36);
                            if ($difference === 0) { $score += 20; $reasons[] = 'preferred date'; }
                        }
                        if ($preferredTime && substr((string) $preferredTime, 0, 5) === $cursor->format('H:i')) { $score += 12; $reasons[] = 'preferred time'; }
                        if ($request->preferred_mode === 'Either' || strcasecmp($request->preferred_mode, $window->mode) === 0) { $score += 8; $reasons[] = 'preferred mode'; }
                        $candidates->push((object) [
                            'key' => 'ph1|'.$window->id.'|'.$cursor->format('YmdHi'), 'availability_id' => $window->id,
                            'start' => $cursor->copy(), 'end' => $end, 'mode' => $window->mode,
                            'location_or_link' => $window->location_or_link, 'score' => $score,
                            'reason' => implode(' · ', $reasons),
                        ]);
                    }
                    $cursor = $end;
                }
            }
        }

        return $candidates->sortByDesc('score')->take($limit)->values();
    }

    public function propose(ConsultationRequest $request, string $candidateKey, User $faculty, ?string $note, int $expectedRevision): AppointmentSchedule
    {
        $case = $request->consultationCase;
        abort_unless($case, 422, 'This request needs a case record before scheduling.');
        return $this->lifecycle->withLockedCase($case, function ($locked, $case, $appointment) use ($candidateKey, $faculty, $note, $expectedRevision) {
            abort_unless($faculty->isFaculty() && $locked->assigned_faculty_id === $faculty->id && CaseAccess::canManage($case, $faculty), 403);
            $this->lifecycle->assertAppointmentRevision($appointment, $expectedRevision);
            $this->lifecycle->assertOpen($case);
            abort_unless($locked->reviewed_at, 422, 'Review the automated suggestion before proposing a schedule.');
            abort_unless(in_array($locked->request_status, ['faculty_review', 'reschedule_requested'], true), 422, 'This request is not awaiting a schedule proposal.');
            abort_if($appointment && $appointment->status !== 'reschedule_requested', 422, 'The existing appointment cannot be replaced.');
            $candidate = $this->recommendSlots($locked, 250)->firstWhere('key', $candidateKey);
            abort_unless($candidate, 422, 'That schedule is no longer available. Choose another recommendation.');
            $before = $this->lifecycle->snapshot($locked, $case, $appointment);
            $previousSchedule = $appointment ? $appointment->local_scheduled_start->format('Y-m-d H:i').'–'.$appointment->local_scheduled_end->format('H:i') : null;
            $appointment = AppointmentSchedule::updateOrCreate(['consultation_case_id' => $case->id], [
                'revision' => ($appointment?->revision ?? 0) + 1,
                'availability_slot_id' => $candidate->availability_id,
                'student_id' => $locked->student_id, 'provider_user_id' => $faculty->id,
                'scheduled_start' => SchoolTime::utc($candidate->start), 'scheduled_end' => SchoolTime::utc($candidate->end),
                'mode' => $candidate->mode, 'location_or_link' => $candidate->location_or_link,
                'status' => 'pending_student_confirmation', 'proposed_by' => $faculty->id,
                'faculty_note' => $note, 'reschedule_decision_note' => $previousSchedule ? $note : null,
                'student_confirmed_at' => null, 'requested_date' => null, 'requested_time' => null,
                'reschedule_reason' => null, 'cancelled_at' => null, 'cancellation_reason' => null, 'completed_at' => null,
            ]);
            $locked->update(['request_status' => 'schedule_proposed', 'faculty_note' => $note]);
            $case->update(['case_status' => 'scheduled']);
            $this->lifecycle->record($locked, $case, $appointment, $faculty,
                $previousSchedule ? 'appointment_replaced' : 'appointment_proposed',
                $previousSchedule ? 'Appointment schedule replaced' : 'Appointment proposed', $before, $note, 'student_visible',
                ['schedule_timezone' => SchoolTime::ZONE, 'previous_schedule' => $previousSchedule, 'new_schedule' => $candidate->start->format('Y-m-d H:i').'–'.$candidate->end->format('H:i')]);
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

    private function hasConflict(ConsultationRequest $request, Carbon $start, Carbon $end): bool
    {
        $currentAppointment = $request->consultationCase?->appointment;
        if ($currentAppointment && $currentAppointment->status === 'reschedule_requested' && $currentAppointment->scheduled_start->equalTo($start)) return true;
        $appointmentConflict = AppointmentSchedule::whereIn('status', self::ACTIVE)
            ->where(fn ($q) => $q->where('student_id', $request->student_id)->orWhere('provider_user_id', $request->assigned_faculty_id))
            ->where('scheduled_start', '<', SchoolTime::utc($end))->where('scheduled_end', '>', SchoolTime::utc($start))
            ->when($currentAppointment, fn ($q, $appointment) => $q->where('id', '!=', $appointment->id))->exists();
        if ($appointmentConflict) return true;

        $studentOfferingIds = StudyLoadItem::where('enrollment_status', 'enrolled')->whereHas('studyLoad', fn ($q) => $q
            ->where('student_user_id', $request->student_id)->where('enrollment_status', 'officially_enrolled')->whereNotNull('verified_at')
            ->whereHas('term', fn ($term) => $term->where('is_active', true)->whereDate('start_date', '<=', $start->toDateString())->whereDate('end_date', '>=', $start->toDateString())))
            ->pluck('class_offering_id');
        if ($this->classConflict($studentOfferingIds, $start, $end)) return true;
        $facultyOfferingIds = FacultyAssignment::where('faculty_user_id', $request->assigned_faculty_id)->where('is_active', true)->pluck('class_offering_id');
        return $this->classConflict($facultyOfferingIds, $start, $end);
    }

    private function classConflict($offeringIds, Carbon $start, Carbon $end): bool
    {
        return ClassOffering::whereIn('id', $offeringIds)->where('status', 'active')
            ->whereHas('term', fn ($term) => $term->where('is_active', true)->whereDate('start_date', '<=', $start->toDateString())->whereDate('end_date', '>=', $start->toDateString()))
            ->where('day_of_week', $start->format('l'))
            ->where('start_time', '<', $end->format('H:i:s'))->where('end_time', '>', $start->format('H:i:s'))->exists();
    }
}
