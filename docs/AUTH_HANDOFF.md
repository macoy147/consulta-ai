# Authentication protection handoff

## December 1, 2026: user-authorized temporary local email-verification pause

The main version-3.0 checkout now uses `AUTH_REQUIRE_VERIFIED_EMAIL=false` in its ignored local `.env`, explicitly authorized by the user for overall functional review. This temporary instruction supersedes the earlier mandatory-email access rule during that review. Source defaults and `.env.example` remain `true`; registration, role permissions, active-account checks and mandatory case HITL gates are unchanged. No accounts were marked verified, and no working database records, credentials, keys, SMTP configuration or services were changed.

Configuration-only loading confirmed the effective local flag is false and no configuration cache exists. Focused isolated checks passed **33 tests / 496 assertions**, with zero errors, failures or skips. The working database was not connected to. Restore `AUTH_REQUIRE_VERIFIED_EMAIL=true` after review; unverified accounts will then require real verification. Refresh and open `/dashboard` if an existing session remains on the verification notice. See [LOCAL_FUNCTIONAL_REVIEW_MODE.md](LOCAL_FUNCTIONAL_REVIEW_MODE.md).

## December 1, 2026: clear Student and Staff sign-in entries

Public navigation and landing actions now expose Student sign in and Staff sign in. The staff form names Faculty, Dean, Guidance / SAO and Admin; student registration stays on the Student path. Both forms retain the existing shared login POST, stored-role dashboard routing and required email verification. The original `/login` remains available. Narrow-screen styles retain both buttons, and entry links include current-page and visible keyboard-focus styling.

New isolated HTTP/Blade/login coverage passed **21 tests / 236 assertions**. Full serial regression passed **1,559 tests / 12,918 assertions**, with zero errors, failures or skips. Browser access remains unavailable, so visual desktop/mobile and real keyboard acceptance are unverified. No working MySQL connection, migration, record/key/environment change, SMTP operation, Qwen/rubric change or D-clone checkout/merge occurred. Existing Admin provisioning and email delivery gaps remain. Details: [AUTH_LOGIN_UI_HANDOFF.md](AUTH_LOGIN_UI_HANDOFF.md).

Updated: 2026-09-16. Implemented in the separate 90 Percent Development application only.

## Completed behavior

- September 18 adds transactional registration/profile/password and authentication audit, anonymous failed/throttled attempts, fail-closed successful login on audit failure, and session invalidation even when logout/inactive-account audit fails. See AUDIT_HANDOFF.md for tests and privacy scope. The full combined time/audit milestone passed 192 tests / 1,588 assertions; the original counts below are historical.
- Login allows five unsuccessful authentication attempts within a 60-second window for the normalized email and client IP pair. Further attempts, including a correct password, receive a concise retry message until the window expires.
- Email case and surrounding whitespace cannot create a fresh attempt bucket. Cache keys hash the email/IP combination instead of storing the address directly in the key.
- Another account at the same address, or the same account from another client IP, has an independent limit. This is an account/IP safeguard, not a complete distributed-abuse defense.
- Successful login clears earlier failed attempts and regenerates both session identifier and CSRF token. Registration also regenerates the session after authentication. Logout invalidation remains in place.
- Login normalizes email and uses a case-insensitive lookup, including existing mixed-case records in SQLite. Registration stores normalized email and rejects a case-insensitive duplicate, including a soft-deleted account's address.
- Missing accounts and wrong passwords share the existing generic error. Only email is retained as old input; passwords are not deliberately logged or flashed.
- Inactive accounts remain unable to sign in. A correct-password inactive attempt counts toward the limit, invalidates the session, and does not update last-login time.
- Email/password types and bounds are validated. Registration rejects invalid password types, embedded null bytes, and values over bcrypt's 72-byte input boundary, including multibyte values that would otherwise pass a character count.
- Public registration continues to create only a Student account; submitted privileged-role values are ignored. Existing seeded roles remain usable.

## Files and integration

- `app/Http/Controllers/AuthController.php`
- `tests/Feature/AuthProtectionTest.php`

The limiter is enforced in the active controller; no route or middleware changes are required. Laravel's configured cache store must persist between requests in normal operation. The separate application's current file cache supports that without adding a database table. Tests use the array store only within isolated test runs.

## Validation

- New authentication protection tests: **11 passed / 113 assertions**.
- Existing role access/password tests: **6 passed / 58 assertions**.
- Both changed PHP files passed syntax checks.
- Tests used SQLite `:memory:`, array session/cache, and private scratch storage under workspace-root `.tmp/auth-protection-20260916/storage`. No baseline or development working records were reset or reseeded.

The tests cover expiry, correct-password lockout, case/whitespace normalization, account/IP isolation, successful-login reset, session/token regeneration, inactive denial, generic credential errors, password input safety, duplicate email, and Student-only registration. Wider application regression is recorded separately in READINESS_PLAN.md by the coordinating task.

## Remaining scope

This slice improves readiness item R20; it does not complete password recovery, institutional email verification, staff provisioning, or the manuscript's entire registration requirement. Email-code activation was deliberately not added in this bounded task. Distributed attempts, shared cache across multiple servers, proxy trust configuration, and production deployment policy need their own acceptance work before public deployment. No manuscript/model or existing authentication-role contract was silently changed.
