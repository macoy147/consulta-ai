<?php

namespace App\Http\Controllers;

use App\Models\{ConsultationCase, OfficeCaseRecord};
use App\Services\OfficeRecordService;
use Illuminate\Http\Request;

class OfficeRecordController extends Controller
{
    public function __construct(private readonly OfficeRecordService $records) {}
    public function store(Request $request, ConsultationCase $consultationCase)
    {
        $this->records->createDraft($consultationCase,$request->user(),$this->draft($request));
        return back()->with('success','Office record draft saved.');
    }
    public function update(Request $request, OfficeCaseRecord $officeCaseRecord)
    {
        $this->records->updateDraft($officeCaseRecord,$request->user(),$this->draft($request),$this->revision($request));
        return back()->with('success','Office record draft updated.');
    }
    public function publish(Request $request, OfficeCaseRecord $officeCaseRecord)
    {
        $this->records->publish($officeCaseRecord,$request->user(),$this->revision($request));
        return back()->with('success','Office record published.');
    }
    public function complete(Request $request, OfficeCaseRecord $officeCaseRecord)
    {
        $data=$request->validate(['private_result'=>['required','string','min:5','max:5000']]);
        $this->records->completeFollowUp($officeCaseRecord,$request->user(),$data['private_result'],$this->revision($request));
        return back()->with('success','Follow-up completed.');
    }
    public function cancel(Request $request, OfficeCaseRecord $officeCaseRecord)
    {
        $data=$request->validate(['private_reason'=>['required','string','min:5','max:5000']]);
        $this->records->cancel($officeCaseRecord,$request->user(),$data['private_reason'],$this->revision($request));
        return back()->with('success','Office record cancelled.');
    }
    private function draft(Request $request): array
    {
        return $request->only(['record_type','referral_id','title','outcome','recorded_on','private_details','student_summary','staff_summary','follow_up_on']);
    }
    private function revision(Request $request): int
    {
        return (int)$request->validate(['record_revision'=>['required','integer','min:1']],
            ['record_revision.*'=>'This office record has changed. Refresh the page and try again.'])['record_revision'];
    }
}
