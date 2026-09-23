<?php

namespace App\Services;

use App\Models\{AcademicTerm, ConsultationCase, ConsultationRequest, User};
use App\Support\SchoolTime;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Retained only to fail closed if a retired controller is accidentally reconnected. */
class ConsultationRoutingService
{
    public function submit(ConsultationRequest $request, User $student): ConsultationCase
    {
        throw new LogicException('The retired submission path is unavailable. Use ConsultationRequestService.');
    }

    /** Read-only compatibility lookup; it cannot create or authorize a request. */
    private function resolveTarget(ConsultationRequest $request): array
    {
        $student = User::find($request->student_id);
        $terms = AcademicTerm::active()->whereDate('start_date', '<=', SchoolTime::today())
            ->whereDate('end_date', '>=', SchoolTime::today())->get();
        $term = $terms->count() === 1 ? $terms->first() : null;
        if (! $student?->isStudent() || $student->account_status !== 'active' || ! $term || (int) $request->academic_term_id !== $term->id) {
            throw ValidationException::withMessages(['concern_description' => 'A current student and academic term are required.']);
        }
        if ($request->study_load_item_id || $request->request_type === 'subject') {
            throw ValidationException::withMessages(['study_load_item_id' => 'Use the current verified-subject submission workflow.']);
        }
        $role = match ($request->request_type) {
            'policy' => User::ROLE_DEAN, 'welfare' => User::ROLE_GUIDANCE_SAO, default => User::ROLE_FACULTY,
        };
        $decision = app(IntakeRoutingService::class)->resolveForStudent($student, $term, $role,
            in_array($request->request_type, ['general', 'advising'], true));
        $user = $decision['recipient'];
        return ['role' => $role, 'user' => $user, 'label' => $user->name, 'source' => $decision['source'],
            'confidence' => null, 'reason' => 'Current configured intake recipient.'];
    }
}
