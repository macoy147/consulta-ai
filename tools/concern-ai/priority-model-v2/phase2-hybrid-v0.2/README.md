# Isolated Hybrid Rubric Method v0.2

The exact single revision is specified in PREREGISTRATION.md. Source/data/method hashes are sealed before inference. v0.1 and CAL90 remain unchanged. Generated artifacts are confined to ignored `.tmp/priority-model-v2/phase2-hybrid-v0.2/`.

The original approved calibration input/gold/workbook, approval provenance and canonical model files were copied byte-for-byte from the frozen v0.1 package. `registration.json` records their hashes, exact prompt-prefix preservation, identical v0.1 generation options and the current authorization. `v0.1-preservation-before.json` records all historical artifact/model hashes for post-run verification. Original administrative and language metadata qualifications remain in force.

The extractor emits only eleven raw evidence signals. The deterministic code records contradictions, applies routine consistency, then the authorized imminent-blockage derivation, then produces Low/Moderate/High and separate Possible Urgent. Raw flags and effective flags are stored separately. Evidence defects never trigger flag repairs. No case-specific exception, gold access or previous prediction is used in generation/resolution.

Commands are sequential and each execution phase runs once after its predecessor succeeds:

```powershell
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B -m unittest discover -s tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2 -p test_method.py
powershell -NoProfile -File tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2/start_ollama.ps1
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2/run.py freeze
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2/run.py predict
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2/run.py score
```

After scoring, record a read-only error summary without changing the method. Unload and stop only the verified owned server, then run `report.py`. If a generation fails, preserve partial evidence and stop without automatically retrying. No further experiment follows the report; untouched-final preparation requires the next authorization.
