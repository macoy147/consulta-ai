# Version 2.0 milestone and 3.0 development

## December 1, 2026: private main repository established

The current version-3.0 source is published in `tanocarlfrance-debug/Capstone-Project-CONSULTA.AI`, a new private repository whose verified default branch is `main`. This working checkout tracks `origin/main`. Original version/feature branch histories and v2 milestone tags retain their object IDs; the original repository and earlier `Consulta-AI` repository are not overwritten. Git/API checks confirmed all imported references and the unchanged original repositories. Publication review passed 162 tests / 1,447 assertions and six mocked runtime checks; a fresh checkout preserved all 200 frozen-file hashes. The example application key was cleared while the working key stayed unchanged. New feature work should start from the current `main`, rather than an older preserved branch.

Working credentials, keys, MySQL records, private storage, installed models and temporary email-review configuration remain local and excluded. Source defaults retain email verification; the authorized local exception remains documented. Frozen priority/Final90 content uses byte-preserving Git attributes. No model run, working database action or production-readiness claim is part of publication. See [MAIN_REPOSITORY_HANDOFF.md](MAIN_REPOSITORY_HANDOFF.md).

## December 1, 2026: user-authorized temporary local email-verification pause

The main version-3.0 checkout now uses `AUTH_REQUIRE_VERIFIED_EMAIL=false` in its ignored local `.env`, explicitly authorized by the user for overall functional review. This temporary instruction supersedes the earlier mandatory-email access rule during that review. Source defaults and `.env.example` remain `true`; registration, role permissions, active-account checks and mandatory case HITL gates are unchanged. No accounts were marked verified, and no working database records, credentials, keys, SMTP configuration or services were changed.

Configuration-only loading confirmed the effective local flag is false and no configuration cache exists. Focused isolated checks passed **33 tests / 496 assertions**, with zero errors, failures or skips. The working database was not connected to. Restore `AUTH_REQUIRE_VERIFIED_EMAIL=true` after review; unverified accounts will then require real verification. Refresh and open `/dashboard` if an existing session remains on the verification notice. See [LOCAL_FUNCTIONAL_REVIEW_MODE.md](LOCAL_FUNCTIONAL_REVIEW_MODE.md).

## December 1, 2026: clear Student and Staff sign-in entries

Public navigation and landing actions now expose Student sign in and Staff sign in. The staff form names Faculty, Dean, Guidance / SAO and Admin; student registration stays on the Student path. Both forms retain the existing shared login POST, stored-role dashboard routing and required email verification. The original `/login` remains available. Narrow-screen styles retain both buttons, and entry links include current-page and visible keyboard-focus styling.

New isolated HTTP/Blade/login coverage passed **21 tests / 236 assertions**. Full serial regression passed **1,559 tests / 12,918 assertions**, with zero errors, failures or skips. Browser access remains unavailable, so visual desktop/mobile and real keyboard acceptance are unverified. No working MySQL connection, migration, record/key/environment change, SMTP operation, Qwen/rubric change or D-clone checkout/merge occurred. Existing Admin provisioning and email delivery gaps remain. Details: [AUTH_LOGIN_UI_HANDOFF.md](AUTH_LOGIN_UI_HANDOFF.md).

## December 1, 2026: native Phase 3B acceptance; browser blocked

A separately initialized MySQL 26.7.0 instance on loopback port 18306 passed populated 000120/000130 upgrade preservation (31 application tables, 13 prior triggers), history DML guards, competing-review serialization, authority rechecks and audit rollback. The final native runner completed 11 scenarios, including two rollback limitations: direct 000120 down removes AI fields, and failed 000130 DDL can partially commit. The guarded owned instance was shut down; working MySQL was never connected to or changed.

A fresh isolated SQLite HTTP/permission regression passed **65 tests / 606 assertions**, with zero errors/failures/skips. Real browser access still reported an unavailable host; keyboard/focus, wrapping, console and rendered review workflows remain unverified. No simulated test is counted as browser acceptance. Application/model/prompt/rubric/migration sources and frozen research artifacts are unchanged. Acceptance status: **PARTIALLY VERIFIED**, with no production-readiness or full-manuscript claim. See [Phase 3B acceptance addendum](PRIORITY_PHASE3B_ACCEPTANCE_ADDENDUM.md).

## December 1, 2026: Qwen dashboard integration; browser acceptance pending

Assigned Faculty request details now expose the frozen Qwen academic-priority suggestion, original evidence and grounding warnings, stored provenance, separate Possible Urgent and explicit human review. Case details link to the same protected panel. Manual assessment of unsuitable output requires a reason and retains original evidence. Category/recipient review and Phase 3A formal-action/safety gates remain separate. Legacy category preview preserves separately validated priority; queue filtering/ranking now uses the same validated/intake-suggestion projection as its cells.

Isolated checks passed: **22 JavaScript interaction tests**, **11 real HTTP checks with stubbed Qwen**, and **8 dashboard tests / 142 assertions**. Final serial PHP regression passed **1,538 tests / 12,682 assertions**, with zero errors, failures or skips. An older routing fixture was corrected to refresh its HITL token after simulated status changes; stale-review enforcement is unchanged. Actual browser acceptance is blocked by unavailable browser access and a timed-out Chrome fallback; DOM simulation/HTTP checks do not establish visual browser acceptance. Native MySQL, live-model-to-browser operation and working deployment are unverified. No new migration is introduced or applied; working flags, database, keys and frozen research artifacts remain preserved. Phase 3B status is **PARTIALLY COMPLETE**. Details and exact files: [PRIORITY_PHASE3B_HANDOFF.md](PRIORITY_PHASE3B_HANDOFF.md).

## December 1, 2026: mandatory HITL enforcement verified in isolated tests

Phase 3A separates provisional intake delivery from human-validated category, priority and routing. New intake leaves official category/priority empty; the shared gate blocks ordinary progression, closure, referrals and intervention publication until required reviews are complete. Explicit safety handoffs require current case authority, a reason, an institutional procedure reference, a bound revision and immutable evidence. They never approve AI tags or unlock ordinary closure. Existing records and human decisions are not backfilled or inferred.

Full isolated regression passed **1,530 tests / 12,536 assertions**, with zero errors, failures or skips. A final display-only correction was then verified by **52 tests / 547 assertions**, also with zero errors/failures/skips. Six mocked Python runtime checks passed; no real-model inference, training or Final90 rerun occurred. Frozen classifier/prompt/resolver and existing environment remain unchanged. Tests used forced SQLite in memory and private fixture storage; these overlapping runs are not summed.

The new forward-only `000130` migration makes priorities nullable and creates encrypted append-only HITL records; its populated SQLite preservation probe passed. Working MySQL was not connected to or migrated. Review pending prerequisites, including `000120`, and deploy source/migrations together after a verified backup. Native MySQL DDL/concurrency, browser rollout and institutional safety-policy acceptance remain unverified. Qwen dashboard integration and broader manuscript completion remain separate. See [HITL_PHASE3A_HANDOFF.md](HITL_PHASE3A_HANDOFF.md).

## November 13, 2026: frozen priority backend integration

The optional frozen Qwen3 4B evidence extractor and hybrid v0.2 resolver now have protected faculty analysis/retrieval/review endpoints and encrypted pending/final decision metadata in the existing assessment structure. Model suggestions never finalize priority or create referrals. Actual four-case smoke and separate actual Laravel-to-model/storage/review acceptance passed. Final isolated regression:151 tests/1,391 assertions; Python:6 tests; real backend:1 test/21 assertions. Final90 was not rerun or tuned; its frozen82/90 result remains cohort-specific historical evidence. All225 v0.2 and223 Final90 evidence hashes matched.

Working MySQL, environment, keys and records are preserved. The new additive migration was tested only in memory and is not applied to the working database; the module defaults off. UI controls/browser acceptance, backed-up MySQL rollout, runtime configuration and operational capacity checks remain pending. The owned test AI runtime is stopped. Full files, commands, tests and limitations: [PRIORITY_AI_HANDOFF.md](PRIORITY_AI_HANDOFF.md) and [EXECUTION_REPORT.md](../tools/priority-ai/EXECUTION_REPORT.md). Earlier entries retain their original scope.

## November 1, 2026: MySQL startup compatibility correction

The existing working MySQL database is retained. The local startup guard accepts its configured application schema and passed a read-only connection check, while preserving own-storage/consulta30_session requirements and rejecting remote/system schemas. The legacy SQLite upgrade helper explicitly refuses MySQL before connection. No database creation, reset, reseed, migration, record update, key change or working server/reminder startup was performed.

The final isolated selection passed **106 tests / 1,521 assertions**, including nine startup refusal/configuration cases and 97 existing authentication/recovery/email-code cases; zero errors/failures/skips. PHP syntax checks passed. Application code and `.env` remain unchanged. Real inbox delivery is still blocked by an unconfigured project SMTP sender (`log` mailer, empty SMTP credentials); email work is stopped without inventing a sender or disabling verification. [REGISTRATION_VERIFICATION_PLAN.md](REGISTRATION_VERIFICATION_PLAN.md) and [LOCAL_SETUP.md](LOCAL_SETUP.md) record the current environment and scope. No publication or MySQL functional-parity claim is made.

## November 1, 2026: registration delivery planning checkpoint

The current source defaults use required eight-digit email verification (`code`, email enabled, verification required). The focused isolated check passed **97 tests / 1,485 assertions**, with all 356 baseline source/configuration files preserved. Actual Gmail delivery remains pending because the inspected local mailer is `log`; port8002 was unreachable, and the local MySQL setting conflicts with the launcher's isolated SQLite requirement. No working database or configuration was changed.

[REGISTRATION_VERIFICATION_PLAN.md](REGISTRATION_VERIFICATION_PLAN.md) documents real-inbox delivery, contact numbers on Profile/Admin forms and proposed SMS OTP. Public registration currently has no phone field or SMS verification flow. Sender/provider selection and phone access policy remain undecided. Documentation only; no code, provider setup, migration, external message or publication was performed. Earlier release and deployment evidence retains its historical scope.

## September 28 checkpoint: email-code local deployment verified

Optional numeric verification is committed locally at `63d6185`. Signed links and the existing email switches remain the defaults. Full isolated regression passed1,137 tests/8,804 assertions, followed by16 HTTP checks/270 assertions including global no-flash behavior. Actual browser/local SMTP acceptance passed10 connected groups,21 messages,one controlled550 failure and7 protocol guards. All66 landing images passed; the private fixture processes are stopped. Working000110 passed verified backup/preservation and five-role checks:32 tables,15 unchanged guards, an empty challenge table, exactly five expected login audits and no other record/private-file/configuration changes. The web and reminders resumed with health200. Native MySQL code acceptance is separately pending explicit approval. See [EMAIL_CODE_HANDOFF.md](EMAIL_CODE_HANDOFF.md).

The preceding `fd18e19` records verified MySQL logical recovery through000100. Publication of newer local source remains pending under the recorded approval restriction. The final hybrid search profile took20.16–22.05seconds across three complete-corpus samples and failed the15-second gate. It has no quality acceptance, heldout evaluation or active integration. A document-cache proposal remains read-only because it does not remove initial/full-invalidation work. Student open-time preference selection is the next private implementation, grounded in manuscript paragraph3933; it is not yet integrated. Overall90% readiness remains unverified.

## September 28 checkpoint: actual local email handoff verified

The unchanged account implementation passed eight connected browser groups using actual loopback SMTP, seven accepted messages and two controlled delivery failures. Delivered-link resets/verification, expiry, single use, session revocation, resend cooldown, MIME and configured-origin checks passed. All 38 bound source/helper/evidence hashes were independently verified. Both fixture processes are stopped; the working app, database and account-email flags are unchanged. See [SMTP_ACCEPTANCE_HANDOFF.md](SMTP_ACCEPTANCE_HANDOFF.md). External provider delivery, inbox receipt and manuscript numeric-code/activation reconciliation remain open.

Follow-up source is committed locally at `3febc2e132b8fb525a9a2e7f3293e1fa7e74b982`; recorded transcription is in its parent `d3b89843d0b4b0f053ccbca5c4ae926651b7d907`. Source publication remains pending. Actual MySQL recovery has since passed with173 rows/31 tables/13 guards,23 native refusals and five-role sessions across restart; see [MYSQL_RECOVERY_HANDOFF.md](MYSQL_RECOVERY_HANDOFF.md). All122 bound artifact/helper hashes were independently checked. The separate hybrid experiment is interrupted for a process-monitor correction; seven completed samples exceed its latency gate and no quality run has occurred. Numeric email verification is private implementation in progress. Failed summary/retrieval candidates stay unavailable. No working database conversion or broader readiness claim is made.

## September 28 checkpoint: follow-up date selection verified

Faculty follow-up choices now show the earliest conflict-free times and support a selected Philippine calendar date. Exact day/window filtering fixes valid later-day proposals being excluded by250 earlier choices. Current ownership, case/head state, policy and conflicts are rechecked; Student confirmation remains required. Availability deletion and follow-up proposals share participant-first locking. No schema, environment or working-record conversion occurred. See [FOLLOW_UP_DATES_HANDOFF.md](FOLLOW_UP_DATES_HANDOFF.md).

Full active isolated regression passed **1,083 tests /7,871 assertions**. Actual MySQL8 passed108 focused tests/515 assertions, eight independent-process scenarios and two real audit-failure rollback probes, restoring its exact31-table/13-guard baseline. Nine actual browser groups preserved five previous completed meetings and passed date selection, changed policy, competing booking, confirmation, rescheduling and mobile checks. Working8002 five-role navigation passed with no case/note/draft saves or unexpected non-login/private-file changes. The refreshed fictional follow-up screenshot and all65 landing images passed visual/navigation/mobile/keyboard/no-script checks. All functional source remains in version3.0; source publication is tracked separately from local acceptance.

The first MiniLM retrieval candidate failed its frozen development gate:7/8 intent contrasts below90%, one unrelated household result, and35.826-second maximum-size search exceeding30seconds. Threshold remains null;48 heldout queries are unused and retrieval stays unintegrated. [RETRIEVAL_HANDOFF.md](RETRIEVAL_HANDOFF.md) records the actual limits. Whole-note summary candidates also remain disabled. A separate private local-SMTP capture rehearsal is beginning because earlier recovery/verification checks simulated delivery; it cannot establish external inbox/provider deployment. Overall90% readiness remains unverified.

## September 28 checkpoint: recorded transcription verified

Bounded recorded English WAV transcription is integrated and enabled in the isolated working copy after scheduling commit `f6126825a08cb09c9b6046217434f28ff6a9a09e`. The current Faculty academic owner must also be the selected completed meeting's provider. Permission attestation, editable preview, explicit review/append and a separate documentation save preserve the manual workflow. No table or migration is added. Full isolated regression passed **1,024 tests / 7,657 assertions**, focused production checks 62/509, Python 28 checks and actual MySQL 8 checks 52/426. Four native mutation races, two prohibited-rewrite checks, reader-lock recovery and four pristine-baseline refusal probes passed. Seven actual browser groups and all 65 fictional landing images passed. These are September 24 executions, reconciled from their saved evidence on September 28; see [TRANSCRIPTION_HANDOFF.md](TRANSCRIPTION_HANDOFF.md).

Working model installation preserved every existing record and private file. The configured reader matched the original synthetic English recording, cleaned its audio and passed five-role navigation across ten pages plus three details with no note/draft saves or unexpected record changes. Normal login timestamps/audits are accounted for separately. The working copy has zero eligible completed meetings, so successful HTTP review/append/save was tested only in the isolated fixture; no working attendance was invented. Schema remains 29 application tables plus password-reset infrastructure and migration bookkeeping, 31 total. SQLite, separate keys/storage and `consulta30_session` remain unchanged; actual MySQL compatibility testing does not perform a conversion.

The latest whole-note summary candidate passed structure but preserved meaning on only 2/4 development examples; actor/negation errors failed its predeclared gate. Six heldout examples remain unused, and summaries remain disabled. Permission-filtered related-concern search has a private design and pinned local model files; actual quality, boundary and performance evaluation are next. Reliable summaries/recommendations, live/multi-speaker transcription, semantic trends, representative forms/languages, real delivery/deployment and human acceptance remain open. Overall 90% readiness is unverified. Earlier entries retain their historical status dates.

## September 24 verified scheduling settings

Admin scheduling settings are implemented, tested and deployed locally. The controls govern suggestion/preview horizons, new availability duration, reminder timing and allowed weekdays. Existing availability and bookings retain their saved values; conflict checks remain mandatory. Final full isolated regression passed **999 tests / 7,364 assertions**. Focused checks passed136/644; actual MySQL8 passed53/179 plus a separate audit-fault probe,11 native guard checks/129 assertions and five independent-connection races. Seven actual browser workflow groups and the subsequent date-specific availability display check passed. All64 landing images passed. See [SCHEDULING_POLICY_HANDOFF.md](SCHEDULING_POLICY_HANDOFF.md).

Working migration000100 followed verified backup `before-migration-20260923-231608-025319.sqlite`. All original values in29 prior non-migration tables,18 core counts, UTC appointment instants,15 guards and the private OCR inventory were preserved. One typed singleton adds one application table:29 application tables plus password-reset infrastructure and migration bookkeeping,31 total. Five-role25-page navigation plus two request details and actual sample OCR passed with zero record saves, forbidden writes, browser errors or external requests. Working8002 retains its separate SQLite, storage, key and cookie; MySQL remains the intended project database. Source publication verification follows this checkpoint.

Faculty TrOCR is published at `6cc9e36bbada5c112a2e9df2b9f5d81b3e76a18b`. Recorded transcription has private worker/backend evidence but is not yet integrated or enabled. Reliable summaries, retrieval, representative institutional evaluation, deployment and human acceptance remain open. Overall90% readiness remains unverified. Earlier entries below retain historical scope and evidence.

## September24 Faculty TrOCR profile

The optional Faculty owner/import reader now uses dedicated printed-table preprocessing; Student preprocessing stays unchanged. Focused70/1,090 and full945/7,182 PHP checks plus18 Python tests pass. Six real browser groups preserve all non-login records/drafts and clean temporary images. Tested Faculty tables contain24/24 or32/32 literal correct cells; metadata remains3/5 or4/5 after case/whitespace normalization, with name/ID errors still requiring review. Standard remains the default. See [TROCR_HANDOFF.md](TROCR_HANDOFF.md). Working8002 Faculty sample also passed with matching model text/fields/rows, no non-login record or draft changes, complete upload cleanup and no browser errors. This change adds no schema or environment changes; publication verification follows.

Faculty intake000090 is published and verified at245e0dadea576f0f413cdb9c75dce6d0f2306a1d. Scheduling000100 and recorded transcription remain private preparation. Overall90% readiness is unverified; earlier checkpoints retain their original evidence.

## September 24 Faculty-initiation checkpoint

Faculty can initiate a consultation for an eligible current class student or explicitly assigned advisee, with actual author tracking and Student-visible concern text. Requests retain human review, private clarification and Student appointment confirmation. Faculty-authored AI previews omit sentiment and its priority factor.

Final full isolated regression: **940 tests / 7,118 assertions**; focused38/231. Actual MySQL8 focused38/228 preceded the final explanation-only correction; separate populated SQLite/MySQL probes preserve30 original tables and13/11 guards, and eight native races plus real audit-failure rollback pass. Eleven actual browser groups, including real local model inference and the corrected source explanation, passed. All64 fictional landing images pass navigation/mobile/keyboard/no-script checks.

Working000090 followed verified backup `before-migration-20260923-224232-6ee254.sqlite`, preserving29 prior non-migration tables/all original values,18corecounts, UTC instants,13 prior guards and the private OCR inventory. Old origins remain null/null; two new guards are verified. No new table. Health is200; five-role23-page navigation plus two request details and actual sample OCR pass without academic/case/draft/adviser/clarification saves. Publication verification is pending. See [FACULTY_INTAKE_HANDOFF.md](FACULTY_INTAKE_HANDOFF.md).

Whole-system90% readiness remains unverified. Functional scheduling settings000100, Faculty-only TrOCR preprocessing and transcription are separate private work. Reliable summaries, retrieval, representative institutional evaluation, deployment and human acceptance remain open. Earlier checkpoints are historical.

## September 24 verified teaching-assignment checkpoint

Admin teaching-load import is implemented, verified and deployed locally. Final full isolated regression: **902 tests / 6,887 assertions**. Actual MySQL8.0.46 passed146 focused tests/1,087 assertions, with its single DDL skip replaced by a populated preservation probe; nine real races and a native audit-failure rollback passed. SQLite/MySQL probes preserved30 original tables and13/11 guards. Eleven browser groups produced13 fictional captures. Standard read5/5 fields and32/32 cells from the PNG; selected PDF page2 read4/5 and32/32, requiring one explicit Faculty-ID correction. This is bounded evidence, not general perfect recognition.

Working000080 followed verified backup `before-migration-20260923-221143-09915d.sqlite`. All29 prior non-migration tables/original values,18 core counts, UTC instants,13 guards and the private OCR inventory were preserved. Four nullable assignment-provenance fields add no table and infer no earlier verification. Five-role22-page navigation plus two request details and actual sample OCR passed without academic/case/draft/adviser/clarification saves. See [TEACHING_LOAD_IMPORT_HANDOFF.md](TEACHING_LOAD_IMPORT_HANDOFF.md).

All62 landing images passed navigation, mobile, keyboard zoom/focus and no-script checks with no errors or external requests. Source publication verification follows this checkpoint. Faculty-originated intake000090 remains private, with native tests complete but full integration/browser/working deployment pending. Faculty TrOCR quality, reliable summaries, transcription, retrieval, functional scheduling administration and institutional/human acceptance remain open. Overall90% readiness is not established. Earlier checkpoints below are historical.

## September24 verified clarification checkpoint

Request clarification is implemented, verified and deployed locally. Final full regression: **819tests/6,224assertions**. Both MariaDB10.4.32 and actual MySQL8.0.46 pass47focused tests/402assertions,11native guard tests/128assertions, eight real races and populated migration preservation. Seven browser groups/six fictional captures and all60landing images passed. Working000070 followed verified backup `before-migration-20260923-214743-5b4578.sqlite`, preserving every original value in28prior non-migration tables,18core counts, UTC instants,10prior guards and privateOCRinventory. The new history is empty; integrity/FK checks passed. Five-role21-page navigation plus two request details and actual Student/Admin OCR passed with zero record saves. [CLARIFICATION_HANDOFF.md](CLARIFICATION_HANDOFF.md) records scope, evidence and helper corrections.

Actual MySQL8 validation of the adviser baseline is also complete within its named scope, including strictSQL-mode preflights and25native races. This establishes neither working database conversion nor production/institutional acceptance. Working8002 remains isolatedSQLite. Faculty verified import000080 and Faculty-originated intake000090 remain subsequent private work. Overall90% readiness is not yet verified. Earlier milestone paragraphs are historical.

## September 24 student adviser checkpoint

Current-term student advisers and atomic current-authority request routing are implemented and verified. Admin navigation: Academic routing data → Student advisers. Individual assignments affect new general/advising requests only; exact subject and office routing, historical ownership and permissions remain intact. Faculty designation is Admin-managed. Account eligibility changes invalidate stale routing through atomic generation updates.

Final isolated regression: **772 tests / 5,821 assertions**. Native MariaDB10.4.32:144passed/862assertions, one transactional DDL case replaced by populated preservation probes. Nine actual native races, eight browser groups, seven fictional captures and all58landing images passed. Working000060 was applied after verified backup before-migration-20260923-205935-5f0e87.sqlite, preserving all27prior non-migration tables/originalvalues,18corecounts, UTC instants,10triggers and privateOCRinventory. The empty roster was not inferred. Five-role20-page working navigation and actualsampleOCR passed with zero record saves. Schema:27application tables plus passwordreset/migrations=29total. See [STUDENT_ADVISERS_HANDOFF.md](STUDENT_ADVISERS_HANDOFF.md).

Overall90% readiness remains unproven. Current working8002 keeps its isolatedSQLite/storage/key/cookie; frozen2.0/historicalMySQL8000/retired8001 remain preserved. ActualMySQL8 testing is next in a separate3318fixture; no workingconversion is authorized by test setup. Private clarification draft uses000070 with encrypted question/reply rounds and unchanged parentstatus; private Facultyverifiedimport draft uses000080nullableprovenancefields/no newtable. Neither draft is integrated or deployed. Earlier checkpoints below are historical.

## September21 reviewed OCR enrollment checkpoint

Admin study-load import now connects actual image/PDF recognition, correction, exact current academic matching, explicit institutional verification and verified enrollment. Imports preserve omitted classes and require explicit dropped-class restoration. Owner drafts remain private/unverified. Final isolated regression **684tests/5,388assertions** passed; native service/matcher81passed/281assertions plus HTTP21/312 and independent migration probes passed. Five actual native races and13actualbrowser scenarios passed; all57landing images passed. See [OCR_IMPORT_HANDOFF.md](OCR_IMPORT_HANDOFF.md).

Working migration000050 adds one positive enrollment revision column without a table. Backup before-migration-20260921-122703-5dada5.sqlite was verified first. All27prior non-migration tables retained original values;18corecounts, UTC appointment instants,10triggers and private OCR files were preserved. Integrity/FK passed. Working five-role navigation across18pages and actual Student/Admin sampleOCR passed with zero case/draft/enrollment saves. Current schema remains26application tables plus password-reset/migration infrastructure=28total. ActualMySQL8, institutional accuracy/acceptance, faculty verified import and broader AI/manuscript gaps remain open. Earlier checkpoints retain their historical evidence.

## September21 multi-day class checkpoint

Multi-day classes, all-block availability/scheduling, class/instructor revision guards and protection of existing bookings are verified. Final isolated suite **580tests/4757assertions**; nativeMariaDB56/280 plus historyguards10/105;4Admin/availability races and7appointment races;12actualbrowserchecks;56-screen landing gallery passed. Working000040 was applied after backup before-migration-20260921-114804-006763.sqlite, preserving all original records and exact schedule backfill. Current schema has26application tables plus password-reset/migration infrastructure (28total). Working17-page/five-role/sampleOCR checks passed. See CLASS_MEETINGS_HANDOFF.md. Next: explicit Admin verified OCR import; owner drafts remain private and unverified. Earlier checkpoints below keep their historical test counts.


## September 21 verified readiness checkpoint

The combined isolated suite passed **524 tests / 4,477 assertions**, and all 56 fictional landing walkthrough screens passed. Account recovery/verification, four-role account administration, explicit intake recipients, local concern review and task/aftercare reminders have actual browser evidence. Recovery and restart passed complete fictional database/private-file/key restoration and reminder deduplication. Restricted MariaDB 10.4.32 validation passed 218 tests / 1,925 assertions with migration preservation and native history guards; MySQL 8 and production load capacity remain unverified. The working runtime remains SQLite. See RECOVERY_REHEARSAL_HANDOFF.md and MYSQL_COMPATIBILITY_HANDOFF.md.

Local summary/note-organizer candidates failed semantic evaluation and remain disabled. Repeated meetings now preserve appointment history, reject stale heads and support a separately confirmed follow-up. Six native MariaDB process races and nine actual browser checks passed; the working upgrade preserved all prior records after backup before-migration-20260921-111824-241b34.sqlite. See REPEATED_APPOINTMENTS_HANDOFF.md. Multi-day academic storage and verified OCR import are next; broader manuscript completion and human acceptance remain open. Earlier milestones below retain their original evidence and do not supersede this checkpoint.

## September 21 local concern-review milestone

Optional local mDeBERTa category and XLM-RoBERTa sentiment previews now run for assigned faculty on pending academic requests. Analysis changes no official record; staff review/correction/save is explicit, stale second-tab decisions are rejected, and private office history cannot contribute to the provisional priority score. Real-model evaluation, browser privacy/error/cancellation checks and actual correction/save/reload passed. Current language errors and post-evaluation threshold changes are recorded honestly in [CONCERN_AI_HANDOFF.md](CONCERN_AI_HANDOFF.md). Source publication status is tracked in the project checkpoint.

The user authorized continuing beyond this slice toward overall readiness. Task/aftercare reminders, recovery/verification, explicit intake recipients and four-role account administration now have isolated application and actual browser evidence. Combined regression passed485tests/4200assertions. Two additive migrations were applied after backup `before-migration-20260921-101951-6ae162.sqlite`, preserving18corecounts and appointment instants. The new schema has25application tables, password-reset infrastructure and migration bookkeeping (27total excludingSQLite internals). Real email delivery remains unconfigured. The54-screen fictional landing walkthrough passed. Summary evaluation, complete recovery/restart, MariaDB compatibility and repeated meetings are still in progress or pending; do not count them complete. Latest manuscript comparison: [MANUSCRIPT_SCOPE_BASELINE.md](MANUSCRIPT_SCOPE_BASELINE.md). Frozen2.0 remains unchanged.

## September 21: PDF intake and Standard accuracy verified

PDF page selection and image-only PDF reading are implemented. The newest supplied PNG and earlier JPG each match all 8 student fields and 35 subject cells; the newest PNG also passes on working port8002 without saving real data. Final isolated suite: **364 tests / 3,284 assertions**. Twelve PDF browser checks, twelve student workflow checks and eight refinement safeguards passed. Faculty Standard review/save/reload/export is verified with two flagged subject-code corrections; faculty TrOCR accuracy remains unresolved. See [OCR_PDF_HANDOFF.md](OCR_PDF_HANDOFF.md) for evidence and limits. Earlier descriptions of PDF support as absent are historical.


User decision: September 19, 2026. The approximately 60% planning checkpoint becomes 2.0; subsequent development is 3.0. The readiness target stays September 20 before checking begins September 21. Version numbers and estimates do not establish acceptance.

## GitHub

Repository: https://github.com/TagoJustin/Capstone-Project-CONSULTA.AI

- Frozen milestone branch: `version-2.0`.
- Annotated fixed tag: `v2.0.1`.
- Milestone commit: `36e275ccbef297bd62ae962cf31bfa1b0160fe5a`.
- Active development branch: `version-3.0`, based on that milestone.

September 20 documentation-only updates: branch `version-2.0` now points to `29ce3683c34a9d65efed93755e9c67c8c145d26a`. The README describes features, roles, workflows and actual model status, with fictional screenshots and separate setup documentation. MySQL is identified as the intended project database; the supplied isolated local SQLite profile is documented accurately. Its application code remains identical to v2.0.1; the frozen tag/commit above is unchanged. The documentation worktree is at workspace-root `.tmp/version-2-readme-20260920/source`.
- Existing `version-1.0`, `proposed-presentation-demo` and repository default branch remain unchanged.

The original `v2.0.0` tag is retained as history. Its package missed bundled browser assets; the corrected `v2.0.1` tag adds the unchanged assets without rewriting an existing tag. All 86 public files now match the preserved tested milestone byte-for-byte and are tracked in Git. Five-role sign-in/navigation and real sample OCR passed with no browser errors or failed responses.

The destination was verified through the authenticated GitHub API as private and owned by the signed-in account with push/admin rights. This resolved the initial automated upload rejection before the successful branch/tag push. No credential values were displayed or committed.

## Local copies

| Purpose | Workspace folder | URL | Data |
| --- | --- | --- | --- |
| Active 3.0 development | `version 3.0/Consulta.AI` | http://127.0.0.1:8002 | Own SQLite, private storage, consulta30_session |
| Archived 2.0 local milestone | `90 Percent Development/Consulta.AI` removed by user September20 | Port8001 retired | Verified private archive retained in active3.0 storage; GitHub v2.0.1 preserved |
| Historical earlier folder named 2.0 | `version 2.0/Consulta.AI` | http://127.0.0.1:8000 | Original MySQL connection and files preserved |

The 3.0 working database is a consistent SQLite VACUUM INTO snapshot, created only if its destination did not exist. All 18 core table counts and appointment instants matched the source; SQLite integrity passed. All seven applied migrations came across without reseeding or resetting either working database. Private draft storage is copied independently when present; sessions, caches and backup archives are not copied. A fresh primary app key is used; prior keys required for copied encrypted data stay only in ignored local APP_PREVIOUS_KEYS. Keep these local keys safe when backing up encrypted records.

The local startup/isolation guards now use port8002 and consulta30_session, and the reminder health check points to8002. The launcher does not reset or reseed a database.

Runtime verification passed for separate database, storage, compiled views, cookie and primary encryption key, plus an in-memory prior-key decryption check. No encrypted action-plan records were present in the copied working database at this checkpoint. All five roles signed in and opened their permitted pages on8002 with consulta30_session; the student sample OCR read Alex Sample, the fictional student ID and all three subject rows. No case records or saved OCR drafts were changed by these checks. Both8001 and8002 health endpoints returned200, and the3.0 appointment reminder worker recorded a successful tick.

## Release scope and evidence

Prepared source release rerun: **261 tests / 2,395 assertions passed**, SQLite in memory and separate test storage. Source preparation changes were limited to fictional seed identities, installation/version notes and excluding machine-specific recovery/runtime files. The tested milestone's application behavior is preserved. Earlier feature/browser evidence remains in the feature handoffs.

Local transition evidence is stored outside the repo in workspace-root `.tmp/version-transition-20260919/`: source-copy.json, release-tests.json, database-copy.json, runtime-copy.json and later runtime/Git verification results. No private database, .env, application key, saved OCR draft, session, log, backup, installed PHP dependency tree or node_modules is included in Git. Bundled public Tesseract assets and fictional walkthrough images are included.

## September 20: R19 office workflow milestone

Version 3.0 adds private Dean decisions and Guidance intervention/follow-up records, explicit student/staff summary publication, revision checks, preserved history and lifecycle guards. The full isolated suite passed **324 tests / 2,855 assertions**. Real cross-role office browser checks, all 49 fictional screenshots, four refreshed office case captures, sample OCR, the landing gallery and working-app five-role smoke checks passed.

The guarded additive migration was applied after backup `before-migration-20260920-012108-60baae.sqlite`, preserving all 18 core counts and appointment instants. This supersedes the initial seven-migration snapshot: the working schema now has eight migrations, 24 application tables plus bookkeeping, and ten SQLite triggers. No working reset/reseed occurred. A same-machine snapshot restored to a separate scratch file passed schema/content hashes, integrity and foreign-key checks. Existing encrypted-record recovery, filesystem drafts and offsite recovery were not exercised. Details and local evidence: [OFFICE_WORKFLOW_HANDOFF.md](OFFICE_WORKFLOW_HANDOFF.md).

TrOCR, other manuscript AI models, automatic task/aftercare reminders, repeated meetings, account recovery/verification, MySQL guard validation and final acceptance remain unfinished. This feature milestone does not establish completion of all 3.0 or the readiness target. Working-page presentation stays concise; explanations and the visual walkthrough belong to the landing page.
