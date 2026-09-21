<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountEmailService;
use App\Services\AuditService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmailVerificationController extends Controller
{
    public function notice(Request $request)
    {
        return response()->view('auth.verify-email', [
            'user' => $request->user(),
            'available' => app(AccountEmailService::class)->available(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function send(Request $request)
    {
        $result = app(AccountEmailService::class)->sendVerification($request->user());
        $message = match ($result) {
            'sent' => 'Verification email sent.',
            'verified' => 'Your email is verified.',
            'throttled' => 'Please wait one minute before requesting another verification email.',
            'unavailable' => 'Email verification is currently unavailable. Contact administration.',
            default => 'The verification email could not be sent. Try again later.',
        };

        return back()->with('status', $message)->with('status_type', in_array($result, ['sent', 'verified'], true) ? 'success' : 'warning');
    }

    public function verify(EmailVerificationRequest $request)
    {
        $verified = DB::transaction(function () use ($request) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->account_status === 'active'
                && hash_equals(sha1($user->getEmailForVerification()), (string) $request->route('hash')), 403);
            if ($user->hasVerifiedEmail()) return null;
            $user->markEmailAsVerified();
            app(AuditService::class)->log('account.email_verified', $user, $user);
            return $user;
        });
        if ($verified) event(new Verified($verified));

        return redirect()->route('verification.notice')->with('status', 'Your email is verified.');
    }
}
