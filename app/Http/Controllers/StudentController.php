<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\ActionPlan;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentStatusLog;
use App\Models\Attachment;
use App\Models\ConsultationRequest;
use App\Models\StudyLoad;
use App\Models\StudyLoadItem;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\AuditService;
use App\Services\AutomatedTriageService;
use App\Services\ConsultationRoutingService;
use App\Services\SmartSchedulingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function __construct(
        private readonly ConsultationRoutingService $routing,
        private readonly AutomatedTriageService $triage,
        private readonly SmartSchedulingService $scheduling,
        private readonly AuditService $audit,
    ) {}

    public function dashboard()
    {
        $user = Auth::user();
        $requests = ConsultationRequest::where('student_id', $user->id);

        return view('student.dashboard', [
            'totalRequests' => (clone $requests)->count(),
            'pendingRequests' => (clone $requests)->whereIn('request_status', ['pending', 'under_review'])->count(),
            'scheduledRequests' => (clone $requests)->whereIn('request_status', ['scheduled', 'rescheduled'])->count(),
            'activeCases' => $user->consultationRequests()->whereHas('consultationCase', fn ($query) => $query->whereNotIn('case_status', ['closed', 'cancelled']))->count(),
            'recentRequests' => ConsultationRequest::where('student_id', $user->id)
                ->with(['faculty', 'consultationCase', 'studyLoadItem.classOffering.subject'])
                ->latest()
                ->take(5)
                ->get(),
            'nextAppointment' => AppointmentSchedule::where('student_id', $user->id)
                ->whereIn('appointment_status', ['pending_confirmation', 'confirmed', 'scheduled', 'rescheduled'])
                ->whereDate('scheduled_date', '>=', today())
                ->orderBy('scheduled_date')
                ->orderBy('start_time')
                ->first(),
            'pendingPlans' => ActionPlan::whereHas('consultationCase', fn ($query) => $query->where('student_id', $user->id))
                ->where('student_acknowledgment_status', 'pending')
                ->count(),
            'notifications' => SystemNotification::where('user_id', $user->id)->latest()->take(5)->get(),
        ]);
    }

    public function profile()
    {
        return view('student.profile', ['student' => Auth::user()]);
    }

    public function updateProfile(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'notification_email_enabled' => ['nullable', 'boolean'],
        ]);

        $user = Auth::user();
        $before = $user->only(['name', 'display_name', 'contact_number', 'notification_email_enabled']);
        $user->update([
            ...$validated,
            'notification_email_enabled' => $request->boolean('notification_email_enabled'),
        ]);

        $this->audit->record('account', 'profile_updated', $user, $user, $before, $user->only(array_keys($before)));

        return back()->with('success', 'Profile updated.');
    }

    public function studyLoad()
    {
        $studyLoad = StudyLoad::where('student_user_id', Auth::id())
            ->whereHas('term', fn ($query) => $query->where('is_active', true))
            ->with([
                'term',
                'program',
                'section',
                'items.classOffering.subject',
                'items.classOffering.schedules',
                'items.classOffering.activeFacultyAssignment.faculty',
            ])
            ->first();

        return view('student.study-load', compact('studyLoad'));
    }

    public function createRequest()
    {
        $studyLoad = StudyLoad::where('student_user_id', Auth::id())
            ->whereHas('term', fn ($query) => $query->where('is_active', true))
            ->with([
                'term',
                'items.classOffering.subject',
                'items.classOffering.activeFacultyAssignment.faculty',
            ])
            ->first();

        return view('student.requests.create', [
            'studyLoad' => $studyLoad,
            'facultyMembers' => User::where('role', User::ROLE_FACULTY)
                ->where('account_status', 'active')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeRequest(Request $request)
    {
        $student = Auth::user();

        $validated = $request->validate([
            // The request type is generated from the title and concern details.
            // Keep this nullable only for compatibility with older clients.
            'request_type' => ['nullable', Rule::in(['subject', 'advising', 'policy', 'welfare', 'general'])],
            'study_load_item_id' => [
                Rule::requiredIf(fn () => $request->input('request_type') === 'subject'),
                'nullable',
                Rule::exists('study_load_items', 'id')->where(function ($query) use ($student) {
                    $query->whereIn('study_load_id', StudyLoad::where('student_user_id', $student->id)->select('id'));
                }),
            ],
            'student_selected_recipient_id' => [
                'nullable',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', User::ROLE_FACULTY)->where('account_status', 'active')),
            ],
            'concern_title' => ['required', 'string', 'min:5', 'max:160'],
            'concern_description' => ['required', 'string', 'min:20', 'max:5000'],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'preferred_time' => ['nullable', 'date_format:H:i'],
            'preferred_mode' => ['required', Rule::in(['Face-to-face', 'Online', 'Either'])],
            'privacy_acknowledgment' => ['accepted'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ]);

        $assessment = $this->triage->assessAutomatically(
            $validated['concern_title'],
            $validated['concern_description'],
            filled($validated['study_load_item_id'] ?? null),
        );
        $detectedRequestType = $assessment['request_type'];
        if ($detectedRequestType === 'subject' && empty($validated['study_load_item_id'])) {
            return back()->withErrors([
                'study_load_item_id' => 'Select the verified study-load subject related to this concern.',
            ])->withInput();
        }

        $activeTerm = AcademicTerm::active()->first();
        $studyLoadItem = isset($validated['study_load_item_id'])
            ? StudyLoadItem::with('studyLoad')->find($validated['study_load_item_id'])
            : null;

        $consultation = DB::transaction(function () use ($validated, $student, $activeTerm, $studyLoadItem, $request, $detectedRequestType, $assessment) {
            $consultation = ConsultationRequest::create([
                'student_id' => $student->id,
                'academic_term_id' => $studyLoadItem?->studyLoad?->academic_term_id ?? $activeTerm?->id,
                'study_load_item_id' => $studyLoadItem?->id,
                'student_selected_recipient_id' => $validated['student_selected_recipient_id'] ?? null,
                'request_type' => $detectedRequestType,
                'concern_title' => $validated['concern_title'],
                'concern_description' => $validated['concern_description'],
                'category' => $assessment['category'],
                'priority' => $assessment['priority'],
                'preferred_date' => $validated['preferred_date'] ?? null,
                'preferred_time' => $validated['preferred_time'] ?? null,
                'preferred_mode' => $validated['preferred_mode'],
                'request_status' => 'draft',
                'privacy_acknowledged_at' => now(),
            ]);

            foreach ($request->file('attachments', []) as $file) {
                $storedFilename = Str::uuid().'.'.$file->getClientOriginalExtension();
                $path = $file->storeAs("consultation-attachments/{$consultation->id}", $storedFilename, 'local');

                Attachment::create([
                    'consultation_request_id' => $consultation->id,
                    'uploaded_by' => $student->id,
                    'original_filename' => $file->getClientOriginalName(),
                    'stored_filename' => $storedFilename,
                    'storage_disk' => 'local',
                    'storage_path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'file_size_bytes' => $file->getSize(),
                    'file_hash' => hash_file('sha256', $file->getRealPath()),
                    'confidentiality_level' => $detectedRequestType === 'welfare' ? 'restricted' : 'standard',
                ]);
            }

            $this->routing->submit($consultation, $student);

            AppointmentStatusLog::create([
                'consultation_request_id' => $consultation->id,
                'user_id' => $student->id,
                'status' => 'submitted',
                'message' => 'Student submitted a consultation request for authorized review.',
            ]);

            return $consultation->fresh();
        });

        return redirect()
            ->route('student.requests.show', $consultation)
            ->with('success', 'Request submitted and routed. Your reference is '.$consultation->request_number.'.');
    }

    public function requests(Request $request)
    {
        $query = ConsultationRequest::where('student_id', Auth::id())
            ->with(['faculty', 'consultationCase', 'studyLoadItem.classOffering.subject']);

        if ($request->filled('status')) {
            $query->where('request_status', $request->string('status'));
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($q) => $q
                ->where('request_number', 'like', "%{$search}%")
                ->orWhere('concern_title', 'like', "%{$search}%"));
        }

        return view('student.requests.index', [
            'requests' => $query->latest()->paginate(10)->withQueryString(),
        ]);
    }

    public function showRequest(ConsultationRequest $consultationRequest)
    {
        abort_unless($consultationRequest->student_id === Auth::id(), 403);

        return view('student.requests.show', [
            'requestItem' => $consultationRequest->load([
                'faculty',
                'triageLog.reviewer',
                'appointmentSchedule.changes',
                'studyLoadItem.classOffering.subject',
                'studyLoadItem.classOffering.activeFacultyAssignment.faculty',
                'attachments',
                'consultationCase.actionPlans.items',
                'consultationCase.referrals',
                'consultationCase.statusHistory',
            ]),
            'logs' => $consultationRequest->statusLogs()->latest()->get(),
        ]);
    }

    public function appointments()
    {
        return view('student.appointments.index', [
            'appointments' => AppointmentSchedule::where('student_id', Auth::id())
                ->with(['faculty', 'request', 'changes'])
                ->orderByRaw("CASE WHEN appointment_status IN ('pending_confirmation','confirmed','scheduled','rescheduled','reschedule_requested') THEN 0 ELSE 1 END")
                ->orderBy('scheduled_date')
                ->orderBy('start_time')
                ->paginate(10),
        ]);
    }

    public function confirmAppointment(AppointmentSchedule $appointmentSchedule)
    {
        $this->scheduling->confirm($appointmentSchedule, Auth::user());

        return back()->with('success', 'Appointment confirmed.');
    }

    public function requestReschedule(Request $request, AppointmentSchedule $appointmentSchedule)
    {
        $validated = $request->validate([
            'requested_date' => ['required', 'date', 'after_or_equal:today'],
            'requested_start_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->scheduling->requestReschedule($appointmentSchedule, Auth::user(), $validated);

        return back()->with('success', 'Reschedule request sent to the faculty member.');
    }

    public function cancelAppointment(Request $request, AppointmentSchedule $appointmentSchedule)
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->scheduling->cancel($appointmentSchedule, Auth::user(), $validated['reason']);

        return back()->with('success', 'Appointment cancelled. The case remains available for follow-up.');
    }

    public function acknowledgePlan(Request $request, ActionPlan $actionPlan)
    {
        abort_unless($actionPlan->consultationCase?->student_id === Auth::id(), 403);

        $validated = $request->validate([
            'response' => ['required', Rule::in(['acknowledged', 'clarification_requested'])],
            'clarification_note' => ['nullable', 'required_if:response,clarification_requested', 'string', 'max:1000'],
        ]);

        $actionPlan->update([
            'student_acknowledgment_status' => $validated['response'],
            'student_acknowledged_at' => now(),
            'student_clarification_note' => $validated['clarification_note'] ?? null,
        ]);

        $this->audit->record('case', 'action_plan_student_response', $actionPlan, Auth::user(), null, ['response' => $validated['response']]);

        return back()->with('success', 'Your action-plan response was recorded.');
    }
}
