<?php

namespace App\Http\Controllers;

use App\Models\ActionPlan;
use App\Models\ActionPlanItem;
use App\Models\CaseNote;
use App\Models\ConsultationCase;
use App\Models\FollowUp;
use App\Models\Referral;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CaseWorkflowService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GuidanceController extends Controller
{
    public function __construct(
        private readonly CaseWorkflowService $cases,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    public function dashboard()
    {
        $base = $this->caseQuery();

        return view('guidance.dashboard', [
            'activeCases' => (clone $base)->whereNotIn('case_status', ['closed', 'cancelled'])->count(),
            'urgentCases' => (clone $base)->whereIn('priority', ['High', 'Urgent'])->whereNotIn('case_status', ['closed', 'cancelled'])->count(),
            'pendingReferrals' => $this->referralQuery()->where('status', 'pending')->count(),
            'followUpsDue' => FollowUp::whereHas('consultationCase', fn ($query) => $query
                ->where('assigned_role', User::ROLE_GUIDANCE_SAO)
                ->where('assigned_user_id', Auth::id()))
                ->where('status', 'scheduled')
                ->where('scheduled_at', '<=', now()->addDays(7))
                ->count(),
            'recentCases' => (clone $base)->with(['student', 'request', 'category'])->latest()->take(6)->get(),
            'recentReferrals' => $this->referralQuery()->with(['consultationCase.student', 'referredBy'])->latest('referred_at')->take(5)->get(),
        ]);
    }

    public function cases(Request $request)
    {
        $query = $this->caseQuery()->with(['student', 'request', 'category']);
        foreach (['case_status', 'priority'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->string($filter));
            }
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($q) => $q->where('case_number', 'like', "%{$search}%")->orWhereHas('student', fn ($student) => $student->where('name', 'like', "%{$search}%")));
        }

        return view('guidance.cases.index', ['cases' => $query->latest()->paginate(12)->withQueryString()]);
    }

    public function showCase(ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $scope = $this->noteVisibilityScope();

        $this->audit->record('privacy', 'restricted_case_viewed', $consultationCase, Auth::user(), null, ['office_type' => Auth::user()->office_type]);

        return view('guidance.cases.show', [
            'caseItem' => $consultationCase->load([
                'student',
                'request.triageLog.reviewer',
                'category',
                'notes' => fn ($query) => $query->whereIn('visibility_scope', ['case_team', $scope])->with('author'),
                'actionPlans.items',
                'followUps',
                'referrals.targetUser',
                'statusHistory',
            ]),
            'noteScope' => $scope,
        ]);
    }

    public function addNote(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'min:20', 'max:8000'],
            'case_status' => ['required', Rule::in(['assigned', 'in_consultation', 'action_plan_active', 'follow_up', 'resolved'])],
        ]);

        $officeType = Auth::user()->office_type ?: 'guidance';
        $scope = $this->noteVisibilityScope();

        CaseNote::create([
            'consultation_case_id' => $consultationCase->id,
            'author_user_id' => Auth::id(),
            'owner_office_type' => $officeType,
            'note_type' => $officeType === 'student_affairs' ? 'sao_welfare' : 'guidance_confidential',
            'visibility_scope' => $scope,
            'title' => $validated['title'],
            'content' => $validated['content'],
            'is_locked' => true,
            'locked_at' => now(),
        ]);

        $this->cases->changeStatus($consultationCase, $validated['case_status'], Auth::user(), 'Restricted office note recorded.');
        $this->audit->record('privacy', 'restricted_case_note_created', $consultationCase, Auth::user(), null, ['visibility_scope' => $scope]);

        return back()->with('success', 'Restricted case note securely recorded.');
    }

    public function createPlan(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'string', 'min:20', 'max:3000'],
            'items' => ['nullable', 'string', 'max:3000'],
            'target_completion_date' => ['nullable', 'date', 'after_or_equal:today'],
            'follow_up_at' => ['nullable', 'date', 'after:today'],
        ]);

        DB::transaction(function () use ($validated, $consultationCase) {
            $plan = ActionPlan::create([
                'consultation_case_id' => $consultationCase->id,
                'created_by' => Auth::id(),
                'title' => $validated['title'],
                'summary' => $validated['summary'],
                'status' => 'active',
                'starts_on' => today(),
                'target_completion_date' => $validated['target_completion_date'] ?? null,
            ]);

            collect(preg_split('/\r\n|\r|\n/', $validated['items'] ?? ''))
                ->map(fn ($line) => trim($line))
                ->filter()
                ->values()
                ->each(fn ($line, $index) => ActionPlanItem::create([
                    'action_plan_id' => $plan->id,
                    'description' => $line,
                    'assigned_to_user_id' => $consultationCase->student_id,
                    'due_date' => $validated['target_completion_date'] ?? null,
                    'sort_order' => $index + 1,
                ]));

            if (! empty($validated['follow_up_at'])) {
                FollowUp::create([
                    'consultation_case_id' => $consultationCase->id,
                    'action_plan_id' => $plan->id,
                    'scheduled_at' => Carbon::parse($validated['follow_up_at']),
                    'handled_by' => Auth::id(),
                    'status' => 'scheduled',
                ]);
            }

            $this->cases->changeStatus($consultationCase, 'action_plan_active', Auth::user(), 'Support action plan created.');
            $this->notifications->send($consultationCase->student_id, 'Support action plan available', 'An authorized action plan is ready for your acknowledgment.', 'case', route('student.requests.show', $consultationCase->request));
        });

        return back()->with('success', 'Action plan and follow-up schedule saved.');
    }

    public function updateFollowUp(Request $request, FollowUp $followUp)
    {
        $this->authorizeCase($followUp->consultationCase()->firstOrFail());
        $validated = $request->validate([
            'progress_notes' => ['required', 'string', 'min:10', 'max:3000'],
            'outcome' => ['required', Rule::in(['progressing', 'needs_more_support', 'no_response', 'resolved', 'reopen', 'refer'])],
            'next_follow_up_at' => ['nullable', 'date', 'after:today'],
        ]);

        $followUp->update([
            'conducted_at' => now(),
            'progress_notes' => $validated['progress_notes'],
            'outcome' => $validated['outcome'],
            'next_follow_up_at' => $validated['next_follow_up_at'] ?? null,
            'status' => 'completed',
        ]);

        $this->audit->record('case', 'follow_up_completed', $followUp, Auth::user(), null, ['outcome' => $validated['outcome']]);

        return back()->with('success', 'Follow-up outcome recorded.');
    }

    public function referrals(Request $request)
    {
        $query = $this->referralQuery()->with(['consultationCase.student', 'referredBy']);
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return view('guidance.referrals.index', ['referrals' => $query->latest('referred_at')->paginate(12)->withQueryString()]);
    }

    public function showReferral(Referral $referral)
    {
        $this->authorizeReferral($referral);

        return view('guidance.referrals.show', ['referral' => $referral->load(['consultationCase.student', 'consultationCase.request', 'referredBy'])]);
    }

    public function acceptReferral(Referral $referral)
    {
        $this->authorizeReferral($referral);
        $this->cases->acceptReferral($referral, Auth::user());

        return redirect()->route('guidance.cases.show', $referral->consultationCase)->with('success', 'Referral accepted with restricted case access.');
    }

    public function returnReferral(Request $request, Referral $referral)
    {
        $this->authorizeReferral($referral);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']]);
        $referral->update(['status' => 'returned']);
        $this->notifications->send($referral->referred_by, 'Referral returned', "Referral {$referral->referral_number} was returned: {$validated['reason']}", 'referral');
        $this->audit->record('referral', 'referral_returned', $referral, Auth::user(), null, ['status' => 'returned'], $validated['reason']);

        return redirect()->route('guidance.referrals.index')->with('success', 'Referral returned with a reason.');
    }

    public function closeCase(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $validated = $request->validate(['closure_summary' => ['required', 'string', 'min:20', 'max:3000']]);
        $this->cases->close($consultationCase, Auth::user(), $validated['closure_summary']);

        return redirect()->route('guidance.cases.index')->with('success', 'Restricted case closed.');
    }

    public function reports()
    {
        $base = $this->caseQuery();
        $summary = [
            'total' => (clone $base)->count(),
            'open' => (clone $base)->whereNotIn('case_status', ['closed', 'cancelled'])->count(),
            'closed' => (clone $base)->where('case_status', 'closed')->count(),
            'urgent' => (clone $base)->whereIn('priority', ['High', 'Urgent'])->count(),
            'byStatus' => (clone $base)->selectRaw('case_status, COUNT(*) as total')->groupBy('case_status')->orderByDesc('total')->get(),
        ];

        return view('guidance.reports', compact('summary'));
    }

    public function exportReport(): StreamedResponse
    {
        $this->audit->record('export', 'guidance_case_report_exported', ConsultationCase::class, Auth::user());

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Case Number', 'Priority', 'Status', 'Opened', 'Closed']);
            $this->caseQuery()->orderBy('opened_at')->each(function (ConsultationCase $case) use ($handle) {
                fputcsv($handle, [$case->case_number, $case->priority, $case->case_status, $case->opened_at?->toDateTimeString(), $case->closed_at?->toDateTimeString()]);
            });
            fclose($handle);
        }, 'consulta-support-case-report-'.today()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function caseQuery()
    {
        $user = Auth::user();

        return ConsultationCase::where('assigned_role', User::ROLE_GUIDANCE_SAO)
            ->where(function ($query) use ($user) {
                $query->where('assigned_user_id', $user->id)
                    ->orWhere(function ($unassigned) use ($user) {
                        $unassigned->whereNull('assigned_user_id')
                            ->whereHas('referrals', fn ($referrals) => $referrals
                                ->where('target_role', User::ROLE_GUIDANCE_SAO)
                                ->where('target_office_type', $user->office_type)
                                ->whereIn('status', ['pending', 'accepted']));
                    });
            });
    }

    private function referralQuery()
    {
        $user = Auth::user();

        return Referral::where('target_role', User::ROLE_GUIDANCE_SAO)
            ->where(fn ($query) => $query->where('target_user_id', $user->id)->orWhereNull('target_user_id'))
            ->when($user->office_type, fn ($query) => $query->where(fn ($office) => $office
                ->where('target_office_type', $user->office_type)
                ->orWhereNull('target_office_type')));
    }

    private function authorizeCase(ConsultationCase $case): void
    {
        $user = Auth::user();
        $unassignedOfficeMatch = $case->assigned_user_id === null && $case->referrals()
            ->where('target_role', User::ROLE_GUIDANCE_SAO)
            ->where('target_office_type', $user->office_type)
            ->whereIn('status', ['pending', 'accepted'])
            ->exists();

        abort_unless(
            $case->assigned_role === User::ROLE_GUIDANCE_SAO
            && ($case->assigned_user_id === $user->id || $unassignedOfficeMatch),
            403
        );
    }

    private function authorizeReferral(Referral $referral): void
    {
        $user = Auth::user();
        $officeMatches = ! $referral->target_office_type || ! $user->office_type || $referral->target_office_type === $user->office_type;
        abort_unless($referral->target_role === User::ROLE_GUIDANCE_SAO && in_array($referral->target_user_id, [null, $user->id], true) && $officeMatches, 403);
    }

    private function noteVisibilityScope(): string
    {
        return Auth::user()->office_type === 'student_affairs' ? 'sao_only' : 'guidance_only';
    }
}
