<?php

namespace App\Services;

use App\Models\CaseAssignment;
use App\Models\CaseStatusHistory;
use App\Models\ConsultationCase;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CaseWorkflowService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly AuditService $audit,
    ) {}

    public function changeStatus(ConsultationCase $case, string $status, User $actor, ?string $reason = null): void
    {
        $from = $case->case_status;

        $case->update([
            'case_status' => $status,
            'resolved_at' => $status === 'resolved' ? now() : $case->resolved_at,
        ]);

        CaseStatusHistory::create([
            'consultation_case_id' => $case->id,
            'from_status' => $from,
            'to_status' => $status,
            'changed_by' => $actor->id,
            'reason' => $reason,
            'changed_at' => now(),
        ]);

        $this->audit->record('case', 'case_status_changed', $case, $actor, ['status' => $from], ['status' => $status], $reason);
    }

    public function refer(ConsultationCase $case, User $actor, array $data): Referral
    {
        return DB::transaction(function () use ($case, $actor, $data) {
            $targetQuery = User::where('role', $data['target_role'])
                ->where('account_status', 'active')
                ->when(
                    ($data['target_role'] ?? null) === User::ROLE_GUIDANCE_SAO && ! empty($data['target_office_type']),
                    fn ($query) => $query->where('office_type', $data['target_office_type'])
                );

            $target = ! empty($data['target_user_id'])
                ? (clone $targetQuery)->whereKey($data['target_user_id'])->first()
                : $targetQuery->orderBy('id')->first();

            abort_if(! empty($data['target_user_id']) && ! $target, 422, 'The selected recipient is not active in the chosen role and office.');

            $referral = Referral::create([
                'referral_number' => 'REF-'.now()->format('ym').'-'.Str::upper(Str::random(6)),
                'consultation_case_id' => $case->id,
                'referred_by' => $actor->id,
                'target_role' => $data['target_role'],
                'target_user_id' => $target?->id,
                'target_office_type' => $data['target_office_type'] ?? null,
                'referral_reason' => $data['referral_reason'],
                'minimum_necessary_summary' => $data['minimum_necessary_summary'],
                'urgency' => $data['urgency'],
                'consent_required' => $data['consent_required'] ?? false,
                'consent_status' => $data['consent_status'] ?? 'not_required',
                'consent_exception_reason' => $data['consent_exception_reason'] ?? null,
                'status' => 'pending',
                'referred_at' => now(),
            ]);

            $this->changeStatus($case, 'referred', $actor, 'Case referred: '.$data['referral_reason']);

            if ($target) {
                $this->notifications->send(
                    $target,
                    'New case referral',
                    "Referral {$referral->referral_number} requires review.",
                    'referral',
                    $data['target_role'] === User::ROLE_DEAN
                        ? route('dean.referrals.show', $referral)
                        : route('guidance.referrals.show', $referral),
                    in_array($data['urgency'], ['urgent', 'emergency'], true) ? 'urgent' : 'normal',
                );
            }

            $this->audit->record('referral', 'case_referred', $referral, $actor, null, [
                'referral_number' => $referral->referral_number,
                'target_role' => $referral->target_role,
                'urgency' => $referral->urgency,
            ]);

            return $referral;
        });
    }

    public function acceptReferral(Referral $referral, User $actor): void
    {
        DB::transaction(function () use ($referral, $actor) {
            abort_unless($actor->role === $referral->target_role, 403);

            $case = $referral->consultationCase()->lockForUpdate()->firstOrFail();

            CaseAssignment::where('consultation_case_id', $case->id)
                ->where('assignment_type', 'primary')
                ->whereNull('ended_at')
                ->update([
                    'ended_at' => now(),
                    'end_reason' => 'Transferred through accepted referral.',
                ]);

            CaseAssignment::create([
                'consultation_case_id' => $case->id,
                'assigned_role' => $actor->role,
                'assigned_user_id' => $actor->id,
                'assignment_type' => 'primary',
                'assignment_reason' => 'Accepted referral '.$referral->referral_number,
                'assigned_by' => $actor->id,
                'started_at' => now(),
            ]);

            $case->update([
                'assigned_role' => $actor->role,
                'assigned_user_id' => $actor->id,
                'case_status' => 'assigned',
                'confidentiality_level' => $actor->isGuidanceSao() ? 'restricted' : $case->confidentiality_level,
            ]);

            $referral->update([
                'status' => 'accepted',
                'accepted_by' => $actor->id,
                'accepted_at' => now(),
            ]);

            CaseStatusHistory::create([
                'consultation_case_id' => $case->id,
                'from_status' => 'referred',
                'to_status' => 'assigned',
                'changed_by' => $actor->id,
                'reason' => 'Referral accepted by '.$actor->roleLabel().'.',
                'changed_at' => now(),
            ]);

            $this->audit->record('referral', 'referral_accepted', $referral, $actor);
        });
    }

    public function close(ConsultationCase $case, User $actor, string $summary): void
    {
        $from = $case->case_status;
        $case->update([
            'case_status' => 'closed',
            'closure_summary' => $summary,
            'resolved_at' => $case->resolved_at ?? now(),
            'closed_at' => now(),
            'closed_by' => $actor->id,
        ]);

        CaseStatusHistory::create([
            'consultation_case_id' => $case->id,
            'from_status' => $from,
            'to_status' => 'closed',
            'changed_by' => $actor->id,
            'reason' => 'Case closed by an authorized handler.',
            'changed_at' => now(),
        ]);

        $case->request?->update(['request_status' => 'closed']);
        $this->notifications->send($case->student_id, 'Case closed', "Case {$case->case_number} has been closed.", 'case', route('student.requests.show', $case->request));
        $this->audit->record('case', 'case_closed', $case, $actor, ['status' => $from], ['status' => 'closed']);
    }
}
