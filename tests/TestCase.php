<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function assessmentRevision(\App\Models\ConsultationRequest $record): string
    {
        $fresh = $record->fresh();
        return app(\App\Services\HitlReviewService::class)->revision($fresh, $fresh->consultationCase);
    }

    /** Workflow fixtures must explicitly pass the same intake boundary as application users. */
    protected function approveIntakeFixture(\App\Models\ConsultationRequest $record): void
    {
        app(\App\Services\CaseLifecycleService::class)->withLockedCase($record->consultationCase,
            function ($request, $case, $appointment, $participants) {
                $actor = $participants->get($request->assigned_faculty_id);
                $assessment = $request->triageLog;
                app(\App\Services\HitlReviewService::class)->recordInitial($request, $case, $actor, 'accepted',
                    $assessment->suggested_category_id, $assessment->suggested_priority, 'Fictional intake explicitly reviewed for the workflow fixture.');
                if ($actor->isFaculty() && $request->request_status === 'submitted') $request->update(['request_status' => 'faculty_review']);
            });
    }
}
