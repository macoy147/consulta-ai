<?php

namespace App\Services;

use App\Models\{CaseActionPlan, CaseActionPlanItem, ConsultationCase, User};
use App\Support\{CaseAccess, SchoolTime};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ActionPlanService
{
    public function __construct(private readonly CaseLifecycleService $lifecycle) {}

    public function createDraft(ConsultationCase $case, User $actor, array $data): CaseActionPlan
    {
        return $this->lifecycle->withLockedCase($case,function($request,$locked,$appointment) use($actor,$data) {
            $actor=$this->staff($locked,$actor);
            $this->lifecycle->assertOpen($locked);
            $data=$this->validatedDraft($data);
            if(CaseActionPlan::where('consultation_case_id',$locked->id)->whereIn('status',['draft','published'])->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['title'=>'Finish or cancel the current action plan first.']);
            }
            $plan=CaseActionPlan::create(['consultation_case_id'=>$locked->id,'created_by'=>$actor->id,'title'=>$data['title'],'status'=>'draft','revision'=>1]);
            foreach(array_values($data['items']) as $order=>$item) $plan->items()->create(['sort_order'=>$order+1,'text'=>$item['text'],'due_on'=>$item['due_on'],'status'=>'pending']);
            $this->record($request,$locked,$appointment,$plan,$actor,'created');
            return $plan->load('items');
        });
    }

    public function updateDraft(CaseActionPlan $plan, User $actor, array $data, int $expectedRevision): CaseActionPlan
    {
        return $this->withLockedPlan($plan,function($request,$case,$appointment,$current,$items) use($actor,$data,$expectedRevision) {
            $actor=$this->staff($case,$actor);
            $this->lifecycle->assertOpen($case);
            $this->assertRevision($current,$expectedRevision);
            abort_unless($current->status==='draft',422,'Only draft action plans can be edited.');
            $data=$this->validatedDraft($data,true);
            $submitted=collect($data['items'])->pluck('id')->map(fn($id)=>(int)$id)->sort()->values()->all();
            if($submitted!==$items->pluck('id')->sort()->values()->all()) throw ValidationException::withMessages(['items'=>'Update every task in this action plan.']);
            foreach($data['items'] as $item) $items->firstWhere('id',(int)$item['id'])->update(['text'=>$item['text'],'due_on'=>$item['due_on']]);
            $current->update(['title'=>$data['title'],'revision'=>$current->revision+1]);
            $this->record($request,$case,$appointment,$current,$actor,'updated');
            return $current->load('items');
        });
    }

    public function publish(CaseActionPlan $plan, User $actor, int $expectedRevision): CaseActionPlan
    {
        return $this->withLockedPlan($plan,function($request,$case,$appointment,$current,$items) use($actor,$expectedRevision) {
            $actor=$this->staff($case,$actor);
            app(HitlReviewService::class)->assertComplete($request);
            $this->lifecycle->assertOpen($case);
            $this->assertRevision($current,$expectedRevision);
            abort_unless($current->status==='draft' && $items->count()>=1 && $items->count()<=10,422,'This action plan cannot be published.');
            if ($items->contains(fn($item)=>$item->due_on->toDateString()<SchoolTime::today()->toDateString())) {
                throw ValidationException::withMessages(['items'=>'Update overdue task due dates before publishing.']);
            }
            $next=$current->revision+1;
            $current->update(['status'=>'published','revision'=>$next,'published_revision'=>$next,'published_at'=>now(),'published_by'=>$actor->id]);
            $this->record($request,$case,$appointment,$current,$actor,'published');
            return $current->load('items');
        });
    }

    public function acknowledge(CaseActionPlan $plan, User $student, int $expectedRevision): CaseActionPlan
    {
        return $this->withLockedPlan($plan,function($request,$case,$appointment,$current) use($student,$expectedRevision) {
            $student=$this->activeUser($student);
            abort_unless($student->isStudent() && $case->student_id===$student->id && $current->published_at,403);
            $this->assertRevision($current,$expectedRevision);
            abort_unless(in_array($current->status,['published','completed'],true),422,'This action plan is no longer awaiting acknowledgment.');
            abort_if($current->acknowledged_revision===$current->published_revision,422,'This action plan has already been acknowledged.');
            // Receipt only: a completed published plan may still be acknowledged after case closure.
            $current->update(['revision'=>$current->revision+1,'acknowledged_revision'=>$current->published_revision,'acknowledged_at'=>now(),'acknowledged_by'=>$student->id]);
            $this->record($request,$case,$appointment,$current,$student,'acknowledged');
            return $current->load('items');
        });
    }

    public function setTaskStatus(CaseActionPlanItem $item, User $actor, string $status, string $privateResult, int $expectedRevision): CaseActionPlan
    {
        return $this->withLockedPlan($item->plan,function($request,$case,$appointment,$current,$items) use($item,$actor,$status,$privateResult,$expectedRevision) {
            $actor=$this->staff($case,$actor);
            app(HitlReviewService::class)->assertComplete($request);
            $this->lifecycle->assertOpen($case);
            $this->assertRevision($current,$expectedRevision);
            $task=$items->firstWhere('id',$item->id);
            abort_unless($task && $current->status==='published' && $task->status==='pending',422,'This task cannot be updated.');
            $data=Validator::make(['status'=>$status,'private_result'=>trim($privateResult)],[
                'status'=>['required','in:completed,cancelled'],'private_result'=>['required','string','min:5','max:2000'],
            ])->validate();
            $task->update(['status'=>$data['status'],'private_result'=>$data['private_result'],
                $status==='completed' ? 'completed_at' : 'cancelled_at'=>now(),
                $status==='completed' ? 'completed_by' : 'cancelled_by'=>$actor->id]);
            $finished=$items->every(fn($record)=>$record->status!=='pending');
            $current->update(['revision'=>$current->revision+1,'status'=>$finished ? 'completed' : 'published','completed_at'=>$finished ? now() : null]);
            $this->record($request,$case,$appointment,$current,$actor,'task_'.$status,$task);
            return $current->load('items');
        });
    }

    public function retire(CaseActionPlan $plan, User $actor, string $privateReason, int $expectedRevision): CaseActionPlan
    {
        return $this->withLockedPlan($plan,function($request,$case,$appointment,$current,$items) use($actor,$privateReason,$expectedRevision) {
            $actor=$this->staff($case,$actor);
            $this->lifecycle->assertOpen($case);
            $this->assertRevision($current,$expectedRevision);
            abort_unless(in_array($current->status,['draft','published'],true),422,'This action plan is already finished.');
            $data=Validator::make(['private_reason'=>trim($privateReason)],['private_reason'=>['required','string','min:5','max:2000']])->validate();
            foreach($items->where('status','pending') as $task) $task->update(['status'=>'cancelled','private_result'=>$data['private_reason'],'cancelled_at'=>now(),'cancelled_by'=>$actor->id]);
            $current->update(['revision'=>$current->revision+1,'status'=>'retired','private_reason'=>$data['private_reason'],'retired_at'=>now(),'retired_by'=>$actor->id]);
            $this->record($request,$case,$appointment,$current,$actor,'retired');
            return $current->load('items');
        });
    }

    /** Explicit presentation arrays avoid accidentally serializing private encrypted attributes. */
    public function forCase(ConsultationCase $case, User $user): array
    {
        $user=$this->activeUser($user);
        $case=ConsultationCase::findOrFail($case->id);
        $staff=CaseAccess::canManage($case,$user);
        $student=$user->isStudent() && $case->student_id===$user->id;
        if (! $staff && ! $student) return [];
        $open=!in_array($case->case_status,CaseLifecycleService::TERMINAL_CASES,true);
        $today=SchoolTime::today()->toDateString();
        $query=CaseActionPlan::where('consultation_case_id',$case->id)->with('items')->orderByDesc('id');
        if($student) $query->whereNotNull('published_at');
        return $query->get()->map(function($plan) use($staff,$student,$open,$today) {
            $acknowledged=$plan->published_revision!==null && $plan->acknowledged_revision===$plan->published_revision;
            $visible=[
                'id'=>$plan->id,'title'=>$plan->title,'status'=>$plan->status,'revision'=>$plan->revision,
                'published_revision'=>$plan->published_revision,'acknowledged_revision'=>$plan->acknowledged_revision,
                'is_acknowledged'=>$acknowledged,'created_at'=>$plan->created_at?->toIso8601String(),
                'published_at'=>$plan->published_at?->toIso8601String(),'acknowledged_at'=>$plan->acknowledged_at?->toIso8601String(),
                'completed_at'=>$plan->completed_at?->toIso8601String(),'retired_at'=>$plan->retired_at?->toIso8601String(),
                'can_publish'=>$staff && $open && $plan->status==='draft',
                'can_edit'=>$staff && $open && $plan->status==='draft',
                'can_retire'=>$staff && $open && in_array($plan->status,['draft','published'],true),
                'can_update_items'=>$staff && $open && $plan->status==='published',
                'can_acknowledge'=>$student && !$acknowledged && $plan->published_at && in_array($plan->status,['published','completed'],true),
                'items'=>$plan->items->map(function($item) use($staff,$today) {
                    $data=['id'=>$item->id,'text'=>$item->text,'due_on'=>$item->due_on->toDateString(),'status'=>$item->status,
                        'is_overdue'=>$item->status==='pending' && $item->due_on->toDateString()<$today,
                        'is_due_today'=>$item->status==='pending' && $item->due_on->toDateString()===$today,
                        'completed_at'=>$item->completed_at?->toIso8601String(),'cancelled_at'=>$item->cancelled_at?->toIso8601String()];
                    if($staff) $data['private_result']=$item->private_result;
                    return $data;
                })->all(),
            ];
            if($staff) $visible['private_reason']=$plan->private_reason;
            return $visible;
        })->all();
    }

    private function validatedDraft(array $data, bool $editing=false): array
    {
        if (is_string($data['title'] ?? null)) $data['title']=trim($data['title']);
        if (is_array($data['items'] ?? null)) foreach ($data['items'] as &$item) {
            if (is_array($item) && is_string($item['text'] ?? null)) $item['text']=trim($item['text']);
        }
        unset($item);
        $rules=['title'=>['required','string','min:3','max:180'],'items'=>['required','array','min:1','max:10'],
            'items.*.text'=>['required','string','min:5','max:2000'],
            'items.*.due_on'=>['required','date_format:Y-m-d','after_or_equal:'.SchoolTime::today()->toDateString()]];
        if($editing) $rules['items.*.id']=['required','integer','min:1','distinct'];
        return Validator::make($data,$rules)->validate();
    }
    private function activeUser(User $user): User
    {
        $current=User::whereKey($user->id)->where('account_status','active')->first();
        abort_unless($current,403);
        return $current;
    }
    private function staff(ConsultationCase $case, User $user): User
    {
        $current=$this->activeUser($user);
        abort_unless(CaseAccess::canManage($case,$current),403);
        return $current;
    }
    private function assertRevision(CaseActionPlan $plan, int $expectedRevision): void
    {
        if($expectedRevision!==$plan->revision) throw ValidationException::withMessages(['plan_revision'=>'This action plan has changed. Refresh the page and try again.']);
    }
    private function withLockedPlan(CaseActionPlan $plan, callable $action): mixed
    {
        return $this->lifecycle->withLockedCase($plan->consultationCase,function($request,$case,$appointment) use($plan,$action) {
            $current=CaseActionPlan::whereKey($plan->id)->where('consultation_case_id',$case->id)->lockForUpdate()->firstOrFail();
            $items=$current->items()->lockForUpdate()->get();
            $current->setRelation('items',$items);
            return $action($request,$case,$appointment,$current,$items);
        });
    }
    private function record($request, $case, $appointment, CaseActionPlan $plan, User $actor, string $type, ?CaseActionPlanItem $item=null): void
    {
        $labels=['created'=>'Action plan drafted','updated'=>'Action plan draft updated','published'=>'Action plan published',
            'acknowledged'=>'Action plan acknowledged','task_completed'=>'Action plan task completed',
            'task_cancelled'=>'Action plan task cancelled','retired'=>'Action plan cancelled'];
        $event=$this->lifecycle->record($request,$case,$appointment,$actor,'action_plan_'.$type,$labels[$type],
            $this->lifecycle->snapshot($request,$case,$appointment),visibility:$plan->published_at ? 'student_visible' : 'case_team',
            metadata:['action_plan_id'=>$plan->id,'plan_revision'=>$plan->revision,'action_plan_item_id'=>$item?->id]);
        app(NotificationService::class)->actionPlanChanged($plan,$actor,$type,$event);
    }
}
