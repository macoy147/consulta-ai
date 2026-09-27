# Session-note organization experiment — 2026-09-21

## September 24 whole-note summary evaluation

A separate local Qwen3-4B candidate read complete notes and drafted short English event/state bullets with links to exact source sentences. Four development notes and six held-out notes, including cancellation, uncertainty, disputed attribution and quoted instructions, were frozen before inference. Source IDs were treated as structural links only. The installed model/runtime/pins were unchanged, with no download or dependency change.

The initial candidate produced **0/4 usable development results**. One predeclared development-only correction generated evidence IDs first, required every source unit to be accounted for and bounded each bullet's length. That correction produced **2/4 usable results**, despite4/4 valid structures and complete source-ID coverage. It still reversed the asker/recipient in a Cebuano receipt question, changed pending agreement into refusal and attributed an attendance-screen report incorrectly. It also invented a causal link and omitted material qualifications/outcomes. A second root review of the full notes and outputs confirmed these failures; both reviews are assistant evaluations, not independent bilingual human validation.

The predeclared gate required at least3/4 usable results with no invented commitments or actor/negation reversal. It failed, so all six held-out cases remain unchanged and unrun. No second correction or active integration followed. Both initial and corrected outputs remain failed evidence under their original criteria. Corrected-case timings were76.11,81.43,77.85 and75.75seconds. All eight temporary jobs were removed.

The summary feature remains disabled. The new candidate is distinct from the earlier verbatim organizer described below; neither establishes a usable summarization feature. Private reproducible evidence, fixture/candidate hashes and both reviews are under workspace `.tmp/summary-revision-20260924`, including `FINAL_STATUS.json`, `HANDOFF.md` and `ROOT_REVIEW.md`. No working record, schema, model flag or interface was changed by the experiment.

## Current status

**Disabled and experimental. Do not count this as a completed AI summarization feature.** The local model preserves source wording, but actual checks found that it can separate a cancellation or qualification from the action or meeting it modifies. Manual case documentation remains the supported workflow.

`SESSION_SUMMARY_ENABLED` defaults to `false` in `config/session_summary.php` and `.env.example`; the working `.env` contains no override. The optional panel and script are hidden when disabled. No working database was migrated, reset or populated by this experiment. All model examples are fictional. No cloud inference was used and no external messages were sent.

The manuscript's proposed OpenAI GPT/Google Gemini abstractive summarization remains unimplemented. The Qwen experiment is a different local approach: organizing complete typed notes into neutral headings, without shortening, paraphrasing or inventing sentences. It does not transcribe a consultation or create advice, diagnoses or tasks.

## Implemented experimental boundary

- Authorized faculty, dean and Guidance/SAO staff can request a preview only within the existing `CaseAccess::canDocument` scope. Students, administrators without that documentation scope, inactive users and unrelated staff are excluded. Authorization and the case fingerprint are checked again after inference.
- `POST /workflow/cases/{consultationCase}/summary-preview` accepts only the explicitly entered notes as model input, is throttled and returns private/no-store responses. It does not load a history of case notes or save records.
- The worker uses standard input, an application-owned private UUID job directory, CPU-only offline inference and a 105-second deadline. PHP allows at most 120 seconds, serializes requests within each application copy and removes its own job directory in `finally`.
- Runtime/model identity and every executable, DLL and model checksum are pinned. Credentials and arbitrary native-runtime overrides are excluded from the child environment. Native diagnostics are captured, not returned to the browser.
- The current `organize-all-sources-v1` policy accepts at most 40 source units, assigns one category enum to every source ID and maps all IDs back to original text. Missing/duplicate IDs and malformed output are rejected. Repeated identical sentences at separate source positions are preserved. Source order is retained within each section.
- PHP independently splits the original notes, verifies every source ID and corresponding string, rejects omissions/reversed order and bounds the resulting draft. Counts supplied by the worker are not sufficient on their own.
- The optional UI uses neutral headings: Concern, Discussion, Actions discussed and Follow-up notes. It requires comparison with the original notes before applying a draft; application changes only an unchanged textarea. Cancellation, later responses, edited notes and restore-original handling are separate from the existing explicit documentation save. These safeguards do not cure incorrect grouping.

Relevant integration files are `app/Services/SessionSummaryReader.php`, `app/Http/Controllers/SessionSummaryController.php`, `config/session_summary.php`, `resources/views/proposal/partials/session-summary.blade.php`, `public/js/session-summary.js`, `tests/Feature/SessionSummaryTest.php` and `tools/session-summary/`.

## Model and runtime

Current candidate: official `Qwen/Qwen3-4B-GGUF`, revision `bc640142c66e1fdd12af0bd68f40445458f3869b`, quantization `Q5_K_M`, 2,889,513,184 bytes. Model SHA256: `aca596860e8cb40af6539e3f2ea40df305f42515deac56d49c08d39a02e6533f`.

Runtime: official `ggml-org/llama.cpp` Windows CPU x64 prerelease `b11067`, archive SHA256 `dac527ee750d9b21f788c28ecbc11fdac9b172097231e6540253e64dd13d24b5`. Apache 2.0 model terms, MIT runtime terms and the packaged OpenMP license are retained with the ignored installation. Provenance and reproducible setup are in `tools/session-summary/README.md` and `model_spec.py`.

The current installation is ignored `storage/ai/summary/qwen3-4b`. The earlier rejected Qwen2.5 1.5B installation remains at `storage/ai/summary`; it must not be enabled. No further model downloads were performed after the single authorized larger alternative.

## Actual model evidence

All timings below use fictional notes. Qwen3 runs used four CPU threads, fixed seed 42, the official non-thinking sampling settings and a JSON grammar. These small checks are not an accuracy certification.

| Experiment | Result | Time per case | Interpretation |
| --- | --- | --- | --- |
| Qwen2.5 1.5B original subset selection | 1/6 | About 16–18 seconds | Failed eligibility and selection checks. |
| Qwen2.5 1.5B bounded prompt refinement | 0/6 | About 15–17 seconds | Still unsuitable; no enablement. |
| Qwen3 original subset-selection development | 5/6 | 28.86–31.65 seconds | Selected a negated Cebuano meeting despite a planned-only policy. |
| Qwen3 original independent holdout | 4/6 | 30.58–36.00 seconds | Selected two verbatim negated/declined meeting statements despite that same policy. Negation remained intact. |
| Qwen3 full-coverage array grammar | 0/6 | 35.76–39.86 seconds | Every output was rejected; one private diagnostic confirmed IDs duplicated across sections. |
| Qwen3 full-coverage per-ID grammar development | 3/6 | 35.51–40.75 seconds | Coverage succeeds, but semantic grouping still fails. |
| Qwen3 full-coverage per-ID independent validation | 2/4 | 39.31–42.79 seconds | Same frozen policy; two English grouping failures, no further tuning. |

The three per-ID development failures are substantive:

1. `cebuano-followup-cancelled-later`: the initially scheduled Friday meeting was placed in Follow-up notes, its later cancellation in Actions discussed, and the absence of a new date in Discussion. The student's reason was also misclassified as an action.
2. `cebuano-negated-commitments`: the statement that no additional assignment was agreed was placed in Discussion instead of Actions discussed.
3. `separate-qualifications-preserved`: an English task remained in Actions discussed while its separate optional/no-grade-impact qualification was placed in Discussion.

The two independent validation failures are also English:

1. `action-cancelled-after-agreement`: the proposed video task and its withdrawal stayed under Actions discussed, but the explicit conclusion “No new portfolio video is required.” was incorrectly placed in Follow-up notes.
2. `uncertain-task-with-separate-qualification`: a suggested reflection task stayed under Actions discussed while the student's undecided status was placed under Concern.

All ten outputs from the final per-ID grammar retained every source unit exactly once and preserved wording, including negation. No new advice or commitment was generated. Nevertheless, five of ten examples failed the predefined section/context expectations. This is why the experiment remains disabled; text integrity alone is insufficient. The final independent validation used the same worker hash and policy as the preceding development run, and no further prompt tuning followed it.

The first six organizer cases were authored before the full-coverage experiment, then became development examples after the structural grammar correction. Four additional validation cases were written before testing that correction. Earlier failures remain failed under their original criteria; they are not retrospectively relabeled as successful organization tests.

Private evidence directory: workspace-root `.tmp/summary-ai-20260921/`:

- `worker-evaluation.json`, `worker-evaluation-zero-shot.json`
- `qwen3-development.json`, `qwen3-holdout.json`
- `qwen3-organizer-holdout.json`, `organizer-array-diagnostic.json`, `organizer-array-worker.py`
- `qwen3-organizer-development-per-id.json`, `qwen3-organizer-validation-per-id.json`

The per-ID reports record the model identity, policy version, four-thread setting, fixture name and worker source SHA256. Raw-output diagnosis was limited to one fictional example; the application worker does not expose raw native output.

## Reproduction and remaining checks

Run from the active `version 3.0/Consulta.AI` directory. Existing setup uses `storage/ai/trocr/venv/Scripts/python.exe`. Keep each invocation's work directory private and outside the model installation. The benchmark commands used were:

```powershell
& 'storage/ai/trocr/venv/Scripts/python.exe' -m unittest discover -s tools/session-summary -p test_worker.py

& 'storage/ai/trocr/venv/Scripts/python.exe' tools/session-summary/evaluate.py --runtime-directory storage/ai/summary/qwen3-4b --work-directory 'C:/Users/ggjaz/Downloads/captstone/.tmp/summary-ai-20260921/worker-jobs' --output 'C:/Users/ggjaz/Downloads/captstone/.tmp/summary-ai-20260921/qwen3-organizer-development-per-id.json' --threads 4 --examples tools/session-summary/fictional-organizer-holdout.json

& 'storage/ai/trocr/venv/Scripts/python.exe' tools/session-summary/evaluate.py --runtime-directory storage/ai/summary/qwen3-4b --work-directory 'C:/Users/ggjaz/Downloads/captstone/.tmp/summary-ai-20260921/worker-jobs' --output 'C:/Users/ggjaz/Downloads/captstone/.tmp/summary-ai-20260921/qwen3-organizer-validation-per-id.json' --threads 4 --examples tools/session-summary/fictional-organizer-validation.json
```

The 16 Python boundary tests passed. They cover malformed inputs, strict source/category mapping, omissions, duplicate keys, repeated sentences, source order, context limits, cleanup after success/failure/timeout, private subprocess environments and altered/unexpected runtime artifacts. They establish boundary behavior, not correct semantic organization.

The PHP integration passed **17 tests / 86 assertions** using isolated data and faked model processes, as verified by the root integration task. These cover source coverage, duplicate identity/order, private job cleanup and stale-permission guards. They are synthetic boundary evidence, not model-quality evidence. A browser helper exists, but no actual-model organizer browser run or usable-summary milestone is claimed here.

Keep the feature disabled and continue manual documentation. Any future model or policy change needs independent semantic validation that keeps cancellations and qualifications with the facts they modify. Preserve existing reports and choose new output filenames for any future reruns.
