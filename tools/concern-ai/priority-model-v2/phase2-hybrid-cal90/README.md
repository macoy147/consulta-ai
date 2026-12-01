# Approved humanized CAL90 evidence-extraction experiment

One isolated Phase 2 calibration pass uses the exact research-team-approved `CONSULTA_AI_PHASE2_CAL90_HUMANIZED_FOR_REVIEW.xlsx`. Original wording and explicit human final decisions are preserved. Its actual distribution is 31 Low, 29 Moderate and 30 High; languages are 30 each. Whole-workbook approval dated November12,2026 supersedes draft administrative-cell requirements. No proposed-label fallback or invented reviewer credentials are used. The historical draft package and gate remain unchanged.

Qwen3 4B Instruct is an evidence extractor only. The eleven booleans feed the exact user-specified deterministic Rubric v2.1 rule. The model never supplies the priority class. Excerpts are checked against the original text. Grounding defects are reported, not repaired or used to flip booleans. They require separate interpretation from classification accuracy. No human per-signal gold annotation is assumed.

Model: `qwen3:4b-instruct`; required manifest digest `0edcdef34593eac1aa2be9c7d06c432dcf81945adca5eca2f27662c18f168ba0`. Existing verified model files are copied unchanged into a separate store. Ollama0.40.16 runs only at `127.0.0.1:11437`, cloud disabled, process-scoped environment/profile/temp/log/model directories. No public download or paid inference is needed.

Pre-inference setup preserved Ollama's copied provenance-wrapper manifest and restored the exact original registry manifest from its verified blob in the new store. Its model/config/template/license/parameter references are identical. This makes the fresh store's API tag digest equal the required original registry digest. No weight or inference setting changed; the initially refused freeze occurred before any model inference.

Fixed controls: temperature0, seed20261111, num_ctx4096, num_predict2048, six CPU threads, think=false, structured eleven-signal JSON, fresh system+concern messages, no history/examples/previous predictions/labels, no retries. The 2048 output budget is set before any CAL90 inference to accommodate eleven signal objects and excerpts. Hidden reasoning is discarded if present. Pure in-memory contract tests are used; no additional model sanity classification or calibration pass is performed.

Intake reconciles the humanized workbook, current and pre-humanization hashes, unique IDs/families/groups and actual labels. It writes a protected gold artifact and a separate ID/text/hash-only input. The prediction process cannot open human labels, XLSX files, prior experiment data or protected corpora. Predictions are sealed before the scoring process accesses human labels. This is process-level label separation, not a claim of historical researcher blinding or independent expert validation.

Generated evidence is confined to ignored `.tmp/priority-model-v2/phase2-hybrid/cal90-approved-run/`. Source files here implement no Laravel feature and have no application/database dependency. DEV60, Stanford/UPenn, FT corpora and the untouched final test are unavailable and are not used. No model training, tuning, alternate prompt/model or integration is authorized.

Execution order, each phase once after predecessor success:

```powershell
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid-cal90/intake.py
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B -m unittest discover -s tools/concern-ai/priority-model-v2/phase2-hybrid-cal90 -p test_method.py
powershell -NoProfile -File tools/concern-ai/priority-model-v2/phase2-hybrid-cal90/start_ollama.ps1
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid-cal90/run.py freeze
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid-cal90/run.py predict
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid-cal90/run.py score
```

After scoring, perform read-only error analysis without changing the method. Unload the model and stop only the verified owned server, then run `report.py`. If predictions fail, preserve the partial evidence and stop; do not automatically retry. If accuracy is at least81/90, report the calibration development target reached; otherwise report not reached. Class recalls are reported separately and do not replace the primary overall criterion. Stop after the report. Calibration evidence is not an untouched final test or a production/institutional accuracy claim.
