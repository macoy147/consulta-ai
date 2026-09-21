<?php

namespace App\Http\Middleware;

use App\Services\AccountEmailService;
use Closure;
use Illuminate\Http\Request;

class EnsureConfiguredEmailIsVerified
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->routeIs('logout', 'profile.*', 'verification.*')
            && app(AccountEmailService::class)->verificationRequired()
            && $request->user() && ! $request->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }
        return $next($request);
    }
}
