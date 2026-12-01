# FT-1 Model C REV90 execution

November 11, 2026 (Asia/Manila). This separate report preserves the earlier 300-case intake report and historical A/B execution report. Input is the supplied REV90 training-only augmentation package, not the future 90-case final evaluation cohort.

## Execution checkpoint

The unchanged gate passed all 90 records; C was registered/frozen and trained once for four epochs. All A/B/C checkpoints, saved C Stanford-validation predictions/metrics, source-package hashes and protected-file hashes were reconciled. A/B/C are ready for a separately authorized DEV60 comparison. No DEV60 scoring, model selection, Stanford-test/UPenn/future-final inference, or application integration was performed.

## Inputs and boundaries

The exact requested files were found under `C:/Users/Carl/Downloads/`:

- `CONSULTA_AI_Model_C_REV90_GATE_READY.jsonl`
- `CONSULTA_AI_Model_C_REV90_GATE_READY_REVIEW.xlsx`
- `CONSULTA_AI_Model_C_REV90_GATE_READY_MANIFEST.json`

Source JSONL SHA-256: `262491055f77289767864e27c2f39ff79f13a39fe02a26c617fbd46ca5643e67`.
Workbook SHA-256: `4ba30e81d289d66fbd24ac1d20952135ee186be0be6b2efe4604dad1fe051840`.
Both match the supplied manifest. Byte-identical copies, source-manifest hash, workbook extraction and all new evidence are stored under ignored `.tmp/priority-model-v2/ft-1/model-c-intake/rev90-262491055f772897/`.

Supplied manifest SHA-256: `d9eb3992908d6e3b475fa65647b10cc7ece129d8899a47046b19b9f0633aa932`.

The package contains 90 records: 30 Low / 30 Moderate / 30 High; 30 English / 30 Cebuano-English / 30 Taglish; 90 unique example IDs and 90 unique source groups. Composition is 67 retained concerns, one per previously unflagged family, plus 23 new source-group candidates. None of the original 32 withheld cases is retained. All three required review flags are explicitly true per row and corroborated by the workbook's signed review fields.

Human-review qualification: **research-team guided batch sign-off covering all 90 records; not independent expert validation**. Generator identity and provenance are recorded as declared in the supplied source, not independently authenticated authorship. The generator's prior DEV60 context remains disclosed. Lexical and AI-assisted semantic review cannot prove generation lineage; the human origin/exclusion attestations remain qualified research-team confirmations.

The semantic/origin audit records R082's incomplete-NG/blocked-graduation-clearance theme, which overlaps the general theme of DEV60 P015/P055 and the previously withheld grade-correction family. R082 is supplied as new N015 with explicit concern-level human provenance/exclusion approval. The audit preserves this limitation; thematic resemblance alone is not converted into a new automatic rejection rule or asserted as proof of derivation. Previously withheld cases remain excluded. No automatic semantic classifier or new threshold was introduced.

Screening compared 9,421 protected records (Stanford validation 2,933, Stanford test 2,932, UPenn 3,496, DEV60 60) and 22,881 canonical public training records. Exact/normalized/near related groups involving REV90: **0**; near pairs at the existing 0.85 threshold: **0**; DEV60 pairs at its stricter 0.50 threshold: **0**; failed records/exclusions: **0**. There are **73 synthetic-internal pairs at 0.50 or above**, a diagnostic for shared templates rather than an added rejection threshold. Shared template wording remains a generalization limitation. All 1,440 workbook source fields and 360 human review confirmations reconciled with the supplied JSONL. Escalation metadata is No 88 / Possible Urgent 2, separate from training labels.

DEV60 remains protected at SHA-256 `8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d`. Stanford test, UPenn and future final evaluation are not scored. No labels or original concern text are changed. Possible Urgent is separate escalation metadata, never a fourth model class.

## Fixed training protocol

C uses the same 22,881 canonical public training records as B plus the 90 accepted local records, for 22,971 total: Low 16,874 / Moderate 4,116 / High 1,981. The existing 2,900 Stanford validation rows remain unchanged.

Fresh `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`; new classifier and LoRA adapter, not A/B/v1 continuation. Four epochs; seed 20261109; max length 256; learning rate 2e-4; AdamW weight decay 0.01; clip 1; batch 8, accumulation 2, effective batch 16 except final partial batch; linear scheduler with 10% warmup. LoRA query/value rank 8, alpha 16, dropout 0.1, classifier trainable. CUDA fp16 and non-reentrant activation checkpointing follow unchanged execution code. All epoch checkpoints and optimizer/scheduler/scaler/RNG states are retained.

Class weights remain exactly B's public-training-only vector: `0.7411413538009973 / 1.5047850979399136 / 2.1776848418213812`; no resampling and no recalculation using synthetic or evaluation labels. The available GPU is NVIDIA GeForce RTX 2050, 4,096 MiB. No dependency installation or model download is needed.

## Commands

Run from `C:/Capstone-Project-CONSULTA.AI-version-3.0`. Actual successful execution and exit evidence will be recorded below; these commands must not be rerun against completed immutable phases.

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-1/intake_rev90.py audit
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-1/train.py register-synthetic --input .tmp/priority-model-v2/ft-1/model-c-intake/rev90-262491055f772897/CONSULTA_AI_Model_C_REV90_GATE_READY.jsonl
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B -c "import sys; sys.path.insert(0, 'tools/concern-ai/priority-model-v2/ft-1'); import core, run_ab; run_ab.run_phase('train-C', [str(core.HERE/'train.py'), 'train', '--variant', 'C'])"
```

Only new FT-1 audit/report files have been added. The frozen `core.py`, `data.py`, `train.py`, fixed settings and existing gate are unchanged. No application, database, Cardiff, v1 checkpoint, local-validation or historical report is modified.

## Frozen C registration

The unchanged registration command exited 0. All 90 rows passed; no records were excluded or rewritten. Registered artifact `.tmp/priority-model-v2/ft-1/input/synthetic.accepted.jsonl` SHA-256: `9b05b037498bddfe181b031ddf09beab5a597de6c8dae63cfe1032d50eda810e`. Registration manifest `.tmp/priority-model-v2/ft-1/input/synthetic-manifest.json` SHA-256: `4a6c3f9eb404f816d01dc3ccbe46b200fbe7e7c3271879bc92b072e84d4e136e`.

The accepted rows retain original source text, priority, provenance, guided-review qualification and separate escalation metadata. The registrar adds deterministic internal priority/label/hash fields; it does not modify source files. The 90-row quantity was frozen before any DEV60 candidate scoring. Training stdout/stderr and actual child exit status are captured by the existing `run_ab.run_phase` helper in `logs/train-C.txt` and, when complete, `logs/train-C.exit.json`.

## C training completed

The unchanged C training command exited 0 after **2464.599810 seconds**. Four separate epoch checkpoints were retained. Training/validation settings stayed fixed. No checkpoint was selected using these Stanford-validation diagnostics.

| Epoch | Mean weighted training loss | Validation accuracy | Balanced accuracy | Macro precision | Macro recall | Macro-F1 | Weighted F1 | High precision | High recall | High F1 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 0.742935049 | 0.803793103 | 0.664729713 | 0.627362783 | 0.664729713 | 0.634995404 | 0.801868526 | 0.447721180 | 0.684426230 | 0.541329011 |
| 2 | 0.589784445 | 0.816206897 | 0.662376364 | 0.680058130 | 0.662376364 | 0.664049832 | 0.820618071 | 0.597765363 | 0.438524590 | 0.505910165 |
| 3 | 0.544940808 | 0.810000000 | 0.673416080 | 0.646362349 | 0.673416080 | 0.658631751 | 0.815509155 | 0.503571429 | 0.577868852 | 0.538167939 |
| 4 | 0.519360889 | 0.809655172 | 0.684345850 | 0.650795880 | 0.684345850 | 0.665686463 | 0.816439890 | 0.513986014 | 0.602459016 | 0.554716981 |

The validation metrics above use only the unchanged **2,900-row Stanford validation view**, with support Low 2,131 / Moderate 525 / High 244. Full precision, per-class precision/recall/F1, supports, prediction distributions, confusion matrices and source-referenced predictions are retained in `runs/C/validation-epoch-1` through `validation-epoch-4` artifacts. Training metrics use the 22,971-row training pool and comprise weighted loss and optimizer diagnostics; no extra training-set prediction pass was performed.

| Epoch | Optimizer attempts (cumulative) | Successful updates (cumulative) | AMP skips (cumulative) | Adapter/classifier safetensors SHA-256 |
| --- | ---: | ---: | ---: | --- |
| 1 | 1436 | 1433 | 3 | `4902f4ec10bf3366b20c8d33db8b222a5d71d5068bc06d4ffc3335b3dc22864a` |
| 2 | 2872 | 2868 | 4 | `8dcada531a8aaec5fdc34dd26654a0b782245bd66babaab8d52a34f76196bebe` |
| 3 | 4308 | 4304 | 4 | `7eaa94ccdc0c7289781f5b327ec37f29f7d33ad7fc6c0dfe6c2986acb4ce29a6` |
| 4 | 5744 | 5740 | 4 | `a2605f645e9d3cba08e42aae597a177d635fc58a4d9828cc3204f15f6d618f61` |

Each epoch also has tokenizer files, adapter configuration, optimizer/scheduler/scaler/RNG state and a complete `hashes.json`. All checkpoint file hashes are preserved in the machine-readable verification report.

Training token lengths: median 60.0; p90 183.0; p95 253.0; p99 505.2999999999993; maximum 1095. At fixed max length 256, 1110 / 22971 records (4.832180%) are truncated. Original source text remains unchanged.

Runtime: Python 3.13.7, PyTorch 2.8.0+cu128, Transformers 4.57.1, PEFT 0.17.1; NVIDIA GeForce RTX 2050 on CUDA 12.8. Fixed seeds with deterministic algorithms in warn-only mode do not guarantee bitwise CUDA replay. The expected new-classifier initialization and memory-efficient-attention nondeterminism warnings were recorded. AMP skips are reported above, not hidden or used to change settings.

## Final verification and stop boundary

The existing pure saved-prediction reconciliation verified all 11,600 C validation predictions against their original rows and metrics. **96 checkpoint-file hashes across 12 A/B/C epoch checkpoints matched**. The pre-intake 185 FT-1/source files and 447 historical/application protected files remained unchanged. The supplied package, DEV60, original v1 model/reference/cohorts, A/B checkpoints and historical reports remain preserved. No dependency installation, network connection, database access or application startup was needed.

Verification commands:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-1/intake_rev90.py verify
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B .tmp/priority-model-v2/ft-1/model-c-intake/rev90-262491055f772897/complete_rev90_report.py
```

No retraining, selection or further evaluation follows this report. The future 90-case **final test is separate from these 90 synthetic training examples**. No final-test accuracy or 90% pass claim exists. The operational labels remain Low/Moderate/High faculty-attention recommendations; Urgent remains separate.

New source/documentation: `tools/concern-ai/priority-model-v2/ft-1/intake_rev90.py` and this report. New ignored artifacts comprise the REV90 intake folder, C registration files, `runs/C/` checkpoints/history/validation outputs, and `logs/train-C.txt` / `logs/train-C.exit.json`. All full hashes, metrics, provenance qualification and boundaries are indexed by the REV90 completion manifest.
