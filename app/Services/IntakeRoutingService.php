<?php

namespace App\Services;

use App\Models\IntakeRoute;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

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

    /** Resolve while holding the intake row and recipient locks inside request creation. */
    public function resolve(string $role, bool $lock = false): User
    {
        $code = $this->codeForRole($role);
        $route = IntakeRoute::where('route_code', $code)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
        if (! $route || ! in_array($route->mode, IntakeRoute::MODES, true) || $route->mode === 'disabled') {
            $this->unavailable();
        }

        if ($route->mode === 'assigned') {
            // A deleted/deactivated/reclassified recipient never enables fallback.
            $recipient = $this->eligibleQuery($code)->whereKey($route->recipient_user_id)
                ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
            if (! $recipient) {
                $this->unavailable();
            }
            return $recipient;
        }

        $recipients = $this->eligibleQuery($code, true)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->orderBy('id')->limit(2)->get();
        if ($recipients->count() !== 1) {
            $this->unavailable();
        }
        return $recipients->first();
    }

    public function status(IntakeRoute $route): array
    {
        if ($route->mode === 'disabled') {
            return ['label' => 'Intake disabled', 'recipient' => null, 'available' => false];
        }
        try {
            $recipient = $this->resolve(IntakeRoute::SLOTS[$route->route_code]['role']);
            return ['label' => $route->mode === 'assigned' ? 'Assigned' : 'Single eligible account', 'recipient' => $recipient, 'available' => true];
        } catch (ValidationException) {
            return ['label' => 'Assignment required', 'recipient' => null, 'available' => false];
        }
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages([
            'concern_description' => 'An intake recipient has not been uniquely assigned. Contact administration.',
        ]);
    }
}
