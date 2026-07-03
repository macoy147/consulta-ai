<?php

namespace App\Http\Controllers;

use App\Models\ActionPlan;
use App\Models\ActionPlanItem;
use App\Models\CaseNote;
use App\Models\ConsultationCase;
use App\Models\Referral;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CaseWorkflowService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeanController extends Controller
{
    public function __construct(
        private readonly CaseWorkflowService $cases,
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    public function dashboard()
    {
        $base = $this->caseQuery();

        return view('dean.dashboard', [
            'activeCases' => (clone $base)->whereNotIn('case_status', ['closed', 'cancelled'])->count(),
            'urgentCases' => (clone $base)->whereIn('priority', ['High', 'Urgent'])->whereNotIn('case_status', ['closed', 'cancelled'])->count(),
            'pendingReferrals' => $this->referralQuery()->where('status', 'pending')->count(),
            'closedThisMonth' => (clone $base)->where('case_status', 'closed')->whereMonth('closed_at', now()->month)->whereYear('closed_at', now()->year)->count(),
            'recentCases' => (clone $base)->with(['student', 'request', 'category'])->latest()->take(6)->get(),
            'recentReferrals' => $this->referralQuery()->with(['consultationCase.student', 'referredBy'])->latest('referred_at')->take(5)->get(),
        ]);
    }

    public function cases(Request $request)
    {
        $query = $this->caseQuery()->with(['student', 'request', 'category']);
        $this->applyCaseFilters($query, $request);

        return view('dean.cases.index', ['cases' => $query->latest()->paginate(12)->withQueryString()]);
    }

    public function showCase(ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);

        return view('dean.cases.show', [
            'caseItem' => $consultationCase->load([
                'student',
                'request.studyLoadItem.classOffering.subject',
                'request.triageLog.reviewer',
                'category',
                'assignedUser',
                'notes' => fn ($query) => $query->whereIn('visibility_scope', ['case_team', 'dean_only'])->with('author'),
                'actionPlans.items',
                'referrals.targetUser',
                'statusHistory',
                'appointments',
            ]),
            'guidanceUsers' => User::where('role', User::ROLE_GUIDANCE_SAO)->where('account_status', 'active')->orderBy('name')->get(),
        ]);
    }

    public function addDecision(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $validated = $request->validate([
            'decision_title' => ['required', 'string', 'max:255'],
            'decision_note' => ['required', 'string', 'min:20', 'max:5000'],
            'case_status' => ['required', Rule::in(['assigned', 'action_plan_active', 'follow_up', 'resolved'])],
        ]);

        CaseNote::create([
            'consultation_case_id' => $consultationCase->id,
            'author_user_id' => Auth::id(),
            'note_type' => 'dean_review',
            'visibility_scope' => 'dean_only',
            'title' => $validated['decision_title'],
            'content' => $validated['decision_note'],
            'is_locked' => true,
            'locked_at' => now(),
        ]);

        $this->cases->changeStatus($consultationCase, $validated['case_status'], Auth::user(), 'Dean decision recorded.');
        $this->notifications->send($consultationCase->student_id, 'Academic case updated', "Case {$consultationCase->case_number} received a Dean-level update.", 'case', route('student.requests.show', $consultationCase->request));

        return back()->with('success', 'Dean decision recorded.');
    }

    public function createActionPlan(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'string', 'min:20', 'max:3000'],
            'items' => ['nullable', 'string', 'max:3000'],
            'target_completion_date' => ['nullable', 'date', 'after_or_equal:today'],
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

            $this->cases->changeStatus($consultationCase, 'action_plan_active', Auth::user(), 'Dean action plan issued.');
            $this->notifications->send($consultationCase->student_id, 'Action plan available', 'A Dean-level action plan is ready for your acknowledgment.', 'case', route('student.requests.show', $consultationCase->request));
        });

        return back()->with('success', 'Action plan created.');
    }

    public function referToGuidance(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $validated = $request->validate([
            'target_user_id' => ['nullable', 'exists:users,id'],
            'target_office_type' => ['required', Rule::in(['guidance', 'student_affairs'])],
            'referral_reason' => ['required', 'string', 'min:10', 'max:1000'],
            'minimum_necessary_summary' => ['required', 'string', 'min:10', 'max:3000'],
            'urgency' => ['required', Rule::in(['routine', 'priority', 'urgent', 'emergency'])],
            'consent_status' => ['required', Rule::in(['not_required', 'pending', 'granted', 'declined', 'emergency_exception'])],
            'consent_exception_reason' => ['nullable', 'required_if:consent_status,emergency_exception', 'string', 'max:1000'],
        ]);

        $this->cases->refer($consultationCase, Auth::user(), [
            ...$validated,
            'target_role' => User::ROLE_GUIDANCE_SAO,
            'consent_required' => $validated['consent_status'] !== 'not_required',
        ]);

        return back()->with('success', 'Case referred to the selected support office.');
    }

    public function referrals(Request $request)
    {
        $query = $this->referralQuery()->with(['consultationCase.student', 'referredBy']);
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return view('dean.referrals.index', ['referrals' => $query->latest('referred_at')->paginate(12)->withQueryString()]);
    }

    public function showReferral(Referral $referral)
    {
        $this->authorizeReferral($referral);

        return view('dean.referrals.show', ['referral' => $referral->load(['consultationCase.student', 'consultationCase.request', 'referredBy'])]);
    }

    public function acceptReferral(Referral $referral)
    {
        $this->authorizeReferral($referral);
        $this->cases->acceptReferral($referral, Auth::user());

        return redirect()->route('dean.cases.show', $referral->consultationCase)->with('success', 'Referral accepted and assigned to you.');
    }

    public function closeCase(Request $request, ConsultationCase $consultationCase)
    {
        $this->authorizeCase($consultationCase);
        $validated = $request->validate(['closure_summary' => ['required', 'string', 'min:20', 'max:3000']]);
        $this->cases->close($consultationCase, Auth::user(), $validated['closure_summary']);

        return redirect()->route('dean.cases.index')->with('success', 'Dean-level case closed.');
    }

    public function reports()
    {
        return view('dean.reports', ['summary' => $this->reportSummary()]);
    }

    public function exportReport(): StreamedResponse
    {
        $this->audit->record('export', 'dean_case_report_exported', ConsultationCase::class, Auth::user());

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Case Number', 'Category', 'Priority', 'Status', 'Opened', 'Closed']);
            $this->caseQuery()->with('category')->orderBy('opened_at')->each(function (ConsultationCase $case) use ($handle) {
                fputcsv($handle, [
                    $case->case_number,
                    $case->category?->name ?? 'Uncategorized',
                    $case->priority,
                    $case->case_status,
                    $case->opened_at?->toDateTimeString(),
                    $case->closed_at?->toDateTimeString(),
                ]);
            });
            fclose($handle);
        }, 'consulta-dean-case-report-'.today()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function caseQuery()
    {
        return ConsultationCase::where('assigned_role', User::ROLE_DEAN)
            ->where(fn ($query) => $query->where('assigned_user_id', Auth::id())->orWhereNull('assigned_user_id'));
    }

    private function referralQuery()
    {
        return Referral::where('target_role', User::ROLE_DEAN)
            ->where(fn ($query) => $query->where('target_user_id', Auth::id())->orWhereNull('target_user_id'));
    }

    private function authorizeCase(ConsultationCase $case): void
    {
        abort_unless($case->assigned_role === User::ROLE_DEAN && in_array($case->assigned_user_id, [null, Auth::id()], true), 403);
    }

    private function authorizeReferral(Referral $referral): void
    {
        abort_unless($referral->target_role === User::ROLE_DEAN && in_array($referral->target_user_id, [null, Auth::id()], true), 403);
    }

    private function applyCaseFilters($query, Request $request): void
    {
        foreach (['case_status', 'priority'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->string($filter));
            }
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($q) => $q->where('case_number', 'like', "%{$search}%")->orWhereHas('student', fn ($student) => $student->where('name', 'like', "%{$search}%")));
        }
    }

    private function reportSummary(): array
    {
        $base = $this->caseQuery();

        return [
            'total' => (clone $base)->count(),
            'open' => (clone $base)->whereNotIn('case_status', ['closed', 'cancelled'])->count(),
            'closed' => (clone $base)->where('case_status', 'closed')->count(),
            'urgent' => (clone $base)->whereIn('priority', ['High', 'Urgent'])->count(),
            'byStatus' => (clone $base)->selectRaw('case_status, COUNT(*) as total')->groupBy('case_status')->orderByDesc('total')->get(),
            'byCategory' => (clone $base)->leftJoin('concern_categories', 'consultation_cases.concern_category_id', '=', 'concern_categories.id')->selectRaw('COALESCE(concern_categories.name, ?) as label, COUNT(*) as total', ['Uncategorized'])->groupBy('label')->orderByDesc('total')->get(),
        ];
    }
}
