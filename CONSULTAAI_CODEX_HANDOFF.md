# CONSULTA.AI — Codex Handoff

**Checkpoint date:** November 13, 2026

**Project phase:** Version 3.0; Email Verification Phase 1 is complete. Phase 2 has not started.

## Project and current state

CONSULTA.AI is a Laravel consultation, advising, and case-management application. MySQL is the intended project database; this checkout's isolated local profile uses SQLite, its own storage, port 8002, and the `consulta30_session` cookie. Continue on version 3.0. Preserve the frozen v2.0.1/tag and historical copies. Do not use resets, reseeds, or tests against working records.

Phase 1 added the signed-link Verify Now / Verify Later experience and exhibit setup guidance. It did not configure a live SMTP provider, change authentication defaults, alter account activation, or modify workflows.

## Prior findings and useful references

- [Email verification audit](./CONSULTAAI_EMAIL_VERIFICATION_AUDIT.md)
- [Email verification deployment review](./CONSULTAAI_EMAIL_VERIFICATION_DEPLOYMENT_REVIEW.md)
- [Exhibit verification policy audit](./CONSULTAAI_EXHIBIT_EMAIL_VERIFICATION_POLICY_AUDIT.md)
- [Phase 1 implementation report](./CONSULTAAI_EMAIL_VERIFICATION_PHASE1_IMPLEMENTATION.md)
- [Email-code handoff](./docs/EMAIL_CODE_HANDOFF.md) and [authentication recovery handoff](./docs/AUTH_RECOVERY_HANDOFF.md)
- [Local setup](./docs/LOCAL_SETUP.md), [version handoff](./docs/VERSION_HANDOFF.md), [readiness plan](./docs/READINESS_PLAN.md), and [project context](./PROJECT_CONTEXT.md)

The audits concluded that Laravel's existing signed-link flow can run without the numeric-code challenge table. The existing verification middleware gates protected workflows; email verification is independent of role and account activation.

## Phase 1 completed

- The verification page presents Verify Now and Verify Later. Verify Now uses the existing send/resend endpoint and its safe success, failure, unavailable, and throttle feedback. Sending mail does not verify an account.
- Verify Later goes to the existing profile page. Protected consultation GET/POST routes remain gated.
- The public layout suppresses the dashboard shortcut on the gated verification page.
- Local setup documents the exhibit-only overrides: `AUTH_EMAIL_VERIFICATION_METHOD=link`, `AUTH_EMAIL_ENABLED=true`, and `AUTH_REQUIRE_VERIFIED_EMAIL=true`. Source defaults were left unchanged.
- Public registration remains Student-only, with the existing required, unique eight-digit Student ID. Student ID entry is not proof of enrollment.
- No migration, `.env`, SMTP secret, application authentication logic, account activation rule, role, or consultation workflow was changed.

## Phase 1 files

- `resources/views/auth/verify-email.blade.php` — verification choices and explanatory/status content.
- `resources/views/layouts/public.blade.php` — hides the gated dashboard shortcut.
- `docs/LOCAL_SETUP.md` — exhibit overrides and Mailjet setup guidance.
- `tests/Feature/EmailVerificationLinkPolicyTest.php` — isolated signed-link, registration, gating, mail-failure, and Student ID checks.
- `tests/Feature/EmailVerificationCodeHttpTest.php` — updates the link-mode button-label assertion.
- `CONSULTAAI_EMAIL_VERIFICATION_PHASE1_IMPLEMENTATION.md` — implementation and validation record.
- This handoff document.

## Validation and known failures

The final focused isolated selection passed **116 tests / 1,551 assertions** under PHP 8.4.19 with `APP_ENV=testing` and SQLite `:memory:`:

- `EmailVerificationLinkPolicyTest.php`
- `AccountRecoveryTest.php`
- `AuthProtectionTest.php`
- `ManagedAccountTest.php`
- `EmailVerificationCodeHttpTest.php`
- `EmailVerificationCodeTest.php`

Notifications were faked; no email was sent. The existing recovery tests in the selection cover invalid signatures, expiry, current-email/account matching, and inactive-account rejection. Earlier runs had test-only assertion mismatches after the UI label/action changed; those assertions were corrected. The final selection passed. `git diff --check` passed.

## Laravel architecture and safety decisions

- Retain Laravel session authentication, the existing `User` / `MustVerifyEmail` model, signed verification URLs, and role-based authorization.
- Keep account activation and role assignment separate from email verification. A valid link must not activate an inactive account or grant privileges.
- Required-verification middleware—not hiding a dashboard link—is the security boundary. Keep it protecting both read and write workflow routes.
- Link mode uses the existing `users.email_verified_at`; the optional numeric-code flow remains separate and uses its existing challenge table/migration.
- Personal Gmail addresses may be recipients for the exhibit; Student ID collection does not establish institutional identity.
- Mailjet instructions are documentation only. No account credentials, sender, provider connection, TLS, delivery, or inbox receipt has been verified. Confirm provider/account requirements and use a controlled authorized inbox before exhibit use.
- Keep secrets, databases, sessions, private records, logs, drafts, and backups out of Git.

## Remaining work

1. After approval, configure Mailjet in a private environment/secret store, apply the exhibit-only overrides, and perform controlled delivery acceptance.
2. Verify registration-to-signed-link completion, configured HTTPS link origin, expiry, resend throttling, delivery failure, and continued workflow gating against an authorized inbox.
3. Keep Admin provisioning and any account-activation changes out of scope unless separately approved.

## Git checkpoint state

At handoff review, `HEAD` was `8ec05aa` (`Add student study-load verification submissions and fix uploads`). The worktree also contained a `phpunit.xml` modification adding a synthetic test key and multiple untracked reports/guides from earlier audit and readiness phases; these are not part of this Phase 1 change set. There were no deletions or reported merge conflicts. After reviewing the mixed status, the user approved a selective local checkpoint containing only the Phase 1 implementation files and handoff documents. The initial commit attempt was blocked because Git had no configured author identity. The user then supplied an identity for this commit. Only the approved Phase 1 and handoff files are staged; other changes remain untouched and unstaged. No push was made.

The other pre-existing untracked reports/guides are:

- `CONSULTAAI_EMAIL_VERIFICATION_AUDIT.md`
- `CONSULTAAI_EMAIL_VERIFICATION_DEPLOYMENT_REVIEW.md`
- `CONSULTAAI_EXHIBIT_EMAIL_VERIFICATION_POLICY_AUDIT.md`
- `CONSULTAAI_PHASE1_AUDIT.md`
- `CONSULTAAI_PHASE1B_ACCEPTANCE_REPORT.md`
- `CONSULTAAI_PHASE1C_READINESS_REPORT.md`
- `CONSULTAAI_PHASE1C1_MYSQL_SETUP_GUIDE.md`
- `CONSULTAAI_PHASE1C2_PREINSTALLATION_VERIFICATION.md`
- `CONSULTAAI_PHASE1C2A_UPDATED_MYSQL_SETUP_GUIDE.md`

The selective Phase 1 checkpoint is committed locally; its commit hash is reported in the session handoff. The repository still has other uncommitted work; do not include those files in another commit without approval. Do not push.

## Recommended next task for Codex

After confirming the intended handling of the mixed worktree, perform the approved exhibit's **private Mailjet configuration and controlled signed-link delivery acceptance**. Do not change application code or begin Admin provisioning as part of that task.
