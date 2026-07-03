<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditService
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'concern_description',
        'content',
        'minimum_necessary_summary',
        'outcome_summary',
        'summary',
    ];

    public function record(
        string $category,
        string $action,
        Model|string|null $auditable = null,
        ?User $actor = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
    ): AuditLog {
        $request = app()->bound('request') ? request() : null;

        return AuditLog::create([
            'actor_user_id' => $actor?->id ?? auth()->id(),
            'event_category' => $category,
            'action' => $action,
            'auditable_type' => $auditable instanceof Model ? $auditable::class : $auditable,
            'auditable_id' => $auditable instanceof Model ? $auditable->getKey() : null,
            'old_values_json' => $this->sanitize($oldValues),
            'new_values_json' => $this->sanitize($newValues),
            'reason' => $reason,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'occurred_at' => now(),
        ]);
    }

    private function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        return collect($values)
            ->except(self::SENSITIVE_KEYS)
            ->all();
    }
}
