# Local development setup

This guide describes the supplied version 3.0 development configuration.

## Database configuration

**MySQL is the intended project database.** The configuration below describes the separate local demonstration environment supplied with this checkout.

The supplied `.env.example` selects **SQLite** for the isolated local development copy. Its records are stored in `database/database.sqlite`. The earlier **MySQL/MariaDB** installation was preserved separately; it was not converted or replaced by this copy.

The separate configuration keeps development and test activity away from the original database. It is a local environment choice. The current milestone's database checks and record-protection triggers were verified on SQLite; MySQL compatibility for these additions requires separate validation before changing the connection.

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

## New installation

Use these steps for a new, empty checkout:

1. Run `composer install`.
2. Copy `.env.example` to a new `.env` and run `php artisan key:generate`.
3. Create an empty `database/database.sqlite` file.
4. Run `php artisan migrate --seed` to create the demonstration schema and fictional accounts.
5. On Windows, run `start-consulta-development.bat` and open `http://127.0.0.1:8002`.

On other platforms, start the application with `php artisan serve --host=127.0.0.1 --port=8002`. The local reminder worker requires a separate scheduler.

The Windows launcher checks database/storage isolation and starts the appointment reminder worker. Its local PHP server uses app-specific 8 MB upload / 10 MB request limits and a 240-second request budget for optional TrOCR. It does not change global PHP settings or reset/reseed records. For an existing installation, retain the database and encryption key, back up records, and apply only the required migrations.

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

The office workflow build passed 324 automated tests with 2,855 assertions on isolated SQLite data. Browser checks covered the 49-screen walkthrough, desktop/mobile layouts, sample OCR and the Dean/Guidance workflow. These results do not establish MySQL compatibility for the new database guards.

Run `php artisan test` with the testing configuration. Tests use SQLite in memory or an explicitly guarded disposable fixture. Use separate test storage and never point a test reset or seed operation at working records.

Feature-specific evidence and remaining requirements are recorded in [READINESS_PLAN.md](READINESS_PLAN.md).
