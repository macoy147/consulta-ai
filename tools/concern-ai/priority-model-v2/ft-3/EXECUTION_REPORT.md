# FT-3 execution report

Completed the authorized G/H continuation and one-shot final-checkpoint development comparison. No final-test evaluation or application integration was performed. Historical FT-3 review documents and all v1/FT-1/FT-2 evidence remain unchanged.

## Intake and frozen evidence

All 270 signed cases reconciled exactly by ID, original text, proposed/final priority, source group, language and escalation. Signed JSON supplies per-ID attestations; the signed workbook supplies the complete original tuple. No candidate text or label was rewritten.

The unchanged exact/normalized/transitive near-duplicate gate (0.85) and DEV60 lexical threshold (0.50) passed with zero exclusions. Comparisons covered DEV60, Stanford validation/test, UPenn, canonical public training, REV90, FT-2 public material, earlier untrained candidates and FT-3 internally. Semantic/origin approval is the qualified human attestation, not an embedding-derived proof of independence.

All 270 records received explicit guided research-team sign-off. This is not independent expert validation. The generator had prior DEV60/project context; human origin/exclusion attestations are qualified confirmations, not proof of generation lineage.

Accepted FT-3: 270 = 90 Low / 90 Moderate / 90 High; 90 English / 90 Cebuano-English / 90 Taglish; 270 unique IDs/groups. Escalation metadata: No 252 / Possible Urgent 18. Escalation never enters the three-class vocabulary.

Training corpus: accepted FT-3 270 + unchanged REV90 90 + retained FT-2 Stanford TRAINING 79 = 439 unique records, Low 155 / Moderate 160 / High 124. The 79 public operational labels are retained AI-assisted proposals, not human/expert ground truth. Original urgency values and source metadata are preserved. No full Stanford replay.

| Artifact | SHA-256 |
| --- | --- |
| `tools\concern-ai\priority-model-v2\ft-3\FROZEN_PROTOCOL.md` | `57f4a8eec00cd83d437589982761b27ae891e3fee25297a5a9166e47b6835eb2` |
| `.tmp\priority-model-v2\ft-3\frozen-protocol.json` | `292dc01d8fcfed7dd5af3cda2e2e9d8bd50f1ed922245c4cd81bcdf851c95dd0` |
| `.tmp\priority-model-v2\ft-3\freeze-seal.json` | `7b8b32ef919c2cd1f37284301737577f0016e8b622120807decfa326e67058ab` |
| `.tmp\priority-model-v2\ft-3\input\augmentation.accepted.jsonl` | `cb480078a27103b2bbef85254e46c1fbb84b7549cb174c5fb57156ee4c872102` |
| `.tmp\priority-model-v2\ft-3\input\augmentation-manifest.json` | `d7d905cc310feb661e9f85998da05a7316a2fd649c5405511e07ec43790e93b6` |
| `.tmp\priority-model-v2\ft-3\training\corpus.frozen.jsonl` | `aadb3767518efb1422fb17dfa9e7cc0ae30dd7b5e0f6cc735ed2d51aa33fb5f8` |
| `.tmp\priority-model-v2\ft-3\training\manifest.json` | `a4b68b9f7978d823a64600e8eb1f8978eca92c1d7d2126e7fb7a56a71b204b8f` |

## Training

Both variants continued from FT-2 D epoch 3: `.tmp\priority-model-v2\ft-2\runs\D\epoch-3`, adapter/classifier SHA-256 `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`. All 52 saved adapter/head tensors were checked for exact equality before training. The pretrained base is `FacebookAI/xlm-roberta-base` at `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`. This was not training from scratch; no randomly initialized classifier was used for optimization.

Base encoder frozen; existing LoRA query/value r8, alpha16, dropout0.1 and trained classifier retained. Seed20261111; AdamW LR2e-5, weight decay0.01, clip1; max256; microbatch8, accumulation2, effective16; standard cross-entropy, no loss weights/focal loss. Linear schedule, 36 warmup attempts / 360 planned attempts. CUDA fp16/GradScaler and non-reentrant activation checkpointing reuse FT-2 behavior. Scheduler advances on successful updates, as in FT-2; AMP skips are recorded without compensatory attempts.

Three sampling epochs, 120 update attempts and 1,920 replacement draws each: 360 attempts / 5,760 draws per variant. G class probabilities are 1/3 each; H probabilities are 0.30/0.30/0.40. Class is sampled first, then one record uniformly within the entire class pool. No source weighting. A single seeded random stream and frozen draw schedules preserve exact exposures.

All epochs/checkpoints and optimizer/scheduler/scaler/Python/NumPy/Torch/CUDA RNG state are retained. Only epoch3 was scored on DEV60, once per variant after both completed. One unchanged Stanford-validation diagnostic was computed per final checkpoint. No early stopping, extra variants or post-score adjustment.

### G training

Environment: `{"python": "3.13.7", "device": "cuda", "gpu": "NVIDIA GeForce RTX 2050", "cuda_runtime": "12.8", "packages": {"torch": "2.8.0+cu128", "transformers": "4.57.1", "peft": "0.17.1", "accelerate": "1.10.1", "tokenizers": "0.22.2", "safetensors": "0.6.2", "numpy": "2.3.3", "huggingface-hub": "0.36.2", "sentencepiece": "0.2.1"}, "determinism": "Fixed seeds, deterministic algorithms warn_only=True; CUDA bitwise replay not guaranteed."}`.

Actual sampled classes: `{'moderate': 1952, 'low': 1871, 'high': 1937}`; sources: `{'FT3_270': 3546, 'REV90': 1211, 'FT2_public79': 1003}`; unique concerns seen: 439/439. Truncated training concerns: 0/439; maximum token length: 254.

| Epoch | Mean CE loss | Attempts cumulative | Successful cumulative | AMP skips cumulative | Adapter/classifier SHA-256 |
| --- | ---: | ---: | ---: | ---: | --- |
| 1 | 0.449793808814 | 120 | 119 | 1 | `205d2847a3108c91057ee5288e867d3312c72090883e6f74fbf484b656d40ff9` |
| 2 | 0.342517621955 | 240 | 238 | 2 | `850c10251ab2f8a4a8ad9067de2555609281b6760cb02d7107acd8f21cc3f80e` |
| 3 | 0.307389966802 | 360 | 358 | 2 | `1fda1f0debbefbbc71ec7eaf302406cabd5b512fb661b440e3164520f8d1b890` |

### H training

Environment: `{"python": "3.13.7", "device": "cuda", "gpu": "NVIDIA GeForce RTX 2050", "cuda_runtime": "12.8", "packages": {"torch": "2.8.0+cu128", "transformers": "4.57.1", "peft": "0.17.1", "accelerate": "1.10.1", "tokenizers": "0.22.2", "safetensors": "0.6.2", "numpy": "2.3.3", "huggingface-hub": "0.36.2", "sentencepiece": "0.2.1"}, "determinism": "Fixed seeds, deterministic algorithms warn_only=True; CUDA bitwise replay not guaranteed."}`.

Actual sampled classes: `{'moderate': 1780, 'low': 1699, 'high': 2281}`; sources: `{'FT3_270': 3587, 'REV90': 1241, 'FT2_public79': 932}`; unique concerns seen: 439/439. Truncated training concerns: 0/439; maximum token length: 254.

| Epoch | Mean CE loss | Attempts cumulative | Successful cumulative | AMP skips cumulative | Adapter/classifier SHA-256 |
| --- | ---: | ---: | ---: | ---: | --- |
| 1 | 0.427336183780 | 120 | 119 | 1 | `0330ec7474369cf1443689e5d77d202823f8e8220357663a6ff06a508f8d536e` |
| 2 | 0.329775371822 | 240 | 239 | 1 | `82014cac21926341db566e436e5b02a9c982536cabaea0c25840562e0f8af3de` |
| 3 | 0.284819064724 | 360 | 359 | 1 | `09af0d7b974fee4eaa16bf0274ed9f5b829b6ac2097507d706520184df24cf13` |

## Development comparison

Metrics below are development results, not untouched-final acceptance. DEV60 support: Low18 / Moderate15 / High27. Overall90% requires54/60; per-class90% requires at least17/18,14/15,25/27 correct. Full-precision metrics, predictions and source references are in the ignored JSON/CSV artifacts.

| Candidate | Accuracy | Balanced accuracy | Macro-F1 | Low recall | Moderate recall | High recall |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| D epoch 3 | 53.333333% | 57.160494% | 0.542654814244 | 61.111111% | 73.333333% | 37.037037% |
| G epoch 3 | 51.666667% | 59.506173% | 0.520833333333 | 66.666667% | 93.333333% | 18.518519% |
| H epoch 3 | 53.333333% | 61.358025% | 0.536489898990 | 72.222222% | 93.333333% | 18.518519% |

### G epoch3 complete metrics

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.857142857143 | 0.666666666667 | 0.750000000000 | 18 | 14 |
| Moderate | 0.341463414634 | 0.933333333333 | 0.500000000000 | 15 | 41 |
| High | 1.000000000000 | 0.185185185185 | 0.312500000000 | 27 | 5 |

Confusion matrix: actual rows / predicted columns, Low / Moderate / High.

```text
12  6  0
 1 14  0
 1 21  5
```

Prediction distribution: `{'Low': 14, 'Moderate': 41, 'High': 5}`.

Acceptance A (overall >=90%): **FAIL**. B (every class recall >=90%): **FAIL**. Individual recall decisions: `{'Low': False, 'Moderate': True, 'High': False}`.

Stanford-validation diagnostic: `{"records": 2900, "accuracy": 0.7796551724137931, "balanced_accuracy": 0.48844925405702694, "macro_precision": 0.6279225512544117, "macro_recall": 0.48844925405702694, "macro_f1": 0.5039992205179994, "weighted_f1": 0.7484280578476107, "per_class": {"Low": {"precision": 0.8337468982630273, "recall": 0.9460347254809949, "f1": 0.8863486480545175, "support": 2131, "predicted": 2418}, "Moderate": {"precision": 0.5045662100456622, "recall": 0.42095238095238097, "f1": 0.45898234683281414, "support": 525, "predicted": 438}, "High": {"precision": 0.5454545454545454, "recall": 0.09836065573770492, "f1": 0.16666666666666666, "support": 244, "predicted": 44}}, "confusion_matrix": [[2016, 109, 6], [290, 221, 14], [112, 108, 24]], "confusion_matrix_axes": {"rows": "actual", "columns": "predicted", "order": ["Low", "Moderate", "High"]}, "prediction_distribution": {"Low": 2418, "Moderate": 438, "High": 44}, "criteria": {"A_accuracy": false, "B_class_recall": {"Low": true, "Moderate": false, "High": false}, "B_overall": false}, "zero_division_policy": "Zero for undefined metrics; absent classes cannot pass recall criterion.", "truncated_records": 146}`.

Final checkpoint: `C:\Capstone-Project-CONSULTA.AI-version-3.0\.tmp\priority-model-v2\ft-3\runs\G\epoch-3`; adapter/classifier SHA-256 `1fda1f0debbefbbc71ec7eaf302406cabd5b512fb661b440e3164520f8d1b890`.

### H epoch3 complete metrics

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.866666666667 | 0.722222222222 | 0.787878787879 | 18 | 15 |
| Moderate | 0.350000000000 | 0.933333333333 | 0.509090909091 | 15 | 40 |
| High | 1.000000000000 | 0.185185185185 | 0.312500000000 | 27 | 5 |

Confusion matrix: actual rows / predicted columns, Low / Moderate / High.

```text
13  5  0
 1 14  0
 1 21  5
```

Prediction distribution: `{'Low': 15, 'Moderate': 40, 'High': 5}`.

Acceptance A (overall >=90%): **FAIL**. B (every class recall >=90%): **FAIL**. Individual recall decisions: `{'Low': False, 'Moderate': True, 'High': False}`.

Stanford-validation diagnostic: `{"records": 2900, "accuracy": 0.7803448275862069, "balanced_accuracy": 0.4909556949791274, "macro_precision": 0.6229869052694708, "macro_recall": 0.4909556949791274, "macro_f1": 0.5086880923927876, "weighted_f1": 0.7499820222741409, "per_class": {"Low": {"precision": 0.8349193214729003, "recall": 0.9469732519943689, "f1": 0.8874230430958663, "support": 2131, "predicted": 2417}, "Moderate": {"precision": 0.5046296296296297, "recall": 0.41523809523809524, "f1": 0.45559038662486934, "support": 525, "predicted": 432}, "High": {"precision": 0.5294117647058824, "recall": 0.11065573770491803, "f1": 0.18305084745762715, "support": 244, "predicted": 51}}, "confusion_matrix": [[2018, 107, 6], [289, 218, 18], [110, 107, 27]], "confusion_matrix_axes": {"rows": "actual", "columns": "predicted", "order": ["Low", "Moderate", "High"]}, "prediction_distribution": {"Low": 2417, "Moderate": 432, "High": 51}, "criteria": {"A_accuracy": false, "B_class_recall": {"Low": true, "Moderate": false, "High": false}, "B_overall": false}, "zero_division_policy": "Zero for undefined metrics; absent classes cannot pass recall criterion.", "truncated_records": 146}`.

Final checkpoint: `C:\Capstone-Project-CONSULTA.AI-version-3.0\.tmp\priority-model-v2\ft-3\runs\H\epoch-3`; adapter/classifier SHA-256 `09af0d7b974fee4eaa16bf0274ed9f5b829b6ac2097507d706520184df24cf13`.

## Frozen selection and stop boundary

Selected **H epoch3** under the fixed lexicographic rule. First distinguishing criterion: `DEV60_macro_f1`. Rule: DEV60_macro_f1, DEV60_high_recall, DEV60_moderate_recall, DEV60_balanced_accuracy, Stanford_validation_macro_f1, simpler_G_before_H, earlier_epoch. No threshold tuning, epoch substitution or extra variant was performed.

Selected checkpoint: `C:\Capstone-Project-CONSULTA.AI-version-3.0\.tmp\priority-model-v2\ft-3\runs\H\epoch-3`; adapter/classifier SHA-256 `09af0d7b974fee4eaa16bf0274ed9f5b829b6ac2097507d706520184df24cf13`.

The small DEV60 cohort has been reused for model selection and prior project context was available during generation. Qualified research-team origin approval and lexical gates cannot prove absence of all semantic/evaluation contamination. Guided review is not independent expert validation. CUDA efficient attention emitted a nondeterminism warning despite warn-only deterministic settings; fixed-seed bitwise replay is not guaranteed. Loader initialization warnings refer to the temporary base classifier, which is overwritten and checked against all saved D3 head tensors before any optimization. AMP skips are retained transparently. No clinical/counseling/safety-risk or validated UCLM accuracy is claimed.

Verified 48 checkpoint-file hashes and 5920 saved prediction rows. All 469 pre-intake files and 447 historical protected files match their snapshots. Six in-memory mechanics tests passed. No application/database tests, network access, database connection or production service was used.

No Stanford-test/UPenn/future-final inference was performed. Existing source files were read for hashes/leakage screening only. The future final test remains unused; application readiness is not established by development performance. Stop after this selection.

## Files and commands

Added only under `tools/concern-ai/priority-model-v2/ft-3/`: `register_signed.py`, `FROZEN_PROTOCOL.md`, `experiment.py`, `freeze_training.py`, `test_contracts.py`, `complete_report.py`, `EXECUTION_REPORT.md`. Existing FT-3 review files were preserved. Derived datasets, manifests, schedules, checkpoints, metrics and predictions stay under ignored `.tmp/priority-model-v2/ft-3/`. No v1, FT-1/FT-2, local-validation or application files were modified.

Exact experiment commands (PowerShell, repository root):

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/register_signed.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/test_contracts.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/freeze_training.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/experiment.py train G
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/experiment.py train H
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/experiment.py score
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/complete_report.py
```
