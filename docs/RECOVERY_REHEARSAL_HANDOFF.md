# Recovery rehearsal handoff

Updated: September 21, 2026.

## Verified result

A completely separate, fictional SQLite application was backed up and restored together with its private OCR files and its current/previous encryption keys. The restored application passed access checks before and after a real PHP server restart. No working database, production/private user file, working key or other fixture server was copied, modified, reset or stopped.

The rehearsal used fresh seeded records under the workspace's ignored `.tmp/recovery-20260921/`. Source and restored copies had separate database/storage directories. The restored HTTP application used **port 8374** and **consulta_recovery_fixture**; the existing application on 8002 and intake fixture on 8372 were untouched.

## Contents and recovery checks

Fixture creation used the current application migrations/seeder and existing authorized office/action-plan services and OCR draft controllers. The test case contains:

- A published plan and task encrypted with the fixture current key.
- A private Dean decision encrypted with a different fixture previous key.
- A published Guidance follow-up and referral summary encrypted with the current key.
- A confirmed appointment with UTC timestamps.
- One student study-load draft and one faculty teaching-load draft in their private owner directories. These drafts are private JSON files; the application does not claim that their contents are encrypted at rest.

The source had no running HTTP server or scheduler during the snapshot and private-file copy. SQLite `VACUUM INTO` produced a consistent database backup. Restore created a new database file and new private-storage tree; current and previous keys were copied only between newly generated fictional fixture secret files.

Before starting the restored application, the checks passed:

- All **27 table counts and logical content hashes** match.
- Schema, indexes and triggers match.
- Backup and restored database bytes match.
- Appointment start/end/confirmation UTC values match.
- Both private OCR file hashes match.
- Current-key plan/task/office/referral and previous-key Dean private text decrypt exactly to their synthetic markers.
- SQLite integrity and foreign-key checks pass.
- Current/previous key files match, recorded only as booleans in evidence. Actual keys never enter source, screenshots or result output.

## Failure controls and retest

Two deliberately incomplete restores were tested:

1. Omitting one private OCR file made the restore verifier fail with the expected file-manifest mismatch. Copying the omitted file restored a passing comparison.
2. Omitting the previous key rejected the Dean record with a decryption error while the current-key plan remained readable. Restoring the previous key made all encrypted-record checks pass.

The first browser attempt also exposed a harness error: it expected `/guidance/dashboard`, while the existing route is `/guidance-sao/dashboard`. Only the harness URL was corrected. The repeated browser run passed; no application route was changed.

## Actual browser and restart

**10 checks passed before restart** and **9 checks passed after restart**, with zero JavaScript errors and zero external requests.

All five roles signed in and opened their profile after restoration. Before restarting the server, the harness retained each fictional browser session in ignored fixture files. After stopping only the verified port-8374 PHP process and starting a new process with the restored environment, all five sessions still opened protected pages.

Checks verified correct recovery of both owners' OCR drafts; same-role users could not select another person's draft; other roles were denied the OCR workspace; guessed public storage URLs were denied. The restored current/previous-key office records and plans were visible only to the expected audiences.

A separate invocation of the actual `consulta:send-reminders` command created exactly **5** in-app reminders: two appointment notices, two action-task notices and one Guidance follow-up notice. A fresh command invocation after the HTTP restart created **0** additional reminders, with the same five notification IDs retained.

This exercises the real command in fresh processes and HTTP restart. It does not claim Windows service autostart, continuous scheduler-worker restart supervision, external mail delivery or an offsite disaster-recovery drill.

## Evidence and repeatability

Complete browser/restart evidence:

`.tmp/recovery-20260921/run-182455-9c5d4778/`

- `backup/manifest.json`, `verification.json`, `backup-controls.json`
- `missing-private-file-control.json`, `missing-previous-key-control.json`
- `harness-correction.json`
- `browser/before-restart.json`, `browser/after-restart.json`
- `restart.json`, `reminders-first.json`, `reminders-after-restart.json`

The complete source/snapshot/incomplete-restore/correct-restore sequence was also rerun successfully through the reusable `tools/recovery/prepare-fixture.ps1` helper in:

`.tmp/recovery-20260921/run-183237-ebe52750/`

That second run verifies repeatable fixture setup and restore controls. The browser/restart evidence belongs to the first run. Port 8374 is still serving the first run; `restored/server.pid` contains its process ID. Port 8372 remains unchanged.

Tools:

- `prepare-fixture.ps1` creates a unique fictional fixture and executes preparation, backup, incomplete-restore controls and complete verification. It does not start a server or alter an existing fixture.
- `rehearse.php` checks explicit disposable/source-or-restored guards before application bootstrap and implements each verification/reminder step.
- `check-browser.mjs before-restart|after-restart` runs against 8374 only, requiring the restored fixture environment. An independently started PHP server must use that exact fixture environment.
- Each run contains `fixture-env.ps1`; load it with `-Stage restored` only in the terminal used for that disposable server/check. Do not reuse it for the working application.

No product code, schema, working data or project model changed in this rehearsal. No SMTP email was sent. Remaining recovery work includes MySQL-specific backup tooling, secure offsite backup custody, retention/rotation, real deployment restart procedures and a human recovery rehearsal. The locally stored fictional secret files demonstrate key completeness; they are not a production secret-storage design.

## Repeated-appointment schema follow-up

After migration000030, the preparation/backup/restore helper passed again in `.tmp/recovery-20260921/run-190834-839da6e9/`:27tables, all row/schema/byte hashes, UTC appointment instants, two private OCR files, current/previous-key decryption, integrity and foreign keys. Missing-file/key controls also passed. The fixture now explicitly creates meeting1 and its current head. This run repeated restoration checks; the actual before/after-server-restart evidence remains the earlier run documented above.
