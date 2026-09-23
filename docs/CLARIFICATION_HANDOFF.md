# Request clarification

## Current status — September 24, 2026

Implemented, verified, deployed locally and published at `7935d62ccdbfe8378157e7db33d35375fbc8341b` on `origin/version-3.0`; frozen2.0 references were verified unchanged. Working migration000070 is applied. The overall readiness goal remains active and incomplete. The preceding published source is the adviser milestone `48e19472df03de7291100b61cef1e416c5696c37`.

## Workflow and scope

On a submitted, unreviewed academic request, the assigned Faculty member can ask the owning student a question. The student answers from the request detail page. Faculty can cancel an unanswered question with a reason and, after completion or cancellation, ask a new question. Request lists show **Awaiting response** while a question is pending. Generic notifications link directly to the authorized clarification section.

Clarification is available before appointment history or outstanding referral, action-plan or office work. A pending question blocks assessment acceptance, modification, rejection, AI concern preview, schedule proposals and generic case-status changes. A reasoned cancellation remains available on an open case if other work appeared meanwhile. The original concern, request/case statuses, routing and ownership are preserved by each exchange. Review resumes only with the latest round's ID and revision; an old browser form cannot overwrite a newer exchange, even if that question has already been answered.

Only the actual current student and assigned Faculty participants can read question/response text. Adviser-roster entries, Admin access, department roles and referral receipt do not grant this permission. Welfare and policy-routed requests are excluded. Changing an academic request's category to policy during an authorized review preserves its completed exchange for the same participants; it does not permit another question or transfer the case to an office. The feature is a bounded request exchange, without general chat, attachments, automatic classification, case transfer or AI-generated replies. The existing concern model still analyzes the original title and description; an exchange completed during inference invalidates that result.

The latest manuscript's faculty “respond” capability supports an exchange, but its paragraphs18052/18088 do not define this exact state machine. These operational boundaries are an implementation choice, not institutional approval. Faculty-initiated intake remains separate unfinished work. Private source evidence is in workspace `.tmp/clarification-20260924/source-evidence.json`.

## Storage and implementation

Migration `2026_09_24_000070_create_request_clarifications` adds one table, `request_clarifications`. Each immutable question has at most one answer or cancellation, with actor/time metadata and a revision. Question, response and cancellation reason use application encryption. A generated unique pending-request key allows one unanswered question per request. Database guards reject invalid transitions, question rewrites, terminal edits, deletion and replacement. Empty rollback is permitted; rollback refuses retained history. Migration creates no inferred exchanges.

Service mutations use the existing participant → request → case → appointment lock sequence and current locked account authority before locking the question. Request/case write locks serialize competing review and clarification actions. Safe audit facts, generic case events and notifications are committed together. Private body text does not appear in general audit facts or notifications. Generic model serialization hides those bodies; an explicitly authorized DTO supplies request-page content.

Key files are `ClarificationService`, `ClarificationNotificationService`, `RequestClarification`, `ClarificationController`, the request detail partial, `ProposalDemoController`, `ConcernAnalysisController`, `CaseLifecycleService` and `SmartSchedulingService`. New routes are under the existing authenticated Student/Faculty prefixes. Validation redisplays bounded text only in its original operation and exact round, preventing a stale reply from being copied into a new question. Review writes recheck the Faculty role and active state from the already locked participant rows.

## Evidence so far

- Private initial SQLite service draft:35tests/235assertions; active service after lifecycle integration:36tests/255assertions.
- Active HTTP/HTML/AI-boundary checks:9tests/120assertions. An earlier anchor mismatch failed one assertion and was corrected to `#request-clarifications`; it is not counted as a passing run.
- Combined HTTP, existing concern-preview and full-workflow selection before the final locked-review check:38tests/345assertions.
- Private native MariaDB3317 service selection:34passed/229assertions, one transactional DDL check replaced by a standalone migration probe.
- Native populated000070 probe:29 prior tables and8 existing triggers preserved, including encrypted records and unchanged parent values; new constraints,3guards, no-delete/no-replacement and rollback refusal passed.
- Full active regression through000070: **817tests/6,196assertions passed**, including the four MySQL JSON-object assertion portability corrections.
- Public standalone migration probe passed on SQLite and MariaDB, preserving29prior tables and10/8existing guards respectively, with3new clarification guards.
- Active native service/HTTP checks passed on both MariaDB10.4.32 and actual MySQL8.0.46: **45tests/374assertions, no skips** on each engine. The one fewer assertion than SQLite is a SQLite-only replacement statement; equivalent native replacement checks passed separately.
- Native record guards and actual event/audit/notification failure rollback: **11tests/128assertions, no skips**, on each engine. All partial effects, including prior-notice invalidation, roll back.
- Eight actual two-connection races passed on each native engine: duplicate asks, ask versus review, reply versus cancel, changed participant eligibility, pending case closure and outdated review after a completed answer. Public helpers and exact cases are in [tools/clarification/README.md](../tools/clarification/README.md).
- Final policy-history regression: **819tests/6,224assertions passed** across the full active SQLite suite. Focused service/HTTP selection:47tests/403assertions on SQLite and47tests/402assertions with no skips on each of MariaDB10.4.32 and MySQL8.0.46. The read-history fix does not change the mutation/race paths.
- Seven actual browser groups and six fictional captures passed, including real policy-category review with completed history retained, blocked forged follow-up, participant privacy, escaped text, stale forms, notification links, keyboard and mobile checks. Zero JavaScript errors, server failures or external requests.
- All **60 landing walkthrough images** passed navigation, keyboard enlargement, focus return, mobile, no-script and exact image-dimension checks. Two older metadata heights were corrected after the stronger dimension check exposed them.
- Both native fixtures were returned to zero users/30tables/11guards before the next coordinated private task.

The root HTTP integration script briefly re-encoded existing middle-dot separators while reading a Blade file with the Windows default encoding. Those unrelated changes were removed and UTF-8 was made explicit before the passing focused rerun.

A subsequent review found a real read-history edge: the existing Faculty assessment form permits a policy category correction without changing the academic request type or Faculty case ownership. The initial clarification read filter hid completed history after that valid action. Its read scope now preserves that history while retaining the request-type, welfare, office and actor boundaries; new mutations remain excluded for a policy category. Two focused regressions cover actual HTTP review and unreviewed policy-category eligibility. The updated focused selection, full regression and final browser replay all passed as recorded above.

## Working upgrade and evidence

Working000070 was applied after verified SQLite backup `before-migration-20260923-214743-5b4578.sqlite`. All28 prior non-migration tables and original column values,18core counts, appointment UTC instants,10prior triggers and the private OCR inventory were preserved. The new clarification table is empty and all3guards are present; integrity and foreign-key checks passed. The inventory contained0OCR files. Schema:28application tables plus password-reset infrastructure and migration bookkeeping =30total.

Read-only working acceptance passed all five roles across21list/form pages plus Student and Faculty request details, and actual Student/Admin sample OCR. No case, draft, adviser, clarification or academic records were saved; no forbidden writes, browser errors or external calls occurred. Current verified server PID13728, reminder wrapper20220 and scheduler13584; recheck process identity before any stop.

The first launcher attempt was blocked before execution by child PowerShell's unsigned-script policy. The reviewed helper then ran with process-scoped execution-policy bypass, without changing machine settings. Migration and restart succeeded, but Windows PowerShell's HTML parsing caused its health helper to report failure. A direct `UseBasicParsing` response was200 and the subsequent browser checks passed; the helper was corrected. Do not rerun the already-applied migration preflight.

Private root evidence: `.tmp/adviser-20260924/clarification-full-final.xml`; `.tmp/clarification-20260924/browser/results/`, `gallery/`, `working-smoke.json`; native XML/probe/race locations in `tools/clarification/README.md`. The backup's adjacent `.verification.json` contains preservation results. Only two fictional captures were copied into the public walkthrough.

## Resume and isolation

Root owns UI/controller/routes/review/AI gates, HTTP checks, public documentation and the working upgrade. The routing agent owns service/schema/native probes and races. The acceptance agent finishes the frozen adviser/MySQL8 baseline first, then uses an independent fictional browser fixture on8379. Faculty import remains a separate private draft under `.tmp/faculty-import-20260924`, with reserved000080; do not apply that migration as part of this increment.

Working8002 retains SQLite, its own storage/key and `consulta30_session`; no reset, seed, inferred question or historical-data rewrite occurred. The guarded000070 upgrade has completed and must not be rerun. Subsequent000080/000090 work remains private until separately reviewed and verified. All public screenshots use fictional records.
