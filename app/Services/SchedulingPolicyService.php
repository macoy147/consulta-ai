<?php

namespace App\Services;

use App\Models\{SchedulingPolicy, User};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};

class SchedulingPolicyService
{
    public const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    public const DURATIONS = [15, 30, 45, 60, 90, 120];
    public const DEFAULTS = ['availability_preview_days' => 21, 'appointment_suggestion_days' => 28,
        'default_slot_duration_minutes' => 30, 'appointment_reminder_hours' => 24, 'allowed_weekday_mask' => 127];

    /** A shared current read belongs inside a participant-locked scheduling transaction. */
    public function current(bool $forWrite = false): SchedulingPolicy
    {
        if ($forWrite && DB::transactionLevel() < 1) throw new \LogicException('A locked policy read requires a transaction.');
        $policy = SchedulingPolicy::whereKey(1)->when($forWrite, fn ($query) => $query->sharedLock())->first();
        $this->assertStored($policy);
        return $policy;
    }

    public function save(User $actor, array $input): SchedulingPolicy
    {
        return DB::transaction(function () use ($actor, $input) {
            $actor = User::withTrashed()->whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($actor && !$actor->trashed() && $actor->role === User::ROLE_ADMIN && $actor->account_status === 'active', 403);
            $allowed = ['availability_preview_days', 'appointment_suggestion_days', 'default_slot_duration_minutes',
                'appointment_reminder_hours', 'allowed_weekdays', 'revision'];
            if (array_diff(array_keys($input), $allowed)) throw ValidationException::withMessages(['settings' => 'The settings contain unsupported fields.']);
            $data = Validator::make($input, [
                'availability_preview_days' => ['required', 'integer', 'between:1,90'],
                'appointment_suggestion_days' => ['required', 'integer', 'between:1,90'],
                'default_slot_duration_minutes' => ['required', 'integer', Rule::in(self::DURATIONS)],
                'appointment_reminder_hours' => ['required', 'integer', 'between:1,168'],
                'allowed_weekdays' => ['required', 'array', 'min:1', 'max:7'],
                'allowed_weekdays.*' => ['required', 'string', 'distinct:strict', Rule::in(self::DAYS)],
                'revision' => ['required', 'integer', 'between:1,4294967295'],
            ])->validate();
            $policy = SchedulingPolicy::whereKey(1)->lockForUpdate()->first();
            $this->assertStored($policy);
            if ($policy->revision !== (int) $data['revision'] || $policy->revision >= 4294967295) {
                throw ValidationException::withMessages(['revision' => 'These settings have changed. Refresh the page and review the current values.']);
            }
            $before = $policy->only(array_keys(self::DEFAULTS));
            $values = [];
            foreach (array_keys(self::DEFAULTS) as $field) {
                if ($field !== 'allowed_weekday_mask') $values[$field] = (int) $data[$field];
            }
            $values['allowed_weekday_mask'] = array_reduce($data['allowed_weekdays'],
                fn (int $mask, string $day) => $mask | (1 << array_search($day, self::DAYS, true)), 0);
            $policy->fill($values + ['revision' => $policy->revision + 1, 'updated_by' => $actor->id])->save();
            $facts = ['record_revision' => $policy->revision];
            foreach ($values as $field => $value) { $facts[$field] = $value; $facts['previous_'.$field] = $before[$field]; }
            app(AuditService::class)->log('scheduling.policy_updated', $actor, $policy, $facts);
            return $policy;
        }, 5);
    }

    public function allowedDays(SchedulingPolicy $policy): array
    {
        return array_values(array_filter(self::DAYS, fn ($day) => $this->allowsDay($policy, $day)));
    }

    public function allowsDay(SchedulingPolicy $policy, string $day): bool
    {
        $index = array_search($day, self::DAYS, true);
        return $index !== false && ($policy->allowed_weekday_mask & (1 << $index)) !== 0;
    }

    private function assertStored(?SchedulingPolicy $policy): void
    {
        abort_unless($policy && $policy->id === 1 && $policy->revision >= 1 && $policy->revision <= 4294967295
            && $policy->availability_preview_days >= 1 && $policy->availability_preview_days <= 90
            && $policy->appointment_suggestion_days >= 1 && $policy->appointment_suggestion_days <= 90
            && in_array($policy->default_slot_duration_minutes, self::DURATIONS, true)
            && $policy->appointment_reminder_hours >= 1 && $policy->appointment_reminder_hours <= 168
            && $policy->allowed_weekday_mask >= 1 && $policy->allowed_weekday_mask <= 127,
            503, 'Scheduling settings are unavailable. Contact an administrator.');
    }
}
