<?php

namespace App\Http\Controllers;

use App\Models\ConsultationRequest;
use App\Services\PriorityAiReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PriorityAiController extends Controller
{
    public function show(Request $http, ConsultationRequest $consultationRequest, PriorityAiReviewService $service)
    {
        return $this->execute(fn () => $service->current($consultationRequest, $http->user()));
    }

    public function analyze(Request $http, ConsultationRequest $consultationRequest, PriorityAiReviewService $service)
    {
        return $this->execute(fn () => $service->analyze($consultationRequest, $http->user()));
    }

    public function review(Request $http, ConsultationRequest $consultationRequest, PriorityAiReviewService $service)
    {
        return $this->execute(fn () => $service->review($consultationRequest, $http->user(), $http->all()));
    }

    private function respond(array $result)
    {
        return response()->json($result)->header('Cache-Control', 'no-store, private');
    }

    private function execute(callable $action)
    {
        try {
            return $this->respond($action());
        } catch (\Illuminate\Validation\ValidationException $error) {
            return response()->json(['message' => 'Review the supplied fields.', 'errors' => $error->errors()], 422)->header('Cache-Control', 'no-store, private');
        } catch (HttpException $error) {
            return response()->json(['message' => $error->getMessage()], $error->getStatusCode(), $error->getHeaders())->header('Cache-Control', 'no-store, private');
        } catch (\Throwable $error) {
            // No query/exception text or student data in operational logs.
            Log::warning('Priority review unavailable', ['failure_type' => get_class($error)]);
            return response()->json(['status' => 'unavailable', 'message' => \App\Services\PriorityAiService::UNAVAILABLE], 503)->header('Cache-Control', 'no-store, private');
        }
    }
}
