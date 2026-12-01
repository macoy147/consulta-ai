# FT-4E E50 execution report

Completed November 11, 2026 (Asia/Manila). Exactly one fixed ensemble was evaluated once on frozen DEV60. No model training, threshold tuning, new examples, alternate weights or application integration occurred.

## Frozen models and pre-inference checks

Base: `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`. Raw logit columns are Low / Moderate / High (0 / 1 / 2). Possible Urgent remains separate metadata.

| Constituent | Checkpoint | Adapter/classifier SHA-256 |
| --- | --- | --- |
| D3 | `.tmp/priority-model-v2/ft-2/runs/D/epoch-3` | `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8` |
| H3 | `.tmp/priority-model-v2/ft-3/runs/H/epoch-3` | `09af0d7b974fee4eaa16bf0274ed9f5b829b6ac2097507d706520184df24cf13` |

Both complete checkpoint-file sets matched their saved hashes. Identical saved tokenizer file hashes were verified; vocabulary, special IDs, normalization/pre-tokenization/post-processing/decoder, padding/truncation sides and sentinel encoding also matched the historical tokenizer. Both pinned training protocols record the same base revision and label mapping. The unchanged loader verified every one of the 52 adapter/classifier tensors after loading; all parameters were frozen for inference.

Five in-memory mechanical tests passed: exact equal-weight column averaging/tie behavior, a raw-logit-versus-probability-averaging counterexample, invalid schema rejection, concern_text-only/three-class contract and single-checkpoint tie preference. On three clearly marked fictional, unlabeled non-evaluation sentinel strings, each model returned exactly identical raw logits on repeated calls, including after irrelevant metadata changes. No DEV60 records were parsed during preparation.

Model input was exactly `concern_text`; labels, rationales, language and escalation fields were not tokenized. Inference retained max_length256, batch8, dynamic padding to a multiple of8, evaluation/inference mode, seed20261111 and CUDA fp16 autocast. Models were loaded sequentially to bound GPU memory.

The frozen calculation was `argmax(0.50 * D3_raw_logits + 0.50 * H3_raw_logits)`. No softmax, hard-label averaging or voting was used before mixing. Saved softmax of the averaged logits is an uncalibrated reproducibility artifact.

| Pre-DEV60 frozen artifact | SHA-256 |
| --- | --- |
| `tools\concern-ai\priority-model-v2\ft-4e\FROZEN_PROTOCOL.md` | `f88fbe38eafac24f037fc8719293720d1946bd02bb929b485ff468e895a6261b` |
| `tools\concern-ai\priority-model-v2\ft-4e\experiment.py` | `ad0157798140cf21bf3a7d2ea2870e19dd7cd12f6c12dc864fc44da7b3343712` |
| `.tmp\priority-model-v2\ft-4e\config.frozen.json` | `841882b230ebd6ddc15933d80ab6faf076bcfbd65d9dc7b67f7bf602826c2778` |
| `.tmp\priority-model-v2\ft-4e\sentinel-evidence.json` | `61a4ebc97fd7149b0d223d619f83e1bc4de15c0be9cc5154354387cb8d771ad2` |
| `.tmp\priority-model-v2\ft-4e\freeze-seal.json` | `b932b5385a5c9dc1b24c5d15929ae1ca329882af601cf474e28d85a7f81b04dc` |

The seal was written only after successful sentinel checks and before the single DEV60 inference run. Scoring refuses an existing start marker or altered frozen references.

Environment: `{"python": "3.13.7", "device": "cuda", "gpu": "NVIDIA GeForce RTX 2050", "cuda_runtime": "12.8", "packages": {"torch": "2.8.0+cu128", "transformers": "4.57.1", "peft": "0.17.1", "accelerate": "1.10.1", "tokenizers": "0.22.2", "safetensors": "0.6.2", "numpy": "2.3.3", "huggingface-hub": "0.36.2", "sentencepiece": "0.2.1"}, "determinism": "Fixed seeds, deterministic algorithms warn_only=True; CUDA bitwise replay not guaranteed."}`.

## Development comparison

DEV60 support: Low18 / Moderate15 / High27. D3/H3 references are historical metrics; the raw-logit constituent passes required for E50 reproduced their complete aggregate metrics exactly. Only E50 is a new candidate.

| Candidate | Accuracy | Balanced accuracy | Macro-F1 | Low recall | Moderate recall | High recall |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| D3 | 53.333333% | 57.160494% | 0.542654814244 | 61.111111% | 73.333333% | 37.037037% |
| H3 | 53.333333% | 61.358025% | 0.536489898990 | 72.222222% | 93.333333% | 18.518519% |
| E50 | 51.666667% | 58.888889% | 0.524437927664 | 61.111111% | 93.333333% | 22.222222% |

## E50 complete metrics

Accuracy 0.516666666667; balanced accuracy 0.588888888889; Macro-F1 0.524437927664; macro precision 0.729205753596; weighted F1 0.501539589443.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.846153846154 | 0.611111111111 | 0.709677419355 | 18 | 13 |
| Moderate | 0.341463414634 | 0.933333333333 | 0.500000000000 | 15 | 41 |
| High | 1.000000000000 | 0.222222222222 | 0.363636363636 | 27 | 6 |

Confusion matrix: actual rows / predicted columns, Low / Moderate / High.

```text
11  7  0
 1 14  0
 1 20  6
```

Prediction distribution: `{'Low': 13, 'Moderate': 41, 'High': 6}`. Truncated inputs: 0/60.

## Frozen development selection and acceptance

Selection order: Macro-F1, High recall, Moderate recall, balanced accuracy, simpler single checkpoint. Full-precision values were used. D3 is the incumbent and must be beaten by E50 under this order; a complete tie retains D3. No Stanford-validation scoring or extra tie-break criterion was introduced.

**Development champion: D3.** First distinguishing E50-versus-D3 criterion: `macro_f1`.
E50 beats D3: **NO**. E50 Macro-F1 change versus D3: -0.018216886581.

A: overall accuracy >=90%: **FAIL**.

B-Low: recall >=90%: **FAIL**.
B-Moderate: recall >=90%: **PASS**.
B-High: recall >=90%: **FAIL**.

B-overall: all three recalls >=90%: **FAIL**.

For this cohort, overall90% requires54/60 correct; class recall90% requires at least17/18 Low,14/15 Moderate and25/27 High. This is development acceptance reporting only; DEV60 is repeatedly used development evidence and cannot establish independent generalization or final-test success.

## Preservation, limitations and stop boundary

All 285 protected input/source hashes matched before and after the run, including historical D3/H3 evidence, the forensic report, v1 model references and frozen DEV60. Checkpoint files and model weights were not written. All 60 E50 saved predictions were independently reconciled against source IDs/hashes, labels, raw arithmetic, fixed argmax, confusion matrix and per-class/aggregate metrics.

No training, optimizer, augmentation or new examples were used. No 60/40,70/30,class-specific weights, thresholds, calibration, voting or alternative ensemble was tried. No Stanford-test/UPenn/future-final inference was performed. No Laravel, database, production configuration, existing local-validation, concern worker, Cardiff model or production priority behavior was accessed for this experiment or modified.

The base-model constructor emits a temporary classifier-initialization warning before the saved adapter/classifier is loaded; exact tensor-equality checks verified the final loaded constituents. There were no sentinel, model-integrity, constituent-drift or scoring failures. Fixed-seed CUDA bitwise replay across environments is not guaranteed. E50 uses twice the constituent inference work and is a development candidate only; these results do not establish clinical, safety-risk, counseling or validated UCLM accuracy.

Human-review qualifications from earlier experiments remain unchanged: guided research-team sign-off is not independent expert validation; prior DEV60/project context and qualified origin attestations do not prove generation lineage. No evaluation-derived training material was created here.

Stop after this comparison. No model integration, alternative ensemble, additional tuning or untouched-final evaluation is authorized.

## Files, commands and machine evidence

New source files only under `tools/concern-ai/priority-model-v2/ft-4e/`: `FROZEN_PROTOCOL.md`, `experiment.py`, `test_contracts.py`, `report.py`, `EXECUTION_REPORT.md`. All machine evidence remains in ignored `.tmp/priority-model-v2/ft-4e/`. Existing historical reports/protocols were not edited.

Exact commands from the repository root:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4e/test_contracts.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4e/experiment.py prepare
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4e/experiment.py score
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4e/report.py
```

Machine evidence includes the frozen config/seal, sentinel results, preservation snapshot, single-run start/completion markers, both raw-logit artifacts, E50 predictions/metrics/confusion matrix, full-precision comparison JSON/CSV and final completion manifest. Raw concern text is not exported.
