<?php

namespace App\Http\Controllers;

use App\Models\ActionPlan;
use App\Models\ActionPlanItem;
use App\Models\AppointmentChange;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\AppointmentStatusLog;
use App\Models\CaseNote;
use App\Models\ConcernCategory;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\ConsultationSession;
use App\Models\FacultyAvailability;
use App\Models\FollowUp;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CaseWorkflowService;
use App\Services\NotificationService;
use App\Services\SmartSchedulingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FacultyController extends Controller
{
    public function __construct(
        private readonly SmartSchedulingService $scheduling,
        private readonly CaseWorkflowService $cases,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    private function facultyRequests()
    {
        return ConsultationRequest::where('assigned_faculty_id', Auth::id())
            ->where(function ($query) {
                $query->whereDoesntHave('consultationCase')
                    ->orWhereHas('consultationCase', fn ($case) => $case
                        ->where('assigned_role', User::ROLE_FACULTY)
                        ->where('assigned_user_id', Auth::id()));
            });
    }

    public function dashboard()
    {
        $this->expirePastSlots();

        return view('faculty.dashboard', [
            'pendingRequests' => $this->facultyRequests()->whereIn('request_status', ['pending', 'under_review'])->count(),
            'todayAppointments' => AppointmentSchedule::where('faculty_id', Auth::id())
                ->whereDate('scheduled_date', today())
                ->whereIn('appointment_status', ['pending_confirmation', 'confirmed', 'scheduled', 'rescheduled'])
                ->count(),
            'availableSlots' => AppointmentSlot::where('faculty_id', Auth::id())
                ->where('slot_status', 'available')
                ->whereDate('slot_date', '>=', today())
                ->count(),
            'highPriority' => $this->facultyRequests()
                ->whereIn('priority', ['High', 'Urgent'])
                ->whereIn('request_status', ['pending', 'under_review'])
                ->count(),
            'activeCases' => ConsultationCase::where('assigned_role', User::ROLE_FACULTY)
                ->where('assigned_user_id', Auth::id())
                ->whereNotIn('case_status', ['closed', 'cancelled'])
                ->count(),
            'requests' => $this->facultyRequests()
                ->with(['student', 'consultationCase', 'studyLoadItem.classOffering.subject'])
                ->orderByRaw("CASE priority WHEN 'Urgent' THEN 1 WHEN 'High' THEN 2 WHEN 'Moderate' THEN 3 WHEN 'Normal' THEN 4 ELSE 5 END")
                ->latest()
                ->take(6)
                ->get(),
            'todaysSchedules' => AppointmentSchedule::where('faculty_id', Auth::id())
                ->with(['student', 'request'])
                ->whereDate('scheduled_date', today())
                ->whereIn('appointment_status', ['pending_confirmation', 'confirmed', 'scheduled', 'rescheduled'])
                ->orderBy('start_time')
                ->get(),
        ]);
    }

    public function availability(Request $request)
    {
        $this->expirePastSlots();

        $editAvailability = $request->filled('edit')
            ? FacultyAvailability::where('faculty_id', Auth::id())->find($request->integer('edit'))
            : null;

        return view('faculty.availability.index', [
            'availabilities' => FacultyAvailability::where('faculty_id', Auth::id())->latest()->get(),
            'editAvailability' => $editAvailability,
            'slots' => AppointmentSlot::where('faculty_id', Auth::id())
                ->whereDate('slot_date', '>=', today())
                ->whereIn('slot_status', ['available', 'booked'])
                ->orderBy('slot_date')
                ->orderBy('start_time')
                ->get(),
        ]);
    }

    public function storeAvailability(Request $request)
    {
        $validated = $this->validateAvailability($request);
        $this->ensureNoAvailabilityOverlap($validated);

        $availability = FacultyAvailability::create([
            'faculty_id' => Auth::id(),
            ...$validated,
            'location_or_link' => $validated['location_or_link'] ?? 'Consultation Office',
            'is_active' => true,
        ]);

        $this->generateSlots($availability);
        $this->audit->record('appointment', 'availability_created', $availability, Auth::user());

        return redirect()->route('faculty.availability.index')->with('success', 'Availability saved and conflict-checked slots generated.');
    }

    public function updateAvailability(Request $request, FacultyAvailability $facultyAvailability)
    {
        $this->authorizeAvailability($facultyAvailability);

        if ($facultyAvailability->slots()->where('slot_status', 'booked')->exists()) {
            return back()->withErrors(['availability' => 'Booked slots exist. Create a new availability instead of changing this one.']);
        }

        $validated = $this->validateAvailability($request);
        $this->ensureNoAvailabilityOverlap($validated, $facultyAvailability->id);

        DB::transaction(function () use ($facultyAvailability, $validated) {
            $facultyAvailability->slots()->delete();
            $facultyAvailability->update([
                ...$validated,
                'location_or_link' => $validated['location_or_link'] ?? 'Consultation Office',
            ]);
            $this->generateSlots($facultyAvailability->fresh());
        });

        $this->audit->record('appointment', 'availability_updated', $facultyAvailability, Auth::user());

        return redirect()->route('faculty.availability.index')->with('success', 'Availability updated and slots regenerated.');
    }

    public function destroyAvailability(FacultyAvailability $facultyAvailability)
    {
        $this->authorizeAvailability($facultyAvailability);

        if ($facultyAvailability->slots()->where('slot_status', 'booked')->exists()) {
            return back()->withErrors(['availability' => 'This availability has a booked slot and cannot be deleted.']);
        }

        DB::transaction(function () use ($facultyAvailability) {
            $facultyAvailability->slots()->delete();
            $facultyAvailability->delete();
        });

        $this->audit->record('appointment', 'availability_deleted', FacultyAvailability::class, Auth::user(), null, ['availability_id' => $facultyAvailability->id]);

        return back()->with('success', 'Availability deleted.');
    }

    public function queue(Request $request)
    {
        $query = $this->facultyRequests()->with(['student', 'consultationCase', 'studyLoadItem.classOffering.subject']);

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($q) => $q
                ->where('request_number', 'like', "%{$search}%")
                ->orWhere('concern_title', 'like', "%{$search}%")
                ->orWhereHas('student', fn ($student) => $student->where('name', 'like', "%{$search}%")));
        }

        foreach (['category', 'priority'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->string($filter));
            }
        }

        if ($request->filled('status')) {
            $query->where('request_status', $request->string('status'));
        }

        return view('faculty.queue.index', [
            'requests' => $query
                ->orderByRaw("CASE priority WHEN 'Urgent' THEN 1 WHEN 'High' THEN 2 WHEN 'Moderate' THEN 3 WHEN 'Normal' THEN 4 ELSE 5 END")
                ->latest()
                ->paginate(10)
                ->withQueryString(),
        ]);
    }

    public function showRequest(ConsultationRequest $consultationRequest)
    {
        $this->authorizeRequest($consultationRequest);
        $this->expirePastSlots();

        return view('faculty.queue.show', [
            'requestItem' => $consultationRequest->load([
                'student',
                'triageLog.reviewer',
                'appointmentSchedule.changes',
                'studyLoadItem.classOffering.subject',
                'studyLoadItem.classOffering.schedules',
                'consultationCase.actionPlans.items',
                'consultationCase.followUps',
                'consultationCase.referrals',
                'consultationCase.notes' => fn ($query) => $query
                    ->whereIn('visibility_scope', ['case_team', 'faculty_only'])
                    ->with('author'),
            ]),
            'availableSlots' => $this->scheduling->recommendSlots($consultationRequest),
            'categories' => ConcernCategory::where('is_active', true)->orderBy('name')->get(),
            'referralTargets' => User::whereIn('role', [User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO])
                ->where('account_status', 'active')
                ->orderBy('role')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function validateRequest(Request $request, ConsultationRequest $consultationRequest)
    {
        $this->authorizeRequest($consultationRequest);

        $validated = $request->validate([
            'concern_category_id' => ['required', 'exists:concern_categories,id'],
            'priority' => ['required', Rule::in(['Low', 'Normal', 'Moderate', 'High', 'Urgent'])],
            'review_decision' => ['required', Rule::in(['accepted', 'modified', 'rejected'])],
            'review_notes' => ['nullable', 'required_if:review_decision,modified,rejected', 'string', 'max:1000'],
        ]);

        $category = ConcernCategory::findOrFail($validated['concern_category_id']);
        $consultationRequest->update([
            'concern_category_id' => $category->id,
            'category' => $category->name,
            'priority' => $validated['priority'],
            'request_status' => 'under_review',
            'human_validated_by' => Auth::id(),
            'human_validated_at' => now(),
            'reviewed_at' => now(),
        ]);
        $consultationRequest->consultationCase?->update([
            'concern_category_id' => $category->id,
            'priority' => $validated['priority'],
        ]);
        $consultationRequest->triageLog?->update([
            'review_status' => $validated['review_decision'],
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
            'review_notes' => $validated['review_notes'] ?? null,
        ]);

        $this->audit->record('ai_review', 'automated_suggestion_reviewed', $consultationRequest, Auth::user(), null, [
            'category' => $category->name,
            'priority' => $validated['priority'],
            'decision' => $validated['review_decision'],
        ]);

        return back()->with('success', 'Automated suggestions reviewed and the official case details updated.');
    }

    public function approveRequest(Request $request, ConsultationRequest $consultationRequest)
    {
        $this->authorizeRequest($consultationRequest);

        $validated = $request->validate([
            'appointment_slot_id' => ['required', 'exists:appointment_slots,id'],
            'faculty_note' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_unless($consultationRequest->human_validated_at, 422, 'Review the automated category and priority suggestions before scheduling.');

        $slot = AppointmentSlot::findOrFail($validated['appointment_slot_id']);
        $this->scheduling->schedule($consultationRequest, $slot, Auth::user(), $validated['faculty_note'] ?? null);

        return redirect()->route('faculty.appointments.index')->with('success', 'Appointment proposed to the student for confirmation.');
    }

    public function rescheduleRequest(Request $request, ConsultationRequest $consultationRequest)
    {
        $this->authorizeRequest($consultationRequest);

        $validated = $request->validate([
            'appointment_slot_id' => ['required', 'exists:appointment_slots,id'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $recommended = $this->scheduling->recommendSlots($consultationRequest, 80);
        abort_unless($recommended->contains('id', (int) $validated['appointment_slot_id']), 422, 'The selected slot is unavailable or conflicts with a verified schedule.');

        $newSlot = AppointmentSlot::findOrFail($validated['appointment_slot_id']);
        $appointment = $consultationRequest->appointmentSchedule;
        abort_unless($appointment, 422, 'No appointment exists to reschedule.');

        DB::transaction(function () use ($appointment, $newSlot, $validated) {
            $oldSlot = $appointment->slot;

            AppointmentChange::where('appointment_schedule_id', $appointment->id)
                ->where('change_type', 'reschedule')
                ->where('decision_status', 'pending')
                ->update([
                    'decision_status' => 'approved',
                    'decided_by' => Auth::id(),
                    'decided_at' => now(),
                    'decision_notes' => $validated['reason'],
                ]);

            AppointmentChange::create([
                'appointment_schedule_id' => $appointment->id,
                'requested_by' => Auth::id(),
                'change_type' => 'reschedule',
                'old_date' => $appointment->scheduled_date,
                'old_start_time' => $appointment->start_time,
                'old_end_time' => $appointment->end_time,
                'requested_date' => $newSlot->slot_date,
                'requested_start_time' => $newSlot->start_time,
                'requested_end_time' => $newSlot->end_time,
                'reason' => $validated['reason'],
                'decision_status' => 'approved',
                'decided_by' => Auth::id(),
                'decided_at' => now(),
            ]);

            $oldSlot?->update(['slot_status' => 'available']);
            $newSlot->update(['slot_status' => 'booked']);
            $appointment->update([
                'appointment_slot_id' => $newSlot->id,
                'scheduled_date' => $newSlot->slot_date,
                'start_time' => $newSlot->start_time,
                'end_time' => $newSlot->end_time,
                'meeting_mode' => $newSlot->consultation_mode,
                'location_or_link' => $newSlot->location_or_link,
                'appointment_status' => 'rescheduled',
                'student_response_status' => 'pending',
                'student_response_note' => null,
                'student_confirmed_at' => null,
                'faculty_note' => $validated['reason'],
            ]);

            $this->notifications->send($appointment->student_id, 'New appointment schedule proposed', 'A new conflict-checked slot is ready for your confirmation.', 'appointment', route('student.appointments.index'));
            $this->audit->record('appointment', 'appointment_rescheduled', $appointment, Auth::user(), null, ['slot_id' => $newSlot->id], $validated['reason']);
        });

        return back()->with('success', 'New schedule proposed for student confirmation.');
    }

    public function appointments(Request $request)
    {
        $query = AppointmentSchedule::where('faculty_id', Auth::id())->with(['student', 'request', 'changes']);
        if ($request->filled('status')) {
            $query->where('appointment_status', $request->string('status'));
        }

        return view('faculty.appointments.index', [
            'appointments' => $query
                ->orderByRaw("CASE WHEN appointment_status IN ('pending_confirmation','confirmed','scheduled','rescheduled','reschedule_requested') THEN 0 ELSE 1 END")
                ->orderBy('scheduled_date')
                ->orderBy('start_time')
                ->paginate(10)
                ->withQueryString(),
        ]);
    }

    public function completeAppointment(Request $request, AppointmentSchedule $appointmentSchedule)
    {
        abort_unless($appointmentSchedule->faculty_id === Auth::id(), 403);
        abort_unless(in_array($appointmentSchedule->appointment_status, ['confirmed', 'scheduled', 'rescheduled'], true), 422, 'This appointment cannot be completed.');
        $scheduledStart = Carbon::parse($appointmentSchedule->scheduled_date->toDateString().' '.$appointmentSchedule->start_time);
        abort_if($scheduledStart->isFuture(), 422, 'The consultation cannot be documented before its scheduled start time.');

        $validated = $request->validate([
            'attendance_status' => ['required', Rule::in(['completed', 'student_missed', 'provider_missed', 'interrupted'])],
            'outcome_summary' => ['required_if:attendance_status,completed', 'nullable', 'string', 'max:5000'],
            'case_note' => ['nullable', 'string', 'max:5000'],
            'action_plan_title' => ['nullable', 'string', 'max:255'],
            'action_plan_summary' => ['nullable', 'required_with:action_plan_title', 'string', 'max:3000'],
            'action_items' => ['nullable', 'string', 'max:3000'],
            'target_completion_date' => ['nullable', 'date', 'after_or_equal:today'],
            'follow_up_at' => ['nullable', 'date', 'after:today'],
        ]);

        DB::transaction(function () use ($appointmentSchedule, $validated) {
            $case = $appointmentSchedule->consultationCase ?? $appointmentSchedule->request?->consultationCase;
            abort_unless($case, 422, 'The consultation case is missing.');

            $session = ConsultationSession::create([
                'consultation_case_id' => $case->id,
                'appointment_schedule_id' => $appointmentSchedule->id,
                'conducted_by' => Auth::id(),
                'started_at' => Carbon::parse($appointmentSchedule->scheduled_date->toDateString().' '.$appointmentSchedule->start_time),
                'ended_at' => now(),
                'mode' => $appointmentSchedule->meeting_mode,
                'attendance_status' => $validated['attendance_status'],
                'outcome_summary' => $validated['outcome_summary'] ?? null,
            ]);

            if (! empty($validated['case_note'])) {
                CaseNote::create([
                    'consultation_case_id' => $case->id,
                    'consultation_session_id' => $session->id,
                    'author_user_id' => Auth::id(),
                    'note_type' => 'consultation',
                    'visibility_scope' => 'faculty_only',
                    'title' => 'Faculty consultation note',
                    'content' => $validated['case_note'],
                    'is_locked' => true,
                    'locked_at' => now(),
                ]);
            }

            $plan = null;
            if (! empty($validated['action_plan_title'])) {
                $plan = ActionPlan::create([
                    'consultation_case_id' => $case->id,
                    'created_by' => Auth::id(),
                    'title' => $validated['action_plan_title'],
                    'summary' => $validated['action_plan_summary'],
                    'status' => 'active',
                    'starts_on' => today(),
                    'target_completion_date' => $validated['target_completion_date'] ?? null,
                ]);

                collect(preg_split('/\r\n|\r|\n/', $validated['action_items'] ?? ''))
                    ->map(fn ($line) => trim($line))
                    ->filter()
                    ->values()
                    ->each(fn ($line, $index) => ActionPlanItem::create([
                        'action_plan_id' => $plan->id,
                        'description' => $line,
                        'assigned_to_user_id' => $case->student_id,
                        'due_date' => $validated['target_completion_date'] ?? null,
                        'sort_order' => $index + 1,
                    ]));
            }

            if (! empty($validated['follow_up_at'])) {
                FollowUp::create([
                    'consultation_case_id' => $case->id,
                    'action_plan_id' => $plan?->id,
                    'scheduled_at' => Carbon::parse($validated['follow_up_at'])->endOfDay(),
                    'handled_by' => Auth::id(),
                    'status' => 'scheduled',
                ]);
            }

            $completed = $validated['attendance_status'] === 'completed';
            $appointmentSchedule->update([
                'appointment_status' => $completed ? 'completed' : 'missed',
                'completed_at' => now(),
            ]);
            $appointmentSchedule->request?->update(['request_status' => $completed ? 'completed' : 'under_review']);

            $nextStatus = ! $completed
                ? 'follow_up'
                : ($plan ? 'action_plan_active' : (! empty($validated['follow_up_at']) ? 'follow_up' : 'resolved'));
            $this->cases->changeStatus($case, $nextStatus, Auth::user(), 'Consultation session documented.');

            AppointmentStatusLog::create([
                'consultation_request_id' => $appointmentSchedule->consultation_request_id,
                'appointment_schedule_id' => $appointmentSchedule->id,
                'user_id' => Auth::id(),
                'status' => $appointmentSchedule->appointment_status,
                'message' => 'Faculty documented the consultation outcome.',
            ]);

            $this->notifications->send($case->student_id, 'Consultation updated', $plan ? 'A new action plan is ready for your acknowledgment.' : 'Your consultation outcome has been recorded.', 'case', route('student.requests.show', $appointmentSchedule->request));
            $this->audit->record('case', 'consultation_session_recorded', $session, Auth::user(), null, ['attendance_status' => $validated['attendance_status']]);
        });

        return back()->with('success', 'Consultation outcome and next steps recorded.');
    }

    public function referCase(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);

        $validated = $request->validate([
            'target_role' => ['required', Rule::in([User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO])],
            'target_user_id' => ['nullable', 'exists:users,id'],
            'target_office_type' => ['nullable', Rule::in(['guidance', 'student_affairs'])],
            'referral_reason' => ['required', 'string', 'min:10', 'max:1000'],
            'minimum_necessary_summary' => ['required', 'string', 'min:10', 'max:3000'],
            'urgency' => ['required', Rule::in(['routine', 'priority', 'urgent', 'emergency'])],
            'consent_required' => ['nullable', 'boolean'],
            'consent_status' => ['required', Rule::in(['not_required', 'pending', 'granted', 'declined', 'emergency_exception'])],
            'consent_exception_reason' => ['nullable', 'required_if:consent_status,emergency_exception', 'string', 'max:1000'],
        ]);

        if ($validated['target_role'] === User::ROLE_GUIDANCE_SAO && empty($validated['target_office_type'])) {
            return back()->withErrors(['target_office_type' => 'Choose Guidance or Student Affairs to protect office-specific records.'])->withInput();
        }

        $this->cases->refer($consultationCase, Auth::user(), $validated);

        return back()->with('success', 'Case referred using a minimum-necessary summary.');
    }

    public function closeCase(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $validated = $request->validate(['closure_summary' => ['required', 'string', 'min:20', 'max:3000']]);
        $this->cases->close($consultationCase, Auth::user(), $validated['closure_summary']);

        return redirect()->route('faculty.queue.index')->with('success', 'Case closed.');
    }

    private function validateAvailability(Request $request): array
    {
        return $request->validate([
            'day_of_week' => ['required', Rule::in(['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'])],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'slot_duration_minutes' => ['required', 'integer', 'min:15', 'max:120'],
            'consultation_mode' => ['required', Rule::in(['Face-to-face', 'Online'])],
            'location_or_link' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function ensureNoAvailabilityOverlap(array $data, ?int $ignoreId = null): void
    {
        $exists = FacultyAvailability::where('faculty_id', Auth::id())
            ->where('day_of_week', $data['day_of_week'])
            ->where('is_active', true)
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->exists();

        abort_if($exists, 422, 'This availability overlaps another active availability period.');
    }

    private function authorizeAvailability(FacultyAvailability $availability): void
    {
        abort_unless($availability->faculty_id === Auth::id(), 403);
    }

    private function authorizeRequest(ConsultationRequest $request): void
    {
        $case = $request->consultationCase;
        $caseIsInFacultyScope = ! $case || ($case->assigned_role === User::ROLE_FACULTY && $case->assigned_user_id === Auth::id());

        abort_unless($request->assigned_faculty_id === Auth::id() && $caseIsInFacultyScope, 403);
    }

    private function authorizeCase(ConsultationCase $case): void
    {
        abort_unless($case->assigned_role === User::ROLE_FACULTY && $case->assigned_user_id === Auth::id(), 403);
    }

    private function expirePastSlots(): void
    {
        if (SystemSetting::value('auto_expire_past_slots', 'true') !== 'true') {
            return;
        }

        AppointmentSlot::where('faculty_id', Auth::id())
            ->where('slot_status', 'available')
            ->where(fn ($query) => $query
                ->whereDate('slot_date', '<', today())
                ->orWhere(fn ($todayQuery) => $todayQuery
                    ->whereDate('slot_date', today())
                    ->whereTime('end_time', '<=', now()->format('H:i:s'))))
            ->update(['slot_status' => 'expired', 'expired_at' => now()]);
    }

    private function generateSlots(FacultyAvailability $availability): void
    {
        $generationDays = max((int) SystemSetting::value('slot_generation_days', 28), 1);
        $duration = (int) $availability->slot_duration_minutes;

        for ($i = 0; $i < $generationDays; $i++) {
            $date = today()->addDays($i);
            if ($date->format('l') !== $availability->day_of_week) {
                continue;
            }

            $start = Carbon::parse($date->toDateString().' '.$availability->start_time);
            $end = Carbon::parse($date->toDateString().' '.$availability->end_time);

            while ($start->copy()->addMinutes($duration)->lessThanOrEqualTo($end)) {
                $slotEnd = $start->copy()->addMinutes($duration);
                if ($slotEnd->isFuture()) {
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
                }
                $start = $slotEnd;
            }
        }
    }
}
