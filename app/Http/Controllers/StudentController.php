<?php

namespace App\Http\Controllers;

use App\Models\AiTriageLog;
use App\Models\AppointmentStatusLog;
use App\Models\ConsultationRequest;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    private function ensureStudent(): void
    {
        abort_unless(Auth::user()->role === 'student', 403, 'Student access only.');
    }

    public function dashboard()
    {
        $this->ensureStudent();

        $requests = ConsultationRequest::where('student_id', Auth::id());

        return view('student.dashboard', [
            'totalRequests' => (clone $requests)->count(),
            'pendingRequests' => (clone $requests)->where('request_status', 'pending')->count(),
            'scheduledRequests' => (clone $requests)->whereIn('request_status', ['scheduled', 'rescheduled'])->count(),
            'recentRequests' => ConsultationRequest::where('student_id', Auth::id())
                ->with('faculty')
                ->latest()
                ->take(5)
                ->get(),
            'notifications' => SystemNotification::where('user_id', Auth::id())
                ->latest()
                ->take(5)
                ->get(),
        ]);
    }

    public function createRequest()
    {
        $this->ensureStudent();

        return view('student.requests.create', [
            'facultyMembers' => User::where('role', 'faculty')
                ->where('account_status', 'active')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeRequest(Request $request)
    {
        $this->ensureStudent();

        $validated = $request->validate([
            'concern_title' => ['required', 'string', 'max:255'],
            'concern_description' => ['required', 'string', 'min:10'],
            'assigned_faculty_id' => [
                'nullable',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('role', 'faculty')
                    ->where('account_status', 'active')),
            ],
            'preferred_date' => ['nullable', 'date', 'after_or_equal:today'],
            'preferred_time' => ['nullable', 'date_format:H:i'],
            'preferred_mode' => ['required', 'in:Face-to-face,Online'],
        ]);

        $triage = $this->ruleBasedTriage($validated['concern_title'] . ' ' . $validated['concern_description']);

        $consultation = ConsultationRequest::create([
            'student_id' => Auth::id(),
            'assigned_faculty_id' => $validated['assigned_faculty_id'] ?? null,
            'concern_title' => $validated['concern_title'],
            'concern_description' => $validated['concern_description'],
            'category' => $triage['category'],
            'priority' => $triage['priority'],
            'preferred_date' => $validated['preferred_date'] ?? null,
            'preferred_time' => $validated['preferred_time'] ?? null,
            'preferred_mode' => $validated['preferred_mode'],
            'request_status' => 'pending',
        ]);

        AiTriageLog::create([
            'consultation_request_id' => $consultation->id,
            'input_text' => $validated['concern_title'] . "\n" . $validated['concern_description'],
            'detected_category' => $triage['category'],
            'detected_priority' => $triage['priority'],
            'triage_reason' => $triage['reason'],
            'rule_used' => $triage['rule'],
        ]);

        AppointmentStatusLog::create([
            'consultation_request_id' => $consultation->id,
            'user_id' => Auth::id(),
            'status' => 'pending',
            'message' => 'Student submitted a consultation request.',
        ]);

        if ($consultation->assigned_faculty_id) {
            SystemNotification::create([
                'user_id' => $consultation->assigned_faculty_id,
                'title' => 'New consultation request',
                'message' => Auth::user()->name . ' submitted a consultation request.',
                'notification_type' => 'request',
            ]);
        }

        return redirect()
            ->route('student.requests.show', $consultation)
            ->with('success', 'Request submitted.');
    }

    public function requests()
    {
        $this->ensureStudent();

        return view('student.requests.index', [
            'requests' => ConsultationRequest::where('student_id', Auth::id())
                ->with('faculty')
                ->orderByRaw("CASE priority WHEN 'High' THEN 1 WHEN 'Moderate' THEN 2 ELSE 3 END")
                ->latest()
                ->paginate(10),
        ]);
    }

    public function showRequest(ConsultationRequest $consultationRequest)
    {
        $this->ensureStudent();

        abort_unless($consultationRequest->student_id === Auth::id(), 403);

        return view('student.requests.show', [
            'requestItem' => $consultationRequest->load(['faculty', 'triageLog', 'appointmentSchedule']),
            'logs' => $consultationRequest->statusLogs()->latest()->get(),
        ]);
    }

    public function appointments()
    {
        $this->ensureStudent();

        return view('student.appointments.index', [
            'appointments' => \App\Models\AppointmentSchedule::where('student_id', Auth::id())
                ->with(['faculty', 'request'])
                ->whereIn('appointment_status', ['scheduled', 'rescheduled'])
                ->orderBy('scheduled_date')
                ->orderBy('start_time')
                ->paginate(10),
        ]);
    }

    private function ruleBasedTriage(string $text): array
    {
        $lower = strtolower($text);

        $academic = ['failed', 'failing', 'grade', 'quiz', 'exam', 'subject', 'retake', 'project'];
        $attendance = ['absent', 'attendance', 'late', 'missed class'];
        $advising = ['enroll', 'enrollment', 'study load', 'prerequisite', 'shift', 'course'];
        $urgent = ['urgent', 'emergency', 'depressed', 'anxiety', 'overwhelmed', 'help', 'cannot cope'];

        $category = 'Other';
        $priority = 'Low';
        $rule = 'default';
        $reason = 'No high-risk keyword was found.';

        if ($this->containsAny($lower, $academic)) {
            $category = 'Academic';
            $priority = 'Moderate';
            $rule = 'academic_keywords';
            $reason = 'Academic-related words were detected.';
        }

        if ($this->containsAny($lower, $attendance)) {
            $category = 'Attendance';
            $priority = 'Moderate';
            $rule = 'attendance_keywords';
            $reason = 'Attendance-related words were detected.';
        }

        if ($this->containsAny($lower, $advising)) {
            $category = 'Advising';
            $priority = 'Moderate';
            $rule = 'advising_keywords';
            $reason = 'Advising-related words were detected.';
        }

        if ($this->containsAny($lower, $urgent)) {
            $priority = 'High';
            $rule = 'urgent_keywords';
            $reason = 'Urgent wording was detected and the request was placed higher in the queue.';
        }

        return compact('category', 'priority', 'rule', 'reason');
    }

    private function containsAny(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (str_contains($text, $word)) {
                return true;
            }
        }

        return false;
    }
}
