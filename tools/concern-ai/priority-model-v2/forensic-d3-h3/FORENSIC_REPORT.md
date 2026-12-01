# D3 versus H3: DEV60 High forensic analysis

Analysis date: November 11, 2026 (Asia/Manila). Scope: saved predictions only; no model inference, training, threshold changes, new variants or FT-4 freeze. All previously completed evidence remains unchanged.

## Verified comparison

Matched all 60 saved predictions per model to the frozen DEV60 ID, text hash and human label, validated fixed argmax/probabilities/confusion matrices, then restricted the paired analysis to all 27 human-High cases. Input token counts match and none of these 27 cases was truncated. Both models use the same three-class vocabulary. Possible Urgent is separate human-reviewed metadata.

D3 recognized **10/27 (37.037037%)** High cases; H3 recognized **5/27 (18.518519%)**. Net loss: five cases / **18.518519 percentage points**. Lost previously correct: **5**; newly correct: **0**; both correct: **5**; both wrong: **17**.

Among human-High cases, D3 predicted `{'Low': 3, 'Moderate': 14, 'High': 10}`; H3 predicted `{'Low': 1, 'Moderate': 21, 'High': 5}`. These are subset distributions, not the full-cohort distributions.

Prediction transition matrix: D3 rows / H3 columns; Low, Moderate, High. This is a paired prediction-transition matrix, not a ground-truth confusion matrix.

```text
 1  2  0
 0 14  0
 0  5  5
```

## Category comparison

Categories reuse the unchanged pre-FT-3 taxonomy in `ft-2/audit_and_prepare.py`; no new case-specific templates or training records were created. Counts within a category are descriptive and very small.

| Existing category | High cases | D3 correct | H3 correct | Lost correct | Gained correct |
| --- | ---: | ---: | ---: | ---: | ---: |
| multiple major assessment failures | 3 | 2 | 0 | 2 | 0 |
| severe accumulated absence and major outputs | 3 | 2 | 1 | 1 | 0 |
| repeated major project rejection near milestone | 3 | 2 | 2 | 0 | 0 |
| progression approval blocker near cutoff | 3 | 1 | 1 | 0 | 0 |
| same day active submission exam or clearance blocker | 9 | 2 | 1 | 1 | 0 |
| illness multiple labs and assessments missed | 3 | 1 | 0 | 1 | 0 |
| unresolved difficulty after previous help | 3 | 0 | 0 | 0 | 0 |

Regressions below mean a D3-correct High prediction became non-High; persistent errors are counted separately.

- **multiple major assessment failures:** lost 2, gained 0; correct 2 -> 0/3; D3 predictions {'Low': 0, 'Moderate': 1, 'High': 2}, H3 {'Low': 0, 'Moderate': 3, 'High': 0}.
- **severe accumulated absence and major outputs:** lost 1, gained 0; correct 2 -> 1/3; D3 predictions {'Low': 0, 'Moderate': 1, 'High': 2}, H3 {'Low': 0, 'Moderate': 2, 'High': 1}.
- **same day active submission exam or clearance blocker:** lost 1, gained 0; correct 2 -> 1/9; D3 predictions {'Low': 2, 'Moderate': 5, 'High': 2}, H3 {'Low': 1, 'Moderate': 7, 'High': 1}.
- **illness multiple labs and assessments missed:** lost 1, gained 0; correct 1 -> 0/3; D3 predictions {'Low': 0, 'Moderate': 2, 'High': 1}, H3 {'Low': 0, 'Moderate': 3, 'High': 0}.

## Language and escalation metadata

| Stratum | High cases | D3 correct | H3 correct | Lost | Gained |
| --- | ---: | ---: | ---: | ---: | ---: |
| language_style: english | 9 | 2 | 2 | 0 | 0 |
| language_style: cebuano_english | 9 | 3 | 1 | 2 | 0 |
| language_style: taglish | 9 | 5 | 2 | 3 | 0 |
| escalation_flag: No | 18 | 8 | 4 | 4 | 0 |
| escalation_flag: Possible Urgent | 9 | 2 | 1 | 1 | 0 |

These are overlapping breakdowns of the same 27 cases, not independent cohorts. Language variants and scenario families are related; no inferential claim of population language accuracy is supported. Possible Urgent results describe the three-class model on that metadata subgroup, not performance of an Urgent classifier or safety detector.

## Score movement and interpretation

Mean saved High softmax score: D3 0.381749410963, H3 0.239527214102; mean change -0.142222196861. High score decreased in 21/27 cases, increased in 6/27. These scores are not calibrated probabilities of safety or faculty action need.

| Category | Mean High score D3 | Mean High score H3 | Change |
| --- | ---: | ---: | ---: |
| multiple major assessment failures | 0.489359 | 0.226289 | -0.263070 |
| severe accumulated absence and major outputs | 0.439062 | 0.252259 | -0.186803 |
| repeated major project rejection near milestone | 0.476994 | 0.459345 | -0.017649 |
| progression approval blocker near cutoff | 0.459915 | 0.565709 | +0.105794 |
| same day active submission exam or clearance blocker | 0.318998 | 0.134511 | -0.184486 |
| illness multiple labs and assessments missed | 0.376192 | 0.191457 | -0.184735 |
| unresolved difficulty after previous help | 0.237230 | 0.057153 | -0.180077 |

On the full DEV60 cohort, D3 High precision/F1 were 0.833333333333/0.512820512821; H3 High precision/F1 were 1.000000000000/0.312500000000. H3's perfect observed High precision comes from only five High predictions; it does not offset 22 missed High cases. Overall accuracy stayed 32/60 despite the lost High detections because non-High-class correct predictions rose from 22 to 27. Macro-F1 fell from 0.542654814244 to 0.536489898990.

The paired artifacts establish a shift in outputs; they do not identify a unique training cause. D3-to-H3 simultaneously adds the approved FT3 material, performs more optimizer updates, changes sampling exposure and uses a different learning rate from FT-2. Corpus composition, optimization effects and public/local rubric mismatch remain hypotheses, not isolated causes. H3 versus G3 is the authorized sampling ablation; neither model should be tuned further from this analysis. No alternate checkpoint, threshold or model was selected here.

## Constraints for a later FT-4 review

The category and transition counts above are the evidence available for a later protocol discussion. This analysis does not freeze any FT-4 corpus, sampling probabilities, loss, steps, learning rate, starting checkpoint or candidate-selection rule. DEV60 is now repeatedly inspected development evidence. None of its concerns, paraphrases, translations or scenario derivatives may enter training. New training sources must be independently originated and remain subject to the existing exclusion gates. An untouched, independently labeled final cohort remains necessary; no target accuracy or integration readiness follows from DEV60.

DEV60 was model-blinded but adjudication included rubric-based operational recommendations; synthetic review was guided research-team sign-off, not independent expert validation. Prior DEV60/project context was present during FT-3 generation; lexical gates/qualified origin approval are not lineage proof.

## Evidence, preservation and execution

| Input | SHA-256 |
| --- | --- |
| Frozen DEV60 | `8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d` |
| D3 adapter/classifier | `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8` |
| H3 adapter/classifier | `09af0d7b974fee4eaa16bf0274ed9f5b829b6ac2097507d706520184df24cf13` |
| Existing taxonomy source | `22cacc015dd693ba0de6090e50f182530470bbb7e87a44f3d47160445d1d6ca1` |

Verified all FT-2 106 artifacts / 7 source files and FT-3 137 artifacts / 11 source files against their completion manifests. Rechecked 264 protected input/source hashes after analysis. No input was modified. Checkpoints were byte-hashed, never deserialized into a model.

Only this new analysis directory and ignored `.tmp/priority-model-v2/forensic-d3-h3/` outputs were created. No application, database, v1, FT-1/FT-2/FT-3 source/evidence, local-validation or frozen protocol was modified. No Stanford test/UPenn/future-final prediction was computed; existing historical files were read for preservation hashing only.

Exact command:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/forensic-d3-h3/analyze.py
```

Outputs: `aggregate-analysis.json`, `category-comparison.csv`, `preservation-before.json`, `analysis-manifest.json` under the ignored analysis root; this aggregate-only report and the standard-library analysis script under the new source directory. No case IDs, concern text, rationales or per-case probability rows are exported.
