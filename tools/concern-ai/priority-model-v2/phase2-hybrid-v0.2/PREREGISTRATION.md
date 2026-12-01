# Hybrid Rubric Method v0.2 preregistration

Exactly one general prompt/rule revision and one 90-case inference pass are authorized. This document is sealed before v0.2 inference. CAL90 has already been used for v0.1 development and error analysis; it is not an untouched evaluation cohort. No v0.3 or further CAL90 tuning is authorized.

## Immutable inputs

- Exact unchanged humanized CAL90 workbook SHA-256: `35c1cc4961c6b433b6de60212ece959f62758774fda383cd4b7a07ed074ab466`.
- Explicit approved priorities remain 31 Low, 29 Moderate and 30 High. Possible Urgent remains 9 Yes / 81 No. Language metadata remains 30 per recorded style; its known code-switching limitation is preserved rather than relabeled.
- Same local `qwen3:4b-instruct`, digest `0edcdef34593eac1aa2be9c7d06c432dcf81945adca5eca2f27662c18f168ba0`.
- Ollama0.40.16, temperature0, seed20261111, num_ctx4096, num_predict2048, CPU threads6, think=false, exact v0.1 schema, fresh system+concern, no history/examples/labels/previous predictions.
- Separate owned localhost endpoint `127.0.0.1:11438`, cloud disabled. Model files copied unchanged into separate ignored storage.

## Revision boundary

The complete v0.1 prompt is retained as an exact byte prefix, including every Rubric v2.1 signal definition. Only the user's general A-E consistency clarifications are appended. No case-specific text, examples, exception, threshold or label is added. The source request and registration hashes are recorded in the ignored run registration.

The eleven raw boolean/evidence objects are retained without mutation. Each TRUE excerpt must be short, contiguous and verbatim; FALSE excerpts must be empty. Excerpt defects are counted separately and never change raw or effective flags. No capitalization/whitespace repair, manual output correction or correctness-based retry occurs.

## Fixed resolution order

1. Record a raw extraction-consistency failure if routine-only and current-impact are both true.
2. If routine-only is true, force effective current-impact false. Do not edit the raw flags.
3. If raw imminent-consequence AND raw active-critical-blockage are true, derive effective critical-deadline-blocker true and effective current-impact true. This step follows routine consistency in the supplied rule order. If signals conflict, record that combination and apply this same order without consulting labels.
4. High if effective current-impact AND any of the six effective High indicators. Otherwise Moderate if effective current-impact. Otherwise Low.
5. Possible Urgent is the original imminent AND blocked conjunction, separate from priority.

All effective flags, derivation changes and failures are stored per case. A consistency summary is sealed before gold scoring. No field uses case ID, language, human label or prior prediction to decide an override. These are the only authorized semantic resolutions.

## Execution and reporting

Verify all v0.1 artifact/model hashes before and after the run. Copy its unchanged label-free CAL90 input and protected gold registration. The prediction process is denied access to protected gold, XLSX files, v0.1 artifacts and all old/protected corpora. Send only the fixed prompt plus concern text to Qwen. Run exactly 90 fresh requests, seal all extractions/decisions, then score. Pure synthetic unit tests precede freezing; no extra model sanity pass is used.

Report correct/90, accuracy, balanced accuracy, Macro-F1, per-class metrics/confusion matrix, Low-to-Moderate and High-to-Moderate errors, Possible Urgent TP/FP/FN/TN/precision/recall/F1, raw contradiction count, and excerpt defect counts by field and record. Compare v0.1's frozen79/90 with v0.2. Per-language figures use unchanged worksheet metadata, not verified monolingual strata.

At least81/90 means `HYBRID RUBRIC v0.2 CALIBRATION TARGET REACHED`; otherwise `HYBRID RUBRIC v0.2 CALIBRATION TARGET NOT REACHED`. Class recalls remain separately reported. This combined prompt/rule revision does not isolate which change causes any difference. Neither outcome establishes independent final accuracy. Stop after the report; no DEV60, Stanford, UPenn, FT/final data, fine-tuning, application/database/configuration changes or integration.
