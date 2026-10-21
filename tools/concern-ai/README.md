# Local concern analysis

This optional CPU worker provides category and sentiment suggestions for consultation requests. It runs two pinned Transformers checkpoints locally. Student text is supplied over process input and is never sent to an external inference service. Suggestions require human review; sentiment is not a diagnosis, an emotion classification, or a clinical risk assessment.

## Models

| Function | Checkpoint | Revision |
| --- | --- | --- |
| Zero-shot concern classification | `MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7` | `b5113eb38ab63efdd7f280f8c144ea8b13f978ce` |
| Negative / neutral / positive sentiment | `cardiffnlp/twitter-xlm-roberta-base-sentiment` | `f2f1202b1bdeb07342385c3f807f9c07cd8f5cf8` |

The default `routing-v1` classification profile compares text with five fixed English topic hypotheses. The softmax of their entailment logits produces relative category scores. These scores are not calibrated probabilities that a category is institutionally correct. The sentiment model was developed from Twitter data; its original sentiment fine-tuning languages do not include Filipino or Cebuano. Cross-language use and code switching need a representative, independently labeled evaluation.

Neither model is trained or fine-tuned on CONSULTA.AI student records. Routing, escalation, faculty assignment, and final category or priority decisions remain outside this worker.

### Classification profiles

`CONCERN_AI_PROFILE` selects the worker contract. `routing-v1` remains the default. The candidate `semantic-v1` compares Academic, Attendance, Behavioral, Advising, Performance, Welfare, Referral and Other concerns with the same pinned classification checkpoint. Its evaluation is separate from the five-category results below; it is not enabled by default.

The candidate response separates a semantic label from an operational review category:

| Semantic label | Review category |
| --- | --- |
| Academic, Attendance, Performance | Subject consultation, only with the Student's current verified enrolled subject linked to the request. |
| Advising | Academic advising. |
| Other | General consultation. |
| Welfare | Student welfare displayed for staff referral review; cannot populate an academic correction. |
| Behavioral, Referral | Manual category or referral decision required. |

Inactive categories, ambiguous current terms, weak scores and truncated inputs prevent automatic form population. The existing policy-exception category remains available for manual review. Neither profile changes record ownership, routing or access. A separate reviewed save remains required.

Priority labels use Low, Moderate, High and Urgent. The API retains stored `Normal` in `priority.label` and provides `Moderate` in `priority.display_label`; forms and filters continue to submit the stored value. The provisional score weights are unchanged.

## Installation

Use the application's existing isolated TrOCR environment if it has been installed:

```powershell
& './storage/ai/trocr/venv/Scripts/python.exe' tools/concern-ai/download_models.py --model-directory storage/ai/concern
```

The tested environment is Python 3.13, PyTorch `2.8.0+cpu`, Transformers `4.57.1`, safetensors `0.8.0` and SentencePiece `0.2.1`. The complete tested dependency list is [the local runtime lock](../trocr/requirements-lock.txt). No dependencies are changed when this environment is reused. A separate environment can use that lock and the official PyTorch CPU package index; configure the application to use its Python executable.

After setup and installation checks pass, set `CONCERN_AI_ENABLED=true` in the local ignored `.env`. The defaults use `storage/ai/trocr/venv` and `storage/ai/concern`. Override `CONCERN_AI_PYTHON` or `CONCERN_AI_MODEL_DIRECTORY` for a separately prepared runtime. Clear cached application configuration when applicable and restart the local server. The integration limits one inference process per application storage directory and stops it after 120 seconds.

Setup downloads about 1.7 GB of public checkpoint assets. Allow at least 3 GB of free disk space for the original sentiment weights and their safetensors conversion, plus installed dependencies. Inference loads the models sequentially to limit memory use. Other platforms and constrained machines need their own resource checks.

Run setup while concern analysis is disabled and no inference is active. The runtime deliberately rejects a model directory containing an incomplete setup artifact.

`download_models.py` is an explicit installation command and is never called by the application worker. Every source file is checked against the fixed upstream Git object or LFS SHA-256 in `model_spec.py`. The mDeBERTa checkpoint supplies safetensors directly. Cardiff's pinned repository supplies only PyTorch weights: setup verifies their SHA-256, uses PyTorch's restricted `weights_only=True` loader without custom globals, and writes safetensors. Runtime loading never uses pickle or `pytorch_model.bin`.

The converted sentiment artifact also has a fixed size and SHA-256 in source. Setup and runtime both verify it; a different conversion output fails explicitly rather than silently changing the checkpoint.

Installed assets, the original conversion input, manifest, and evaluation results live under ignored `storage/ai/concern`. Model weights are not redistributed in the source repository. The classification checkpoint includes an MIT license; the sentiment card at the pinned revision does not state a separate weight license. Review that upstream licensing status before redistributing or commercially packaging those weights.

## Process contract

```text
python tools/concern-ai/worker.py --model-directory storage/ai/concern --threads 2 --profile routing-v1
```

Standard input is one UTF-8 JSON object with exactly `title` and `description` string fields. The title may contain up to 180 characters; the nonempty description may contain up to 5,000 characters. Input is capped at 32,768 bytes, duplicate keys and invalid control characters are rejected, and each model receives at most 512 tokens. A successful response explicitly indicates whether token truncation occurred.

Standard output is one JSON object containing:

- `engine`: `local_transformers`.
- `profile`: `routing-v1` or `semantic-v1`, matching the configured profile.
- `classification`: for `routing-v1`, `category_code`, winning `score`, and all five normalized `scores` (`subject_consultation`, `academic_advising`, `policy_exception`, `student_welfare`, `general_consultation`). For `semantic-v1`, `semantic_label`, winning `score`, and all eight normalized scores (`academic`, `attendance`, `behavioral`, `advising`, `performance`, `welfare`, `referral`, `other`).
- `sentiment`: `label`, winning `score`, and normalized `negative`, `neutral`, `positive` scores.
- `truncated`: boolean.
- `models`: the pinned `id` and `revision` of both checkpoints.

Failures exit with status 1 and a generic JSON error on standard error. Exceptions, student text and environment credentials are not printed. The PHP integration owns the request timeout, process lock, authorization, rate limits and review workflow.

The reader rejects a mismatched profile or malformed score set. An older response without a profile is accepted only for `routing-v1`. The application returns semantic suggestions separately as `semantic_category` and validates their operational mapping before allowing form population. Faculty-authored text still runs through the worker, but the application omits its sentiment result and excludes it from priority scoring.

The worker enforces offline mode, disables telemetry and remote code, passes no model-service token, uses `local_files_only=True`, and loads safetensors only. Before inference it verifies the model manifest, every file's size and SHA-256, the exact checkpoint identities and the pinned source hashes. Model directories containing extra executable code, alternate weights, missing files or symlinks are rejected.

## Verification

Boundary tests run without model weights:

```powershell
Push-Location tools/concern-ai
& '../../storage/ai/trocr/venv/Scripts/python.exe' -m unittest -v test_worker.py
Pop-Location
```

Actual model evaluation uses fictional examples only:

```powershell
& './storage/ai/trocr/venv/Scripts/python.exe' tools/concern-ai/evaluate.py --model-directory storage/ai/concern --output storage/ai/concern/evaluation.json
& './storage/ai/trocr/venv/Scripts/python.exe' tools/concern-ai/evaluate.py --model-directory storage/ai/concern --set holdout --output storage/ai/concern/holdout.json
```

The development examples guide wording and regression checks; they are not an independent test set. Sample-level results do not establish production accuracy, language parity, or safe automatic decision-making. Ambiguous sentiment, multiple simultaneous concerns, negation, unrelated text, and truncated submissions all need human review.

### Local evaluation, September 21, 2026

Twenty-three input, checksum/provenance, offline-setting, token-boundary and error-redaction tests passed. Actual offline CPU evaluation used fictional English, Filipino and Cebuano concerns. No expected label is substituted into inference.

| Fixture | Category matches | Sentiment matches |
| --- | --- | --- |
| 12 development examples used while refining hypotheses | 12 / 12 | 8 / 12 |
| 9 additional examples held aside until hypotheses were frozen | 6 / 8 in-domain examples; the unrelated example produced a weak score | 7 / 9 |

The additional examples exposed two category errors: an English request with explicit negation and a Cebuano bullying concern. The latter was incorrectly assigned to subject consultation with a relative score of 0.687. A separate Cebuano distress example was assigned positive sentiment at a weak 0.354 score. These are observed limitations, particularly for Cebuano welfare concerns, and require human correction. The labels are development expectations, not a clinician-reviewed or institutionally approved benchmark.

The current category threshold is 0.75 with a 0.20 margin. It was raised after inspecting the held-aside results: the earlier 0.65 threshold would permit the incorrect 0.687 suggestion. This is a post-evaluation adjustment, not independently validated accuracy. Stronger abstention reduces usable suggestions but does not repair the underlying misclassification. Sentiment must not dismiss welfare concerns or reduce established urgency. The measured short-input processes took approximately 13–22 seconds on this machine, including model file verification and loading. A maximum-length input (180 title characters and 5,000 description characters) completed in 23.06 seconds and correctly returned `truncated: true`.

### Eight-category candidate evaluation, October 20, 2026

`semantic-v1` did **not** meet its preregistered acceptance criteria and remains outside the default configuration. The hypotheses and thresholds were frozen before running 36 new fictional concerns. All outputs were frozen before scoring; no expected labels entered inference and no threshold or hypothesis was retuned afterward.

| Measure | Observed result |
| --- | --- |
| Clear category matches | 15/24 (62.5%); required at least 18/24. |
| English / Filipino / Cebuano | 7/8, 4/8, 4/8; required at least 5/8 per language. |
| Macro F1 | 0.574; required at least 0.70. |
| Correct usable clear suggestions | 3/3, with only 12.5% coverage; fewer than the required six usable examples. |
| Mixed concerns requiring manual review | All 6 abstained. |
| Usable academic shortcuts for protected concern examples | 0. |
| Faculty-authored examples | All 6 omitted Student sentiment and its priority contribution in the real application service; category matches were 4/6. |

All three clear Welfare examples were classified as Referral. They remained subject to staff review, but this is still a category error under the frozen labels. Application restrictions reduced unsafe form population; they did not correct the model's semantic mistakes.

The 36 actual model processes completed in 644.688 seconds, taking 17.486–18.692 seconds each. Each process passed owned-job cleanup. A preliminary 4 GiB test cap was insufficient during second-model loading; the unchanged diagnostic succeeded under a 6 GiB cap with approximately 5.01 GiB peak process commit. The complete evaluation then used that 6 GiB cap. No application memory configuration or model weights changed.

The application projection used the frozen actual outputs through a simulated process transport and the real reader/service, with isolated fictional records. It passed all 36 cases without analysis record writes; it is separate from actual inference and browser acceptance. These small developer-labeled examples do not establish institutional or general multilingual accuracy. New independently reviewed evaluation data is needed before another candidate can be accepted.

## Primary references

- [Pinned mDeBERTa model card](https://huggingface.co/MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7/blob/b5113eb38ab63efdd7f280f8c144ea8b13f978ce/README.md).
- [Pinned Cardiff sentiment model card](https://huggingface.co/cardiffnlp/twitter-xlm-roberta-base-sentiment/blob/f2f1202b1bdeb07342385c3f807f9c07cd8f5cf8/README.md).
- [XLM-T paper](https://aclanthology.org/2022.lrec-1.27/).
- [Transformers zero-shot classification implementation](https://github.com/huggingface/transformers/blob/v4.57.1/src/transformers/pipelines/zero_shot_classification.py).
- [PyTorch restricted weight loading](https://docs.pytorch.org/docs/stable/notes/serialization.html#torch-load-with-weights-only-true).
