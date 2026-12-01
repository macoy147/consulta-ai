# FT-2 forensic audit and second-stage adaptation

November 11, 2026 (Asia/Manila). FT-1 v1/A/B/C, REV90, DEV60 and historical reports remain immutable. New artifacts are isolated under `.tmp/priority-model-v2/ft-2/`. No application integration or final-test use is authorized by this experiment.

## Execution checkpoint

All authorized phases completed. No scoring/loading/mapping bug was found; FT-1 evidence was not regenerated. D and E each completed the frozen three sampling epochs from C1, then only their predeclared final checkpoints were scored once on frozen DEV60. D won the primary Macro-F1 criterion. Neither variant reached either 90% interpretation. All original evidence was preserved; no further tuning, final-test evaluation or application integration follows.

## Phase 1: forensic findings

- Class mapping remains 0 Low / 1 Moderate / 2 High in original registered human references, training targets/configuration, classifier columns, argmax conversion, serialized prediction probabilities/labels and reports. All 720 historical DEV60 prediction records reconcile with the same original labels and checkpoint bindings.
- Selected C1 adapter/classifier SHA-256 is `4902f4ec10bf3366b20c8d33db8b222a5d71d5068bc06d4ffc3335b3dc22864a`. All **52 saved tensors**, including four classifier tensors, match runtime parameters bit-for-bit. LoRA is active. A clean-base loader and the historical fresh-adapter/unload loader give identical logits on three fictional unlabeled implementation sentinels (maximum difference 0). The sentinels are not evaluation evidence.
- The pinned FacebookAI/xlm-roberta-base revision remains `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`. Existing model/reference and tokenizer hashes passed. Base/checkpoint tokenizers agree on sentinel input IDs. DEV60 text is passed as the original `concern_text`, verified against source workbook fields and text hashes. Metadata/rationale/escalation sentinels do not change tokenizer input.
- Public-only B/C weights remain Low/Moderate/High order: 0.7411413538009973 / 1.5047850979399136 / 2.1776848418213812. No index inversion was found.
- Expected new-head initialization and leftover PEFT-configuration warnings during base construction do not imply missing trained weights: exact runtime tensor checks passed. The initial forensic sentinel process also emitted a CUDA determinism warning before the FT-2 runtime environment was installed; no model was trained or modified in that process. FT-2 sets the existing CuBLAS workspace option before runtime initialization. CUDA bitwise replay is not guaranteed.

No scoring bug was established, so no historical model, scorer, metric, label, text or report was corrected or overwritten. New implementation tests verify saved audit results, argmax ordering, source-field isolation, lower-rate C1 initialization, deterministic sampling and data boundaries. They use no application/database/network test fixtures.

## Phase 2: evidence-backed error analysis

Only aggregate categories are exported. DEV60 is development data; no concern text, paraphrase, transformation or augmentation enters FT-2 training.

- All 12 routine information/planning/concept requests were wrong: nine High, three Moderate. This accounts for every Low→High error.
- High→Moderate occurred in 22/27 High cases. Accumulated impact, progression approval blockers, repeated project problems and time-critical active blockers were not recognized as High under the local rubric. None of the nine same-day active-blocker cases was correct.
- Moderate cases were closer to the public model's common technical/submission problem domain: 11/15 correct; all three multiple-task/declining-performance cases and all three withdrawal-while-passing cases were correct.
- English 6/20, Cebuano-English 5/20 and Taglish 4/20 were correct. Failure exists in English as well as code-switched language; a language-only explanation is unsupported.
- Only 90/22,971 = **0.391798%** of C's unique training pool was local rubric material, with no local replay emphasis. More fundamentally, forum response urgency/actionability is an ordinal proxy, not the same construct as local academic impact. Public-source inspection found original High posts that were routine clarification/edit requests and original Low posts describing missed work or institutional discussion.

Operational-label/domain mismatch and insufficient local-rubric exposure are supported hypotheses. Their relative causal contribution is not established by a controlled causal ablation. Keyword/sentiment shortcuts may explain some escalation errors, but no attribution experiment proves those features caused the decisions. Full aggregate counts are in `preparation/C1-error-taxonomy-aggregate-only.json`.

## Phase 3: frozen training composition and qualifications

The public foundation is preserved in C1, already adapted on the same 22,881 eligible canonical Stanford TRAINING records. FT-2 replays a conservative rubric-aligned subset, not Stanford validation/test or UPenn.

| Second-stage source | Low | Moderate | High | Total |
| --- | ---: | ---: | ---: | ---: |
| Public-training subset, proposed rubric labels | 35 | 40 | 4 | 79 |
| Accepted local REV90 | 30 | 30 | 30 | 90 |
| Combined unique training corpus | 65 | 70 | 34 | 169 |

The local-90 has 30 English, 30 Cebuano-English and 30 Taglish examples. Its original artifact hash remains `9b05b037498bddfe181b031ddf09beab5a597de6c8dae63cfe1032d50eda810e`; original source text, labels, source groups and review provenance are preserved. Its unchanged evaluation-exclusion gate passed again. The review remains guided research-team sign-off, not independent expert validation.

No additional synthetic examples were generated, and no new human attestation was fabricated. Public labels are explicitly **AI-assisted proposed operational labels, not human/expert ground truth**. Every retained record preserves original public ID, text/hash, numeric urgency, original priority and a separate proposed rubric label/rationale. Initial broad proposals were conservatively reviewed; off-topic, historical, resolved, ambiguous-severity and redundant examples were excluded rather than forcibly mapped. The initial 125-proposal file remains historical; 79 reviewed records are used. No public urgency class name was automatically treated as an equivalent local rubric class.

Only four public High proposals met the conservative review boundary. Balanced sampling repeats these few records, limiting public High diversity; most High diversity comes from accepted local examples. This is a material limitation. All public examples come from the already protected canonical training view, and the local-90 gate excludes overlap with that entire public pool and available protected cohorts. Original grouping/protected-source safeguards remain unchanged. UPenn remains external evidence and is not used for training.

## Phase 4: frozen D/E protocol

**FT-2 is not trained from scratch.** Both variants start from a fresh read-only copy of the trained C1 adapter AND classifier on the exact pinned pretrained base. All 52 loaded tensors must match C1 before any update. The base encoder stays frozen; existing rank-8/alpha-16/dropout-0.1 query/value LoRA and the saved three-class head continue learning. New optimizer state is used for second-stage adaptation.

Common frozen settings: seed 20261111; learning rate 3e-5 (below FT-1's 2e-4); AdamW, weight decay .01; clip 1; effective batch 16 via two batches of 8; max length 256; three sampling epochs, **120 optimizer updates per epoch**; linear schedule, 10% warmup; cross-entropy without additional class-loss weights. A sampling epoch is not a full pass through the 169 unique records.

- D: sample a class uniformly, then a record uniformly from that class's combined public/local pool, with replacement.
- E: sample a class uniformly, choose local with probability .75/public .25, then choose uniformly within the source/class pool, with replacement.

All sampling provenance and actual source/class exposures are retained. There is no F, no early stopping and no intermediate DEV60 evaluation. Exactly the final epoch-3 D and E checkpoints are candidates; all epoch checkpoints remain retained. Frozen DEV60 Macro-F1, High recall, Moderate recall, balanced accuracy, Stanford-validation Macro-F1, simpler D before E, then earlier epoch determine the winner. No thresholds are tuned. Only final checkpoints get a Stanford-validation diagnostic, and these diagnostics do not alter settings or variant count.

## Commands and preservation

All commands use `.tmp/priority-model-experiment/venv/Scripts/python.exe -B` from the repository root:

```text
tools/concern-ai/priority-model-v2/ft-2/forensic.py
tools/concern-ai/priority-model-v2/ft-2/audit_and_prepare.py
tools/concern-ai/priority-model-v2/ft-2/freeze_protocol.py
tools/concern-ai/priority-model-v2/ft-2/test_contracts.py
tools/concern-ai/priority-model-v2/ft-2/experiment.py train D
tools/concern-ai/priority-model-v2/ft-2/experiment.py train E
```

The sequential subprocess runner captures stdout/stderr and actual exit codes under FT-2 `logs/`; it refuses existing logs/started variants. The network/database/write guard confines all experiment mutations to ignored FT-2 storage and prohibits application/private/database inputs. No Laravel, configuration, production worker, Cardiff, v1, FT-1, REV90, DEV60, original public source or historical report is modified. No final-test interface is implemented.

## Phase 5: one-shot development results

| Candidate | Accuracy | Balanced accuracy | Macro-F1 | Low recall | Moderate recall | High recall |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| FT-1 C1 | 25.000000% | 31.234568% | 0.226970560304 | 16.666667% | 73.333333% | 3.703704% |
| D epoch 3 | 53.333333% | 57.160494% | 0.542654814244 | 61.111111% | 73.333333% | 37.037037% |
| E epoch 3 | 50.000000% | 53.333333% | 0.506426006426 | 66.666667% | 60.000000% | 33.333333% |

**Selected: D epoch 3**, by the highest DEV60 Macro-F1. No tie-breaker was needed. Accuracy improved from C1's 25.000000% to 53.333333%, but this is reused development evidence, not untouched-final acceptance.

Checkpoint: `C:\Capstone-Project-CONSULTA.AI-version-3.0\.tmp\priority-model-v2\ft-2\runs\D\epoch-3`.

Adapter/classifier SHA-256: `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`.

A — overall accuracy >=90%: **FAIL**.

B — every class recall >=90%: **FAIL**. Per-class decisions: {'Low': False, 'Moderate': False, 'High': False}.

DEV60 support is Low 18 / Moderate 15 / High 27. Overall 90% requires 54/60 correct; class recalls require at least 17/18, 14/15 and 25/27. Decisions use unrounded counts. Neither candidate passes either interpretation. These are development metrics only.

The observed improvement supports further research into rubric adaptation but does not establish generalization or production readiness. Stronger local emphasis in E did not improve over D; no extra variant or mixing-ratio search was run. No clinical/counseling/safety-risk accuracy is claimed.

### D epoch 3: complete class results

Macro precision 0.621527777778; macro recall 0.571604938272; weighted F1 0.541908154424.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.687500000000 | 0.611111111111 | 0.647058823529 | 18 | 16 |
| Moderate | 0.343750000000 | 0.733333333333 | 0.468085106383 | 15 | 32 |
| High | 0.833333333333 | 0.370370370370 | 0.512820512821 | 27 | 12 |

Confusion matrix: actual rows / predicted columns, Low–Moderate–High.

```text
11  7  0
 2 11  2
 3 14 10
```

Prediction distribution: {'Low': 16, 'Moderate': 32, 'High': 12}.

Stanford-validation Macro-F1 (unchanged public ordinal-proxy labels): 0.548935388309. This is not the local rubric target and was not used to change training settings.

Adapter SHA-256: `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`.

Actual exposures: {'local': 3489, 'public': 2271}; class draws {'low': 1849, 'high': 1971, 'moderate': 1940}. All 90 accepted local concerns were seen. Each variant used 5,760 total draws, not 5,760 new records.

| Epoch | Training loss | Successful updates (cumulative) | AMP skips (cumulative) |
| --- | ---: | ---: | ---: |
| 1 | 1.020839995767 | 119 | 1 |
| 2 | 0.507887225598 | 239 | 1 |
| 3 | 0.358685210658 | 359 | 1 |

### E epoch 3: complete class results

Macro precision 0.563974591652; macro recall 0.533333333333; weighted F1 0.504559629560.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.631578947368 | 0.666666666667 | 0.648648648649 | 18 | 19 |
| Moderate | 0.310344827586 | 0.600000000000 | 0.409090909091 | 15 | 29 |
| High | 0.750000000000 | 0.333333333333 | 0.461538461538 | 27 | 12 |

Confusion matrix: actual rows / predicted columns, Low–Moderate–High.

```text
12  6  0
 3  9  3
 4 14  9
```

Prediction distribution: {'Low': 19, 'Moderate': 29, 'High': 12}.

Stanford-validation Macro-F1 (unchanged public ordinal-proxy labels): 0.588077567167. This is not the local rubric target and was not used to change training settings.

Adapter SHA-256: `0e9a7d5f19cf32a3847afec82caee75cbcc97dcf2e69b21d01651e21d79e2bbf`.

Actual exposures: {'public': 1423, 'local': 4337}; class draws {'low': 1862, 'moderate': 1879, 'high': 2019}. All 90 accepted local concerns were seen. Each variant used 5,760 total draws, not 5,760 new records.

| Epoch | Training loss | Successful updates (cumulative) | AMP skips (cumulative) |
| --- | ---: | ---: | ---: |
| 1 | 0.879950711131 | 119 | 1 |
| 2 | 0.441209805555 | 239 | 1 |
| 3 | 0.319141767104 | 359 | 1 |

## Remaining aggregate error categories

| Category | Cases | C1 correct | Selected FT-2 correct |
| --- | ---: | ---: | ---: |
| routine information planning or concept clarification | 12 | 0 | 9 |
| isolated low assessment with other work okay | 3 | 1 | 1 |
| single missed task | 3 | 2 | 3 |
| repeated quiz failure and persistent difficulty | 3 | 2 | 1 |
| multiple missing tasks and declining performance | 3 | 3 | 3 |
| repeated absence with learning backlog | 3 | 1 | 2 |
| multiple major assessment failures | 3 | 1 | 2 |
| severe accumulated absence and major outputs | 3 | 0 | 2 |
| repeated major project rejection near milestone | 3 | 0 | 2 |
| progression approval blocker near cutoff | 3 | 0 | 1 |
| same day active submission exam or clearance blocker | 9 | 0 | 2 |
| work or caregiving tardiness | 3 | 2 | 1 |
| illness multiple labs and assessments missed | 3 | 0 | 1 |
| unresolved difficulty after previous help | 3 | 0 | 0 |
| withdrawal decision while still passing | 3 | 3 | 2 |

The table describes saved development errors only. It does not authorize copying or paraphrasing these cases into training. Missing the targets ends this experiment; no further adaptation or final-test use is performed.

## Phase 6: verification, files and limitations

Verified 48 FT-2 checkpoint-file hashes across six retained epochs and 5920 saved Stanford-validation/DEV60 predictions. All 317 original FT-1/source files and 447 historical/application protected files match the pre-forensic snapshots. Frozen v1 references and original Stanford/test/UPenn source hashes remain intact. DEV60 labels/text and the original C1 prediction files were not changed.

No new v1 DEV60 baseline was scored: historical v1 public test metrics are from different cohorts and targets and are not a comparable local baseline. FT-1 C1 is the exact same-cohort reference above. Neither Stanford test nor UPenn nor the future final cohort was scored. No database or application service was accessed.

Important limitations: public rubric labels are AI-assisted proposals, four public High examples provide limited diversity, accepted synthetic cases use repetitive templates and guided research-team review, local language coverage is small, DEV60 is reused development data, and CUDA replay is not guaranteed bitwise. These results do not establish validated UCLM or production accuracy.

Final commands (using the same existing Python environment):

```text
tools/concern-ai/priority-model-v2/ft-2/experiment.py score
tools/concern-ai/priority-model-v2/ft-2/complete_report.py
```

Training/scoring were run through a sequential subprocess logger; exact source/commands, stdout/stderr, child exit codes, sampling IDs/source hashes, settings, data hashes and optimizer/RNG checkpoints are stored under the ignored FT-2 root. All six in-memory/forensic contract tests and all child phases exited successfully. No hidden retries or extra variants were run.

New project files are confined to `tools/concern-ai/priority-model-v2/ft-2/`: forensic.py, audit_and_prepare.py, freeze_protocol.py, experiment.py, test_contracts.py, complete_report.py and this report. All datasets, weights, logits/probabilities, manifests and logs remain under ignored `.tmp/priority-model-v2/ft-2/`. Existing v1/FT-1 reports and application artifacts are unchanged.
