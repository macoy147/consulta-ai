# Local concern analysis

This optional CPU worker provides category and sentiment suggestions for consultation requests. It runs two pinned Transformers checkpoints locally. Student text is supplied over process input and is never sent to an external inference service. Suggestions require human review; sentiment is not a diagnosis, an emotion classification, or a clinical risk assessment.

## Models

| Function | Checkpoint | Revision |
| --- | --- | --- |
| Five-category zero-shot classification | `MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7` | `b5113eb38ab63efdd7f280f8c144ea8b13f978ce` |
| Negative / neutral / positive sentiment | `cardiffnlp/twitter-xlm-roberta-base-sentiment` | `f2f1202b1bdeb07342385c3f807f9c07cd8f5cf8` |

The classification model compares text with five fixed English topic hypotheses. The softmax of their entailment logits produces relative category scores. These scores are not calibrated probabilities that a category is institutionally correct. The sentiment model was developed from Twitter data; its original sentiment fine-tuning languages do not include Filipino or Cebuano. Cross-language use and code switching need a representative, independently labeled evaluation.

Neither model is trained or fine-tuned on CONSULTA.AI student records. Routing, escalation, faculty assignment, and final category or priority decisions remain outside this worker.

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
python tools/concern-ai/worker.py --model-directory storage/ai/concern --threads 2
```

Standard input is one UTF-8 JSON object with exactly `title` and `description` string fields. The title may contain up to 180 characters; the nonempty description may contain up to 5,000 characters. Input is capped at 32,768 bytes, duplicate keys and invalid control characters are rejected, and each model receives at most 512 tokens. A successful response explicitly indicates whether token truncation occurred.

Standard output is one JSON object containing:

- `engine`: `local_transformers`.
- `classification`: `category_code`, winning `score`, and all five normalized `scores` (`subject_consultation`, `academic_advising`, `policy_exception`, `student_welfare`, `general_consultation`).
- `sentiment`: `label`, winning `score`, and normalized `negative`, `neutral`, `positive` scores.
- `truncated`: boolean.
- `models`: the pinned `id` and `revision` of both checkpoints.

Failures exit with status 1 and a generic JSON error on standard error. Exceptions, student text and environment credentials are not printed. The PHP integration owns the request timeout, process lock, authorization, rate limits and review workflow.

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

## Primary references

- [Pinned mDeBERTa model card](https://huggingface.co/MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7/blob/b5113eb38ab63efdd7f280f8c144ea8b13f978ce/README.md).
- [Pinned Cardiff sentiment model card](https://huggingface.co/cardiffnlp/twitter-xlm-roberta-base-sentiment/blob/f2f1202b1bdeb07342385c3f807f9c07cd8f5cf8/README.md).
- [XLM-T paper](https://aclanthology.org/2022.lrec-1.27/).
- [Transformers zero-shot classification implementation](https://github.com/huggingface/transformers/blob/v4.57.1/src/transformers/pipelines/zero_shot_classification.py).
- [PyTorch restricted weight loading](https://docs.pytorch.org/docs/stable/notes/serialization.html#torch-load-with-weights-only-true).
