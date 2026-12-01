# Phase 2 calibration review package

Status: **human review pending; no model inference performed**. Prepared November 12, 2026, Asia/Manila.

## Deliverable and counts

Review workbook: `.tmp/priority-model-v2/phase2-hybrid/outputs/phase2-calibration-20261112/CONSULTA_AI_PHASE2_CAL90_HUMAN_REVIEW.xlsx`. Start on Human review, use Rubric for definitions, and consult AI proposals only after an independent label judgment. All source text is fictional and original rows are preserved for review. Human final labels, escalation decisions, reviewer aliases, dates, rationales and novelty confirmations are blank. All review statuses are Pending.

| Draft priority | English | Cebuano-English | Taglish | Total |
|---|---:|---:|---:|---:|
| Low | 10 | 10 | 10 | 30 |
| Moderate | 10 | 10 | 10 | 30 |
| High | 10 | 10 | 10 | 30 |
| Total | 30 | 30 | 30 | 90 |

These are AI-proposed drafting classes, not approved human labels. **Human-approved: 0. Pending or incomplete: 90.** No calibration metrics or target result exists. Reviewers must preserve their own labels even if final balance changes.

Ninety unique case IDs and draft scenario-family IDs. Zero internal exact or normalized text duplicates. These checks do not establish semantic independence. The authoring assistant has prior project/DEV60 context; the cases were newly authored without opening or transforming old source records, but independent generation lineage and family exclusion are not proven. Human review must confirm novelty, language naturalness, evidence sufficiency and label semantics. No protected-source semantic comparison is claimed. No protected final-test text was opened.

The review row order is deterministically shuffled with seed20261112, solely for presentation. Proposed labels are separate from human fields. Possible Urgent remains a separate human escalation field, never a fourth priority class.

## Gate and verification

The gate returned expected exit code2: **0 complete approvals / 90 pending**, `calibration_inference_authorized_by_data_gate=false`. An Approved status alone is insufficient. It requires a valid human Low/Moderate/High label, explicit escalation decision, reviewer alias, valid review date, rationale, novelty confirmation and unchanged source text/language/group. It verifies the original candidate artifact hash. It never falls back to proposed labels or cached spreadsheet formulas. This gate does not itself call a model or authorize application integration.

Two in-memory synthetic unit tests passed, including incomplete human fields, invalid Urgent model label, invalid date and changed concern refusal. The workbook's temporary in-memory completeness fixture was restored before export; all human fields remain blank. Three sheets were visually inspected through five rendered ranges. Native XLSX checks verified four validation ranges, row11/column3 freeze panes and no cached cell errors. The Artifact Tool formula scan matched zero errors. Native Excel was not opened and no Excel GUI acceptance is claimed.

No Ollama server/model was started; no cloud/paid inference, training, calibration scoring, DEV60 inference or tuning, Stanford/UPenn/FT reuse, final testing, application/database or production-configuration action occurred. Existing Qwen4B, Qwen8B, D3 and older experiment files were not modified. The authorized future eleven-field extraction and deterministic rule order are preserved as a specification only in `rule-specification.json`; no extraction prompt or runtime was calibrated at this stage.

## Files added

Source/documentation under `tools/concern-ai/priority-model-v2/phase2-hybrid`: README.md, rule-specification.json, prepare_candidates.py, review_gate.py, test_review_gate.py, build_review.mjs and this report. No existing source file was edited. A local dependency junction points to the bundled Artifact Tool; dependency directories were not changed.

Ignored package files include draft-scenarios.txt, candidates.jsonl, draft-manifest.json, the single review workbook, review-row-order.json, review-gate-result.json, native/formula/render verification evidence and completion-manifest.json. The generated workbook is inside the ignored experiment storage, not application storage.

## Commands executed

```powershell
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid/prepare_candidates.py
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B -m unittest discover -s tools/concern-ai/priority-model-v2/phase2-hybrid -p test_review_gate.py
& C:/Users/Carl/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node.exe C:/Users/Carl/.codex/plugins/cache/openai-primary-runtime/spreadsheets/26.1111.10930/skills/spreadsheets/container_tools/mark_artifact_operation_started.mjs --operation-kind create --expected-output-count 1 --output-format xlsx
& C:/Users/Carl/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node.exe tools/concern-ai/priority-model-v2/phase2-hybrid/build_review.mjs
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid/review_gate.py .tmp/priority-model-v2/phase2-hybrid/outputs/phase2-calibration-20261112/CONSULTA_AI_PHASE2_CAL90_HUMAN_REVIEW.xlsx .tmp/priority-model-v2/phase2-hybrid/candidates.jsonl
```

The review gate was executed through a capturing wrapper and its expected refusal saved without alteration. Standard-library XML/ZIP checks independently inspected the saved XLSX; no application tests ran.

## SHA-256

- Review workbook: `ecb276b519217e8800fa0725990ec29cf94297dc9b370285c58e590b0a1f44e0`
- Original candidate JSONL: `ed71829ea750c5efeecd52f70af8e36177087b72c48d1d4d41e47e77b79f17df`
- Authored scenario draft: `63ad478b6675e0b653acc57a3fa36b5b18bb907847694393f25cc7b12b7539e0`
- User Phase 2 request: `ee3fae7965e3ac577d764ce26e108a658ffa070457e9b3892b17e86f1fcca98a`

Detailed artifact/source hashes are in the ignored completion manifest. Any future revised/approved cohort must be versioned and frozen with explicit human-review provenance. **Stop here for research-team review; do not begin inference automatically.**
