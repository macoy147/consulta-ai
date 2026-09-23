# Local TrOCR reader

This optional reader runs Microsoft's printed-text TrOCR checkpoint on the application server. Standard/Tesseract remains the default reader. A separate Python environment and model download are required; recognition itself runs offline, with no external inference service and no automatic Tesseract fallback.

## Windows setup

Run these commands from the application directory in PowerShell. Python 3.13 was used for the verified Windows installation. Packages, weights and generated files stay under ignored `storage/ai/trocr`; do not install into the global Python environment.

```powershell
py -3.13 -m venv storage/ai/trocr/venv
& './storage/ai/trocr/venv/Scripts/python.exe' -m pip install 'torch==2.8.0+cpu' --index-url https://download.pytorch.org/whl/cpu
& './storage/ai/trocr/venv/Scripts/python.exe' -m pip install -r tools/trocr/requirements-lock.txt
& './storage/ai/trocr/venv/Scripts/python.exe' tools/trocr/download_model.py --model-dir storage/ai/trocr/model
```

These are explicit setup downloads. `requirements-lock.txt` records the tested environment; `requirements.txt` lists the direct recognition dependencies. Other Python/platform combinations require their own validation.

Set `OCR_TROCR_ENABLED=true` in the local, ignored `.env`, restart the application and choose **Reader → TrOCR** in Student Study-load OCR, Faculty Teaching-load OCR or an authorized Admin academic import. Default paths are the local environment above and `storage/ai/trocr/model`. Override `OCR_TROCR_PYTHON` and `OCR_TROCR_MODEL_DIRECTORY` only when using a separately prepared installation. Run `php artisan config:clear` if that installation caches configuration.

The Windows application launcher supplies app-specific PHP upload limits of 8 MB and a 10 MB request limit. A different web server must provide equivalent upload/request limits and allow at least 230 seconds for this synchronous reader. This does not change global PHP settings. The local development server handles requests serially; a deployed installation needs concurrency and queue/load evaluation before multi-user use.

## Recognition and privacy

- Checkpoint: `microsoft/trocr-small-printed`, pinned revision `04e994ab854b0089d4929f48c2b4dbe2ce78a340`.
- Safetensors loading with `local_files_only=True`, remote code disabled, no credentials passed and Hugging Face telemetry/downloads disabled during recognition.
- Setup records SHA-256 hashes and sizes. The worker checks every required local model file against that manifest before inference. These checks detect local damage; a locally edited manifest is not a signed upstream attestation.
- The browser prepares an upright image or selected PDF page and uploads it to the appropriate authenticated endpoint. The original PDF remains in the browser. The server writes a random private temporary file, runs the model, and removes the image after completion, failure or timeout. Under the reader lock, the next request removes recognized temporary upload files left by an abnormal server shutdown.
- One model process per application storage directory; 210-second process timeout, 120 text-region limit, 96 generated tokens per region and 30,000 output characters. Reaching the token bound without a completion token is rejected rather than silently accepted as complete text.
- Page rows and separated cells are segmented from image pixels before line recognition. The result is parsed into editable fields. No expected student, subject, EDP, room or schedule values are inserted into model output.
- Faculty owner and Admin teaching-load endpoints select the fixed `teaching-load` profile: existing segmentation margins, no additional crop border and luminance threshold160. Student endpoints retain their original padded crops. The server chooses this bounded preprocessing; there is no client-selectable profile or change to model weights. Tested Faculty tables improve, while some metadata still needs correction.
- Cancelling in the browser discards the response. Work already running on the server can continue until completion or timeout; the temporary file is cleaned afterward.
- Saving stores a private, unverified draft and the original extracted text. The client-supplied reader label is draft metadata, not authenticated inference provenance. Enrollment, instructor assignments and routing are unchanged.

## Checks

```powershell
Push-Location tools/trocr
& '../../storage/ai/trocr/venv/Scripts/python.exe' -m unittest -v test_worker.py test_profiles.py
Pop-Location
```

The Python boundary tests do not load model weights. Laravel `TrOcrTest` uses fake processes to check authorization, validation, locks, timeout, cleanup and draft compatibility. `tools/ocr-assets/check-trocr-flow.mjs` runs real sample inference followed by correction/save/export and explicitly mocked cancellation/unavailability checks; it requires an isolated seeded loopback application and the `OCR_E2E_BASE_URL`, `OCR_E2E_ISOLATED=true` and `OCR_E2E_OUTPUT` environment variables. Never run reset/seed helpers against working records.

Accuracy results and current limitations are in [TROCR_HANDOFF.md](../../docs/TROCR_HANDOFF.md). Every extraction needs human comparison with its source. PDF input is rendered to a selected image page; handwriting and merged multi-page recognition are not supported. Verification and academic import remain separate authorized review workflows and are never performed by this reader.

## Sources and licensing

- [Microsoft model card](https://huggingface.co/microsoft/trocr-small-printed): printed checkpoint, fine-tuned on SROIE and intended for individual text-line images.
- [Pinned model files](https://huggingface.co/microsoft/trocr-small-printed/tree/04e994ab854b0089d4929f48c2b4dbe2ce78a340).
- [Transformers TrOCR documentation](https://huggingface.co/docs/transformers/model_doc/trocr): processor and encoder-decoder inference.
- [Microsoft TrOCR implementation](https://github.com/microsoft/unilm/tree/master/trocr) and [UniLM repository MIT license](https://github.com/microsoft/unilm/blob/master/LICENSE).

The adapter is application code using Transformers; no upstream training scripts are copied here. Model weights and installed dependency packages are not redistributed in this repository. The upstream code license is not presented as a separately verified model-weight license. Retain the source model card and each dependency's own license when packaging an installation.
