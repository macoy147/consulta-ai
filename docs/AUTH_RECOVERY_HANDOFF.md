# Account recovery and email verification

Numeric-code update: optional eight-digit verification is committed locally with a signed-link default. Expiry, persistent rolling send limits, generation-bound attempts and Admin revocation passed isolated tests and10 actual browser/local SMTP groups. The backed-up working migration and five-role preservation checks passed; native code acceptance remains pending approval. [EMAIL_CODE_HANDOFF.md](EMAIL_CODE_HANDOFF.md) records the current status and exact boundaries. Historical signed-link evidence below remains valid for its original scope.

September 28, 2026 update: actual local SMTP handoff now passes eight connected browser groups with seven accepted messages and two controlled delivery failures. See [SMTP_ACCEPTANCE_HANDOFF.md](SMTP_ACCEPTANCE_HANDOFF.md). External provider/inbox delivery remains unverified and working account email remains disabled. The original September 21 implementation and fake-delivery evidence below retains its historical scope; later guarded working migrations are recorded in [VERSION_HANDOFF.md](VERSION_HANDOFF.md).

## Implemented behavior

- **Sign in → Forgot password** opens a bounded reset-link form. Active accounts in the five supported roles can receive a Laravel password-broker link when account email and a supported delivery transport are configured. Missing, inactive, deleted, throttled and failed-delivery requests receive the same generic acknowledgment; no account address or token is placed in general logs or audit facts.
- Recovery normalizes email case/whitespace while supporting existing mixed-case addresses. The broker stores a hashed token, expires it after its configured lifetime (60 minutes by default), throttles regeneration and consumes it once. Application limits additionally cover the client address and normalized account identifier.
- Reset rechecks account state while holding the user row lock, updates only the password and remember token, writes a generic audit event and consumes the token in one transaction. An audit failure restores the prior credentials/token. A reset never changes role, activation or email-verification state and does not automatically sign in the account.
- Session password checks reject sessions carrying the previous password fingerprint after reset. The current recovery session is invalidated and remembered sign-in tokens rotate. Ordinary profile password changes also rotate the remember token and revoke pending reset links while retaining the current authenticated session.
- **Profile → Email verification** shows the existing address and actual verification status. Laravel signed, expiring links verify only the authenticated matching account and its current email address. Repeated successful verification is idempotent; the timestamp and generic audit event are written once. Inactive accounts cannot use verification to reactivate themselves.
- Verification resend is throttled. A guest who follows a verification link can sign in and resume that link. Registration preserves a newly created, unverified Student if sending fails so verification can be retried; submitted privileged roles remain ignored.
- Reset and verification email links use the configured application origin, not an untrusted request Host header. Signed verification uses Laravel's relative signature validation. Reset pages use private/no-store caching and a no-referrer policy; validation does not flash passwords or reset tokens.
- Working pages contain concise labels, controls and availability/status messages. The profile address remains read-only; no email-change feature was added.

## Configuration and availability

[config/authentication.php](../config/authentication.php) defines the delivery policy and verification method:

| Setting | Default | Meaning |
| --- | --- | --- |
| `AUTH_EMAIL_ENABLED` | `false` | Permit account-recovery/verification email through a configured delivery transport. |
| `AUTH_EMAIL_VERIFICATION_METHOD` | `link` | Select signed-link or numeric-code delivery (`link` or `code`). Code mode requires migration000110. |
| `AUTH_REQUIRE_VERIFIED_EMAIL` | `false` | Require verification before protected workflows, including during a delivery outage. |

Mail delivery requires a valid configured sender and a recognized SMTP, sendmail, SES, Postmark or Resend transport with the minimum relevant configuration. Log, array, unrecognized and composite/failover transports are intentionally treated as unavailable by this bounded implementation. This preflight checks configuration, not live credentials or successful inbox receipt.

When delivery is unavailable, recovery/verification pages say so and their send controls are disabled. Verification enforcement defaults to false, preserving existing local access without a configuration change. Once explicitly enabled, the policy remains enforced during an email outage: unverified accounts can access profile, verification and logout controls, while other protected workflows redirect to verification. Already verified accounts continue normally. Verification is never assumed or backfilled for existing or fictional accounts.

The original September21 signed-link slice changed no local environment values, enabled no provider, sent no live message and applied no working migration. Later local SMTP and numeric-code deployment evidence is recorded in the linked handoffs. Enabling real email requires valid delivery configuration and a separate delivery test. Existing local workflow access remains available under the default switches.

The account remains `active` in the existing two-state account schema while verification gates workflow access when enabled. Signed links remain supported, with optional numeric codes implemented separately. The manuscript's before-activation policy still needs institutional reconciliation; the entire registration requirement is not claimed complete.

## Data and integration

New additive migration: [2026_09_21_000001_create_password_reset_tokens_table.php](../database/migrations/2026_09_21_000001_create_password_reset_tokens_table.php). It adds the standard broker table only. The existing `users.email_verified_at` column is reused; no account data is reset or auto-verified.

The coordinator added [routes/auth.php](../routes/auth.php) to the active web routes and placed `auth.session` plus `EnsureConfiguredEmailIsVerified` on the existing authenticated workflow group. Verification routes have their own authenticated/active/session guards and therefore remain reachable before verification. Recovery routes are guest-only.

Code is in PasswordRecoveryController, EmailVerificationController, AccountEmailService, the configured-verification middleware, two Laravel notification subclasses, the User contract/cast/notification overrides, login/registration integration and profile credential handling. AuditService also includes the intake-routing action/subject/mode allowlist requested by the parallel routing slice.

The new table must be applied through the project's guarded additive migration/backup process before working recovery is enabled. The recovery form stays unavailable if the table is absent. No database switch is required or authorized by this feature.

## Verification

**67 tests / 570 assertions passed** in the focused isolated run:

- AccountRecoveryTest: initially 24 new scenarios covering real broker/token behavior with fake notifications/mail, normalization, non-enumeration, configured-origin links, token hashing, expiry, wrong account/token, single use, disabled/deleted accounts, throttles, safe password validation, generic transport errors, atomic audit rollback, signed/expired/mismatched verification, duplicate verification, enforcement availability, registration, resumed guest links, session invalidation and pending-reset revocation.
- Existing AuthProtectionTest, RoleAccessTest, EnrollmentAdministrationTest and AuditLogTest.
- Existing role-switch tests were adjusted to clear their test session when intentionally changing accounts. This models separate browsers without weakening session-password checks.

After explicit verification policy was made independent of delivery availability, AccountRecoveryTest has **25 scenarios**. The latest focused run passed **71 tests / 598 assertions**, covering AccountRecoveryTest, CaseAccessTest and NotificationTest. This includes the outage-policy regression and three existing case/notification scenarios corrected to use independent sessions when switching accounts. These are overlapping focused suites; do not add their counts.

Tests used SQLite `:memory:`, array cache/session, fake notifications and fake mail. Test-specific compiled views/config-cache paths are under workspace-root `.tmp/auth-recovery-20260921/`. The working database was never reset or reseeded. Full combined regression is owned by the coordinating integration pass.

## Actual browser verification

All **six connected browser scenarios passed** in headless Edge against `http://127.0.0.1:8373`, with a separate SQLite database, application key, storage and `consulta_auth_fixture_8373` cookie under workspace-root `.tmp/auth-20260921/`:

1. Sign-in page → Forgot password; active and missing-account responses match; the real broker notification link is captured locally.
2. Captured link → password reset; the old password and an already authenticated separate browser session are rejected; the new password signs in.
3. Signed verification succeeds for its matching account; expired and wrong-user links return 403.
4. Profile password change retains the current session while another session carrying the old fingerprint loses access.
5. Explicit verification remains enforced during unavailable mail; unverified users retain profile access and verified users retain workflow access.
6. Unavailable recovery/verification controls, 390-pixel mobile layouts and unverified sign-out work without generating more notifications.

There were **zero page errors, external requests or server failures**. Desktop and mobile screenshots were visually inspected; all records are fictional. A separate fixture database read confirmed one reset audit, one verification audit, one profile-password-change audit, zero remaining reset tokens, the intended verified/unverified states and the final password hash.

Evidence: `.tmp/auth-20260921/results/browser-results.json`, `database-results.json` and five fictional screenshots. [tools/auth/check-browser.mjs](../tools/auth/check-browser.mjs) is the reusable browser runner. The fixture bootstrap/router/initializer are CLI-only or local-server-only helpers, require APP_ENV=testing and the exact disposable database/storage/port/cookie, and are never loaded by production routes. All actual mail is faked; notification events capture the two fixture links locally and cancel delivery. Browser success proves the interaction and token flow, not real email receipt.

## Remaining acceptance

- Actual provider delivery, sender/domain configuration, inbox receipt, recovery from mail outages and production rate-limit behavior are unverified.
- No deployment/session-store-wide purge was performed. Password checks cover sessions that have captured the password fingerprint through login or the new session middleware; legacy sessions that never captured it are not retrospectively enumerated.
- Real MySQL/concurrent reset tests remain pending; isolated sequential tests establish token consumption/rollback and session behavior, not measured production concurrency.
- Numeric-code versus signed-link registration, institutional address rules, existing-account rollout and mandatory verification policy require reconciliation. No institutional email domain or staff verification policy was invented.
- This does not implement broad staff provisioning, OCR-assisted registration or an institutional identity-provider integration.
