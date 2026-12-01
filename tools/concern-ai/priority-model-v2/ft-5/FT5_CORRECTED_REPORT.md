# CONSULTA.AI corrected FT-5 execution report

**Selected development champion: D3. DEV60 development target not reached.**

Targeted FT-5 did not solve the local priority-classification gap. D3 remains the XLM-RoBERTa development champion. Stop XLM-RoBERTa retraining; no FT-6 or LLM experiment is authorized or performed here.

## Corpus and preserved protocol

Exactly **29 approved new public concerns** were eligible: **5 Low / 16 Moderate / 8 High**. All **9 Hold + 10 Exclude** IDs were absent from both the training corpus and both 960-draw schedules. D3 rehearsal remains **REV90 90 + retained FT2 public 79 = 169**. Total **198 unique records**, **70 Low / 86 Moderate / 42 High**. No corpus, label, source ID/hash, record selection, sampling schedule or objective changed. Approval is project-team approval, **not independent expert validation**.

Both arms independently loaded frozen **D3**, not each other and not raw XLM-R. D3 adapter/classifier SHA-256: `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`. All **52** saved LoRA/classifier tensors were verified equal after loading. Base `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`, frozen encoder, existing query/value rank8 / alpha16 / dropout0.1 and trained three-class head retained. Classes remain Low, Moderate, High; Possible Urgent remains separate metadata.

Unchanged settings: **seed20261111; max length256; LR5e-6; AdamW; weight decay0.01; clip1.0; microbatch8; accumulation2; effective batch16; 60 attempts; 960 draws; standard cross-entropy; no class weights**. Existing linear schedule with six warmup attempts, CUDA fp16, GradScaler and non-reentrant activation checkpointing retained. **A** uses uniform classes. **B** uses **0.25 Low / 0.30 Moderate / 0.45 High**. Both use within-class **30% new-approved / 70% rehearsal** probability and uniform sampling with replacement. Initial scaler configurations match exactly: **scale65536, growth2, backoff0.5, growth interval2000**. No replacement attempts or replayed batches.

Original protocol SHA-256 remains **`52305e1a39f1b3e10ca67dfdca3f84fe9a502e57c865851ed3b5c06b7615b5f6`**. The sole authorized correction restores the existing scaler overflow lifecycle and explicit safety/logging. Original failed runs, source/seals, stop reports and all forensic evidence are preserved. Historical `FT5_REPORT.md` remains the technical-stop report; this corrected report supersedes it as the current execution result.

## AMP execution and safety

Nonfinite gradients are logged, never clamped, zero-substituted or passed through `nan_to_num`. For understood scaled Inf overflow, clipping is omitted; `GradScaler.step` skips the underlying optimizer call and `update` uses its existing backoff. Discarded gradients are cleared afterward. The scheduler advances only after a real optimizer update. Nonfinite forward logits/loss, weights, optimizer state, invalid scaler recovery, NaN gradients or nonfinite gradients without scale amplification remain fatal. No fatal condition occurred in the completed arms.

| Arm | Attempts | Successful optimizer calls | AMP skips | Mean training loss | Final scheduler LR |
|---|---:|---:|---:|---:|---:|
| FT5-A | 60 | 59 | 1 | 0.622925937 | 9.25925925926e-08 |
| FT5-B | 60 | 59 | 1 | 0.646198642 | 9.25925925926e-08 |

Each skipped batch consumed one of the original 60 attempts. No update was applied for a skipped batch, no extra attempt was added, and the original 960 sampled IDs remain in exact order.

| Arm | Attempt | Scale before | Scale after | Affected parameter | +Inf / -Inf / NaN | Optimizer skipped |
|---|---:|---:|---:|---|---|---|
| FT5-A | 4 | 65536 | 32768 | `base_model.model.roberta.encoder.layer.11.attention.self.value.lora_A.default.weight` | 1 / 0 / 0 | Yes |
| FT5-B | 3 | 65536 | 32768 | `base_model.model.roberta.encoder.layer.11.attention.self.value.lora_A.default.weight` | 1 / 0 / 0 | Yes |

Actual fixed sampled exposures:

| Arm | Class | Rehearsal draws | New-approved draws | Total |
|---|---|---:|---:|---:|
| FT5-A | Low | 227 | 89 | 316 |
| FT5-A | Moderate | 219 | 83 | 302 |
| FT5-A | High | 243 | 99 | 342 |
| FT5-B | Low | 183 | 69 | 252 |
| FT5-B | Moderate | 188 | 76 | 264 |
| FT5-B | High | 319 | 125 | 444 |

Hardware: **NVIDIA GeForce RTX 2050**, `cuda`, CUDA **12.8**, Python **3.13.7**, PyTorch **2.8.0+cu128**, Transformers **4.57.1**, PEFT **0.17.1**. Existing attention determinism remains warn-only; bitwise cross-run identity is not guaranteed. All 198 inputs fit at256 tokens (maximum254), so **zero training records were truncated**. No dependency/configuration/backend changes.

## Frozen DEV60 comparison

Both final checkpoints completed and were hash-frozen before the single authorized D3/A/B DEV60 comparison. Concern text only, fixed argmax, no threshold/calibration search. D3 reproduced its historical confusion matrix and every historical prediction. DEV60 supports remain **18 Low / 15 Moderate / 27 High**. It is repeatedly used development data, not an untouched final test.

| Model | Correct | Overall accuracy | Balanced accuracy | Macro-F1 | >=54/60 |
|---|---:|---:|---:|---:|---|
| D3 | 32/60 | 53.333333% | 57.160494% | 0.542654814244 | FAIL |
| FT5-A | 32/60 | 53.333333% | 56.172840% | 0.549872426916 | FAIL |
| FT5-B | 32/60 | 53.333333% | 56.172840% | 0.549872426916 | FAIL |

Per-class precision, recall and F1 are proportions; predicted counts give the prediction distribution:

| Model | Class | Precision | Recall | F1 | Support | Predicted |
|---|---|---:|---:|---:|---:|---:|
| D3 | Low | 0.687500000000 | 0.611111111111 | 0.647058823529 | 18 | 16 |
| D3 | Moderate | 0.343750000000 | 0.733333333333 | 0.468085106383 | 15 | 32 |
| D3 | High | 0.833333333333 | 0.370370370370 | 0.512820512821 | 27 | 12 |
| FT5-A | Low | 0.785714285714 | 0.611111111111 | 0.687500000000 | 18 | 14 |
| FT5-A | Moderate | 0.312500000000 | 0.666666666667 | 0.425531914894 | 15 | 32 |
| FT5-A | High | 0.785714285714 | 0.407407407407 | 0.536585365854 | 27 | 14 |
| FT5-B | Low | 0.785714285714 | 0.611111111111 | 0.687500000000 | 18 | 14 |
| FT5-B | Moderate | 0.312500000000 | 0.666666666667 | 0.425531914894 | 15 | 32 |
| FT5-B | High | 0.785714285714 | 0.407407407407 | 0.536585365854 | 27 | 14 |

Confusion matrices: rows actual / columns predicted, order **Low, Moderate, High**.

D3
```text
11 7 0
2 11 2
3 14 10
```
FT5-A
```text
11 7 0
2 10 3
1 15 11
```
FT5-B
```text
11 7 0
2 10 3
1 15 11
```

| Model | High correct | High to Moderate | Moderate to High |
|---|---:|---:|---:|
| D3 | 10/27 | 14 | 2 |
| FT5-A | 11/27 | 15 | 3 |
| FT5-B | 11/27 | 15 | 3 |

Prediction changes relative to D3, case references only; no protected concern text:

| DEV60 ID | Human label | D3 | FT5-A | FT5-B |
|---|---|---|---|---|
| P006 | Moderate | Moderate | High | High |
| P012 | High | Moderate | High | High |
| P031 | High | Low | Moderate | Moderate |
| P035 | High | Low | Moderate | Moderate |

## Selection, checkpoints and stop boundary

Selection used full precision in this frozen order: **overall accuracy, Macro-F1, High recall, balanced accuracy**. A new model must **strictly beat D3 accuracy** to replace it; exact A/B metric ties retain conservative A. Selected **D3**, path **`.tmp\priority-model-v2\ft-2\runs\D\epoch-3`**, adapter/classifier SHA-256 **`f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`**.

| Arm | Final checkpoint | Adapter/classifier SHA-256 |
|---|---|---|
| FT5-A | `.tmp/priority-model-v2/ft-5/runs\FT5-A\final` | `e1dc03a0ce9917bbf63691fef7ac54526496be9481cdc2e085ca4fa67d851dfc` |
| FT5-B | `.tmp/priority-model-v2/ft-5/runs\FT5-B\final` | `6478dca1724736594267eabbee95d1a81ba73ab98107f5b71ba9a1eb5c6a90c6` |

**DEV60 development target not reached.** The target is **54/60 = 90% overall accuracy**; this is separate from every class having90% recall. No final accepted accuracy claim is made. No untouched final evaluation has occurred and no application integration is authorized or performed.

## Evidence and preservation

Eight isolated protocol/numeric-fixture tests passed. They check real scaler skip/backoff, unchanged nonfinite gradients before the skip, zero unsafe optimizer calls, no scheduler movement on skips, clearing discarded gradients, finite update behavior and fatal NaN/corrupt-state handling. No application/database tests were run.

All **529 prior experiment hashes**, **56 forensic files** and **14 archived stopped-execution files** matched. Original failed attempts/code/seals/reports remain under ignored `failed-attempts/` and `execution-revisions/`. No old model or historical report was overwritten. All generated model weights and evaluation artifacts stay in ignored `.tmp/priority-model-v2/ft-5/`. Machine-readable approval, corpus, draws, protocol/source seals, history including every scale/skip, optimizer/scaler/RNG state, checkpoint hashes, DEV60 metrics/predictions/confusion matrices/changes, selection and completion evidence are preserved.

No DEV60 text entered training artifacts. No Stanford-test, UPenn or untouched future-final evaluation was run. No future-final cohort was opened. No Laravel, database, production configuration, concern worker, Cardiff sentiment model, model specification or application behavior changed. No FT-6, new public-data search, synthetic generation, hyperparameter/threshold/seed/class-weight changes, extra epochs, ensemble, rule overlay or LLM experiment occurred.

Commands:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B -m unittest discover -s tools/concern-ai/priority-model-v2/ft-5 -p 'test_*.py'
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py train FT5-A
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py train FT5-B
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py score
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/corrected_report.py
```

**Execution stops after this comparison. No further experimentation or integration.**
