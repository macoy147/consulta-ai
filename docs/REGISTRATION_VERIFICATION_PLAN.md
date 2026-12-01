# Registration verification and delivery plan

Updated November 1, 2026 (Asia/Manila). Status: local MySQL startup compatibility corrected; real email delivery blocked by unconfigured project SMTP.

## Execution checkpoint

The existing MySQL database is the confirmed active database. The startup check now accepts the configured local application schema while retaining this checkout's storage and session-cookie checks. A read-only connection check passed. No database, key, storage or SMTP setting was changed; no database was created, reset, reseeded or migrated. The legacy SQLite backup/upgrade helper has an explicit SQLite-only guard before connection, and cannot inherit MySQL access from the corrected startup check.

Final verification passed **106 tests / 1,521 assertions**, with zero errors, failures or skipped tests, in 24.367 seconds: 97 authentication/recovery/email-code tests plus nine startup boundary cases. The boundaries cover effective URL configuration, refusal of remote/system schemas, missing schema configuration, inappropriate SQLite/session settings and the upgrade helper's MySQL refusal. Functional tests used SQLite in memory; no functional test targeted working MySQL records. Both guard scripts and the unit-test file passed PHP syntax checks. Private evidence is under `.tmp/registration-fix-20261101/`, including the final PHPUnit report under `tests/results/` and `results/local-startup-check.txt`.

There is no working SMTP sender configured: the effective local mailer remains `log`, the SMTP host points to loopback and the SMTP username/password are empty. Delivery work is stopped at this configuration dependency. The existing project SMTP service must be configured before actual inbox verification can be completed. No Gmail address, password, provider account or replacement service was invented. Registration still requires verification; accounts are not auto-verified and the access gate is not bypassed.

The supplied oral-defense PDF's registration and access descriptions were reviewed as reference material, including PDF page 51 (printed page 40) and pages 78-79 (printed pages 66-67). They describe email verification and allowed Student registration. Document content does not authorize creating providers, granting privileged roles or changing working records. Phone OTP remains a separately scoped proposal.

## Delivery requirements

Registration verification must deliver the existing eight-digit email code to real inboxes, including Gmail, using the existing project SMTP service. A local capture mailbox alone does not meet this requirement. Gmail recipients do not require a Gmail sending account. The working sender configuration is missing and must be supplied locally.

Phone-number ownership verification by SMS OTP is a proposed addition. Its provider, cost limits, supported destinations and access policy remain undecided. No SMS implementation or change to the registration requirements has been made.

## Inspected implementation

| Area | Current state |
| --- | --- |
| Public registration | Collects name, eight-digit Student ID, email, password and password confirmation. Creates an unverified Student; submitted privileged roles cannot grant access. There is no phone field on this form. |
| Email verification | Implemented eight-digit code, ten-minute expiry, five incorrect guesses, one-minute send cooldown and five sends in a rolling fifteen-minute window. Verification is bound to the authenticated account and its current address. |
| Source defaults | `AUTH_EMAIL_ENABLED=true`, `AUTH_EMAIL_VERIFICATION_METHOD=code`, `AUTH_REQUIRE_VERIFIED_EMAIL=true`. Earlier September handoff defaults are historical. |
| Inspected local settings | The same three authentication switches are enabled, but `MAIL_MAILER=log`. The configured SMTP username and password are empty. No Laravel configuration cache was present during inspection. |
| Delivery availability | `AccountEmailService` rejects the log transport for account email. A newly registered, unverified account remains gated while delivery is unavailable. |
| Contact number | Nullable `users.contact_number`, accepted as a string of up to 30 characters through Profile and Admin account forms. This validation does not establish phone-number validity or ownership. |
| Phone verification | No phone verification timestamp, SMS challenge service, verification routes or configured SMS delivery provider were found in the inspected implementation. |
| Local startup | The initial port8002 HTTP check failed. The corrected `tools/verify-development.php` now accepts the configured local MySQL application database; its read-only connection check passes. The SQLite upgrade helper explicitly refuses MySQL. No working server/reminder start or database conversion was performed. |

Source references: [registration controller](../app/Http/Controllers/AuthController.php), [registration form](../resources/views/auth/register.blade.php), [authentication defaults](../config/authentication.php), [account-email service](../app/Services/AccountEmailService.php), [code service](../app/Services/EmailVerificationCodeService.php), [profile controller](../app/Http/Controllers/ProfileController.php), [profile form](../resources/views/profile/edit.blade.php), [Admin account controller](../app/Http/Controllers/AdminAccountController.php) and [startup guard](../tools/verify-development.php).

## Existing verification evidence

The November 1 focused run passed **97 tests / 1,485 assertions**, with zero errors, failures or skipped tests. The selected classes were AuthenticationPolicyTest, AuthProtectionTest, AccountRecoveryTest, EmailVerificationCodeTest and EmailVerificationCodeHttpTest. The run used SQLite `:memory:`, fake notifications/array mail, a test-only key and separate storage, compiled views and bootstrap-cache paths.

Coverage includes Student-only registration, duplicate-email handling, required-verification gates, successful/invalid/expired/stale codes, resend and attempt limits, delivery outages, signed-link compatibility and password recovery. These checks establish application behavior under isolated tests; they do not establish delivery to Gmail or SMS receipt.

Private evidence is retained under `.tmp/registration-check-20261101-16ce25c9/results/`: `phpunit-final.xml`, `phpunit-final-output.txt`, `final-run-status.json`, `preservation.json` and `CHECKPOINT.md`. The final run took 26.655 seconds. All 356 baseline source/configuration files, including `.env`, were unchanged after testing. Initial launcher-filter and Windows cache-path setup failures are retained separately; the successful run used native PHP and workspace-relative cache overrides. No test reset, migration, registration or email send targeted the working database.

## Phase 1: real email delivery

1. Retain the existing MySQL database, storage, application key and port8002/cookie settings. The startup mismatch has been corrected and a read-only connection check passed. Do not reset, reseed, create a replacement SQLite database or infer that a conversion has occurred.
2. Use the existing project SMTP service and its authorized sender. Its working configuration has not been supplied; stop delivery changes until it is available. Do not invent a Gmail address or substitute another provider.
3. Obtain the existing service's host, port, TLS requirements and authorized sender. Enter its credentials locally in ignored settings; never put them in documentation, source or chat. The Gmail protocol/app-password references below are background only and do not establish that Gmail is the selected sending provider.
4. Configure the existing SMTP transport's host, port, TLS scheme, credentials and authorized From address in ignored local settings. Retain email-code verification and the required-verification policy. Keep `APP_URL` consistent with the actual application URL, refresh configuration as appropriate and restart only the identified active version-3.0 process.
5. Rehearse registration and verification against a disposable fixture, then demonstrate actual delivery to an authorized, controlled Gmail inbox. Confirm the message is received, the valid code verifies the matching account, invalid/expired codes fail and resend/outage behavior remains bounded. An SMTP acceptance response alone is insufficient evidence of inbox receipt.
6. Record the transport, receipt result and preservation checks without retaining plaintext codes, credentials, private addresses or message bodies in tracked documentation. Existing pending accounts should use the normal resend flow; verification must not be backfilled manually.

The current evidence supports this configuration-first approach. No change to the email verification algorithm is proposed solely to replace the log transport.

## Phase 2: phone OTP design

Phone OTP requires a separate implementation and delivery service. The existing contact-number field is not an SMS verification mechanism.

Before implementation, decide whether phone verification is an optional additional contact check or a mandatory registration requirement. Also decide whether it belongs on Profile or public registration. Email verification should remain independently represented; an SMS result must not silently verify an email address. Login MFA and SMS account recovery are separate policies and are not included merely by proposing phone ownership verification.

The initial design should address:

- Phone parsing and international normalization, including Philippine `+63` numbers, with explicit supported countries and SMS-capable destinations. Preserve existing contact data and treat it as unverified until ownership is demonstrated.
- A verification provider with confirmed Philippine delivery support, an authorized account, credentials and agreed spending limits. Provider selection and current prices remain open; Twilio Verify is a documented example, not a selected service.
- Independent verification status for the current phone number, with challenge or provider-reference state bound to the account, number and purpose. Exact schema and migration design remain pending. Do not reuse `email_verified_at` or overwrite the email challenge state.
- Expiry, single use, bounded attempts, resend cooldowns and limits per account, number and client address, together with a sending budget. Final code length and timing must match the chosen provider and declared policy.
- Authenticated number changes, stale-form rejection and revocation of outstanding challenges when either the owner or an Administrator changes the number, deactivates or deletes the account. A changed number must require fresh verification.
- Explicit send actions and clear recipient confirmation, controlled exposure of numbers, generic delivery failures and safe audit events. Raw OTPs must not enter URLs, flashed input, general logs or audit facts. Existing numbers must not receive unsolicited bulk verification messages.
- Recovery and access behavior for missing phones and delivery outages, followed by isolated functional/boundary tests and actual receipt tests on controlled numbers. Verify number changes and provider failures without affecting existing email verification or account roles.

Phone verification demonstrates control of a number at the time of verification; it does not establish institutional identity or implement login MFA by itself.

## Documentation change record

The earlier planning update changed documentation only and recorded 97 passing tests. The subsequent execution changes are confined to the local startup check, the SQLite-only upgrade entry guard, their boundary tests and setup/checkpoint documentation. Application controllers, routes, models, mail configuration, `.env`, database schema, records, encryption keys and private storage remain unchanged. No external email/SMS message or working migration was performed. Registration delivery remains incomplete until the existing SMTP sender is configured and actual inbox receipt is demonstrated.

## Primary service references

- [Google: Gmail SMTP protocols and authentication](https://developers.google.com/workspace/gmail/imap/imap-smtp).
- [Google: app passwords and eligibility](https://support.google.com/accounts/answer/185833).
- [Twilio: Verify API channels](https://www.twilio.com/docs/verify/api).
- [Twilio: phone-number format and verification resources](https://www.twilio.com/docs/verify/api/verification).
- [Twilio: verification design and retry practices](https://www.twilio.com/docs/verify/developer-best-practices).
