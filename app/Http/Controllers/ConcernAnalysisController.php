<?php

namespace App\Http\Controllers;

use App\Models\ConsultationRequest;
use App\Models\User;
use App\Services\CaseLifecycleService;
use App\Services\ConcernReviewService;
use App\Services\ClarificationService;
use App\Support\CaseAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ConcernAnalysisController extends Controller
{
    public function __invoke(Request $http, ConsultationRequest $consultationRequest, ConcernReviewService $service)
    {
        try {
            $actor = $http->user();
            $this->authorizeReview($consultationRequest, $actor);
            $before = $this->fingerprint($consultationRequest);
            $result = $service->analyze($consultationRequest, $actor);

            // Inference may take seconds; recheck authority, lifecycle and input before returning sensitive results.
            $actor->refresh();
            $fresh = $consultationRequest->fresh();
            abort_unless($fresh, 409, 'The request changed. Refresh the page before reviewing.');
            $this->authorizeReview($fresh, $actor);
            abort_unless(hash_equals($before, $this->fingerprint($fresh)), 409, 'The request changed. Refresh the page before reviewing.');
            return response()->json($result)->header('Cache-Control', 'no-store, private');
        } catch (HttpException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->getStatusCode(), $exception->getHeaders())
                ->header('Cache-Control', 'no-store, private');
        }
    }

    private function authorizeReview(ConsultationRequest $request, User $actor): void
    {
        abort_unless($actor->isFaculty() && $actor->account_status === 'active' && ! $actor->trashed()
            && ConsultationRequest::whereKey($request->id)->where('assigned_faculty_id', $actor->id)
                ->whereHas('consultationCase', fn ($query) => CaseAccess::scopeFullCases($query, $actor))->exists(), 403, 'This request is unavailable.');
        abort_if(app(ClarificationService::class)->hasPending($request), 409, 'Wait for the student response or cancel the clarification before reviewing.');
        abort_unless(! $request->reviewed_at && in_array($request->request_status, ['submitted', 'faculty_review'], true)
            && ! in_array($request->consultationCase?->case_status, CaseLifecycleService::TERMINAL_CASES, true)
            && ! $request->appointments()->exists(), 409, 'The request changed. Refresh the page before reviewing.');
    }

    private function fingerprint(ConsultationRequest $request): string
    {
        return hash('sha256', json_encode([$request->getAttributes(), $request->consultationCase?->getAttributes(), app(ClarificationService::class)->headState($request)], JSON_THROW_ON_ERROR));
    }
}
