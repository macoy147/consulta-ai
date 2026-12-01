# FT-1 execution checkpoint

November 9, 2026 (Asia/Manila). Preparation, A/B implementation, 23 contract tests and CUDA mechanical smoke are complete. A completed all four epochs; B is in progress. The final completion entry below will record the complete outcome. No local-development selection, C training or final-test evaluation is authorized by unfinished input files.

## Inputs and preparation

The supplied `/mnt/data/CONSULTA_AI_Reviewer_A_START_HERE.xlsx` path is not mounted on this Windows host. The exact-filename local copy was found at `C:/Users/Carl/Downloads/CONSULTA_AI_Reviewer_A_START_HERE.xlsx`. Its SHA-256 is `ba1f6813788e8c0eba9a9b89aaf38b12cdb10b6c7132a050be03c63f0aeba65d`. The case table is `START HERE - CASES!A8:C67`. A `(1)` copy has different workbook bytes but the same 60 concern texts. No workbook was modified; only the exact-filename supplied workbook was registered. No priorities/escalation/confidence/rationale cells were imported. New text-only registration hash: `dd82f1e2cce34f6abaffa382ba2c1af52750067ef80bce68772e428891a12d8d`.

| FT-1 canonical view | Low | Moderate | High | Total |
| --- | ---: | ---: | ---: | ---: |
| Training | 16,844 | 4,086 | 1,951 | 22,881 |
| Stanford validation | 2,131 | 525 | 244 | 2,900 |

The views preserve original Stanford text/urgency values and existing split roles. Exact/normalized/near grouping, conflict filtering and protected pilot lexical exclusions are documented in the README. Current view hashes:

- Training: `1e5c7dbb4dbe0c360e19acb2d832745724eb42b8c5a1d0c961d20e9182322315`.
- Validation: `8eadd361912cd7775679d3f9e262e4992133766eacc5ac2c7adc29f03563dcc7`.
- Full exclusions/group evidence: `.tmp/priority-model-v2/ft-1/prepared/public-dd82f1e2cce34f6a/audit.json`.

B/C weights, from canonical public training only: **0.7411413538009973 / 1.5047850979399136 / 2.1776848418213812**. C keeps that same vector; C examples have not been supplied or fabricated. These numbers are not calculated from pilot, validation, test or UPenn labels.

## Verification and execution

**23 contract tests passed** in the final direct test command (exit 0), including original-text grouping, protected test/UPenn/pilot exclusion, prefix-near matching against exhaustive fixture pairs, conflict quarantine, exact selection ordering, C input gates, class-weight normalization, three-class metrics and distinct accuracy/recall criteria. Initial sandbox temporary-fixture refusal and PowerShell stderr-log behavior are recorded in the README; the approved direct rerun passed.

CUDA smoke passed A and B: tokenizer/base loading, finite standard/weighted loss, actual backward/parameter updates, adapter/head writing, hash generation, reload and metrics. Inputs were arbitrary token tensors without concern texts; this is no quality estimate or synthetic C corpus. The environment is existing Python 3.13.7, PyTorch 2.8.0+cu128, Transformers 4.57.1, PEFT 0.17.1 on NVIDIA GeForce RTX 2050 (4 GB). No dependency installation or model download occurred. Expected new-head and CUDA nondeterminism warnings were recorded; smoke reload logits matched. PEFT also warned about a remaining configuration attribute when unloading a fresh mechanical adapter for reload; the smoke numerical reload check passed.

Exact commands and future-input contracts are in [README.md](README.md). Full supervised stdout/exit evidence, frozen settings/source hashes, checkpoint hashes and validation metrics are under ignored `.tmp/priority-model-v2/ft-1/`. Four epochs per variant and all learning settings were frozen before full training. Every epoch is retained; Stanford validation is diagnostic only. No winner is selected until adjudicated Rubric v2.1 pilot labels and the prescribed variants are complete.

## Current stop conditions

- C: waiting for a supplied, human-verified, provenance-complete local synthetic training file.
- Local development: texts protected, but no frozen adjudicated v2.1 label file/review is registered.
- Selection: waiting for those inputs and completed A/B/C candidate development scoring.
- Final test: absent; no final evaluator command exists, and no Stanford-test/UPenn/new-final inference is run.
- Integration: not performed; Laravel, working database, configuration, Cardiff, existing workers, local-validation and frozen v1 evidence remain protected.

## Full A/B completion

A completed four epochs in **2427.910969 seconds**. All four epoch adapter/head/tokenizer and optimizer/RNG checkpoints are retained. A had 5,724 optimizer-step attempts, 5,721 updates and three GradScaler skips. Its trainable/total parameter counts are 887,811 / 278,933,766.

| A epoch | Stanford validation accuracy | Balanced accuracy | Macro-F1 | High precision | High recall | High F1 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 0.827586207 | 0.621962605 | 0.648923780 | 0.585858586 | 0.475409836 | 0.524886878 |
| 2 | 0.826206897 | 0.640885296 | 0.656934714 | 0.632653061 | 0.381147541 | 0.475703325 |
| 3 | 0.830000000 | 0.652552526 | 0.665741485 | 0.565420561 | 0.495901639 | 0.528384279 |
| 4 | 0.828275862 | 0.665276010 | 0.670937465 | 0.556034483 | 0.528688525 | 0.542016807 |

These are diagnostic Stanford-validation results, not local-development or final-test results and not a selected model. Actual full-precision metrics, per-class supports/distributions, confusion matrices and predictions are retained per epoch.

Public training token lengths: median 61, p90 183, p95 253, p99 506, maximum 1095; **1,110 / 22,881** truncated at the fixed 256 tokens. Original text remains intact.

B, final independent reconciliation and scoped preservation verification are pending. No final-test results exist.
