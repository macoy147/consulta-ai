# Local development setup

This guide describes the supplied version 3.0 development configuration.

## Database configuration

**MySQL is the intended project database.** The configuration below describes the separate local demonstration environment supplied with this checkout.

The supplied `.env.example` selects **SQLite** for the isolated local development copy. Its records are stored in `database/database.sqlite`. The earlier **MySQL/MariaDB** installation was preserved separately; it was not converted or replaced by this copy.

The separate configuration keeps development and test activity away from the original database. It is a local environment choice. Named regression, preservation and concurrency checks have also passed on a separate MySQL 8.0.46 fixture; see [MYSQL_COMPATIBILITY_HANDOFF.md](MYSQL_COMPATIBILITY_HANDOFF.md). These results do not convert the working database or establish production deployment readiness.

| Setting | Version 3.0 development value |
| --- | --- |
| Application URL | `http://127.0.0.1:8002` |
| Database connection | `sqlite` |
| Database file | `database/database.sqlite` |
| Session cookie | `consulta30_session` |
| Private storage | This application's own `storage` directory |

## Requirements

- PHP 8.3 or later with SQLite, DOM/XML, XMLWriter, Zip, mbstring and OpenSSL.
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

Use these steps for a new, empty checkout:

1. Run `composer install`.
2. Copy `.env.example` to a new `.env` and run `php artisan key:generate`.
3. Create an empty `database/database.sqlite` file.
4. Run `php artisan migrate --seed` to create the demonstration schema and fictional accounts.
5. Configure account-email delivery before using required verification with real accounts, as described below. The example log transport does not send verification codes.
6. On Windows, run `start-consulta-development.bat` and open `http://127.0.0.1:8002`.

On other platforms, start the application with `php artisan serve --host=127.0.0.1 --port=8002`. The local reminder worker requires a separate scheduler.

The Windows launcher checks database/storage isolation and starts the appointment reminder worker. Both the launcher and `php artisan serve` use the application's server command, which creates a writable `storage/app/private/php-uploads` directory and applies an 8 MB upload limit, 10 MB request limit and 240-second request budget. These settings belong to the local PHP server process and do not change global PHP configuration. Restart an existing development server after updating. Other web servers require their own writable PHP upload directory and matching upload/request limits.

For an existing installation, retain the database, application encryption key and private storage, back up records, and apply pending migrations with `php artisan migrate`. Do not reset or reseed existing records. Migration `2026_10_21_000120_add_study_load_submissions` adds two nullable fields to the existing `study_loads` table; it creates no new table and does not automatically submit or verify older drafts.

Administrator approval requires the account's normalized full name and eight-digit student ID, the current academic term, exact class EDP codes, subjects, complete meeting schedules and instructor assignments to match. Maintain these references through **Academic routing data** before verifying submissions. The new submission workflow has passed isolated local checks; native MySQL acceptance of this increment remains pending.

The same reminder command also checks published action-plan tasks and office follow-up dates. Intake assignment and account recovery add two tables: `intake_routes` and `password_reset_tokens`. Existing academic/case records are preserved. Administrator → Academic routing data → Intake recipients configures new non-subject routing; Users & roles manages Student, Faculty, Dean and Guidance/SAO accounts.

## Account email and verified access

As of October 20, source configuration and `.env.example` use the following defaults:

```dotenv
AUTH_EMAIL_ENABLED=true
AUTH_EMAIL_VERIFICATION_METHOD=code
AUTH_REQUIRE_VERIFIED_EMAIL=true
```

### Capstone exhibit: signed-link profile

The approved capstone-exhibit profile uses Laravel's signed verification link and keeps verification required:

```dotenv
AUTH_EMAIL_ENABLED=true
AUTH_EMAIL_VERIFICATION_METHOD=link
AUTH_REQUIRE_VERIFIED_EMAIL=true
```

These are exhibit-specific overrides. They do not change the checked-in source or new-install defaults above. Link verification uses the existing `users.email_verified_at` field and does not depend on the numeric-code `email_verification_challenges` table or migration `2026_09_28_000110`. Keep the account's existing active/inactive state separate from email verification.

For Mailjet SMTP, configure the exhibit's private environment or secret store (not a committed `.env` file) with the public HTTPS application URL, a verified sender, and the provider's SMTP settings:

```dotenv
APP_URL=https://<approved-exhibit-host>
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=in-v3.mailjet.com
MAIL_PORT=587
MAIL_USERNAME=<Mailjet SMTP/API key>
MAIL_PASSWORD=<Mailjet SMTP secret key>
MAIL_FROM_ADDRESS=<verified-sender-address>
MAIL_FROM_NAME="CONSULTA.AI"
```

In the Mailjet account, enable SMTP sending, obtain the SMTP/API key and secret key from the account's SMTP/API settings, and verify the sender address or domain before use. Port 587 uses SMTP with STARTTLS; confirm the current endpoint, port, authentication values, sender requirements, and account permissions in the Mailjet dashboard and its [SMTP configuration documentation](https://documentation.mailjet.com/hc/en-us/articles/360043229473-How-to-configure-your-SMTP-parameters). Do not use a personal Gmail address as the sender unless Mailjet accepts and verifies it; personal Gmail recipient addresses are acceptable for the exhibit.

The application only checks that its selected mailer has an accepted transport, a nonempty SMTP host, and a valid non-placeholder sender. It does not validate SMTP credentials, STARTTLS, reachability, Mailjet acceptance, or inbox receipt. Test only with an authorized controlled inbox before judges use the exhibit. Never paste SMTP credentials into source control, logs, screenshots, or this guide.

The sample `MAIL_MAILER=log` and placeholder sender are unavailable for account email. With the exhibit's required-verification setting, a mail outage leaves new accounts unverified and protected workflows blocked; it does not silently waive the access requirement. Existing users are not automatically marked verified.

The existing local development copy explicitly preserves its prior email-disabled, verification-optional, signed-link configuration until sender setup and rollout are completed. Those local overrides do not describe the new-install defaults. For a deliberately offline fictional demonstration, explicit `AUTH_EMAIL_ENABLED=false` and `AUTH_REQUIRE_VERIFIED_EMAIL=false` overrides allow access without asserting that the accounts were verified. Keep that demonstration profile separate from a deployment requiring verified accounts, and do not send messages to the seeded fictional addresses.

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
