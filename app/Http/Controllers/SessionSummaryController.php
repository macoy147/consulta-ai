<?php

namespace App\Http\Controllers;

use App\Models\ConsultationCase;
use App\Models\User;
use App\Services\SessionSummaryReader;
use App\Support\CaseAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SessionSummaryController extends Controller
{
    public function __invoke(Request $request, ConsultationCase $consultationCase, SessionSummaryReader $reader)
    {
        try {
            $actor = $request->user();
            $this->authorizeDraft($consultationCase, $actor);
            $data = $request->validate(['notes' => ['required', 'string', 'min:5', 'max:5000']]);
            $before = $this->fingerprint($consultationCase);
            $result = $reader->summarize($data['notes']);
            $actor->refresh();
            $fresh = $consultationCase->fresh();
            abort_unless($fresh, 409, 'The case changed. Refresh the page before continuing.');
            $this->authorizeDraft($fresh, $actor);
            abort_unless(hash_equals($before, $this->fingerprint($fresh)), 409, 'The case changed. Refresh the page before continuing.');
            return response()->json($result)->header('Cache-Control', 'no-store, private');
        } catch (ValidationException $exception) {
            return response()->json(['message' => 'Enter between 5 and 5,000 characters of notes.', 'errors' => $exception->errors()], 422)
                ->header('Cache-Control', 'no-store, private');
        } catch (HttpException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->getStatusCode(), $exception->getHeaders())
                ->header('Cache-Control', 'no-store, private');
        }
    }

    private function authorizeDraft(ConsultationCase $case, User $actor): void
    {
        abort_unless($actor->hasRole(User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO)
            && $actor->account_status === 'active' && ! $actor->trashed()
            && CaseAccess::canDocument($case, $actor), 403, 'This case is unavailable.');
    }

    private function fingerprint(ConsultationCase $case): string
    {
        return hash('sha256', json_encode($case->getAttributes(), JSON_THROW_ON_ERROR));
    }
}
