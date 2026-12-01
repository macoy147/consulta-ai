<?php

namespace App\Services;

use App\Models\{AcademicTerm,AiTriageLog,CaseEvent,ClassOffering,ConcernCategory,ConsultationCase,ConsultationRequest,FacultyAssignment,IntakeRoute,RoutingDecision,StudentAdviserAssignment,StudyLoad,StudyLoadItem,Subject,User};
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule,ValidationException};

class FacultyConsultationRequestService
{
    public function __construct(private readonly IntakeRoutingService $routing, private readonly AutomatedTriageService $triage) {}

    public function contexts(User $faculty): array
    {
        $faculty=$this->faculty($faculty);$term=$this->currentTerm();
        $classes=$this->classes($faculty,$term)->with('subject')->orderBy('edp_code')->get()->map(fn($row)=>[
            'id'=>$row->id,'edp_code'=>$row->edp_code,'subject_code'=>$row->subject->subject_code,'subject_title'=>$row->subject->subject_title,
        ])->all();
        return ['academic_term_id'=>$term->id,'classes'=>$classes,
            'advising_available'=>$this->channelEnabled() && StudentAdviserAssignment::where('academic_term_id',$term->id)
                ->where('mode','assigned')->where('faculty_user_id',$faculty->id)->exists()];
    }

    /** Identity lookup is restricted by current teaching or explicit adviser authority before selecting names. */
    public function students(User $faculty,string $context,?int $classOfferingId,string $search='',int $page=1): LengthAwarePaginator
    {
        $faculty=$this->faculty($faculty);$term=$this->currentTerm();
        Validator::make(compact('context','search','page'),['context'=>['required',Rule::in(['class','advising'])],
            'search'=>['string','max:100'],'page'=>['integer','min:1','max:10000']])->validate();
        $loads=StudyLoad::where('academic_term_id',$term->id)->where('enrollment_status','officially_enrolled')->whereNotNull('verified_at')->where('enrollment_revision','>=',1)
            ->whereHas('term',fn($query)=>$query->where('is_active',true)->whereDate('start_date','<=',SchoolTime::today()->toDateString())->whereDate('end_date','>=',SchoolTime::today()->toDateString()));
        if($context==='class'){
            abort_unless($classOfferingId && $this->classes($faculty,$term)->whereKey($classOfferingId)->exists(),403);
            $loads->whereHas('items',fn($query)=>$query->where('class_offering_id',$classOfferingId)->where('enrollment_status','enrolled')
                ->whereIn('class_offering_id',$this->classes($faculty,$term)->select('class_offerings.id')));
        }else{
            abort_if($classOfferingId!==null,422,'Choose the displayed academic context.');
            if(!$this->channelEnabled())$this->unavailable();
            $loads->whereIn('student_user_id',StudentAdviserAssignment::where('academic_term_id',$term->id)
                ->where('mode','assigned')->where('revision','>=',1)->where('faculty_user_id',$faculty->id)->select('student_user_id'));
        }
        $query=User::where('role',User::ROLE_STUDENT)->where('account_status','active')->whereIn('id',$loads->select('student_user_id'))
            ->whereExists(fn($query)=>$query->selectRaw('1')->from('users as intake_author')->where('intake_author.id',$faculty->id)
                ->where('intake_author.role',User::ROLE_FACULTY)->where('intake_author.account_status','active')->whereNull('intake_author.deleted_at'))
            ->when(trim($search)!=='',fn($query)=>$query->where(fn($match)=>$match->where('name','like','%'.trim($search).'%')->orWhere('institutional_id','like','%'.trim($search).'%')))
            ->select(['users.id','users.name','users.institutional_id'])->orderBy('name')->orderBy('id');
        if($context==='class')$query->addSelect(['study_load_item_id'=>StudyLoadItem::query()->select('study_load_items.id')
            ->join('study_loads','study_loads.id','=','study_load_items.study_load_id')->whereColumn('study_loads.student_user_id','users.id')
            ->where('study_loads.academic_term_id',$term->id)->where('study_load_items.class_offering_id',$classOfferingId)
            ->where('study_load_items.enrollment_status','enrolled')->limit(1)]);
        return $query->paginate(20,['*'],'page',$page);
    }

    public function selection(User $faculty,int $studentId,string $context,?int $studyLoadItemId): array
    {
        $state=$this->observed($faculty,$studentId,$context,$studyLoadItemId);
        return ['student_id'=>$state['student']->id,'student_name'=>$state['student']->name,'institutional_id'=>$state['student']->institutional_id,
            'program_code'=>$state['load']->program_code,'year_level'=>$state['load']->year_level,'context'=>$context,
            'class_offering_id'=>$state['offering']?->id,'context_label'=>$context==='class'?$state['subject']->subject_code.' · EDP '.$state['offering']->edp_code:'Assigned advisee',
            'study_load_item_id'=>$state['item']?->id,'academic_term_id'=>$state['term']->id,'context_version'=>$this->fingerprint($state)];
    }

    public function submit(User $faculty,array $input): ConsultationRequest
    {
        $rules=['student_id'=>['required','integer','min:1'],'context'=>['required',Rule::in(['class','advising'])],
            'study_load_item_id'=>['nullable','required_if:context,class','prohibited_if:context,advising','integer','min:1'],
            'context_version'=>['required','string','regex:/^[a-f0-9]{64}$/D'],
            'concern_title'=>['required','string','min:5','max:180'],'concern_description'=>['required','string','min:15','max:3000'],
            'student_visibility_acknowledgment'=>['required','accepted']];
        if(array_diff(array_keys($input),array_keys($rules)))throw ValidationException::withMessages(['consultation'=>'Submit only the displayed consultation fields.']);
        foreach(['concern_title','concern_description'] as $field)if(is_string($input[$field]??null))$input[$field]=trim($input[$field]);
        $data=Validator::make($input,$rules)->validate();
        $observed=$this->observed($faculty,(int)$data['student_id'],$data['context'],isset($data['study_load_item_id'])?(int)$data['study_load_item_id']:null);
        if(!hash_equals($data['context_version'],$this->fingerprint($observed)))$this->stale();
        $assessment=$this->triage->assessAutomatically($data['concern_title'],$data['concern_description'],$data['context']==='class');
        $assessment['reason']=str_replace('Request type and category were generated from the title and concern details.',
            'Category and priority were suggested from the Faculty concern. Request type follows the selected academic context.',$assessment['reason']);
        if(in_array($assessment['request_type'],['welfare','policy'],true) || $assessment['risk_flag'])
            throw ValidationException::withMessages(['concern_description'=>'Use the authorized referral or office workflow for this concern.']);
        $ids=array_values(array_unique(array_merge([$faculty->id,(int)$data['student_id']],$observed['route_snapshot']['participant_ids']??[])));
        sort($ids,SORT_NUMERIC);
        return DB::transaction(function()use($data,$observed,$assessment,$ids,$faculty){
            $users=User::withTrashed()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor=$users->get($faculty->id);$student=$users->get((int)$data['student_id']);
            abort_unless($this->active($actor,User::ROLE_FACULTY) && $this->active($student,User::ROLE_STUDENT),403);
            $term=$this->currentTerm(true);if($term->id!==$observed['term']->id)$this->stale();
            $route=$observed['route_snapshot'];
            if($data['context']==='advising'){
                $decision=$this->routing->resolveForStudentLocked($route,$student,$term,$users);
                abort_unless($decision['source']==='student_adviser' && $decision['recipient']->id===$actor->id,403);
            }
            $state=$this->academicState($actor,$student,$term,$data['context'],$observed['item']?->id,true,$route);
            if(!hash_equals($data['context_version'],$this->fingerprint($state)))$this->stale();
            $category=ConcernCategory::where('category_code',$assessment['category_code'])->where('is_active',true)->sharedLock()->first();
            if(!$category || in_array($category->category_code,['student_welfare','policy_exception'],true))$this->unavailable();
            $record=ConsultationRequest::create(['request_number'=>'PENDING-'.Str::ulid(),'student_id'=>$student->id,'academic_term_id'=>$term->id,
                'study_load_item_id'=>$state['item']?->id,'assigned_faculty_id'=>$actor->id,'concern_category_id'=>null,
                'request_type'=>$data['context']==='class'?'subject':'advising','concern_title'=>$data['concern_title'],'concern_description'=>$data['concern_description'],
                'priority'=>null,'preferred_mode'=>'Either','request_status'=>'submitted','submitted_at'=>now(),
                'initiation_source'=>'faculty','initiated_by'=>$actor->id]);
            $reference=SchoolTime::now()->format('ymd').'-'.str_pad((string)$record->id,4,'0',STR_PAD_LEFT);
            $record->update(['request_number'=>'CR-'.$reference]);
            RoutingDecision::create(['consultation_request_id'=>$record->id,'target_role'=>User::ROLE_FACULTY,'target_user_id'=>$actor->id,
                'routing_method'=>'provisional_intake','is_final'=>false,
                'routing_reason'=>$data['context']==='class'?'Faculty initiated for a student in their current verified class.':'Faculty initiated for their explicitly assigned current-term advisee.',
                'confidence_score'=>$data['context']==='class'?100:null]);
            AiTriageLog::create(['consultation_request_id'=>$record->id,'assessment_method'=>$assessment['rule'],'suggested_category_id'=>$category->id,
                'suggested_priority'=>$assessment['priority'],'explanation'=>$assessment['reason']]);
            $case=ConsultationCase::create(['case_number'=>'CASE-'.$reference,'consultation_request_id'=>$record->id,'student_id'=>$student->id,
                'assigned_user_id'=>$actor->id,'assigned_role'=>User::ROLE_FACULTY,'case_status'=>'open','priority'=>null,'opened_at'=>now()]);
            CaseEvent::create(['consultation_case_id'=>$case->id,'actor_user_id'=>$actor->id,'event_type'=>'faculty_consultation_initiated',
                'label'=>'Consultation initiated by Faculty','visibility_scope'=>'student_visible','metadata'=>['initiation_source'=>'faculty'],'occurred_at'=>now()]);
            app(NotificationService::class)->requestSubmitted($case);
            app(AuditService::class)->log('request.created',$actor,$record,['assigned_user_id'=>$actor->id,'assigned_role'=>User::ROLE_FACULTY,
                'academic_term_id'=>$term->id,'initiation_source'=>'faculty','initiated_by'=>$actor->id]);
            return $record;
        },3);
    }

    private function observed(User $faculty,int $studentId,string $context,?int $itemId): array
    {
        $faculty=$this->faculty($faculty);abort_unless(in_array($context,['class','advising'],true),422);
        $student=User::whereKey($studentId)->first();abort_unless($this->active($student,User::ROLE_STUDENT),403);
        $term=$this->currentTerm();$route=null;
        if($context==='advising'){
            abort_if($itemId!==null,422,'Choose the displayed academic context.');
            $assignment=StudentAdviserAssignment::where('student_user_id',$student->id)->where('academic_term_id',$term->id)->first();
            abort_unless($assignment?->mode==='assigned' && (int)$assignment->faculty_user_id===$faculty->id,403);
            $route=$this->routing->snapshotForStudent($student,$term,User::ROLE_FACULTY);
            $decision=$this->routing->resolveForStudent($student,$term,User::ROLE_FACULTY);
            abort_unless($decision['source']==='student_adviser' && $decision['recipient']->id===$faculty->id,403);
        }
        return $this->academicState($faculty,$student,$term,$context,$itemId,false,$route);
    }

    private function academicState(User $faculty,User $student,AcademicTerm $term,string $context,?int $itemId,bool $lock,?array $route): array
    {
        $load=StudyLoad::where('student_user_id',$student->id)->where('academic_term_id',$term->id)->when($lock,fn($q)=>$q->lockForUpdate())->first();
        if(!$load || $load->enrollment_status!=='officially_enrolled' || !$load->verified_at || $load->enrollment_revision<1)$this->unavailable();
        $item=null;$offering=null;$subject=null;$assignment=null;
        if($context==='class'){
            $observed=$itemId?StudyLoadItem::whereKey($itemId)->first():null;
            abort_unless($observed && (int)$observed->study_load_id===$load->id,403);
            $offering=ClassOffering::whereKey($observed->class_offering_id)->when($lock,fn($q)=>$q->lockForUpdate())->first();
            $subject=$offering?Subject::whereKey($offering->subject_id)->when($lock,fn($q)=>$q->sharedLock())->first():null;
            $assignments=$offering?FacultyAssignment::where('class_offering_id',$offering->id)->where('is_active',true)->orderBy('id')->when($lock,fn($q)=>$q->lockForUpdate())->get():collect();
            $assignment=$assignments->count()===1?$assignments->first():null;
            $item=StudyLoadItem::whereKey($itemId)->when($lock,fn($q)=>$q->lockForUpdate())->first();
            abort_unless($assignment && $assignment->assignment_type==='instructor' && (int)$assignment->faculty_user_id===$faculty->id,403);
            if(!$item || $item->enrollment_status!=='enrolled' || (int)$item->study_load_id!==$load->id || $item->class_offering_id!==$observed->class_offering_id
                || !$offering || $offering->status!=='active' || (int)$offering->academic_term_id!==$term->id || $offering->schedule_revision<1 || !$subject?->is_active)$this->unavailable();
        }
        return compact('faculty','student','term','load','context','item','offering','subject','assignment')+['route_snapshot'=>$route];
    }

    private function fingerprint(array $state): string
    {
        $load=$state['load'];$item=$state['item'];$offering=$state['offering'];$assignment=$state['assignment'];
        return hash('sha256',json_encode([$state['faculty']->id,$state['student']->id,$state['term']->id,$state['context'],
            $load->id,$load->enrollment_revision,$load->enrollment_status,$load->verified_at?->toIso8601String(),
            $item?->id,$item?->enrollment_status,$offering?->id,$offering?->schedule_revision,$offering?->status,$state['subject']?->id,$state['subject']?->is_active,
            $assignment?->id,$assignment?->faculty_user_id,$assignment?->assignment_type,$assignment?->is_active,
            $state['route_snapshot']['route']??null,$state['route_snapshot']['assignment']??null],JSON_THROW_ON_ERROR));
    }

    private function classes(User $faculty,AcademicTerm $term): Builder
    {
        return ClassOffering::where('academic_term_id',$term->id)->where('status','active')->whereHas('subject',fn($q)=>$q->where('is_active',true))
            ->whereHas('facultyAssignments',fn($q)=>$q->where('is_active',true)->where('assignment_type','instructor')->where('faculty_user_id',$faculty->id))
            ->whereHas('facultyAssignments',fn($q)=>$q->where('is_active',true),'=',1);
    }

    private function faculty(User $actor): User
    {
        $current=User::whereKey($actor->id)->first();abort_unless($this->active($current,User::ROLE_FACULTY),403);return $current;
    }
    private function active(?User $user,string $role): bool { return $user && !$user->trashed() && $user->role===$role && $user->account_status==='active'; }
    private function currentTerm(bool $lock=false): AcademicTerm
    {
        $today=SchoolTime::today()->toDateString();$rows=AcademicTerm::orderBy('id')->when($lock,fn($q)=>$q->sharedLock())->get()
            ->filter(fn($row)=>$row->is_active && $row->start_date->toDateString()<=$today && $row->end_date->toDateString()>=$today);
        if($rows->count()!==1)$this->unavailable();return $rows->first();
    }
    private function channelEnabled(): bool
    {
        $route=IntakeRoute::where('route_code','faculty_adviser')->first();
        return $route && $route->revision>=0 && in_array($route->mode,['assigned','single_eligible'],true)
            && !($route->mode==='single_eligible' && $route->recipient_user_id!==null);
    }
    private function unavailable(): never { throw ValidationException::withMessages(['context'=>'The current academic assignment is unavailable. Refresh the selection.']); }
    private function stale(): never { throw ValidationException::withMessages(['context_version'=>'The academic assignment changed. Refresh the selection before submitting.']); }
}
