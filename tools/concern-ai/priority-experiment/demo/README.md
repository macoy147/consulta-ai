# Offline frozen priority research demo

Standalone exhibition CLI for the existing Stanford baseline: `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`, selected epoch-2 LoRA adapter/classifier. It recommends **Low / Moderate / High faculty attention** using fixed argmax and max length **256**. Urgent remains a separate human-reviewed escalation state outside this classifier.

**Experimental recommendation requiring human validation. This is not production integration or validated UCLM accuracy.** Class probabilities are uncalibrated softmax scores. See the [research report](../TRAINING_REPORT.md) for the model's generalization limits.

## Run

From the project root, use the existing experiment environment and already downloaded model files:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-experiment/demo/demo_priority.py
```

Enter one concern per line and press Enter. Empty input is rejected. `/quit`, `/exit`, Ctrl+C or end-of-input closes the demo. The model loads once after the first nonempty concern. No Laravel server, login, registration, SMTP, MySQL or SQLite is required.

Single fictional example:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-experiment/demo/demo_priority.py --text "Fictional exhibition example: I missed my midterm and need help arranging another exam."
```

Optional `--json` prints the same result schema to stdout. It requires `--text` and does not save a file. With this environment activated, `python demo_priority.py` also works from this directory. The ordinary system Python may lack the frozen dependencies; the demo refuses missing/mismatched packages instead of downloading or replacing anything.

## Integrity, privacy and scope

The demo pins the SHA-256 of the existing `local-validation/frozen-baseline.json` reference and verifies all 14 listed files, including the pretrained backbone/tokenizer and selected adapter/classifier. Missing files, changed hashes or different model settings stop inference. Hash verification runs before loading and before every prediction, including interactive requests. Model/tokenizer reads use local files only. Network/SQLite connections and application/private-storage access are refused; workspace file writes are refused. No optimizer, training, threshold selection or dataset operation is included.

The display includes the predicted class, all three scores, full untruncated token count including special tokens, truncation status, matched hash count and device. The tokenizer truncates on the right at 256 tokens. Entered text stays in process memory and is not echoed in result output, logged to files or appended to a dataset. Interactive typing avoids command-line history; shell history and terminal scrollback are controlled by the terminal, not this script. Prefer fictional exhibition concerns and omit identifying information.

This manual demo does not run the human-labeled validation framework, supply ground-truth labels, change its review flags or establish language accuracy. Laravel, `.env`, routes/views/controllers, migrations, databases, Cardiff sentiment, the concern worker and production priorities are untouched.

## Lightweight tests

```powershell
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment/demo -p test_demo_priority.py -v
```

Tests use small synthetic files and mock predictions for integrity refusal, the three-class schema, empty input, truncation reporting, CLI behavior and absence of database/application/training imports. The separate real smoke command uses only the clearly fictional example above; its predicted label has no human reference label and is not an accuracy test. Smoke results and preservation evidence are kept only in ignored `.tmp/priority-demo/` by the development checks, not by the demo itself.

## Completion checkpoint

November 1, 2026 (Asia/Manila): **7 tests passed**. The single fictional smoke example above was run with `--json` on CUDA. It returned **Low**, scores Low **0.64163226**, Moderate **0.33696276**, High **0.02140500**; token count **22**, truncation **false**. All **14** frozen-file hashes matched. No runtime errors or dependency installation occurred. The smoke output contains no entered concern text; no human ground-truth label or accuracy claim was created.

Only three source files were added in this demo directory: `demo_priority.py`, `test_demo_priority.py`, `README.md`. The smoke command used the exact single-example command above plus `--json`; test output and smoke stdout were explicitly redirected by the development checks to ignored `.tmp/priority-demo/tests.txt` and `smoke.txt`. The CLI itself creates neither log. Hash checks confirmed the 14 pinned baseline files, earlier experiment/framework source files and 204 protected application/configuration files unchanged. Evidence is in `.tmp/priority-demo/preservation-and-source-manifest.json`. No Laravel, database, `.env`, Cardiff, concern-worker or current-priority behavior was changed. No additional tuning, dataset work or integration followed this task.
