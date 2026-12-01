<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\AiTriageLog;
use App\Models\AppointmentSchedule;
use App\Models\ConcernCategory;
use App\Models\ClassOffering;
use App\Models\FacultyAssignment;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\FacultyAvailability;
use App\Models\RoutingDecision;
use App\Models\StudyLoad;
use App\Models\StudyLoadItem;
use App\Models\User;
use App\Services\ClarificationService;
use App\Services\SmartSchedulingService;
use App\Services\CaseLifecycleService;
use App\Services\AutomatedTriageService;
use App\Support\CaseAccess;
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProposalDemoController extends Controller
{
    public function __construct(private readonly SmartSchedulingService $scheduling, private readonly AutomatedTriageService $triage, private readonly CaseLifecycleService $lifecycle) {}

    public function dashboard()
    {
        $user = Auth::user();
        $data = ['user' => $user, 'isCoreRole' => in_array($user->role, [User::ROLE_STUDENT, User::ROLE_FACULTY], true)];
        if ($user->isStudent()) {
            $data['academicStudyLoad'] = StudyLoad::currentVerifiedForStudent($user);
            $requests=ConsultationRequest::where('student_id',$user->id);
            $data += ['totalRequests'=>(clone $requests)->count(),'pendingRequests'=>(clone $requests)->whereIn('request_status',['submitted','faculty_review'])->count(),'scheduledRequests'=>(clone $requests)->whereIn('request_status',['schedule_proposed','reschedule_requested','appointment_confirmed'])->count(),'pendingPlans'=>0,'recentRequests'=>(clone $requests)->with(['faculty','studyLoadItem.classOffering.subject','triageLog.suggestedCategory'])->latest()->take(5)->get(),'nextAppointment'=>AppointmentSchedule::where('student_id',$user->id)->whereIn('status',['pending_student_confirmation','confirmed','reschedule_requested'])->where('scheduled_start','>=',now())->with(['faculty','consultationCase.request'])->orderBy('scheduled_start')->first()];
        } elseif ($user->isFaculty()) {
            $requests=$this->facultyRequestQuery();
            $data += ['pendingRequests'=>(clone $requests)->whereIn('request_status',['submitted','faculty_review','reschedule_requested'])->count(),'todayAppointments'=>$this->facultyAppointmentQuery()->where('scheduled_start','>=',SchoolTime::utc(SchoolTime::today()))->where('scheduled_start','<',SchoolTime::utc(SchoolTime::today()->addDay()))->whereIn('status',['pending_student_confirmation','confirmed','reschedule_requested'])->count(),'availabilityWindows'=>FacultyAvailability::where('staff_user_id',$user->id)->where('is_active',true)->count(),'highPriority'=>(clone $requests)->withValidatedPriority()->whereIn('priority',['High','Urgent'])->whereHas('consultationCase',fn($case)=>$case->whereNotIn('case_status',CaseLifecycleService::TERMINAL_CASES))->count(),'activeCases'=>CaseAccess::scopeFullCases(ConsultationCase::query(), $user)->whereNotIn('case_status',CaseLifecycleService::TERMINAL_CASES)->count(),'requests'=>(clone $requests)->with(['student','studyLoadItem.classOffering.subject','triageLog.suggestedCategory'])->latest()->take(6)->get(),'todaysSchedules'=>$this->facultyAppointmentQuery()->where('scheduled_start','>=',SchoolTime::utc(SchoolTime::today()))->where('scheduled_start','<',SchoolTime::utc(SchoolTime::today()->addDay()))->with(['student','consultationCase.request'])->orderBy('scheduled_start')->get()];
        } else {
            $cases = $user->isAdmin() ? ConsultationCase::query() : CaseAccess::scopeFullCases(ConsultationCase::query(), $user);
            $requests = ConsultationRequest::query()->whereHas('consultationCase', fn ($query) => $query->whereIn('id', (clone $cases)->select('id')));
            $appointments = AppointmentSchedule::query()->whereIn('consultation_case_id', (clone $cases)->select('id'));
            $data += ['total' => (clone $cases)->count(), 'pending' => $requests->whereIn('request_status', ['submitted','faculty_review'])->count(), 'appointments' => $appointments->whereIn('status', ['pending_student_confirmation','confirmed'])->count()];
        }
        return view('proposal.dashboard', $data);
    }

    public function adminSection(Request $request)
    {
        $sections=[
            'users'=>['Users & roles','Create, activate, deactivate, and assign authorized system roles.'],
            'academic'=>['Academic routing data','Maintain subjects, EDP offerings, faculty assignments, and verified study-load references.'],
            'reports'=>['Reports','Generate consultation, scheduling, referral, and case-status summaries.'],
            'audit'=>['Audit logs','Review important account, routing, scheduling, and case-management activity.'],
            'scheduling'=>['Scheduling settings','Configure slot duration, scheduling windows, and reminder rules.'],
            'notifications'=>['Notifications','Review system notices and delivery status.'],
        ];
        $section=$request->route('section');
        abort_unless(isset($sections[$section]),404);
        return view('proposal.role-wip',['section'=>$section,'title'=>$sections[$section][0],'description'=>$sections[$section][1],'roleLabel'=>'Administrator']);
    }

    public function adminUsers(Request $request)
    {
        $query=User::whereIn('role',[User::ROLE_STUDENT,User::ROLE_FACULTY]);
        if($request->filled('role'))$query->where('role',$request->string('role'));
        if($request->filled('status'))$query->where('account_status',$request->string('status'));
        if($request->filled('search')){
            $search=$request->string('search')->toString();
            $query->where(fn($q)=>$q->where('name','like',"%{$search}%")->orWhere('email','like',"%{$search}%")->orWhere('institutional_id','like',"%{$search}%"));
        }
        return view('proposal.admin-users',['users'=>$query->orderBy('role')->orderBy('name')->get()]);
    }

    public function storeAdminUser(Request $request)
    {
        $data=$request->validate([
            'name'=>['required','string','max:255'],
            'institutional_id'=>['required',Rule::when($request->input('role')===User::ROLE_STUDENT,['digits:8'],['string','max:50']),'unique:users,institutional_id'],
            'email'=>['required','email','max:255','unique:users,email'],
            'role'=>['required',Rule::in([User::ROLE_STUDENT,User::ROLE_FACULTY])],
            'password'=>['required','confirmed','min:8'],
            'program_code'=>['nullable','required_if:role,student','string','max:30'],
            'year_level'=>['nullable','required_if:role,student','string','max:30'],
            'section_code'=>['nullable','string','max:30'],
            'department_name'=>['nullable','required_if:role,faculty','string','max:255'],
            'position_title'=>['nullable','string','max:255'],
        ],['institutional_id.digits'=>'The Student ID must contain exactly 8 digits.']);

        DB::transaction(function() use($data){
            $user=User::create([
                'name'=>$data['name'],'display_name'=>$data['name'],'institutional_id'=>$data['institutional_id'],
                'email'=>$data['email'],'password'=>Hash::make($data['password']),'role'=>$data['role'],
                'account_status'=>'active','department_name'=>$data['department_name']??null,
                'position_title'=>$data['position_title']??($data['role']===User::ROLE_FACULTY?'Faculty Member':null),
                'office_location'=>$data['role']===User::ROLE_FACULTY?'Faculty Consultation Area':null,
            ]);
            if($user->isStudent()){
                DB::table('student_profiles')->insert(['user_id'=>$user->id,'program_code'=>$data['program_code'],'program_name'=>$data['program_code'],'year_level'=>$data['year_level'],'section_code'=>$data['section_code']??null,'student_status'=>'enrolled','created_at'=>now(),'updated_at'=>now()]);
            }else{
                DB::table('staff_profiles')->insert(['user_id'=>$user->id,'employee_number'=>$data['institutional_id'],'department_name'=>$data['department_name'],'office_name'=>'Faculty Consultation Area','specialization'=>'Academic Consultation','can_accept_consultations'=>true,'created_at'=>now(),'updated_at'=>now()]);
            }
            app(\App\Services\AuditService::class)->log('account.created', Auth::user(), $user, ['role'=>$user->role,'account_status'=>$user->account_status]);
        });
        return back()->with('success',str($data['role'])->title().' account created successfully.');
    }

    public function toggleAdminUser(User $user)
    {
        $this->authorizeManagedUser($user);
        DB::transaction(function () use ($user) {
            $user->update(['account_status'=>$user->account_status==='active'?'inactive':'active']);
            app(\App\Services\AuditService::class)->log('account.status_changed', Auth::user(), $user, ['role'=>$user->role,'account_status'=>$user->account_status]);
        });
        return back()->with('success',$user->name.' is now '.$user->account_status.'.');
    }

    public function deleteAdminUser(User $user)
    {
        $this->authorizeManagedUser($user);
        DB::transaction(function () use ($user) {
            $user->update(['account_status'=>'inactive']);
            $user->delete();
            app(\App\Services\AuditService::class)->log('account.deleted', Auth::user(), $user, ['role'=>$user->role,'account_status'=>'inactive']);
        });
        return back()->with('success','User account safely deleted. Existing transaction records were preserved.');
    }

    private function authorizeManagedUser(User $user): void
    {
        abort_unless(in_array($user->role,[User::ROLE_STUDENT,User::ROLE_FACULTY],true),403,'Only Student and Faculty accounts can be managed in this prototype.');
    }

    public function roleSection(Request $request)
    {
        $user=Auth::user();
        $definitions=$user->isDean() ? [
            'cases'=>['Academic cases','Review academic cases requiring department-level monitoring or intervention.'],
            'referrals'=>['Referral inbox','Review cases escalated by faculty for Dean-level handling.'],
            'reports'=>['Department reports','Generate authorized summaries of consultations, priorities, referrals, and case status.'],
            'notifications'=>['Notifications','Review department case and referral alerts.'],
        ] : [
            'cases'=>['Authorized cases','Review restricted support cases assigned to Guidance or Student Affairs.'],
            'referrals'=>['Referral inbox','Review authorized referrals received from faculty or the Dean.'],
            'reports'=>['Restricted reports','Generate privacy-controlled support and referral summaries.'],
            'notifications'=>['Notifications','Review restricted case, referral, and follow-up alerts.'],
        ];
        $section=$request->route('section');
        abort_unless(isset($definitions[$section]),404);
        return view('proposal.role-wip',['section'=>$section,'title'=>$definitions[$section][0],'description'=>$definitions[$section][1],'roleLabel'=>$user->roleLabel()]);
    }

    public function studyLoad()
    {
        return view('proposal.study-load', ['studyLoad' => $this->currentStudyLoad()]);
    }

    public function requests()
    {
        return view('proposal.requests', ['requests' => ConsultationRequest::where('student_id', Auth::id())->with(['faculty','studyLoadItem.classOffering.subject','appointmentSchedule'])
            ->withExists(['clarificationRounds as clarification_pending' => fn ($rounds) => $rounds->where('status', 'awaiting_response')])->latest()->get()]);
    }

    public function createRequest()
    {
        return view('proposal.request-create', ['studyLoad' => $this->currentStudyLoad()]);
    }

    public function storeRequest(Request $request)
    {
        $created = app(\App\Services\ConsultationRequestService::class)->submit($request->user(), $request->all());
        return redirect()->route('student.requests.show',$created)->with('success','Request submitted for review.');
    }

    public function studentShow(ConsultationRequest $consultationRequest)
    {
        abort_unless($consultationRequest->student_id === Auth::id(), 403);
        return view('proposal.request-show', ['item'=>$consultationRequest->load(['faculty','studyLoadItem.classOffering.subject','routingDecisions.target','triageLog.suggestedCategory','appointmentSchedule']), 'facultyView'=>false, 'candidates'=>collect()] + $this->clarificationView($consultationRequest));
    }

    public function studentAppointments()
    {
        return view('proposal.appointments', ['appointments'=>AppointmentSchedule::where('student_id',Auth::id())->with(['faculty','consultationCase.request'])->orderBy('scheduled_start')->get(), 'facultyView'=>false, 'candidateMap'=>collect()]);
    }

    public function transactionNotifications()
    {
        $user=Auth::user();
        abort_unless($user->isStudent()||$user->isFaculty(),403);
        if($user->isStudent()){
            $requests=ConsultationRequest::where('student_id',$user->id)->with(['faculty','appointmentSchedule'])->latest('updated_at')->get();
            $appointments=AppointmentSchedule::where('student_id',$user->id)->with(['faculty','consultationCase.request'])->whereIn('status',['pending_student_confirmation','reschedule_requested','confirmed'])->latest('updated_at')->get();
        }else{
            $requests=$this->facultyRequestQuery()->with(['student','appointmentSchedule'])->latest('updated_at')->get();
            $appointments=$this->facultyAppointmentQuery()->with(['student','consultationCase.request'])->whereIn('status',['pending_student_confirmation','reschedule_requested','confirmed'])->latest('updated_at')->get();
        }
        return view('proposal.notifications',compact('user','requests','appointments'));
    }

    public function confirm(Request $request, AppointmentSchedule $appointment)
    {
        abort_unless($appointment->student_id===Auth::id(),403);
        $revision = $this->appointmentRevision($request);
        $this->scheduling->confirm($appointment, Auth::user(), $revision);
        return back()->with('success','Appointment confirmed.');
    }

    public function requestReschedule(Request $request, AppointmentSchedule $appointment)
    {
        abort_unless($appointment->student_id===Auth::id(),403);
        $data=$request->validate(['requested_date'=>['required','date','after_or_equal:'.SchoolTime::today()->toDateString()],'requested_time'=>['nullable','date_format:H:i'],'reason'=>['required','string','min:5','max:500']]);
        $this->scheduling->requestReschedule($appointment,Auth::user(),$data,$this->appointmentRevision($request));
        return back()->with('success','Reschedule request sent to the faculty member.');
    }

    public function cancelAppointment(Request $request, AppointmentSchedule $appointment)
    {
        abort_unless($appointment->student_id===Auth::id(),403);
        $data=$request->validate(['reason'=>['required','string','min:5','max:500']]);
        $this->lifecycle->cancel($appointment, Auth::user(), $data['reason'], $this->appointmentRevision($request));
        return back()->with('success','Appointment cancelled.');
    }

    public function facultyQueue(Request $request)
    {
        $query=$this->facultyRequestQuery()->with(['student','studyLoadItem.classOffering.subject','triageLog.suggestedCategory','appointmentSchedule'])
            ->withExists(['clarificationRounds as clarification_pending' => fn ($rounds) => $rounds->where('status', 'awaiting_response')]);
        if($request->filled('search')){$search=$request->string('search');$query->where(fn($q)=>$q->where('request_number','like',"%{$search}%")->orWhere('concern_title','like',"%{$search}%")->orWhereHas('student',fn($s)=>$s->where('name','like',"%{$search}%")));}
        if($request->filled('status'))$query->where('request_status',$request->string('status'));
        // This queue already loads all matches. Use the same decrypted validation projection
        // as its cells; raw legacy priorities and encrypted review presence are not approval.
        $priority = fn ($item) => $item->validatedPriority() ?? $item->triageLog?->suggested_priority;
        $requests = $query->oldest('submitted_at')->get();
        if ($request->filled('priority')) $requests = $requests->filter(fn ($item) => $priority($item) === (string) $request->string('priority'));
        $rank = ['Urgent' => 0, 'High' => 1, 'Normal' => 2, 'Low' => 3];
        return view('proposal.queue', ['requests' => $requests->sortBy(fn ($item) => $rank[$priority($item)] ?? 4)]);
    }

    public function facultyShow(ConsultationRequest $consultationRequest)
    {
        $this->authorizeFacultyRequest($consultationRequest);
        return view('proposal.request-show',['item'=>$consultationRequest->load(['student','studyLoadItem.classOffering.subject','routingDecisions.target','triageLog.suggestedCategory','appointmentSchedule']),'facultyView'=>true,'candidates'=>$this->scheduling->recommendSlots($consultationRequest,10)] + $this->clarificationView($consultationRequest));
    }

    public function acceptSuggestion(Request $http, ConsultationRequest $consultationRequest)
    {
        $this->authorizeFacultyRequest($consultationRequest);
        $revision = $http->validate(['assessment_revision' => ['required', 'string', 'size:64']])['assessment_revision'];
        $clarificationHead = $this->clarificationHead($http);
        $this->lifecycle->withLockedCase($consultationRequest->consultationCase, function($locked, $case, $appointment, $participants) use ($clarificationHead, $revision) {
            $this->authorizeLockedFacultyReview($locked, $participants);
            $this->assertAwaitingReview($locked, true);
            app(ClarificationService::class)->assertHead($locked, ...$clarificationHead);
            abort_if($locked->reviewed_at, 409, 'This assessment was already reviewed. Refresh the page.');
            $before = $this->lifecycle->snapshot($locked, $case, $appointment);
            $assessment=$locked->triageLog;
            abort_unless($assessment,422,'The automated assessment is missing.');
            abort_if($assessment->suggestedCategory?->category_code === 'student_welfare', 422, 'Use a Guidance / SAO referral for a welfare concern.');
            $acceptedPriority = $assessment->priority_ai_review ? $locked->priority : $assessment->suggested_priority;
            app(\App\Services\HitlReviewService::class)->recordInitial($locked, $case, $participants->get(Auth::id()), 'accepted',
                $assessment->suggested_category_id, $acceptedPriority,
                $assessment->priority_ai_review ? 'Faculty accepted the suggested category and retained the separately validated priority.' : 'Faculty accepted the automatically generated category and priority.', $revision);
            if ($locked->request_status === 'submitted') $locked->update(['request_status'=>'faculty_review']);
            $this->lifecycle->record($locked, $case, $appointment, Auth::user(), 'assessment_accepted', 'Assessment accepted', $before);
        });
        return back()->with('success','Assessment accepted.');
    }

    public function review(Request $request, ConsultationRequest $consultationRequest)
    {
        $this->authorizeFacultyRequest($consultationRequest);
        $data=$request->validate(['assessment_revision'=>['required','string','size:64'],'concern_category_id'=>['required',Rule::exists('concern_categories','id')->where('is_active',true)->whereNot('category_code','student_welfare')],'priority'=>['required',Rule::in(['Low','Normal','High','Urgent'])],'review_notes'=>['required','string','min:5','max:500']]);
        $clarificationHead = $this->clarificationHead($request);
        $this->lifecycle->withLockedCase($consultationRequest->consultationCase, function ($locked, $case, $appointment, $participants) use ($data, $clarificationHead) {
            $this->authorizeLockedFacultyReview($locked, $participants);
            $this->assertAwaitingReview($locked, true);
            app(ClarificationService::class)->assertHead($locked, ...$clarificationHead);
            abort_if($locked->reviewed_at, 409, 'This assessment was already reviewed. Refresh the page.');
            $before = $this->lifecycle->snapshot($locked, $case, $appointment);
            abort_unless($locked->triageLog, 422, 'The automated assessment is missing.');
            app(\App\Services\PriorityAiReviewService::class)->assertLegacyPriority($locked, $data['priority']);
            app(\App\Services\HitlReviewService::class)->recordInitial($locked, $case, $participants->get(Auth::id()), 'modified',
                (int) $data['concern_category_id'], $data['priority'], $data['review_notes'], $data['assessment_revision']);
            if ($locked->request_status === 'submitted') $locked->update(['request_status'=>'faculty_review']);
            $this->lifecycle->record($locked, $case, $appointment, Auth::user(), 'assessment_modified', 'Assessment review updated', $before, $data['review_notes']);
        });
        return back()->with('success','Assessment review saved.');
    }

    public function propose(Request $request, ConsultationRequest $consultationRequest)
    {
        $this->authorizeFacultyRequest($consultationRequest);
        $data=$request->validate(['candidate_key'=>['required','string'],'faculty_note'=>['nullable','string','max:500'], 'current_appointment_id'=>['required','integer','min:0']]);
        $this->scheduling->propose($consultationRequest,$data['candidate_key'],Auth::user(),$data['faculty_note']??null,$this->appointmentRevision($request, true),(int)$data['current_appointment_id']);
        return redirect()->route('faculty.appointments.index')->with('success','Request accepted and a conflict-free appointment was proposed.');
    }

    public function rejectRequest(Request $request, ConsultationRequest $consultationRequest)
    {
        $this->authorizeFacultyRequest($consultationRequest);
        $data=$request->validate(['assessment_revision'=>['required','string','size:64'],'reason'=>['required','string','min:5','max:500']]);
        $clarificationHead = $this->clarificationHead($request);
        $this->lifecycle->withLockedCase($consultationRequest->consultationCase, function ($locked, $case, $appointment, $participants) use ($data, $clarificationHead) {
            $this->authorizeLockedFacultyReview($locked, $participants);
            $this->assertAwaitingReview($locked);
            app(ClarificationService::class)->assertHead($locked, ...$clarificationHead);
            // Review rejection applies only before any appointment exists.
            $before = $this->lifecycle->snapshot($locked, $case, $appointment);
            app(\App\Services\HitlReviewService::class)->recordInitial($locked, $case, $participants->get(Auth::id()), 'rejected',
                null, null, $data['reason'], $data['assessment_revision']);
            $this->lifecycle->record($locked, $case, $appointment, Auth::user(), 'assessment_rejected', 'Assessment rejected', $before, $data['reason']);
            $this->lifecycle->updateCase($case, Auth::user(), 'rejected', $data['reason'], 0, 0);
        });
        return redirect()->route('faculty.queue.index')->with('success','Consultation request rejected with a recorded reason.');
    }

    public function facultyAppointments()
    {
        $appointments=$this->facultyAppointmentQuery()->with(['student','consultationCase.request'])->orderBy('scheduled_start')->get();
        $candidateMap=$appointments->filter(fn($a)=>$a->status==='reschedule_requested' && (int)$a->consultationCase->current_appointment_id===(int)$a->id)->mapWithKeys(fn($a)=>[$a->id=>$this->scheduling->recommendSlots($a->consultationCase->request,8)]);
        return view('proposal.appointments',compact('appointments','candidateMap')+['facultyView'=>true]);
    }

    public function rejectReschedule(Request $request, AppointmentSchedule $appointment)
    {
        abort_unless($this->facultyAppointmentQuery()->whereKey($appointment->id)->exists(), 403);
        $data=$request->validate(['reason'=>['required','string','min:5','max:500']]);
        $this->scheduling->rejectReschedule($appointment,Auth::user(),$data['reason'],$this->appointmentRevision($request));
        return back()->with('success','Reschedule request declined; the original schedule is again awaiting student confirmation.');
    }

    public function availability()
    {
        $policies = app(\App\Services\SchedulingPolicyService::class);
        $policy = $policies->current();
        return view('proposal.availability',['availabilities'=>FacultyAvailability::where('staff_user_id',Auth::id())->orderBy('day_of_week')->get(),'slots'=>$this->scheduling->previewFacultySlots(Auth::id()),
            'defaultSlotDuration'=>$policy->default_slot_duration_minutes,
            'allowedAvailabilityDays'=>$policies->allowedDays($policy)]);
    }

    private function appointmentRevision(Request $request, bool $allowNoAppointment = false): int
    {
        $data = $request->validate(['appointment_revision' => ['required', 'integer', 'min:'.($allowNoAppointment ? 0 : 1)]],
            ['appointment_revision.*' => 'This appointment has changed. Refresh the page and try again.']);
        return (int) $data['appointment_revision'];
    }

    public function storeAvailability(Request $request)
    {
        try {
        $data=$request->validate(['day_of_week'=>['required',Rule::in(\App\Services\SchedulingPolicyService::DAYS)],'start_time'=>['required','date_format:H:i'],'end_time'=>['required','date_format:H:i','after:start_time'],'slot_duration_minutes'=>['required','integer','min:15','max:120'],'mode'=>['required',Rule::in(['Face-to-face','Online'])],'location_or_link'=>['nullable','string','max:255']]);
        DB::transaction(function () use ($data) {
            // The participant lock serializes competing windows and matches academic/scheduling writers.
            $faculty = User::whereKey(Auth::id())->lockForUpdate()->first();
            abort_unless($faculty?->isFaculty() && $faculty->account_status === 'active', 403);
            $policies = app(\App\Services\SchedulingPolicyService::class);
            $policy = $policies->current(true);
            if (!$policies->allowsDay($policy, $data['day_of_week'])) {
                throw ValidationException::withMessages(['day_of_week'=>'New availability is not allowed on this weekday.']);
            }
            $start = $data['start_time'].':00'; $end = $data['end_time'].':00';
            $clock = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D';
            $windows=FacultyAvailability::where('staff_user_id',$faculty->id)->where('day_of_week',$data['day_of_week'])
                ->where('is_active',true)->sharedLock()->get();
            foreach ($windows as $window) {
                if (!is_string($window->start_time) || preg_match($clock,$window->start_time) !== 1
                    || !is_string($window->end_time) || preg_match($clock,$window->end_time) !== 1) {
                    throw ValidationException::withMessages(['start_time'=>'Your existing availability needs review before another window can be saved.']);
                }
                $from = strlen($window->start_time) === 5 ? $window->start_time.':00' : $window->start_time;
                $until = strlen($window->end_time) === 5 ? $window->end_time.':00' : $window->end_time;
                if ($until <= $from) throw ValidationException::withMessages(['start_time'=>'Your existing availability needs review before another window can be saved.']);
                if ($from < $end && $until > $start) throw ValidationException::withMessages(['start_time'=>'This availability overlaps an existing window.']);
            }

            // Recurring windows also respect active future terms, as before; no start-date filter is added.
            $termIds = AcademicTerm::where('is_active',true)->whereDate('end_date','>=',SchoolTime::today()->toDateString())
                ->orderBy('id')->sharedLock()->pluck('id');
            $teachingIds = FacultyAssignment::where('faculty_user_id',$faculty->id)->where('is_active',true)
                ->sharedLock()->pluck('class_offering_id');
            $offerings = ClassOffering::whereIn('id',$teachingIds)->whereIn('academic_term_id',$termIds)
                ->where('status','active')->orderBy('id')->sharedLock()->get();
            $blocks = \App\Models\ClassOfferingMeeting::whereIn('class_offering_id',$offerings->pluck('id'))
                ->orderBy('class_offering_id')->orderBy('position')->orderBy('id')->sharedLock()->get()->groupBy('class_offering_id');
            foreach ($offerings as $offering) {
                $meetings = $blocks->get($offering->id, collect());
                $valid = $meetings->isNotEmpty() && $meetings->count() <= \App\Services\AcademicOfferingService::MAX_MEETINGS
                    && $meetings->pluck('position')->all() === range(1,$meetings->count());
                $checked = [];
                foreach ($meetings as $meeting) {
                    $valid = $valid && in_array($meeting->day_of_week,\App\Services\AcademicOfferingService::DAYS,true)
                        && in_array($meeting->delivery_mode,\App\Services\AcademicOfferingService::MODES,true)
                        && is_string($meeting->start_time) && preg_match($clock,$meeting->start_time) === 1
                        && is_string($meeting->end_time) && preg_match($clock,$meeting->end_time) === 1;
                    if (!$valid) break;
                    $from = strlen($meeting->start_time) === 5 ? $meeting->start_time.':00' : $meeting->start_time;
                    $until = strlen($meeting->end_time) === 5 ? $meeting->end_time.':00' : $meeting->end_time;
                    if ($until <= $from) { $valid = false; break; }
                    foreach ($checked as $previous) {
                        if ($previous[0] === $meeting->day_of_week && $previous[1] < $until && $previous[2] > $from) $valid = false;
                    }
                    if (!$valid) break;
                    $checked[] = [$meeting->day_of_week,$from,$until];
                }
                if (!$valid) throw ValidationException::withMessages(['start_time'=>'Your teaching schedule needs review before availability can be saved.']);
                foreach ($checked as [$day,$from,$until]) {
                    if ($day === $data['day_of_week'] && $from < $end && $until > $start) {
                        throw ValidationException::withMessages(['start_time'=>'This availability conflicts with your verified teaching schedule.']);
                    }
                }
            }
            $availability = FacultyAvailability::create(['staff_user_id'=>$faculty->id,'availability_type'=>'recurring']+$data+['effective_from'=>SchoolTime::today(),'is_active'=>true]);
            app(\App\Services\AuditService::class)->log('availability.created', $faculty, $availability);
        }, 3);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) return response()->json(['message'=>'Review the highlighted information and try again.', 'errors'=>$exception->errors()],422)->header('Cache-Control','no-store');
            throw $exception;
        }
        return back()->with('success','Availability saved.');
    }

    public function deleteAvailability(FacultyAvailability $availability)
    {
        DB::transaction(function () use ($availability) {
            $faculty = User::whereKey(Auth::id())->lockForUpdate()->first();
            abort_unless($faculty?->isFaculty() && $faculty->account_status === 'active', 403);
            $current = FacultyAvailability::whereKey($availability->id)->where('staff_user_id', $faculty->id)
                ->lockForUpdate()->firstOrFail();
            $current->delete();
            app(\App\Services\AuditService::class)->log('availability.deleted', $faculty, $current);
        }, 5);
        return back()->with('success','Availability removed.');
    }

    private function currentStudyLoad(): ?StudyLoad
    {
        $load = StudyLoad::where('student_user_id', Auth::id())->currentVerified()->latest('verified_at')->first();
        return $load?->load(['term', 'items' => fn ($items) => $items->where('enrollment_status', 'enrolled')
            ->whereHas('classOffering', fn ($offering) => $offering->where('academic_term_id', $load->academic_term_id)
                ->where('status', 'active')->whereHas('subject', fn ($subject) => $subject->where('is_active', true))),
            'items.classOffering.subject', 'items.classOffering.meetings', 'items.classOffering.activeFacultyAssignment.faculty']);
    }

    private function clarificationView(ConsultationRequest $request): array
    {
        $service = app(ClarificationService::class);
        $state = $service->presentation($request, Auth::user());
        return ['clarificationState' => $state,
            'clarifications' => $state['can_read'] ? $service->forRequest($request, Auth::user()) : collect()];
    }

    private function authorizeLockedFacultyReview(ConsultationRequest $request, \Illuminate\Support\Collection $participants): void
    {
        $actor = $participants->get(Auth::id());
        abort_unless($actor && $actor->isFaculty() && $actor->account_status === 'active' && !$actor->trashed()
            && $request->assigned_faculty_id === $actor->id && CaseAccess::canManage($request->consultationCase, $actor), 403);
    }

    private function clarificationHead(Request $http): array
    {
        $input = $http->validate([
            'clarification_id' => ['sometimes', 'required', 'integer', 'min:0', 'max:4294967294'],
            'clarification_revision' => ['sometimes', 'required', 'integer', 'min:0', 'max:4294967294'],
        ]);
        return [(int) ($input['clarification_id'] ?? 0), (int) ($input['clarification_revision'] ?? 0)];
    }

    private function assertAwaitingReview(ConsultationRequest $request, bool $allowExistingWork = false): void
    {
        $existingWork = $allowExistingWork && ($request->consultationCase?->appointments()->exists() || $request->consultationCase?->referrals()->exists());
        abort_unless((in_array($request->request_status, ['submitted', 'faculty_review'], true) || ($existingWork && ! in_array($request->request_status, ['closed', 'rejected', 'cancelled'], true)))
            && $request->consultationCase && ($allowExistingWork || !$request->consultationCase->appointments()->exists())
            && ! in_array($request->consultationCase->case_status, CaseLifecycleService::TERMINAL_CASES, true),
            422, 'This request is no longer awaiting assessment review.');
    }

    private function facultyRequestQuery(): Builder
    {
        return ConsultationRequest::where('assigned_faculty_id', Auth::id())
            ->whereHas('consultationCase', fn ($case) => CaseAccess::scopeFullCases($case, Auth::user()));
    }

    private function facultyAppointmentQuery(): Builder
    {
        return AppointmentSchedule::where('provider_user_id', Auth::id())
            ->whereHas('consultationCase', fn ($case) => CaseAccess::scopeFullCases($case, Auth::user()));
    }

    private function authorizeFacultyRequest(ConsultationRequest $request): void
    {
        abort_unless($this->facultyRequestQuery()->whereKey($request->id)->exists(), 403);
    }

}
