# Numeric email verification

September 28, 2026. Optional email verification codes are integrated in source and have passed isolated application and actual browser/local SMTP checks. Native acceptance and the working additive migration remain pending. The default method is still a signed link. No working email transport, verification requirement or account state has been changed.

## Behavior and configuration

Set `AUTH_EMAIL_VERIFICATION_METHOD=code` to select eight-digit codes after configuring account email and applying migration000110. `link` remains the default; unknown values make verification unavailable. The separate `AUTH_EMAIL_ENABLED` and `AUTH_REQUIRE_VERIFIED_EMAIL` switches retain their existing meanings. Password-reset delivery does not depend on the selected verification method or challenge-table availability.

**Profile → Email verification** provides the current status, Send/Resend and a blank code field for the current challenge. A code expires after ten minutes, accepts at most five incorrect well-formed guesses and requires at least one minute between sends. Each account can reserve five sends in a rolling fifteen-minute window; failed delivery still uses that budget. Stale forms do not consume a newer code's guesses. Codes already delivered remain usable during a sending outage, while explicitly required verification continues to gate protected workflows.

Success confirms the authenticated account's current email address without changing its role or activation status. Administration email changes, status changes and deletion invalidate outstanding codes while retaining issuance limits. Changing an address away and back does not revive a code. Existing signed verification links remain compatible in either mode and consume any outstanding code when used. This is email-address verification, not an institutionally approved activation or identity-proofing policy.

## Data and transaction boundaries

The new `email_verification_challenges` authentication table has one row per account, no backfill and a hard-delete cascade. It retains a keyed verifier, generation identifier, address binding, expiry, attempt count and a bounded issuance history. Raw codes are not stored in the database, URLs, flashed input or audit facts. Current application-key rotation invalidates codes; previous keys cannot validate them. The table is separate from consultation records and AI models.

Mutations lock the fresh account before its challenge. Sending reserves the generation and budget, commits, then contacts the mail transport outside all database transactions. Delayed delivery completion cannot restore an old generation or clear a newer one. Verification, verifier consumption and the existing audit event commit together; the framework verification event follows the commit. Reservation/completion database exceptions are handled without logging secret-bearing SQL bindings. Populated issuance history prevents destructive migration rollback.

## Evidence and pending checks

- Private backend: **39 tests / 673 assertions**, including exact expiry/cooldown/rolling boundaries, leading zeroes, single use, revocation, key changes, delayed completions, actual SQLite fault triggers and after-commit behavior.
- Integrated focused selection: **79 tests / 1,160 assertions**, covering the production routes, registration, default-link/password-reset compatibility, required-verification outage behavior, session/role gates, malformed/no-flash input, throttling and Admin revocation. The first run's single test-only stale authentication-object failure is retained; the corrected test rehydrates the account as a browser's next request does.
- Full isolated regression: **1,137 tests / 8,804 assertions**, completed in178.240seconds with separate memory databases, storage and key.
- A subsequent16-test HTTP selection passed270 assertions, including an extra global validation-handler check that codes are not flashed by another form. It changed no product code.
- Actual browser/local SMTP: **10 connected groups,21 MIME messages and one controlled550 failure** passed. This covers registration/gating, signed-link compatibility, password recovery independent of method, malformed/wrong/stale codes, exhaustion, exact expiry/resend/rolling boundaries, delivery failure/outage, Admin revocation and mobile/CSRF/private headers. Seven SMTP protocol guards passed; no page, server or external-request errors occurred.
- Independent inspection checked32 tables and18 log/session files:16 fictional accounts retained their roles, seven new verification audits were recorded,13 challenge rows retained bounded state, and no captured plaintext code appeared in application records/logs/sessions. A bounded fixture clock established timing boundaries; one clearly labeled fixed-leading-zero fixture verified delivery/input handling. All other codes used the active random generator. The fixture clock was restored.
- The fictional verification screenshot and all66 landing images passed navigation, mobile, keyboard/focus, zoom and no-script checks. Root independently rehashed all69 final browser/source/evidence bindings. The isolated web and SMTP processes were identified and stopped; both listeners were absent afterward.
- Backed-up working migration is **pending**. Native MySQL preservation/concurrency/SMTP completion has not run: automatic approval review refused creation of the proposed separate test database/account pending explicit authorization. No new MySQL database, account or grants were created.

Private source baselines, integration manifest and failure/results remain under workspace-root `.tmp/registration-alignment-20260928/`. The original private backend freeze is unchanged. No evidence here establishes external provider authentication/TLS/inbox delivery or human acceptance. [Earlier local SMTP verification](SMTP_ACCEPTANCE_HANDOFF.md) covers the preceding signed-link implementation separately.
