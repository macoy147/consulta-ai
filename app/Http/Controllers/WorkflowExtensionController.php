<?php

namespace App\Http\Controllers;

use App\Models\CaseNote;
use App\Models\CaseEvent;
use App\Models\AppointmentSchedule;
use App\Models\ConsultationCase;
use App\Models\Referral;
use App\Models\User;
use App\Support\CaseAccess;
use App\Services\CaseLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class WorkflowExtensionController extends Controller
{
    public function __construct(private readonly CaseLifecycleService $lifecycle) {}

    public function cases(Request $request)
    {
        $user = Auth::user();
        $query = CaseAccess::scopeCases(ConsultationCase::query(), $user)->with(['request.triageLog', 'student', 'assignedUser']);

        if ($request->filled('status')) {
            $query->where('case_status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('case_number', 'like', "%{$search}%")
                    ->orWhereHas('request', fn ($request) => $request->where('request_number', 'like', "%{$search}%"))
                    ->orWhereHas('student', fn ($student) => $student->where('name', 'like', "%{$search}%"));
            });
        }

        if ($user->isStudent()) {
            $query->latest('opened_at');
        } else {
            $query->orderByRaw("CASE WHEN case_status IN ('resolved', 'closed', 'rejected', 'cancelled') THEN 1 ELSE 0 END")
                ->orderByRaw("CASE COALESCE(priority, (SELECT suggested_priority FROM ai_assessments WHERE consultation_request_id = consultation_cases.consultation_request_id)) WHEN 'Urgent' THEN 0 WHEN 'High' THEN 1 WHEN 'Normal' THEN 2 ELSE 3 END")
                ->oldest('opened_at')->orderBy('id');
        }

        return view('proposal.cases', [
            'cases' => $query->get(),
            'roleLabel' => $user->roleLabel(),
        ]);
    }

    public function showCase(ConsultationCase $consultationCase)
    {
        $user = Auth::user();
        abort_unless(CaseAccess::canView($consultationCase, $user), 403);
        $canViewFull = CaseAccess::canViewFull($consultationCase, $user);
        $consultationCase->load(['student', 'assignedUser', 'notes' => fn ($notes) => CaseAccess::scopeNotes($notes->getQuery(), $consultationCase, $user)->with('author'),
            'referrals' => function ($referrals) use ($user) {
                if (! $user->isStudent()) {
                    CaseAccess::scopeReferrals($referrals->getQuery(), $user);
                }
                $referrals->with(['referredBy', 'targetUser']);
            }]);
        if ($canViewFull) {
            $consultationCase->load(['request.student', 'request.faculty', 'request.studyLoadItem.classOffering.subject', 'appointment', 'appointments.faculty']);
        } else {
            $consultationCase->setRelation('request', null);
            $consultationCase->setRelation('appointment', null);
            $consultationCase->setRelation('appointments', collect());
            $consultationCase->resolution_summary = null;
        }

        $events = $canViewFull ? CaseEvent::where('consultation_case_id', $consultationCase->id)->with('actor')
            ->when($user->isStudent(), fn ($q) => $q->where('visibility_scope', 'student_visible'))
            ->orderByDesc('occurred_at')->orderByDesc('id')->get() : collect();
        if ($user->isStudent()) {
            $events->each(function ($event) {
                $event->reason = null;
                $event->metadata = array_intersect_key($event->metadata ?? [], array_flip(['previous_schedule', 'new_schedule', 'schedule_timezone']));
            });
        }
        $canProposeFollowUp = $canViewFull && $user->isFaculty() && CaseAccess::canManage($consultationCase, $user)
            && $consultationCase->assigned_role === User::ROLE_FACULTY
            && (int) $consultationCase->assigned_user_id === (int) $user->id
            && (int) $consultationCase->request?->assigned_faculty_id === (int) $user->id
            && $consultationCase->request?->reviewed_at
            && !in_array($consultationCase->case_status, CaseLifecycleService::TERMINAL_CASES, true)
            && in_array($consultationCase->appointment?->status, ['completed', 'no_show', 'cancelled'], true)
            && (int) $consultationCase->appointment?->provider_user_id === (int) $user->id
            && !$consultationCase->request->clarificationRounds()->where('status', 'awaiting_response')->exists()
            && !$consultationCase->appointments->contains(fn ($meeting) => in_array($meeting->status, CaseLifecycleService::ACTIVE_APPOINTMENTS, true));

        $followUpCandidates = collect();
        $followUpDate = null;
        $followUpDateError = null;
        $followUpMinimumDate = null;
        $followUpMaximumDate = null;
        if ($canProposeFollowUp) {
            $policy = app(\App\Services\SchedulingPolicyService::class)->current();
            $followUpMinimumDate = \App\Support\SchoolTime::today()->toDateString();
            $followUpMaximumDate = \App\Support\SchoolTime::today()->addDays($policy->appointment_suggestion_days)->toDateString();
            $selectedDate = request()->query('follow_up_date');
            if ($selectedDate !== null && !is_string($selectedDate)) {
                $followUpDateError = 'Choose a valid follow-up date.';
            } else {
                $followUpDate = $selectedDate === '' ? null : $selectedDate;
                try {
                    // An exact day is selected before the service applies its visible limit.
                    $followUpCandidates = app(\App\Services\SmartSchedulingService::class)
                        ->recommendFollowUpSlots($consultationCase->request, $followUpDate === null ? 8 : 96, $followUpDate);
                } catch (ValidationException $exception) {
                    $followUpDateError = $exception->errors()['follow_up_date'][0] ?? 'Choose a valid follow-up date.';
                }
            }
        }

        $transcriptionAppointments = config('session_transcription.enabled') && $user->isFaculty()
            ? app(\App\Services\SessionTranscriptionAccess::class)->appointments($consultationCase, $user) : collect();

        return view('proposal.case-show', [
            'case' => $consultationCase,
            'caseEvents' => $events,
            'actionPlans' => $canViewFull ? app(\App\Services\ActionPlanService::class)->forCase($consultationCase, $user) : [],
            'officeWork' => app(\App\Services\OfficeRecordService::class)->forCase($consultationCase, $user),
            'roleLabel' => $user->roleLabel(),
            'canViewFull' => $canViewFull,
            'guidanceIntakeReview' => $canViewFull ? app(\App\Services\GuidanceIntakeReviewService::class)->forCase($consultationCase, $user) : null,
            'deanIntakeReview' => $canViewFull ? app(\App\Services\DeanIntakeReviewService::class)->forCase($consultationCase, $user) : null,
            'canWrite' => CaseAccess::canManage($consultationCase, $user),
            'canDocument' => CaseAccess::canDocument($consultationCase, $user),
            'canProposeFollowUp' => (bool) $canProposeFollowUp,
            'transcriptionAppointments' => $transcriptionAppointments,
            'transcriptionAvailable' => $transcriptionAppointments->isNotEmpty() && app(\App\Services\SessionTranscriptionReader::class)->available(),
            'followUpCandidates' => $followUpCandidates,
            'followUpDate' => is_string($followUpDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $followUpDate) ? $followUpDate : null,
            'followUpDateError' => $followUpDateError,
            'followUpMinimumDate' => $followUpMinimumDate,
            'followUpMaximumDate' => $followUpMaximumDate,
            'recipients' => User::whereIn('role', [User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO])->where('account_status', 'active')->orderBy('role')->orderBy('name')->get(),
        ]);
    }

    public function storeNote(Request $request, ConsultationCase $consultationCase)
    {
        abort_unless(CaseAccess::canDocument($consultationCase, Auth::user()), 403);
        $data = $request->validate([
            'note_type' => ['required', Rule::in(['consultation', 'follow_up', 'intervention', 'resolution', 'general'])],
            'visibility_scope' => ['required', Rule::in(['case_team', 'student_visible', 'restricted'])],
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        $this->lifecycle->withLockedCase($consultationCase, function ($record, $case) use ($data) {
            abort_unless(CaseAccess::canDocument($case, Auth::user()), 403);
            $note = CaseNote::create($data + ['consultation_case_id'=>$case->id, 'author_user_id'=>Auth::id()]);
            app(\App\Services\AuditService::class)->log('note.created', Auth::user(), $note, ['visibility_scope'=>$note->visibility_scope]);
        });

        return back()->with('success', 'Consultation documentation saved to the case record.');
    }

    public function updateCase(Request $request, ConsultationCase $consultationCase)
    {
        abort_unless(CaseAccess::canManage($consultationCase, Auth::user()), 403);
        $data = $request->validate([
            'case_status' => ['required', Rule::in(['open', 'in_progress', 'awaiting_student', 'scheduled', 'appointment_confirmed', 'reschedule_requested', 'referred', 'resolved', 'closed', 'rejected'])],
            'resolution_summary' => ['nullable', 'string', 'max:5000'],
            'appointment_revision' => ['required', 'integer', 'min:0'],
            'current_appointment_id' => ['required', 'integer', 'min:0'],
        ], ['appointment_revision.*' => 'This appointment has changed. Refresh the page and try again.']);

        $this->lifecycle->updateCase($consultationCase, Auth::user(), $data['case_status'], $data['resolution_summary'] ?? null, (int) $data['appointment_revision'], (int) $data['current_appointment_id']);
        return back()->with('success', 'Case status updated.');
    }

    public function reopen(Request $request, ConsultationCase $consultationCase)
    {
        abort_unless(CaseAccess::canManage($consultationCase, Auth::user()), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000'],
            'appointment_revision' => ['required', 'integer', 'min:0'], 'current_appointment_id' => ['required', 'integer', 'min:0']]);
        $this->lifecycle->reopen($consultationCase, Auth::user(), $data['reason'], (int) $data['appointment_revision'], (int) $data['current_appointment_id']);
        return back()->with('success', 'Case reopened for follow-up.');
    }

    public function proposeFollowUp(Request $request, ConsultationCase $consultationCase)
    {
        abort_unless(Auth::user()->isFaculty() && CaseAccess::canManage($consultationCase, Auth::user()), 403);
        $data = $request->validate([
            'candidate_key' => ['required', 'string', 'max:100'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'appointment_revision' => ['required', 'integer', 'min:1'],
            'current_appointment_id' => ['required', 'integer', 'min:1'],
        ]);
        app(\App\Services\SmartSchedulingService::class)->proposeFollowUp($consultationCase, $data['candidate_key'], Auth::user(),
            $data['reason'], (int) $data['appointment_revision'], (int) $data['current_appointment_id']);
        return redirect()->route('faculty.cases.show', $consultationCase)->with('success', 'Follow-up appointment proposed. Student confirmation is pending.');
    }

    public function attendance(Request $request, AppointmentSchedule $appointment)
    {
        abort_unless($appointment->provider_user_id === Auth::id() && CaseAccess::canManage($appointment->consultationCase, Auth::user()), 403);
        $data = $request->validate(['outcome' => ['required', Rule::in(['completed', 'no_show'])], 'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'appointment_revision' => ['required', 'integer', 'min:1']], ['appointment_revision.*' => 'This appointment has changed. Refresh the page and try again.']);
        $this->lifecycle->attendance($appointment, Auth::user(), $data['outcome'], $data['reason'], (int) $data['appointment_revision']);
        return back()->with('success', 'Attendance recorded.');
    }

    public function referrals(Request $request)
    {
        $user = Auth::user();
        $query = CaseAccess::scopeReferrals(Referral::query(), $user)->with(['consultationCase.student', 'referredBy', 'targetUser']);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        return view('proposal.referrals', [
            'referrals' => $query->latest('referred_at')->get(),
            'roleLabel' => $user->roleLabel(),
            'canCreate' => $user->isFaculty() || $user->isDean() || $user->isGuidanceSao(),
        ]);
    }

    public function storeReferral(Request $request, ConsultationCase $consultationCase)
    {
        abort_unless(CaseAccess::canManage($consultationCase, Auth::user()), 403);
        $data = $request->validate([
            'target_role' => ['required', Rule::in([User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO])],
            'target_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', $request->input('target_role'))->where('account_status', 'active')->whereNull('deleted_at')],
            'target_office' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'minimum_necessary_summary' => ['required', 'string', 'min:5', 'max:3000'],
            'safety_exception' => ['sometimes', 'boolean'],
            'safety_reason' => ['nullable', 'string', 'max:1000'],
            'safety_procedure' => ['nullable', 'string', 'max:255'],
            'assessment_revision' => ['nullable', 'string', 'size:64'],
        ]);

        $this->lifecycle->withLockedCase($consultationCase, function ($record, $case, $appointment, $participants) use ($data) {
            $actor = $participants->get(Auth::id());
            $recipient = $participants->get((int) $data['target_user_id']);
            abort_unless($actor && ! $actor->trashed() && $actor->account_status === 'active' && CaseAccess::canManage($case, $actor), 403);
            abort_unless($recipient && ! $recipient->trashed() && $recipient->account_status === 'active' && $recipient->role === $data['target_role'], 422, 'The referral recipient changed. Refresh the page.');
            $this->lifecycle->assertOpen($case);
            $before = $this->lifecycle->snapshot($record, $case, $appointment);
            $reference = 'RF-'.Str::ulid();
            if (! empty($data['safety_exception'])) {
                $disposition = app(\App\Services\HitlReviewService::class)->safetyDisposition($record, $case, $actor, $data,
                    ['referral_number' => $reference, 'target_role' => $data['target_role'], 'target_user_id' => $recipient->id]);
                $this->lifecycle->record($record, $case, $appointment, $actor, 'safety_exception_recorded', 'Immediate safety handoff authorized', $before,
                    metadata: ['hitl_record_id' => $disposition->id]);
            } else {
                app(\App\Services\HitlReviewService::class)->assertComplete($record, 'referral');
            }
            $referralData = array_diff_key($data, array_flip(['safety_exception', 'safety_reason', 'safety_procedure', 'assessment_revision']));
            $referral = Referral::create($referralData + ['referral_number' => $reference, 'consultation_case_id' => $case->id,
                'referred_by' => Auth::id(), 'status' => 'pending', 'referred_at' => now()]);
            if (! $appointment || ! in_array($appointment->status, CaseLifecycleService::ACTIVE_APPOINTMENTS, true)) {
                $case->update(['case_status' => 'referred']);
            }
            $this->lifecycle->record($record, $case, $appointment, Auth::user(), 'referral_created', 'Referral created', $before,
                metadata: ['referral_number' => $referral->referral_number]);
        }, [Auth::id(), (int) $data['target_user_id']]);

        return back()->with('success', 'Referral created.');
    }

    public function updateReferral(Request $request, Referral $referral)
    {
        $user = Auth::user();
        abort_unless(CaseAccess::canUpdateReferral($referral, $user), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['pending', 'accepted', 'in_progress', 'resolved', 'declined'])]]);
        $this->lifecycle->withLockedCase($referral->consultationCase, function ($record, $case, $appointment, $participants) use ($referral, $user, $data) {
            $user = $participants->get($user->id);
            abort_unless($user && ! $user->trashed() && $user->account_status === 'active', 403);
            $locked = Referral::query()->lockForUpdate()->findOrFail($referral->id);
            abort_unless(CaseAccess::canUpdateReferral($locked, $user), 403);
            $this->lifecycle->assertOpen($case);
            if (! in_array($data['status'], CaseAccess::referralStatuses($locked), true)) {
                throw ValidationException::withMessages(['status' => 'This referral status change is not available.']);
            }
            if ($locked->status === $data['status']) return;
            $pending = false;
            try {
                app(\App\Services\HitlReviewService::class)->assertComplete($record, 'status');
            } catch (ValidationException $error) {
                $pending = true;
                app(\App\Services\HitlReviewService::class)->acknowledgeSafetyHandoff($record, $locked, $user, $data['status']);
            }
            if (in_array($data['status'], ['resolved', 'declined'], true)
                && app(\App\Services\OfficeRecordService::class)->hasOutstandingForReferral($locked)) {
                throw ValidationException::withMessages(['status' => 'Complete or cancel outstanding office records before finishing this referral.']);
            }
            $before = $this->lifecycle->snapshot($record, $case, $appointment);
            $locked->update($data + [
                'target_user_id' => $locked->target_user_id ?? ($data['status'] !== 'pending' ? $user->id : null),
                'resolved_at' => in_array($data['status'], ['resolved', 'declined'], true) ? now() : null,
            ]);
            if ($case->case_status === 'referred' && ! $case->referrals()->whereIn('status', ['pending', 'accepted', 'in_progress'])->exists()) {
                $case->update(['case_status' => $pending ? 'open' : 'in_progress']);
            }
            $this->lifecycle->record($record, $case, $appointment, $user, 'referral_updated', 'Referral '.str_replace('_', ' ', $data['status']), $before,
                metadata: ['referral_number' => $locked->referral_number]);
        }, [$user->id]);

        return back()->with('success', 'Referral status updated.');
    }

    public function reports()
    {
        $user = Auth::user();
        $caseQuery = $user->isAdmin() ? ConsultationCase::query() : CaseAccess::scopeCases(ConsultationCase::query(), $user);

        $counts = [
            'requests' => (clone $caseQuery)->count(),
            'openCases' => (clone $caseQuery)->whereNotIn('case_status', CaseLifecycleService::TERMINAL_CASES)->count(),
            'resolvedCases' => (clone $caseQuery)->whereIn('case_status', ['resolved', 'closed'])->count(),
            'referrals' => ($user->isAdmin() ? Referral::query() : CaseAccess::scopeReferrals(Referral::query(), $user))->count(),
        ];

        return view('proposal.reports', [
            'counts' => $counts,
            'recentCases' => CaseAccess::scopeFullCases(ConsultationCase::query(), $user)->with(['request', 'student'])->latest('updated_at')->take(10)->get(),
            'roleLabel' => $user->roleLabel(),
        ]);
    }

}
