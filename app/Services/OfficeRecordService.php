<?php

namespace App\Services;

use App\Models\{CaseEvent, ConsultationCase, OfficeCaseRecord, Referral, User};
use App\Support\{CaseAccess, OfficeRecordAccess, SchoolTime};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class OfficeRecordService
{
    public function __construct(private readonly CaseLifecycleService $lifecycle) {}

    public function createDraft(ConsultationCase $case, User $actor, array $data): OfficeCaseRecord
    {
        return $this->withOfficeCase($case,$actor,function($request,$case,$appointment,$actor) use($data) {
            abort_unless(OfficeRecordAccess::typeFor($actor),403);
            $data=$this->validatedDraft($data);
            $referral=isset($data['referral_id']) ? Referral::whereKey($data['referral_id'])->lockForUpdate()->first() : null;
            abort_if(isset($data['referral_id']) && !$referral,403);
            $this->assertWriter($case,$data['record_type'],$referral,$actor);
            $outstanding=OfficeCaseRecord::where('consultation_case_id',$case->id)
                ->where('record_type',$data['record_type'])->where('referral_id',$data['referral_id'] ?? null)
                ->whereIn('status',['draft','published'])->lockForUpdate()->exists();
            if ($outstanding) throw ValidationException::withMessages(['title'=>'Finish or cancel the current office record first.']);
            $record=OfficeCaseRecord::create($data+['consultation_case_id'=>$case->id,'created_by'=>$actor->id,'status'=>'draft','revision'=>1]);
            $record->setRelation('referral',$referral)->setRelation('consultationCase',$case);
            $this->record($case,$record,$actor,'created');
            return $record;
        });
    }

    public function updateDraft(OfficeCaseRecord $record, User $actor, array $data, int $expectedRevision): OfficeCaseRecord
    {
        return $this->withLockedRecord($record,$actor,function($case,$current,$actor) use($data,$expectedRevision) {
            $this->assertRevision($current,$expectedRevision);
            abort_unless($current->status==='draft',422,'Only draft office records can be edited.');
            $data+=['record_type'=>$current->record_type,'referral_id'=>$current->referral_id];
            $data=$this->validatedDraft($data);
            if ($data['record_type']!==$current->record_type || ($data['referral_id'] ?? null)!==$current->referral_id) {
                throw ValidationException::withMessages(['record_type'=>'The office record context cannot be changed.']);
            }
            $current->update($data+['revision'=>$current->revision+1]);
            $this->record($case,$current,$actor,'updated');
            return $current;
        });
    }

    public function publish(OfficeCaseRecord $record, User $actor, int $expectedRevision): OfficeCaseRecord
    {
        return $this->withLockedRecord($record,$actor,function($case,$current,$actor) use($expectedRevision) {
            app(HitlReviewService::class)->assertComplete($case->request);
            $this->assertRevision($current,$expectedRevision);
            abort_unless($current->status==='draft',422,'This office record cannot be published.');
            $this->validatedDraft(['record_type'=>$current->record_type,'referral_id'=>$current->referral_id,
                'title'=>$current->title,'outcome'=>$current->outcome,'recorded_on'=>$current->recorded_on->toDateString(),
                'private_details'=>$current->private_details,'student_summary'=>$current->student_summary,
                'staff_summary'=>$current->staff_summary,'follow_up_on'=>$current->follow_up_on?->toDateString()]);
            $pending=$current->record_type==='guidance_intervention' && $current->outcome==='follow_up_planned';
            $current->update(['status'=>$pending ? 'published' : 'completed','revision'=>$current->revision+1,
                'published_at'=>now(),'published_by'=>$actor->id,
                'completed_at'=>$pending ? null : now(),'completed_by'=>$pending ? null : $actor->id]);
            $this->record($case,$current,$actor,'published');
            return $current;
        });
    }

    public function completeFollowUp(OfficeCaseRecord $record, User $actor, string $privateResult, int $expectedRevision): OfficeCaseRecord
    {
        return $this->withLockedRecord($record,$actor,function($case,$current,$actor) use($privateResult,$expectedRevision) {
            app(HitlReviewService::class)->assertComplete($case->request);
            $this->assertRevision($current,$expectedRevision);
            abort_unless($current->status==='published' && $current->record_type==='guidance_intervention'
                && $current->outcome==='follow_up_planned',422,'This office record has no pending follow-up.');
            $data=Validator::make(['private_result'=>trim($privateResult)],['private_result'=>['required','string','min:5','max:5000']])->validate();
            $current->update($data+['status'=>'completed','revision'=>$current->revision+1,'completed_at'=>now(),'completed_by'=>$actor->id]);
            $this->record($case,$current,$actor,'completed');
            return $current;
        });
    }

    public function cancel(OfficeCaseRecord $record, User $actor, string $privateReason, int $expectedRevision): OfficeCaseRecord
    {
        return $this->withLockedRecord($record,$actor,function($case,$current,$actor) use($privateReason,$expectedRevision) {
            $this->assertRevision($current,$expectedRevision);
            abort_unless(in_array($current->status,['draft','published','completed'],true),422,'This office record is already cancelled.');
            $data=Validator::make(['private_reason'=>trim($privateReason)],['private_reason'=>['required','string','min:5','max:5000']])->validate();
            $current->update($data+['status'=>'cancelled','revision'=>$current->revision+1,'cancelled_at'=>now(),'cancelled_by'=>$actor->id]);
            $this->record($case,$current,$actor,'cancelled');
            return $current;
        });
    }

    /** Only these explicit audience-specific arrays may reach a view or API. */
    public function forCase(ConsultationCase $case, User $user): array
    {
        $empty=['records'=>[],'create'=>null];
        $user=User::whereKey($user->id)->where('account_status','active')->first();
        $case=ConsultationCase::find($case->id);
        if (!$user || !$case || !CaseAccess::canView($case,$user)) return $empty;
        $records=OfficeCaseRecord::where('consultation_case_id',$case->id)->with('referral')->orderByDesc('id')->get();
        $today=SchoolTime::today()->toDateString();
        $visible=[];
        foreach ($records as $record) {
            $private=OfficeRecordAccess::canReadPrivate($case,$record,$user);
            $summary=null;
            if (!$private && $record->published_at) {
                if ($user->isStudent() && $case->student_id===$user->id) $summary=$record->student_summary;
                elseif (OfficeRecordAccess::canReadStaffSummary($case,$record,$user)) $summary=$record->staff_summary;
            }
            if (!$private && !filled($summary)) continue;
            $due=$record->follow_up_on?->toDateString();
            $row=['id'=>$record->id,'record_type'=>$record->record_type,'status'=>$record->status,'is_private'=>$private,
                'follow_up_on'=>$due,'published_at'=>$record->published_at?->toIso8601String(),
                'completed_at'=>$record->completed_at?->toIso8601String(),'cancelled_at'=>$record->cancelled_at?->toIso8601String(),
                'is_overdue'=>$record->status==='published' && $due!==null && $due<$today,
                'is_due_today'=>$record->status==='published' && $due===$today];
            if ($private) {
                $write=OfficeRecordAccess::canWrite($case,$record->record_type,$record->referral,$user);
                $row+=['revision'=>$record->revision,'title'=>$record->title,'outcome'=>$record->outcome,
                    'recorded_on'=>$record->recorded_on->toDateString(),'private_details'=>$record->private_details,
                    'student_summary'=>$record->student_summary,'staff_summary'=>$record->staff_summary,
                    'private_result'=>$record->private_result,'private_reason'=>$record->private_reason,
                    'referral_number'=>$record->referral?->referral_number,
                    'can_edit'=>$write && $record->status==='draft','can_publish'=>$write && $record->status==='draft',
                    'can_complete'=>$write && $record->status==='published',
                    'can_cancel'=>$write && in_array($record->status,['draft','published','completed'],true)];
            } else $row['summary']=$summary;
            $visible[]=$row;
        }
        $create=null;
        $type=OfficeRecordAccess::typeFor($user);
        if ($type && !in_array($case->case_status,CaseLifecycleService::TERMINAL_CASES,true)) {
            $occupied=$records->where('record_type',$type)->whereIn('status',['draft','published'])->pluck('referral_id');
            $owned=CaseAccess::canManage($case,$user) && !$occupied->containsStrict(null);
            $referrals=Referral::where('consultation_case_id',$case->id)->where('target_role',$user->role)
                ->where('target_user_id',$user->id)->whereIn('status',['accepted','in_progress'])->orderBy('id')->get()
                ->reject(fn($referral)=>$occupied->containsStrict($referral->id))
                ->map(fn($referral)=>['id'=>$referral->id,'number'=>$referral->referral_number])->values()->all();
            if ($owned || $referrals) $create=['record_type'=>$type,'can_create_owned'=>$owned,'referrals'=>$referrals];
        }
        return ['records'=>$visible,'create'=>$create];
    }

    public function hasOutstandingForCase(ConsultationCase $case): bool
    {
        return OfficeCaseRecord::where('consultation_case_id',$case->id)->whereIn('status',['draft','published'])->lockForUpdate()->exists();
    }
    public function hasOutstandingForReferral(Referral $referral): bool
    {
        return OfficeCaseRecord::where('consultation_case_id',$referral->consultation_case_id)->where('referral_id',$referral->id)
            ->whereIn('status',['draft','published'])->lockForUpdate()->exists();
    }

    private function validatedDraft(array $data): array
    {
        foreach (['title','private_details','student_summary','staff_summary'] as $field) {
            if (is_string($data[$field] ?? null)) $data[$field]=trim($data[$field]);
        }
        foreach (['referral_id','follow_up_on','student_summary','staff_summary'] as $field) {
            if (($data[$field] ?? null)==='') $data[$field]=null;
        }
        $data=Validator::make($data,[
            'record_type'=>['required','string','in:dean_decision,guidance_intervention'],
            'referral_id'=>['nullable','integer','min:1'],'title'=>['required','string','min:3','max:180'],
            'outcome'=>['required','string','in:approved,declined,clarification_requested,support_provided,follow_up_planned'],
            'recorded_on'=>['required','date_format:Y-m-d','before_or_equal:'.SchoolTime::today()->toDateString()],
            'private_details'=>['required','string','min:5','max:5000'],
            'student_summary'=>['nullable','string','min:5','max:2000'],'staff_summary'=>['nullable','string','min:5','max:2000'],
            'follow_up_on'=>['nullable','date_format:Y-m-d','after_or_equal:'.SchoolTime::today()->toDateString()],
        ])->validate();
        $outcomes=$data['record_type']==='dean_decision' ? ['approved','declined','clarification_requested'] : ['support_provided','follow_up_planned'];
        if (!in_array($data['outcome'],$outcomes,true)) throw ValidationException::withMessages(['outcome'=>'Choose a valid outcome for this office.']);
        $followUp=$data['outcome']==='follow_up_planned';
        if ($followUp !== filled($data['follow_up_on'] ?? null)) {
            throw ValidationException::withMessages(['follow_up_on'=>$followUp ? 'Choose a follow-up date.' : 'A follow-up date is only allowed for planned follow-up.']);
        }
        foreach (['referral_id','follow_up_on','student_summary','staff_summary'] as $field) $data[$field]??=null;
        if ($data['referral_id']!==null) $data['referral_id']=(int)$data['referral_id'];
        return $data;
    }

    private function assertWriter(ConsultationCase $case, string $type, ?Referral $referral, User $actor): void
    {
        // Distinguish valid office scope from the operational closed-case condition.
        $openCase=clone $case;
        $openCase->case_status='in_progress';
        abort_unless(OfficeRecordAccess::canWrite($openCase,$type,$referral,$actor),403);
        $this->lifecycle->assertOpen($case);
    }

    private function assertRevision(OfficeCaseRecord $record, int $expected): void
    {
        if ($record->revision!==$expected) throw ValidationException::withMessages(['record_revision'=>'This office record has changed. Refresh the page and try again.']);
    }

    private function withOfficeCase(ConsultationCase $case, User $actor, callable $action): mixed
    {
        return DB::transaction(function() use($case,$actor,$action) {
            $snapshot=ConsultationCase::with(['request','appointment','referrals'])->findOrFail($case->id);
            // Include the acting office and sharing recipients before locking the case; role changes cannot race publication.
            $ids=[$actor->id,$snapshot->student_id,$snapshot->assigned_user_id,
                $snapshot->request?->assigned_faculty_id,$snapshot->appointment?->provider_user_id];
            foreach ($snapshot->referrals as $referral) { $ids[]=$referral->target_user_id; $ids[]=$referral->referred_by; }
            User::whereIn('id',array_filter($ids))->orderBy('id')->lockForUpdate()->get();
            return $this->lifecycle->withLockedCase($case,function($request,$case,$appointment) use($actor,$action) {
                $current=User::whereKey($actor->id)->where('account_status','active')->first();
                abort_unless($current,403);
                return $action($request,$case,$appointment,$current);
            });
        },5);
    }

    private function withLockedRecord(OfficeCaseRecord $record, User $actor, callable $action): mixed
    {
        // Never trust route-bound relation caches for either the case or the referral.
        $snapshot=OfficeCaseRecord::findOrFail($record->id);
        $case=ConsultationCase::findOrFail($snapshot->consultation_case_id);
        return $this->withOfficeCase($case,$actor,function($request,$case,$appointment,$actor) use($snapshot,$action) {
            $referral=$snapshot->referral_id ? Referral::whereKey($snapshot->referral_id)->lockForUpdate()->first() : null;
            $current=OfficeCaseRecord::whereKey($snapshot->id)->where('consultation_case_id',$case->id)->lockForUpdate()->firstOrFail();
            abort_if($current->referral_id!==$snapshot->referral_id || ($current->referral_id && !$referral),403);
            $current->setRelation('referral',$referral)->setRelation('consultationCase',$case);
            $this->assertWriter($case,$current->record_type,$referral,$actor);
            return $action($case,$current,$actor);
        });
    }

    private function record(ConsultationCase $case, OfficeCaseRecord $record, User $actor, string $type): void
    {
        $labels=['created'=>'Office record drafted','updated'=>'Office record draft updated',
            'published'=>'Office record published','completed'=>'Office follow-up completed','cancelled'=>'Office record cancelled'];
        $event=null;
        if ($record->published_at && (filled($record->student_summary) || filled($record->staff_summary))) {
            $event=CaseEvent::create(['consultation_case_id'=>$case->id,'actor_user_id'=>$actor->id,
                'event_type'=>'office_record_'.$type,'label'=>$labels[$type],
                'visibility_scope'=>filled($record->student_summary) ? 'student_visible' : 'case_team',
                'metadata'=>['office_record_id'=>$record->id,'record_revision'=>$record->revision],'occurred_at'=>now()]);
        }
        app(AuditService::class)->log('office_record.'.$type,$actor,$record,
            ['office_record_id'=>$record->id,'record_revision'=>$record->revision,'status'=>$record->status]);
        app(NotificationService::class)->officeRecordChanged($record,$actor,$type,$event);
    }
}
