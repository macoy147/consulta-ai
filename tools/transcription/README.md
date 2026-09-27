# Local recorded-speech transcription

This optional reader produces an editable English transcript from a recorded WAV file using a local Whisper model. A transcript remains a review draft until its author checks it and separately saves documentation. The reader does not identify speakers, infer attendance, record a microphone or provide live transcription.

## Environment and model setup

The reader reuses the existing [TrOCR Python environment](../trocr/README.md). The tested environment is Python3.13, PyTorch2.8.0+cpu, Transformers4.57.1 and NumPy2.3.3. No additional decoder, resampler or package installation is required. Preparing the Python environment and preparing model files are separate installation tasks; transcription itself runs offline.

The fixed checkpoint is `openai/whisper-base`, revision `e37978b90ca9030d5170a5c07aadb050351a65bb`. The bundled `model-manifest.json` records SHA-256 hashes and sizes for11 public files totaling294,776,748bytes. Model weights and Python packages are not included in this repository.

From the application directory in PowerShell:

```powershell
# Explicit setup download; already verified files are reused.
& './storage/ai/trocr/venv/Scripts/python.exe' tools/transcription/download_model.py

# Read-only integrity check: no network access or file writes.
& './storage/ai/trocr/venv/Scripts/python.exe' tools/transcription/download_model.py --check
```

The default model location is `storage/ai/transcription/model`; the runtime manifest is `storage/ai/transcription/model-manifest.json`. The setup helper supports explicit `--model-dir` and `--manifest` paths for a separately prepared installation. It downloads only fixed public HTTPS artifacts from the pinned revision, sends no credentials, validates every hash/size before replacement and writes the runtime manifest only after the complete model passes verification. It never queries the current upstream branch or executes downloaded code. `--check` compares existing files against the bundled manifest and neither creates the runtime manifest nor downloads missing files.

Configure the local, ignored environment only after the installation has been reviewed:

```dotenv
SESSION_TRANSCRIPTION_ENABLED=false
# Optional overrides when the default local paths are not used:
# SESSION_TRANSCRIPTION_PYTHON=/absolute/path/to/python
# SESSION_TRANSCRIPTION_MODEL_DIRECTORY=/absolute/path/to/model
# SESSION_TRANSCRIPTION_MANIFEST=/absolute/path/to/model-manifest.json
```

The feature is disabled by default. Model presence alone does not grant case access or enable an endpoint. Keep working databases, uploaded recordings, generated output, caches and model weights outside Git. The web server must accept the configured8MiB upload and allow the application's bounded process timeout to finish cleanup; verify those limits for the deployment being used.

## Input and output

Input must be a complete standard little-endian PCM WAV recording,16-bit signed samples at16000Hz, mono or stereo. Both the8MiB file limit and180-second duration limit apply; stereo reaches the byte limit sooner. Stereo is downmixed by the arithmetic mean. Compressed WAV, floating-point WAV, other sample rates, MP3, M4A and WebM are unsupported in this increment. Extension alone does not prove a valid recording.

The worker accepts only server-selected file/model paths and1–2 CPU threads. It uses local safetensors, disables remote code, Hub downloads, implicit tokens and telemetry, and verifies the complete local model manifest before inference. No prompt, language, translation or expected wording is accepted from the caller.

```powershell
& './storage/ai/trocr/venv/Scripts/python.exe' tools/transcription/worker.py `
  --audio 'C:/private/approved-recording.wav' `
  --model-dir storage/ai/transcription/model `
  --manifest storage/ai/transcription/model-manifest.json --threads 2
```

Successful output is one JSON object containing `ok`, `engine`, pinned `model`/`revision`, `language`, `duration_ms`, `text`, `chunks` and `elapsed_ms`. Text is limited to5000 Unicode characters. Each chunk contains `start_ms`, `end_ms`, `text` and `status` (`transcribed` or `silence`). These times mark source windows, **not word alignment or speaker timestamps**. Windows cover the complete input exactly once, without overlap, deduplication or silent output truncation.

The model processes at most30 seconds per window. Longer input is split at a measured quiet interval between18 and30 seconds; a recording without a suitable boundary is rejected for a shorter or clearer source. Digital/near silence is rejected before model loading. Nonsilent windows must pass completion, language, no-speech, repetition and log-probability checks. An uncertain later window rejects the entire result; earlier text is not returned as a complete transcript. These are conservative heuristics, not calibrated confidence or a universal voice detector.

Controlled rejection returns only `{"ok":false,"error":{"code":"…","message":"…"}}` and exit2. Success uses exit0; unexpected failure uses exit3 with a generic safe error. Errors do not include source paths, recording contents, raw model output or stack traces. The application keeps audio in temporary private UUID files, uses a stable reader lock and deletes the upload after success, rejection or timeout. Cancelling in the browser discards the result; already running server work may finish before cleanup.

## Checks and measured limits

Run the boundary and setup tests without model inference or network access:

```powershell
& './storage/ai/trocr/venv/Scripts/python.exe' -m unittest discover -v `
  -s tools/transcription -p 'test_*.py'
```

The28 Python checks cover strict WAV and manifest handling, bounded downloads with a fake HTTPS transport, rejected corruption/oversize/unsupported input, no-speech token identity, window coverage, repetition preservation, whole-result rejection and safe errors. Generated test bytes use ignored `storage/app/private/transcription-tests`, or an explicit `TRANSCRIPTION_TEST_OUTPUT` location. Tests do not reset or access an application database.

The measured model evaluation used16 artificial English/noise cases and one installed synthetic voice. Two of three short clean-speech scripts matched normalized words exactly; the third retained its negation but rendered spoken dates/numbers differently. A51.05-second repeated recording preserved the repeated phrases across two windows. A180-second recording contained153.15seconds of that speech fixture plus26.85seconds of trailing silence: all300 normalized words were retained, with18 lexical differences from the same repeated date/number formatting. Its seven source intervals covered all180000ms; the three tested negated statements each remained six times.

Digital/near silence, independent noise and tone cases were rejected, including a recording whose correct first speech segment was followed by uncertain noise. Raw unguarded model outputs on these sources contained invented words and sentences. Speech reduced to0.5% amplitude was rejected even though forced model decoding recovered its words: the quiet-speech gate has a known false rejection. These outcomes do not establish general accuracy for real accents, overlapping speakers, classroom noise, Cebuano or Filipino.

Fresh-process wall measurements on the tested CPU were11.032seconds for a9.87-second clip,1.016seconds for silence rejection,10.655seconds for noise rejection and14.648seconds for the51.05-second fixture. The180-second case took25.874seconds after a shared6.645-second model load. Hardware/load affect latency; human review remains required, particularly for names, dates, numbers and negation.

## Sources and provenance

- [Pinned model files](https://huggingface.co/openai/whisper-base/tree/e37978b90ca9030d5170a5c07aadb050351a65bb) and [model card](https://huggingface.co/openai/whisper-base).
- [OpenAI Whisper model card](https://github.com/openai/whisper/blob/main/model-card.md), including hallucination and language-performance limitations.
- [Transformers4.57.1 Whisper documentation](https://huggingface.co/docs/transformers/v4.57.1/en/model_doc/whisper).
- [OpenAI Whisper source and license](https://github.com/openai/whisper).

`provenance.json` records the public checkpoint, tested dependency versions and evaluation scope. The adapter is application code using Transformers; no upstream training script or model weight is redistributed here. Retain the upstream model card and each dependency's license when distributing an installation. A local hash manifest detects changed bytes; it is not a signed upstream attestation.
