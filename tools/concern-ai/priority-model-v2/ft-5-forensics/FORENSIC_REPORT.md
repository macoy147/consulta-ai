# FT5-A nonfinite-gradient forensic report

**A. REPRODUCIBLE SOFTWARE/NUMERICAL BUG — SAFE FIX IDENTIFIED**

The repeated stop is an **AMP/FP16 scaled-backward range overflow**, not an identified corrupt training record, nonfinite forward loss or invalid tokenizer input. The original logger then failed while serializing an infinite diagnostic. The clean-run safety guard correctly stopped, but consequently did not let the already-configured GradScaler reduce its scale. This does not demonstrate a PyTorch defect or unstable task labels.

## Scope and unchanged controls

Two isolated diagnostic replays loaded the same frozen D3 checkpoint, seed **20261111**, approved FT5-A **198-record corpus**, exact frozen first 64 sampling indices, tokenizer, model/LoRA/trained head, sequence length, microbatch **8**, accumulation **2**, objective and optimizer/scheduler settings. Each performed only the first **three in-memory optimizer steps** necessary to reconstruct attempt 4. Attempt 4 never clipped or stepped. All **35 isolation/precision probes**, context-preserving contribution tests and the numeric scaler fixture performed **zero optimizer updates**. No candidate, adapter or training-state checkpoint was saved. These were bounded diagnostics, not an FT5-A restart or full retraining.

D3 adapter/classifier SHA-256: `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`. Frozen training protocol SHA-256 remains `52305e1a39f1b3e10ca67dfdca3f84fe9a502e57c865851ed3b5c06b7615b5f6`. No original artifact or hyperparameter was changed. CUDA hardware/environment matches the stopped run: RTX 2050, PyTorch 2.8.0+cu128, Transformers 4.57.1, CUDA 12.8, Python 3.13.7.

## Reproduction and per-attempt measurements

Both complete replays failed at **attempt 4, microbatch 2**, in the same parameter:

`base_model.model.roberta.encoder.layer.11.attention.self.value.lora_A.default.weight`

| Replay | Attempt | Effective-batch CE loss | Logits min to max | Logits NaN/Inf | Unscaled gradient norm before clipping | First nonfinite parameter |
|---:|---:|---:|---|---|---:|---|
| 1 | 1 | 0.382514417171 | -6.542968750 to 6.406250000 | No | 5.251315357863911 | None |
| 1 | 2 | 0.643136888742 | -6.046875000 to 5.234375000 | No | 6.597299219795421 | None |
| 1 | 3 | 1.040950715542 | -5.351562500 to 5.710937500 | No | 6.889158018366573 | None |
| 1 | 4 | 0.691508531570 | -5.691406250 to 5.445312500 | No | +Infinity | layer11 value LoRA-A |
| 2 | 1 | 0.382514417171 | -6.542968750 to 6.406250000 | No | 5.251321691257669 | None |
| 2 | 2 | 0.643136888742 | -6.046875000 to 5.234375000 | No | 6.597298164139295 | None |
| 2 | 3 | 1.041166454554 | -5.351562500 to 5.710937500 | No | 6.889927297879767 | None |
| 2 | 4 | 0.690405875444 | -5.695312500 to 5.445312500 | No | +Infinity | layer11 value LoRA-A |

All forward losses and logits were finite. Both replays used loss scale **65,536**. At attempt 4, scaled gradients remained finite after microbatch 1 and became nonfinite after microbatch 2, before unscaling/clipping/optimizer step. The observed parameter gradient contained a positive infinity even though its storage dtype was **FP32**. Individual logits, per-example losses, microbatch padded shapes, first bad parameter, NaN/Inf counts and dtypes are captured in `replay-1/attempt-*.json` and `replay-2/attempt-*.json`.

CUDA attention explicitly warns that its existing backend is not bitwise deterministic in warn-only mode. Thus small loss/norm differences occur across runs; the batch identity, failing attempt/microbatch and affected parameter reproduce. No claim of bit-identical numerical replay is made.

## Numerical localization

Layer-11 value LoRA-A receives FP32 adapter input, executes its autocast linear output in **FP16**, and receives an **FP16 scaled upstream gradient**. Its parameter and stored parameter gradient are FP32. The captured input and upstream gradient are themselves finite. An independent **FP32 matrix product using those same captured operands** gives a maximum scaled weight-gradient magnitude of **73841.671875**, exceeding FP16's finite maximum **65,504**. Exactly one FP32-reference entry becomes infinite when narrowed to FP16, consistent with the one observed infinite parameter-gradient entry. The corresponding true unscaled derivative is only **1.126734495**.

This localizes the failure to the mixed-precision weight-gradient path rather than an enormous forward activation or an infinite mathematical loss. Parameters and optimizer moments remained finite through attempts 1–3; the original starting optimizer state was empty as specified. The same batch also overflows at untouched D3 weights, so the three preceding parameter updates or corrupted Adam state are not necessary to trigger it. The trained classifier loaded exactly and did not show a nonfinite-gradient parameter.

PyTorch documents the FP16 range and loss scaling, and that scaler step skips invalid-gradient updates before update adjusts the scale. This is expected AMP behavior, not a framework bug claim. See [PyTorch 2.8 AMP](https://docs.pytorch.org/docs/2.8/amp.html#gradient-scaling) and [AMP clipping/accumulation guidance](https://docs.pytorch.org/docs/2.8/notes/amp_examples.html#gradient-clipping).

## Record and interaction isolation

- **16/16 individual examples passed** at the original scale with unchanged per-example objective contribution `CE/16`.
- **7/8 adjacent pairs passed**. The smaller pair at original positions **13–14** overflowed: `FT5-PUB-021`, IHEC **BAP-1256**, and `FT5-PUB-037`, University Students Complaints **308**.
- **4/4 quartets passed**. Both microbatches tested alone passed when started from the common pre-attempt4 RNG. Removing the preceding microbatch changes dropout RNG consumption; these are not exact-dropout reproductions.
- A separate **zero-update fresh-D3** check retained each original microbatch's padding/kernel shape and exact local dropout RNG, and isolated one loss contribution at a time without removing other rows from the forward. **All 16 context-matched individual contributions were finite.** Their combined microbatch-2 weight-gradient sum exceeded FP16 range. This establishes numerical aggregation/context sensitivity, not one intrinsically bad complaint.

At the maximum reference coordinate **[6, 741]** of LoRA-A, the fresh-D3 context-matched microbatch-2 contributions are:

| Original attempt-4 position | Record | Scaled contribution at coordinate | Individual scaled maximum magnitude |
|---:|---|---:|---:|
| 9 | R080 | 2084.989502 | 2544.491455 |
| 10 | train:21919 | -1340.923584 | 1340.923584 |
| 11 | R007 | -626.969055 | 626.969055 |
| 12 | FT5-PUB-006 | 29882.417969 | 29882.417969 |
| 13 | FT5-PUB-021 | 27868.695312 | 27868.695312 |
| 14 | FT5-PUB-037 | 17914.958984 | 17914.958984 |
| 15 | R060 | 658.349487 | 3879.154785 |
| 16 | train:27126 | -2517.991699 | 2517.991699 |

Each contribution is finite, and each individual's maximum is below FP16's limit. The sum at this coordinate is **73923.526917**, while the full-microbatch FP32 reference is **73923.531250**; small reduction-rounding differences are expected. These are diagnostic derivatives, not severity scores. The different pair-only outcome illustrates dropout/shape sensitivity and must not be used to remove or rewrite either record. **No record was excluded or relabeled.**

## No-update numerical controls

| Control | Loss | Unscaled gradient norm | Gradients | Optimizer updates |
|---|---:|---:|---|---:|
| Original fp16, scale 65,536, same pre-attempt4 RNG | 0.691508531570 | +Infinity | Nonfinite | 0 |
| Same fp16 forward, unscaled-backward diagnostic | 0.691508531570 | 10.424628744815237 | Finite | 0 |
| Same fp16 forward, existing half-scale numerical control | 0.691508531570 | 10.425471014312865 | Finite | 0 |
| FP32-forward/backward numerical control, scale 65,536 | 0.892902135849 | 7.099622704490476 | Finite | 0 |
| Fresh D3 weights, original batch/scale/dropout context | 0.691970705986 | +Infinity | Nonfinite | 0 |

The unscaled-backward and half-scale controls retain the **same fp16 forward loss**, directly isolating backward scale. The full-FP32 control has a different loss because precision changes dropout/kernel paths; it is corroborating evidence, not a bitwise-matched forward comparison. None of these controls changes or selects a training configuration. The half-scale value is the **existing GradScaler backoff factor**, not a searched hyperparameter or adopted new initial scale.

A separate single-number CUDA fixture tested the installed GradScaler contract with an explicitly infinite gradient. An optimizer pre-step hook prohibited any optimizer call. Observed **zero calls**, unchanged parameter, and scale **65,536 to 32,768**. This numerical fixture never used or updated D3. The existing skip/backoff mechanism is operational.

## Assessment of the proposed causes

| Possible cause | Evidence-based assessment |
|---|---|
| One bad record/batch | Original batch reliably triggers scaled overflow, but no individual or context-matched contribution is intrinsically nonfinite. Numerical batch aggregation is causal; data corruption is not supported. |
| Invalid logits/loss | Not observed: all captured logits/CE losses are finite, labels are valid three-class IDs. |
| Mixed precision/dtype | Supported directly: FP16 scaled weight-gradient sum exceeds its range; same-forward unscaled/half-scale backward stays finite. |
| LoRA/classifier instability | Failure localized to the last value LoRA-A backward path. All weights/optimizer moments finite, unscaled derivative modest, classifier gradients not the first failure. No evidence that head reinitialization or LoRA corruption caused it. |
| Optimizer state/initialization | D3 tensors loaded exactly; finite empty/fresh AdamW state initially; moments finite before failure. Failure also occurs at fresh D3 without optimizer updates. |
| Malformed tokenization/input | No invalid token IDs, labels, masks or blank encoded inputs. Original tokenizer/configuration retained, token lengths within 256. |
| Logging-only artifact | Actual Inf gradient exists independently of JSON. Original serialization failure was secondary; the later guard deliberately aborts before scaler backoff. |
| Other reproducible bug | The experiment's handling of an ordinary AMP-overflow event is the correctable software path. No different root cause is supported by these bounded tests. |

## Smallest recommended correction — not applied

Subject to separate authorization, retain the **existing AMP/scaler configuration** and make its overflow lifecycle explicit:

1. Keep finite forward/logit/loss/weight checks and explicit nonfinite diagnostic logging. Never replace nonfinite gradients with zero or use `nan_to_num`, saturation or label/data exclusions.
2. When unscaled gradients are nonfinite, **do not clip or call the underlying optimizer update**. Let the existing `GradScaler.step(optimizer)` detect the flagged overflow and skip that update, then `GradScaler.update()` apply its already-configured backoff. Log scale before/after, affected tensor and skipped attempt.
3. Advance the scheduler only on a successful optimizer update, clear discarded gradients, and count the skipped batch within the unchanged attempt budget. Do not replay it or add replacement attempts.
4. Do not change initial loss scale, learning rate, optimizer, class/source sampling, seed, model/head, corpus, labels, objective or batch settings as part of this correction.

This proposes correct use of the originally frozen dynamic scaler and JSON-safe diagnostics. It **does not authorize relaxing the current fatal-stop rule or restarting FT5-A**. No correction was applied. These tests identify a safe local handling correction but do not guarantee completion of a 60-attempt run or improvement in accuracy. Any later numerical behavior would still require transparent evidence rather than silent suppression.

## Reproducibility, captures and preservation

The original FT-5 stopped manifest and all **529 earlier experiment hashes**, plus its **42 stopped-evidence file hashes**, were reverified unchanged. D3, the 198-record corpus, seed/draw schedule, FT5-A/B source/configuration and historical reports remain unchanged. No DEV60/Stanford-validation/Stanford-test/UPenn/future-final concern corpus was opened by diagnostics. No protected DEV60 text is exposed, no model was evaluated, no new candidate checkpoint was created, and FT5-B was not started.

Ignored forensic artifacts: `.tmp/priority-model-v2/ft-5-forensics/`. They include per-attempt measurements and record IDs/labels/token lengths, all isolation results, layer-11 intermediate/reference-gradient traces, context-matched attribution and the scaler-contract fixture. `attempts-1-4-records.csv` contains all 64 frozen draw occurrences; duplicates remain as sampled. Model and optimizer/RNG state stayed in process memory and were discarded after bounded replay. No continued model was saved.

Commands:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5-forensics/diagnose.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5-forensics/context_probe.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5-forensics/report.py
```

## Batch metadata appendix

Source record IDs are public/rehearsal references only. No concern text is included. Token counts include special tokens before padding, using the unchanged tokenizer. Each attempt has two microbatches: positions 1–8 and 9–16. Labels/token lengths and ordered IDs are identical across both replays.

### Attempt 1

| Position | Training/public review ID | Original source record ID | Label | Tokens |
|---:|---|---|---|---:|
| 1 | R029 | C117 | Moderate | 43 |
| 2 | train:20423 | 20423 | Low | 13 |
| 3 | FT5-PUB-047 | 6634 | Low | 12 |
| 4 | FT5-PUB-030 | 5272 | Moderate | 26 |
| 5 | train:3090 | 3090 | Moderate | 30 |
| 6 | FT5-PUB-027 | 3089 | Moderate | 26 |
| 7 | FT5-PUB-013 | 6118 | High | 36 |
| 8 | FT5-PUB-046 | 3181 | Low | 7 |
| 9 | train:28778 | 28778 | Moderate | 55 |
| 10 | R068 | N001 | Low | 43 |
| 11 | R053 | C225 | High | 53 |
| 12 | R055 | C239 | High | 59 |
| 13 | R069 | N002 | Low | 49 |
| 14 | train:26112 | 26112 | Moderate | 161 |
| 15 | train:26201 | 26201 | High | 119 |
| 16 | FT5-PUB-047 | 6634 | Low | 12 |
### Attempt 2

| Position | Training/public review ID | Original source record ID | Label | Tokens |
|---:|---|---|---|---:|
| 1 | FT5-PUB-044 | PERPUS-0054 | Low | 49 |
| 2 | train:20079 | 20079 | Moderate | 69 |
| 3 | train:27515 | 27515 | Low | 18 |
| 4 | R048 | C197 | Moderate | 48 |
| 5 | train:26775 | 26775 | Moderate | 158 |
| 6 | R010 | C043 | Low | 41 |
| 7 | train:12858 | 12858 | Moderate | 35 |
| 8 | R082 | N015 | High | 44 |
| 9 | R005 | C017 | Low | 49 |
| 10 | R002 | C005 | Low | 50 |
| 11 | FT5-PUB-023 | PERPUS-0472 | Moderate | 34 |
| 12 | R077 | N010 | Moderate | 43 |
| 13 | FT5-PUB-010 | 4907 | High | 38 |
| 14 | train:25338 | 25338 | Low | 37 |
| 15 | FT5-PUB-010 | 4907 | High | 38 |
| 16 | R085 | N018 | High | 36 |
### Attempt 3

| Position | Training/public review ID | Original source record ID | Label | Tokens |
|---:|---|---|---|---:|
| 1 | FT5-PUB-037 | 308 | Moderate | 12 |
| 2 | train:4093 | 4093 | Moderate | 56 |
| 3 | FT5-PUB-048 | 66 | Low | 34 |
| 4 | train:26045 | 26045 | Moderate | 74 |
| 5 | FT5-PUB-045 | 1087 | Low | 10 |
| 6 | R060 | C257 | High | 52 |
| 7 | train:15914 | 15914 | Low | 35 |
| 8 | FT5-PUB-028 | 4134 | Moderate | 30 |
| 9 | train:25003 | 25003 | High | 105 |
| 10 | FT5-PUB-015 | 91 | High | 30 |
| 11 | R049 | C207 | High | 56 |
| 12 | train:28778 | 28778 | Moderate | 55 |
| 13 | train:13145 | 13145 | Low | 55 |
| 14 | FT5-PUB-028 | 4134 | Moderate | 30 |
| 15 | R024 | C097 | Low | 39 |
| 16 | FT5-PUB-048 | 66 | Low | 34 |
### Attempt 4

| Position | Training/public review ID | Original source record ID | Label | Tokens |
|---:|---|---|---|---:|
| 1 | FT5-PUB-046 | 3181 | Low | 7 |
| 2 | R031 | C125 | Moderate | 44 |
| 3 | train:23213 | 23213 | Low | 19 |
| 4 | FT5-PUB-030 | 5272 | Moderate | 26 |
| 5 | R041 | C169 | Moderate | 40 |
| 6 | FT5-PUB-006 | 1808 | High | 24 |
| 7 | FT5-PUB-046 | 3181 | Low | 7 |
| 8 | train:26201 | 26201 | High | 119 |
| 9 | R080 | N013 | High | 43 |
| 10 | train:21919 | 21919 | Low | 18 |
| 11 | R007 | C025 | Low | 36 |
| 12 | FT5-PUB-006 | 1808 | High | 24 |
| 13 | FT5-PUB-021 | BAP-1256 | Moderate | 30 |
| 14 | FT5-PUB-037 | 308 | Moderate | 12 |
| 15 | R060 | C257 | High | 52 |
| 16 | train:27126 | 27126 | Low | 29 |
