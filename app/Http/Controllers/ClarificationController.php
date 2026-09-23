<?php

namespace App\Http\Controllers;

use App\Models\{ConsultationRequest, RequestClarification};
use App\Services\ClarificationService;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Validation\ValidationException;

class ClarificationController extends Controller
{
    public function ask(Request $request, ConsultationRequest $consultationRequest, ClarificationService $clarifications): RedirectResponse
    {
        return $this->mutate($request, $consultationRequest, 'ask', null,
            fn () => $clarifications->ask($consultationRequest, $request->user(), $request->except('_token')));
    }

    public function reply(Request $request, ConsultationRequest $consultationRequest, RequestClarification $clarification, ClarificationService $clarifications): RedirectResponse
    {
        return $this->mutate($request, $consultationRequest, 'reply', $clarification,
            fn () => $clarifications->reply($consultationRequest, $clarification, $request->user(), $request->except('_token')));
    }

    public function cancel(Request $request, ConsultationRequest $consultationRequest, RequestClarification $clarification, ClarificationService $clarifications): RedirectResponse
    {
        return $this->mutate($request, $consultationRequest, 'cancel', $clarification,
            fn () => $clarifications->cancel($consultationRequest, $clarification, $request->user(), $request->except('_token')));
    }

    private function mutate(Request $http, ConsultationRequest $record, string $operation, ?RequestClarification $round, callable $save): RedirectResponse
    {
        $destination = ($operation === 'reply' ? 'student' : 'faculty').'.requests.show';
        try {
            $save();
        } catch (ValidationException $exception) {
            // Never carry an answer to a different round after a stale-form rejection.
            $field = $operation === 'cancel' ? 'reason' : 'text';
            $limit = ['ask' => 2000, 'reply' => 3000, 'cancel' => 500][$operation];
            $value = $http->input($field);
            return redirect()->route($destination, $record)->withErrors($exception->errors())->withInput([
                $field => is_string($value) ? mb_substr($value, 0, $limit) : '',
                '_clarification_form' => $operation, '_clarification_round_id' => $round?->id ?? 0,
            ]);
        }
        return redirect()->route($destination, $record)->with('success', [
            'ask' => 'Clarification requested.', 'reply' => 'Response sent.', 'cancel' => 'Clarification cancelled.',
        ][$operation]);
    }
}
