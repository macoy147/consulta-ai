# Student and staff sign-in entries

December 1, 2026. Version 3.0 now presents explicit Student and Staff sign-in choices. Staff includes Faculty, Dean, Guidance / SAO and Admin. Application changes are implemented; isolated verification and browser limits are recorded below.

## Entry and account behavior

| Entry | Visible purpose | Submission |
| --- | --- | --- |
| `/student/login` | Student sign in; student registration and recovery links | Existing `POST /login` |
| `/staff/login` | Staff sign in; Faculty, Dean, Guidance / SAO and Admin named on the form; staff account-access link | Existing `POST /login` |
| `/login` | Shared sign-in fallback for all accounts, including existing links and authentication redirects | Existing `POST /login` |

The public header and landing calls to action expose both entries. The landing account-access FAQ explains that students can register, administrators provision Faculty/Dean/Guidance accounts, and Administrator access requires an existing institutionally authorized account. Registration returns to the Student entry. The staff form offers account-access guidance instead of a student registration call to action.

These entries provide presentation context. They do not create roles or select permissions: the stored authenticated account role determines the dashboard. Valid credentials submitted from either form retain that account's actual role. The existing shared login handler, throttling, audit failure behavior, active-status checks, session protections, password recovery and required verification are unchanged. Public registration still forces Student even if a privileged role or verification timestamp is submitted.

No first-Admin wizard, new staff registration, automatic account creation, verification bypass or delivery configuration is introduced. Existing institutional provisioning and SMTP limitations remain. Working email/inbox delivery is not verified by fixture tests.

## Exact files

| File | Purpose |
| --- | --- |
| `routes/web.php` | Add guest-only Student and Staff GET entries; keep existing shared POST. |
| `app/Http/Controllers/AuthController.php` | Derive the display context from the GET route. No login or following authentication method changed. |
| `resources/views/layouts/public.blade.php` | Clearly labelled Student/Staff navigation, public navigation landmark and current-page indication. |
| `resources/views/auth/login.blade.php` | Contextual headings, all staff role labels, switch links, accessible audience description and appropriate account-access links. |
| `resources/views/auth/register.blade.php` | Return existing students to Student sign in. |
| `resources/views/auth/landing.blade.php` | Student/Staff entry actions and account-provisioning FAQ. |
| `public/css/consulta.css` | Wrap header actions on narrow screens, remove the old rule hiding the first sign-in button, and style visible keyboard focus/current entry links. |
| `tests/Feature/LoginEntryTest.php` | Twenty-one meaningful HTTP/Blade/login tests for all five roles, verification, inactive accounts, spoofed role input, registration and error return. |
| `docs/AUTH_LOGIN_UI_HANDOFF.md` | This implementation and verification record. |
| `PROJECT_CONTEXT.md`, `docs/VERSION_HANDOFF.md`, `docs/READINESS_PLAN.md`, `docs/AUTH_HANDOFF.md` | Current checkpoint and authentication handoff links; historical evidence retained. |

The `D:` clones were inspected as reference material; no branch was switched and no wholesale branch merge was performed. Their available `feature/ui-fixes` reference already separates some sign-in paths but does not expose Dean/Guidance in its staff chooser. This implementation keeps every current staff role discoverable without replacing the newer 3.0 authentication, Qwen or HITL implementation.

## Verification

Private evidence root: `.tmp/login-ui-20261201/`. The copied private bootstrap forces SQLite in memory, isolated storage/cache/keys and fake mail before Laravel. Tests never connect to the working MySQL database. Runs are serial when they share that storage root.

| Check | Actual result | Evidence |
| --- | --- | --- |
| New login-entry tests | 21 tests / 236 assertions passed | `tests/login-entry.xml`, `login-entry.txt` |
| Initial broader authentication run | 90 tests / 997 assertions, one test-fixture failure on a later GET without the response session cookie | `tests/focused.xml`, `focused.txt` |
| Full application regression | 1,559 tests / 12,918 assertions; zero errors/failures/skips | `tests/release.xml`, `release.txt` |
| Actual browser inspection | Blocked: fresh browser inventory reported browser access host unavailable | No visual or keyboard browser success claimed |

The failed fixture initially followed an error redirect with an unrelated array-session request. It now carries the encrypted response cookie as a browser would; the error text, return destination and absence of a flashed password all pass. No product authentication change was made to accommodate the fixture.

The new tests verify headings, labels/controls, active navigation semantics, CSRF form presence, recovery links, all five actual credential login/dashboard paths, role-body spoofing refusal to change privileges, inactive-account refusal and unverified-account denial. CSRF enforcement itself remains the existing middleware; these kernel tests do not replace a real browser journey.

The mobile CSS correction removes an existing hidden-button rule, but actual viewport wrapping, keyboard/focus appearance and browser console behavior remain unverified because the browser host is unavailable. No new JavaScript is required for entry selection.

## Preservation and rollout

No database migration, working data/key/environment change, application service start or SMTP operation occurred. The manuscript, frozen Qwen/Rubric/Final90 sources and research results are outside this change. Phase 3A/3B backend gates and prior acceptance limitations remain in force. All 24 protected environment/manuscript/frozen-reference paths matched their task-start hashes. Registration, POST login and all following authentication methods matched their previous source exactly; only the GET display method changed. Three changed PHP source/test files passed syntax checks. The source baseline, 13-file changed inventory, protected hashes and syntax results are retained under the private evidence root.

Working deployment and native MySQL were not rerun for this presentation-only change. Browser acceptance remains outstanding. The working server must serve this version-3.0 checkout to display the new entries; the `D:` clones are separate directories.

## Reproduction

```powershell
$env:PAO_DISABLE='true'
php -d memory_limit=512M vendor/phpunit/phpunit/phpunit --bootstrap .tmp/login-ui-20261201/test-bootstrap.php --filter LoginEntryTest --cache-directory .tmp/login-ui-20261201/tests/cache
```

The full regression uses the same bootstrap without the filter. It uses only disposable test state; do not repoint it at the working database or run working migrations/seeding for these UI changes.
