<?php

namespace App\Models;

use App\Services\AftercareReminderService;
use App\Services\CaseLifecycleService;
use App\Services\ClarificationService;
use App\Support\CaseAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @method static \Illuminate\Database\Eloquent\Builder<static> visibleTo(\App\Models\User $user)
 *
 * @mixin Builder<static>
 */
class SystemNotification extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_read' => 'boolean', 'read_at' => 'datetime', 'delivered_at' => 'datetime', 'invalidated_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function consultationCase()
    {
        return $this->belongsTo(ConsultationCase::class);
    }

    public function appointment()
    {
        return $this->belongsTo(AppointmentSchedule::class, 'appointment_id');
    }

    public function referral()
    {
        return $this->belongsTo(Referral::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $query->where('user_id', $user->id)->where('recipient_role', $user->role)->whereNull('invalidated_at');
        if ($user->account_status !== 'active' || $user->trashed() || ! in_array($user->role, User::ROLES, true)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $access) use ($user) {
            $access->where(fn (Builder $account) => $account->whereNull('consultation_case_id')
                ->whereNull('referral_id')->whereIn('notification_type', ['account', 'study_load']));
            if (! $user->isAdmin()) {
                $access->orWhere(fn (Builder $case) => $case->whereNull('referral_id')
                    ->whereHas('consultationCase', fn (Builder $record) => CaseAccess::scopeFullCases($record, $user)));
                $access->orWhere(fn (Builder $referral) => $referral->whereNotNull('referral_id')
                    ->whereHas('referral', fn (Builder $record) => CaseAccess::scopeReferrals($record, $user)));
            }
        })->where(function (Builder $valid) use ($user) {
            $valid->where('notification_type', '!=', 'appointment_reminder')
                ->orWhere(fn (Builder $reminder) => $reminder
                    ->whereHas('appointment', fn (Builder $appointment) => $appointment->where('status', 'confirmed')
                        ->whereColumn('appointments.consultation_case_id', 'system_notifications.consultation_case_id')
                        ->where('scheduled_start', '>', now())
                        ->where($user->isStudent() ? 'student_id' : 'provider_user_id', $user->id)
                        ->whereHas('faculty', fn (Builder $provider) => $provider->where('account_status', 'active'))
                        ->whereHas('student', fn (Builder $student) => $student->where('account_status', 'active'))
                        ->whereHas('consultationCase', fn (Builder $case) => $case
                            ->whereColumn('consultation_cases.current_appointment_id', 'appointments.id')
                            ->whereColumn('consultation_cases.assigned_user_id', 'appointments.provider_user_id')
                            ->whereColumn('consultation_cases.student_id', 'appointments.student_id')))
                    ->whereHas('consultationCase', fn (Builder $case) => $case->whereNotIn('case_status', CaseLifecycleService::TERMINAL_CASES)));
        })->where(fn (Builder $current) => AftercareReminderService::scopeCurrent($current, $user));
    }

    public static function inboxRoute(User $user): string
    {
        return ($user->isGuidanceSao() ? 'guidance' : $user->role).'.notifications.index';
    }

    public function actionPath(): ?string
    {
        $user = auth()->user();
        if (! $user || ! self::visibleTo($user)->whereKey($this->id)->exists()) {
            return null;
        }
        if ($this->consultation_case_id) {
            if ($this->notification_type === 'clarification') {
                $request = ConsultationRequest::whereHas('consultationCase', fn ($query) => $query->whereKey($this->consultation_case_id))->first();
                if (! $request || ! app(ClarificationService::class)->canRead($request, $user)) {
                    return null;
                }

                return route(($user->isStudent() ? 'student' : 'faculty').'.requests.show', $request, false).'#request-clarifications';
            }
            $prefix = $user->isGuidanceSao() ? 'guidance' : $user->role;

            return route($prefix.'.cases.show', $this->consultation_case_id, false);
        }
        if ($this->notification_type === 'study_load') {
            if ($user->isAdmin()) {
                return route('admin.study-load.submissions.index', [], false);
            }
            if ($user->isStudent()) {
                return route('student.study-load', [], false);
            }

            return null;
        }

        return $this->notification_type === 'account' ? route('settings.index', [], false) : null;
    }
}
