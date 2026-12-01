# Isolated XLM-R faculty-attention priority experiment

November 1, 2026 (Asia/Manila). Status: training, validation-only selection, one final evaluation per cohort and independent reconciliation complete. Application integration was not performed and remains subject to review.

## Scope and meaning

**AI-assisted text-based faculty attention priority: Low, Moderate, or High.** Input is original public student post text only. Label IDs are 0=Low, 1=Moderate, 2=High. Urgent remains a separate escalation/human-reviewed state outside this classifier. No clinical, counseling or safety-risk accuracy is claimed.

This is a new classifier using [`FacebookAI/xlm-roberta-base`](https://huggingface.co/FacebookAI/xlm-roberta-base), resolved revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`. It uses new LoRA attention adapters and a newly initialized three-class head. The base encoder weights remain frozen. This is parameter-efficient training, not full-parameter fine-tuning. Cardiff sentiment, production workers, `model_spec.py`, Laravel, database/configuration and application priority behavior remain unchanged.

## External cleanup and frozen data

UPenn record 973 was excluded because its Low text/hash matched Stanford test record 22,504. Current external evaluation has **3,496 records: Low 2,825, Moderate 621, High 50**. There are seven total UPenn exclusions: five matches to any clean Stanford split and two own-conflict records. All nine raw cross-source shared texts remain traceable in the overlap report. Texts found only in excluded Stanford conflict groups are absent from the clean splits. External evaluation is completely exact-text/hash-disjoint from Stanford training, validation and test.

Stanford splits were not regenerated: training 23,458 (17,235 / 4,237 / 1,986); validation 2,933 (2,155 / 530 / 248); test 2,932 (2,154 / 530 / 248), with classes ordered Low/Moderate/High. The raw Stanford 29,604 rows and conflict-excluded 281 rows remain unchanged. All 147 retained consistent duplicate groups stay together in training; validation/test contain unique exact texts. Raw source files remain unchanged under ignored `.tmp/priority-dataset/`. Earlier audit/preparation reports retain their historical review states; current protected artifacts and hashes are in schema-2 `preparation.json` and `external-cleanup.json`.

The adopted operational preprocessing rule is Low for 1 ≤ urgency ≤ 3, Moderate for 3 < urgency ≤ 5, High for 5 < urgency ≤ 7. Thus 3.5 maps to Moderate and 5.5 to High. Original urgency values remain intact. This is a CONSULTA.AI experiment decision preserving ordering and matching the reported 2026 raw Stanford totals, not a claim that the Stanford authors explicitly documented those half-point boundaries.

| Frozen input artifact | SHA-256 |
| --- | --- |
| `stanford.test.csv` | `080a67705d4e7392204dcddf5161e0d7fca293732d713c5983c0f88a1e2ae61c` |
| `stanford.train.csv` | `59a33050f40b67f9d081402eea499872c474058a18f257c332c36cc199761dc0` |
| `stanford.validation.csv` | `d5230ec0381758e1bf68441ad2bfbaaa925f7b64891da71f3c079e6ce08736e2` |
| `upenn.external-evaluation.csv` | `aaa96d862246f2b810cce4a42f4fdb91f31bf49b9b4e93488632e37272ca8711` |

## Hardware, software and smoke

CUDA on **NVIDIA GeForce RTX 2050**, 4 GB VRAM, driver 592.00, CUDA runtime 12.8; Intel Core i5-11400H, 6 cores / 12 logical processors; approximately 24 GB RAM. Python **3.13.7**, PyTorch **2.8.0+cu128**, Transformers **4.57.1**, PEFT **0.17.1**, Accelerate **1.10.1**, Tokenizers **0.22.2**. Full resolved packages are in `requirements-resolved.txt`. Dependencies are installed only in the ignored experimental environment.

The real CUDA smoke run passed on 12 training-only examples covering IDs 0/1/2: tokenizer/base loading, finite baseline/weighted losses, backward parameter updates, safetensors checkpoint writing, reload and metrics/predictions. Its losses were 1.065177, 2.224356, 1.253974. Its scores are plumbing checks, not quality evidence. Full variants started fresh from the pinned base, never from the smoke checkpoint. The capacity probe passed batch size 8 on longest training examples at the chosen length.

Offline phases use local pretrained files and an audit hook rejecting network connections, SQLite connections and protected application/storage file access. Neither MySQL nor SQLite was accessed, and no private application record was a model input.

## Token lengths and truncation

Counts include special tokens, without truncation; percentiles linearly interpolate `(n−1)q`.

| Population | N | Median | p90 | p95 | p99 | Maximum |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| All clean Stanford | 29323 | 60.00 | 182.00 | 251.00 | 508.00 | 1095 |
| train | 23458 | 60.00 | 182.00 | 251.00 | 503.43 | 1095 |
| validation | 2933 | 58.00 | 186.00 | 254.20 | 531.16 | 840 |
| test | 2932 | 60.00 | 183.00 | 243.45 | 514.69 | 891 |

| Token limit | Training truncated | Training % | All clean Stanford truncated | All clean Stanford % |
| --- | ---: | ---: | ---: | ---: |
| 128 | 4518 | 19.259954% | 5605 | 19.114688% |
| 256 | 1116 | 4.757439% | 1396 | 4.760768% |
| 384 | 440 | 1.875693% | 563 | 1.919995% |
| 512 | 216 | 0.920795% | 283 | 0.965113% |

**Max length 256** was selected as the smallest candidate truncating no more than 5% of training examples, capped at 512. Validation/test length summaries are descriptive; neither their labels nor their length statistics chose the limit. Original text remains intact in source/derived data; tokenizer truncation is right-side and every prediction records its full token length and truncation flag.

- stanford-test: 134 / 2932 inputs truncated at 256 tokens.
- upenn-external: 469 / 3496 inputs truncated at 256 tokens.

## Fixed training settings

- Seed **20261101**; **2 epochs per variant**; batch size **8**; gradient accumulation **2**; effective batch **16**, except the last incomplete group.
- **AdamW**, learning rate **0.0002**, weight decay **0.01**, linear decay with 10% warmup optimizer steps, gradient clipping norm 1.0.
- CUDA fp16 autocast/GradScaler; activation checkpointing, `use_reentrant=False`; dynamic padding to multiples of eight, maximum 256 tokens.
- LoRA query/value projections: rank 8, alpha 16, dropout 0.1; new trainable classifier head. **887,811 trainable / 278,933,766 total parameters**. Same initialization seed, epoch order, architecture and settings in both variants.
- Variant A: standard cross-entropy. Variant B: class-weighted cross-entropy, weights **0.4536891983 / 1.8454881599 / 3.9372272575** for Low/Moderate/High.
- Weights use **training only**, `N/(3*n_class)`, counts 17,235 / 4,237 / 1,986. Weighted per-example losses are summed and divided by actual effective-batch record count; training-frequency-weighted mean weight is one. No validation, test or UPenn counts enter weights.

Baseline elapsed 1240.76 seconds; weighted elapsed 1238.80 seconds. Baseline attempted/completed/skipped optimizer updates: 2934 / 2931 / 3; weighted: 2934 / 2930 / 4.

## Validation history and selected model

| Variant | Epoch | Training loss | Validation Macro F1 | High precision | High recall | High F1 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| baseline | 1 | 0.530476 | 0.625546 | 0.545918 | 0.431452 | 0.481982 |
| baseline | 2 | 0.419357 | 0.664087 | 0.593909 | 0.471774 | 0.525843 |
| weighted | 1 | 0.826908 | 0.640761 | 0.475694 | 0.552419 | 0.511194 |
| weighted | 2 | 0.675783 | 0.649379 | 0.505119 | 0.596774 | 0.547135 |

Selected variant: **baseline**, epoch **2**, validation Macro-F1 **0.664087**. Selection was solely highest validation Macro-F1 across epochs and variants; exact ties prefer baseline then earlier epoch. Stanford test and UPenn scores were unavailable at selection, and UPenn was never used for tuning. Selection was persisted before the final-evaluation start marker. No model/hyperparameter/threshold changes followed test evaluation.

## Evaluation metrics

All values are fractions, not percentages. Macro averages always include all three classes. Undefined class precision/recall/F1 are zero. Final scores below are from the selected checkpoint only; the other variant was not evaluated on Stanford test or UPenn.

| Evaluation | N | Accuracy | Macro precision | Macro recall | Macro F1 | Weighted F1 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Baseline validation (best epoch) | 2,933 | 0.827821 | 0.686847 | 0.646563 | 0.664087 | 0.822247 |
| Weighted validation (best epoch) | 2,933 | 0.779066 | 0.631433 | 0.681234 | 0.649379 | 0.795334 |
| Selected: Stanford test | 2,932 | 0.842428 | 0.716021 | 0.676265 | 0.694125 | 0.836736 |
| Selected: UPenn external | 3,496 | 0.754005 | 0.457265 | 0.494765 | 0.454609 | 0.793999 |

| Evaluation | Class | Precision | Recall | F1 | Support | Predicted |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| Baseline validation (best epoch) | Low | 0.908400 | 0.943387 | 0.925563 | 2155 | 2238 |
| Baseline validation (best epoch) | Moderate | 0.558233 | 0.524528 | 0.540856 | 530 | 498 |
| Baseline validation (best epoch) | High | 0.593909 | 0.471774 | 0.525843 | 248 | 197 |
| Weighted validation (best epoch) | Low | 0.953806 | 0.843155 | 0.895074 | 2155 | 1905 |
| Weighted validation (best epoch) | Moderate | 0.435374 | 0.603774 | 0.505929 | 530 | 735 |
| Weighted validation (best epoch) | High | 0.505119 | 0.596774 | 0.547135 | 248 | 293 |
| Selected: Stanford test | Low | 0.911477 | 0.951253 | 0.930940 | 2154 | 2248 |
| Selected: Stanford test | Moderate | 0.610994 | 0.545283 | 0.576271 | 530 | 473 |
| Selected: Stanford test | High | 0.625592 | 0.532258 | 0.575163 | 248 | 211 |
| Selected: UPenn external | Low | 0.964389 | 0.824425 | 0.888931 | 2825 | 2415 |
| Selected: UPenn external | Moderate | 0.376263 | 0.479871 | 0.421798 | 621 | 792 |
| Selected: UPenn external | High | 0.031142 | 0.180000 | 0.053097 | 50 | 289 |

The `Predicted` column is the prediction distribution and may differ substantially from true support. High precision, recall and F1 are reported explicitly to expose the imbalance tradeoff rather than relying on accuracy.

### Baseline selected-epoch validation confusion matrix

| Actual / predicted | Low | Moderate | High |
| --- | ---: | ---: | ---: |
| Low | 2033 | 114 | 8 |
| Moderate | 180 | 278 | 72 |
| High | 25 | 106 | 117 |

### Weighted selected-epoch validation confusion matrix

| Actual / predicted | Low | Moderate | High |
| --- | ---: | ---: | ---: |
| Low | 1817 | 318 | 20 |
| Moderate | 85 | 320 | 125 |
| High | 3 | 97 | 148 |

### Selected model: Stanford held-out test confusion matrix

| Actual / predicted | Low | Moderate | High |
| --- | ---: | ---: | ---: |
| Low | 2049 | 87 | 18 |
| Moderate | 180 | 289 | 61 |
| High | 19 | 97 | 132 |

### Selected model: fully protected UPenn external confusion matrix

| Actual / predicted | Low | Moderate | High |
| --- | ---: | ---: | ---: |
| Low | 2329 | 460 | 36 |
| Moderate | 79 | 298 | 244 |
| High | 7 | 34 | 9 |

Rows are actual classes; columns are predictions, Low/Moderate/High. Full metrics, prediction probabilities, supports, source references and truncation flags are in the JSON/CSV artifacts. Final evaluation ran once per cohort, after selection; independent reconciliation recomputed metrics from those saved predictions without another model pass.

## Files changed and artifacts

Added source files only under `tools/concern-ai/priority-experiment/`: `protect_external.py`, `metrics.py`, `train_priority.py`, `requirements-training.txt`, `test_training.py`, `verify_experiment.py`, `report_experiment.py`, `TRAINING_REPORT.md`. Updated `README.md`. Earlier audit/preparation source files remain unchanged; no Laravel, model specification, current priority or production-worker change was made.

Ignored data changes: protected UPenn derived/excluded/external CSVs, overlap detail and preparation manifest were updated, with the earlier artifacts archived under `before-all-splits-protection/`. All Stanford split bytes stayed fixed.

Ignored `.tmp/priority-model-experiment/` contains:

- Separate environment/cache and pinned pretrained safetensors/tokenizer files with `pretrained-manifest.json`.
- `training-manifest.json`, resolved dependencies, smoke checkpoint/results, token-length analysis and capacity evidence.
- `baseline/` and `weighted/`: epoch histories, validation metrics/confusion matrices/predictions, selected epoch metadata and best adapter/head checkpoints.
- `selected-model.json`: validation-only choice and rationale.
- `stanford-test.*` and `upenn-external.*`: final metrics, confusion matrices and predictions with source references.
- Final-evaluation start/completion markers, complete console logs, `verified-experiment.json` and preservation evidence.

| Adapter/head checkpoint | SHA-256 |
| --- | --- |
| `baseline\best-checkpoint\adapter_model.safetensors` | `293c824fd51146b3a57757ec6272082446383ab787a573fcb75e2793ce915047` |
| `smoke\checkpoint\adapter_model.safetensors` | `3fe09fef3aad2e700d7e1fad483a2d533d727df77322ef7318bafa0fe2e68128` |
| `weighted\best-checkpoint\adapter_model.safetensors` | `5c90b376d444c05d1e295daba18823ed33f8263fb3d30dd9ba2ddfe1181e0418` |

Model weights are not committed. The new classifier checkpoint is an adapter/head paired with the pinned base; it is not a replacement for the sentiment model.

## Exact commands and checks

Commands below were run from the project root. PowerShell `*>` saved logs under ignored experimental storage and checked each exit code. The supervisor ran weighted training, selection and evaluation sequentially after baseline completion.

```powershell
py -3.13 -B tools/concern-ai/priority-experiment/protect_external.py
py -3.13 -m venv .tmp/priority-model-experiment/venv
$priorityPython = './.tmp/priority-model-experiment/venv/Scripts/python.exe'
& $priorityPython -m pip install --disable-pip-version-check --no-input --cache-dir .tmp/priority-model-experiment/pip-cache torch==2.8.0 --index-url https://download.pytorch.org/whl/cu128
& $priorityPython -m pip install --disable-pip-version-check --no-input --cache-dir .tmp/priority-model-experiment/pip-cache -r tools/concern-ai/priority-experiment/requirements-training.txt
& $priorityPython -m pip freeze
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py download
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py smoke
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py lengths
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py capacity
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py train --variant baseline
& $priorityPython -B .tmp/priority-model-experiment/complete_experiment.py
# The sequential supervisor executed these phases with the same environment:
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py train --variant weighted
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py select
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py evaluate
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment -p test_training.py -v
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment -p 'test_*.py' -v
py -3.13 -B tools/concern-ai/priority-experiment/verify_experiment.py
py -3.13 -B tools/concern-ai/priority-experiment/report_experiment.py
```

Read-only `nvidia-smi`, CIM hardware/free-space queries and `Get-FileHash` checks supplied hardware/preservation evidence. A public Hugging Face model API request resolved the pinned revision; only that model's public assets were downloaded.

**42 tests passed**, zero failures/skips: 22 audit, 15 preparation and five training-contract tests. Training-contract tests cover asymmetric metrics/zero predictions, training-only weights, validation-only selection and all-Stanford-split external exclusion with frozen split preservation. The older audit tests needed outside-sandbox temporary-directory access on Windows; fixtures remained disposable CSVs under `.tmp/`. Independent final verification reconciled every prediction reference/probability/decision, confusion matrices, all aggregate/per-class metrics, cohort hashes, weight derivation and validation-only selection. **All 204 protected existing files and all pretrained base files retained their hashes.**

## Errors, limits and integration decision

No full-training or final-evaluation exception occurred. Initial environment creation/read-only hardware checks required approved outside-sandbox execution. The large PyTorch download resumed after an interrupted transfer. The newly initialized classification-head warning was expected. GradScaler skipped the updates counted above to avoid unsafe mixed-precision steps; no nonfinite loss was accepted. PyTorch reported nondeterministic memory-efficient attention backward under `warn_only=True`, so a fixed seed does not promise bitwise replay across runs/hardware.

The observed external High-class result is a substantial generalization failure: **0.031142 precision, 0.180000 recall, F1 0.053097**. Only 9 / 50 actual High records were found; 41 were missed. There were 280 false High predictions, including 244 actual Moderate records. UPenn accuracy 0.754005 is also below its always-Low reference accuracy 0.808066, calculated directly from class support rather than an additional model evaluation. The weighted model was not tried on external data after observing this failure.

UPenn truncation is 13.415332% at the fixed length, higher than the training truncation rate. This is a descriptive limitation, not an established explanation for the transfer failure; no length or threshold was changed after evaluation.

Results cover English educational forum urgency mapped into this experiment's operational attention classes. They do not establish performance on CONSULTA.AI consultation records, Filipino/Cebuano text, counseling needs, safety risk or the separate Urgent state. Exact-text isolation does not establish semantic/near-duplicate, student-level or pretraining-corpus independence. Only one fixed seed and two LoRA epochs per variant were studied; full-parameter tuning and repeated-seed uncertainty were not evaluated. UPenn has only 50 High records and a much lower High prevalence, so High precision/recall and prediction counts require particular care. Probabilities were not calibrated, and no test-derived threshold was selected.

**The evidence supports a research candidate, not application integration.** Representative institution-specific, language-aware evaluation and an agreed faculty-attention acceptance threshold are still needed. Review the observed High false negatives and false positives before considering any integration. No further tuning or integration was performed after evaluation; stop here for review.
