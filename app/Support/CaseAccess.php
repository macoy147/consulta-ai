<?php

namespace App\Support;

use App\Models\ConsultationCase;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** The owning office retains its record; referrals share a separate, limited context. */
final class CaseAccess
{
    public static function scopeAcademicCases(Builder $query): Builder
    {
        return $query->whereIn('assigned_role', [User::ROLE_FACULTY, User::ROLE_DEAN])
            ->whereDoesntHave('request', fn (Builder $request) => $request->where('request_type', 'welfare'))
            ->whereDoesntHave('request.concernCategory', fn (Builder $category) => $category->where('category_code', 'student_welfare'));
    }

    public static function scopeFullCases(Builder $query, User $user): Builder
    {
        if ($user->isStudent()) {
            return $query->where('student_id', $user->id);
        }
        if ($user->isFaculty()) {
            return self::scopeAcademicCases($query)->where('assigned_user_id', $user->id);
        }
        if ($user->isGuidanceSao()) {
            return $query->where('assigned_role', User::ROLE_GUIDANCE_SAO)->where('assigned_user_id', $user->id);
        }
        if ($user->isDean()) {
            return self::scopeAcademicCases($query)->where(function (Builder $scope) use ($user) {
                $scope->where('assigned_user_id', $user->id);
                if (filled($user->department_name)) {
                    $scope->orWhereHas('assignedUser', fn (Builder $staff) => $staff
                        ->whereIn('role', [User::ROLE_FACULTY, User::ROLE_DEAN])
                        ->where('department_name', $user->department_name));
                }
            });
        }

        return $query->whereRaw('1 = 0');
    }

    public static function scopeIncomingReferrals(Builder $query, User $user): Builder
    {
        if (! $user->hasRole(User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('target_role', $user->role)->where(function (Builder $recipient) use ($user) {
            $recipient->where('target_user_id', $user->id)
                ->orWhere(fn (Builder $unclaimed) => $unclaimed->whereNull('target_user_id')->where('status', 'pending'));
        });
    }

    public static function scopeReferrals(Builder $query, User $user): Builder
    {
        if (! $user->hasRole(User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn (Builder $scope) => $scope->where('referred_by', $user->id)
            ->orWhere(fn (Builder $incoming) => self::scopeIncomingReferrals($incoming, $user)));
    }

    public static function scopeCases(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $scope) => $scope
            ->where(fn (Builder $full) => self::scopeFullCases($full, $user))
            ->orWhereHas('referrals', fn (Builder $referrals) => self::scopeReferrals($referrals, $user)));
    }

    public static function canView(ConsultationCase $case, User $user): bool
    {
        return self::scopeCases(ConsultationCase::query()->whereKey($case->id), $user)->exists();
    }

    public static function canViewFull(ConsultationCase $case, User $user): bool
    {
        return self::scopeFullCases(ConsultationCase::query()->whereKey($case->id), $user)->exists();
    }

    public static function canManage(ConsultationCase $case, User $user): bool
    {
        return ! $user->isStudent() && ! $user->isAdmin() && self::canViewFull($case, $user);
    }

    public static function canDocument(ConsultationCase $case, User $user): bool
    {
        return self::canManage($case, $user) || self::scopeIncomingReferrals($case->referrals()->getQuery(), $user)
            ->where('target_user_id', $user->id)->whereIn('status', ['accepted', 'in_progress'])->exists();
    }

    public static function canUpdateReferral(Referral $referral, User $user): bool
    {
        return self::scopeIncomingReferrals(Referral::query()->whereKey($referral->id), $user)->exists();
    }

    public static function referralStatuses(Referral $referral): array
    {
        return array_merge([$referral->status], match ($referral->status) {
            'pending' => ['accepted', 'declined'],
            'accepted' => ['in_progress', 'resolved', 'declined'],
            'in_progress' => ['resolved'],
            default => [],
        });
    }

    public static function scopeNotes(Builder $query, ConsultationCase $case, User $user): Builder
    {
        if ($user->isStudent()) {
            return $query->where('visibility_scope', 'student_visible');
        }
        if (! self::canView($case, $user) || $user->isAdmin()) {
            return $query->whereRaw('1 = 0');
        }
        if (! self::canViewFull($case, $user)) {
            return $query->where('author_user_id', $user->id);
        }

        $officeRoles = $user->isGuidanceSao() ? [User::ROLE_GUIDANCE_SAO] : [User::ROLE_FACULTY, User::ROLE_DEAN];

        return $query->where(fn (Builder $notes) => $notes->where('author_user_id', $user->id)
            ->orWhere(fn (Builder $team) => $team->whereIn('visibility_scope', ['case_team', 'student_visible'])
                ->whereHas('author', fn (Builder $author) => $author->whereIn('role', $officeRoles))));
    }
}
