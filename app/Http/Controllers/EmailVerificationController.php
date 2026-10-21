<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountEmailService;
use App\Services\AuditService;
use App\Services\EmailVerificationCodeService;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class EmailVerificationController extends Controller
{
    public function notice(Request $request)
    {
        $email = app(AccountEmailService::class);
        $method = $email->verificationMethod();

        return response()->view('auth.verify-email', [
            'user' => $request->user(),
            'available' => $email->verificationAvailable(),
            'verificationMethod' => $method,
            'academicStudyLoad' => $request->user()->isStudent() && $request->user()->hasVerifiedEmail()
                ? \App\Models\StudyLoad::currentVerifiedForStudent($request->user())
                : null,
            // An already delivered code remains usable during a mail outage.
            'challenge' => $method === 'code'
                ? app(EmailVerificationCodeService::class)->challengeFor($request->user())
                : null,
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function send(Request $request)
    {
        $result = app(AccountEmailService::class)->sendVerification($request->user());
        $message = match ($result) {
            'sent' => 'Verification email sent.',
            'verified' => 'Your email is verified.',
            'throttled' => 'Please wait before requesting another verification email.',
            'unavailable' => 'Email verification is currently unavailable. Contact administration.',
            'outdated' => 'This verification request changed. Refresh the page and try again.',
            default => 'The verification email could not be sent. Try again later.',
        };
        if ($result === 'throttled' && app(AccountEmailService::class)->verificationMethod() === 'link') {
            $message = 'Please wait one minute before requesting another verification email.';
        }

        return back()->with('status', $message)
            ->with('status_type', in_array($result, ['sent', 'verified'], true) ? 'success' : 'warning')
            ->header('Cache-Control', 'no-store, private');
    }

    public function verifyCode(Request $request)
    {
        $validator = Validator::make($request->only(['challenge_id', 'verification_code']), [
            'challenge_id' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'verification_code' => ['required', 'string', 'regex:/\A[0-9]{8}\z/'],
        ], [
            'challenge_id.required' => 'Request a verification code first.',
            'challenge_id.string' => 'Refresh the page and try again.',
            'challenge_id.regex' => 'Refresh the page and try again.',
            'verification_code.required' => 'Enter the verification code.',
            'verification_code.string' => 'Enter the eight-digit verification code.',
            'verification_code.regex' => 'Enter the eight-digit verification code.',
        ]);
        if ($validator->fails()) {
            return redirect()->route('verification.notice')->withErrors($validator)
                ->header('Cache-Control', 'no-store, private');
        }

        $data = $validator->validated();
        $result = app(EmailVerificationCodeService::class)->verify(
            $request->user(), $data['challenge_id'], $data['verification_code'],
        );
        if (in_array($result, ['verified', 'already_verified'], true)) {
            return redirect()->route('verification.notice')->with('status', 'Your email is verified.')
                ->header('Cache-Control', 'no-store, private');
        }

        $message = match ($result) {
            'expired' => 'This verification code has expired. Request a new code.',
            'exhausted' => 'This code is no longer available. Request a new code.',
            'outdated' => 'This verification request changed. Refresh the page and try again.',
            'unavailable' => 'Email verification is currently unavailable. Contact administration.',
            default => 'The verification code is invalid. Check the code and try again.',
        };
        return redirect()->route('verification.notice')->withErrors(['verification_code' => $message])
            ->header('Cache-Control', 'no-store, private');
    }

    public function verify(EmailVerificationRequest $request)
    {
        $verified = DB::transaction(function () use ($request) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->account_status === 'active'
                && hash_equals(sha1($user->getEmailForVerification()), (string) $request->route('hash')), 403);
            app(EmailVerificationCodeService::class)->revokeLocked($user);
            if ($user->hasVerifiedEmail()) return null;
            $user->markEmailAsVerified();
            app(AuditService::class)->log('account.email_verified', $user, $user);
            return $user;
        });
        if ($verified) event(new Verified($verified));

        return redirect()->route('verification.notice')->with('status', 'Your email is verified.');
    }
}
