<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\FacultyAssignment;
use App\Models\Program;
use App\Models\Referral;
use App\Models\Section;
use App\Models\StudyLoad;
use App\Models\StudyLoadItem;
use App\Models\Subject;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function dashboard()
    {
        return view('admin.dashboard', [
            'roleCounts' => User::selectRaw('role, COUNT(*) as total')->groupBy('role')->pluck('total', 'role'),
            'activeUsers' => User::where('account_status', 'active')->count(),
            'activeCases' => ConsultationCase::whereNotIn('case_status', ['closed', 'cancelled'])->count(),
            'pendingRequests' => ConsultationRequest::whereIn('request_status', ['pending', 'under_review'])->count(),
            'pendingReferrals' => Referral::where('status', 'pending')->count(),
            'recentUsers' => User::latest()->take(6)->get(),
            'recentAuditLogs' => AuditLog::with('actor')->latest('occurred_at')->take(8)->get(),
        ]);
    }

    public function users(Request $request)
    {
        $query = User::query();
        if ($request->filled('role')) {
            $query->where('role', $request->string('role'));
        }
        if ($request->filled('status')) {
            $query->where('account_status', $request->string('status'));
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('institutional_id', 'like', "%{$search}%")
                ->orWhere('school_id_number', 'like', "%{$search}%"));
        }

        return view('admin.users.index', ['users' => $query->latest()->paginate(15)->withQueryString()]);
    }

    public function createUser()
    {
        return view('admin.users.create', ['roles' => User::ROLES]);
    }

    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'institutional_id' => ['nullable', 'string', 'max:50', 'unique:users,institutional_id'],
            'role' => ['required', Rule::in(User::ROLES)],
            'position_title' => ['nullable', 'string', 'max:255'],
            'department_name' => ['nullable', 'string', 'max:255'],
            'office_type' => ['nullable', Rule::in(['guidance', 'student_affairs', 'administrative'])],
            'office_location' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);

        if ($validated['role'] === User::ROLE_GUIDANCE_SAO && empty($validated['office_type'])) {
            return back()->withErrors(['office_type' => 'Select Guidance or Student Affairs for this role.'])->withInput();
        }

        $user = User::create([
            ...$validated,
            'display_name' => $validated['name'],
            'password' => Hash::make($validated['password']),
            'account_status' => 'active',
            'created_by' => Auth::id(),
        ]);

        $this->audit->record('account', 'user_account_created', $user, Auth::user(), null, [
            'email' => $user->email,
            'role' => $user->role,
            'office_type' => $user->office_type,
        ]);

        return redirect()->route('admin.users.index')->with('success', 'User account created.');
    }

    public function toggleUser(User $user)
    {
        abort_if($user->id === Auth::id(), 422, 'You cannot deactivate your own account.');
        $old = $user->account_status;
        $user->update(['account_status' => $old === 'active' ? 'inactive' : 'active']);
        $this->audit->record('account', 'user_account_status_changed', $user, Auth::user(), ['status' => $old], ['status' => $user->account_status]);

        return back()->with('success', 'Account status updated.');
    }

    public function facultyIndex()
    {
        return redirect()->route('admin.users.index', ['role' => User::ROLE_FACULTY]);
    }

    public function facultyCreate()
    {
        return redirect()->route('admin.users.create');
    }

    public function facultyStore(Request $request)
    {
        $request->merge(['role' => User::ROLE_FACULTY]);

        return $this->storeUser($request);
    }

    public function facultyToggle(User $user)
    {
        abort_unless($user->isFaculty(), 403);

        return $this->toggleUser($user);
    }

    public function academic()
    {
        return view('admin.academic.index', [
            'terms' => AcademicTerm::latest('starts_on')->get(),
            'programs' => Program::orderBy('code')->get(),
            'subjects' => Subject::orderBy('code')->get(),
            'sections' => Section::with('program')->orderBy('code')->get(),
            'offerings' => ClassOffering::with(['term', 'subject', 'program', 'section', 'schedules', 'activeFacultyAssignment.faculty'])->latest()->paginate(12, ['*'], 'offerings_page'),
            'facultyMembers' => User::where('role', User::ROLE_FACULTY)->where('account_status', 'active')->orderBy('name')->get(),
            'students' => User::where('role', User::ROLE_STUDENT)->where('account_status', 'active')->orderBy('name')->get(),
            'studyLoads' => StudyLoad::with(['student', 'term', 'program', 'items.classOffering.subject'])->latest()->take(12)->get(),
        ]);
    }

    public function storeTerm(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'school_year_start' => ['required', 'integer', 'min:2000', 'max:2200'],
            'school_year_end' => ['required', 'integer', 'gt:school_year_start', 'max:2201'],
            'semester' => ['required', Rule::in(['first', 'second', 'summer'])],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
            'enrollment_status' => ['required', Rule::in(['upcoming', 'open', 'closed'])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $term = DB::transaction(function () use ($validated, $request) {
            if ($request->boolean('is_active')) {
                AcademicTerm::query()->update(['is_active' => false]);
            }

            return AcademicTerm::create([...$validated, 'is_active' => $request->boolean('is_active')]);
        });
        $this->audit->record('academic_data', 'academic_term_created', $term, Auth::user());

        return back()->with('success', 'Academic term created.');
    }

    public function storeProgram(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:programs,code'],
            'name' => ['required', 'string', 'max:255'],
            'department_name' => ['nullable', 'string', 'max:255'],
        ]);
        $program = Program::create([...$validated, 'is_active' => true]);
        $this->audit->record('academic_data', 'program_created', $program, Auth::user());

        return back()->with('success', 'Program created.');
    }

    public function storeSubject(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:subjects,code'],
            'title' => ['required', 'string', 'max:255'],
            'default_units' => ['nullable', 'numeric', 'min:0', 'max:20'],
        ]);
        $subject = Subject::create([...$validated, 'is_active' => true]);
        $this->audit->record('academic_data', 'subject_created', $subject, Auth::user());

        return back()->with('success', 'Subject created.');
    }

    public function storeSection(Request $request)
    {
        $validated = $request->validate([
            'program_id' => ['required', 'exists:programs,id'],
            'code' => ['required', 'string', 'max:50'],
            'year_level' => ['nullable', 'string', 'max:30'],
        ]);
        $section = Section::firstOrCreate(['program_id' => $validated['program_id'], 'code' => $validated['code']], [...$validated, 'is_active' => true]);
        $this->audit->record('academic_data', 'section_created', $section, Auth::user());

        return back()->with('success', 'Section saved.');
    }

    public function storeOffering(Request $request)
    {
        $validated = $request->validate([
            'academic_term_id' => ['required', 'exists:academic_terms,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'program_id' => ['nullable', 'exists:programs,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'edp_code' => ['required', 'string', 'max:50'],
            'class_type' => ['required', Rule::in(['lecture', 'laboratory', 'combined', 'other'])],
            'units' => ['required', 'numeric', 'min:0', 'max:20'],
            'delivery_mode' => ['required', Rule::in(['face_to_face', 'online', 'hybrid'])],
            'day_of_week' => ['nullable', Rule::in(['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'])],
            'start_time' => ['nullable', 'required_with:day_of_week', 'date_format:H:i'],
            'end_time' => ['nullable', 'required_with:day_of_week', 'date_format:H:i', 'after:start_time'],
            'room_or_location' => ['nullable', 'string', 'max:255'],
        ]);

        $offering = DB::transaction(function () use ($validated) {
            $offering = ClassOffering::create([
                ...collect($validated)->except(['day_of_week', 'start_time', 'end_time', 'room_or_location'])->all(),
                'offering_status' => 'active',
            ]);

            if (! empty($validated['day_of_week'])) {
                ClassSchedule::create([
                    'class_offering_id' => $offering->id,
                    'day_of_week' => $validated['day_of_week'],
                    'start_time' => $validated['start_time'],
                    'end_time' => $validated['end_time'],
                    'room_or_location' => $validated['room_or_location'] ?? null,
                ]);
            }

            return $offering;
        });
        $this->audit->record('academic_data', 'class_offering_created', $offering, Auth::user());

        return back()->with('success', 'Class offering created.');
    }

    public function assignFaculty(Request $request, ClassOffering $classOffering)
    {
        $validated = $request->validate([
            'faculty_user_id' => [
                'required',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', User::ROLE_FACULTY)->where('account_status', 'active')),
            ],
        ]);

        DB::transaction(function () use ($classOffering, $validated) {
            FacultyAssignment::where('class_offering_id', $classOffering->id)->where('assignment_type', 'primary')->update(['is_active' => false]);
            FacultyAssignment::updateOrCreate([
                'class_offering_id' => $classOffering->id,
                'faculty_user_id' => $validated['faculty_user_id'],
                'assignment_type' => 'primary',
            ], [
                'is_active' => true,
                'assigned_by' => Auth::id(),
                'effective_from' => today(),
            ]);
        });

        $this->audit->record('academic_data', 'faculty_assignment_updated', $classOffering, Auth::user(), null, ['faculty_user_id' => $validated['faculty_user_id']]);

        return back()->with('success', 'Official faculty assignment updated.');
    }

    public function storeStudyLoad(Request $request)
    {
        $validated = $request->validate([
            'student_user_id' => [
                'required',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', User::ROLE_STUDENT)),
            ],
            'academic_term_id' => ['required', 'exists:academic_terms,id'],
            'program_id' => ['required', 'exists:programs,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'year_level' => ['required', 'string', 'max:30'],
            'class_offering_ids' => ['required', 'array', 'min:1'],
            'class_offering_ids.*' => ['exists:class_offerings,id'],
        ]);

        $studyLoad = DB::transaction(function () use ($validated) {
            $load = StudyLoad::updateOrCreate([
                'student_user_id' => $validated['student_user_id'],
                'academic_term_id' => $validated['academic_term_id'],
            ], [
                'program_id' => $validated['program_id'],
                'section_id' => $validated['section_id'] ?? null,
                'year_level' => $validated['year_level'],
                'enrollment_status' => 'officially_enrolled',
                'source' => 'authorized_manual_entry',
                'imported_at' => now(),
            ]);

            foreach ($validated['class_offering_ids'] as $offeringId) {
                StudyLoadItem::updateOrCreate([
                    'study_load_id' => $load->id,
                    'class_offering_id' => $offeringId,
                ], ['enrollment_item_status' => 'enrolled']);
            }

            return $load;
        });
        $this->audit->record('academic_data', 'study_load_updated', $studyLoad, Auth::user());

        return back()->with('success', 'Verified study load saved.');
    }

    public function settings(Request $request)
    {
        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'slot_generation_days' => ['required', 'integer', 'min:7', 'max:90'],
                'default_slot_duration_minutes' => ['required', 'integer', 'min:15', 'max:120'],
                'appointment_reminder_hours' => ['required', 'integer', 'min:1', 'max:168'],
            ]);
            foreach ($validated as $key => $value) {
                SystemSetting::updateOrCreate(['setting_key' => $key], [
                    'setting_value' => (string) $value,
                    'setting_group' => 'scheduling',
                    'description' => str($key)->replace('_', ' ')->title(),
                ]);
            }
            $this->audit->record('configuration', 'scheduling_settings_updated', SystemSetting::class, Auth::user(), null, $validated);

            return back()->with('success', 'Scheduling settings updated.');
        }

        return view('admin.settings', [
            'settings' => SystemSetting::whereIn('setting_key', ['slot_generation_days', 'default_slot_duration_minutes', 'appointment_reminder_hours'])->pluck('setting_value', 'setting_key'),
        ]);
    }

    public function auditLogs(Request $request)
    {
        $query = AuditLog::with('actor');
        if ($request->filled('category')) {
            $query->where('event_category', $request->string('category'));
        }
        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(fn ($q) => $q->where('action', 'like', "%{$search}%")->orWhere('reason', 'like', "%{$search}%"));
        }

        return view('admin.audit.index', ['logs' => $query->latest('occurred_at')->paginate(20)->withQueryString()]);
    }

    public function reports()
    {
        return view('admin.reports', [
            'summary' => [
                'requests' => ConsultationRequest::count(),
                'cases' => ConsultationCase::count(),
                'openCases' => ConsultationCase::whereNotIn('case_status', ['closed', 'cancelled'])->count(),
                'referrals' => Referral::count(),
                'closedCases' => ConsultationCase::where('case_status', 'closed')->count(),
                'byStatus' => ConsultationCase::selectRaw('case_status, COUNT(*) as total')->groupBy('case_status')->orderByDesc('total')->get(),
                'byPriority' => ConsultationCase::selectRaw('priority, COUNT(*) as total')->groupBy('priority')->orderByDesc('total')->get(),
            ],
        ]);
    }

    public function exportReport(): StreamedResponse
    {
        $this->audit->record('export', 'administrative_case_report_exported', ConsultationCase::class, Auth::user());

        return response()->streamDownload(function () {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Case Number', 'Assigned Role', 'Priority', 'Status', 'Opened', 'Closed']);
            ConsultationCase::orderBy('opened_at')->each(function (ConsultationCase $case) use ($handle) {
                fputcsv($handle, [$case->case_number, User::roleDisplayName($case->assigned_role), $case->priority, $case->case_status, $case->opened_at?->toDateTimeString(), $case->closed_at?->toDateTimeString()]);
            });
            fclose($handle);
        }, 'consulta-administrative-report-'.today()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }
}
