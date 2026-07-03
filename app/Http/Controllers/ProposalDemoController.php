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
use App\Services\SmartSchedulingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class ProposalDemoController extends Controller
{
    public function __construct(private readonly SmartSchedulingService $scheduling) {}

    public function dashboard()
    {
        $user = Auth::user();
        $data = ['user' => $user, 'isCoreRole' => in_array($user->role, [User::ROLE_STUDENT, User::ROLE_FACULTY], true)];
        if ($user->isStudent()) {
            $requests=ConsultationRequest::where('student_id',$user->id);
            $data += ['totalRequests'=>(clone $requests)->count(),'pendingRequests'=>(clone $requests)->whereIn('request_status',['submitted','faculty_review'])->count(),'scheduledRequests'=>(clone $requests)->whereIn('request_status',['schedule_proposed','reschedule_requested','appointment_confirmed'])->count(),'pendingPlans'=>0,'recentRequests'=>(clone $requests)->with(['faculty','studyLoadItem.classOffering.subject','triageLog.suggestedCategory'])->latest()->take(5)->get(),'nextAppointment'=>AppointmentSchedule::where('student_id',$user->id)->whereIn('status',['pending_student_confirmation','confirmed','reschedule_requested'])->where('scheduled_start','>=',now())->with(['faculty','consultationCase.request'])->orderBy('scheduled_start')->first()];
        } elseif ($user->isFaculty()) {
            $requests=ConsultationRequest::where('assigned_faculty_id',$user->id);
            $data += ['pendingRequests'=>(clone $requests)->whereIn('request_status',['submitted','faculty_review','reschedule_requested'])->count(),'todayAppointments'=>AppointmentSchedule::where('provider_user_id',$user->id)->whereDate('scheduled_start',today())->whereIn('status',['pending_student_confirmation','confirmed','reschedule_requested'])->count(),'availabilityWindows'=>FacultyAvailability::where('staff_user_id',$user->id)->where('is_active',true)->count(),'highPriority'=>(clone $requests)->whereIn('priority',['High','Urgent'])->whereNotIn('request_status',['rejected','cancelled'])->count(),'activeCases'=>ConsultationCase::where('assigned_user_id',$user->id)->whereNotIn('case_status',['closed','rejected'])->count(),'requests'=>(clone $requests)->with(['student','studyLoadItem.classOffering.subject','triageLog.suggestedCategory'])->latest()->take(6)->get(),'todaysSchedules'=>AppointmentSchedule::where('provider_user_id',$user->id)->whereDate('scheduled_start',today())->with(['student','consultationCase.request'])->orderBy('scheduled_start')->get()];
        } else {
            $data += ['total' => ConsultationCase::count(), 'pending' => ConsultationRequest::whereIn('request_status', ['submitted','faculty_review'])->count(), 'appointments' => AppointmentSchedule::whereIn('status', ['pending_student_confirmation','confirmed'])->count(), 'recent' => ConsultationRequest::with(['student','faculty'])->latest()->take(5)->get()];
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
        });
        return back()->with('success',str($data['role'])->title().' account created successfully.');
    }

    public function toggleAdminUser(User $user)
    {
        $this->authorizeManagedUser($user);
        $user->update(['account_status'=>$user->account_status==='active'?'inactive':'active']);
        return back()->with('success',$user->name.' is now '.$user->account_status.'.');
    }

    public function deleteAdminUser(User $user)
    {
        $this->authorizeManagedUser($user);
        $user->update(['account_status'=>'inactive']);
        $user->delete();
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
        return view('proposal.study-load', ['studyLoad' => StudyLoad::where('student_user_id', Auth::id())->with(['term','items.classOffering.subject','items.classOffering.activeFacultyAssignment.faculty'])->first()]);
    }

    public function requests()
    {
        return view('proposal.requests', ['requests' => ConsultationRequest::where('student_id', Auth::id())->with(['faculty','studyLoadItem.classOffering.subject','appointmentSchedule'])->latest()->get()]);
    }

    public function createRequest()
    {
        return view('proposal.request-create', ['studyLoad' => StudyLoad::where('student_user_id', Auth::id())->with(['items.classOffering.subject','items.classOffering.activeFacultyAssignment.faculty'])->first()]);
    }

    public function storeRequest(Request $request)
    {
        $validated = $request->validate([
            'request_type' => ['required', Rule::in(['subject','advising','general'])],
            'study_load_item_id' => ['nullable','required_if:request_type,subject','exists:study_load_items,id'],
            'concern_title' => ['required','string','min:5','max:180'],
            'concern_description' => ['required','string','min:15','max:3000'],
            'preferred_date' => ['nullable','date','after_or_equal:today'],
            'preferred_time' => ['nullable','date_format:H:i'],
            'preferred_mode' => ['required', Rule::in(['Face-to-face','Online','Either'])],
            'privacy_acknowledgment' => ['accepted'],
        ]);
        $student = Auth::user();
        $term = AcademicTerm::active()->firstOrFail();
        $item = isset($validated['study_load_item_id']) ? StudyLoadItem::with('classOffering.activeFacultyAssignment')->findOrFail($validated['study_load_item_id']) : null;
        if ($item) abort_unless($item->studyLoad->student_user_id === $student->id, 403);
        $faculty = $item?->classOffering?->activeFacultyAssignment?->faculty ?? User::where('role', User::ROLE_FACULTY)->where('account_status','active')->firstOrFail();
        $categoryCode = $validated['request_type'] === 'subject' ? 'subject_consultation' : ($validated['request_type'] === 'advising' ? 'academic_advising' : 'general_consultation');
        $category = ConcernCategory::where('category_code', $categoryCode)->firstOrFail();

        $created = DB::transaction(function () use ($validated, $student, $term, $item, $faculty, $category) {
            $next = (ConsultationRequest::max('id') ?? 0) + 1;
            $consultation = ConsultationRequest::create([
                'request_number' => 'CR-'.now()->format('ymd').'-'.str_pad((string)$next, 4, '0', STR_PAD_LEFT),
                'student_id'=>$student->id, 'academic_term_id'=>$term->id, 'study_load_item_id'=>$item?->id,
                'concern_category_id'=>$category->id, 'assigned_faculty_id'=>$faculty->id,
                'request_type'=>$validated['request_type'], 'concern_title'=>$validated['concern_title'],
                'concern_description'=>$validated['concern_description'], 'priority'=>$category->default_priority,
                'preferred_date'=>$validated['preferred_date'] ?? null, 'preferred_time'=>$validated['preferred_time'] ?? null,
                'preferred_mode'=>$validated['preferred_mode'], 'request_status'=>'submitted', 'submitted_at'=>now(),
            ]);
            RoutingDecision::create(['consultation_request_id'=>$consultation->id,'target_role'=>User::ROLE_FACULTY,'target_user_id'=>$faculty->id,'routing_reason'=>$item ? 'Matched through the verified study load, EDP code, and official faculty assignment.' : 'Matched to the active faculty adviser for general consultation.','confidence_score'=>$item ? 100 : 85]);
            AiTriageLog::create(['consultation_request_id'=>$consultation->id,'suggested_category_id'=>$category->id,'suggested_priority'=>$category->default_priority,'explanation'=>'Rule-based demonstration suggestion using request type and verified academic context.']);
            ConsultationCase::create(['case_number'=>'CASE-'.now()->format('ymd').'-'.str_pad((string)$next,4,'0',STR_PAD_LEFT),'consultation_request_id'=>$consultation->id,'student_id'=>$student->id,'assigned_user_id'=>$faculty->id,'assigned_role'=>User::ROLE_FACULTY,'case_status'=>'open','priority'=>$category->default_priority,'opened_at'=>now()]);
            return $consultation;
        });
        return redirect()->route('student.requests.show',$created)->with('success','Request submitted and routed through verified academic data.');
    }

    public function studentShow(ConsultationRequest $consultationRequest)
    {
        abort_unless($consultationRequest->student_id === Auth::id(), 403);
        return view('proposal.request-show', ['item'=>$consultationRequest->load(['faculty','studyLoadItem.classOffering.subject','routingDecisions.target','triageLog.suggestedCategory','appointmentSchedule']), 'facultyView'=>false, 'candidates'=>collect()]);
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
            $requests=ConsultationRequest::where('assigned_faculty_id',$user->id)->with(['student','appointmentSchedule'])->latest('updated_at')->get();
            $appointments=AppointmentSchedule::where('provider_user_id',$user->id)->with(['student','consultationCase.request'])->whereIn('status',['pending_student_confirmation','reschedule_requested','confirmed'])->latest('updated_at')->get();
        }
        return view('proposal.notifications',compact('user','requests','appointments'));
    }

    public function confirm(AppointmentSchedule $appointment)
    {
        $this->scheduling->confirm($appointment, Auth::user());
        return back()->with('success','Appointment confirmed. The core scheduling transaction is complete.');
    }

    public function requestReschedule(Request $request, AppointmentSchedule $appointment)
    {
        $data=$request->validate(['requested_date'=>['required','date','after_or_equal:today'],'requested_time'=>['nullable','date_format:H:i'],'reason'=>['required','string','min:5','max:500']]);
        $this->scheduling->requestReschedule($appointment,Auth::user(),$data);
        return back()->with('success','Reschedule request sent to the faculty member.');
    }

    public function cancelAppointment(Request $request, AppointmentSchedule $appointment)
    {
        abort_unless($appointment->student_id===Auth::id(),403);
        $data=$request->validate(['reason'=>['required','string','min:5','max:500']]);
        abort_if(in_array($appointment->status,['completed','cancelled'],true),422,'This appointment cannot be cancelled.');
        $appointment->update(['status'=>'cancelled','cancelled_at'=>now(),'cancellation_reason'=>$data['reason']]);
        $appointment->consultationCase->request->update(['request_status'=>'cancelled']);
        return back()->with('success','Appointment cancelled.');
    }

    public function facultyQueue(Request $request)
    {
        $query=ConsultationRequest::where('assigned_faculty_id',Auth::id())->with(['student','studyLoadItem.classOffering.subject','triageLog.suggestedCategory','appointmentSchedule']);
        if($request->filled('search')){$search=$request->string('search');$query->where(fn($q)=>$q->where('request_number','like',"%{$search}%")->orWhere('concern_title','like',"%{$search}%")->orWhereHas('student',fn($s)=>$s->where('name','like',"%{$search}%")));}
        if($request->filled('priority'))$query->where('priority',$request->string('priority'));
        if($request->filled('status'))$query->where('request_status',$request->string('status'));
        return view('proposal.queue', ['requests'=>$query->latest()->get()]);
    }

    public function facultyShow(ConsultationRequest $consultationRequest)
    {
        abort_unless($consultationRequest->assigned_faculty_id === Auth::id(),403);
        return view('proposal.request-show',['item'=>$consultationRequest->load(['student','studyLoadItem.classOffering.subject','routingDecisions.target','triageLog.suggestedCategory','appointmentSchedule']),'facultyView'=>true,'candidates'=>$this->scheduling->recommendSlots($consultationRequest,10)]);
    }

    public function acceptSuggestion(ConsultationRequest $consultationRequest)
    {
        abort_unless($consultationRequest->assigned_faculty_id===Auth::id(),403);
        abort_if($consultationRequest->request_status==='rejected',422,'A rejected request cannot be accepted.');
        $assessment=$consultationRequest->triageLog;
        abort_unless($assessment,422,'The automated assessment is missing.');
        DB::transaction(function() use($consultationRequest,$assessment){
            $consultationRequest->update(['concern_category_id'=>$assessment->suggested_category_id,'priority'=>$assessment->suggested_priority,'request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>Auth::id()]);
            $assessment->update(['review_status'=>'accepted','reviewed_by'=>Auth::id(),'reviewed_at'=>now(),'review_notes'=>'Faculty accepted the automatically generated category and priority.']);
        });
        return back()->with('success','Automated category and priority accepted. You may now propose a conflict-free appointment.');
    }

    public function review(Request $request, ConsultationRequest $consultationRequest)
    {
        abort_unless($consultationRequest->assigned_faculty_id===Auth::id(),403);
        $data=$request->validate(['concern_category_id'=>['required','exists:concern_categories,id'],'priority'=>['required',Rule::in(['Low','Normal','High','Urgent'])],'review_notes'=>['required','string','min:5','max:500']]);
        $consultationRequest->update(['concern_category_id'=>$data['concern_category_id'],'priority'=>$data['priority'],'request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>Auth::id()]);
        $consultationRequest->triageLog->update(['review_status'=>'modified','reviewed_by'=>Auth::id(),'reviewed_at'=>now(),'review_notes'=>$data['review_notes']]);
        return back()->with('success','Automated suggestion modified with a recorded reason. You may now propose a smart schedule.');
    }

    public function propose(Request $request, ConsultationRequest $consultationRequest)
    {
        $data=$request->validate(['candidate_key'=>['required','string'],'faculty_note'=>['nullable','string','max:500']]);
        $this->scheduling->propose($consultationRequest,$data['candidate_key'],Auth::user(),$data['faculty_note']??null);
        return redirect()->route('faculty.appointments.index')->with('success','Request accepted and a conflict-free appointment was proposed.');
    }

    public function rejectRequest(Request $request, ConsultationRequest $consultationRequest)
    {
        abort_unless($consultationRequest->assigned_faculty_id===Auth::id(),403);
        $data=$request->validate(['reason'=>['required','string','min:5','max:500']]);
        abort_if(in_array($consultationRequest->request_status,['schedule_proposed','appointment_confirmed'],true),422,'A scheduled request cannot be rejected.');
        $consultationRequest->update(['request_status'=>'rejected','rejection_reason'=>$data['reason'],'reviewed_at'=>now(),'reviewed_by'=>Auth::id()]);
        $consultationRequest->consultationCase->update(['case_status'=>'rejected','closed_at'=>now(),'resolution_summary'=>$data['reason']]);
        return redirect()->route('faculty.queue.index')->with('success','Consultation request rejected with a recorded reason.');
    }

    public function facultyAppointments()
    {
        $appointments=AppointmentSchedule::where('provider_user_id',Auth::id())->with(['student','consultationCase.request'])->orderBy('scheduled_start')->get();
        $candidateMap=$appointments->filter(fn($a)=>$a->status==='reschedule_requested')->mapWithKeys(fn($a)=>[$a->id=>$this->scheduling->recommendSlots($a->consultationCase->request,8)]);
        return view('proposal.appointments',compact('appointments','candidateMap')+['facultyView'=>true]);
    }

    public function rejectReschedule(Request $request, AppointmentSchedule $appointment)
    {
        $data=$request->validate(['reason'=>['required','string','min:5','max:500']]);
        $this->scheduling->rejectReschedule($appointment,Auth::user(),$data['reason']);
        return back()->with('success','Reschedule request declined; the original schedule is again awaiting student confirmation.');
    }

    public function availability()
    {
        return view('proposal.availability',['availabilities'=>FacultyAvailability::where('staff_user_id',Auth::id())->orderBy('day_of_week')->get(),'slots'=>$this->scheduling->previewFacultySlots(Auth::id())]);
    }

    public function storeAvailability(Request $request)
    {
        $data=$request->validate(['day_of_week'=>['required',Rule::in(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'])],'start_time'=>['required','date_format:H:i'],'end_time'=>['required','date_format:H:i','after:start_time'],'slot_duration_minutes'=>['required','integer','min:15','max:120'],'mode'=>['required',Rule::in(['Face-to-face','Online'])],'location_or_link'=>['nullable','string','max:255']]);
        $overlap=FacultyAvailability::where('staff_user_id',Auth::id())->where('day_of_week',$data['day_of_week'])->where('is_active',true)->where('start_time','<',$data['end_time'])->where('end_time','>',$data['start_time'])->exists();
        abort_if($overlap,422,'This availability overlaps an existing window.');
        $teachingIds=FacultyAssignment::where('faculty_user_id',Auth::id())->where('is_active',true)->pluck('class_offering_id');
        $teachingConflict=ClassOffering::whereIn('id',$teachingIds)->where('day_of_week',$data['day_of_week'])->where('start_time','<',$data['end_time'])->where('end_time','>',$data['start_time'])->exists();
        abort_if($teachingConflict,422,'This availability conflicts with your verified teaching schedule.');
        FacultyAvailability::create(['staff_user_id'=>Auth::id(),'availability_type'=>'recurring']+$data+['effective_from'=>today(),'is_active'=>true]);
        return back()->with('success','Availability saved. Smart recommendations are calculated live from this window.');
    }

    public function deleteAvailability(FacultyAvailability $availability)
    {
        abort_unless($availability->staff_user_id===Auth::id(),403); $availability->delete();
        return back()->with('success','Availability removed.');
    }
}
