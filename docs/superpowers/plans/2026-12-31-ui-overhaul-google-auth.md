# CONSULTA.AI UI/UX Overhaul & Enterprise Google Sign-In Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver a unified Enterprise Google Sign-In (with strict 5-role security, 1-step Student onboarding, and passwordless Admin staff provisioning) alongside the "Warm Sanctuary Slate" UI/UX overhaul across Sign-In, the shared workspace shell, Admin Users, and all 5 role dashboards.

**Architecture:** Install `laravel/socialite` (`^5.33`), store Google config in `config/services.php` (leaving `config/authentication.php` intact), add 5 nullable/defaulted columns on `users` via additive migration `000140`, and encapsulate OAuth/role resolution inside `GoogleAuthService` + `GoogleAuthController`. Upgrade the existing Blade + Bootstrap UI via a tokenized `public/css/consulta.css`, a split-canvas `layouts/auth.blade.php`, an inline SVG icon partial, and targeted layout/dashboard refactors.

**Tech Stack:** PHP 8.4, Laravel 13.17, `laravel/socialite` ^5.33, Blade, Bootstrap 5 + custom CSS (`public/css/consulta.css`), SQLite (local dev + `:memory:` tests) / MySQL 8 compatible migrations, PHPUnit 12, Laravel Pint.

**Spec:** `docs/superpowers/specs/2026-12-31-ui-overhaul-google-auth-design.md`

## Global Constraints

- Work on a new feature branch `feature/ui-overhaul-google-auth` created from `main`; never rewrite tags `v2.0.0` / `v2.0.1`.
- PHP 8.4+ rules: explicit parameter & return types, curly braces on all control structures, run `vendor/bin/pint --dirty --format agent` after PHP edits.
- Never run PHPUnit against `database/database.sqlite` or any working DB; all tests use SQLite `:memory:`.
- Keep `config/authentication.php` keys unchanged (`email_verification_method`, `email_enabled`, `require_verified_email`) so `AuthenticationPolicyTest` stays untouched and green.
- Keep `users.password` `NOT NULL` and `users.institutional_id` `NOT NULL UNIQUE`; never alter `student_profiles` constraints.
- Only `resources/views/auth/landing.blade.php` contains system explanations and the walkthrough; working pages remain concise, operational, and accessible (WCAG AA contrast, keyboard focus rings, `prefers-reduced-motion`).
- Keep credentials, `.env`, and `database/database.sqlite` out of Git; never log or print OAuth secrets.

## Review Focus

1. **OAuth cancel / invalid state (`error=access_denied` or `InvalidStateException`):** Callback catches OAuth/state exceptions and redirects to `login` with a clean error message, never a 500 error. *(Pinned in Task 2)*
2. **Mixed-case / whitespace email normalization on Google callback:** `Jane.Doe@Gmail.com` matches existing `jane.doe@gmail.com` cleanly without duplicating accounts or bypassing domain checks. *(Pinned in Task 2)*
3. **Replayed or conflicting Student onboarding submission:** Duplicate `school_id_number` (including soft-deleted or `staff_profiles.employee_number`), already-linked `google_sub`, or expired 15-minute session payload fails cleanly with validation/redirect errors and creates no orphan row. *(Pinned in Task 2)*
4. **Google OAuth disabled or unconfigured (offline defense fallback):** `/login` automatically expands the password form, hides the active Google CTA, and `GET /auth/google/redirect` redirects cleanly back to `/login` with a status message. *(Pinned in Tasks 2 & 4)*
5. **Short-laptop (`1280×640`) and mobile (`375×812`) visual integrity:** Pinned sidebar `Sign out` remains visible without scrolling the sidebar, Admin `.metric-card` / `.stats-grid` cards render styled, Faculty `CR-DEMO-001` does not wrap across lines, and zero HTTP/console/overflow errors occur. *(Pinned in Task 5)*

---

## File Structure

- **Create:**
  - `database/migrations/2026_12_31_000140_add_google_auth_columns_to_users_table.php` — Additive `users` columns (`google_sub`, `google_avatar`, `google_linked_at`, `auth_provider`, `has_local_password`).
  - `app/Services/GoogleAuthService.php` — Config/domain checks, callback resolution (verified-email gate, `google_sub` lookup, email linking with pre-hijacking neutralization), pending onboarding session helpers, and transactional student creation.
  - `app/Http/Controllers/GoogleAuthController.php` — `redirect`, `callback`, `showOnboarding`, `storeOnboarding`, `cancelOnboarding`.
  - `resources/views/layouts/auth.blade.php` — Option 3 (*Quiet Sanctuary*) split-canvas auth shell (`#142A25` left atmospheric panel + `#FBF9F6` right auth surface).
  - `resources/views/auth/google-onboarding.blade.php` — 1-step Student Google onboarding (Full name + 8-digit Student ID).
  - `resources/views/partials/icon.blade.php` — Consistent 18px inline SVG icon set (`aria-hidden="true"`).
  - `tests/Feature/GoogleSchemaAndConfigTest.php` — Migration up/down, `User` auth helpers, `AuditService` actions, config parsing.
  - `tests/Feature/GoogleAuthTest.php` — Full OAuth flow, 5-role routing, security invariants, onboarding, and password-recovery blocking.
  - `tests/Feature/AdminGoogleProvisioningTest.php` — Passwordless Admin staff provisioning, email change unlinking, and Profile backup password setup.
- **Modify:**
  - `composer.json`, `composer.lock` — Add `laravel/socialite` (`^5.33`).
  - `config/services.php`, `.env.example` — Add `services.google` (`enabled`, `client_id`, `client_secret`, `redirect`, `allowed_domains`).
  - `app/Models/User.php` — Fillable/casts for Google columns + `hasGoogleLinked()`, `usesLocalPassword()`, `authMethodLabel()`.
  - `app/Services/AuditService.php` — Add Google audit actions & `auth_method`/`rejection_reason` safe fact keys.
  - `routes/web.php` — Add guest Google OAuth & onboarding routes.
  - `app/Http/Controllers/PasswordRecoveryController.php` — Restrict recovery to `has_local_password = true`.
  - `app/Http/Controllers/AdminAccountController.php` — Add `access_mode` (`google`|`password`) and unlink `google_sub` on email change.
  - `app/Http/Controllers/ProfileController.php` — Allow `has_local_password = false` accounts to set an initial local backup password without `current_password`.
  - `public/css/consulta.css` — Full "Warm Sanctuary Slate" token system, split-canvas auth styles, Option 1 sidebar/footer flex layout, styled `.stats-grid`/`.stat-card`, `.status-submitted`, uncramped tables.
  - `resources/views/auth/login.blade.php`, `register.blade.php`, `forgot-password.blade.php`, `reset-password.blade.php`, `verify-email.blade.php` — Migrate to `layouts.auth` split canvas; add Google CTA & collapsible password disclosure on `login.blade.php`.
  - `resources/views/layouts/public.blade.php`, `resources/views/auth/landing.blade.php` — Warm Sanctuary Slate tokens, unified `Sign in` CTA, updated `#account-access` FAQ.
  - `resources/views/layouts/dashboard.blade.php`, `resources/views/proposal/dashboard.blade.php` — Option 1 sidebar with SVG icons & pinned `Sign out`, refined topbar, uncramped Faculty queue, unified Admin/Dean/Guidance metric cards.
  - `resources/views/proposal/admin-users.blade.php`, `resources/views/proposal/admin-user-edit.blade.php`, `resources/views/profile/edit.blade.php` — Google provisioning UI, auth badges, and Profile sign-in method controls.
  - `tests/Feature/LoginEntryTest.php` — Align landing/login UI assertions with unified Sign-In while keeping all routes and 5-role security checks.

---

### Task 1: Branch, Socialite Package, Config, Additive Migration & Audit Plumbing

**Files:**
- Modify: `composer.json`, `composer.lock`, `config/services.php`, `.env.example`, `app/Models/User.php`, `app/Services/AuditService.php`
- Create: `database/migrations/2026_12_31_000140_add_google_auth_columns_to_users_table.php`
- Test: `tests/Feature/GoogleSchemaAndConfigTest.php`

**Interfaces:**
- Consumes: Existing `users` schema (`0001_01_01_000000`), `App\Models\User`, `App\Services\AuditService`.
- Produces:
  - `config('services.google')`: `['enabled' => bool, 'client_id' => ?string, 'client_secret' => ?string, 'redirect' => string, 'allowed_domains' => list<string>]`
  - `users` columns: `google_sub` (nullable unique string 255), `google_avatar` (nullable string 2048), `google_linked_at` (nullable timestamp), `auth_provider` (string 20, default `'local'`), `has_local_password` (boolean, default `true`).
  - `User::hasGoogleLinked(): bool`, `User::usesLocalPassword(): bool`, `User::authMethodLabel(): string`.
  - `AuditService::ACTIONS` additions: `'account.registered_google'`, `'account.google_linked'`, `'account.google_login_rejected'`, `'account.google_conflict'`, `'account.google_domain_rejected'`; `safeFacts` keys: `'auth_method'` (`'local'|'google'|'hybrid'`), `'rejection_reason'` (`'unverified_email'|'domain_not_allowed'|'google_sub_conflict'|'invalid_state'|'cancelled'`).

- [ ] **Step 1: Create feature branch and install `laravel/socialite`**

Create branch `feature/ui-overhaul-google-auth` from `main`, commit the approved spec & plan (`docs/superpowers/specs/...` and `docs/superpowers/plans/...`), and install `laravel/socialite`:
```powershell
git checkout -b feature/ui-overhaul-google-auth
composer require laravel/socialite:^5.33 --no-interaction
```
Expected: `laravel/socialite` v5.33+ installed with zero errors.

- [ ] **Step 2: Write the failing test `tests/Feature/GoogleSchemaAndConfigTest.php`**

Write tests verifying:
- `test_users_table_has_google_auth_columns_with_safe_defaults`: creates a `User::factory()->create()`, asserts `google_sub === null`, `google_avatar === null`, `google_linked_at === null`, `auth_provider === 'local'`, `has_local_password === true`, `hasGoogleLinked() === false`, `usesLocalPassword() === true`, `authMethodLabel() === 'Password'`.
- `test_user_auth_method_labels_cover_google_and_hybrid_states`: asserts `authMethodLabel()` returns `'Google'` when `hasGoogleLinked() && !usesLocalPassword()`, `'Google · Awaiting sign-in'` when `!hasGoogleLinked() && !usesLocalPassword()`, and `'Google + Password'` when `hasGoogleLinked() && usesLocalPassword()`.
- `test_services_google_config_normalizes_allowed_domains`: asserts `config('services.google')` has keys `enabled`, `client_id`, `client_secret`, `redirect`, `allowed_domains`.
- `test_audit_service_accepts_google_actions_and_safe_facts`: calls `AuditService::log()` for each new Google action with `['auth_method' => 'google', 'rejection_reason' => 'unverified_email', 'email' => 'secret@example.test']`, asserts `auth_method` and `rejection_reason` are retained and raw `email` is stripped.
- `test_google_migration_can_roll_back_cleanly`: calls `$this->artisan('migrate:rollback', ['--step' => 1])->assertExitCode(0)` and asserts `Schema::hasColumn('users', 'google_sub') === false`, then re-migrates cleanly.

- [ ] **Step 3: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/GoogleSchemaAndConfigTest.php`
Expected: FAIL (missing columns, methods, config keys, and audit actions).

- [ ] **Step 4: Implement migration, config, `User` helpers, and `AuditService` updates**

- Create `database/migrations/2026_12_31_000140_add_google_auth_columns_to_users_table.php` adding the 5 columns in `up()` and dropping the unique index + 5 columns in `down()`.
- Update `config/services.php` to add the `'google'` array with `enabled` (`AUTH_GOOGLE_ENABLED`, default `true`), `client_id`, `client_secret`, `redirect`, and `allowed_domains` parsed from comma-separated `GOOGLE_ALLOWED_DOMAINS` (lowercased, trimmed, leading `@` stripped, empty items removed).
- Update `.env.example` with `AUTH_GOOGLE_ENABLED=true`, `GOOGLE_CLIENT_ID=`, `GOOGLE_CLIENT_SECRET=`, `GOOGLE_REDIRECT_URI=http://127.0.0.1:8002/auth/google/callback`, `GOOGLE_ALLOWED_DOMAINS=`.
- Update `app/Models/User.php` (`$fillable` only for non-privilege display fields — keep `google_sub`, `google_linked_at`, `auth_provider`, `has_local_password` out of mass-assignable `$fillable` so request arrays can never forge them; assign via `forceFill()`!), add casts (`'google_linked_at' => 'datetime'`, `'has_local_password' => 'boolean'`), and implement `hasGoogleLinked(): bool`, `usesLocalPassword(): bool`, `authMethodLabel(): string`.
- Update `app/Services/AuditService.php` to add the 5 Google actions to `ACTIONS` and whitelist `auth_method` and `rejection_reason` in `safeFacts()`.

- [ ] **Step 5: Run tests + Pint and commit**

Run:
```powershell
php artisan test --compact tests/Feature/GoogleSchemaAndConfigTest.php tests/Feature/AuthenticationPolicyTest.php
vendor/bin/pint --dirty --format agent
```
Expected: Both test files PASS (zero failures). Commit with `feat: add Socialite, Google auth schema, config, and audit actions`.

---

### Task 2: `GoogleAuthService`, `GoogleAuthController`, 1-Step Student Onboarding & Password Recovery Guard

**Files:**
- Create: `app/Services/GoogleAuthService.php`, `app/Http/Controllers/GoogleAuthController.php`
- Modify: `routes/web.php`, `app/Http/Controllers/PasswordRecoveryController.php`
- Test: `tests/Feature/GoogleAuthTest.php`

**Interfaces:**
- Consumes: Task 1 `users` columns, `config('services.google')`, `User` helpers, `AuditService`, `Laravel\Socialite\Facades\Socialite`.
- Produces:
  - `GoogleAuthService::isConfigured(): bool`
  - `GoogleAuthService::isDomainAllowed(string $email): bool`
  - `GoogleAuthService::resolveCallback(array $googlePayload): array` — returns `['outcome' => 'authenticated', 'user' => User]` | `['outcome' => 'onboarding', 'pending' => array]` | `['outcome' => 'error', 'message' => string]`
  - `GoogleAuthService::completeStudentOnboarding(array $pending, array $validated): User`
  - Named guest routes: `auth.google.redirect` (`GET /auth/google/redirect`), `auth.google.callback` (`GET /auth/google/callback`), `auth.google.onboarding` (`GET /auth/google/complete-profile`), `auth.google.onboarding.store` (`POST /auth/google/complete-profile`), `auth.google.onboarding.cancel` (`POST /auth/google/complete-profile/cancel`).
  - Session key: `google_pending_registration` (`['google_sub', 'email', 'name', 'avatar', 'expires_at']`).

- [ ] **Step 1: Write the failing test `tests/Feature/GoogleAuthTest.php`**

Mock `Socialite::driver('google')` cleanly with Mockery to test every path and Review Focus edge case:
- `test_redirect_returns_clean_error_when_google_not_configured`: clears `services.google.client_id`, GET `auth.google.redirect` redirects to `login` with error.
- `test_callback_handles_oauth_cancellation_and_invalid_state_without_500`: both `?error=access_denied` and mocked `InvalidStateException` redirect to `login` with error and guest status.
- `test_callback_rejects_unverified_google_email`: payload with `email_verified = false` redirects to `login`, logs `account.google_login_rejected` (`rejection_reason: unverified_email`), creates zero users.
- `test_pre_provisioned_roles_link_google_and_route_to_assigned_dashboard`: data provider over all 5 roles (`student`, `faculty`, `dean`, `guidance_sao`, `admin`) created with `has_local_password = false, google_sub = null`; callback with mixed-case/whitespace email links `google_sub`, sets `email_verified_at`, logs `account.google_linked` + `account.login_succeeded`, authenticates with `password_hash_web`, and redirects to `dashboard.redirect` → `<role>.dashboard`.
- `test_returning_linked_user_signs_in_by_google_sub_and_blocks_inactive_or_deleted`: verifies active user logs in via `google_sub`; inactive or soft-deleted user is blocked with `This account is inactive.` and stays guest.
- `test_callback_rejects_google_sub_conflict_on_already_linked_email`: existing user bound to `sub-1` receiving callback for same email with `sub-2` is rejected, logs `account.google_conflict`, stays guest.
- `test_unverified_local_account_neutralizes_unverified_password_and_enforces_domain_allowlist`:
  - With `GOOGLE_ALLOWED_DOMAINS=uclm.edu.ph`: unverified local `@gmail.com` account is rejected on Google callback (no domain bypass).
  - With allowed domain: unverified local password account (`has_local_password = true, email_verified_at = null`) has its old password overwritten/invalidated (`Hash::check('OldAttackerPass123', $fresh->password) === false`, `has_local_password === false`, `auth_provider === 'google'`), `google_sub` linked, and `email_verified_at` set.
- `test_new_google_user_respects_domain_allowlist_and_completes_student_onboarding`:
  - With `allowed_domains = ['uclm.edu.ph']`: `@gmail.com` is rejected with `account.google_domain_rejected`, zero users created.
  - With `allowed_domains = []`: redirects to `auth.google.onboarding`, zero DB rows created before submit; posting `name`, `school_id_number = '20269901'`, plus forged `role = 'admin'` creates a `ROLE_STUDENT` account (`email_verified_at` set, `has_local_password = false`, `auth_provider = 'google'`, zero `student_profiles` rows), clears session, authenticates, and redirects to `student.dashboard`.
- `test_onboarding_rejects_duplicate_student_id_expired_session_and_replayed_google_sub`: verifies 8-digit uniqueness (including soft-deleted & `staff_profiles.employee_number`), expired `expires_at` redirects to `login`, and replaying an already-linked `google_sub` fails cleanly without 500.
- `test_google_only_account_cannot_use_forgot_password_or_reset_token`: verifies `POST /forgot-password` returns generic status with zero tokens created for `has_local_password = false`, and `POST /reset-password` rejects even if a token row existed.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/GoogleAuthTest.php`
Expected: FAIL (routes/controller/service not defined).

- [ ] **Step 3: Implement `GoogleAuthService`, `GoogleAuthController`, routes, and `PasswordRecoveryController` guard**

- Implement `app/Services/GoogleAuthService.php` following Spec Sections 4.2–4.4 exactly (including pre-hijacking neutralization + token/code revocation via `ManagedAccountService::revokeResetTokens` and `EmailVerificationCodeService::revokeLocked`, `DB::transaction` with `lockForUpdate()`, and `staff_profiles.employee_number` uniqueness check during onboarding).
- Implement `app/Http/Controllers/GoogleAuthController.php` handling `redirect`, `callback` (catching `InvalidStateException` and `\Throwable` cleanly), `showOnboarding`, `storeOnboarding`, `cancelOnboarding`, setting `password_hash_web` on session regeneration. Note: create a minimal placeholder `resources/views/auth/google-onboarding.blade.php` here (fully styled in Task 4) so `GET /auth/google/complete-profile` renders `200 OK` during Task 2 tests.
- Register the 5 guest routes in `routes/web.php` with rate limits (`throttle:20,1` on OAuth, `throttle:10,1` on onboarding POST).
- Update `app/Http/Controllers/PasswordRecoveryController.php`: add `'has_local_password' => true` to `credentials()` and `|| ! $user->has_local_password` to the guard in `update()`.

- [ ] **Step 4: Run tests + Pint and commit**

Run:
```powershell
php artisan test --compact tests/Feature/GoogleAuthTest.php tests/Feature/AccountRecoveryTest.php tests/Feature/AuthProtectionTest.php
vendor/bin/pint --dirty --format agent
```
Expected: All PASS. Commit with `feat: add Google OAuth sign-in, 1-step student onboarding, and SSO recovery guard`.

---

### Task 3: Admin Passwordless Google Staff Provisioning & Profile Sign-In Controls

**Files:**
- Modify: `app/Http/Controllers/AdminAccountController.php`, `app/Http/Controllers/ProfileController.php`, `resources/views/proposal/admin-users.blade.php`, `resources/views/proposal/admin-user-edit.blade.php`, `resources/views/profile/edit.blade.php`
- Test: `tests/Feature/AdminGoogleProvisioningTest.php`

**Interfaces:**
- Consumes: Task 1 `User` columns/helpers & `AuditService`, Task 2 `GoogleAuthService::isConfigured()`.
- Produces:
  - `AdminAccountController::store`: accepts `access_mode` (`'google'|'password'`, default `'password'` when omitted for backward compatibility). When `'google'`, password fields are omitted/optional and account is created with random 64-byte hash, `auth_provider = 'google'`, `has_local_password = false`.
  - `AdminAccountController::update`: when email changes, clears `google_sub = null`, `google_avatar = null`, `google_linked_at = null`, resets `auth_provider = $locked->has_local_password ? 'local' : 'google'`, and audits `'google_sub'` unlinking safely.
  - `ProfileController::updatePassword`: requires `current_password` when `$user->usesLocalPassword() === true`; allows setting an initial backup password without `current_password` when `$user->usesLocalPassword() === false` (flipping `has_local_password = true` and `auth_provider = $user->hasGoogleLinked() ? 'hybrid' : 'local'`).

- [ ] **Step 1: Write the failing test `tests/Feature/AdminGoogleProvisioningTest.php`**

Write tests verifying:
- `test_admin_can_provision_google_only_staff_without_password_and_staff_can_sign_in_with_google`: Admin posts `role = faculty`, `access_mode = google` with NO password fields → account created (`has_local_password = false`, `auth_provider = 'google'`, `google_sub = null`), local password login fails, then Google callback links `google_sub`, verifies email, and reaches `faculty.dashboard`. Repeat for `dean` and `guidance_sao`.
- `test_admin_legacy_password_creation_without_access_mode_still_requires_password`: existing request shape without `access_mode` still requires `password` and sets `has_local_password = true`, `auth_provider = 'local'`.
- `test_admin_email_change_unlinks_google_sub_so_old_google_account_loses_access`: linked staff account gets email changed by Admin → `google_sub`, `google_avatar`, `google_linked_at` become `null`; callback with old `google_sub` + old email no longer enters the staff account.
- `test_google_only_user_can_set_backup_password_on_profile_while_local_user_still_needs_current_password`: verifies both branches of `ProfileController::updatePassword()` and confirms `auth_provider` flips to `'hybrid'` and `has_local_password` flips to `true`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/AdminGoogleProvisioningTest.php`
Expected: FAIL (password required by `AdminAccountController::rules()`, `google_sub` not cleared on email update, `current_password` required on Profile).

- [ ] **Step 3: Implement backend & Blade updates**

- Update `AdminAccountController::store()`, `rules()`, and `update()` per the Interfaces above (using `forceFill()` for `auth_provider`, `has_local_password`, `google_sub`, `google_avatar`, `google_linked_at`).
- Update `ProfileController::updatePassword()` per the Interfaces above.
- Update `resources/views/proposal/admin-users.blade.php` to include the `Access method` selector (`Google Sign-In (no password required)` / `Local password`), JS toggle hiding/disabling password inputs when `google` is selected (defaulting to `google` for staff roles when `GoogleAuthService::isConfigured()`), and displaying `$account->authMethodLabel()` in the Accounts table.
- Update `resources/views/proposal/admin-user-edit.blade.php` to show read-only Sign-in method (`$account->authMethodLabel()`) and note that changing email unlinks any connected Google account.
- Update `resources/views/profile/edit.blade.php` to show Sign-in method in `Account access` and hide `current_password` when `!$user->usesLocalPassword()` (heading: `Set backup password` vs `Change password`).

- [ ] **Step 4: Run tests + Pint and commit**

Run:
```powershell
php artisan test --compact tests/Feature/AdminGoogleProvisioningTest.php tests/Feature/ProfilePasswordSafetyTest.php tests/Feature/RoleAccessTest.php
vendor/bin/pint --dirty --format agent
```
Expected: All PASS. Commit with `feat: add passwordless Google staff provisioning and profile auth controls`.

---

### Task 4: "Warm Sanctuary Slate" Design System, Split-Canvas Auth UI & Landing Page Polish

**Files:**
- Create: `resources/views/layouts/auth.blade.php`, `resources/views/partials/icon.blade.php`
- Modify: `public/css/consulta.css`, `resources/views/auth/login.blade.php`, `resources/views/auth/google-onboarding.blade.php`, `resources/views/auth/register.blade.php`, `resources/views/auth/forgot-password.blade.php`, `resources/views/auth/reset-password.blade.php`, `resources/views/auth/verify-email.blade.php`, `resources/views/layouts/public.blade.php`, `resources/views/auth/landing.blade.php`
- Test: `tests/Feature/LoginEntryTest.php`

**Interfaces:**
- Consumes: Task 2 `GoogleAuthService::isConfigured()` and `auth.google.*` routes; Spec Section 5.1 exact color/typography/spacing/radius tokens.
- Produces:
  - `partials/icon.blade.php`: `@include('partials.icon', ['name' => 'google'|'overview'|'queue'|'cases'|'referrals'|'reports'|'ocr'|'calendar'|'clock'|'bell'|'users'|'routing'|'verify'|'audit'|'settings'|'user'|'book'|'logout'|'shield'|'arrow-left', 'class' => '...'])` (consistent 18px inline SVG, `aria-hidden="true"`).
  - `layouts/auth.blade.php`: Option 3 split-canvas layout (`42%` `#142A25` left atmospheric panel with shield icon, `UNIVERSITY PORTAL`, serif `CONSULTA.AI`, and subtitle; `58%` `#FBF9F6` right pane with top-right `Back to system overview` link and centered `.auth-panel` card).
  - Tokenized `public/css/consulta.css` with all Warm Sanctuary Slate variables, Option 1 sidebar/footer flex rules, `.stats-grid` / `.stat-card`, `.status-submitted`, `.table-queue`, focus-visible outlines, and `prefers-reduced-motion`.

- [ ] **Step 1: Update `tests/Feature/LoginEntryTest.php` to pin the new unified Sign-In & Landing expectations**

Update `LoginEntryTest`:
- Landing page exposes unified `Sign in` (`route('login')`), preserves `#account-access` FAQ explaining Google Sign-In for students and Admin-provisioned staff access.
- `/login`, `/student/login`, and `/staff/login` all return `200`, render the split-canvas enterprise sign-in with `"Continue with Google"` when Google is configured (and hide it + auto-open `<details open` password disclosure when Google is unconfigured), keep the CSRF-protected `login.submit` form (`email`, `password`, `Forgot password?`), never emit `name="role"`, and preserve all 5-role login, verification, inactive, and student-only registration security assertions.

- [ ] **Step 2: Run `LoginEntryTest.php` to confirm new UI assertions fail**

Run: `php artisan test --compact tests/Feature/LoginEntryTest.php`
Expected: FAIL on the new unified Sign-In / Google CTA / disclosure assertions.

- [ ] **Step 3: Implement `partials/icon.blade.php`, `layouts/auth.blade.php`, tokenized `consulta.css`, auth views, and landing/public polish**

- Create `resources/views/partials/icon.blade.php` with crisp 18px stroke-1.75 SVG glyphs + official Google multicolor/monochrome `G` mark.
- Refactor `public/css/consulta.css` with Spec Section 5.1 exact tokens (`Gelasio`, `Lato`, `Spline Sans Mono`, `#FBF9F6` ground, `#142A25` sanctuary deep, `#1B2428` sidebar, `#486457` sage active nav, `#9B4500`/`#FFEDE5` amber attention accents, `#284E60`/`#E6EFF3` slate info for `.status-submitted`), preserving every existing class name used across OCR, office records, reports, and action plans while fixing `.stats-grid`/`.stat-card`, sidebar pinned footer, and table wrapping.
- Create `resources/views/layouts/auth.blade.php` (Google Fonts link with system fallback, Option 3 split-canvas structure, responsive collapse `< 960px`, accessible error summary).
- Update `resources/views/auth/login.blade.php` to extend `layouts.auth`:
  - Primary **"Continue with Google"** link/button (`route('auth.google.redirect')`) when `GoogleAuthService::isConfigured()`.
  - Concise institutional access note from Spec Section 5.2.
  - Collapsible `<details class="auth-password-disclosure" @if($errors->any() || !$googleConfigured) open @endif>` labeled `"Sign in with institutional password"` (collapsed by default on clean load when Google is configured, matching Option 3; auto-expanded on validation errors or when Google OAuth is disabled).
  - Inside disclosure: CSRF-protected form (`action="{{ route('login.submit') }}"`), email/password fields, `Forgot password?`, and `Create a student account` (omitted on `/staff/login`).
- Style `resources/views/auth/google-onboarding.blade.php`, `register.blade.php`, `forgot-password.blade.php`, `reset-password.blade.php`, and `verify-email.blade.php` on `layouts.auth`.
- Update `resources/views/layouts/public.blade.php` (add Google Fonts link + unified `Sign in` button in guest navbar) and `resources/views/auth/landing.blade.php` (unified `Sign in` CTAs + updated `#account-access` FAQ).

- [ ] **Step 4: Run tests + commit**

Run: `php artisan test --compact tests/Feature/LoginEntryTest.php tests/Feature/GoogleAuthTest.php tests/Feature/AuthenticationPolicyTest.php`
Expected: All PASS. Commit with `feat: apply Warm Sanctuary Slate design system and split-canvas enterprise sign-in`.

---

### Task 5: Option 1 Workspace Shell, 5-Role Dashboard Polish, Full Regression & Real Browser Verification

**Files:**
- Modify: `resources/views/layouts/dashboard.blade.php`, `resources/views/proposal/dashboard.blade.php`

**Interfaces:**
- Consumes: Task 4 `public/css/consulta.css` tokens & `partials/icon.blade.php`.
- Produces: Polished Option 1 shared workspace shell across all 5 roles with pinned non-scrolling `Sign out` footer, SVG nav icons, uncramped Faculty `Priority queue`, and styled Admin/Dean/Guidance metric cards.

- [ ] **Step 1: Upgrade `resources/views/layouts/dashboard.blade.php`**

- Load Google Fonts (`Gelasio`, `Lato`, `Spline Sans Mono`) with graceful offline system fallbacks.
- Restructure `.sidebar` as a 3-part full-height flex column:
  1. `.sidebar-header`: brand shield/logo + `CONSULTA.AI` + concise role workspace subtitle (`Student Workspace`, `Faculty Workspace`, `Dean Workspace`, `Guidance / SAO`, `Administration`).
  2. `<nav class="sidebar-nav">` (`flex: 1; min-height: 0; overflow-y: auto`): every nav item rendered with its 18px `@include('partials.icon', ...)` glyph + clear label + accessible unread badge.
  3. `.sidebar-footer` (`flex-shrink: 0`): permanently pinned `Sign out` form with logout icon, never pushed below the fold on short viewports.
- Upgrade `.topbar`: clean horizontal bar displaying user name, tabular monospace `institutional_id`, subtle role chip (`$u->roleLabel()`), and sage `Active` pill.

- [ ] **Step 2: Upgrade `resources/views/proposal/dashboard.blade.php`**

- **Faculty Overview:** 5 `.metric-card` tiles (`Awaiting review` uses warm amber numeral class `.metric-number-attention` when `$pendingRequests > 0`, `Today's meetings`, `Availability windows`, `Validated high / urgent`, `Active cases`); clean 8/4 split where `Priority queue` merges Student & Concern cleanly (matching Option 1 Stitch mockup), uses `.code-mono` nowrap on `Reference`, semantic priority & status pills (`.status-submitted` tinted cleanly), and crisp `Review` button; `Today's schedule` right panel with `Philippine time (UTC+8)`.
- **Admin / Dean / Guidance Overview:** Replace unstyled `.stats-grid` / `.stat-card` with the unified `.metric-card` row (`Consultation cases`, `Awaiting review` with amber emphasis when `> 0`, `Appointments`) and refined Quick actions card.
- **Student Overview:** Align metric cards and `Recent requests` table with the same `.code-mono` reference codes and tinted status pills.

- [ ] **Step 3: Run Pint + full PHPUnit regression suite (isolated SQLite `:memory:`)**

Run:
```powershell
vendor/bin/pint --dirty --format agent
php artisan test --compact
```
Expected: All 1,559+ existing tests plus all new Google Auth & Provisioning tests PASS with zero errors, failures, or skips.

- [ ] **Step 4: Commit workspace shell & dashboard polish**

Commit with `feat: upgrade shared workspace shell and fix Faculty and Admin dashboards`.

- [ ] **Step 5: Apply additive migration `000140` locally & perform real browser verification**

- Verify `php tools/verify-development.php`, run `php artisan migrate --force` on local `d:/CONSULTA AI/database/database.sqlite`, and confirm `http://127.0.0.1:8002` is running.
- Run a real browser walkthrough via the `browser` subagent checking:
  - Desktop (`1440×900`): Landing page, Unified Split-Canvas Sign-In (collapsed + expanded password disclosure, and clicking `"Continue with Google"` reaches `accounts.google.com` OAuth consent screen cleanly!), Student Dashboard, Faculty Dashboard (`CR-DEMO-001` single-line nowrap, amber attention cue), Admin Dashboard (styled metric cards), Admin Users (Google provisioning toggle), and Profile (Sign-in method card).
  - Short laptop (`1280×640`): verify pinned `Sign out` button is visible in the viewport without scrolling the sidebar.
  - Mobile (`375×812`): verify zero horizontal overflow (`scrollWidth <= innerWidth`), stacked auth layout, and mobile drawer toggle.
  - Zero HTTP 4xx/5xx errors, zero JS console errors.
