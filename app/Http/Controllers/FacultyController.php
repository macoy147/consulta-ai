<?php

namespace App\Http\Controllers;

use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\AppointmentStatusLog;
use App\Models\ConsultationRequest;
use App\Models\FacultyAvailability;
use App\Models\RescheduleRequest;
use App\Models\SystemNotification;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FacultyController extends Controller
{
    private function ensureFaculty(): void
    {
        abort_unless(Auth::user()->role === 'faculty', 403, 'Faculty access only.');
    }

    private function facultyRequests()
    {
        return ConsultationRequest::where(function ($query) {
            $query->where('assigned_faculty_id', Auth::id())
                ->orWhereNull('assigned_faculty_id');
        });
    }

    public function dashboard()
    {
        $this->ensureFaculty();
        $this->expirePastSlots();

        return view('faculty.dashboard', [
            'pendingRequests' => $this->facultyRequests()->where('request_status', 'pending')->count(),
            'todayAppointments' => AppointmentSchedule::where('faculty_id', Auth::id())
                ->whereDate('scheduled_date', Carbon::today())
                ->whereIn('appointment_status', ['scheduled', 'rescheduled'])
                ->count(),
            'availableSlots' => AppointmentSlot::where('faculty_id', Auth::id())
                ->where('slot_status', 'available')
                ->whereDate('slot_date', '>=', Carbon::today())
                ->count(),
            'highPriority' => $this->facultyRequests()
                ->where('priority', 'High')
                ->where('request_status', 'pending')
                ->count(),
            'requests' => $this->facultyRequests()
                ->with('student')
                ->orderByRaw("CASE priority WHEN 'High' THEN 1 WHEN 'Moderate' THEN 2 ELSE 3 END")
                ->latest()
                ->take(6)
                ->get(),
            'todaysSchedules' => AppointmentSchedule::where('faculty_id', Auth::id())
                ->with(['student', 'request'])
                ->whereDate('scheduled_date', Carbon::today())
                ->whereIn('appointment_status', ['scheduled', 'rescheduled'])
                ->orderBy('start_time')
                ->get(),
        ]);
    }

    public function availability(Request $request)
    {
        $this->ensureFaculty();
        $this->expirePastSlots();

        $editAvailability = null;

        if ($request->filled('edit')) {
            $editAvailability = FacultyAvailability::where('faculty_id', Auth::id())
                ->where('id', $request->integer('edit'))
                ->first();
        }

        return view('faculty.availability.index', [
            'availabilities' => FacultyAvailability::where('faculty_id', Auth::id())
                ->latest()
                ->get(),
            'editAvailability' => $editAvailability,
            'slots' => AppointmentSlot::where('faculty_id', Auth::id())
                ->whereDate('slot_date', '>=', Carbon::today())
                ->whereIn('slot_status', ['available', 'booked'])
                ->orderBy('slot_date')
                ->orderBy('start_time')
                ->get(),
        ]);
    }

    public function storeAvailability(Request $request)
    {
        $this->ensureFaculty();

        $validated = $this->validateAvailability($request);

        $availability = FacultyAvailability::create([
            'faculty_id' => Auth::id(),
            'day_of_week' => $validated['day_of_week'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'slot_duration_minutes' => (int) $validated['slot_duration_minutes'],
            'consultation_mode' => $validated['consultation_mode'],
            'location_or_link' => $validated['location_or_link'] ?? 'Faculty Office',
            'is_active' => true,
        ]);

        $this->generateSlots($availability);

        return redirect()
            ->route('faculty.availability.index')
            ->with('success', 'Availability saved and slots generated.');
    }

    public function updateAvailability(Request $request, FacultyAvailability $facultyAvailability)
    {
        $this->ensureFaculty();
        $this->authorizeFacultyAvailability($facultyAvailability);

        if ($this->availabilityHasBookedSlot($facultyAvailability)) {
            return redirect()
                ->route('faculty.availability.index')
                ->withErrors([
                    'availability' => 'This availability already has a booked slot. Create a new availability instead.',
                ]);
        }

        $validated = $this->validateAvailability($request);

        DB::transaction(function () use ($facultyAvailability, $validated) {
            $facultyAvailability->slots()->delete();

            $facultyAvailability->update([
                'day_of_week' => $validated['day_of_week'],
                'start_time' => $validated['start_time'],
                'end_time' => $validated['end_time'],
                'slot_duration_minutes' => (int) $validated['slot_duration_minutes'],
                'consultation_mode' => $validated['consultation_mode'],
                'location_or_link' => $validated['location_or_link'] ?? 'Faculty Office',
            ]);

            $this->generateSlots($facultyAvailability->fresh());
        });

        return redirect()
            ->route('faculty.availability.index')
            ->with('success', 'Availability updated and slots regenerated.');
    }

    public function destroyAvailability(FacultyAvailability $facultyAvailability)
    {
        $this->ensureFaculty();
        $this->authorizeFacultyAvailability($facultyAvailability);

        if ($this->availabilityHasBookedSlot($facultyAvailability)) {
            return redirect()
                ->route('faculty.availability.index')
                ->withErrors([
                    'availability' => 'This availability cannot be deleted because one of its slots is already booked.',
                ]);
        }

        DB::transaction(function () use ($facultyAvailability) {
            $facultyAvailability->slots()->delete();
            $facultyAvailability->delete();
        });

        return redirect()
            ->route('faculty.availability.index')
            ->with('success', 'Availability deleted.');
    }

    public function queue(Request $request)
    {
        $this->ensureFaculty();

        $query = $this->facultyRequests()->with('student');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();

            $query->where(function ($q) use ($search) {
                $q->where('concern_title', 'like', "%{$search}%")
                    ->orWhereHas('student', function ($student) use ($search) {
                        $student->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        return view('faculty.queue.index', [
            'requests' => $query
                ->orderByRaw("CASE priority WHEN 'High' THEN 1 WHEN 'Moderate' THEN 2 ELSE 3 END")
                ->latest()
                ->paginate(10),
        ]);
    }

    public function showRequest(ConsultationRequest $consultationRequest)
    {
        $this->ensureFaculty();

        abort_unless(
            $consultationRequest->assigned_faculty_id === Auth::id() || is_null($consultationRequest->assigned_faculty_id),
            403
        );

        $this->expirePastSlots();

        return view('faculty.queue.show', [
            'requestItem' => $consultationRequest->load(['student', 'triageLog', 'appointmentSchedule']),
            'availableSlots' => AppointmentSlot::where('faculty_id', Auth::id())
                ->where('slot_status', 'available')
                ->whereDate('slot_date', '>=', Carbon::today())
                ->orderBy('slot_date')
                ->orderBy('start_time')
                ->get(),
        ]);
    }

    public function approveRequest(Request $request, ConsultationRequest $consultationRequest)
    {
        $this->ensureFaculty();

        $validated = $request->validate([
            'appointment_slot_id' => ['required', 'exists:appointment_slots,id'],
            'faculty_note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($validated, $consultationRequest) {
            $slot = AppointmentSlot::where('id', $validated['appointment_slot_id'])
                ->where('faculty_id', Auth::id())
                ->where('slot_status', 'available')
                ->whereDate('slot_date', '>=', Carbon::today())
                ->lockForUpdate()
                ->firstOrFail();

            $schedule = AppointmentSchedule::create([
                'consultation_request_id' => $consultationRequest->id,
                'appointment_slot_id' => $slot->id,
                'student_id' => $consultationRequest->student_id,
                'faculty_id' => Auth::id(),
                'scheduled_date' => $slot->slot_date,
                'start_time' => $slot->start_time,
                'end_time' => $slot->end_time,
                'meeting_mode' => $slot->consultation_mode,
                'location_or_link' => $slot->location_or_link,
                'appointment_status' => 'scheduled',
                'faculty_note' => $validated['faculty_note'] ?? null,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            $slot->update(['slot_status' => 'booked']);

            $consultationRequest->update([
                'assigned_faculty_id' => Auth::id(),
                'request_status' => 'scheduled',
                'faculty_note' => $validated['faculty_note'] ?? null,
                'reviewed_at' => now(),
            ]);

            AppointmentStatusLog::create([
                'consultation_request_id' => $consultationRequest->id,
                'appointment_schedule_id' => $schedule->id,
                'user_id' => Auth::id(),
                'status' => 'scheduled',
                'message' => 'Faculty approved the request and selected an appointment slot.',
            ]);

            SystemNotification::create([
                'user_id' => $consultationRequest->student_id,
                'title' => 'Appointment scheduled',
                'message' => 'Your consultation request has been scheduled.',
                'notification_type' => 'appointment',
            ]);
        });

        return redirect()
            ->route('faculty.queue.index')
            ->with('success', 'Appointment scheduled.');
    }

    public function rescheduleRequest(Request $request, ConsultationRequest $consultationRequest)
    {
        $this->ensureFaculty();

        $validated = $request->validate([
            'requested_date' => ['required', 'date'],
            'requested_time' => ['required'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($validated, $consultationRequest) {
            RescheduleRequest::create([
                'consultation_request_id' => $consultationRequest->id,
                'appointment_schedule_id' => optional($consultationRequest->appointmentSchedule)->id,
                'requested_by' => Auth::id(),
                'faculty_id' => Auth::id(),
                'old_date' => $consultationRequest->preferred_date,
                'old_start_time' => $consultationRequest->preferred_time,
                'requested_date' => $validated['requested_date'],
                'requested_time' => $validated['requested_time'],
                'reason' => $validated['reason'],
                'reschedule_status' => 'proposed',
            ]);

            $consultationRequest->update([
                'assigned_faculty_id' => Auth::id(),
                'request_status' => 'rescheduled',
                'reviewed_at' => now(),
            ]);

            AppointmentStatusLog::create([
                'consultation_request_id' => $consultationRequest->id,
                'user_id' => Auth::id(),
                'status' => 'rescheduled',
                'message' => 'Faculty proposed a different schedule.',
            ]);

            SystemNotification::create([
                'user_id' => $consultationRequest->student_id,
                'title' => 'Schedule update',
                'message' => 'Your consultation request has a proposed new schedule.',
                'notification_type' => 'appointment',
            ]);
        });

        return redirect()
            ->route('faculty.queue.index')
            ->with('success', 'Reschedule update sent.');
    }

    public function appointments()
    {
        $this->ensureFaculty();

        return view('faculty.appointments.index', [
            'appointments' => AppointmentSchedule::where('faculty_id', Auth::id())
                ->with(['student', 'request'])
                ->whereIn('appointment_status', ['scheduled', 'rescheduled'])
                ->orderBy('scheduled_date')
                ->orderBy('start_time')
                ->paginate(10),
        ]);
    }

    public function completeAppointment(AppointmentSchedule $appointmentSchedule)
    {
        $this->ensureFaculty();

        abort_unless($appointmentSchedule->faculty_id === Auth::id(), 403);

        $appointmentSchedule->update([
            'appointment_status' => 'completed',
            'completed_at' => now(),
        ]);

        $appointmentSchedule->request?->update([
            'request_status' => 'completed',
        ]);

        AppointmentStatusLog::create([
            'consultation_request_id' => $appointmentSchedule->consultation_request_id,
            'appointment_schedule_id' => $appointmentSchedule->id,
            'user_id' => Auth::id(),
            'status' => 'completed',
            'message' => 'Faculty marked the appointment as completed.',
        ]);

        SystemNotification::create([
            'user_id' => $appointmentSchedule->student_id,
            'title' => 'Consultation completed',
            'message' => 'Your consultation appointment has been marked as completed.',
            'notification_type' => 'appointment',
        ]);

        return back()->with('success', 'Appointment completed. It is no longer shown in the active schedule list.');
    }

    private function validateAvailability(Request $request): array
    {
        return $request->validate([
            'day_of_week' => [
                'required',
                Rule::in(['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']),
            ],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'slot_duration_minutes' => ['required', 'integer', 'min:15', 'max:120'],
            'consultation_mode' => ['required', Rule::in(['Face-to-face', 'Online'])],
            'location_or_link' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function authorizeFacultyAvailability(FacultyAvailability $facultyAvailability): void
    {
        abort_unless($facultyAvailability->faculty_id === Auth::id(), 403);
    }

    private function availabilityHasBookedSlot(FacultyAvailability $availability): bool
    {
        return $availability->slots()
            ->where('slot_status', 'booked')
            ->exists();
    }

    private function expirePastSlots(): void
    {
        if (SystemSetting::value('auto_expire_past_slots', 'true') !== 'true') {
            return;
        }

        AppointmentSlot::where('faculty_id', Auth::id())
            ->where('slot_status', 'available')
            ->whereDate('slot_date', '<', Carbon::today())
            ->update([
                'slot_status' => 'expired',
                'expired_at' => now(),
            ]);
    }

    private function generateSlots(FacultyAvailability $availability): void
    {
        $targetDay = strtolower((string) $availability->day_of_week);
        $today = Carbon::today();
        $duration = (int) $availability->slot_duration_minutes;
        $generationDays = (int) SystemSetting::value('slot_generation_days', 14);

        if ($duration < 15 || $generationDays < 1) {
            return;
        }

        for ($i = 0; $i < $generationDays; $i++) {
            $date = $today->copy()->addDays($i);

            if (strtolower($date->format('l')) !== $targetDay) {
                continue;
            }

            $start = Carbon::parse($date->toDateString() . ' ' . $availability->start_time);
            $end = Carbon::parse($date->toDateString() . ' ' . $availability->end_time);

            if ($end->lessThanOrEqualTo($start)) {
                continue;
            }

            while ($start->copy()->addMinutes($duration)->lessThanOrEqualTo($end)) {
                $slotEnd = $start->copy()->addMinutes($duration);

                AppointmentSlot::firstOrCreate([
                    'faculty_id' => $availability->faculty_id,
                    'slot_date' => $date->toDateString(),
                    'start_time' => $start->format('H:i:s'),
                ], [
                    'availability_id' => $availability->id,
                    'end_time' => $slotEnd->format('H:i:s'),
                    'consultation_mode' => $availability->consultation_mode,
                    'location_or_link' => $availability->location_or_link,
                    'slot_status' => 'available',
                ]);

                $start = $slotEnd;
            }
        }
    }
}
