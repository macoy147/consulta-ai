# CONSULTA.AI FINAL90 — FROZEN HELD-OUT EVALUATION

Cases evaluated: 90

## PRIORITY CLASSIFICATION

Correct: 82/90  
Incorrect: 8/90  
Overall Accuracy: 91.111111%  
Balanced Accuracy: 89.499389%  
Macro Precision: 0.900894062078  
Macro Recall: 0.894993894994  
Macro F1: 0.896939619520

Expected benchmark: 90.00% (81/90)  
Benchmark status: **REACHED**  
**EXPECTED BENCHMARK REACHED**

Per-class (precision/recall/F1 on0–1 scale):

Low — Precision: 0.923076923077 | Recall: 0.923076923077 | F1: 0.923076923077 | Support: 39
Moderate — Precision: 0.842105263158 | Recall: 0.761904761905 | F1: 0.800000000000 | Support: 21
High — Precision: 0.937500000000 | Recall: 1.000000000000 | F1: 0.967741935484 | Support: 30

Confusion Matrix, actual rows / predicted columns, **Low / Moderate / High**:

```text
36 3 0
3 16 2
0 0 30
```

Error directions:

- Low -> Moderate: 3
- Low -> High: 0
- Moderate -> Low: 3
- Moderate -> High: 2
- High -> Low: 0
- High -> Moderate: 0

Prediction distribution: `{"Low": 39, "Moderate": 19, "High": 32}`.

## POSSIBLE URGENT

Positive class: Yes. This is separate from priority accuracy, not a fourth class.

TP: 7  
FP: 0  
FN: 0  
TN: 83  
Precision: 1.000000000000  
Recall: 1.000000000000  
F1: 1.000000000000  
Accuracy: 100.000000%

## FINAL INTERPRETATION

The frozen Qwen3 4B + deterministic Rubric v2.1 hybrid v0.2 method **reached** the expected90% overall Priority benchmark on the90 selected frozen Final90 cases. Its held-out Final90 accuracy is **82/90 = 91.111111%**. The earlier85/90 =94.444444% CAL90 result remains development/calibration performance and was not used as final accuracy or to select this run.

This is the one-time result on the user-designated frozen held-out cohort. Workbook novelty/finalization fields are recorded attestations, not a new independent proof of authoring lineage or expert validation. The evaluation did not perform source-family screening, case replacement or post-result label review. Results do not establish accuracy for all student populations or clinical/safety-risk assessment. Neither the benchmark nor any errors trigger a system change. No prediction, prompt, rule, schema, setting, model or label was modified after comparison. No alternative run was selected. No training, tuning, integration or improvement analysis follows this report.

## SOURCE AND LABEL SEPARATION

Source: `CONSULTA_AI_FINAL90_FROZEN_READY_FOR_QWEN.xlsx`, Master Review, only Keep for Final90?=Yes. All90 selected IDs were unique and concerns nonblank. Source labels exactly matched39 Low /21 Moderate /30 High and7 Urgent Yes /83 No. Recorded language metadata: `{"Taglish": 30, "Cebuano-English": 30, "English": 30}`. The excluded rows were never inferred. No source text, label or selection was rewritten.

Intake calculated aggregate counts in a separate mechanical process without displaying individual labels. The inference-only JSONL contained exactly Candidate ID and Student Concern. Candidate ID tracked saved results; Qwen received only the exact frozen system prompt plus original concern text, fresh per case. No language tag, reviewer labels, final labels, rationale, novelty/status, expected class or prior prediction was supplied. The generation process was denied gold/XLSX files and historical protected corpora. All90 raw extractions and deterministic decisions were saved and sealed before scoring opened individual human labels. No retries, manual corrections or case-specific exceptions occurred.

Novelty field values: `{"Yes": 90}`. Review status values: `{"Finalized (human)": 88, "Finalized (rubric-consistency correction)": 2}`. These frozen source decisions were used as provided; no reviewer credentials or independent validation claim was fabricated.

Source SHA-256: `969dae7300391381abc0967699f8e2b6ed877391f81b2bc43b2845e842d517e1`.  
Gold SHA-256: `87fe7aa7ff7ecf18000e3d73959c7c7d6612f97d6c1f37b65573bc0359982fb2`.  
Inference-only SHA-256: `f6b30c6244175a8ea8ad1ce3c44b1d833d0ee8dbd7bc8c242c24e677130f407c`.  
Sealed prediction SHA-256: `e5e6b644dbd62eea263f69e495fc373bb0b42d2d2aca4f6e248b86bf8f3945f4`.  
Authorization text SHA-256: `d55bcf0eda8e8bdecec1b32401a2d4ee65ed78daba335c1cf4ca4caf4973d5e1`.

## EXACT FROZEN METHOD REUSE

The actual unchanged v0.2 functions `client.extract`, `decision.decide`, `decision.resolve` and `decision.metrics` were imported from their original source paths and hash-checked. The frozen v0.2 consistency resolution and imminent-critical-blockage derivation were retained; a simpler raw-flag/v0.1 rule was not substituted. Raw booleans/excerpts and effective flags are both retained in the machine-readable predictions, and the results table includes all11 raw flags plus effective-signal audit fields.

Exact model: `qwen3:4b-instruct`. Digest: `0edcdef34593eac1aa2be9c7d06c432dcf81945adca5eca2f27662c18f168ba0`. Quantization: Q4_K_M. Model size: 2,497,293,803bytes. Runtime: Ollama0.40.16. All model blobs matched before/after evaluation; prior files were copied unchanged into an isolated store. No new download, model switch or model fine-tuning.

Identical configuration: temperature0, seed20261111, context4096, output cap2048, six CPU threads, think=false, same structured schema, no conversation history/examples/labels, no correctness-based retries. Endpoint remains `http://127.0.0.1:11438`; cloud disabled and confirmed in logs. The client rejects proxies/redirects and the inference process permits only the owned loopback destination. No cloud/paid inference API or external concern transmission. Hidden reasoning was discarded and is not stored/displayed.

Prompt SHA-256: `2426aba18b0a502622270174c2635494e51dd8e286c626ad1549ca28b49c10ef`.  
Schema SHA-256: `61371c6b72b3871aec34d1ba7911b85ecfa648672ffd88699bcc5f3976e2635e`.  
Inference configuration SHA-256: `23fbcd218cbe2a5312704c5833523900b38c8a3b7e85a9daf1e169a436ce9eae`.  
Decision specification SHA-256: `38bb2ef3fe4aef77a012f32b4ec97f981aad316c27f3b7306c4f43834f516b06`.

CPU: 11th Gen Intel(R) Core(TM) i5-11400H @ 2.70GHz, 12logical threads; RAM 25,478,901,760bytes. GPU: NVIDIA GeForce RTX2050,4GiB; actual placement recorded after inference. Actual placement: **Mixed CPU/GPU**, 26/37layers offloaded; VRAM allocation 2,344,636,907bytes. Prediction-pass wall time: **2083.07seconds (34.72minutes)**. Maximum prompt tokens 1318; maximum generated tokens 729. Frozen completion/context checks were applied without changing settings.

Raw routine/current-impact contradictions: 12. Evidence-contract defects: `{"true_excerpt_not_verbatim": 18, "false_with_nonempty_evidence": 15}`, across 23records. These diagnostics are separate from accuracy; no excerpt or flag was repaired and no error analysis for method improvement was performed.

## RESULTS AND PRESERVATION

Results workbook: `.tmp/priority-model-v2/final90-heldout-v02/results/outputs/final90-heldout-20261113/CONSULTA_AI_FINAL90_QWEN_V02_RESULTS.xlsx`.  
Results CSV: `.tmp/priority-model-v2/final90-heldout-v02/results/CONSULTA_AI_FINAL90_QWEN_V02_RESULTS.csv`.

Both contain Candidate ID, language metadata, exact concern, all11 evidence flags, predicted/human priority, priority correctness, predicted/human Possible Urgent and escalation correctness. Full raw excerpts, model timings, effective flags and consistency derivations remain in sealed JSON artifacts. The frozen review workbook was not overwritten.

All **225 permanent v0.2 reference hashes** matched after evaluation. Source workbook SHA remained unchanged. Only new isolated final-evaluation source/documents and ignored artifacts were created. No CAL90 rerun, DEV60, Stanford/UPenn or FT concern access, working database/service or Laravel/configuration changes occurred. The owned local server was unloaded/stopped after the completed pass. Source/method/data/output hashes are recorded in completion-manifest.json. Stop here; no further evaluation or system changes are authorized by this result.
