<?php

namespace App\Services;

use App\Models\{AcademicTerm,StudentAdviserAssignment,User};
use App\Support\SchoolTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\{Rule,ValidationException};

class StudentAdviserAssignmentService
{
    public function __construct(private readonly AuditService $audit){}

    public function save(User $student,AcademicTerm $term,array $input,User $actor): StudentAdviserAssignment
    {
        $data=Validator::make($input,[
            'mode'=>['required',Rule::in(StudentAdviserAssignment::MODES)],
            'revision'=>['required','integer','min:0','max:4294967294'],
            'faculty_user_id'=>['exclude_unless:mode,assigned','required_if:mode,assigned','integer','min:1'],
            'student_user_id'=>['prohibited'],'academic_term_id'=>['prohibited'],'updated_by'=>['prohibited'],
        ])->validate();
        // Snapshot only chooses participant locks; authority and revision are checked again inside the transaction.
        $observed=StudentAdviserAssignment::where('student_user_id',$student->id)->where('academic_term_id',$term->id)->first();
        $participantIds=array_values(array_unique(array_filter([$actor->id,$student->id,$observed?->faculty_user_id,$data['faculty_user_id'] ?? null])));
        return DB::transaction(function() use($student,$term,$data,$actor,$participantIds){
            $accounts=User::withTrashed()->whereIn('id',$participantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $currentActor=$accounts->get($actor->id);
            abort_unless($currentActor?->isAdmin() && !$currentActor->trashed() && $currentActor->account_status==='active',403);
            $currentStudent=$accounts->get($student->id);
            $terms=AcademicTerm::orderBy('id')->lockForUpdate()->get();
            $today=SchoolTime::today()->toDateString();
            $currentTerms=$terms->filter(fn($candidate)=>$candidate->is_active && $candidate->start_date->toDateString()<=$today && $candidate->end_date->toDateString()>=$today);
            if($currentTerms->count()!==1 || $currentTerms->first()->id!==$term->id)
                throw ValidationException::withMessages(['academic_term_id'=>'Choose the current active academic term.']);
            $assignment=StudentAdviserAssignment::where('student_user_id',$student->id)->where('academic_term_id',$term->id)->lockForUpdate()->first();
            if(($assignment?->revision ?? 0)!==(int)$data['revision'])$this->stale();
            if($assignment?->faculty_user_id && !in_array($assignment->faculty_user_id,$participantIds,true))$this->stale();
            // Clearing an existing row is allowed for an unavailable former student, preserving its history and deliberate fallback state.
            if(!$currentStudent || ((!$assignment || $data['mode']==='assigned') && (!$currentStudent->isStudent() || $currentStudent->trashed() || $currentStudent->account_status!=='active')))
                throw ValidationException::withMessages(['student_user_id'=>'Choose an active student account.']);
            $faculty=null;
            if($data['mode']==='assigned'){
                $faculty=$accounts->get((int)$data['faculty_user_id']);
                if(!$faculty?->isFaculty() || $faculty->trashed() || $faculty->account_status!=='active')
                    throw ValidationException::withMessages(['faculty_user_id'=>'Choose an active Faculty account.']);
            }
            $saved=$assignment ?? new StudentAdviserAssignment;
            $saved->fill(['student_user_id'=>$student->id,'academic_term_id'=>$term->id,'mode'=>$data['mode'],'faculty_user_id'=>$faculty?->id,
                'revision'=>(int)$data['revision']+1,'updated_by'=>$currentActor->id])->save();
            $this->audit->log('academic.adviser_updated',$currentActor,$saved,['student_user_id'=>$student->id,'academic_term_id'=>$term->id,
                'faculty_user_id'=>$faculty?->id,'adviser_mode'=>$data['mode'],'record_revision'=>$saved->revision]);
            return $saved->fresh(['student','faculty','term','updatedBy']);
        },3);
    }

    /** Call after the target user is locked. Account deletion supplies the already locked terms and routes. */
    public function assertCanDelete(User $target,?Collection $lockedTerms=null): void
    {
        $today=SchoolTime::today()->toDateString();
        $terms=($lockedTerms ?? AcademicTerm::orderBy('id')->sharedLock()->get())
            ->filter(fn($term)=>$term->is_active && $term->start_date->toDateString()<=$today && $term->end_date->toDateString()>=$today)->pluck('id');
        $assigned=StudentAdviserAssignment::whereIn('academic_term_id',$terms)->where('mode','assigned')
            ->where(fn($query)=>$query->where('student_user_id',$target->id)->orWhere('faculty_user_id',$target->id))
            ->orderBy('id')->sharedLock()->exists();
        if($assigned)throw ValidationException::withMessages(['account'=>'Resolve active adviser assignments before deleting this account.']);
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['revision'=>'This adviser assignment changed. Refresh the page and review it.']);
    }
}
