<?php

namespace App\Http\Controllers;

use App\Services\StudentSlotPreferenceService;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\{Rule, ValidationException};

class StudentSlotPreferenceController extends Controller
{
    public function __invoke(Request $request, StudentSlotPreferenceService $slots): JsonResponse
    {
        try {
            if (array_diff(array_keys($request->query()), ['study_load_item_id','date','mode'])) {
                throw ValidationException::withMessages(['date'=>'Review the selected subject and date.']);
            }
            $data = Validator::make($request->query(), [
                'study_load_item_id'=>['required','integer','min:1'], 'date'=>['required','string','max:10'],
                'mode'=>['sometimes','required',Rule::in(['Either','Face-to-face','Online'])],
            ])->validate();
            $result = $slots->preview($request->user(),(int)$data['study_load_item_id'],$data['date'],$data['mode']??'Either');
            return response()->json($result)->header('Cache-Control','private, no-store');
        } catch (ValidationException $error) {
            return response()->json(['message'=>'Review the selected subject and date.','errors'=>$error->errors()],422)
                ->header('Cache-Control','private, no-store');
        }
    }
}
