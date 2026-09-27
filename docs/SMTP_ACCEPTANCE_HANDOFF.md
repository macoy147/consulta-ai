# Local SMTP account acceptance

Verified September 28, 2026 against the unchanged account-recovery and verification implementation.

## Result

Eight connected browser workflow groups passed using actual Laravel/Symfony SMTP delivery to a loopback capture server. Seven messages were accepted and two deliberate SMTP 550 responses exercised delivery failure. Independent MIME parsing checked sender, recipient, plain and HTML bodies, configured-origin action URLs, reset lifetime text and the signed verification lifetime. The capture did not relay messages or connect to external services.

This verifies application-to-local-SMTP handoff. External inbox delivery, authentication, TLS, sender-domain configuration and provider operations remain unverified. Account email remains disabled in the working application; this rehearsal changed no product source, working configuration, records or model settings.

## Verified workflows

1. Active-account recovery delivered a reset message. Missing, inactive and deleted accounts received the same public acknowledgment without a message.
2. A delivered link reset the password. The old password, an existing authenticated session and the consumed reset link then failed.
3. A delivered verification link rejected a different account and an altered signature. A guest could sign in and resume verification; repeating a successful link did not duplicate the verification event.
4. A profile password change revoked an outstanding reset link while retaining the current profile session.
5. Faculty recovery preserved its role and workspace. An untrusted request Host did not replace the configured application origin in the delivered message.
6. Actual SMTP rejection preserved a newly registered, unverified Student. Resend respected its cooldown; a later delivered link opened the protected workspace after verification.
7. Recovery forms fit a 390-pixel viewport. Responses used private/no-store caching, and the reset form used a no-referrer policy.
8. Previously delivered reset and verification links failed after a fixture-only 61-minute clock advance. The clock was restored afterward; this was controlled-time expiry validation, not an hour-long wait.

The final database check confirmed eight fictional accounts, two password resets, two verified accounts, one profile password change and one registration. Roles and activation/deletion state were preserved. Remaining reset tokens were hashed; captured raw tokens were absent from application audit records and logs. There were no browser errors, unexpected server failures or external browser requests.

## Isolation and evidence

The disposable application used port 8385, its own SQLite database, keys, storage, cache and session cookie. The SMTP listener bound only to `127.0.0.1:2528` and accepted a fixed fictional `example.test` recipient list. Seven protocol guard checks passed before application use. Both fixture processes were identified and stopped after acceptance; the working application and other fixtures were unchanged.

Private evidence is retained under workspace-root `.tmp/mail-rehearsal-20260928/`:

- `fixture/results/browser-results.json`, `database-results.json`, `continuation-from.json` and `process-cleanup.json` record workflow results, intended mutations and cleanup.
- `MANIFEST.json` binds ten active source files, seventeen helpers, four result files and seven captured messages. Independent review verified all 38 hashes.
- `fixture/smtp/` contains the actual message and transport evidence. Messages, access logs, credentials, databases and action URLs remain ignored and must not be published.

The first attempt exposed a private MIME-parser error handling Markdown link delimiters; its fixture and failure were preserved before a fresh replay. In that replay, three workflow groups passed before the browser helper dismissed the profile form's confirmation dialog. The helper was corrected to accept the authorized action, then continued through the remaining five groups using the existing state. The evidence records this continuation; it is not described as a single uninterrupted run. An earlier private launcher quoting error is also retained. No product behavior or application throttle was weakened for these corrections.

## Remaining acceptance

Provider credentials, SMTP authentication/TLS, domain policy, external inbox receipt, spam handling, production throttling, deployment supervision and provider outage/retry behavior require separate acceptance. Consultation notifications remain in-app. This rehearsal adds no consultation-email feature.

Registration uses signed links and an optional verification gate. The manuscript's numeric-code and before-activation wording still needs reconciliation, as do institutional address and rollout policies. Earlier fake-delivery and browser evidence remains documented in [AUTH_RECOVERY_HANDOFF.md](AUTH_RECOVERY_HANDOFF.md); its results are separate and must not be added to this rehearsal's counts.
