# FT-4R R1 execution and preservation report

Completed November 11, 2026 (Asia/Manila). Exactly one frozen Rubric v2.1 deterministic overlay was evaluated once with frozen D3. No neural training, new examples, probability-threshold tuning or application integration occurred.

**Development champion: D3.** R1 did not beat D3. All four priority-metric criteria tie exactly; D3 wins the fifth criterion because a single model is simpler than a hybrid overlay. No Possible Urgent metric entered selection.

## Protocol, evidence source and pre-evaluation checks

D3: `.tmp\priority-model-v2\ft-2\runs\D\epoch-3`, adapter/classifier SHA-256 `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`. The full checkpoint-file set matched its historical hashes; all52 trained adapter/classifier tensors loaded exactly. Base `FacebookAI/xlm-roberta-base` revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`; class order0=Low,1=Moderate,2=High. Possible Urgent is separate metadata. D3 was not modified.

The authoritative attached request was preserved byte-for-byte as `FROZEN_PROTOCOL.md`. `author_rules.py` authors `RULES.json` using only the supplied abstract rubric definitions; it has no evaluation-file reads. The author has prior project context, which prevents claiming cognitive blinding. No DEV60 text/IDs, forensic category wording, Stanford/UPenn/final evaluation phrases or individual-error templates were consulted during rule authoring. No evaluation records were parsed until after the complete freeze.

The complete multilingual dictionary, eight flag definitions, normalization behavior and precedence are preserved in `RULES.json`, `overlay.py` and the frozen config. Normalization uses NFKC/casefold, explicit apostrophe/contraction normalization and whitespace collapse. Clause-local conjunctions combine academic objects, actual impact, required actions, major consequences, recurrence and timing. Explicit hypothetical/resolved/negated evidence is suppressed according to the finite patterns. Prior help may connect to an immediately following unresolved-impact clause within320 characters.

The implemented precedence is exactly:

1. G AND H -> High + Possible Urgent.
2. (C AND D) OR (E AND (D OR C)) OR (F AND B) OR (G AND D) -> High.
3. A AND none of B/C/D/E/F/G -> Low.
4. Otherwise D3 Low AND B -> Moderate.
5. Otherwise retain D3. Possible Urgent is false outside rule1.

A=no current impact; B=current impact; C=accumulated/repeated impact; D=major consequence; E=unresolved after prior help; F=multiple major requirements; G=critical required-action blocker; H=explicit imminent required-action timing. No alarming word, sentiment, emotion, absent negative vocabulary or deadline word alone selects High. Rule5 retains D3 when evidence is insufficient; no unapproved High-to-Moderate rule was added.

Six pre-evaluation test methods passed, including24 newly authored fictional sentinels covering eight requested behaviors in English/Cebuano-English/Taglish. Further checks cover alarming words alone, negation/conditionals, exact precedence, absence of no-impact evidence and rejection of Urgent as a class. These use explicit D3 stubs to isolate overlay mechanics, not fabricated claims of model accuracy. A separate three-string fictional D3 plumbing pass verified loading before the seal. No sentinel is training or evaluation evidence.

| Frozen artifact | SHA-256 |
| --- | --- |
| `tools\concern-ai\priority-model-v2\ft-4r\FROZEN_PROTOCOL.md` | `6d651f330d06f8268a50495032b36ef6c513aaa31b35c3593adf8029e3e93d12` |
| `tools\concern-ai\priority-model-v2\ft-4r\RULES.json` | `be59b30b1f4a3f7d5a9ff56e6a8e8f672c753e7ba3775c7b59e84b12130e8cc1` |
| `tools\concern-ai\priority-model-v2\ft-4r\overlay.py` | `afaebc094b54bbf357c4ede9b6d729a95fb186671076376c7592e2249ec976c1` |
| `.tmp\priority-model-v2\ft-4r\config.frozen.json` | `277fd8fb8701e0220be687fc2b78cf6930be666c00cd1de3eda021e5bd22f756` |
| `.tmp\priority-model-v2\ft-4r\freeze-seal.json` | `4ca1e47e8720700ad95de5dbd05fa69d98840e46d8c728daaa1f07055993568d` |

The seal also binds authoring/test/execution helpers, original model-loader/core sources, sentinel evidence and preservation snapshot. All seals and checkpoint hashes were checked again immediately before and after scoring. No pattern, synonym, conjunction, normalization rule or precedence changed after DEV60 was inspected.

## One-shot priority results

Only original `concern_text` was model/overlay input; labels, rationales, language and escalation metadata were excluded from decision inputs. D3 uses historical max_length256/batch8/CUDA fp16 inference; the deterministic overlay sees complete original text. D3 aggregate predictions exactly reproduced the historical baseline.

| System | Accuracy | Balanced accuracy | Macro-F1 |
| --- | ---: | ---: | ---: |
| D3 | 53.333333% | 57.160494% | 0.542654814244 |
| R1 | 53.333333% | 57.160494% | 0.542654814244 |

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.687500000000 | 0.611111111111 | 0.647058823529 | 18 | 16 |
| Moderate | 0.343750000000 | 0.733333333333 | 0.468085106383 | 15 | 32 |
| High | 0.833333333333 | 0.370370370370 | 0.512820512821 | 27 | 12 |

Confusion matrix: actual rows / predicted columns, Low / Moderate / High.

```text
11  7  0
 2 11  2
 3 14 10
```

Prediction distribution: `{'Low': 16, 'Moderate': 32, 'High': 12}`. Original model-truncated inputs: 0/60.

## Overrides

Total changed priority predictions: **0**. Correct override outcomes: 0; incorrect override outcomes: 0. Wrong-to-correct rescues: 0; correct-to-wrong harms: 0; wrong-to-different-wrong: 0.

| Direction | Count | Correct | Incorrect |
| --- | ---: | ---: | ---: |
| Low->Moderate | 0 | 0 | 0 |
| Low->High | 0 | 0 | 0 |
| Moderate->Low | 0 | 0 | 0 |
| Moderate->High | 0 | 0 | 0 |
| High->Low | 0 | 0 | 0 |
| High->Moderate | 0 | 0 | 0 |

Rule usage: `{'R5': 59, 'R2': 1}`. A triggered rule that returns the existing D3 label is not counted as an override.

| Evidence flag | Recognized cases |
| --- | ---: |
| `explicit_no_current_impact` | 0 |
| `explicit_current_impact` | 10 |
| `explicit_accumulated_or_repeated_impact` | 4 |
| `explicit_major_consequence` | 1 |
| `explicit_unresolved_after_help` | 0 |
| `explicit_multiple_major_requirements` | 0 |
| `explicit_critical_blocker` | 1 |
| `explicit_imminent_deadline` | 0 |

## Separate Possible Urgent diagnostic

| TP | FP | FN | TN | Precision | Recall | F1 |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 0 | 0 | 9 | 51 | 0.000000000000 | 0.000000000000 | 0.000000000000 |

Human-positive support9; human-negative support51. No positives were predicted. Precision is mathematically undefined without predicted positives and is reported as0 under the documented zero-division convention. This is a binary diagnostic of separate metadata, never a fourth model class, safety validation or priority-selection criterion.

## Acceptance and interpretation

A: overall accuracy>=90%: **FAIL**.

B-Low: recall>=90%: **FAIL**.
B-Moderate: recall>=90%: **FAIL**.
B-High: recall>=90%: **FAIL**.

B-overall: every class recall>=90%: **FAIL**.

All priority criteria are identical to D3. The overlay supplied no measured priority improvement and missed all9 human Possible Urgent positives. Six passing sentinel tests establish mechanical examples and precedence only; they do not establish coverage on naturally phrased/code-switched concerns. Zero recognized no-impact/unresolved-help/multiple-major/imminent flags must not be interpreted as proof those concepts were absent from the concerns.

The narrow finite dictionaries, morphology, negation scope, clause locality and cross-clause co-reference are coverage limitations. This implementation recognizes literal compositions rather than general multilingual semantics. No synonym or rule was added after evaluation, and no individual missed case was inspected for repair. No alternative overlay was run.

DEV60 is repeatedly used development evidence; these results establish neither unseen generalization nor clinical/counseling/safety-risk or validated UCLM accuracy. Existing human-review qualifications remain: guided research-team sign-off is not independent expert validation, and prior project context means origin approval is not proof of generation lineage.

## Preservation and execution

All 305 protected input/source hashes matched before/after scoring and reporting, including v1 references, DEV60, D3/H3/FT-1/FT-2/FT-3 evidence, the prior forensic analysis and FT-4E. Original checkpoint/model weights were only read. D3 re-inference matched its full historical aggregate metrics. Aggregate metrics were independently reconstructed from the saved confusion matrix; all override accounting and binary diagnostics were checked arithmetically.

Machine outputs are aggregate-only. They contain no DEV60 text, case IDs, rationales or per-case predictions/evidence. Canonical digests of the in-memory source order, D3 logits and decision traces bind the run without exporting case-level data. No additional model or overlay evaluation was used for reporting.

No database/application access, training, optimization, threshold search, synthetic-data creation, Stanford-test/UPenn/future-final inference or integration occurred. The loader emits a temporary random-classifier initialization warning before all saved D3 head tensors are loaded and equality-checked; no random head was used for predictions. No integrity, sentinel, baseline-drift or scoring errors occurred. Fixed-seed CUDA bitwise replay across environments is not guaranteed.

New source files are confined to `tools/concern-ai/priority-model-v2/ft-4r/`: `author_rules.py`, `RULES.json`, `overlay.py`, `test_sentinels.py`, `FROZEN_PROTOCOL.md`, `experiment.py`, `report.py`, `EXECUTION_REPORT.md`. New machine evidence stays under ignored `.tmp/priority-model-v2/ft-4r/`. Existing application, production behavior, local-validation, sentiment/model_spec and historical experiment files remain unchanged.

Exact Python commands, from repository root:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4r/author_rules.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4r/test_sentinels.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4r/experiment.py prepare
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4r/experiment.py score
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4r/report.py
```

The authoritative attachment was copied byte-for-byte to the new protocol file using an exclusive binary write before freezing. A PowerShell `Get-FileHash -Algorithm SHA256` check also confirmed the D3 adapter hash. All protocol/dictionary/overlay/config/seal hashes are above and in the completion manifest.

Stop: D3 remains the development champion. No R2, pattern changes, final cohort use or application integration follows.
