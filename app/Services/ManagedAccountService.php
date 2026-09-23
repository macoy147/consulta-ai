<?php

namespace App\Services;

use App\Models\ConsultationCase;
use App\Models\AcademicTerm;
use App\Models\FacultyAssignment;
use App\Models\IntakeRoute;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ManagedAccountService
{
    public const ROLES = [User::ROLE_STUDENT, User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO];

    public function revision(User $user): string
    {
        $fields = ['id', 'name', 'email', 'institutional_id', 'role', 'account_status', 'department_name',
            'position_title', 'office_location', 'office_type', 'contact_number', 'password', 'remember_token', 'email_verified_at'];
        $snapshot = [];
        foreach ($fields as $field) $snapshot[$field] = $user->getRawOriginal($field);
        return hash_hmac('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function lockTarget(User $actor, User $target, string $revision): User
    {
        $accounts = User::whereIn('id', [$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $currentActor = $accounts->get($actor->id);
        $currentTarget = $accounts->get($target->id);
        abort_unless($currentActor?->isAdmin() && $currentActor->account_status === 'active', 403);
        abort_unless($currentTarget && $currentTarget->id !== $currentActor->id && in_array($currentTarget->role, self::ROLES, true), 403);
        if (! hash_equals($this->revision($currentTarget), $revision)) {
            throw ValidationException::withMessages(['account_revision' => 'This account changed. Refresh the page and try again.']);
        }
        return $currentTarget;
    }

    public function revokeResetTokens(array $emails): void
    {
        $table = config('auth.passwords.users.table');
        if (Schema::hasTable($table)) {
            $normalized = array_values(array_unique(array_map(fn ($email) => mb_strtolower($email), $emails)));
            DB::table($table)->whereIn(DB::raw('LOWER(email)'), $normalized)->delete();
        }
    }

    public function syncStaffProfile(User $user): void
    {
        $existing = DB::table('staff_profiles')->where('user_id', $user->id)->first();
        $values = ['employee_number' => $user->institutional_id, 'department_name' => $user->department_name,
            'office_name' => $user->office_location, 'updated_at' => now()];
        if ($existing) {
            DB::table('staff_profiles')->where('user_id', $user->id)->update($values);
        } else {
            DB::table('staff_profiles')->insert($values + ['user_id' => $user->id, 'created_at' => now(),
                'specialization' => $user->isFaculty() ? 'Academic Consultation' : null,
                'can_accept_consultations' => $user->isFaculty()]);
        }
    }

    public function assertCanDelete(User $user): void
    {
        // Match request creation: participants, terms, intake routes, then dependent adviser rows.
        $terms = AcademicTerm::orderBy('id')->sharedLock()->get();
        app(IntakeEligibilityService::class)->lockForMutation($user, ['account_status' => 'inactive'], deleting: true);
        app(StudentAdviserAssignmentService::class)->assertCanDelete($user, $terms);
        $assigned = IntakeRoute::where('mode', 'assigned')->where('recipient_user_id', $user->id)->exists()
            || ConsultationCase::whereNotIn('case_status', CaseLifecycleService::TERMINAL_CASES)
                ->where(fn ($query) => $query->where('assigned_user_id', $user->id)->orWhere('student_id', $user->id))->exists()
            || Referral::where('target_user_id', $user->id)->whereIn('status', ['pending', 'accepted', 'in_progress'])->exists()
            || FacultyAssignment::where('faculty_user_id', $user->id)->where('is_active', true)
                ->whereHas('classOffering', fn ($query) => $query->where('status', 'active')->whereHas('term', fn ($term) => $term->where('is_active', true)))->exists();
        if ($assigned) {
            throw ValidationException::withMessages(['account' => 'Resolve active assignments before deleting this account.']);
        }
    }
}
