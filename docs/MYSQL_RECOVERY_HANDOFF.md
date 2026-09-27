# MySQL logical recovery verification

September 28, 2026. A separate fictional database was exported and restored with MySQL Community Server 8.0.46 on the isolated test instance. The unmodified native dump restored **173 rows, 31 tables and 13 application guards** into an empty database. This verifies logical recovery through migration000100; the later optional email-code table is outside this frozen rehearsal. The working SQLite application was not converted or copied.

## Verified behavior

| Area | Evidence |
| --- | --- |
| Database restoration | All original row values, ciphertext, generated values, revisions and appointment UTC/head relationships matched before application use. Structured column, index, foreign-key, check, generated-expression and auto-increment metadata matched. |
| Protected history | 23 actual native mutations were refused, preserving rows and trigger definitions. The office-context duplicate was refused by its trigger; the unique index was checked separately through metadata. |
| Encryption and private files | Nine fields decrypted exactly with the generated current/previous keys. Both owners' private OCR draft files matched byte for byte. These draft files are not encrypted at rest. |
| Missing or damaged material | Missing file, missing previous key, incorrect current key and corrupted backup controls failed as expected. Wrong target/port/path, overwrite and second-import attempts were refused. |
| Browser and restart | 11 checks before and 10 after an actual application restart passed. All five saved role sessions survived; owner/office/clarification audiences and draft isolation held. No JavaScript errors or external requests occurred. |
| Reminders | Fresh processes created five notices before restart and zero duplicates after restart, preserving notice IDs. No external mail was sent. |
| Preservation | The fictional source, private files, application/configuration hashes and original compatibility database remained unchanged. Expected restored-database changes were limited to login/audit/notification records. |

The native dump was 111,504 bytes; export took 0.446 seconds and import 2.710 seconds for this small fictional fixture. These timings do not establish production-volume recovery performance. The target was not migrated or seeded before import, and the SQL was not rewritten. One successful import was performed.

Raw DDL strings were not identical: restoration added redundant explicit character-set clauses, and two trigger definitions changed line endings. A bounded comparison verified these differences outside SQL literals/comments against complete structured schema metadata. This establishes equivalent DDL for the fixture, not physical database-file equality.

## Isolation and evidence

Two new random databases and one account scoped only to them kept the original trigger definer without global privileges. The source was quiescent and its write grants were revoked before export. The original compatibility database, working application, historical copies and server-wide settings were preserved. The recovery web process was stopped after fresh executable, creation-time and listener checks; the test databases and private artifacts remain available for review.

Private evidence is under workspace-root `.tmp/mysql-recovery-20260928/`. The final manifest binds 102 artifacts and 20 helper files; all 122 hashes were independently checked. Its SHA256 is `41001640dde60dd57d28d235c561cb98c9acbb17e76a2aa38ec81d697ce41579`. Dumps, generated keys, option files, sessions and complete row manifests remain ignored and private.

Preserved harness failures cover a missing fixture acknowledgment, timestamp-column classification, DDL comparison, an equivalent native foreign-key error and a process-time comparison. The corrections changed only fixture/validation helpers; they did not reset data, relax application guards or repeat the successful restore. The private handoff records their exact scope.

## Remaining acceptance

Offsite custody and retention, concurrent live snapshot consistency, large-volume recovery, server/replication recovery, deployment supervision, working database cutover and human/adviser acceptance remain unverified. These fixed-fixture helpers are not a production backup service. See [the earlier SQLite recovery rehearsal](RECOVERY_REHEARSAL_HANDOFF.md) and [MySQL compatibility evidence](MYSQL_COMPATIBILITY_HANDOFF.md).
