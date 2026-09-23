<?php

namespace App\Services;

use App\Models\{AcademicTerm, IntakeRoute, StudentAdviserAssignment, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};
use InvalidArgumentException;
use LogicException;

class IntakeRoutingService
{
    public function codeForRole(string $role): string
    {
        return match ($role) {
            User::ROLE_FACULTY => 'faculty_adviser',
            User::ROLE_DEAN => 'dean',
            User::ROLE_GUIDANCE_SAO => 'guidance_sao',
            default => throw new InvalidArgumentException('Unsupported intake role.'),
        };
    }

    public function eligibleQuery(string $code, bool $singleEligible = false): Builder
    {
        $slot = IntakeRoute::SLOTS[$code] ?? throw new InvalidArgumentException('Unsupported intake route.');
        return User::where('role', $slot['role'])->where('account_status', 'active')
            ->when($singleEligible && $code === 'faculty_adviser', fn (Builder $query) => $query->where('position_title', 'Faculty Adviser'));
    }

    /** This snapshot obtains participant IDs only; it never authorizes a write. */
    public function snapshotForStudent(User $student, AcademicTerm $term, string $role, bool $adviserOverride = true): array
    {
        return $this->snapshot($role, $student->id, $term->id, $adviserOverride);
    }

    private function snapshot(string $role, ?int $studentId = null, ?int $termId = null, bool $adviserOverride = true): array
    {
        $code = $this->codeForRole($role);
        $route = IntakeRoute::where('route_code', $code)->first();
        $assignment = $adviserOverride && $studentId && $termId && $code === 'faculty_adviser'
            ? StudentAdviserAssignment::where('student_user_id', $studentId)->where('academic_term_id', $termId)->first() : null;
        $routeState = $this->routeState($route);
        $assignmentState = $this->assignmentState($assignment);
        $ids = [];
        if ($assignment?->mode === 'assigned') {
            $ids = array_filter([$assignment->faculty_user_id]);
        } elseif ($route?->mode === 'assigned') {
            $ids = array_filter([$route->recipient_user_id]);
        } elseif ($route?->mode === 'single_eligible') {
            $ids = $this->eligibleQuery($code, true)->orderBy('id')->limit(2)->pluck('id')->all();
        }
        // Supported eligibility writes bump this generation in their user-first transaction.
        if ($routeState !== $this->routeState(IntakeRoute::where('route_code', $code)->first())) $this->stale();
        if ($adviserOverride && $studentId && $termId && $code === 'faculty_adviser'
            && $assignmentState !== $this->assignmentState(StudentAdviserAssignment::where('student_user_id', $studentId)->where('academic_term_id', $termId)->first())) $this->stale();
        return ['role' => $role, 'code' => $code, 'student_id' => $studentId, 'term_id' => $termId, 'adviser_override' => $adviserOverride,
            'route' => $routeState, 'assignment' => $assignmentState, 'participant_ids' => array_values(array_map('intval', $ids))];
    }

    /** Caller holds sorted participant user locks and the uniquely current term lock. No late user lock is acquired here. */
    public function resolveForStudentLocked(array $snapshot, User $student, AcademicTerm $term, Collection $users): array
    {
        if (DB::transactionLevel() < 1) throw new LogicException('Intake resolution requires a transaction.');
        if (($snapshot['student_id'] ?? null) !== $student->id || ($snapshot['term_id'] ?? null) !== $term->id) $this->stale();
        abort_unless($student->role === User::ROLE_STUDENT && $student->account_status === 'active' && ! $student->trashed(), 403);
        $code = $this->codeForRole($snapshot['role']);
        $route = IntakeRoute::where('route_code', $code)->lockForUpdate()->first();
        if (($snapshot['route'] ?? null) !== $this->routeState($route)) $this->stale();
        $assignment = $snapshot['adviser_override'] && $code === 'faculty_adviser'
            ? StudentAdviserAssignment::where('student_user_id', $student->id)->where('academic_term_id', $term->id)->lockForUpdate()->first() : null;
        if (($snapshot['assignment'] ?? null) !== $this->assignmentState($assignment)) $this->stale();
        return $this->choose($snapshot, $route, $assignment, $users->keyBy('id'));
    }

    private function choose(array $snapshot, ?IntakeRoute $route, ?StudentAdviserAssignment $assignment, Collection $users): array
    {
        if (! $route || $route->revision < 0 || ! in_array($route->mode, IntakeRoute::MODES, true) || $route->mode === 'disabled') $this->unavailable();
        if ($route->mode === 'single_eligible' && $route->recipient_user_id !== null) $this->unavailable();
        if ($assignment && (! in_array($assignment->mode, ['assigned', 'global_default'], true) || $assignment->revision < 1
            || ($assignment->mode === 'global_default' && $assignment->faculty_user_id !== null))) $this->unavailable();
        $source = 'global_intake';
        if ($assignment?->mode === 'assigned') {
            $id = $assignment->faculty_user_id;
            $source = 'student_adviser';
        } elseif ($route->mode === 'assigned') {
            $id = $route->recipient_user_id;
        } else {
            if (count($snapshot['participant_ids']) !== 1) $this->unavailable();
            $id = $snapshot['participant_ids'][0];
        }
        $user = $id ? $users->get($id) : null;
        if (! $user || ! in_array((int) $id, $snapshot['participant_ids'], true) || $user->trashed()
            || $user->role !== $snapshot['role'] || $user->account_status !== 'active') $this->unavailable();
        if ($source === 'global_intake' && $route->mode === 'single_eligible' && $snapshot['code'] === 'faculty_adviser'
            && $user->position_title !== 'Faculty Adviser') $this->unavailable();
        return ['recipient' => $user, 'source' => $source, 'route_id' => $route->id, 'route_revision' => $route->revision,
            'assignment_id' => $assignment?->id, 'assignment_revision' => $assignment?->revision];
    }

    /** Read-only display resolution. Request creation must use the participant-first locked API. */
    public function resolve(string $role, bool $lock = false): User
    {
        if ($lock) throw new LogicException('Use the participant-first intake resolution API for writes.');
        $snapshot = $this->snapshot($role);
        $route = IntakeRoute::where('route_code', $snapshot['code'])->first();
        if ($snapshot['route'] !== $this->routeState($route)) $this->stale();
        return $this->choose($snapshot, $route, null,
            User::withTrashed()->whereKey($snapshot['participant_ids'])->get()->keyBy('id'))['recipient'];
    }

    public function resolveForStudent(User $student, AcademicTerm $term, string $role, bool $adviserOverride = true): array
    {
        $snapshot = $this->snapshotForStudent($student, $term, $role, $adviserOverride);
        $route = IntakeRoute::where('route_code', $snapshot['code'])->first();
        $assignment = $adviserOverride && $snapshot['code'] === 'faculty_adviser'
            ? StudentAdviserAssignment::where('student_user_id', $student->id)->where('academic_term_id', $term->id)->first() : null;
        if ($snapshot['route'] !== $this->routeState($route) || $snapshot['assignment'] !== $this->assignmentState($assignment)) $this->stale();
        return $this->choose($snapshot, $route, $assignment,
            User::withTrashed()->whereKey($snapshot['participant_ids'])->get()->keyBy('id'));
    }

    public function saveGlobal(IntakeRoute $route, array $input, User $actor): IntakeRoute
    {
        $data = Validator::make($input, ['mode' => ['required', Rule::in(IntakeRoute::MODES)],
            'recipient_user_id' => ['exclude_unless:mode,assigned', 'required_if:mode,assigned', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:0', 'max:4294967294']])->validate();
        $ids = array_values(array_unique(array_filter([$actor->id, $route->recipient_user_id, $data['recipient_user_id'] ?? null])));
        sort($ids, SORT_NUMERIC);
        return DB::transaction(function () use ($route, $data, $actor, $ids) {
            $users = User::withTrashed()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $admin = $users->get($actor->id);
            abort_unless($admin && $admin->role === User::ROLE_ADMIN && $admin->account_status === 'active' && ! $admin->trashed(), 403);
            $locked = IntakeRoute::whereKey($route->id)->lockForUpdate()->firstOrFail();
            abort_unless(isset(IntakeRoute::SLOTS[$locked->route_code]), 404);
            if ($locked->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'This assignment changed. Refresh the page and try again.']);
            }
            $recipient = $data['mode'] === 'assigned' ? $users->get((int) $data['recipient_user_id']) : null;
            if ($data['mode'] === 'assigned' && (! $recipient || $recipient->trashed() || $recipient->account_status !== 'active'
                || $recipient->role !== IntakeRoute::SLOTS[$locked->route_code]['role'])) {
                throw ValidationException::withMessages(['recipient_user_id' => 'Choose an active account with the required role.']);
            }
            $locked->update(['mode' => $data['mode'], 'recipient_user_id' => $recipient?->id,
                'updated_by' => $admin->id, 'revision' => $locked->revision + 1]);
            app(AuditService::class)->log('academic.intake_updated', $admin, $locked, [
                'assigned_role' => IntakeRoute::SLOTS[$locked->route_code]['role'], 'assigned_user_id' => $recipient?->id,
                'record_revision' => $locked->revision, 'intake_mode' => $locked->mode]);
            return $locked;
        }, 3);
    }

    public function status(IntakeRoute $route): array
    {
        if ($route->mode === 'disabled') return ['label' => 'Intake disabled', 'recipient' => null, 'available' => false];
        try {
            return ['label' => $route->mode === 'assigned' ? 'Assigned' : 'Single eligible account',
                'recipient' => $this->resolve(IntakeRoute::SLOTS[$route->route_code]['role']), 'available' => true];
        } catch (ValidationException) {
            return ['label' => 'Assignment required', 'recipient' => null, 'available' => false];
        }
    }

    private function routeState(?IntakeRoute $route): ?array
    {
        return $route ? ['id' => $route->id, 'mode' => $route->mode, 'recipient_user_id' => $route->recipient_user_id, 'revision' => $route->revision] : null;
    }

    private function assignmentState(?StudentAdviserAssignment $assignment): ?array
    {
        return $assignment ? ['id' => $assignment->id, 'mode' => $assignment->mode, 'faculty_user_id' => $assignment->faculty_user_id,
            'revision' => $assignment->revision] : null;
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['concern_description' => 'The consultation recipient changed. Refresh the page and try again.']);
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['concern_description' => 'An intake recipient has not been uniquely assigned. Contact administration.']);
    }
}
