# CONSULTA.AI frozen priority backend

The backend classifies student concern text with the evaluated Qwen3 4B evidence extractor and frozen hybrid v0.2 Rubric v2.1 resolver. Low, Moderate and High are faculty-attention suggestions. Possible Urgent is a separate Boolean. Faculty validation is required. The held-out Final90 result was82/90 (91.111111%); it does not establish universal, clinical or crisis-detection accuracy.

`runtime.py` verifies and imports the original `client.extract`, `decision.resolve` and `decision.decide` in `tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2/`. Those original three source/prompt files must be included unchanged in a deployment package, together with `frozen-reference.json` and `model-files.json`. Research datasets/results are not deployment inputs. Transport binding on an isolated module instance supports a configurable private URL; it does not edit the frozen files, payload, options, model, schema or decision logic. No correctness-based retries or alternate model exist.

## Offline model installation and local startup

Python3.10+ standard library is sufficient; no new Python package is required. Use the pinned Ollama0.40.16 runtime. The launcher verifies its executable and all seven model files, binds loopback, disables cloud/history/request-body logging and isolates its profile. No installer or global environment change occurs.

Example PowerShell from the project root (paths can be replaced with deployment paths):

```powershell
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/priority-ai/install-model.py --source .tmp/priority-model-v2/final90-heldout-v02/runtime/models --target storage/ai/priority/models
powershell -NoProfile -File tools/priority-ai/start-priority-ai.ps1 -OllamaExecutable .tmp/priority-model-v2/local-llm-qwen3/runtime/ollama-v0.40.16/ollama.exe -ModelDirectory storage/ai/priority/models
```

The source store is read-only during copying. The target must be new. Installed files stay ignored. For another host, install the same pinned model/runtime privately; expose it only to the backend network and firewall it from public clients. Use private TLS/mTLS or a private reverse proxy for cross-host transport. The client rejects public-resolving endpoints, redirects, URL credentials, proxies and cloud-backed model registrations. Bind to loopback on a single-host deployment; do not expose11438 publicly. The current Windows launcher is local-only; Linux operation requires a supervisor/container with the equivalent environment, pinned runtime and appropriate volume ownership. Do not silently substitute another Ollama release.

## Laravel configuration and schema

Apply the additive migration only after a verified backup of the existing MySQL database, keys and private storage and inspection of `php artisan migrate:status`. Do not reset/reseed or replace the database. Use the normal deployment migration process after review:

```powershell
php artisan migrate --force
```

That command applies **all** pending migrations: review the list first. It was not run on the working database during implementation. Existing values in `ai_assessments` remain initial-triage/category-review evidence. Four new columns store encrypted priority evidence, an encrypted independent faculty decision, revision and generation time. Final priority reuses request/case fields; Moderate uses their existing `Normal` storage value. The separate final escalation flag/reviewer/time/decision are in the encrypted priority review.

Set deployment environment values locally; secrets are not committed:

```dotenv
PRIORITY_AI_ENABLED=true
PRIORITY_AI_PYTHON=C:/path/to/python.exe
PRIORITY_AI_URL=http://127.0.0.1:11438
PRIORITY_AI_MODEL=qwen3:4b-instruct
PRIORITY_AI_TIMEOUT=600
```

`PRIORITY_AI_MODEL` is validated against the frozen identity; it is not permission to switch models. The600-second ceiling matches the frozen client. Web/FPM/reverse-proxy timeouts must exceed the configured worker deadline plus20seconds and application overhead. Use capacity planning and a backend worker/job architecture before increasing throughput; never alter inference parallelism/options to fix latency without separate validation. Cache configuration using the normal deployment procedure after setting environment values. The default is disabled; implementation does not edit `.env` or clear working caches.

Start CONSULTA.AI with `start-consulta-development.bat` at `http://127.0.0.1:8002`. It retains the configured MySQL installation, storage, keys and session cookie. Existing SMTP verification requirements remain unchanged; this module neither fixes delivery nor bypasses login. A production deployment must use its web server/process supervisor rather than `artisan serve`.

## Faculty-only API

All endpoints use existing authentication, active-account and Faculty middleware, CSRF protection, full-case access and current-assignment checks. Only stored `concern_description` is sent to the worker; posted concern text/title, names, IDs, history and human labels are ignored. Ollama is never called by a browser.

- `POST /faculty/requests/{id}/priority-analysis`: persist a pending suggestion; successful same-text results are reused without another inference. Failures are explicit, with null priority/escalation and manual review available. A user may explicitly request another analysis after an unavailable attempt; there is no automatic retry.
- `GET /faculty/requests/{id}/priority-analysis`: retrieve suggestion, revision and independent faculty decision. Changed concern text marks old evidence stale; it cannot be accepted. Current authorized Faculty can retrieve historic decisions after case closure.
- `POST /faculty/requests/{id}/priority-review`: submit `revision`, `input_sha256`, `decision`, `priority`, `possible_urgent` and optional `review_notes`. Decisions are `accepted`, `modified`, `overridden`, or `manual` when AI failed. Modification/override/manual require a reason. Acceptance must match both suggestion fields. Only the three model priority labels are allowed; urgency is separate.

Analysis does not change priority, routing, category, appointments or referrals. Faculty review explicitly updates final request/case priority and records the separate escalation decision. It does not implicitly complete category review. Existing category acceptance preserves an already validated priority; a stale legacy correction cannot overwrite it. A validated priority decision is single-use in this initial backend workflow; later amendments need a separately designed audited workflow. Assignment, lifecycle, clarification state, input hash and revision are checked again under existing participant-first locks. Audit/notification writes are transactional. No automatic Dean/Guidance referral follows High or Possible Urgent.

Unavailability never blocks consultation submission: inference is optional after the request exists, outside submission and outside long DB transactions. Operational logs contain controlled error codes, never concern text/excerpts/reasoning. Evidence is encrypted in the existing database, hidden from generic model serialization and returned explicitly only to authorized faculty with private/no-store responses. Encrypt/secure database backups and use existing retention controls. Cross-host service administrators must disable body logging as in the local launcher.

## Verification

```powershell
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B -m unittest discover -s tools/priority-ai -p test_runtime.py
php vendor/bin/phpunit --configuration phpunit.xml --bootstrap tools/priority-ai/test-bootstrap.php --cache-directory .tmp/priority-ai-integration-20261113/tests/cache tests/Feature/PriorityAiIntegrationTest.php
```

The custom bootstrap forces SQLite **in memory**, disposable keys/storage/caches and fake mail before Laravel starts. It never connects to working MySQL. The four supplied fictional smoke results are preserved in the integration evidence; do not use evaluation cohorts as integration fixtures. `smoke.py --output <new-path>` performs actual model calls and refuses to overwrite evidence. Do not rerun it just to get expected labels.

Stop only the owned local AI runtime:

```powershell
powershell -NoProfile -File tools/priority-ai/stop-priority-ai.ps1 -RuntimeDirectory storage/app/private/priority-ai-runtime
```

No UI controls have been added. Connecting a concise faculty panel to these protected endpoints, accessibility/browser acceptance, operational rollout and working-MySQL migration/enablement remain explicit release steps. Existing category/sentiment workers are unchanged; their older provisional score is not relabeled as the frozen priority AI.
