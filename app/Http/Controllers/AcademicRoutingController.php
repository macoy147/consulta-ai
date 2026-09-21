<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\ClassOffering;
use App\Models\ConsultationRequest;
use App\Models\FacultyAssignment;
use App\Models\StudyLoad;
use App\Models\StudyLoadItem;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AcademicRoutingController extends Controller
{
    private const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['offerings', 'terms', 'subjects', 'enrollments'])],
            'term_id' => ['nullable', 'integer', 'exists:academic_terms,id'],
            'search' => ['nullable', 'string', 'max:100'],
            'edit' => ['nullable', 'integer', 'min:1'],
        ]);
        $tab = $filters['tab'] ?? 'offerings';
        $terms = AcademicTerm::orderByDesc('is_active')->orderByDesc('start_date')->get();
        $termId = $filters['term_id'] ?? $terms->first()?->id;
        $editing = isset($filters['edit']) ? match ($tab) {
            'terms' => AcademicTerm::findOrFail($filters['edit']),
            'subjects' => Subject::findOrFail($filters['edit']),
            'enrollments' => StudyLoad::with(['student', 'term', 'items.classOffering.subject', 'items.classOffering.meetings'])->findOrFail($filters['edit']),
            default => ClassOffering::with(['subject', 'term', 'facultyAssignments.faculty', 'meetings'])->findOrFail($filters['edit']),
        } : null;
        if ($tab === 'enrollments' && $editing) {
            $termId = $editing->academic_term_id;
        }
        $search = $filters['search'] ?? '';
        $subjects = Subject::orderBy('subject_code')->get();
        $rows = match ($tab) {
            'terms' => AcademicTerm::orderByDesc('is_active')->orderByDesc('start_date')->paginate(12),
            'subjects' => Subject::when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('subject_code', 'like', '%'.$search.'%')->orWhere('subject_title', 'like', '%'.$search.'%')))
                ->orderBy('subject_code')->paginate(12),
            'enrollments' => StudyLoad::with(['student', 'term'])->withCount(['items as enrolled_items_count' => fn ($q) => $q->where('enrollment_status', 'enrolled')])
                ->when($termId, fn ($q) => $q->where('academic_term_id', $termId))
                ->when($search !== '', fn ($q) => $q->whereHas('student', fn ($q) => $q
                    ->where('name', 'like', '%'.$search.'%')->orWhere('institutional_id', 'like', '%'.$search.'%')))
                ->orderByDesc('updated_at')->paginate(12),
            default => ClassOffering::with(['subject', 'term', 'activeFacultyAssignment.faculty', 'meetings'])
                ->when($termId, fn ($q) => $q->where('academic_term_id', $termId))
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('edp_code', 'like', '%'.$search.'%')
                    ->orWhere('section_code', 'like', '%'.$search.'%')
                    ->orWhereHas('subject', fn ($q) => $q->where('subject_code', 'like', '%'.$search.'%')->orWhere('subject_title', 'like', '%'.$search.'%'))))
                ->orderBy('edp_code')->paginate(12),
        };

        return view('proposal.academic-routing', [
            'tab' => $tab, 'terms' => $terms, 'termId' => $termId, 'editing' => $editing,
            'subjects' => $subjects, 'rows' => $rows->withQueryString(), 'search' => $search,
            'faculty' => User::where('role', User::ROLE_FACULTY)->where('account_status', 'active')->orderBy('name')->get(),
            'students' => $tab === 'enrollments' ? User::where('role', User::ROLE_STUDENT)->where('account_status', 'active')->orderBy('name')->get() : collect(),
            'enrollmentTerm' => $tab === 'enrollments' ? $terms->firstWhere('id', $termId) : null,
            'enrollmentOfferings' => $tab === 'enrollments' ? ClassOffering::with(['subject', 'meetings'])->where('academic_term_id', $termId)
                ->where('status', 'active')->whereHas('subject', fn ($q) => $q->where('is_active', true))->orderBy('edp_code')->get() : collect(),
            'days' => self::DAYS,
            'identityLocked' => $editing && $tab === 'offerings' && StudyLoadItem::where('class_offering_id', $editing->id)->exists(),
            'subjectCodeLocked' => $editing && $tab === 'subjects' && ClassOffering::where('subject_id', $editing->id)->exists(),
            'termIdentityLocked' => $editing && $tab === 'terms' && $this->termHasRecords($editing),
        ]);
    }

    public function storeTerm(Request $request): RedirectResponse
    {
        return $this->saveTerm($request, new AcademicTerm);
    }

    public function storeEnrollment(Request $request): RedirectResponse
    {
        return $this->saveEnrollment($request, new StudyLoad);
    }

    public function updateEnrollment(Request $request, StudyLoad $enrollment): RedirectResponse
    {
        return $this->saveEnrollment($request, $enrollment);
    }

    private function saveEnrollment(Request $request, StudyLoad $enrollment): RedirectResponse
    {
        $data = $request->validate([
            'student_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', User::ROLE_STUDENT)
                ->where('account_status', 'active')->whereNull('deleted_at')],
            'academic_term_id' => ['required', 'integer', 'exists:academic_terms,id'],
            'program_code' => ['required', 'string', 'max:30'],
            'program_name' => ['required', 'string', 'max:255'],
            'year_level' => ['required', 'string', 'max:30'],
            'section_code' => ['nullable', 'string', 'max:30'],
            'source_reference' => ['required', 'string', 'max:255'],
            'verified' => ['required', 'accepted'],
            'class_offering_ids' => ['required', 'array', 'min:1', 'max:40'],
            'class_offering_ids.*' => ['required', 'integer', 'distinct', 'exists:class_offerings,id'],
        ]);

        DB::transaction(function () use ($enrollment, $data) {
            // A term lock serializes enrollment with offering changes; the student lock prevents duplicate creation.
            $term = AcademicTerm::whereKey($data['academic_term_id'])->lockForUpdate()->firstOrFail();
            if (! $term->is_active || $term->start_date->toDateString() > \App\Support\SchoolTime::today()->toDateString() || $term->end_date->toDateString() < \App\Support\SchoolTime::today()->toDateString()) {
                throw ValidationException::withMessages(['academic_term_id' => 'Choose the current active academic term.']);
            }
            $student = User::whereKey($data['student_user_id'])->where('role', User::ROLE_STUDENT)
                ->where('account_status', 'active')->lockForUpdate()->first();
            if (! $student) {
                throw ValidationException::withMessages(['student_user_id' => 'Choose an active student account.']);
            }
            $saved = $enrollment->exists ? StudyLoad::whereKey($enrollment->id)->lockForUpdate()->firstOrFail() : $enrollment;
            if ($saved->exists && ((int) $saved->student_user_id !== (int) $student->id || (int) $saved->academic_term_id !== (int) $term->id)) {
                throw ValidationException::withMessages(['student_user_id' => 'The student and term cannot change after enrollment is saved.']);
            }
            if (! $saved->exists && StudyLoad::where('student_user_id', $student->id)->where('academic_term_id', $term->id)->exists()) {
                throw ValidationException::withMessages(['student_user_id' => 'This student already has an enrollment for this term. Open its Edit action.']);
            }
            $ids = array_map('intval', $data['class_offering_ids']);
            $offerings = ClassOffering::whereIn('id', $ids)->where('academic_term_id', $term->id)->where('status', 'active')
                ->whereHas('subject', fn ($q) => $q->where('is_active', true))->orderBy('id')->lockForUpdate()->get();
            if ($offerings->count() !== count($ids)) {
                throw ValidationException::withMessages(['class_offering_ids' => 'Choose active classes from the selected academic term.']);
            }

            $saved->fill(collect($data)->only(['student_user_id', 'academic_term_id', 'program_code', 'program_name', 'year_level', 'section_code', 'source_reference'])->all());
            $saved->enrollment_status = 'officially_enrolled';
            $saved->verified_at = now();
            $saved->save();
            // Keep item IDs used by previous consultation requests, including classes no longer selected.
            $dropped = $saved->items()->where('enrollment_status','enrolled')->whereNotIn('class_offering_id', $ids)->update(['enrollment_status' => 'dropped']);
            foreach ($ids as $id) {
                StudyLoadItem::updateOrCreate(['study_load_id' => $saved->id, 'class_offering_id' => $id], ['enrollment_status' => 'enrolled']);
            }
            app(\App\Services\AuditService::class)->log('academic.enrollment_verified', auth()->user(), $saved, ['item_count'=>count($ids),'dropped_count'=>$dropped,'academic_term_id'=>$term->id]);
        }, 3);

        return redirect()->route('admin.academic.index', ['tab' => 'enrollments', 'term_id' => $data['academic_term_id'], 'edit' => $enrollment->id])
            ->with('success', 'Verified enrollment saved.');
    }

    public function updateTerm(Request $request, AcademicTerm $term): RedirectResponse
    {
        return $this->saveTerm($request, $term);
    }

    private function saveTerm(Request $request, AcademicTerm $term): RedirectResponse
    {
        $data = $request->validate([
            'term_name' => ['required', 'string', 'max:255'],
            'academic_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'semester' => ['required', Rule::in(['First Semester', 'Second Semester', 'Summer']),
                Rule::unique('academic_terms', 'semester')->where('academic_year', $request->input('academic_year'))->ignore($term->id)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
            'is_active' => ['required', 'boolean'],
        ]);
        [$startYear, $endYear] = explode('-', $data['academic_year']);
        if ((int) $endYear !== (int) $startYear + 1) {
            throw ValidationException::withMessages(['academic_year' => 'Use consecutive school years, for example 2026-2027.']);
        }

        DB::transaction(function () use ($term, $data) {
            // Serialize term changes so selecting a current term never leaves two active terms.
            $terms = AcademicTerm::orderBy('id')->lockForUpdate()->get();
            $saved = $term->exists ? $terms->firstWhere('id', $term->id) : $term;
            abort_unless($saved, 404);
            if ($saved->exists && $this->termHasRecords($saved)
                && ($saved->academic_year !== $data['academic_year'] || $saved->semester !== $data['semester'])) {
                throw ValidationException::withMessages(['semester' => 'The year and semester cannot change after academic records are saved.']);
            }
            if ($data['is_active']) {
                foreach ($terms->where('is_active', true)->reject(fn ($other) => $saved->exists && $other->id === $saved->id) as $other) {
                    app(\App\Services\AuditService::class)->log('academic.term_updated', auth()->user(), $other, ['is_active'=>false]);
                }
                AcademicTerm::where('is_active', true)->when($saved->exists, fn ($q) => $q->whereKeyNot($saved->id))->update(['is_active' => false]);
            }
            $creating = ! $saved->exists;
            $saved->fill($data)->save();
            app(\App\Services\AuditService::class)->log('academic.term_'.($creating ? 'created' : 'updated'), auth()->user(), $saved, ['is_active'=>(bool)$saved->is_active]);
        });

        return redirect()->route('admin.academic.index', ['tab' => 'terms'])->with('success', 'Academic term saved.');
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        return $this->saveSubject($request, new Subject);
    }

    public function updateSubject(Request $request, Subject $subject): RedirectResponse
    {
        return $this->saveSubject($request, $subject);
    }

    private function saveSubject(Request $request, Subject $subject): RedirectResponse
    {
        if (is_string($request->input('subject_code'))) {
            $request->merge(['subject_code' => strtoupper(trim($request->input('subject_code')))]);
        }
        $data = $request->validate([
            'subject_code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9 ._\/-]*$/', Rule::unique('subjects')->ignore($subject->id)],
            'subject_title' => ['required', 'string', 'max:255'],
            'units' => ['required', 'numeric', 'min:0', 'max:99.9', 'decimal:0,1'],
            'is_active' => ['required', 'boolean'],
        ]);
        DB::transaction(function () use ($subject, $data) {
            $saved = $subject->exists ? Subject::whereKey($subject->id)->lockForUpdate()->firstOrFail() : $subject;
            if ($saved->exists && $saved->subject_code !== $data['subject_code'] && ClassOffering::where('subject_id', $saved->id)->exists()) {
                throw ValidationException::withMessages(['subject_code' => 'The code cannot change after classes are recorded.']);
            }
            $creating = ! $saved->exists;
            $saved->fill($data)->save();
            app(\App\Services\AuditService::class)->log('academic.subject_'.($creating ? 'created' : 'updated'), auth()->user(), $saved, ['is_active'=>(bool)$saved->is_active]);
        });

        return redirect()->route('admin.academic.index', ['tab' => 'subjects'])->with('success', 'Subject saved.');
    }

    public function storeOffering(Request $request): RedirectResponse
    {
        return $this->saveOffering($request, new ClassOffering);
    }

    public function updateOffering(Request $request, ClassOffering $offering): RedirectResponse
    {
        return $this->saveOffering($request, $offering);
    }

    private function saveOffering(Request $request, ClassOffering $offering): RedirectResponse
    {
        $saved = app(\App\Services\AcademicOfferingService::class)->save($offering, $request->all(), $request->user());
        return redirect()->route('admin.academic.index', ['tab' => 'offerings', 'term_id' => $saved->academic_term_id, 'edit' => $saved->id])
            ->with('success', 'Class offering saved.');
    }

    public function assignInstructor(Request $request, ClassOffering $offering): RedirectResponse
    {
        $data = $request->validate([
            'faculty_user_id' => ['present', 'nullable', 'integer', Rule::exists('users', 'id')->where('role', User::ROLE_FACULTY)
                ->where('account_status', 'active')->whereNull('deleted_at')],
            'schedule_revision' => ['required', 'integer', 'min:1', 'max:4294967294'],
        ]);
        $saved = app(\App\Services\AcademicOfferingService::class)->assignInstructor($offering,
            isset($data['faculty_user_id']) ? (int) $data['faculty_user_id'] : null,
            (int) $data['schedule_revision'], $request->user());
        return redirect()->route('admin.academic.index', ['tab' => 'offerings', 'term_id' => $saved->academic_term_id, 'edit' => $saved->id])
            ->with('success', 'Instructor assignment saved.');
    }

    private function termHasRecords(AcademicTerm $term): bool
    {
        return ClassOffering::where('academic_term_id', $term->id)->exists()
            || StudyLoad::where('academic_term_id', $term->id)->exists()
            || ConsultationRequest::where('academic_term_id', $term->id)->exists();
    }
}
