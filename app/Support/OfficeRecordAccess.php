<?php

namespace App\Support;

use App\Models\{ConsultationCase, OfficeCaseRecord, Referral, User};
use App\Services\CaseLifecycleService;

final class OfficeRecordAccess
{
    public static function typeFor(User $user): ?string
    {
        return match ($user->role) {
            User::ROLE_DEAN=>'dean_decision', User::ROLE_GUIDANCE_SAO=>'guidance_intervention', default=>null,
        };
    }

    public static function validReferral(ConsultationCase $case, string $type, ?Referral $referral): bool
    {
        $role = $type === 'dean_decision' ? User::ROLE_DEAN : User::ROLE_GUIDANCE_SAO;
        return $referral && $referral->consultation_case_id === $case->id && $referral->target_role === $role;
    }

    public static function canReadPrivate(ConsultationCase $case, OfficeCaseRecord $record, User $user): bool
    {
        if (self::typeFor($user) !== $record->record_type) return false;
        if ($record->referral_id && !self::validReferral($case,$record->record_type,$record->referral)) return false;
        return CaseAccess::canManage($case,$user) || ($record->referral
            && $record->referral->target_user_id === $user->id
            && in_array($record->referral->status,['accepted','in_progress','resolved','declined'],true));
    }

    public static function canWrite(ConsultationCase $case, string $type, ?Referral $referral, User $user): bool
    {
        if ($user->account_status !== 'active' || self::typeFor($user) !== $type
            || in_array($case->case_status,CaseLifecycleService::TERMINAL_CASES,true)) return false;
        return $referral
            ? self::validReferral($case,$type,$referral) && $referral->target_user_id === $user->id
                && in_array($referral->status,['accepted','in_progress'],true)
            : CaseAccess::canManage($case,$user);
    }

    public static function canReadStaffSummary(ConsultationCase $case, OfficeCaseRecord $record, User $user): bool
    {
        if (!$user->hasRole(User::ROLE_FACULTY,User::ROLE_DEAN,User::ROLE_GUIDANCE_SAO)) return false;
        if ($case->assigned_user_id === $user->id && CaseAccess::canManage($case,$user)) return true;
        return self::validReferral($case,$record->record_type,$record->referral)
            && $record->referral->referred_by === $user->id
            && CaseAccess::scopeReferrals(Referral::whereKey($record->referral_id),$user)->exists();
    }
}
