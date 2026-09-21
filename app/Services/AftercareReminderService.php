<?php

namespace App\Services;

use App\Models\{CaseActionPlan, CaseActionPlanItem, ConsultationCase, OfficeCaseRecord, Referral, User};
use App\Support\{CaseAccess, OfficeRecordAccess, SchoolTime};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Generic, in-app reminders. Publication content and private office text never enter notifications. */
class AftercareReminderService
{
    public const TYPES = ['action_task_reminder', 'office_follow_up_reminder'];

    public function sendDueReminders(): int
    {
        $count = 0;
        $today = SchoolTime::today()->toDateString();
        CaseActionPlanItem::where('status', 'pending')->whereDate('due_on', '<=', $today)
            ->whereHas('plan', fn ($plan) => $plan->where('status', 'published')->whereNotNull('published_at'))
            ->with('plan.consultationCase')->chunkById(100, function ($items) use (&$count) {
                foreach ($items as $item) {
                    $case = $item->plan?->consultationCase;
                    if (!$case) continue;
                    $count += app(CaseLifecycleService::class)->withLockedCase($case, function ($request, $case) use ($item) {
                        $plan = CaseActionPlan::whereKey($item->case_action_plan_id)->where('consultation_case_id', $case->id)->lockForUpdate()->first();
                        $current = CaseActionPlanItem::whereKey($item->id)->where('case_action_plan_id', $plan?->id)->lockForUpdate()->first();
                        if (!$plan || !$current || $plan->status !== 'published' || !$plan->published_at || !$plan->published_revision
                            || $current->status !== 'pending' || in_array($case->case_status, CaseLifecycleService::TERMINAL_CASES, true)) return 0;
                        $due = $current->due_on->toDateString();
                        $phase = self::phase($due);
                        if (!$phase) return 0;
                        $key = 'task-due:'.$current->id.':'.$plan->published_revision.':'.$due.':'.$phase;
                        $delivered = 0;
                        foreach (array_unique([$case->student_id, $case->assigned_user_id]) as $id) {
                            $user = User::find($id);
                            if (!$user || !CaseAccess::canViewFull($case, $user)) continue;
                            $notice = app(NotificationService::class)->aftercareReminder($user, $key, 'action_task_reminder',
                                $phase === 'today' ? 'Action-plan task due today' : 'Action-plan task overdue',
                                'A published action-plan task is '.($phase === 'today' ? 'due today' : 'overdue').'. Open the case to review it.', $case);
                            if ($notice?->wasRecentlyCreated) $delivered++;
                        }
                        return $delivered;
                    });
                }
            });

        OfficeCaseRecord::where('status', 'published')->whereNotNull('published_at')
            ->where('record_type', 'guidance_intervention')->where('outcome', 'follow_up_planned')
            ->whereDate('follow_up_on', '<=', $today)->with(['consultationCase', 'referral'])
            ->chunkById(100, function ($records) use (&$count) {
                foreach ($records as $record) {
                    $case = $record->consultationCase;
                    if (!$case) continue;
                    // Match office mutations: participants, case lifecycle, referral, then record.
                    $target = $record->referral_id ? $record->referral?->target_user_id : $case->assigned_user_id;
                    if (!$target) continue;
                    $count += DB::transaction(function () use ($record, $case, $target) {
                        $snapshot = ConsultationCase::with(['request', 'appointment', 'referrals'])->findOrFail($case->id);
                        $participants = [$snapshot->student_id, $snapshot->assigned_user_id, $target,
                            $snapshot->request?->assigned_faculty_id, $snapshot->appointment?->provider_user_id];
                        foreach ($snapshot->referrals as $linked) {
                            $participants[] = $linked->target_user_id;
                            $participants[] = $linked->referred_by;
                        }
                        User::whereIn('id', array_unique(array_filter($participants)))->orderBy('id')->lockForUpdate()->get();
                        return app(CaseLifecycleService::class)->withLockedCase($case, function ($request, $case) use ($record, $target) {
                            $referral = $record->referral_id ? Referral::whereKey($record->referral_id)->lockForUpdate()->first() : null;
                            $current = OfficeCaseRecord::whereKey($record->id)->where('consultation_case_id', $case->id)->lockForUpdate()->first();
                            if (!$current || $current->status !== 'published' || !$current->published_at
                                || $current->record_type !== 'guidance_intervention' || $current->outcome !== 'follow_up_planned'
                                || !$current->follow_up_on || $current->referral_id !== $record->referral_id
                                || ($current->referral_id && !$referral)
                                || ($current->referral_id ? $referral?->target_user_id : $case->assigned_user_id) !== $target) return 0;
                            $user = User::find($target);
                            if (!$user || !OfficeRecordAccess::canWrite($case, $current->record_type, $referral, $user)) return 0;
                            $due = $current->follow_up_on->toDateString();
                            $phase = self::phase($due);
                            if (!$phase) return 0;
                            $key = 'office-due:'.$current->id.':'.$current->revision.':'.$due.':'.$phase;
                            $notice = app(NotificationService::class)->aftercareReminder($user, $key, 'office_follow_up_reminder',
                                $phase === 'today' ? 'Office follow-up due today' : 'Office follow-up overdue',
                                'A published office follow-up is '.($phase === 'today' ? 'due today' : 'overdue').'. Open the case to review it.', $case, $referral);
                            return $notice?->wasRecentlyCreated ? 1 : 0;
                        });
                    }, 5);
                }
            });
        return $count;
    }

    private static function phase(string $date): ?string
    {
        $today = SchoolTime::today()->toDateString();
        return $date > $today ? null : ($date === $today ? 'today' : 'overdue');
    }

    /** Match current source records in SQL so pagination, unread counts and read actions share the same guard. */
    public static function scopeCurrent(Builder $query, User $user): void
    {
        $today = SchoolTime::today()->toDateString();
        $query->whereNotIn('notification_type', self::TYPES)
            ->orWhere(function (Builder $task) use ($user, $today) {
                $task->where('notification_type', 'action_task_reminder')->whereNull('referral_id')->whereExists(function ($source) use ($user, $today) {
                    $source->selectRaw('1')->from('case_action_plan_items as reminder_items')
                        ->join('case_action_plans as reminder_plans', 'reminder_plans.id', '=', 'reminder_items.case_action_plan_id')
                        ->join('consultation_cases as reminder_cases', 'reminder_cases.id', '=', 'reminder_plans.consultation_case_id')
                        ->whereColumn('reminder_cases.id', 'system_notifications.consultation_case_id')
                        ->whereNotIn('reminder_cases.case_status', CaseLifecycleService::TERMINAL_CASES)
                        ->where($user->isStudent() ? 'reminder_cases.student_id' : 'reminder_cases.assigned_user_id', $user->id)
                        ->where('reminder_plans.status', 'published')->whereNotNull('reminder_plans.published_at')
                        ->where('reminder_items.status', 'pending')->whereDate('reminder_items.due_on', '<=', $today)
                        ->whereRaw('system_notifications.delivery_key = '.self::keySql('task-due:', 'reminder_items.id', 'reminder_plans.published_revision', 'reminder_items.due_on'), [$today]);
                });
            })->orWhere(function (Builder $office) use ($user, $today) {
                $office->where('notification_type', 'office_follow_up_reminder');
                if (!$user->isGuidanceSao()) { $office->whereRaw('1 = 0'); return; }
                $office->whereExists(function ($source) use ($user, $today) {
                    $source->selectRaw('1')->from('office_case_records as reminder_office')
                        ->join('consultation_cases as reminder_cases', 'reminder_cases.id', '=', 'reminder_office.consultation_case_id')
                        ->whereColumn('reminder_cases.id', 'system_notifications.consultation_case_id')
                        ->whereNotIn('reminder_cases.case_status', CaseLifecycleService::TERMINAL_CASES)
                        ->where('reminder_office.status', 'published')->whereNotNull('reminder_office.published_at')
                        ->where('reminder_office.record_type', 'guidance_intervention')->where('reminder_office.outcome', 'follow_up_planned')
                        ->whereDate('reminder_office.follow_up_on', '<=', $today)
                        ->whereRaw('system_notifications.delivery_key = '.self::keySql('office-due:', 'reminder_office.id', 'reminder_office.revision', 'reminder_office.follow_up_on'), [$today])
                        ->where(function ($access) use ($user) {
                            $access->where(function ($owned) use ($user) {
                                $owned->whereNull('reminder_office.referral_id')->whereNull('system_notifications.referral_id')
                                    ->where('reminder_cases.assigned_role', User::ROLE_GUIDANCE_SAO)->where('reminder_cases.assigned_user_id', $user->id);
                            })->orWhereExists(function ($referral) use ($user) {
                                $referral->selectRaw('1')->from('referrals as reminder_referrals')
                                    ->whereColumn('reminder_referrals.id', 'reminder_office.referral_id')
                                    ->whereColumn('reminder_referrals.id', 'system_notifications.referral_id')
                                    ->whereColumn('reminder_referrals.consultation_case_id', 'reminder_cases.id')
                                    ->where('reminder_referrals.target_role', User::ROLE_GUIDANCE_SAO)
                                    ->where('reminder_referrals.target_user_id', $user->id)->whereIn('reminder_referrals.status', ['accepted', 'in_progress']);
                            });
                        });
                });
            });
    }

    private static function keySql(string $prefix, string $id, string $revision, string $date): string
    {
        // Only static identifiers enter this expression; the Philippine date remains a bound parameter.
        $parts = ["'{$prefix}'", $id, "':'", $revision, "':'", "SUBSTR({$date}, 1, 10)", "':'",
            "CASE WHEN SUBSTR({$date}, 1, 10) = ? THEN 'today' ELSE 'overdue' END", "':'",
            'system_notifications.user_id', "':'", 'system_notifications.recipient_role'];
        return DB::getDriverName() === 'mysql' ? 'CONCAT('.implode(', ', $parts).')' : '('.implode(' || ', $parts).')';
    }
}
