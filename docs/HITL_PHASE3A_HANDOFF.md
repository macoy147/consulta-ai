# Mandatory human validation enforcement

December 1, 2026. Application enforcement is implemented and verified in isolated fixtures. Working deployment and native MySQL acceptance remain unverified.

## Governing source

Approved source: `C:/Users/Carl/Downloads/IORequiem CONSULTAAI (for Oral Defense) (1).docx`, SHA-256 `8ab9af06e5b8ca289198491625158f794f55545793f51363c52eb2c39b3077ba`. Paragraph anchors count `//w:body//w:p`, including table paragraphs. Figure 22 paragraph 871 and Functional Requirement G paragraph 4051 require an application-level validation gate. Figures 14/16/17 describe authorized oversight and safety handling. Table 19 paragraphs 3697–3774 separates advisory output from human review.

## Enforcement boundary

New Student and Faculty intake keeps generated category/priority in the assessment. Request category and request/case priority remain null until human validation. Initial assignment still delivers the concern to its existing authorized recipient. Its routing row is explicitly provisional. Acceptance/modification appends a distinct human-validated routing row; original routing evidence is retained.

The shared `HitlReviewService` guards ordinary case progression, resolution, closure, referrals, appointment confirmation/proposal/rescheduling/follow-up, and publication/completion of intervention records. Request cancellation and preparatory private documentation are not AI approval. A rejection explicitly disposes of the request and does not approve its suggested tags. Existing complete human decisions remain usable; pending/inconsistent legacy records are never automatically promoted based on their age, status, appointments or referrals.

An active authorized case manager, including a department manager with existing full-case access when the intake owner is inactive, can record an immediate safety handoff with a reason, institutional procedure reference, revision, named recipient and immutable evidence. This action does not approve category/priority or unlock ordinary closure. Named recipients can explicitly accept, start or decline that safety handoff while assessment review remains pending. Ordinary referral resolution requires completed assessment review. The recorded procedure reference is the professional's attestation; this implementation does not establish institutional approval of a protocol. Terminal or inconsistent legacy records are not silently reopened or repaired; preparatory documentation and new intake remain available within existing permissions.

All decision writes use the existing participant-first locking order. Additional actors/referral recipients are included in those locks and rechecked. Initial review forms bind the request, case, evidence, routing, clarification and appointment/referral history. Active legacy cases can receive an initial review without resetting their appointment/referral history. Ambiguous partial review metadata fails closed and needs separately authorized reconciliation.

## Evidence and display semantics

The original Qwen payload column is never overwritten. Retried or changed-input analyses append encrypted evidence records; the protected API selects the current revision from that history. Priority decisions are stored separately and captured immutably with their reviewed payload. Initial acceptance/modification/rejection captures original evidence, before/after values, route disposition, actor and time. Repeated decisions are refused; failed auditing rolls back the complete transaction.

Pending priorities remain visible as labelled suggestions for staff attention and queue filtering. Validated values drive official priority reporting, with pending cases counted separately. Limited referral views expose only the already-shareable validated priority scalar and minimum necessary summary; original concern/evidence remain redacted. The template changes are value/label corrections and safety attestation controls, not a dashboard redesign or a Qwen panel.

## Migration and preservation

`2026_12_01_000130_enforce_provisional_intake_and_record_hitl_decisions.php` makes the two priority columns nullable and creates encrypted append-only `hitl_records`. It performs no backfill, reset or reseed and infers no earlier human approval. SQLite table rebuilding preserves prior trigger definitions. SQLite/MySQL/MariaDB history guards refuse updates, deletion and replacement. Automatic rollback refuses to discard retained evidence or provisional values; rollback requires a reviewed forward migration.

The migration is not applied to working MySQL. Its pending prerequisites, including `000120`, must also be reviewed before use of the updated source. Deploy the source and migration together only after a verified database/key/private-storage backup and pending-migration review. Working `.env`, records, storage and keys remain outside this verification. No working application service is started or restarted.

## Verified results

| Check | Actual result | Evidence |
| --- | --- | --- |
| Complete isolated PHP regression | 1,530 tests / 12,536 assertions; 0 errors/failures/skips | `.tmp/hitl-phase3a-20261201/tests/release.xml` and `release.txt` |
| Final review/display regression after the complete run | 52 tests / 547 assertions; 0 errors/failures/skips | `tests/final-presentation.xml` and `final-presentation.txt` in the same private evidence directory |
| Python transport/frozen-contract checks | 6 passed; model transport mocked, no real inference | `tests/python-runtime.txt` |
| Changed PHP source syntax | 56 files passed | `php-syntax.json` |
| Preservation | All 20 protected environment/frozen-reference paths and the approved manuscript hash matched | `protected-files.json` and `verification.json` |
| Populated SQLite migration | All prior rows and trigger definitions preserved; no invented HITL rows or reviews | `HitlMigrationTest` in the complete run |
| Native MySQL migration, DML guards and real concurrency | Not executed | No disposable native fixture was used; working MySQL was untouched |
| Actual browser acceptance and working deployment | Not executed | HTTP/Blade integration checks are not browser or deployment acceptance |

The final display correction prevents rejected suggestions from being described as an official priority and uses "Reviewer unavailable" rather than inventing reviewer identity. These changes were verified by the final 52-test run. The full and focused counts overlap and must not be added.

Earlier development runs are retained. Old fixtures that skipped review were updated to perform an explicit fixture review; tests that deliberately allowed unreviewed progression were changed to require refusal. One overridden test-double signature was updated for additional participant locks. The first complete-suite attempt exhausted a 128 MB CLI memory limit in an existing upload fixture. The complete release run used a process-local 512 MB limit and observed 114 MB peak memory. Product memory configuration was not changed.

Tests use `tools/hitl/test-bootstrap.php`: forced SQLite in memory, isolated storage/cache/keys and fake mail before Laravel starts. Set process-local `PAO_DISABLE=true` when invoking PHPUnit: the installed Laravel Pao CLI agent-detection hook otherwise stalled before the test bootstrap. No application configuration change is needed.

Private baselines and execution evidence are under `.tmp/hitl-phase3a-20261201/`. Earlier failed/interrupted runs are retained rather than represented as successful acceptance. Qwen model weights, frozen source/prompt/resolver and Final90 are outside the implementation and execution scope. No training or model evaluation is run.

Qwen dashboard integration, institutional safety-policy acceptance, model quality, native MySQL behavior, working migration/deployment, SMTP delivery and unrelated manuscript features remain separate requirements.

## Reproduction

```powershell
$env:PAO_DISABLE='true'
php -d memory_limit=512M vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/hitl/test-bootstrap.php --cache-directory .tmp/hitl-phase3a-20261201/tests/cache --log-junit .tmp/hitl-phase3a-20261201/tests/rerun.xml
```

The final scoped command selected `HitlEnforcementTest`, `PriorityPresentationTest`, `CaseAccessTest` and `ReportTest` with the same bootstrap and a separate `final-presentation.xml`. The six Python checks used the existing private Python interpreter with `-B -m unittest discover -s tools/priority-ai -p test_runtime.py`. Do not run the separate live-model acceptance fixture or Final90 as part of this phase.

## Phase status

The Phase 3A application boundary is satisfied in the tested isolated profile. This is not working-MySQL or whole-manuscript acceptance. Remaining requirements include native migration/guard/race checks, backed-up working rollout, actual browser acceptance and institutional review of the safety disposition workflow. Qwen UI integration, later priority amendment and general AI quality remain outside this phase.

## Exact files changed

Paths are relative to this checkout. Test changes add enforcement coverage or explicitly validate intake in existing workflow fixtures. No Git metadata is available in this checkout; the inventory uses the preserved task-start file baseline. Ignored execution artifacts under `.tmp/hitl-phase3a-20261201/` are separate from these source changes.

**Application code**

- `app/Http/Controllers/ProposalDemoController.php`
- `app/Http/Controllers/WorkflowExtensionController.php`
- `app/Models/ConsultationCase.php`
- `app/Models/ConsultationRequest.php`
- `app/Models/HitlRecord.php`
- `app/Services/ActionPlanService.php`
- `app/Services/AuditService.php`
- `app/Services/CaseLifecycleService.php`
- `app/Services/ConcernReviewService.php`
- `app/Services/ConsultationRequestService.php`
- `app/Services/DeanIntakeReviewService.php`
- `app/Services/FacultyConsultationRequestService.php`
- `app/Services/GuidanceIntakeReviewService.php`
- `app/Services/HitlReviewService.php`
- `app/Services/OfficeIntakeReviewService.php`
- `app/Services/OfficeRecordService.php`
- `app/Services/PriorityAiReviewService.php`
- `app/Services/ReportService.php`
- `app/Services/SmartSchedulingService.php`
- `app/Support/CaseAccess.php`

**Migration**

- `database/migrations/2026_12_01_000130_enforce_provisional_intake_and_record_hitl_decisions.php`

**Existing templates and safety controls**

- `resources/views/proposal/case-show.blade.php`
- `resources/views/proposal/cases.blade.php`
- `resources/views/proposal/dashboard.blade.php`
- `resources/views/proposal/partials/dean-intake-review.blade.php`
- `resources/views/proposal/partials/guidance-intake-review.blade.php`
- `resources/views/proposal/partials/hitl-safety-handoff.blade.php`
- `resources/views/proposal/queue.blade.php`
- `resources/views/proposal/request-show.blade.php`
- `resources/views/proposal/requests.blade.php`

**Tests and isolated runner**

- `tests/Feature/ActionPlanTest.php`
- `tests/Feature/AftercareReminderTest.php`
- `tests/Feature/AuditWorkflowTest.php`
- `tests/Feature/CaseAccessTest.php`
- `tests/Feature/ClarificationHttpTest.php`
- `tests/Feature/ClarificationServiceTest.php`
- `tests/Feature/ClassMeetingSchedulingTest.php`
- `tests/Feature/ConcernAnalysisHistoryTest.php`
- `tests/Feature/ConcernAnalysisTest.php`
- `tests/Feature/ConcernSemanticProfileTest.php`
- `tests/Feature/DeanIntakeReviewTest.php`
- `tests/Feature/ExpandedWorkflowTest.php`
- `tests/Feature/FacultyIntakeHttpTest.php`
- `tests/Feature/FollowUpDateHttpTest.php`
- `tests/Feature/FollowUpDateSelectionTest.php`
- `tests/Feature/FullWorkflowTest.php`
- `tests/Feature/GuidanceIntakeReviewTest.php`
- `tests/Feature/HitlEnforcementTest.php`
- `tests/Feature/HitlMigrationTest.php`
- `tests/Feature/HitlPublicationTest.php`
- `tests/Feature/LifecycleTest.php`
- `tests/Feature/NotificationTest.php`
- `tests/Feature/OfficeLifecycleTest.php`
- `tests/Feature/OfficeRecordTest.php`
- `tests/Feature/PriorityAiIntegrationTest.php`
- `tests/Feature/PriorityPresentationTest.php`
- `tests/Feature/ProposalRevisionTest.php`
- `tests/Feature/RepeatedAppointmentConsumersTest.php`
- `tests/Feature/RepeatedAppointmentTest.php`
- `tests/Feature/RepeatedAppointmentWorkflowTest.php`
- `tests/Feature/SchedulingPolicyConsumersTest.php`
- `tests/Feature/SchoolTimeTest.php`
- `tests/Feature/VerifiedRoutingTest.php`
- `tests/TestCase.php`
- `tools/hitl/test-bootstrap.php`

**Checkpoints and handoff**

- `PROJECT_CONTEXT.md`
- `docs/HITL_PHASE3A_HANDOFF.md`
- `docs/READINESS_PLAN.md`
- `docs/VERSION_HANDOFF.md`

## Retained evidence

`before-hashes.json` and `before/` preserve the pre-change source baseline (environment values are not copied). `changed-files.json`, `source-manifest.json`, `protected-files.json`, `php-syntax.json` and `verification.json` record final scope and preservation. Test XML/text files retain complete, focused and earlier unsuccessful executions. None of these private artifacts belong in Git.
