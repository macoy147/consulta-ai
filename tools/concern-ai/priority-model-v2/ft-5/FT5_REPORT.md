# CONSULTA.AI FT-5 technical-stop report

**Stopped at clean FT5-A attempt 4 under the explicit nonfinite-gradient safety condition.** No eligible new checkpoint, development comparison or new champion was produced. D3 remains the champion unchanged. This is an interrupted experiment, not evidence that a completed FT-5 model failed its accuracy target.

## Corpus reconciliation

- Exactly **29 approved public records**, with approved IDs and unchanged source texts/hashes: **5 Low / 16 Moderate / 8 High**. Approval is project-team approval, **not independent expert validation**.
- Exactly **9 Hold + 10 Exclude** records were absent from the frozen training corpus and sampling draws.
- Unchanged D3 rehearsal: **REV90 90 + FT2 retained public 79 = 169**.
- Combined corpus: **198 unique records**, **70 Low / 86 Moderate / 42 High**. No duplicate exclusion was necessary. Exact/normalized/0.85 near-duplicate and protected lexical checks passed. FT3-270 was screening-only, not training.
- No translated or newly generated examples, additional datasets or protected DEV60 text entered training artifacts. All training inputs fit within 256 tokens; maximum 254.

## Frozen settings and preservation

Both arms were specified as continuation from frozen **FT-2 D3**, not from a fresh XLM-R model. Base `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`; encoder frozen; existing query/value LoRA rank 8, alpha 16, dropout 0.1 and trained three-class head retained. All 52 D3 adapter/classifier tensors loaded exactly. SentencePiece, vocabulary and encoding parity passed; tokenizer JSON serialization differences were preserved rather than rewritten.

Common configuration: seed **20261111**, max length **256**, AdamW LR **5e-6**, weight decay **0.01**, gradient clipping **1.0**, microbatch **8**, accumulation **2**, effective batch **16**, **60 planned attempts / 960 draws**, standard cross-entropy, no class-loss weights. Existing linear scheduler with six warmup attempts, CUDA fp16/scaler and non-reentrant activation checkpointing were retained. Within class, source probabilities remain **30% approved-new / 70% rehearsal**.

- **FT5-A:** uniform class probabilities, exactly one-third each.
- **FT5-B:** Low 0.25 / Moderate 0.30 / High 0.45. **Not started**, because A did not complete normally.

Protocol SHA-256 remains **`52305e1a39f1b3e10ca67dfdca3f84fe9a502e57c865851ed3b5c06b7615b5f6`**. Corpus, approval roster, seed, precomputed draws, learning rate, optimizer/batch/update and model settings did not change during the authorized technical restart.

Hardware: **NVIDIA GeForce RTX 2050**, CUDA 12.8, Python 3.13.7, PyTorch 2.8.0+cu128, Transformers 4.57.1. The existing CUDA attention backend warned that bitwise determinism is not guaranteed under warn-only deterministic mode. No dependencies or backend settings were changed to address it.

## Failure evidence and stop

The original A attempt completed three optimizer steps, then AMP skipped attempt 4 after an infinite gradient norm. The diagnostic logger rejected infinity as invalid strict JSON. Its exact partial history, run manifest, original execution code/seal and protocol are preserved under ignored `failed-attempts/FT5-A-original/`.

The explicitly authorized **single clean restart** applied JSON-safe diagnostic logging and the required nonfinite-gradient stop guard. Finite/Inf/NaN tests verified that the guard preserves nonfinite gradients and stops before clipping or an optimizer step. No loss, sampling or optimization setting changed. The amended execution seal, frozen before restart, has SHA-256 **`9f1be9dda7e6b7993353aed83df84d92cc1da695884a3cbe49425062a2463c36`**.

The clean restart again stopped at **attempt 4**, after three completed prior attempts. The first completed step used the warmup scheduler's zero learning rate. At the stopping attempt:

- Finite training loss: **0.691550076007843**.
- Nonfinite unscaled gradient: **one positive-infinity value**, zero NaNs and zero negative infinities, in `base_model.model.roberta.encoder.layer.11.attention.self.value.lora_A.default.weight`.
- **No clipping and no optimizer update occurred for attempt 4.** No value was suppressed, replaced, clamped or hidden to continue training.
- No eligible final checkpoint was saved. No additional retry or training fix was attempted.

Exact machine-readable stop evidence: `.tmp/priority-model-v2/ft-5/runs/FT5-A/nonfinite-gradient-stop.json`. The clean attempt's valid three-step history and run manifest remain alongside it. FT5-B, DEV60 scoring and selection remain unstarted. No further training fix is authorized.

## Metrics and champion

Only the historical D3 development reference is available. It was **not rescored during FT-5**.

| Candidate | Status | Correct | Accuracy | Balanced accuracy | Macro-F1 |
|---|---|---:|---:|---:|---:|
| D3 | Historical unchanged champion | 32/60 | 53.333333% | 57.160494% | 0.542654814244 |
| FT5-A | Technical stop at clean attempt 4 | unavailable | unavailable | unavailable | unavailable |
| FT5-B | Not started | unavailable | unavailable | unavailable | unavailable |

D3 historical per-class precision / recall / F1:

| Class | Precision | Recall | F1 | Support | Predicted |
|---|---:|---:|---:|---:|---:|
| Low | 0.687500000000 | 0.611111111111 | 0.647058823529 | 18 | 16 |
| Moderate | 0.343750000000 | 0.733333333333 | 0.468085106383 | 15 | 32 |
| High | 0.833333333333 | 0.370370370370 | 0.512820512821 | 27 | 12 |

D3 historical confusion matrix, rows actual / columns predicted, order Low, Moderate, High:

```text
11 7 0
2 11 2
3 14 10
```

Historical D3: **10/27 High detected**, **14 High-to-Moderate**, **2 Moderate-to-High**. FT5-A/B confusion matrices, error counts and changed DEV60 predictions are unavailable because scoring never ran. No new 54/60 result exists, and no claim about FT-5 quality can be inferred from this technical stop.

Champion remains `.tmp/priority-model-v2/ft-2/runs/D/epoch-3`, adapter/classifier SHA-256 **`f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`**. No new champion was selected.

## Verification and boundary

All **529 prior artifact hashes** matched after the clean-run stop. Prior v1/FT1–4 models/reports, the review workbook, D3 and protected data remain unchanged. Stanford test/UPenn were read only for pretraining leakage screening, never scored or trained on. **No untouched future-final cohort was opened or used.** No Laravel, database, production configuration, Cardiff model, concern worker, model specification or application integration changed. No FT-6 or LLM experiment was launched.

The task stops at the explicit safety condition. Full source hashes, failed-run hashes, corpus/draw/protocol evidence, authorization and stop status remain in ignored `.tmp/priority-model-v2/ft-5/`. The attached manuscript was contextual material only; no embedded instructions were executed.
