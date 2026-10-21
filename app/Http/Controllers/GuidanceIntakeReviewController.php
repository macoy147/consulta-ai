<?php

namespace App\Http\Controllers;

use App\Models\ConsultationCase;
use App\Services\GuidanceIntakeReviewService;
use Illuminate\Http\Request;

class GuidanceIntakeReviewController extends Controller
{
    public function store(Request $request, ConsultationCase $consultationCase, GuidanceIntakeReviewService $review)
    {
        $review->review($consultationCase, $request->user(), $request->only(['decision', 'priority', 'review_notes', 'assessment_revision']));
        return redirect()->route('guidance.cases.show', $consultationCase)->with('success', 'Assessment review saved.');
    }
}
