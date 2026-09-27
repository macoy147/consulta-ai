# MySQL transcription acceptance

These CLI checks exercise transcription authorization, cleanup and serialization against an explicitly disposable MySQL 8.0.46 fixture on port3318. They use separate PHP processes and database connections. They never enable transcription in the working application.

## Prerequisites and execution

Use the restricted fixture produced by `tools/mysql-compat`, with migrations through scheduling policy000100 applied. It must contain31 tables and13 application guards. The only allowed records are the exact ordered batch1 migration ledger, three pristine automatic intake routes, and the default revision1 scheduling policy. Every other table must be empty. Obtain exclusive use of that fixture before running. The helper checks the fixture manifest, loopback address, restricted database/user grants, actual schema and engine before application work.

From the application directory:

```powershell
php tools/transcription/check-concurrency.php <absolute-private-fixture-manifest>
```

The fixture contains fictional seeded records while the test runs. Successful cleanup recreates this explicitly disposable schema and restores every captured baseline row value and trigger definition. Results and private process markers remain in the fixture's `transcription` directory. The helper refuses unexpected migration source changes during its run and revalidates the captured baseline before cleanup can reset the disposable schema. Unexpected existing records cause refusal before seeding or resetting. Do not point it at a working database or share its lease with another test process.

## Assertions

- Four separate writers commit during paused inference: Faculty deactivation, Student deactivation, case closure, and a follow-up appointment that advances the case head. Each resumed preview must return409 with no transcript text.
- The existing account form refuses a Faculty role change; the attendance writer refuses rewriting an already completed appointment. Both attempts return422, change no database rows, and leave the otherwise valid preview available. They are refusals, not supported mutation races.
- A different process holds the actual reader file lock. The preview returns429 before launching the model or copying an upload. Releasing the lock allows a subsequent preview to succeed.
- Inference holds no database transaction. Preview and writer use distinct native connections. Preview processing changes no database table, and each attempt removes its temporary audio. The stable lock file is retained.
- Cleanup restores all original baseline values,31 tables,13 guards, zero accounts and the revision1 default policy.

The process response is intentionally mocked. These checks establish application boundaries; they do not measure speech recognition quality. Actual worker evaluation and supported audio limits are documented in the adjacent README.

## Recorded result

September24,2026: all four mutation races, both refusal checks and the independent reader-lock/recovery checks passed on MySQL8.0.46. Final production-route regression passed52 tests with426 assertions. Every baseline row value and all13 guards were restored after both the concurrency run and regression selection. An earlier regression run failed two newly added test-helper expectations; corrected production-route tests passed the final replay without an application change.

The integrated public helper passed the same concurrency checks after its strict baseline guard was added. Four additional transaction-only probes introduced an extra password-reset record or changed an intake route, policy value or migration batch. Every altered baseline was refused using 34 SELECT-only queries, without seeding or resetting; explicit rollback preserved every original row and guard. The final public replay restored 31 tables, 13 guards, zero accounts and default policy revision 1 before releasing the fixture.

The published copies use application-relative bootstrap and helper filenames, with a strict pristine-baseline guard. They contain no fixture credentials, model weights, audio recordings, database snapshots or transcript output. The private evidence file records hashes and status outcomes rather than transcript text.
