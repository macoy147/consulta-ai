# Email Verification Phase 1 Implementation

## Files changed

- `resources/views/auth/verify-email.blade.php` — added the Verify Now / Verify Later choices and concise verification guidance. Verify Now uses the existing send/resend route; Verify Later links to the permitted profile page.
- `resources/views/layouts/public.blade.php` — hides the header dashboard shortcut while a user is on the required-verification page and remains unverified. Route middleware remains the security boundary.
- `docs/LOCAL_SETUP.md` — documented the exhibit-only signed-link overrides and provider-independent mail settings, with Mailjet-specific setup guidance. Source defaults were not changed.
- `tests/Feature/EmailVerificationLinkPolicyTest.php` — added focused feature coverage using a guarded SQLite in-memory database.
- `tests/Feature/EmailVerificationCodeHttpTest.php` — updated the existing link-mode page assertion to match the approved “Verify now” label.

No application controller, authentication configuration, migration, `.env`, `phpunit.xml`, or production setting was changed for this phase. The pre-existing `phpunit.xml` worktree change was preserved.

## Changes implemented

- The verification page explains that protected consultation workflows remain unavailable until verification succeeds.
- Verify Now submits to Laravel's existing signed-link send/resend mechanism. Existing success, delivery-failure, unavailable, and resend-throttle feedback is displayed without exposing transport details.
- Sending or resending a message does not verify the account. Verification still occurs only after a valid signed link is opened.
- Verify Later goes to the existing profile page. It does not bypass verification middleware; protected workflow GET and POST requests remain blocked.
- The dashboard shortcut is suppressed on the gated page for an unverified user.
- Exhibit instructions specify:

  ```dotenv
  AUTH_EMAIL_VERIFICATION_METHOD=link
  AUTH_EMAIL_ENABLED=true
  AUTH_REQUIRE_VERIFIED_EMAIL=true
  ```

- Signed-link mode uses `users.email_verified_at` and does not require `email_verification_challenges` or migration `2026_09_28_000110`.

## Tests executed

Using PHP 8.4.19, `APP_ENV=testing`, a process-only nonexistent config-cache path, and the test suite's SQLite `:memory:` database:

```text
EmailVerificationLinkPolicyTest.php
AccountRecoveryTest.php
AuthProtectionTest.php
ManagedAccountTest.php
EmailVerificationCodeHttpTest.php
EmailVerificationCodeTest.php

116 tests passed
1,551 assertions passed
```

The new tests cover Verify Now and Verify Later, resend throttling, signed-link operation without the challenge table, delivery failure, protected GET/POST blocking, role and account-status preservation, Student ID format and uniqueness, personal Gmail registration, and rejection of forged public roles. The existing recovery tests in this selection cover invalid signatures, expiry, account/current-email matching, and prevention of verification for inactive accounts. Email notifications were faked; no email was sent.

## Existing behavior preserved

- Laravel session authentication, `MustVerifyEmail`, signed URLs, and role-based authorization remain in place.
- Accounts remain active-but-unverified at registration; verification does not activate an account or grant/change a role.
- Student registration still requires a unique eight-digit Student ID. Entering it is not represented as proof of enrollment.
- Public registration remains Student-only. Existing Admin-managed account provisioning is unchanged.
- Code verification remains available under its existing method and migration. Signed-link verification does not depend on that table.
- Consultation, appointment, case, referral, and approval workflows were not changed.

## Remaining issues

- Mailjet credentials, sender identity, and deployment settings have not been configured or verified. External provider authentication, TLS connectivity, message acceptance, and inbox delivery remain untested.
- Confirm Mailjet's current SMTP endpoint, port, account permissions, and sender requirements in the exhibit account before deployment.
- The source and new-install verification defaults remain unchanged; apply the documented exhibit overrides only in the approved private deployment environment.

## Required Mailjet configuration steps

1. In the approved Mailjet account, enable SMTP sending and obtain its SMTP/API key and secret key.
2. Verify the sender address or domain permitted for the exhibit.
3. Configure the private environment or secret store with the approved HTTPS `APP_URL`, `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtp`, `MAIL_HOST=in-v3.mailjet.com`, `MAIL_PORT=587`, the SMTP/API key as `MAIL_USERNAME`, the secret key as `MAIL_PASSWORD`, and the verified `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`.
4. Apply the three exhibit verification overrides shown above in that same private environment.
5. After approval, send a controlled test only to an authorized inbox. Confirm link origin, delivery, expiry, single-use behavior, resend throttling, and that delivery failure leaves protected workflows gated. Do not place credentials in Git, logs, screenshots, or documentation.

The documented Mailjet endpoint and port are setup guidance, not evidence that the account or provider connection has been validated.

## Rollback considerations

This phase adds no schema or runtime authentication changes. If the UX must be rolled back, restore the previous verification-page and public-layout presentation and remove the exhibit guidance and phase-specific tests. Keep the existing verification middleware and authentication logic intact; removing the UI is not a reason to weaken the protected-workflow gate. No database rollback is required.

## Recommended next phase

After approval of the provider account, sender, and private deployment configuration, perform controlled Mailjet delivery acceptance and verify the exhibit flow from registration through signed-link completion. Do not add SMTP credentials to source control or expand this phase into Admin provisioning.
