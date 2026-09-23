<?php

namespace App\Http\Controllers;

use App\Models\{AcademicTerm, IntakeRoute, StudentAdviserAssignment, User};
use App\Services\StudentAdviserAssignmentService;
use App\Support\SchoolTime;
use Illuminate\Http\{RedirectResponse, Request, Response};
use Illuminate\Support\Facades\Validator;

class StudentAdviserController extends Controller
{
    public function index(Request $request): Response
    {
        $validator = Validator::make($request->query(), [
            'term_id' => ['nullable', 'integer', 'min:1'],
            'student_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        abort_if($validator->fails(), 422, 'Choose valid student and term filters.');
        $filters = $validator->validated();
        $terms = AcademicTerm::orderByDesc('start_date')->orderByDesc('id')->get();
        $today = SchoolTime::today()->toDateString();
        $currentTerms = $terms->filter(fn ($term) => $term->is_active
            && $term->start_date->toDateString() <= $today && $term->end_date->toDateString() >= $today);
        $termId = $filters['term_id'] ?? ($currentTerms->count() === 1 ? $currentTerms->first()->id : $terms->first()?->id);
        $term = $termId ? $terms->firstWhere('id', (int) $termId) : null;
        abort_if($termId && ! $term, 404);
        $student = isset($filters['student_id']) ? User::withTrashed()->findOrFail($filters['student_id']) : null;
        $assignment = $student && $term ? StudentAdviserAssignment::with(['faculty', 'updatedBy'])
            ->where('student_user_id', $student->id)->where('academic_term_id', $term->id)->first() : null;
        abort_if($student && ! $student->isStudent() && ! $assignment, 404);
        $search = trim($filters['search'] ?? '');
        $rows = StudentAdviserAssignment::with(['student', 'faculty', 'term'])
            ->when($term, fn ($query) => $query->where('academic_term_id', $term->id))
            ->when($search !== '', fn ($query) => $query->whereHas('student', fn ($query) => $query
                ->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('institutional_id', 'like', '%'.$search.'%'))))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(12)->withQueryString();

        return response()->view('proposal.student-advisers', [
            'terms' => $terms, 'term' => $term, 'student' => $student, 'assignment' => $assignment,
            'rows' => $rows, 'search' => $search,
            'students' => User::where('role', User::ROLE_STUDENT)->where('account_status', 'active')->orderBy('name')->get(),
            'faculty' => User::where('role', User::ROLE_FACULTY)->where('account_status', 'active')->orderBy('name')->get(),
            'canEdit' => $term && $currentTerms->count() === 1 && $currentTerms->first()->id === $term->id,
            'studentAvailable' => $student && $student->isStudent() && ! $student->trashed() && $student->account_status === 'active',
            'channelEnabled' => (bool) IntakeRoute::where('route_code', 'faculty_adviser')
                ->whereIn('mode', ['assigned', 'single_eligible'])->exists(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function save(Request $request, string $student, AcademicTerm $term, StudentAdviserAssignmentService $service): RedirectResponse
    {
        $selected = User::withTrashed()->findOrFail($student);
        // Routing identities come exclusively from the URL; reject forged identity fields instead of silently dropping them.
        $request->validate(['student_user_id' => ['prohibited'], 'academic_term_id' => ['prohibited'], 'updated_by' => ['prohibited']]);
        $service->save($selected, $term, $request->only(['mode', 'faculty_user_id', 'revision']), $request->user());

        return redirect()->route('admin.advisers.index', ['student_id' => $selected->id, 'term_id' => $term->id])
            ->with('success', 'Student adviser saved.');
    }
}
