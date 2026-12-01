# FT-4E E50 development protocol

Authorized November 11, 2026. Exactly one ensemble candidate, with no training.

Model A is FT-2 D epoch3 (`.tmp/priority-model-v2/ft-2/runs/D/epoch-3`), adapter/classifier SHA-256 `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`.

Model B is FT-3 H epoch3 (`.tmp/priority-model-v2/ft-3/runs/H/epoch-3`), adapter/classifier SHA-256 `09af0d7b974fee4eaa16bf0274ed9f5b829b6ac2097507d706520184df24cf13`.

Both retain `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`. Verify base files, complete saved checkpoint files, identical saved tokenizer files, runtime label mappings and exact loading of all 52 adapter/classifier tensors. Model text input is exactly `concern_text`, without labels, rationales, language or escalation metadata. Logit order is Low / Moderate / High, IDs 0 / 1 / 2. Possible Urgent remains separate metadata.

For each concern, the only authorized calculation is:

```text
ensemble_logits = 0.50 * D3_raw_logits + 0.50 * H3_raw_logits
prediction = argmax(ensemble_logits)
```

No hard-label averaging, probability averaging, tuned weights, class-specific weights, thresholds, calibration, voting, additional candidates or training. Softmax of the averaged logits may be saved for reproducibility only; it does not determine the decision before averaging and is not calibrated confidence.

Retain historical inference settings: max_length256, dynamic padding to a multiple of8, batch8, CUDA fp16 autocast, evaluation/inference mode, seed20261111. Load constituents sequentially to limit GPU memory. Raw model logits are cast to float32 and recorded as Python numbers; average each column with fixed coefficients0.50/0.50. Argmax ties select the first column, as in the historical implementation. No hardware/dependency changes are planned.

Before DEV60 inference, validate deterministic repeated raw-logit results and input/column-order contracts using only clearly marked non-evaluation sentinel strings and mechanical arithmetic tests. Record sentinel evidence, then hash configuration, implementation, helper sources, protocol, checkpoints, base reference and preservation snapshot. Refuse scoring if any frozen reference changes.

Score E50 exactly once on the same frozen DEV60 (SHA-256 `8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d`). No individual evaluation records are inspected during implementation. Save constituent raw logits, ensemble raw logits, argmax predictions, source references, metrics and confusion matrix in ignored FT-4E storage. Do not export raw concern text. Verify constituent aggregate decisions reproduce the historical metrics; stop on drift rather than retry or adjust.

Compare E50 to the historical D3/H3 results. Lexicographic selection: higher Macro-F1, High recall, Moderate recall, balanced accuracy, then simpler single checkpoint over ensemble. D3 remains incumbent unless E50 beats D3 under this rule; exact tie retains D3. No Stanford-validation tie-breaker or extra candidate is introduced.

Report accuracy, balanced accuracy, Macro-F1, per-class precision/recall/F1/support, confusion matrix, prediction distribution and separate90% overall-accuracy / per-class-recall acceptance decisions. These remain development results on repeatedly used DEV60, not untouched-final acceptance or validated institutional accuracy.

Preserve all historical models, checkpoints, manifests, reports, forensic evidence, DEV60 and v1/local-validation. All new machine artifacts stay under ignored `.tmp/priority-model-v2/ft-4e/`; source/report files stay in this new FT-4E source directory. No application/database/network access, Stanford-test/UPenn/future-final inference or integration. Stop after E50 comparison and preservation verification. No other ensemble weight or follow-up tuning is authorized.
