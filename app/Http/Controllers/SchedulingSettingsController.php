<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\SchedulingPolicyService;
use Illuminate\Http\Request;

class SchedulingSettingsController extends Controller
{
    public function index(Request $request, SchedulingPolicyService $policies)
    {
        $this->authorizeAdmin($request);
        $policy = $policies->current()->load('updater');
        return response()->view('proposal.scheduling-settings', ['policy' => $policy,
            'days' => SchedulingPolicyService::DAYS, 'durations' => SchedulingPolicyService::DURATIONS,
            'allowedDays' => $policies->allowedDays($policy)])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, SchedulingPolicyService $policies)
    {
        $this->authorizeAdmin($request);
        $policies->save($request->user(), $request->except(['_token', '_method']));
        return redirect()->route('admin.settings')->with('success', 'Scheduling settings saved.')->header('Cache-Control', 'no-store');
    }

    private function authorizeAdmin(Request $request): void
    {
        $actor = $request->user() ? User::find($request->user()->id) : null;
        abort_unless($actor && $actor->role === User::ROLE_ADMIN && $actor->account_status === 'active', 403);
    }
}
