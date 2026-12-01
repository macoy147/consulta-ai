# Final90 frozen held-out evaluation

This is one final evaluation, not calibration, training, model selection or improvement. Use only Master Review rows whose Keep for Final90? is Yes in `CONSULTA_AI_FINAL90_FROZEN_READY_FOR_QWEN.xlsx`. The exact source SHA is recorded in cohort-check.json. Required counts are90 selected;39 Low,21 Moderate,30 High;7 Possible Urgent Yes and83 No. A discrepancy stops before inference without changing the source.

The harness imports the actual permanently frozen v0.2 `client.extract`, `decision.decide`, `decision.resolve` and `decision.metrics` functions from their original immutable source paths. It verifies their hashes and uses the identical prompt, schema and full inference configuration. It does not reimplement a simpler/raw-flag classifier. As frozen, v0.2 uses effective flags after routine consistency and the authorized imminent-blockage derivation, then the three-class rubric. Raw flags/evidence and effective flags are retained separately.

The same local Ollama0.40.16 runtime and `qwen3:4b-instruct` digest `0edcdef34593eac1aa2be9c7d06c432dcf81945adca5eca2f27662c18f168ba0` are used, with temperature0, seed20261111, context4096, output cap2048, six threads, think=false, structured JSON and fresh system+concern messages. The owned endpoint remains127.0.0.1:11438 so even the frozen endpoint configuration is unchanged. Model files are copied unchanged into a separate store, cloud disabled, no new downloads or paid APIs.

Intake mechanically verifies aggregate ground truth counts, freezes the source copy/gold file, and exports exactly Candidate ID + Student Concern to a label-free input. Candidate ID is tracking metadata; only concern text is sent as the user message. No reviewer, final label, rationale, novelty/status, language tag, prior prediction or history enters the model payload. The generation process cannot open gold/XLSX files or historical evaluation/training corpora. Language is joined only after prediction sealing for the results dataset.

Before the single pass, all source/method/input/configuration/model references are sealed. A generation-started marker refuses reruns. No correctness-based retry or manual repair occurs. All90 raw extractions and deterministic decisions are saved and sealed before the separate scorer opens individual human labels. Evidence/consistency defects are reported without changing the frozen method or outputs.

Outputs remain in ignored `.tmp/priority-model-v2/final90-heldout-v02/`. The source workbook, permanent v0.2 method, CAL90 and application/database/configuration are not modified. No DEV60, Stanford, UPenn or FT concern corpus is opened. Synthetic harness tests do not call a model or database. There is no extra model sanity pass on Final90 or any other concern.

Run order, sequentially after each predecessor succeeds:

```powershell
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/final90-heldout-v02/intake.py
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B -m unittest discover -s tools/concern-ai/priority-model-v2/final90-heldout-v02 -p test_harness.py
powershell -NoProfile -File tools/concern-ai/priority-model-v2/final90-heldout-v02/start_ollama.ps1
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/final90-heldout-v02/run_final.py freeze
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/final90-heldout-v02/run_final.py predict
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/final90-heldout-v02/run_final.py score
```

After scoring, build the reporting workbook from the saved typed results only, unload the model and stop only the verified owned server, then execute report.py. The benchmark is81/90, reporting only. Neither success nor failure authorizes retraining, relabeling, replacement, prompt/rule/settings changes, alternative runs or integration. The previous85/90 CAL90 result remains development performance and is never substituted for Final90 accuracy. Held-out status and novelty/finalization are the provided cohort's attestations; this run does not invent independent lineage or expert-validation evidence.
