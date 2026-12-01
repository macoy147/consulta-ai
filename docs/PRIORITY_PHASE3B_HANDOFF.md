# Qwen priority dashboard integration

December 1 acceptance update: [PRIORITY_PHASE3B_ACCEPTANCE_ADDENDUM.md](PRIORITY_PHASE3B_ACCEPTANCE_ADDENDUM.md) records separately isolated native MySQL results, rollback limits and the continuing browser blocker. The implementation evidence below retains its original verification scope.

December 1, 2026. **PARTIALLY COMPLETE**: dashboard implementation, JavaScript interaction tests and real HTTP checks are complete in isolated fixtures. Actual browser acceptance is blocked; native MySQL and working rollout are unverified. Final serial regression passed 1,538 tests / 12,682 assertions with zero errors, failures or skips.

## Requirements baseline

Approved manuscript: `C:/Users/Carl/Downloads/IORequiem CONSULTAAI (for Oral Defense) (1).docx`, SHA-256 `8ab9af06e5b8ca289198491625158f794f55545793f51363c52eb2c39b3077ba`. Anchors count `//w:body//w:p`, including tables. AI Architecture/Figure 22 paragraph 871 and Functional Requirement G paragraph 4051 require mandatory human validation on the handling dashboard. Figure 14 paragraph 837 describes faculty review, validation/override and subsequent case work. Table 19 paragraphs 3697–3774 separates AI evidence from human review metadata. Scope paragraphs 443–444 retain priority detection and professional oversight. This phase exposes the existing frozen academic-priority backend; broader distress/safety requirements remain separate.

## A. Exact files and purpose

| File | Change |
| --- | --- |
| `app/Services/PriorityAiReviewService.php` | Authorized capability/block metadata and reviewer display name; permit explicit reasoned manual assessment of unsuitable available output through the existing review endpoint. |
| `app/Http/Controllers/ProposalDemoController.php` | Active faculty queue filtering/sorting uses the same decrypted human-validation projection as its cells. No inactive legacy controller is used. |
| `resources/views/proposal/partials/priority-ai-review.blade.php` | New assigned-faculty academic-priority panel, evidence/provenance, review controls and limitations. |
| `resources/views/proposal/request-show.blade.php` | Include panel/script, distinguish category/sentiment preview, lock older priority control after Qwen validation, preserve hidden canonical value and separate category/recipient confirmation. |
| `resources/views/proposal/case-show.blade.php` | Full-access assigned Faculty link to the request's priority panel. Limited referral contexts have no evidence/control link. |
| `resources/views/proposal/queue.blade.php` | Concise labels identify the fallback as an intake suggestion. |
| `public/js/priority-review.js` | Fetch protected stored state, render evidence as text, submit explicit review using revision/hash, handle errors and reload changed forms. |
| `public/js/concern-review.js` | Target the actual priority select and preserve its disabled value when applying category preview. |
| `tests/Feature/PriorityDashboardTest.php` | Eight isolated HTTP/Blade/service tests, including three acceptance labels. |
| `tests/Feature/VerifiedRoutingTest.php` | Refresh the HITL token after simulated status changes; force a timestamp boundary and require a successful redirect instead of silently accepting a 409 response. |
| `tools/priority-ui/priority-review.test.cjs` | Twenty-two executable JavaScript interaction tests using the actual scripts and a minimal DOM/fetch fixture. |
| `tools/priority-ui/test-bootstrap.php` | Force SQLite in memory and separate storage/cache/keys before Laravel. |
| `tools/priority-ui/browser-fixture.php` | Explicit disposable SQLite file/HTTP fixture with fictional verified users, real auth/CSRF/HITL and stubbed Qwen transport; initialization refuses overwrite. |
| `tools/priority-ui/check-http.py` | Eleven real HTTP checks against that fixed disposable loopback profile; never accepts working ports/URLs. |
| `docs/PRIORITY_PHASE3B_HANDOFF.md` | This implementation/evidence record. |
| `PROJECT_CONTEXT.md`, `docs/VERSION_HANDOFF.md`, `docs/READINESS_PLAN.md`, `docs/PRIORITY_AI_HANDOFF.md` | Current checkpoint and remaining verification work; prior evidence retained. |

The Phase 3B inventory contains 19 source/documentation files. No source-control metadata is available in this checkout. The exact inventory is verified against `.tmp/priority-phase3b-20261201/before-hashes.json`; earlier Phase 3A changes and evidence are retained.

## B. Before and after

Before, protected Qwen endpoints had no active Faculty detail-page integration. The older category/sentiment preview could fill a priority control that was incompatible with separately validated Qwen priority. Phase 3A already preferred human overrides in queue cells, but filtering/sorting still used raw legacy priority values that could remain provisional.

After, assigned Faculty can open **Academic priority review** on the request detail page, or follow **Review academic priority** from their full case detail. It displays the actual concern immediately above the panel, stored raw evidence and resolver flags, warnings, model/rubric provenance, independent Possible Urgent and recorded human decision. Older category/sentiment preview remains a separate panel. A separately validated Qwen priority locks its older select; category preview cannot replace that value. Category/recipient review still requires its own explicit disposition.

## C. Analysis and HITL workflow

1. The page reads the existing protected `priority-analysis` GET; page loading never starts inference.
2. An authorized Faculty click submits the existing analysis POST. Pending is a transient client state while that request runs; no durable job state is invented.
3. Stored results remain suggestions. Original evidence is immutable; retry results use Phase 3A append-only history. The page reloads after analysis because initial-review fingerprints have changed.
4. Faculty explicitly choose accept, modify, override or manual assessment. Only Low/Moderate/High and an explicitly selected Possible Urgent disposition are submitted with the stored revision and input hash. Changes/manual assessment require a 5–500 character reason. Acceptance must match the stored suggestion; modifications/overrides must change a value.
5. Manual assessment can now set aside unsuitable available output even if independently chosen values coincide. Unavailable output still permits only manual assessment. All paths retain the existing transaction, active assigned-owner recheck, immutable reviewed payload, actor/time/reason and audit rollback behavior.
6. Review success reloads the page; stored identity/time/reason and final values are read back. Controls are removed after the first Qwen review. There is no amendment endpoint or automatic second approval.
7. Separate intake category/recipient validation remains necessary. Neither analysis nor this priority-only decision schedules, closes, resolves or refers a case. Phase 3A gates remain in the existing services.

## D. Suggested and validated priority

Moderate is submitted using the Qwen vocabulary and stored as `Normal`; presentation remains Moderate. Qwen never emits formal `Urgent`. Faculty queue cells, filters and ordering now all use `validatedPriority()`, falling back only to the labelled **intake** suggestion when no human value is valid. Raw legacy priority alone is insufficient. Pending Qwen evidence is examined on the detail panel; the queue's fallback remains the existing intake suggestion, not a second Qwen queue projection. Case details and reports retain Phase 3A's human-value projection and pending bucket.

The queue already loaded all matching records; filtering and ranking now happen on that collection so encrypted review metadata and the current concern hash use the same application rules as display. This preserves existing access/search/status scope and oldest-first ordering within ranks. The existing unpaginated queue remains a scaling limitation.

## E. Possible Urgent

Possible Urgent is shown separately as Yes/No, or No result when no output exists. It is recorded as its own human disposition and never mapped to a fourth Qwen class, formal Urgent, referral or institutional emergency action. Existing safety handoffs remain separately authorized and audited. Priority amendments and a later formal escalation workflow are unavailable in this panel; the UI states that limitation. Broader distress detection and institutional safety-policy acceptance are not established by academic-priority integration.

## F. Authorization and state handling

| State | Interface and enforcement |
| --- | --- |
| Not analyzed | No invented recommendation; authorized analysis action and existing manual intake review. |
| Pending | Busy indication while POST is running; no automatic review/finalization. |
| Available | Original excerpts, all signals, effective flags, diagnostics/provenance; explicit accept/modify/override/manual controls when service permits. |
| Failed/unavailable | No fabricated label or flag; a stored failed attempt permits reasoned manual assessment. Feature-disabled/no-attempt uses the existing intake review. |
| Stale | Retained evidence is labelled stale, approval unavailable; refresh/reanalysis is required. A historical decision does not validate a changed concern. |
| Already reviewed | Stored decision, actor ID/name, timestamp, reason; no repeat review/analyze controls. |
| Closed, scheduled or clarification pending | Read access can remain within assignment; backend supplies the block reason and refuses mutation. |
| Authorization/session/conflict/network error | No mutation retry or invented success; reload required. A validation error retains editable values for correction. |

The APIs retain active-account, assigned Faculty, full-case scope, participant-first locks, revision/input hash, inference fingerprint and no-duplicate checks. JSON is private/no-store. All excerpts, notes and diagnostics use `textContent`, not HTML. No evidence is embedded into an unauthorized view. Reviewer name comes from the recorded ID, including soft-deleted identities; unavailable identity is explicitly labelled. Evidence warnings preserve unsupported excerpts and disclose grounding/contradiction codes; they never silently repair or certify those excerpts.

## G. Executed tests

Evidence root: `.tmp/priority-phase3b-20261201/` (private, excluded from Git).

| Check | Actual result | Evidence |
| --- | --- | --- |
| New dashboard tests after fixture correction | 8 tests / 142 assertions passed | `tests/dashboard-final.xml`, `dashboard-final.txt` |
| Final actual JavaScript scripts, DOM/fetch interaction fixture | 22 tests passed, zero failed/skipped | `frontend-final22.tap` |
| Actual local HTTP/auth/CSRF and persistence/reload checks | 11 passed; fictional data, Qwen stubbed | `http-check.json` |
| Initial broader priority run | 50/51 passed; new queue fixture lacked its required case and was corrected | `tests/focused.xml`, `focused.txt` |
| First complete PHP run | 1,538 tests / 12,679 assertions; one existing OCR draft test failed during an overlapping focused run | `tests/release.xml`, `release.txt` |
| Serial OCR check | 22 tests / 297 assertions passed | `tests/ocr-serial.xml`, `ocr-serial.txt` |
| Second complete PHP run, serial | 1,538 tests / 12,680 assertions; one time-sensitive routing fixture failed because it reused an invalidated token | `tests/release-serial.xml`, `release-serial.txt` |
| Corrected routing fixture | 22 tests / 116 assertions passed, including a deterministic timestamp boundary | `tests/routing-final.xml`, `routing-final.txt` |
| Final serial complete PHP regression | 1,538 tests / 12,682 assertions; zero errors/failures/skips | `tests/release-final.xml`, `release-final.txt` |

PHPUnit 12.5.30 / PHP 8.4.27; process-local 512 MB memory limit and `PAO_DISABLE=true`. Test counts overlap and are not summed. The first Node sandbox runs could not spawn a local child (`EPERM`); the successful JavaScript runs used approved execution. The first complete suite overlapped a focused suite sharing test storage, so fixture interference is a possible explanation, not a proven product defect. No unrelated OCR source was changed. The serial run exposed an older routing test that reused its original assessment token after updating request status. It passed only when the sequence stayed within the same timestamp second. The fixture now refreshes its token, deliberately crosses that boundary and asserts redirect success. Application stale-review protection is unchanged.

Coverage includes assigned versus unauthorized read/review, stored valid and unsupported evidence, all three acceptance labels, reasoned override/manual review, unchanged original payload, Possible Urgent without referral, stale/duplicate refusal, queue projection/filter/rank, case/report values, page reload, separate category/sentiment preview and locked priority. Existing full-suite Phase 3A tests cover rejection, referral/formal gates, publication, safety exceptions, auditing and migration preservation.

## H. Browser and MySQL status

Actual browser acceptance **NOT VERIFIED**. Browser inventory reported the browser access host unavailable; the fallback Chrome application access request timed out. No browser workflow or visual success is claimed. The fixture initialized successfully and its real HTTP smoke passed, but DOM simulation and HTTP checks are not a browser rendering/accessibility test. Its owned port 8393 helper was stopped after checks; working port 8002 was not started or restarted.

Native MySQL migration/guards/concurrency and working rollout **NOT VERIFIED**. PHP tests force SQLite in memory; the HTTP fixture uses an explicitly disposable SQLite file with its own key/storage/cache/session cookie. No working database was connected to, reseeded or migrated. Fictional verified fixture users do not bypass real registration or establish email delivery. No new schema/migration is required by Phase 3B; existing `000120`/`000130` prerequisites still need a separately reviewed backed-up MySQL rollout. Working feature flags remain unchanged.

No live model inference, retraining, DEV60/CAL90/Final90 execution or research artifact change was performed. All 24 protected manuscript/environment/frozen-source/configuration paths match their task-start hashes. Model blobs were neither loaded nor hashed; no model-weight mutation was attempted. Six changed PHP files passed syntax checks; both application JavaScript files passed `node --check`. See `protected-verification.json` and `verification.json`.

## I. Remaining work and risks

- Run real browser acceptance on the disposable fixture: layout, keyboard/focus, long evidence wrapping, all review paths, history reload and console errors. The HTTP fixture has already recorded fictional decisions and refuses reinitialization over them; use a separately reviewed fresh fixture location for an independent rerun, or inspect the retained states without resetting it.
- Verify native MySQL migration prerequisites, append-only guards and concurrent review races on a disposable native fixture; then separately review working deployment/configuration.
- Perform a new live-model-to-browser check using fictional concerns when browser access is available. This phase's transport is stubbed; previous backend live evidence remains historical.
- Priority amendment, formal escalation beyond existing manual intake/safety routes, institutional safety procedure acceptance, broader distress detection and unrelated manuscript features remain outside this phase.
- Keep PHP test runs serial when they share this fixture storage root. The queue remains unpaginated.

## J. Final status

**PARTIALLY COMPLETE.** Source integration and isolated frontend/HTTP checks are implemented; browser and native MySQL acceptance are not established. No working deployment or whole-manuscript completion is claimed.

## Reproduction

Run PHP suites serially; the isolated bootstrap shares one disposable test-storage root:

```powershell
$env:PAO_DISABLE='true'
php -d memory_limit=512M vendor/phpunit/phpunit/phpunit --bootstrap tools/priority-ui/test-bootstrap.php --cache-directory .tmp/priority-phase3b-20261201/tests/cache --log-junit .tmp/priority-phase3b-20261201/tests/rerun.xml
node --test tools/priority-ui/priority-review.test.cjs
```

Node's child process may require the same approved execution used in this session. The retained HTTP fixture is under `.tmp/priority-phase3b-20261201/browser/`; its source describes initialization and loopback startup. `check-http.py` is a stateful smoke for a fresh disposable fixture and intentionally cannot be rerun against already-reviewed rows as if they were pending. Never reset, migrate, reseed or repoint it at a working database. Browser acceptance must separately verify the actual rendered workflow; neither the successful HTTP script nor these JavaScript simulations establish it.
