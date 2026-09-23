<?php

namespace App\Services;

use App\Models\{CaseEvent, ConsultationCase, RequestClarification, SystemNotification, User};

class ClarificationNotificationService
{
    public function changed(RequestClarification $round, ConsultationCase $case, User $recipient, string $event, CaseEvent $caseEvent): void
    {
        $titles = ['requested' => 'Clarification requested', 'responded' => 'Clarification received', 'cancelled' => 'Clarification cancelled'];
        if (! isset($titles[$event])) throw new \InvalidArgumentException('Unsupported clarification notice.');
        if ($event !== 'requested') SystemNotification::where('delivery_key', 'like', 'clarification:'.$round->id.':requested:%')
            ->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
        // Recipient comes from the service's current locked participants, never the request payload.
        if ($recipient->trashed() || $recipient->account_status !== 'active'
            || ! in_array($recipient->role, [User::ROLE_STUDENT, User::ROLE_FACULTY], true)) return;
        SystemNotification::firstOrCreate(['delivery_key' => 'clarification:'.$round->id.':'.$event.':'.$recipient->id.':'.$recipient->role], [
            'user_id' => $recipient->id, 'recipient_role' => $recipient->role, 'notification_type' => 'clarification',
            'title' => $titles[$event], 'message' => 'Open the request to review the update.', 'consultation_case_id' => $case->id,
            'case_event_id' => $caseEvent->id, 'delivered_at' => now(),
        ]);
    }
}
