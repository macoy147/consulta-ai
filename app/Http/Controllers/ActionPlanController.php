<?php

namespace App\Http\Controllers;

use App\Models\{CaseActionPlan, CaseActionPlanItem, ConsultationCase};
use App\Services\ActionPlanService;
use Illuminate\Http\Request;

class ActionPlanController extends Controller
{
    public function __construct(private readonly ActionPlanService $plans) {}
    public function store(Request $request, ConsultationCase $consultationCase)
    {
        $this->plans->createDraft($consultationCase,$request->user(),$request->only(['title','items']));
        return back()->with('success','Action plan draft saved.');
    }
    public function update(Request $request, CaseActionPlan $caseActionPlan)
    {
        $this->plans->updateDraft($caseActionPlan,$request->user(),$request->only(['title','items']),$this->revision($request));
        return back()->with('success','Action plan draft updated.');
    }
    public function publish(Request $request, CaseActionPlan $caseActionPlan)
    {
        $this->plans->publish($caseActionPlan,$request->user(),$this->revision($request));
        return back()->with('success','Action plan published.');
    }
    public function acknowledge(Request $request, CaseActionPlan $caseActionPlan)
    {
        $this->plans->acknowledge($caseActionPlan,$request->user(),$this->revision($request));
        return back()->with('success','Action plan acknowledged.');
    }
    public function updateItem(Request $request, CaseActionPlanItem $caseActionPlanItem)
    {
        $data=$request->validate(['status'=>['required','string','in:completed,cancelled'],'private_result'=>['required','string','min:5','max:2000']]);
        $this->plans->setTaskStatus($caseActionPlanItem,$request->user(),$data['status'],$data['private_result'],$this->revision($request));
        return back()->with('success','Action plan task updated.');
    }
    public function retire(Request $request, CaseActionPlan $caseActionPlan)
    {
        $data=$request->validate(['private_reason'=>['required','string','min:5','max:2000']]);
        $this->plans->retire($caseActionPlan,$request->user(),$data['private_reason'],$this->revision($request));
        return back()->with('success','Action plan cancelled.');
    }
    private function revision(Request $request): int
    {
        $data=$request->validate(['plan_revision'=>['required','integer','min:1']],
            ['plan_revision.*'=>'This action plan has changed. Refresh the page and try again.']);
        return (int)$data['plan_revision'];
    }
}
