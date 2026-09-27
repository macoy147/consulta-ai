<?php

namespace App\Services;

use App\Models\AppointmentSchedule;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\User;
use App\Support\CaseAccess;
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SessionTranscriptionAccess
{
    public function __construct(private CaseLifecycleService $lifecycle) {}

    /** Only these bounded display fields leave the eligibility transaction. */
    public function appointments(ConsultationCase $case, User $actor): Collection
    {
        try {
            return $this->lifecycle->withLockedCase($case, function ($request, $locked, $head, $participants) use ($actor) {
                $this->authorize($request, $locked, $head, $participants, $actor);
                return $locked->appointments->filter(fn ($meeting) => $this->eligibleMeeting($meeting, $locked, $actor))
                    ->sortBy('meeting_number')->map(fn ($meeting) => [
                        'id' => (int) $meeting->id, 'revision' => $meeting->revision,
                        'meeting_number' => $meeting->meeting_number,
                        'scheduled_date' => SchoolTime::local($meeting->scheduled_start)->format('Y-m-d'),
                        'scheduled_start_label' => SchoolTime::display($meeting->scheduled_start),
                    ])->values();
            });
        } catch (HttpException|ModelNotFoundException|ValidationException) {
            return collect();
        }
    }

    public function snapshot(ConsultationCase $case, User $actor, int $appointmentId, int $revision): array
    {
        return $this->lifecycle->withLockedCase($case, function ($request, $locked, $head, $participants) use ($actor, $appointmentId, $revision) {
            $this->authorize($request, $locked, $head, $participants, $actor);
            $meeting = $locked->appointments->firstWhere('id', $appointmentId);
            abort_unless($meeting && $this->eligibleMeeting($meeting, $locked, $actor), 422, 'Choose a completed consultation you provided.');
            abort_unless($meeting->revision === $revision, 409, 'This meeting changed. Refresh the page and try again.');
            return ['appointment_id' => (int) $meeting->id, 'appointment_revision' => $meeting->revision,
                'fingerprint' => hash('sha256', json_encode([
                    'request' => $request->getAttributes(), 'case' => $locked->getAttributes(),
                    'head' => $head?->getAttributes(), 'meeting' => $meeting->getAttributes(),
                    'participants' => $participants->map(fn ($person) => $person->only(['id', 'role', 'account_status', 'deleted_at']))->all(),
                ], JSON_THROW_ON_ERROR))];
        });
    }

    public function assertUnchanged(ConsultationCase $case, User $actor, array $before): void
    {
        try {
            $after = $this->snapshot($case, $actor, $before['appointment_id'], $before['appointment_revision']);
        } catch (HttpException|ModelNotFoundException|ValidationException) {
            throw new HttpException(409, 'This case or meeting changed. Refresh the page before continuing.');
        }
        abort_unless(hash_equals($before['fingerprint'], $after['fingerprint']), 409,
            'This case or meeting changed. Refresh the page before continuing.');
    }

    private function authorize(ConsultationRequest $request, ConsultationCase $case, ?AppointmentSchedule $head, Collection $participants, User $actor): void
    {
        // Existing lifecycle locking chose users before request/case/meeting locks.
        // If authority changed to a new participant, fail instead of taking a late user lock.
        $required = array_filter([$case->student_id, $case->assigned_user_id, $request->assigned_faculty_id, $head?->provider_user_id]);
        foreach ($required as $id) abort_unless($participants->has($id), 409, 'This case changed. Refresh the page and try again.');
        $freshActor = $participants->get($actor->id);
        $student = $participants->get($case->student_id);
        abort_unless($freshActor && $freshActor->isFaculty() && !$freshActor->trashed() && $freshActor->account_status === 'active'
            && $student && $student->isStudent() && !$student->trashed() && $student->account_status === 'active'
            && (int) $request->student_id === (int) $case->student_id
            && $case->assigned_role === User::ROLE_FACULTY && (int) $case->assigned_user_id === (int) $freshActor->id
            && (int) $request->assigned_faculty_id === (int) $freshActor->id
            && $request->concernCategory?->category_code !== 'student_welfare'
            && CaseAccess::canViewFull($case, $freshActor) && CaseAccess::canDocument($case, $freshActor),
            403, 'Transcription is unavailable for this case.');
        abort_if($case->closed_at !== null || in_array($case->case_status, CaseLifecycleService::TERMINAL_CASES, true),
            422, 'This case is closed.');
    }

    private function eligibleMeeting(AppointmentSchedule $meeting, ConsultationCase $case, User $actor): bool
    {
        return (int) $meeting->consultation_case_id === (int) $case->id
            && (int) $meeting->student_id === (int) $case->student_id
            && (int) $meeting->provider_user_id === (int) $actor->id
            && $meeting->revision > 0 && $meeting->meeting_number > 0 && $meeting->status === 'completed'
            && $meeting->student_confirmed_at !== null && $meeting->student_confirmed_at->lte(now())
            && $meeting->completed_at !== null && $meeting->completed_at->lte(now())
            && $meeting->cancelled_at === null && $meeting->scheduled_start !== null && $meeting->scheduled_end !== null
            && $meeting->scheduled_start->lt($meeting->scheduled_end) && $meeting->scheduled_end->lte(now());
    }
}
