# Version 2.0 milestone and 3.0 development

User decision: September 19, 2026. The approximately 60% planning checkpoint becomes 2.0; subsequent development is 3.0. The readiness target stays September 20 before checking begins September 21. Version numbers and estimates do not establish acceptance.

## GitHub

Repository: https://github.com/TagoJustin/Capstone-Project-CONSULTA.AI

- Frozen milestone branch: `version-2.0`.
- Annotated fixed tag: `v2.0.1`.
- Milestone commit: `36e275ccbef297bd62ae962cf31bfa1b0160fe5a`.
- Active development branch: `version-3.0`, based on that milestone.
- Existing `version-1.0`, `proposed-presentation-demo` and repository default branch remain unchanged.

The original `v2.0.0` tag is retained as history. Its package missed bundled browser assets; the corrected `v2.0.1` tag adds the unchanged assets without rewriting an existing tag. All 86 public files now match the preserved tested milestone byte-for-byte and are tracked in Git. Five-role sign-in/navigation and real sample OCR passed with no browser errors or failed responses.

The destination was verified through the authenticated GitHub API as private and owned by the signed-in account with push/admin rights. This resolved the initial automated upload rejection before the successful branch/tag push. No credential values were displayed or committed.

## Local copies

| Purpose | Workspace folder | URL | Data |
| --- | --- | --- | --- |
| Active 3.0 development | `version 3.0/Consulta.AI` | http://127.0.0.1:8002 | Own SQLite, private storage, consulta30_session |
| Preserved 2.0 milestone | `90 Percent Development/Consulta.AI` | http://127.0.0.1:8001 | Existing SQLite and records preserved |
| Historical earlier folder named 2.0 | `version 2.0/Consulta.AI` | http://127.0.0.1:8000 | Original MySQL connection and files preserved |

The 3.0 working database is a consistent SQLite VACUUM INTO snapshot, created only if its destination did not exist. All 18 core table counts and appointment instants matched the source; SQLite integrity passed. All seven applied migrations came across without reseeding or resetting either working database. Private draft storage is copied independently when present; sessions, caches and backup archives are not copied. A fresh primary app key is used; prior keys required for copied encrypted data stay only in ignored local APP_PREVIOUS_KEYS. Keep these local keys safe when backing up encrypted records.

The local startup/isolation guards now use port8002 and consulta30_session, and the reminder health check points to8002. The launcher does not reset or reseed a database.

Runtime verification passed for separate database, storage, compiled views, cookie and primary encryption key, plus an in-memory prior-key decryption check. No encrypted action-plan records were present in the copied working database at this checkpoint. All five roles signed in and opened their permitted pages on8002 with consulta30_session; the student sample OCR read Alex Sample, the fictional student ID and all three subject rows. No case records or saved OCR drafts were changed by these checks. Both8001 and8002 health endpoints returned200, and the3.0 appointment reminder worker recorded a successful tick.

## Release scope and evidence

Prepared source release rerun: **261 tests / 2,395 assertions passed**, SQLite in memory and separate test storage. Source preparation changes were limited to fictional seed identities, installation/version notes and excluding machine-specific recovery/runtime files. The tested milestone's application behavior is preserved. Earlier feature/browser evidence remains in the feature handoffs.

Local transition evidence is stored outside the repo in workspace-root `.tmp/version-transition-20260919/`: source-copy.json, release-tests.json, database-copy.json, runtime-copy.json and later runtime/Git verification results. No private database, .env, application key, saved OCR draft, session, log, backup, installed PHP dependency tree or node_modules is included in Git. Bundled public Tesseract assets and fictional walkthrough images are included.

R19 office decisions/interventions are next. TrOCR, other manuscript AI models, task reminders, repeated meetings, recovery/verification and final acceptance remain unfinished. Working-page presentation stays concise; explanations and the visual walkthrough belong to the landing page.
