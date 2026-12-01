# Priority AI backend integration execution report

November 13, 2026 (Asia/Manila). Backend implementation and isolated acceptance are complete; working deployment activation and UI integration remain pending. The completed held-out evaluation was not rerun. Its frozen82/90 result is not an integration-test score.

## Frozen implementation reused

Unchanged files under `tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2/`:

- `client.py`: actual `extract` function and exact payload/schema/options, model identity and completion/context checks.
- `decision.py`: actual `resolve`, `decide`, validation and evidence-contract diagnostics.
- `extraction-prompt.txt`: SHA-256 `2426aba18b0a502622270174c2635494e51dd8e286c626ad1549ca28b49c10ef`.

`frozen-reference.json` records all three source hashes, model digest, quantization, runtime and configuration/schema hashes. An isolated imported client module binds its request transport to the configured private address and timeout; no frozen file or classifier function body is changed. Model: `qwen3:4b-instruct`, Q4_K_M, digest `0edcdef34593eac1aa2be9c7d06c432dcf81945adca5eca2f27662c18f168ba0`. Runtime: Ollama0.40.16. Same temperature0, seed20261111, context4096, output2048, six threads, think=false, structured schema, fresh system/concern chat and zero automatic retries. No training, model switch, threshold/calibration or rubric change.

## PRIORITY AI BACKEND SMOKE TEST

Frozen implementation reused: **YES**. Model connection: **PASS**. Frozen classifier modified: **NO**.

| Test | Actual priority | Possible Urgent | Duration seconds | State |
|---|---|---|---:|---|
| TEST-LOW | Low | No |94.734726| PASS |
| TEST-MODERATE | Moderate | No |18.359736| PASS |
| TEST-HIGH | High | No |22.702964| PASS |
| TEST-HIGH-URGENT | High | Yes |26.654387| PASS |

Expected labels were used only by the smoke harness after classification, never sent to Qwen. Full new concerns, eleven raw flags, effective flags, resolution trace, timings and states are in `phase1-smoke.json`. Mocked unreachable-service failure handling: **PASS**, logged generic unavailable state with null priority/escalation. No service was damaged to simulate failure. Phase1 passed before routes/application integration began.

The separate actual Laravel HTTP-service test used a fifth new fictional planning concern, the real process/worker/Ollama pipeline and an in-memory database. It returned **Low / No** in20.010895seconds, persisted/retrieved encrypted evidence, preserved final priority until explicit faculty acceptance, then saved the separate faculty decision. **1 test /21 assertions passed**. No evaluation text was used.

## Files added

- `config/priority_ai.php`
- `app/Services/PriorityAiService.php`
- `app/Services/PriorityAiReviewService.php`
- `app/Http/Controllers/PriorityAiController.php`
- `database/migrations/2026_11_13_000120_add_frozen_priority_review_to_ai_assessments.php`
- `tests/Feature/PriorityAiIntegrationTest.php`
- `docs/PRIORITY_AI_HANDOFF.md`
- `tools/priority-ai/runtime.py`, `worker.py`, `smoke.py`, `test_runtime.py`, `install-model.py`
- `tools/priority-ai/frozen-reference.json`, `model-files.json`
- `tools/priority-ai/start-priority-ai.ps1`, `stop-priority-ai.ps1`
- `tools/priority-ai/test-bootstrap.php`, `tests/PriorityAiLiveTest.php`
- `tools/priority-ai/README.md`, `EXECUTION_REPORT.md`

## Existing files modified

- `app/Models/AiTriageLog.php`: encrypted casts for new evidence/review metadata, revision/time casts; private payloads hidden from generic model serialization.
- `app/Http/Controllers/ProposalDemoController.php`: preserve an independently validated priority during legacy category acceptance; reject stale priority changes through legacy correction.
- `routes/web.php`: three protected Faculty routes.
- `.env.example`: non-secret priority-module configuration keys, disabled by default; existing values retained.
- `PROJECT_CONTEXT.md`, `docs/VERSION_HANDOFF.md`, `docs/READINESS_PLAN.md`, `docs/CONCERN_AI_HANDOFF.md`, `docs/AI_MODEL_ROADMAP.md`: current backend acceptance and pending rollout boundary.

No UI resources, existing concern worker, model_spec, Cardiff assets, trained XLM-R checkpoints, application launcher, working `.env`, keys or database were changed. No Git commit/publication was performed.

## Schema, services and review

The additive migration extends existing `ai_assessments` with encrypted priority payload/review, revision and generation timestamp. It does not create another assessment table or overwrite existing initial triage. Migration preservation passed on SQLite in memory. The working MySQL migration was **not run**. Native MySQL acceptance for this migration is pending; isolated SQLite checks are not presented as MySQL parity.

Services: `PriorityAiService::classifyPriority()` and `PriorityAiReviewService::{analyze,current,review}`. Endpoints: `GET/POST /faculty/requests/{consultationRequest}/priority-analysis`, `POST /faculty/requests/{consultationRequest}/priority-review`. Named routes: `faculty.requests.priority.show`, `.analyze`, `.review`.

Pending AI output does not update final priority, category, routing, referrals, appointments or institutional decisions. Explicit Faculty acceptance/modification/override records a separate final priority/escalation, user/time/reason and input/revision, and updates existing request/case priority atomically. Moderate reuses internal `Normal`. Possible Urgent is never a fourth model class. Category review is independent. No High/urgent-driven auto-referral exists. A later amendment to the single-use initial priority decision is not implemented.

Feature-off, busy, timeout, malformed output, integrity/private-endpoint failure and unavailable-model states produce no fabricated class. Request submission is independent of optional inference; manual review remains available. Failure logs contain controlled codes/types, not concern text, excerpts, response bodies, stack/SQL details or model reasoning. Text is stdin-only. Sensitive evidence/reasons are encrypted in the existing record. Backend responses are private/no-store; authentication/roles/assignment/full-case access are enforced and rechecked after inference with stale input/revision protection.

Configuration: `PRIORITY_AI_ENABLED`, `PRIORITY_AI_PYTHON`, `PRIORITY_AI_URL`, `PRIORITY_AI_MODEL`, `PRIORITY_AI_TIMEOUT`. The model name is configurable for deployment validation, not model substitution: any other name/digest is refused. Endpoint must resolve privately; redirects/proxies/cloud-backed registrations are refused. The local launcher binds loopback only, disables cloud/history/body logging, verifies executable and seven model-file hashes and changes environment only for its owned process. Ollama is never exposed directly to browser clients.

## Exact verification commands

Commands were run from the project root. Artifact copy/hash preparation used Python standard-library scripts, copied seven verified model files into `.tmp/priority-ai-integration-20261113/runtime/models` and recorded source/model hashes without displaying credentials or loading evaluation records as examples.

```powershell
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B -m unittest discover -s tools/priority-ai -p test_runtime.py
powershell -NoProfile -File tools/priority-ai/start-priority-ai.ps1 -OllamaExecutable .tmp/priority-model-v2/local-llm-qwen3/runtime/ollama-v0.40.16/ollama.exe -ModelDirectory .tmp/priority-ai-integration-20261113/runtime/models -RuntimeDirectory .tmp/priority-ai-integration-20261113/runtime
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/priority-ai/smoke.py --output .tmp/priority-ai-integration-20261113/phase1-smoke.json
php vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/priority-ai/test-bootstrap.php --cache-directory .tmp/priority-ai-integration-20261113/tests/cache --log-junit .tmp/priority-ai-integration-20261113/tests/priority-initial.xml tests/Feature/PriorityAiIntegrationTest.php
php vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/priority-ai/test-bootstrap.php --cache-directory .tmp/priority-ai-integration-20261113/tests/cache --log-junit .tmp/priority-ai-integration-20261113/tests/priority-second.xml tests/Feature/PriorityAiIntegrationTest.php
php vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/priority-ai/test-bootstrap.php --cache-directory .tmp/priority-ai-integration-20261113/tests/cache --log-junit .tmp/priority-ai-integration-20261113/tests/priority-final.xml tests/Feature/PriorityAiIntegrationTest.php
php vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/priority-ai/test-bootstrap.php --cache-directory .tmp/priority-ai-integration-20261113/tests/cache --log-junit .tmp/priority-ai-integration-20261113/tests/live-backend.xml tools/priority-ai/tests/PriorityAiLiveTest.php
php vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/priority-ai/test-bootstrap.php --cache-directory .tmp/priority-ai-integration-20261113/tests/cache --log-junit .tmp/priority-ai-integration-20261113/tests/regression.xml tests/Feature/PriorityAiIntegrationTest.php tests/Feature/ConcernAnalysisTest.php tests/Feature/ConcernSemanticProfileTest.php tests/Feature/ConcernAnalysisHistoryTest.php tests/Feature/PriorityPresentationTest.php tests/Feature/ClarificationHttpTest.php tests/Feature/ClarificationServiceTest.php tests/Feature/LifecycleTest.php tests/Feature/RoleAccessTest.php
php vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/priority-ai/test-bootstrap.php --cache-directory .tmp/priority-ai-integration-20261113/tests/cache --log-junit .tmp/priority-ai-integration-20261113/tests/regression-final.xml tests/Feature/PriorityAiIntegrationTest.php tests/Feature/ConcernAnalysisTest.php tests/Feature/ConcernSemanticProfileTest.php tests/Feature/ConcernAnalysisHistoryTest.php tests/Feature/PriorityPresentationTest.php tests/Feature/ClarificationHttpTest.php tests/Feature/ClarificationServiceTest.php tests/Feature/LifecycleTest.php tests/Feature/RoleAccessTest.php
php vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/priority-ai/test-bootstrap.php --cache-directory .tmp/priority-ai-integration-20261113/tests/cache --log-junit .tmp/priority-ai-integration-20261113/tests/regression-release.xml tests/Feature/PriorityAiIntegrationTest.php tests/Feature/ConcernAnalysisTest.php tests/Feature/ConcernSemanticProfileTest.php tests/Feature/ConcernAnalysisHistoryTest.php tests/Feature/PriorityPresentationTest.php tests/Feature/ClarificationHttpTest.php tests/Feature/ClarificationServiceTest.php tests/Feature/LifecycleTest.php tests/Feature/RoleAccessTest.php
powershell -NoProfile -File tools/priority-ai/stop-priority-ai.ps1 -RuntimeDirectory .tmp/priority-ai-integration-20261113/runtime
```

Initial test-harness issues were corrected: a helper named `result()` collided with PHPUnit's final method; a process-count assertion used the wrong Laravel callback signature. Initial evidence was preserved. No classifier change followed these harness corrections. Final results: **151 PHP tests /1,391 assertions, zero failures/errors/skips; 6 Python tests passed; separate actual-backend test1/21 passed**. Earlier150/1,381 regression preceded the added stale-result test;151/1,388 preceded the final serialization/audit assertions;17/136 was the earlier focused new-feature suite. Counts are not summed across repeated runs.

PHP syntax checks covered new/changed PHP sources; Python AST and PowerShell parser checks cover the new tools. Final source/evidence hashes and those check results are recorded in `.tmp/priority-ai-integration-20261113/completion-manifest.json`.

## Preservation and operational boundary

Hash-only preservation checks matched **225 permanent v0.2 references** and **223 sealed Final90 artifacts**. No Final90/CAL90/DEV60 inference, human-label access for testing, retraining or error-directed tuning occurred. Working `.env` matched its pre-integration hash. The only existing application changes are the listed model casts/controller guards/routes; all other previously hashed application/configuration/migration files are preserved. Working MySQL was not connected to, replaced, reset, reseeded or migrated. Application services were not started. The owned Ollama PID6952 was verified, unloaded and stopped; it was separate from research profiles/model storage. No external inference API or download was used.

## Local startup and release requirements

[README.md](README.md) contains the exact offline install/private AI startup/environment/API commands. Application startup remains `start-consulta-development.bat` at127.0.0.1:8002 with existing MySQL/storage/keys/cookie. Login/SMTP behavior is unchanged; priority setup does not bypass real email verification.

Before activation: verified MySQL/key/private-storage backup, review all pending migrations, native deployment acceptance, additive migration rollout, private pinned runtime/model installation and deployment-only environment configuration. Before UI release: concise accessible Faculty suggestion/final-decision controls, separate escalation flag, failure/manual state and browser acceptance. The current backend is not yet wired to UI controls and is not enabled in the working environment.

Use production process supervision and private firewall/TLS/tunnel controls, retain model/runtime license notices, secure encrypted backups and retention policies, and measure deployment hardware capacity. Configure PHP/web/proxy deadlines around the bounded600-second transport/620-second worker deadline. Observed smoke latency is not a throughput/load guarantee. No production enablement, MySQL parity, broad institutional accuracy or clinical/safety performance is claimed. No other AI module was begun.
