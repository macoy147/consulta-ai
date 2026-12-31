# CONSULTA.AI — UI/UX Overhaul & Enterprise Google Sign-In Design Specification

**Date:** 2026-12-31  
**Target branch:** New feature branch from `main` (e.g., `feature/ui-overhaul-google-auth`)  
**Visual reference:** [Stitch Canvas (`projects/15276534914432626565`)](https://stitch.google.com/projects/15276534914432626565) — Option 3 (*Quiet Sanctuary*) Sign-In paired with Option 1 (*Warm Editorial Slate*) Workspace Shell

---

## 1. Intent & Why

CONSULTA.AI currently has a strong Laravel 13 / MySQL / SQLite backend (1,559 passing tests, 5 roles, mandatory HITL gates, OCR, scheduling, and audit trails), but two gaps hold back its readiness for real campus use and capstone defense:

1. **Dated split sign-in and email-code friction:** Separate Student/Staff password pages feel old-school, SMTP verification is blocked locally, and Admins must invent initial passwords when provisioning Faculty, Dean, or Guidance / SAO accounts.
2. **Visual roughness across screens:** While the existing warm ivory/charcoal palette fits the domain, the UI lacks a cohesive enterprise token system, has an unstyled Admin dashboard summary grid (`.stats-grid` / `.stat-card`), cramped Faculty `Priority queue` wrapping, a missing pill style on `Submitted`, and a fixed sidebar whose `Sign out` button drops below the fold on ~640px-tall screens.

The goal is an interface that feels **professional, peaceful, and intentional**: calm enough for anxious students seeking academic or welfare support, and crisp and authoritative enough for faculty triage, administrative oversight, and capstone defense.

---

## 2. Goals, Non-Goals & Anti-Goals

### Goals
- **Unified Enterprise Google Sign-In** via `laravel/socialite` (v5.33+ for Laravel 13) with strict 5-role security and zero self-privilege escalation.
- **Zero-orphan 1-step Student Google onboarding** collecting the required unique 8-digit `institutional_id` before creating the `users` row.
- **Passwordless Admin staff pre-provisioning** by Google email for Faculty, Dean, and Guidance / SAO accounts, while preserving optional local password provisioning.
- **Configurable Google domain allowlist** (`GOOGLE_ALLOWED_DOMAINS`): open to any verified Google account (e.g., `@gmail.com`) during capstone testing when empty, lockable to institutional domains (e.g., `uclm.edu.ph`) via `.env` for production.
- **Offline defense safety net:** Keep a collapsible local email/password sign-in fallback and preserve existing password-based seeded accounts and automated tests.
- **Cohesive Tokenized Design System ("Warm Sanctuary Slate")** in `public/css/consulta.css` combining Option 3's split-canvas Sign-In with Option 1's Warm Editorial Slate dashboard shell, fixing all identified layout/CSS defects across all 5 roles.

### Non-Goals
- No rewrite to React/Next.js, Inertia, Livewire, or Tailwind v4 across all 40+ Blade templates.
- No changes to consultation routing logic, HITL review gates, OCR pipelines, AI priority models, or MySQL triggers.
- No dark-mode toggle in this iteration (tokens stay clean and light-mode-first with WCAG AA ≥ 4.5:1 contrast).
- No multi-provider OAuth (Microsoft/GitHub/Apple) — Google OAuth 2.0 only.
- No public self-registration for Faculty, Dean, Guidance / SAO, or Administrator roles.

### Anti-Goals (Failures Even If Technically Working)
- **Role escalation via Google:** A new Google sign-in must *never* create or promote a user into `faculty`, `dean`, `guidance_sao`, or `admin`.
- **Account takeover via email mismatch:** Linking or signing in with an unverified Google email, or overriding an already-bound `google_sub` with a different Google account, is forbidden.
- **Broken offline defense:** If Google credentials are absent or internet is unavailable during defense, the app must still allow clean password login without crashing or blocking.
- **Marketing clutter on working pages:** Per `AGENTS.md`, only the landing page contains system explanations and the walkthrough; working pages remain concise, operational, and accessible.
- **Breaking existing database schemas or tests:** No destructive migrations, no changes to existing `password` / `institutional_id` non-null constraints, and all existing PHPUnit security/role/HITL tests must remain green.

---

## 3. Approaches Considered

| Approach | Summary | Trade-offs | Decision |
|---|---|---|---|
| **Approach A — Tokenized CSS Design System on Existing Blade + Laravel Socialite** | Refactor `public/css/consulta.css` with unified design tokens; redesign Sign-In, Student Onboarding, shared Dashboard shell, Admin/Faculty dashboards, Admin Users, and Landing polish on existing Blade + Bootstrap; add `laravel/socialite` + additive migration. | Fast, low regression risk, preserves Bootstrap compatibility for OCR/modals/forms and all 1,559 tests; zero mandatory Vite rebuild loop. | **Selected** |
| **Approach B — Full Tailwind v4 + Vite Migration + Laravel Socialite** | Convert layouts and 40+ Blade views from Bootstrap to Tailwind v4 utility classes. | Higher utility flexibility, but high churn across OCR/HITL/scheduling views and elevated regression risk. | Rejected |
| **Approach C — Auth & Bug Fixes Only** | Redesign only Sign-In, Onboarding, and Admin Users plus fix the 2 dashboard bugs. | Lowest effort, but fails to deliver a cohesive "professional, peaceful, with intent" workspace overhaul. | Rejected |

---

## 4. Enterprise Google Sign-In & 5-Role Architecture

### 4.1 Additive Schema Migration (SQLite & MySQL Compatible)

Create additive migration `2026_12_31_000140_add_google_auth_columns_to_users_table.php` on `users`:

| Column | Type | Default | Purpose |
|---|---|---|---|
| `google_sub` | `string(255)`, nullable, unique | `null` | Immutable Google subject identifier (`$socialiteUser->getId()`). Primary lookup key after linking. |
| `google_avatar` | `string(2048)`, nullable | `null` | Optional avatar URL synced from Google (not relied on for offline rendering; initials fallback always supported). |
| `google_linked_at` | `timestamp`, nullable | `null` | Timestamp when the Google identity was first bound to this account. |
| `auth_provider` | `string(20)` | `'local'` | `'local'`, `'google'`, or `'hybrid'` (linked local + Google). |
| `has_local_password` | `boolean` | `true` | `false` for Google-only accounts (new Google Students and Google-provisioned staff). Existing users default to `true`. |

**Important invariants:**
- `users.password` stays `NOT NULL`. For Google-only accounts (`has_local_password = false`), store `Hash::make(Str::random(64))` — cryptographically unguessable, yet satisfies `NOT NULL` and Laravel's `AuthenticateSession` (`password_hash_web`) middleware seamlessly.
- `users.institutional_id` stays `NOT NULL UNIQUE`. New Google students supply their 8-digit Student ID in the onboarding step *before* the `users` row is inserted.
- `down()` drops only the 5 added columns (dropping the unique index on `google_sub` first for SQLite/MySQL portability).

### 4.2 Configuration (`config/services.php`, `config/authentication.php`, `.env.example`)

- In `config/services.php`:
  ```php
  'google' => [
      'client_id' => env('GOOGLE_CLIENT_ID'),
      'client_secret' => env('GOOGLE_CLIENT_SECRET'),
      'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL').'/auth/google/callback'),
  ],
  ```
- In `config/authentication.php`:
  ```php
  'google_enabled' => (bool) env('AUTH_GOOGLE_ENABLED', true),
  'google_allowed_domains' => array_values(array_filter(array_map(
      fn (string $d): string => strtolower(trim(ltrim($d, '@'))),
      explode(',', (string) env('GOOGLE_ALLOWED_DOMAINS', ''))
  ))),
  ```
- Helper method (`GoogleAuthService::isConfigured()`): returns `true` only when `config('authentication.google_enabled')` is true AND both `services.google.client_id` and `services.google.client_secret` are non-empty strings.
- `.env.example` documents `AUTH_GOOGLE_ENABLED=true`, `GOOGLE_CLIENT_ID=`, `GOOGLE_CLIENT_SECRET=`, `GOOGLE_REDIRECT_URI=http://127.0.0.1:8002/auth/google/callback`, and `GOOGLE_ALLOWED_DOMAINS=` (empty = allow any verified Google email during capstone testing; set e.g. `uclm.edu.ph` for production domain lock).

### 4.3 Routes & OAuth Flow (`GoogleAuthController` + `GoogleAuthService`)

Guest routes (under `middleware('guest')`):
- `GET /auth/google/redirect` (`auth.google.redirect`) — throttled (`throttle:20,1`). If Google auth is not configured, redirect to `login` with a clear status message. Otherwise redirect via `Socialite::driver('google')->scopes(['openid', 'profile', 'email'])->with(['prompt' => 'select_account'])->redirect()`.
- `GET /auth/google/callback` (`auth.google.callback`) — throttled (`throttle:20,1`). Handles OAuth cancellation/invalid state cleanly (redirects to `login` with friendly error, never 500s).
- `GET /auth/google/complete-profile` (`auth.google.onboarding`) — displays 1-step Student profile completion when a valid, unexpired `google_pending_registration` exists in session; otherwise redirects to `login`.
- `POST /auth/google/complete-profile` (`auth.google.onboarding.store`) — throttled (`throttle:10,1`). Validates `name` and `school_id_number` (`digits:8`, unique across `users.institutional_id` including soft-deleted + `staff_profiles.employee_number`). Creates `User` inside `DB::transaction` with `role = User::ROLE_STUDENT` hardcoded (no `student_profiles` row is inserted at onboarding, matching `AuthController::register()` so `student_profiles`'s `NOT NULL` academic fields remain populated through Study-Load Verification or Admin enrollment), logs `account.registered_google` and `account.login_succeeded`, clears session payload, logs in user, regenerates session, puts `password_hash_web`, and redirects to `student.dashboard`.

### 4.4 Callback Resolution Algorithm (Strict Security Order)

Given verified Google callback payload (`$sub`, `$email = Str::lower(trim($rawEmail))`, `$emailVerified`, `$name`, `$avatar`):

1. **Require verified Google email:** Reject if `$sub` is empty, `$email` is empty, or Google's `email_verified` claim is not explicitly `true`. Audit log `account.google_login_rejected` (`reason: unverified_email`).
2. **Primary match by `google_sub` (`User::withTrashed()->where('google_sub', $sub)->first()`):**
   - If found and soft-deleted or `account_status !== 'active'`: reject with `"This account is inactive."`, audit log `account.login_inactive` (`method: google`).
   - If found and active: update `last_login_at`, sync `google_avatar`, set `email_verified_at ??= now()`, audit log `account.login_succeeded` (`method: google`), authenticate, regenerate session, set `password_hash_web`, and redirect to `intended(route('dashboard.redirect'))`.
3. **Secondary match by exact normalized `email` (`User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first()`):**
   - If found and soft-deleted or `account_status !== 'active'`: reject with `"This account is inactive."`, audit log `account.login_inactive` (`method: google`).
   - If found and `google_sub` is already set to a **different** value: reject with `"This email is already linked to a different Google account. Contact an administrator."`, audit log `account.google_conflict`.
   - If found and `google_sub` is null (either an **Admin-pre-provisioned Faculty/Dean/Guidance/Admin account** OR an **existing local Student/Staff account**):
     - **Pre-hijacking & domain-bypass protection (Builder-check call):**
       - If the matched account is an **unverified local-password account** (`has_local_password === true && email_verified_at === null`):
         1. Enforce `GOOGLE_ALLOWED_DOMAINS` (if non-empty, reject if the email domain is not allowed, preventing domain-allowlist bypass via local `/register`).
         2. Inside `DB::transaction` with `lockForUpdate()`, **neutralize the unverified local password** (`password = Hash::make(Str::random(64))`, `has_local_password = false`, `auth_provider = 'google'`, `remember_token = Str::random(60)`), revoke pending password-reset tokens and email-verification codes, then bind `google_sub`, `google_avatar`, `google_linked_at = now()`, set `email_verified_at = now()`, and update `last_login_at`. This prevents an attacker who pre-registered a victim's email locally from keeping a working password once the real mailbox owner signs in with Google.
       - Otherwise (account is **already email-verified** OR **Admin-provisioned Google-only** with `has_local_password === false`):
         - Inside `DB::transaction` with `lockForUpdate()`, verify `google_sub` is still null and `account_status === 'active'`, bind `google_sub`, `google_avatar`, `google_linked_at = now()`, set `auth_provider = $user->has_local_password ? 'hybrid' : 'google'`, set `email_verified_at ??= now()`, and update `last_login_at`.
     - Audit log `account.google_linked` and `account.login_succeeded` (`method: google`).
     - Authenticate, regenerate session, set `password_hash_web`, and redirect to `intended(route('dashboard.redirect'))` (which routes automatically to Student / Faculty / Dean / Guidance / Admin dashboard based on stored `role`).
4. **No existing user found (New Student Self-Onboarding):**
   - Check domain allowlist: if `config('authentication.google_allowed_domains')` is non-empty and the email's domain is not in the list, reject with `"Sign-in is restricted to approved institutional Google accounts."`, audit log `account.google_domain_rejected`.
   - Store signed/session payload `google_pending_registration` (`google_sub`, `email`, `name`, `avatar`, `expires_at = now()->addMinutes(15)->timestamp`) in session and redirect to `route('auth.google.onboarding')`.
   - Never create a DB row until the Student submits their unique 8-digit Student ID.

### 4.5 Admin Pre-Provisioning & Account Lifecycle Rules

- **Admin Users (`AdminAccountController::store` + `proposal/admin-users.blade.php`):**
  - Add `access_mode` field (`'google'` or `'password'`). Default to `'password'` in API/request validation when omitted so **all existing AdminAccount tests that post password without `access_mode` pass unchanged**; in the UI, default to `'google'` for staff roles (`faculty`, `dean`, `guidance_sao`) when Google is configured, with a clean toggle to `'password'`.
  - When `access_mode === 'google'`:
    - `password` and `password_confirmation` are **not required** (ignored/omitted).
    - Backend generates `Hash::make(Str::random(64))`, sets `auth_provider = 'google'`, `has_local_password = false`, `account_status = 'active'`.
    - Account shows status badge `Active` + subtle auth tag `Google · Awaiting first sign-in` (once linked: `Google linked`).
  - When `access_mode === 'password'`:
    - Identical to today's validation and storage (`auth_provider = 'local'`, `has_local_password = true`).
- **Admin Email Change (`AdminAccountController::update`):**
  - Whenever an Admin changes an account's `email`, **also clear `google_sub = null`, `google_avatar = null`, `google_linked_at = null`** (and reset `auth_provider` to `$locked->has_local_password ? 'local' : 'google'`) so the previous Google account is immediately unlinked and cannot sign into the reassigned account.
- **Profile & Password (`ProfileController` + `profile/edit.blade.php`):**
  - Show a concise **Sign-in method** indicator (`Google linked` / `Password` / `Google + Password`).
  - For Google-only accounts (`has_local_password === false`), display a clear note (`"Your account signs in with Google."`) and allow setting a local backup password *without* demanding an unknown current password (once set, flips `has_local_password = true` and `auth_provider = 'hybrid'`), while keeping `current_password` strictly mandatory whenever `has_local_password === true`.
- **Password Recovery Guard (`PasswordRecoveryController` — Builder-check call):**
  - Accounts with `has_local_password === false` (Google-only accounts and unlinked Google-provisioned staff) **cannot** establish a local password via `/forgot-password`. `PasswordRecoveryController::store()` returns the same generic anti-enumeration success message without issuing a reset token, and `PasswordRecoveryController::update()` rejects any reset attempt for `has_local_password === false`. Backup local passwords may only be added from the authenticated `Profile & password` screen.
- **Login Entry Compatibility (`AuthController` + `LoginEntryTest`):**
  - Keep routes `/login`, `/student/login`, `/staff/login`, and `/register` all active and functional.
  - `/login` is the primary **Unified Enterprise Sign-In** (Option 3 split-canvas). `/student/login` and `/staff/login` render the exact same elevated split-canvas design with contextual helper line and links, keeping every role/security/CSRF/rate-limit invariant intact.
  - **Public Header & Landing CTAs (Builder-check call):** Replace the old split `Student sign in` / `Staff sign in` buttons in the public navbar, hero, and footer CTA with a single clean **`Sign in`** button pointing to `route('login')` (matching the Unified Enterprise Sign-In mockup), and update the `#account-access` FAQ text to explain unified Google Sign-In for students and Admin-provisioned Google access for staff. Update `LoginEntryTest` accordingly while keeping every route (`/login`, `/student/login`, `/staff/login`, `/register`) and all 5-role security invariants tested, and add comprehensive `GoogleAuthTest` covering all 5 roles, domain allowlist, pre-hijacking neutralization, conflict prevention, unverified email rejection, soft-deleted/inactive rejection, 1-step Student onboarding, password-recovery blocking on Google-only accounts, and Admin passwordless provisioning.

---

## 5. Visual Design System ("Warm Sanctuary Slate")

Combines **Option 3 (*Quiet Sanctuary*) Sign-In** with **Option 1 (*Warm Editorial Slate*) Workspace Shell**.

### 5.1 Design Tokens (`public/css/consulta.css`)

#### Color Palette
| Token | Hex | Role |
|---|---|---|
| `--bg-canvas` | `#FBF9F6` | Warm porcelain workspace ground |
| `--bg-surface` | `#FFFFFF` | Elevated cards, auth panel, tables |
| `--bg-subtle` | `#F5F3F0` | Table headers, secondary containers, subtle fills |
| `--bg-muted` | `#EFEEEB` | Hover tints, neutral badges |
| `--border-hairline` | `#E2E0DB` | Default 1px card & table borders |
| `--border-strong` | `#C7C9C5` | Inputs, secondary button borders |
| `--ink-primary` | `#1B1C1A` | Primary headings & body text |
| `--ink-secondary` | `#434A4D` | Secondary copy, table metadata |
| `--ink-muted` | `#666E70` | Labels, helper text, timestamps |
| `--sanctuary-deep` | `#142A25` | Sign-In atmospheric left panel & primary CTAs (`Continue with Google`, `Review`) |
| `--sanctuary-hover` | `#0C1C18` | Primary CTA hover |
| `--sidebar-bg` | `#1B2428` | Deep slate-charcoal workspace sidebar (Option 1) |
| `--sidebar-active-bg` | `#486457` | Muted sage active nav pill |
| `--sidebar-active-text` | `#FFFFFF` | Active nav text & icon |
| `--sidebar-text` | `rgba(251, 249, 246, 0.80)` | Default sidebar links |
| `--sage-text` / `--sage-bg` | `#234B3A` / `#E3F1EA` | Active, Confirmed, Completed, Low priority |
| `--amber-text` / `--amber-bg` | `#9B4500` / `#FFEDE5` | **Attention-only:** Awaiting review count, Moderate priority, Pending review, Reschedule |
| `--crimson-text` / `--crimson-bg` | `#A62424` / `#FCE8E6` | High / Urgent priority, Rejected, Inactive, Destructive |
| `--slate-info-text` / `--slate-info-bg` | `#284E60` / `#E6EFF3` | Submitted, Open, Assigned, Scheduled, Under review |

#### Typography
- **Display / Headings (`--font-serif`):** `'Gelasio', Georgia, 'Times New Roman', serif` (600 weight, tight tracking `-0.02em`) for brand mark, `h1`, `h2` section titles, and KPI metric figures.
- **UI / Body (`--font-sans`):** `'Lato', system-ui, -apple-system, 'Segoe UI', sans-serif` (400 / 700 weights) for navigation, labels, forms, table cells, and buttons.
- **Codes / IDs / Timestamps (`--font-mono`):** `'Spline Sans Mono', ui-monospace, 'Cascading Code', Consolas, monospace` with `font-variant-numeric: tabular-nums` for `CR-DEMO-001`, `FAC-2026-001`, `20000001`, and `UTC+8` times.
- Loaded via `<link>` to Google Fonts with `display=swap` and clean system fallbacks for offline defense environments.

#### Shapes, Depth & Motion
- **Radius:** `8px` cards/panels, `6px` buttons/inputs/pills, `9999px` status badges.
- **Elevation:** Tonal layering (`#FFFFFF` over `#FBF9F6`) + `1px solid var(--border-hairline)` + subtle shadow `0 1px 3px rgba(27, 28, 26, 0.04)`. No heavy drop shadows or decorative gradients.
- **Motion:** `120ms ease-out` for hover/focus; `200ms cubic-bezier(0.2, 0, 0, 1)` for disclosures; full `@media (prefers-reduced-motion: reduce)` support.
- **Icons:** Clean 18px inline SVG icons (1.75px stroke, `aria-hidden="true"`) via a tiny Blade partial/helper — no emojis as UI chrome.

### 5.2 Key Screen Specifications

1. **Unified Enterprise Sign-In (`resources/views/auth/login.blade.php` + dedicated auth layout or split-body mode in `layouts/public.blade.php`):**
   - **Desktop (`>= 960px`):** Full-height split canvas (`42%` deep forest-slate left panel `#142A25` with subtle shield/brand mark `"UNIVERSITY PORTAL"`, large serif `"CONSULTA.AI"`, and `"Academic Consultation, Advising & Case Management"`; `58%` warm porcelain `#FBF9F6` right side with top-right `"← Back to system overview"` link and centered white auth card `max-width: 440px`).
   - **Mobile (`< 960px`):** Compact forest-slate brand header banner above the centered white auth card.
   - **Auth Card Content:**
     - Heading (`Sign in`, or contextual `Student sign in` / `Staff sign in` on legacy entry URLs).
     - Concise routing copy: *"Students sign in with Google to get started. Faculty, Dean, Guidance / SAO, and Admin accounts route automatically to your assigned workspace."*
     - Primary full-width **"Continue with Google"** button (`#142A25` with crisp Google `G` SVG mark). Hidden/replaced by a subtle status notice if Google OAuth isn't configured in `.env`.
     - Hairline divider + collapsible `<details class="auth-password-disclosure">` labeled **"Sign in with institutional password"** (opens automatically when `$errors->any()` or when Google OAuth is disabled). Inside: CSRF-protected email & password fields, submit button, `"Forgot password?"`, and `"Create a student account"` link (omitted on `/staff/login`).
2. **1-Step Student Google Onboarding (`resources/views/auth/google-onboarding.blade.php`):**
   - Same split-canvas layout. Shows verified Google email pill, editable Full Name, required **8-digit Student ID** (`inputmode="numeric"`, `pattern="[0-9]{8}"`), primary `"Complete setup & continue"` CTA, and `"Cancel and use another account"` action (clears session payload). Matches `AuthController::register()` by deferring verified academic profile fields (`program_code`, `year_level`, `section_code`) to Study-Load Verification or Admin enrollment.
3. **Shared Workspace Shell (`resources/views/layouts/dashboard.blade.php`):**
   - Fixed `264px` `#1B2428` sidebar with 3-section flexbox (`height: 100vh; overflow: hidden`):
     1. Fixed top brand block (`CONSULTA.AI` + role subtitle).
     2. Scrollable middle `<nav class="sidebar-nav">` (`flex: 1; min-height: 0; overflow-y: auto`) with clean SVG icons and muted sage (`#486457`) active pill.
     3. Permanently pinned bottom `.sidebar-footer` (`flex-shrink: 0; border-top: 1px solid rgba(255,255,255,.10)`) containing `Sign out` — never hidden below the fold on short laptop viewports.
   - Refined editorial topbar: page title slot / user identity (`Dr. Avery Sample`, monospace `FAC-2026-001`, neutral role chip, sage `Active` pill).
4. **Dashboards Across All 5 Roles (`resources/views/proposal/dashboard.blade.php`):**
   - **Faculty Overview:** 5 crisp `.metric-card` KPI tiles (with warm amber numeral emphasis on `Awaiting review` when `> 0`), 8/4 responsive split with **uncramped `Priority queue` table** (combine Student + Concern in one readable column as in the Stitch mockup; `white-space: nowrap` on monospace `Reference`, Priority pill, Status pill, and `Review` button) + clean `Today's schedule` card.
   - **Admin / Dean / Guidance Overview:** Replace unstyled `.stats-grid` / `.stat-card` with the unified `.metric-card` grid (and style `.stats-grid` / `.stat-card` in CSS as a safe fallback for any other view referencing them).
   - **Student Overview:** Same unified `.metric-card` + uncramped `Recent requests` table with properly tinted `.status-submitted` badge.
5. **Admin Users & Roles (`resources/views/proposal/admin-users.blade.php`):**
   - Clean segmented radio/select toggle for **Access method**: `Google Sign-In (no password required)` vs `Local password`. When `Google Sign-In` is chosen, hide and disable password inputs cleanly via JS and show helper note *"Account will link automatically on first Google sign-in."*
   - Accounts table adds concise monospace ID + auth status subtitle (`Google linked`, `Awaiting Google sign-in`, or `Password` + verification status).
6. **Landing Page (`resources/views/auth/landing.blade.php` + `layouts/public.blade.php`):**
   - Update header and CTA tokens to the new Warm Sanctuary Slate palette and serif/sans typography while preserving the 66-screen walkthrough and FAQ disclosures.
   - Replace the old split `Student sign in` / `Staff sign in` buttons in the header, hero, security banner, and bottom CTA with a single unified **`Sign in`** button (`route('login')`) alongside **`Explore the pages`**, and update the `#account-access` FAQ entry to describe Google Sign-In for students and Admin-provisioned Google access for Faculty, Dean, Guidance / SAO, and Admin. (`/student/login` and `/staff/login` routes remain live for backward compatibility.)

---

## 6. Decisions Left to the Builder

- Exact inline SVG path definitions for sidebar/auth icons (consistent 18px stroke-1.75 set).
- Exact Bootstrap grid breakpoints and responsive table padding adjustments to prevent horizontal overflow at `1280px`, `1440px`, and `375px`.
- Exact PHPUnit test file organization (extending `LoginEntryTest` and creating `GoogleAuthTest` + `AdminGoogleProvisioningTest` with mocked Socialite provider responses).
- Whether `auth/register.blade.php`, `auth/forgot-password.blade.php`, and `auth/reset-password.blade.php` also reuse the split-canvas auth shell (recommended for visual consistency across all auth routes).

---

## 7. Verification Plan

1. **Automated tests (isolated SQLite `:memory:` only — never touch working DB):**
   - New `GoogleAuthTest`: all 5 roles auto-routing via `google_sub` and pre-provisioned email linking, unverified Google email rejection, `google_sub` conflict rejection, soft-deleted & inactive account rejection, `GOOGLE_ALLOWED_DOMAINS` open vs restricted behavior, 1-step Student onboarding (valid 8-digit ID, duplicate ID rejection, hardcoded `student` role even if `role=admin` is posted, expired session payload handling), Admin passwordless staff provisioning + email change unlinking `google_sub`, and fallback when Google is unconfigured.
   - Full PHPUnit regression suite (`php artisan test`) passing with zero errors/failures.
   - Run `vendor/bin/pint --dirty --format agent` on all modified PHP files.
2. **Real browser visual verification (`http://127.0.0.1:8002` — local SQLite development clone):**
   - This workspace clone runs on its own local SQLite demo database (`d:/CONSULTA AI/database/database.sqlite`, which already has migrations `000000`–`000130` applied and fictional demo accounts seeded—not the team's external working MySQL server). Applying the additive `000140` migration locally verifies both SQLite runtime and browser flows while keeping `000140` MySQL 8 compatible for future production/cloud rollout.
   - Verify desktop (`1440×900`), short laptop (`1280×640` — confirm pinned `Sign out` stays visible), and mobile (`375×812`) across Landing, Sign-In (collapsed & expanded password disclosure), Student Onboarding, Student Dashboard, Faculty Dashboard (confirm zero awkward wrapping on `CR-DEMO-001`), Admin Dashboard (confirm `.stats-grid` cards render cleanly), and Admin Users (Google provisioning form).
   - Live interactive test of Google OAuth redirect & callback with the user's configured local `.env` credentials.
