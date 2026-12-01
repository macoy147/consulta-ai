# Local development setup

This guide describes the version 3.0 local runtime and account-email requirements.

## Database configuration

**MySQL is the intended and currently configured working database.** Keep the existing application database, encryption keys and private storage. The November 1 read-only startup check connected successfully without creating a database, migrating or changing records.

The startup guard accepts the configured local MySQL application database, rejects MySQL system schemas and retains the application's own storage and `consulta30_session` cookie checks. The `.env.example` contains template values that must be reviewed before a fresh installation; never copy it over an existing `.env` or use a MySQL system schema as the application database.

Earlier handoffs describe a separate SQLite local profile. That history does not describe the current connection and no database conversion was performed for this startup correction. The legacy SQLite backup/upgrade helper still refuses MySQL before opening a connection. Tests use SQLite in memory or explicitly disposable fixtures and must never target working records. Named earlier MySQL fixture checks are recorded in [MYSQL_COMPATIBILITY_HANDOFF.md](MYSQL_COMPATIBILITY_HANDOFF.md); they do not establish current full feature parity or external delivery readiness.

| Setting | Version 3.0 development value |
| --- | --- |
| Application URL | `http://127.0.0.1:8002` |
| Database connection | Existing local MySQL application database selected in `.env` |
| Database records | Preserved in the existing MySQL installation |
| Session cookie | `consulta30_session` |
| Private storage | This application's own `storage` directory |

## Requirements

- PHP 8.3 or later with PDO MySQL, DOM/XML, XMLWriter, Zip, mbstring and OpenSSL. PDO SQLite is also needed for the isolated test suite.
- Composer.
- A modern browser for the interface and OCR worker.

Browser OCR assets are included in the repository. Installed PHP dependencies, environment secrets and working databases are excluded.

## PDF and browser OCR assets

PDF.js **6.3.289**, its worker, fonts and supporting files are bundled under `public/vendor/pdfjs`. PDF preparation runs in the browser using these local assets. Node.js is not required to use the application or read a PDF.

To rebuild the bundled PDF assets, use Node.js **22.13 or later** from `tools/ocr-assets`:

```sh
npm ci
npm run copy-pdf-assets
```

The copy script enforces the pinned package version and records file hashes in `public/vendor/pdfjs/manifest.json`. Keep the generated runtime assets and license together when publishing the application. `npm run copy-assets` rebuilds the separately bundled Tesseract assets.

The OCR pages accept PDF, JPG, PNG and WebP files up to 8 MB. Images are limited to 24 megapixels; PDFs must be unlocked and contain 1-20 pages. Select one PDF page for recognition; results are not automatically merged across pages. Standard processes the rendered page in the browser. During recognition with optional TrOCR, only the prepared image is sent to the application's local model service. Saved OCR results remain private unverified drafts and do not change academic records or scheduling permissions. Students can separately attach the original document in **Study load** and submit the reviewed draft for Administrator verification.

## New installation

These steps apply only to a deliberately new installation. They must not be used to replace the current database, settings, encryption keys or storage:

1. Run `composer install`.
2. Prepare a new `.env` with reviewed application/database settings and generate a new application key only for that new installation.
3. Configure a separately provisioned, empty MySQL application database. Do not use a system schema. Keep existing deployments on their existing database and keys.
4. Apply migrations only to that intended new database. Fictional demonstration seeding is not part of real account registration.
5. Configure account-email delivery before using required verification with real accounts, as described below. The example log transport does not send verification codes.
6. On Windows, run `start-consulta-development.bat` and open `http://127.0.0.1:8002`.

On other platforms, start the application with `php artisan serve --host=127.0.0.1 --port=8002`. The local reminder worker requires a separate scheduler.

The Windows launcher checks database/storage isolation and starts the appointment reminder worker. Both the launcher and `php artisan serve` use the application's server command, which creates a writable `storage/app/private/php-uploads` directory and applies an 8 MB upload limit, 10 MB request limit and 240-second request budget. These settings belong to the local PHP server process and do not change global PHP configuration. Restart an existing development server after updating. Other web servers require their own writable PHP upload directory and matching upload/request limits.

For an existing installation, retain the database, application encryption key and private storage. Review pending migrations and use a separately verified backup/preservation procedure before any schema change. The startup correction performs no migration, reset or reseed. Migration `2026_10_21_000120_add_study_load_submissions` adds two nullable fields to the existing `study_loads` table; it creates no new table and does not automatically submit or verify older drafts.

Administrator approval requires the account's normalized full name and eight-digit student ID, the current academic term, exact class EDP codes, subjects, complete meeting schedules and instructor assignments to match. Maintain these references through **Academic routing data** before verifying submissions. The new submission workflow has passed isolated local checks; native MySQL acceptance of this increment remains pending.

The same reminder command also checks published action-plan tasks and office follow-up dates. Intake assignment and account recovery add two tables: `intake_routes` and `password_reset_tokens`. Existing academic/case records are preserved. Administrator → Academic routing data → Intake recipients configures new non-subject routing; Users & roles manages Student, Faculty, Dean and Guidance/SAO accounts.

## Temporary local review override (December 1, 2026)

The user authorized `AUTH_REQUIRE_VERIFIED_EMAIL=false` in this version-3.0 checkout's local `.env` for overall functional testing. Other environment settings are unchanged; account verification timestamps remain untouched. Registration/login can reach role-appropriate workflows without an email code during this review. Passwords, account status, permissions and case HITL gates still apply. Source/example defaults below remain enabled. Restore the local flag to `true` after review and complete real delivery verification before deployment. See [LOCAL_FUNCTIONAL_REVIEW_MODE.md](LOCAL_FUNCTIONAL_REVIEW_MODE.md).

## Account email and verified access

As of October 20, source configuration and `.env.example` use the following defaults:

```dotenv
AUTH_EMAIL_ENABLED=true
AUTH_EMAIL_VERIFICATION_METHOD=code
AUTH_REQUIRE_VERIFIED_EMAIL=true
```

Configure a supported mail transport and valid sender, then verify delivery to an address you control. The example `MAIL_MAILER=log` and placeholder sender are unavailable for account email. Without working delivery, new unverified accounts remain at verification; a mail outage never disables the access requirement. Existing users are not automatically marked verified.

The November 1 working configuration required email codes and selected the log mailer, with SMTP credentials empty. The explicit December 1 local override above temporarily removes the access requirement without changing delivery settings. No working project SMTP sender is configured. Email-delivery work is stopped until the existing SMTP service is supplied and configured locally; no Gmail sender address or credential is invented. Keep verification required and use the normal resend flow after delivery is restored. Do not auto-verify accounts or treat local capture delivery as actual inbox receipt. See [the registration delivery checkpoint](REGISTRATION_VERIFICATION_PLAN.md).

The default `code` method requires the existing migration000110 and sends an eight-digit code valid for ten minutes. Explicit `AUTH_EMAIL_VERIFICATION_METHOD=link` retains signed-link delivery; existing signed links remain compatible in either mode. Password-reset email uses its separate flow. Neither method grants a role or changes administrative account status; verified email is an additional workflow-access condition.

Email verification and recovery have passed local SMTP and connected browser checks across all five roles, including a controlled delivery failure. External provider authentication, TLS, real inbox receipt and native MySQL email-code acceptance require separate validation. See [account recovery](AUTH_RECOVERY_HANDOFF.md) for configuration and behavior.

## Optional TrOCR

Follow [the local TrOCR setup guide](../tools/trocr/README.md) to create the isolated Python environment, download the pinned model and enable `OCR_TROCR_ENABLED`. Model weights and Python dependencies are excluded from Git. Standard/Tesseract remains usable without that installation and stays the default. TrOCR runs on the application server, with temporary private images and required human review; it does not update verified enrollment or schedules.

## Demonstration accounts

The seeded accounts use `password123` and fictional records.

| Role | Email |
| --- | --- |
| Student | student@consulta.ai |
| Faculty | faculty@consulta.ai |
| Dean | dean@consulta.ai |
| Guidance / SAO | guidance@consulta.ai |
| Administrator | admin@consulta.ai |

These credentials are for local demonstrations. Working passwords, application keys, saved drafts, sessions, logs and backups must remain outside Git.

## Automated checks

Application checks use isolated in-memory records and private temporary storage. OCR and office workflows also have separate feature-level checks; the [latest patch notes](PATCH_NOTES_3.0_2026-10-21.txt) identify outstanding validation. A separate [MySQL recovery rehearsal](MYSQL_RECOVERY_HANDOFF.md) restored the then 31-table schema, private files and generated encryption keys, then verified role access across restart. These checks do not establish production capacity, offsite recovery or general recognition accuracy.

Run `php artisan test` with the testing configuration. Tests use SQLite in memory or an explicitly guarded disposable fixture. Use separate test storage and never point a test reset or seed operation at working records.

Feature-specific evidence and remaining requirements are recorded in [READINESS_PLAN.md](READINESS_PLAN.md).
