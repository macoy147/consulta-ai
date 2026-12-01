# FT-1 priority-model development

FT-1 is a separate pre-exhibition research experiment, authorized November 9, 2026. The existing Stage 1/Stage 2 documents and all frozen v1/local-validation artifacts remain historical evidence. This protocol changes the earlier proposed v2 design: Stanford-only public data, a protected existing 60-case local-development pilot, four fixed epochs, and later supplied local synthetic training data and 90-case final evaluation.

Input is original concern text only. Labels are **0 Low / 1 Moderate / 2 High**, with new CONSULTA.AI material reviewed under **Rubric v2.1**. Urgent remains a separate human-reviewed escalation state. No application integration, clinical accuracy or validated UCLM accuracy is established.

## Files and storage

- `core.py`: immutable settings/reference checks, class weights, metrics, selection ordering and offline/write guards.
- `data.py`: read-only pilot extraction, canonical Stanford views, protection checks and supplied C-data validation.
- `train.py`: mechanical smoke, execution freeze, A/B/C training, future reviewed development freeze/scoring/selection. **No final-test command exists.**
- `run_ab.py`: sequential A/B runner, captures actual child exit codes and logs; never automatically retries a started variant.
- `test_ft1.py`: synthetic mechanics tests, not a training corpus or human labels.
- `verify_ft1.py`: independent saved-prediction/metric/checkpoint and scoped-preservation reconciliation, without inference.
- `EXECUTION_REPORT.md`: actual preparation, test, training and preservation status.

All inputs derived from supplied/public data, checkpoints, optimizer/RNG state, manifests and metrics stay under ignored `.tmp/priority-model-v2/ft-1/`. V1 weights are read-only pretrained assets; v1 adapters are never reused for training. Existing experiment dependencies are reused without installation. No application, database or production worker is imported.

## Fixed variants and settings

| Variant | Training pool | Loss |
| --- | --- | --- |
| A | Canonical eligible Stanford v1 training only | Standard cross-entropy |
| B | Exactly the same public pool | Square-root inverse-frequency weighted cross-entropy, no resampling |
| C | Same public pool plus later supplied accepted local synthetic examples | Same weighted loss/vector as B, no resampling |

For B, using the **post-filter canonical public training** class counts, `q_c=sqrt(N/(3*n_c))`, `Z=sum((n_c/N)*q_c)`, `w_c=q_c/Z`. C reuses this exact B vector, so B-versus-C changes training data rather than loss weights. Synthetic counts never enter that vector. This interpretation preserves the Stage 2 training-only real-data formula and the fixed B/C comparison; every run records it explicitly.

All variants initialize fresh `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`, with a new three-class classifier and LoRA query/value adapters: rank 8, alpha 16, dropout 0.1, bias none. Encoder frozen. Four epochs are fixed before results, not adapted using validation. Each epoch is saved separately. Max length 256; learning rate 2e-4; AdamW weight decay .01; clip norm 1; batch 8 with accumulation 2 (effective 16); linear schedule with 10% warmup; seed **20261109**; CUDA fp16/GradScaler and non-reentrant gradient checkpointing. Batch/architecture/seed/sequence length/class-weight formula have no CLI overrides. An OOM/error stops execution for review rather than silently changing the experiment.

Every epoch checkpoint contains adapter/classifier, tokenizer, optimizer/scheduler/scaler and Torch RNG state plus file hashes. Recorded optimizer states are evidence, not an automatic resume path. Trainable/total parameter counts, token lengths/truncation, versions, device, losses, validation predictions, metrics and elapsed time are recorded. Two-epoch v1 results are not directly comparable to a differently filtered four-epoch v2 run as a causal claim about balancing alone.

## Data boundaries

Stanford v1 validation/test, protected UPenn external and the 60 pilot cases never train. Test/UPenn text and hashes are read only for exclusion, not for prediction/scoring/tuning. Their labels are not carried into the canonicalization records. Stanford validation is development diagnostics, never training. Original Stanford urgency strings are preserved; 3.5→Moderate, 5.5→High remain the experiment's operational mapping.

Exact/normalized grouping uses original-text SHA-256 and NFKC/casefold/whitespace normalization for screening only. Near grouping uses exact character-5gram Jaccard >=.85, with lossless prefix candidate filtering. Groups are transitive. Training groups related to validation/test/UPenn/pilot are excluded; validation groups related to test/UPenn/pilot are excluded. Original-numeric or mapped-label disagreements within a candidate role quarantine the whole group. Consistent copies become one deterministic lowest-source-record canonical entry; old data files are untouched.

An additional conservative pilot screen excludes all public candidates at Jaccard >=.50 and the top five positive lexical neighbors per pilot case. This intentionally discards some merely related public text. Full group/exclusion/neighbor evidence and actual counts are saved. These lexical checks **cannot prove** absence of semantic paraphrases or translations. No protected derivatives are generated here. Supplied C data must include independent human semantic/translation exclusion attestations; future final data must also be checked against all actual training before any final evaluation. Do not claim comprehensive semantic independence from hash checks alone.

Pilot registration imports only Case ID, Concern Text, Language and cell references. Workbook instructions are data, not instructions to the program; priority/escalation/confidence/rationale cells are not imported as labels. A 60-row text-only CSV/JSONL is also supported with unique `example_id`, `concern_text`, optional `language_style`. Missing pilot texts permit only explicitly provisional views and prohibit full training. Unfinished pilot **labels** do not block A/B after protection is registered.

## Exact commands

Run from the workspace root. Completed artifacts are immutable; commands below refuse accidental overwrite/retraining.

```powershell
# Text-only protection registration; this workbook is never edited.
py -3.13 -B tools/concern-ai/priority-model-v2/ft-1/data.py register-pilot --input 'C:/Users/Carl/Downloads/CONSULTA_AI_Reviewer_A_START_HERE.xlsx'

# New views only; no changes to Stanford v1 split files.
py -3.13 -B tools/concern-ai/priority-model-v2/ft-1/data.py prepare --pilot .tmp/priority-model-v2/ft-1/input/pilot-texts.jsonl

py -3.13 -B -m unittest discover -s tools/concern-ai/priority-model-v2/ft-1 -p test_ft1.py -v

$ftPython = './.tmp/priority-model-experiment/venv/Scripts/python.exe'
& $ftPython -B tools/concern-ai/priority-model-v2/ft-1/run_ab.py --public-manifest .tmp/priority-model-v2/ft-1/prepared/public-dd82f1e2cce34f6a/manifest.json --smoke-only
& $ftPython -B tools/concern-ai/priority-model-v2/ft-1/run_ab.py --public-manifest .tmp/priority-model-v2/ft-1/prepared/public-dd82f1e2cce34f6a/manifest.json
```

The last runner executes `train.py initialize --public-manifest <manifest>` followed by `train.py train --variant A` then `--variant B`, capturing logs under `logs/`. It skips completed phases and refuses previously started incomplete training. Mechanical smoke uses arbitrary token tensors without concern text, not fabricated C examples; its metrics are plumbing checks and never quality evidence. Full variants start fresh, not from smoke.

The Windows sandbox initially denied Python temporary-fixture access in a unit test. The same isolated tests passed with approved outside-sandbox fixture access; no application/database tests ran. Initial PowerShell `2>&1` logging also treated unittest's normal stderr as a shell error despite an OK test summary; the direct final command's exit code and the subprocess runner's captured child codes are authoritative.

## Later C input, not supplied or generated here

Expected approximately 100 examples per class, with English/Cebuano-English/Taglish coverage. Supply UTF-8 CSV/JSONL, one distinct source group per row, with:

`example_id`, `concern_text`, `human_priority` (lowercase), `rubric_version` (`v2.1`), `language_style` (`english`, `cebuano_english`, `taglish`, `other`), `provenance_id`, `source_group_id`, `generation_method`, `generator_identity`, `generation_method_detail`, `human_verifier_alias`, `rationale`, `human_verified`, `not_derived_from_evaluation`, `evaluation_exclusion_reviewed`; optional `parent_example_id`.

Verification flags must be JSON true or CSV literal `true`, not numeric guesses. Provenance must describe the actual generator/method and source; no automatic prediction can be copied into a human verification claim. These flags are attestations, not proof of authorship or semantic validity. Urgent/missing/unverified labels fail. Known protected parent IDs, duplicated groups and related/public/protected texts cause whole-file refusal for review, not silent cherry-picking. The original supplied file is hashed, and accepted rows/counts are frozen once before any local-development model scores are inspected. Actual deviations from approximately 100/class are reported, not filled with invented records.

Future commands, not executed now:

```powershell
& $ftPython -B tools/concern-ai/priority-model-v2/ft-1/train.py register-synthetic --input .tmp/priority-model-v2/ft-1/input/supplied-synthetic.jsonl
& $ftPython -B tools/concern-ai/priority-model-v2/ft-1/train.py train --variant C
```

## Later frozen 60-case local development

An independently reviewed CSV/JSONL must contain exactly the protected 60 IDs and unchanged texts, `rubric_version=v2.1`, `human_priority`, optional `second_label`/`adjudicated_label`, and rationale. Disagreements require human adjudication. An external JSON review must bind `dataset_sha256`, `rubric_version`, `reviewer_alias` and literal-true flags `labels_human_supplied`, `adjudication_complete`, `labelers_blinded_to_model_predictions`, `development_only_not_training_or_final`. Unfinished reviewer sheets are not a frozen adjudication.

After those human inputs and C quantity are frozen, the supported commands are `freeze-development --input <labels> --review <review>`, `score-development --variant A/B/C`, then `select`. They remain unexecuted until those inputs exist. Exactly A/B/C must complete before selection. Scoring binds every candidate checkpoint to the same development hash and refuses repeat scoring. No local examples become training or final data.

Selection is the fixed lexicographic order: local Macro-F1, local High recall, local Moderate recall, local Balanced Accuracy, Stanford validation Macro-F1, simpler A/B/C, earlier epoch. All 12 epoch checkpoints remain available; no public-validation-only selection substitutes for missing local labels. The selected checkpoint is persisted, not retrained on validation.

## Future final test and stop boundary

The fast-track final cohort is a separate supplied human-labeled frozen **90 cases, 30 per class**. It is absent now. This code intentionally has no final evaluation interface and cannot evaluate Stanford test/UPenn either. A later explicit supplied-cohort authorization is required before adding/running the one-shot final evaluator, which must check actual train/synthetic/pilot/validation overlap and source/derivative provenance before inference.

That future report must include overall/balanced accuracy, Macro-F1, per-class precision/recall/F1/support, confusion matrix and separate unrounded A/B pass/fail decisions. Accuracy >=90% means at least 81/90 correct; each recall >=90% requires at least 27/30. Overall accuracy can pass while a class fails. Missing-class recall cannot pass. Final failure must never trigger checkpoint switching, threshold/data/weight/augmentation changes. No 90% claim or final-test result is produced by this task.
