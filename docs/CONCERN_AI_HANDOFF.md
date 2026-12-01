# Local concern review

## November 13, 2026: separate frozen priority backend

The evaluated priority method is now available through a separate optional backend module: Qwen3 4B evidence extraction, exact frozen v0.2 effective-signal resolution, deterministic Rubric v2.1 and a separate Possible Urgent flag. It directly imports unchanged `client.extract`, `decision.resolve` and `decision.decide`. The four new smoke cases and actual backend/API acceptance passed;151 isolated regression tests/1,391 assertions,6 Python tests and1 actual-backend test/21 assertions passed. The prior Final90 result82/90 is frozen held-out evidence; no cohort was rerun or used for integration testing.

Faculty-only endpoints preserve encrypted AI evidence and a distinct explicit faculty decision, with input-hash/revision checks and existing case locks. No AI-based routing, referral or automatic final decision occurs. The pending migration/enablement and UI rollout are described in [PRIORITY_AI_HANDOFF.md](PRIORITY_AI_HANDOFF.md). Working MySQL/environment/records remain unchanged; the new feature is off by default.

The category/sentiment preview and provisional historical priority score described below remain their existing implementation. They are not renamed or represented as the frozen Qwen priority classifier. Cardiff, `model_spec.py` and the existing concern worker were not changed. The new backend is not connected to the existing preview UI yet.

September 21, 2026 — local faculty review integration verified. Wider institutional accuracy and the broader manuscript AI scope remain unfinished.

## Scope

Assigned faculty can analyze a pending academic consultation request using two local models:

- `MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7`, revision `b5113eb38ab63efdd7f280f8c144ea8b13f978ce`, for candidate concern categories.
- `cardiffnlp/twitter-xlm-roberta-base-sentiment`, revision `f2f1202b1bdeb07342385c3f807f9c07cd8f5cf8`, for negative/neutral/positive sentiment.

Navigation: **Faculty → Request queue → Review → AI concern review → Analyze concern**. Results are temporary previews. **Use in review** fills the existing correction form only when the category is eligible and sufficiently separated; a faculty-written review reason and explicit save are required. Existing manual review remains available when models are absent, busy, uncertain or fail. Rule-based initial routing is retained. Analysis does not write a request, assessment, case, enrollment, schedule or routing record, and does not add a database table.

Only an active, assigned faculty member with full academic-case access can run this initial integration. Student, Administrator, Dean, Guidance and unrelated-faculty access to this endpoint is denied. The request must remain unreviewed, pending, in an open case and without an appointment. Authority, request/case state and concern text are checked again after inference. Guidance categories cannot be copied into the academic review form; existing office referral controls remain the handoff path.

## Priority policy

This is a provisional review score, not a probability, diagnosis or institutionally validated risk scale. The manuscript's appended example uses 40% keyword/risk, 25% history, 20% sentiment and 15% recurrence, with Low/Moderate/High bands; it does not define calibrated component scores or approve a threshold. The implementation below deliberately preserves existing application priorities and is **not a claim to implement or validate that example formula**.

- Existing priority floor: Low = 0, Normal = 20, High = 60, Urgent = 100.
- Negative sentiment with model score at least 0.70 adds 15, unless input was truncated.
- Another accessible unresolved case adds 15.
- A missed appointment in accessible recent case history adds 20.
- At least two other accessible recent cases add 10.
- History is restricted to the same student's cases already fully accessible to the reviewer, opened within 90 days. Private office and unrelated-faculty records do not contribute.
- Total is capped at 100. High begins at 60, Normal at 20; only an existing Urgent priority remains Urgent. Negative sentiment alone cannot escalate Low to High or Urgent, and positive sentiment cannot lower an existing priority.

Classification is marked uncertain below 0.75, when the leading two scores differ by less than 0.20, or when the input is truncated. Ineligible/inactive/missing categories also require manual selection. Sentiment is marked uncertain below 0.60 or after truncation. These are conservative development thresholds, not measured accuracy guarantees. The category threshold was increased from 0.65 after a holdout error; this adjustment is not independently validated. Model scores are not calibrated confidence percentages. Sentiment is not emotion recognition or a clinical assessment.

## Runtime and privacy

Setup and model licensing/source details belong in [tools/concern-ai/README.md](../tools/concern-ai/README.md). Installed model weights and the Python environment stay in ignored storage. Runtime uses pinned local files, safetensors, offline Hugging Face settings, disabled implicit credentials/telemetry and bounded input/output. Text travels to the worker through standard input, never command-line arguments or temporary document files. A local lock limits concurrent concern inference; the process has a 120-second deadline. Error responses are generic and analysis responses are marked `no-store, private`.

The worker receives only the stored concern title/description. Names, student IDs, case notes and other case narratives are not added. Priority history uses restricted aggregate flags in Laravel. A title or concern may itself contain personal information; local processing does not make that content anonymous. No external inference provider is configured.

## Verification checkpoint

- Full isolated application suite: **391 tests / 3,471 assertions passed** before the final Unicode/stale-save refinements. The subsequent relevant regression run passed **63 tests / 445 assertions**, including the new refinements. Additional unrelated readiness work may increase the final combined total in the project checkpoint.
- Python: **23 boundary/provenance tests passed**. Real inference with a 180-character title and 5,000-character description returned bounded normalized output in 23.06 seconds and explicitly reported truncation.
- Actual local inference and nine browser checks passed: uncertainty, manual-form preservation, no automatic save, privacy, busy/failure responses, truncation, cancellation/late results, escaped text and mobile layout. Deterministic error/UI scenarios use explicit intercepted responses; the first recognition request uses the real pinned models.
- A separate actual-model browser flow passed reviewed manual correction/save, reload persistence and a stale second-tab save rejected with HTTP409. It intentionally used an uncertain result and a faculty correction, rather than substituting expected model output. Two PHP regression tests also verify UTF-8 wire limits and that stale modified/accepted submissions cannot overwrite a saved review.
- Development examples: **12/12 category matches, 8/12 sentiment matches** after generic hypothesis wording refinement. Untouched category-model holdout: **6/8 in-domain categories correct**, plus one unrelated input that abstained; sentiment **7/9 matches**. The small examples are fictional and developer-labeled, not institutional validation.
- Known holdout errors include English negation and a Cebuano welfare concern misclassified as subject consultation. The original0.65 copy threshold allowed the latter0.687 result. Raising it to0.75 leaves two usable held-out suggestions, both matching their labels; this threshold was adjusted after inspection and needs new independent validation. Ambiguous Cebuano distress sentiment also demonstrates why sentiment cannot dismiss welfare concerns or reduce an existing priority.
- Models are enabled in active8002 local configuration; read-only bootstrap confirms availability. No working request was analyzed or saved during verification, and no working database/schema or frozen2.0 files were changed. Installed assets and private runtime settings remain excluded from Git.
- Fictional screenshot `public/images/page-tour/faculty-request-show.jpg` now shows the real uncertain result; `faculty-concern-ai.png` illustrates the review card. README and landing captions describe current behavior directly.

Local disposable evidence: workspace-root `.tmp/concern-ai-20260921/`; fixture port 8371, own SQLite/storage/key/session. Never test against the working database.

## Remaining scope

Institutional priority weights, independent representative English/Filipino/Cebuano evaluation, adviser-approved category mapping, storing model provenance/score history with final decisions, office-specific model review and production capacity checks remain unfinished. Model suggestions do not automatically route requests or make counseling, academic or disciplinary decisions. LLM summaries/recommendations, speech transcription, embeddings and verified OCR import are separate roadmap items.
