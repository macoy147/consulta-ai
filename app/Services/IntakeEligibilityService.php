<?php

namespace App\Services;

use App\Models\{IntakeRoute,User};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Serializes supported account eligibility changes with intake snapshots. Call only after participant locks. */
class IntakeEligibilityService
{
    public function mutate(?User $lockedUser,array $nextAttributes,callable $write,bool $deleting=false): User
    {
        $routes=$this->lockForMutation($lockedUser,$nextAttributes,$deleting);
        $after=$this->state(array_replace($lockedUser?->getRawOriginal() ?? [],$nextAttributes));
        if($deleting)$after['deleted']=true;
        // This is a membership generation, not a new recipient designation. Preserve the configuration author/date.
        foreach($routes as $route)DB::table('intake_routes')->where('id',$route->id)->update(['revision'=>$route->revision+1]);
        $written=$write();
        if(!$written instanceof User || ($lockedUser && $written->id!==$lockedUser->id) || $this->state($written->getRawOriginal())!==$after)
            throw new LogicException('The account mutation did not match its declared eligibility state.');
        return $written;
    }

    /** Prelock after participants and any term locks, before a guarded mutation reads dependent assignment rows. */
    public function lockForMutation(?User $lockedUser,array $nextAttributes,bool $deleting=false): Collection
    {
        if(DB::transactionLevel()<1)throw new LogicException('Account eligibility writes require a participant-locked transaction.');
        $before=$lockedUser ? $this->state($lockedUser->getRawOriginal()) : null;
        $after=$this->state(array_replace($lockedUser?->getRawOriginal() ?? [],$nextAttributes));
        if($deleting)$after['deleted']=true;
        $codes=$this->affectedCodes($before,$after);
        $routes=IntakeRoute::whereIn('route_code',$codes)->orderBy('id')->lockForUpdate()->get();
        if($routes->count()!==count($codes) || $routes->contains(fn($route)=>$route->revision<0 || $route->revision>=4294967295))
            throw ValidationException::withMessages(['account'=>'Review intake configuration before changing this account.']);
        return $routes;
    }

    private function state(array $attributes): array
    {
        return ['role'=>$attributes['role'] ?? null,'account_status'=>$attributes['account_status'] ?? null,
            'position_title'=>$attributes['position_title'] ?? null,'deleted'=>($attributes['deleted_at'] ?? null)!==null];
    }

    private function affectedCodes(?array $before,array $after): array
    {
        $roleCode=fn($role)=>match(strtolower(trim((string)$role))){'faculty'=>'faculty_adviser','dean'=>'dean','guidance_sao'=>'guidance_sao',default=>null};
        $roles=array_values(array_unique(array_filter([$roleCode($before['role'] ?? null),$roleCode($after['role'])])));
        if(!$before)return $roles;
        if($before['role']!==$after['role'] || $before['account_status']!==$after['account_status'] || $before['deleted']!==$after['deleted'])return $roles;
        // Bump conservatively for all Faculty title changes; database collation may treat case/spacing as equivalent.
        if(in_array('faculty_adviser',$roles,true) && $before['position_title']!==$after['position_title'])return ['faculty_adviser'];
        return [];
    }
}
