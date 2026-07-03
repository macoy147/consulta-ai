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
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SmartSchedulingService
{
    private const ACTIVE = ['pending_student_confirmation', 'confirmed', 'reschedule_requested', 'rescheduled'];

    public function previewFacultySlots(int $facultyId, int $limit = 40): Collection
    {
        $offeringIds=FacultyAssignment::where('faculty_user_id',$facultyId)->where('is_active',true)->pluck('class_offering_id');
        $slots=collect();
        foreach(FacultyAvailability::where('staff_user_id',$facultyId)->where('is_active',true)->get() as $window){
            for($offset=0;$offset<=21;$offset++){
                $date=today()->addDays($offset);
                if($window->availability_type==='recurring' && $date->format('l')!==$window->day_of_week)continue;
                if($window->availability_type==='specific_date' && (!$window->available_date || !$window->available_date->isSameDay($date)))continue;
                $cursor=Carbon::parse($date->toDateString().' '.$window->start_time); $endWindow=Carbon::parse($date->toDateString().' '.$window->end_time);
                while($cursor->copy()->addMinutes($window->slot_duration_minutes)->lte($endWindow)){
                    $end=$cursor->copy()->addMinutes($window->slot_duration_minutes);
                    if($cursor->isFuture() && !$this->classConflict($offeringIds,$cursor,$end)){
                        $booked=AppointmentSchedule::where('provider_user_id',$facultyId)->whereIn('status',self::ACTIVE)->where('scheduled_start','<',$end)->where('scheduled_end','>',$cursor)->exists();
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
        $windows = FacultyAvailability::where('staff_user_id', $request->assigned_faculty_id)->where('is_active', true)->get();

        foreach ($windows as $window) {
            for ($offset = 0; $offset <= 28; $offset++) {
                $date = today()->addDays($offset);
                if ($window->availability_type === 'specific_date' && (! $window->available_date || ! $window->available_date->isSameDay($date))) continue;
                if ($window->availability_type === 'recurring' && $date->format('l') !== $window->day_of_week) continue;
                if ($window->effective_from && $date->lt($window->effective_from)) continue;
                if ($window->effective_until && $date->gt($window->effective_until)) continue;

                $cursor = Carbon::parse($date->toDateString().' '.$window->start_time);
                $windowEnd = Carbon::parse($date->toDateString().' '.$window->end_time);
                while ($cursor->copy()->addMinutes($window->slot_duration_minutes)->lte($windowEnd)) {
                    $end = $cursor->copy()->addMinutes($window->slot_duration_minutes);
                    if ($cursor->isFuture() && ! $this->hasConflict($request, $cursor, $end)) {
                        $score = 100;
                        $reasons = ['No class or appointment conflict'];
                        if ($request->preferred_date) {
                            $difference = abs($request->preferred_date->diffInDays($date, false));
                            $score -= min($difference * 4, 36);
                            if ($difference === 0) { $score += 20; $reasons[] = 'preferred date'; }
                        }
                        if ($request->preferred_time && substr((string) $request->preferred_time, 0, 5) === $cursor->format('H:i')) { $score += 12; $reasons[] = 'preferred time'; }
                        if ($request->preferred_mode === 'Either' || strcasecmp($request->preferred_mode, $window->mode) === 0) { $score += 8; $reasons[] = 'preferred mode'; }
                        $candidates->push((object) [
                            'key' => $window->id.'|'.$cursor->format('YmdHi'), 'availability_id' => $window->id,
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

    public function propose(ConsultationRequest $request, string $candidateKey, User $faculty, ?string $note = null): AppointmentSchedule
    {
        return DB::transaction(function () use ($request, $candidateKey, $faculty, $note) {
            $locked = ConsultationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->assigned_faculty_id === $faculty->id, 403);
            abort_unless($locked->reviewed_at, 422, 'Review the automated suggestion before proposing a schedule.');
            $candidate = $this->recommendSlots($locked, 250)->firstWhere('key', $candidateKey);
            abort_unless($candidate, 422, 'That schedule is no longer available. Choose another recommendation.');

            $case = ConsultationCase::firstOrCreate(['consultation_request_id' => $locked->id], [
                'case_number' => 'CASE-'.now()->format('ymd').'-'.str_pad((string) $locked->id, 4, '0', STR_PAD_LEFT),
                'student_id' => $locked->student_id, 'assigned_user_id' => $faculty->id,
                'assigned_role' => User::ROLE_FACULTY, 'case_status' => 'scheduled',
                'priority' => $locked->priority, 'opened_at' => now(),
            ]);

            $appointment = AppointmentSchedule::updateOrCreate(['consultation_case_id' => $case->id], [
                'availability_slot_id' => $candidate->availability_id,
                'student_id' => $locked->student_id, 'provider_user_id' => $faculty->id,
                'scheduled_start' => $candidate->start, 'scheduled_end' => $candidate->end,
                'mode' => $candidate->mode, 'location_or_link' => $candidate->location_or_link,
                'status' => 'pending_student_confirmation', 'proposed_by' => $faculty->id,
                'faculty_note' => $note, 'reschedule_decision_note' => $locked->appointmentSchedule?->status === 'reschedule_requested' ? $note : null,
                'student_confirmed_at' => null,
            ]);
            $locked->update(['request_status' => 'schedule_proposed', 'faculty_note' => $note]);
            $case->update(['case_status' => 'scheduled']);
            return $appointment;
        });
    }

    public function confirm(AppointmentSchedule $appointment, User $student): void
    {
        abort_unless($appointment->student_id === $student->id, 403);
        abort_unless($appointment->status === 'pending_student_confirmation', 422, 'This appointment is not awaiting confirmation.');
        DB::transaction(function () use ($appointment) {
            $appointment->update(['status' => 'confirmed', 'student_confirmed_at' => now()]);
            $appointment->consultationCase->update(['case_status' => 'appointment_confirmed']);
            $appointment->consultationCase->request->update(['request_status' => 'appointment_confirmed']);
        });
    }

    public function requestReschedule(AppointmentSchedule $appointment, User $student, array $data): void
    {
        abort_unless($appointment->student_id === $student->id, 403);
        abort_unless(in_array($appointment->status, ['pending_student_confirmation', 'confirmed'], true), 422, 'This appointment cannot be rescheduled.');
        $appointment->update(['status' => 'reschedule_requested', 'reschedule_reason' => $data['reason'], 'requested_date' => $data['requested_date'], 'requested_time' => $data['requested_time'] ?? null, 'student_confirmed_at' => null]);
        $appointment->consultationCase->request->update(['request_status' => 'reschedule_requested']);
    }

    public function rejectReschedule(AppointmentSchedule $appointment, User $faculty, string $reason): void
    {
        abort_unless($appointment->provider_user_id === $faculty->id, 403);
        abort_unless($appointment->status === 'reschedule_requested', 422);
        $appointment->update(['status' => 'pending_student_confirmation', 'reschedule_decision_note' => $reason]);
        $appointment->consultationCase->request->update(['request_status' => 'schedule_proposed']);
    }

    private function hasConflict(ConsultationRequest $request, Carbon $start, Carbon $end): bool
    {
        $currentAppointment = $request->consultationCase?->appointment;
        if ($currentAppointment && $currentAppointment->status === 'reschedule_requested' && $currentAppointment->scheduled_start->equalTo($start)) return true;
        $appointmentConflict = AppointmentSchedule::whereIn('status', self::ACTIVE)
            ->where(fn ($q) => $q->where('student_id', $request->student_id)->orWhere('provider_user_id', $request->assigned_faculty_id))
            ->where('scheduled_start', '<', $end)->where('scheduled_end', '>', $start)
            ->when($currentAppointment, fn ($q, $appointment) => $q->where('id', '!=', $appointment->id))->exists();
        if ($appointmentConflict) return true;

        $studentOfferingIds = StudyLoadItem::whereHas('studyLoad', fn ($q) => $q->where('student_user_id', $request->student_id)->where('enrollment_status', 'officially_enrolled'))->pluck('class_offering_id');
        if ($this->classConflict($studentOfferingIds, $start, $end)) return true;
        $facultyOfferingIds = FacultyAssignment::where('faculty_user_id', $request->assigned_faculty_id)->where('is_active', true)->pluck('class_offering_id');
        return $this->classConflict($facultyOfferingIds, $start, $end);
    }

    private function classConflict($offeringIds, Carbon $start, Carbon $end): bool
    {
        return ClassOffering::whereIn('id', $offeringIds)->where('day_of_week', $start->format('l'))
            ->where('start_time', '<', $end->format('H:i:s'))->where('end_time', '>', $start->format('H:i:s'))->exists();
    }
}
