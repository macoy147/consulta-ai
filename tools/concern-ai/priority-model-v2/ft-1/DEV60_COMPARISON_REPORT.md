# FT-1 frozen DEV60 comparison and development selection

November 11, 2026 (Asia/Manila). All 12 retained A/B/C epoch checkpoints were scored once through the unchanged protected-development workflow. No model was retrained or modified. DEV60 contains 60 unchanged concerns: Low 18 / Moderate 15 / High 27. Urgent remains outside the three-class model.

**Selected development winner: C, epoch 1.** The decisive field against the runner-up (B, epoch 2) is `local_macro_f1`. Comparisons use full-precision values before formatting; no alternative winner is chosen using the acceptance thresholds.

## Complete checkpoint comparison

| Variant | Epoch | Accuracy | Balanced accuracy | Macro-F1 | High recall | Moderate recall | Stanford-validation Macro-F1 | A accuracy >=90% | B all recalls >=90% |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- | --- |
| A | 1 | 23.333333% | 27.901235% | 0.212619610492 | 3.703704% | 46.666667% | 0.648923779873 | FAIL | FAIL |
| A | 2 | 23.333333% | 29.629630% | 0.191832858500 | 0.000000% | 66.666667% | 0.656934713793 | FAIL | FAIL |
| A | 3 | 21.666667% | 27.407407% | 0.181583615546 | 0.000000% | 60.000000% | 0.665741485295 | FAIL | FAIL |
| A | 4 | 20.000000% | 25.185185% | 0.170837504171 | 0.000000% | 53.333333% | 0.670937465290 | FAIL | FAIL |
| B | 1 | 21.666667% | 27.037037% | 0.185875976407 | 0.000000% | 53.333333% | 0.652521225267 | FAIL | FAIL |
| B | 2 | 25.000000% | 31.851852% | 0.213675213675 | 0.000000% | 73.333333% | 0.654857548316 | FAIL | FAIL |
| B | 3 | 23.333333% | 29.012346% | 0.201177675371 | 3.703704% | 66.666667% | 0.660003886326 | FAIL | FAIL |
| B | 4 | 21.666667% | 27.160494% | 0.178119658120 | 3.703704% | 66.666667% | 0.661994532621 | FAIL | FAIL |
| C | 1 | 25.000000% | 31.234568% | 0.226970560304 | 3.703704% | 73.333333% | 0.634995403979 | FAIL | FAIL |
| C | 2 | 23.333333% | 30.370370% | 0.170685036357 | 0.000000% | 80.000000% | 0.664049832030 | FAIL | FAIL |
| C | 3 | 23.333333% | 29.382716% | 0.188087606838 | 3.703704% | 73.333333% | 0.658631750954 | FAIL | FAIL |
| C | 4 | 23.333333% | 29.382716% | 0.188087606838 | 3.703704% | 73.333333% | 0.665686462670 | FAIL | FAIL |

## Frozen selection order

Descending DEV60 Macro-F1, High recall, Moderate recall, Balanced Accuracy, Stanford-validation Macro-F1; then simpler variant A before B before C; then earlier epoch. The existing `core.choose_candidate` and a separately implemented tuple ranking agreed exactly. No final-test or UPenn results were used.

Ranked candidates (the full tuple is preserved in JSON):

1. C epoch 1: [0.22697056030389362, 0.037037037037037035, 0.7333333333333333, 0.31234567901234567, 0.6349954039786573, -2, -1]
2. B epoch 2: [0.21367521367521367, 0.0, 0.7333333333333333, 0.3185185185185185, 0.6548575483162307, -1, -2]
3. A epoch 1: [0.2126196104919509, 0.037037037037037035, 0.4666666666666667, 0.27901234567901234, 0.6489237798729218, 0, -1]
4. B epoch 3: [0.20117767537122375, 0.037037037037037035, 0.6666666666666666, 0.29012345679012347, 0.6600038863260215, -1, -3]
5. A epoch 2: [0.19183285849952517, 0.0, 0.6666666666666666, 0.2962962962962963, 0.6569347137933909, 0, -2]
6. C epoch 4: [0.18808760683760684, 0.037037037037037035, 0.7333333333333333, 0.2938271604938271, 0.665686462670139, -2, -4]
7. C epoch 3: [0.18808760683760684, 0.037037037037037035, 0.7333333333333333, 0.2938271604938271, 0.6586317509539292, -2, -3]
8. B epoch 1: [0.18587597640682288, 0.0, 0.5333333333333333, 0.27037037037037037, 0.6525212252672692, -1, -1]
9. A epoch 3: [0.18158361554587973, 0.0, 0.6, 0.2740740740740741, 0.6657414852947423, 0, -3]
10. B epoch 4: [0.1781196581196581, 0.037037037037037035, 0.6666666666666666, 0.2716049382716049, 0.6619945326213318, -1, -4]
11. A epoch 4: [0.1708375041708375, 0.0, 0.5333333333333333, 0.2518518518518518, 0.6709374652904568, 0, -4]
12. C epoch 2: [0.17068503635667812, 0.0, 0.8, 0.30370370370370375, 0.6640498320300137, -2, -2]

## Selected checkpoint and acceptance interpretations

Checkpoint: `C:\Capstone-Project-CONSULTA.AI-version-3.0\.tmp\priority-model-v2\ft-1\runs\C\epoch-1`.

Adapter/classifier SHA-256: `4902f4ec10bf3366b20c8d33db8b222a5d71d5068bc06d4ffc3335b3dc22864a`.

Selected-model record SHA-256: `7761df7ff9fde43bece176a8b3ef6ce7e8673e98b5a6fa8af4d2b9a82cac64c8`.

DEV60 SHA-256: `8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d`.

A — overall accuracy >=90%: **FAIL**, 25.000000%, 15/60 correct. Requires at least 54/60.

- B-Low — recall >=90%: **FAIL**, 16.666667%, 3/18 correct. Requires 17/18.
- B-Moderate — recall >=90%: **FAIL**, 73.333333%, 11/15 correct. Requires 14/15.
- B-High — recall >=90%: **FAIL**, 3.703704%, 1/27 correct. Requires 25/27.

B-overall — all three recalls >=90%: **FAIL**.

These are development-cohort results, not untouched-final-test acceptance. DEV60 was used to choose among 12 checkpoints, so its winning score is susceptible to selection optimism. Overall accuracy and all-class recall acceptance are different criteria.

**Integration readiness:** one checkpoint is selected, hash-identified and available for subsequent integration engineering review. Production/institutional readiness is not established by this model-selection exercise. The separate untouched final evaluation and application-specific integration/acceptance have not occurred. No application changes are made.

## Per-checkpoint class metrics and confusion matrices

All matrices use actual rows and predicted columns in Low / Moderate / High order. Undefined precision/F1 uses zero, matching the frozen evaluator. No threshold tuning was performed.

### A epoch 1

Accuracy 23.333333%; balanced accuracy 27.901235%; Macro-F1 0.212619610492; macro precision 0.480076628352; macro recall 0.279012345679; weighted F1 0.186516379601.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.206896551724 | 0.333333333333 | 0.255319148936 | 18 | 29 |
| Moderate | 0.233333333333 | 0.466666666667 | 0.311111111111 | 15 | 30 |
| High | 1.000000000000 | 0.037037037037 | 0.071428571429 | 27 | 1 |

```text
 6 12  0
 8  7  0
15 11  1
```

Adapter/classifier SHA-256: `4fd155ef54225b77696a6cf3f7201a074fcf0c607bb9ace450ed88bd6a6bc12f`.

### A epoch 2

Accuracy 23.333333%; balanced accuracy 29.629630%; Macro-F1 0.191832858500; macro precision 0.148962148962; macro recall 0.296296296296; weighted F1 0.154131054131.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.190476190476 | 0.222222222222 | 0.205128205128 | 18 | 21 |
| Moderate | 0.256410256410 | 0.666666666667 | 0.370370370370 | 15 | 39 |
| High | 0.000000000000 | 0.000000000000 | 0.000000000000 | 27 | 0 |

```text
 4 14  0
 5 10  0
12 15  0
```

Adapter/classifier SHA-256: `5944f723eb973eddc26d2e27442a78fea48e116ba03c0a349eaa0546f48955cd`.

### A epoch 3

Accuracy 21.666667%; balanced accuracy 27.407407%; Macro-F1 0.181583615546; macro precision 0.142439431913; macro recall 0.274074074074; weighted F1 0.146444121916.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.190476190476 | 0.222222222222 | 0.205128205128 | 18 | 21 |
| Moderate | 0.236842105263 | 0.600000000000 | 0.339622641509 | 15 | 38 |
| High | 0.000000000000 | 0.000000000000 | 0.000000000000 | 27 | 1 |

```text
 4 14  0
 5  9  1
12 15  0
```

Adapter/classifier SHA-256: `df28f7d32e9376202b5f7b6c009a326779616684ee8f79ccdd903799d63c3b02`.

### A epoch 4

Accuracy 20.000000%; balanced accuracy 25.185185%; Macro-F1 0.170837504171; macro precision 0.138551506973; macro recall 0.251851851852; weighted F1 0.138938938939.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.210526315789 | 0.222222222222 | 0.216216216216 | 18 | 19 |
| Moderate | 0.205128205128 | 0.533333333333 | 0.296296296296 | 15 | 39 |
| High | 0.000000000000 | 0.000000000000 | 0.000000000000 | 27 | 2 |

```text
 4 14  0
 5  8  2
10 17  0
```

Adapter/classifier SHA-256: `98557d7477ea7f8ecff72b098ba0560b633e1f211d1b4cef643cf6b39a3669f9`.

### B epoch 1

Accuracy 21.666667%; balanced accuracy 27.037037%; Macro-F1 0.185875976407; macro precision 0.146537842190; macro recall 0.270370370370; weighted F1 0.151602104256.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.217391304348 | 0.277777777778 | 0.243902439024 | 18 | 23 |
| Moderate | 0.222222222222 | 0.533333333333 | 0.313725490196 | 15 | 36 |
| High | 0.000000000000 | 0.000000000000 | 0.000000000000 | 27 | 1 |

```text
 5 13  0
 6  8  1
12 15  0
```

Adapter/classifier SHA-256: `0f2996e70581c02bc55cdc683c42e2861716b1c02ee9eb7e69be8bd9843c2a2d`.

### B epoch 2

Accuracy 25.000000%; balanced accuracy 31.851852%; Macro-F1 0.213675213675; macro precision 0.238562091503; macro recall 0.318518518519; weighted F1 0.175641025641.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.500000000000 | 0.222222222222 | 0.307692307692 | 18 | 8 |
| Moderate | 0.215686274510 | 0.733333333333 | 0.333333333333 | 15 | 51 |
| High | 0.000000000000 | 0.000000000000 | 0.000000000000 | 27 | 1 |

```text
 4 14  0
 3 11  1
 1 26  0
```

Adapter/classifier SHA-256: `d314d785adc5788853e2f3e69adb3bd0e9b2ba05708c77e867ac2dd3189c9a5d`.

### B epoch 3

Accuracy 23.333333%; balanced accuracy 29.012346%; Macro-F1 0.201177675371; macro precision 0.282033096927; macro recall 0.290123456790; weighted F1 0.174930875576.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.300000000000 | 0.166666666667 | 0.214285714286 | 18 | 10 |
| Moderate | 0.212765957447 | 0.666666666667 | 0.322580645161 | 15 | 47 |
| High | 0.333333333333 | 0.037037037037 | 0.066666666667 | 27 | 3 |

```text
 3 15  0
 3 10  2
 4 22  1
```

Adapter/classifier SHA-256: `a805a769217ae7f4484fcbf95aecc6b5bf56f706389ebdab5e68d3ffe481c23c`.

### B epoch 4

Accuracy 21.666667%; balanced accuracy 27.160494%; Macro-F1 0.178119658120; macro precision 0.273015873016; macro recall 0.271604938272; weighted F1 0.154923076923.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.285714285714 | 0.111111111111 | 0.160000000000 | 18 | 7 |
| Moderate | 0.200000000000 | 0.666666666667 | 0.307692307692 | 15 | 50 |
| High | 0.333333333333 | 0.037037037037 | 0.066666666667 | 27 | 3 |

```text
 2 16  0
 3 10  2
 2 24  1
```

Adapter/classifier SHA-256: `f15ed86e214aeccf8f79b365a089ea848ac60fd441b6c122f101324f28c72fa8`.

### C epoch 1

Accuracy 25.000000%; balanced accuracy 31.234568%; Macro-F1 0.226970560304; macro precision 0.232905982906; macro recall 0.312345679012; weighted F1 0.191595441595.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.333333333333 | 0.166666666667 | 0.222222222222 | 18 | 9 |
| Moderate | 0.282051282051 | 0.733333333333 | 0.407407407407 | 15 | 39 |
| High | 0.083333333333 | 0.037037037037 | 0.051282051282 | 27 | 12 |

```text
 3  6  9
 2 11  2
 4 22  1
```

Adapter/classifier SHA-256: `4902f4ec10bf3366b20c8d33db8b222a5d71d5068bc06d4ffc3335b3dc22864a`.

### C epoch 2

Accuracy 23.333333%; balanced accuracy 30.370370%; Macro-F1 0.170685036357; macro precision 0.160256410256; macro recall 0.303703703704; weighted F1 0.135706084960.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.250000000000 | 0.111111111111 | 0.153846153846 | 18 | 8 |
| Moderate | 0.230769230769 | 0.800000000000 | 0.358208955224 | 15 | 52 |
| High | 0.000000000000 | 0.000000000000 | 0.000000000000 | 27 | 0 |

```text
 2 16  0
 3 12  0
 3 24  0
```

Adapter/classifier SHA-256: `8dcada531a8aaec5fdc34dd26654a0b782245bd66babaab8d52a34f76196bebe`.

### C epoch 3

Accuracy 23.333333%; balanced accuracy 29.382716%; Macro-F1 0.188087606838; macro precision 0.269274376417; macro recall 0.293827160494; weighted F1 0.162091346154.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.250000000000 | 0.111111111111 | 0.153846153846 | 18 | 8 |
| Moderate | 0.224489795918 | 0.733333333333 | 0.343750000000 | 15 | 49 |
| High | 0.333333333333 | 0.037037037037 | 0.066666666667 | 27 | 3 |

```text
 2 16  0
 2 11  2
 4 22  1
```

Adapter/classifier SHA-256: `7eaa94ccdc0c7289781f5b327ec37f29f7d33ad7fc6c0dfe6c2986acb4ce29a6`.

### C epoch 4

Accuracy 23.333333%; balanced accuracy 29.382716%; Macro-F1 0.188087606838; macro precision 0.269274376417; macro recall 0.293827160494; weighted F1 0.162091346154.

| Class | Precision | Recall | F1 | Support | Predicted |
| --- | ---: | ---: | ---: | ---: | ---: |
| Low | 0.250000000000 | 0.111111111111 | 0.153846153846 | 18 | 8 |
| Moderate | 0.224489795918 | 0.733333333333 | 0.343750000000 | 15 | 49 |
| High | 0.333333333333 | 0.037037037037 | 0.066666666667 | 27 | 3 |

```text
 2 16  0
 2 11  2
 4 22  1
```

Adapter/classifier SHA-256: `a2605f645e9d3cba08e42aae597a177d635fc58a4d9828cc3204f15f6d618f61`.

## Provenance, preservation and evidence

Research-team-approved Rubric v2.1 development labels; model-blinded labeling/adjudication. Adjudicator saw operational rule recommendations, not classifier predictions. Not completely unaided or independent expert validation. C augmentation uses Research-team guided batch sign-off for REV90; not independent expert validation.

All 96 checkpoint-file hashes, 720 saved DEV60 predictions, 12 metric sets, confusion matrices and checkpoint/cohort bindings reconciled. All 253 pre-existing FT-1/source files and 447 historical/application protected files matched their recorded hashes. Frozen v1 reference checks passed. No database access, application startup, Stanford-test/UPenn/future-final inference, training, model modification or label/text change occurred.

Machine-readable `development-comparison/comparison.json` contains full-precision metrics, all checkpoint hashes, ranking tuples and selected-model rationale; `comparison.csv` contains per-class metrics and all nine confusion-matrix cells for every checkpoint. Per-example probabilities, labels and source text hashes remain in each `runs/*/development-epoch-*.predictions.jsonl`. The evidence manifest hashes these files, bindings, logs, selection record and report.

## Exact execution commands

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B -c "import sys; sys.path.insert(0, 'tools/concern-ai/priority-model-v2/ft-1'); import core, run_ab; [run_ab.run_phase('score-development-'+v, [str(core.HERE/'train.py'), 'score-development', '--variant', v]) for v in ('A','B','C')]"
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B -c "import sys; sys.path.insert(0, 'tools/concern-ai/priority-model-v2/ft-1'); import core, run_ab; run_ab.run_phase('select-development', [str(core.HERE/'train.py'), 'select'])"
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-1/report_dev60.py
```

The unchanged scorer loads each adapter/classifier read-only with local files, inference mode and fixed argmax. Expected new-head initialization and existing PEFT configuration warnings may be present during fresh-base construction/unloading; all child phases exited 0 and checkpoint/cohort bindings were verified. No retry or repeated scoring occurred.

New source/documentation: `report_dev60.py` and this report. New ignored outputs: `development-comparison/`, 48 per-checkpoint DEV60 artifacts, scoring/selection logs and exit records, and `selected-model.json`. Earlier execution/intake reports remain historical and unchanged. Work stops after development selection.
