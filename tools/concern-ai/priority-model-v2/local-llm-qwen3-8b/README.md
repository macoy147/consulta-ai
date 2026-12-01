# Isolated Qwen3 8B development evaluation

One authorized local-only `qwen3:8b` candidate, explicit `think=true`, unchanged Rubric v2.1 prompt/schema. No training or application integration. Prompt SHA-256 must be `ad3a0d9891c2c7b2bbe4b6fd68b55814fb13b09b15af1c67a2ca7365b8dd1505`.

Local server: `127.0.0.1:11436`. Reuse the verified Ollama0.40.16 portable binaries read-only; all generated material stays under ignored `.tmp/priority-model-v2/local-llm-qwen3-8b/`. Cloud disabled. No protected final/Stanford-test/UPenn input, previous model outputs, or human labels are available to generation. Thinking content is dropped before constructing prediction artifacts and is never logged or displayed.

Fixed settings: temperature0, seed20261111, num_ctx4096, num_predict3072, CPU threads6, structured identical JSON schema, fresh two-message conversation, no retries. The generation cap is a pre-sanity mechanical allowance for thinking plus final JSON, not a result-selected setting. Stop on schema, completion or context-budget failure rather than alter settings or retry evaluation. Four-bit model quantization is recorded from the exact downloaded model metadata.

Commands are run sequentially, each at most once after its predecessor succeeds:

```powershell
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B -m unittest discover -s tools/concern-ai/priority-model-v2/local-llm-qwen3-8b -p test_contracts.py
powershell -NoProfile -File tools/concern-ai/priority-model-v2/local-llm-qwen3-8b/start_ollama.ps1
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/local-llm-qwen3-8b/pull_model.py
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/local-llm-qwen3-8b/evaluate.py sanity
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/local-llm-qwen3-8b/evaluate.py freeze
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/local-llm-qwen3-8b/evaluate.py project
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/local-llm-qwen3-8b/evaluate.py predict
& .tmp/priority-model-experiment/venv/Scripts/python.exe -B tools/concern-ai/priority-model-v2/local-llm-qwen3-8b/evaluate.py score
```

Then unload the model and stop only the verified owned server before `report.py`. Prediction generation refuses a second pass. No further experiment is authorized. Results remain development evidence regardless of the 54/60 target.

Pre-DEV mechanical correction: the inherited sanity harness required all priorities to be observed across technical examples. Original responses were Low/Low/High and both flag values, with valid JSON. The historical failed-coverage artifact is preserved. Corrected schema/validator checks accept all three enum values without requiring an example classification; existing outputs are reused, no additional model calls or prompt/settings changes.
