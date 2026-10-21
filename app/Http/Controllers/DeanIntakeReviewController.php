<?php

namespace App\Http\Controllers;

use App\Models\ConsultationCase;
use App\Services\DeanIntakeReviewService;
use Illuminate\Http\Request;

class DeanIntakeReviewController extends Controller
{
    public function store(Request $request, ConsultationCase $consultationCase, DeanIntakeReviewService $review)
    {
        $review->review($consultationCase, $request->user(), $request->only(['decision', 'priority', 'review_notes', 'assessment_revision']));
        return redirect()->route('dean.cases.show', $consultationCase)->with('success', 'Assessment review saved.');
    }
}
