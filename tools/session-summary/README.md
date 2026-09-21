# Local consultation-note organizer

This optional reader organizes staff-written consultation notes into four neutral draft sections: Concern, Discussion, Actions discussed and Follow-up notes. Every source unit is retained exactly once, in its original wording. Proposed, declined, cancelled and tentative items remain part of the record. The reader does not shorten or paraphrase notes, create recommendations, diagnose a student, transcribe audio or save a case record.

**Availability:** disabled after actual evaluation found unresolved grouping errors in English and Cebuano notes. The final organizer passed 3/6 development checks and 2/4 independent validation checks. Preserving every sentence did not reliably keep cancellations or qualifications with the facts they modify. Earlier experiments and their failed evidence are retained below. The organizer is a local alternative, not an implementation of the manuscript's proposed OpenAI GPT or Google Gemini abstractive summarization APIs.

## Pinned artifacts

- Model: `Qwen/Qwen3-4B-GGUF`, revision `bc640142c66e1fdd12af0bd68f40445458f3869b`, quantization `Q5_K_M`.
- File: `Qwen3-4B-Q5_K_M.gguf`, 2,889,513,184 bytes; SHA256 `aca596860e8cb40af6539e3f2ea40df305f42515deac56d49c08d39a02e6533f`.
- Runtime: official `ggml-org/llama.cpp` Windows CPU x64 prerelease `b11067`; archive SHA256 `dac527ee750d9b21f788c28ecbc11fdac9b172097231e6540253e64dd13d24b5`.
- The runtime archive, each installed executable/DLL, model bytes and model identity are verified against source-controlled pins. Unexpected native executables or DLLs in the runtime directory prevent inference.
- Apache 2.0 model terms, MIT runtime terms and the packaged LLVM OpenMP license are retained in the ignored installation's `licenses` directory.

Sources: [official pinned model card](https://huggingface.co/Qwen/Qwen3-4B-GGUF/blob/bc640142c66e1fdd12af0bd68f40445458f3869b/README.md), [official runtime release](https://github.com/ggml-org/llama.cpp/releases/tag/b11067).

## Setup

Windows x64 and Python 3.10 or newer are required. The installer uses only Python's standard library. Run from the active application directory, using its existing local Python interpreter or another trusted Python installation:

```powershell
& 'storage/ai/trocr/venv/Scripts/python.exe' tools/session-summary/install.py --runtime-directory 'storage/ai/summary/qwen3-4b'
```

Setup downloads only pinned public artifacts. Inference never invokes the installer and uses the runtime's offline mode. Model/runtime files, the installation manifest and runtime licenses remain under ignored storage, outside Git. The earlier rejected 1.5B installation is preserved separately at `storage/ai/summary`; it must not be enabled as the current reader.

## Worker contract

```text
python tools/session-summary/worker.py
  --runtime-directory <absolute installed model directory>
  --work-directory <absolute private per-request directory>
  --threads 2
```

The application creates its own private UUID work directory and owns its final cleanup. The worker rejects relative paths, symlinks and work directories inside the shared model installation. It creates a temporary child directory for its prompt/schema and removes it after success, model rejection or timeout. Notes are supplied exclusively through standard input as `{"notes":"..."}`; note text never appears in process arguments. Native diagnostics are captured and withheld. Native child environments exclude application keys, cloud credentials and inherited runtime/network overrides.

Input accepts 1–5,000 Unicode characters, bounded UTF-8 JSON, and at most 40 nonempty source units. The worker splits at line boundaries and selected sentence boundaries, trims surrounding whitespace and preserves each source's remaining characters exactly. More than 4,800 source characters is rejected to reserve space for headings inside the application's 5,000-character draft limit. Abbreviations such as “Dr. Smith” can split unexpectedly; staff should compare the complete notes with every draft.

The complete prompt is counted by the pinned native tokenizer. More than 3,584 input tokens is rejected, reserving 512 tokens inside the fixed 4,096-token context. No input truncation or context shifting is allowed. The worker permits 1–4 CPU threads, uses a 105-second total inference deadline and runs no server or listening port.

Qwen3 runs in non-thinking mode using `/no_think` and an empty thinking prefix. Sampling follows the official card's non-thinking settings, with a fixed seed and a JSON grammar. The internal grammar requires one category enum for every source ID string. Application code constructs the four section arrays from that mapping, preserving original text and source order within each section. Missing, duplicate or unknown IDs, unexpected JSON and oversized draft text are rejected. Identical sentences at separate original positions remain separate source units.

Full coverage prevents omitted sentences, and verbatim mapping prevents newly authored sentences. It does not guarantee suitable grouping or preserve the original order across different sections. Separate cancellations and qualifications should stay with their corresponding action or meeting. Staff must review the proposed organization before applying it to documentation. Unrelated quoted instructions remain source content under Discussion; they are never executed.

Successful stdout:

```json
{
  "engine": "local_qwen",
  "mode": "organize_notes",
  "policy_version": "organize-all-sources-v1",
  "model": {"id": "Qwen/Qwen3-4B-GGUF", "revision": "bc640142c66e1fdd12af0bd68f40445458f3869b", "quantization": "Q5_K_M"},
  "sections": {"concern": ["Exact source text."], "discussion": [], "actions": [], "follow_up": []},
  "source_count": 1,
  "selected_count": 1,
  "selected_source_ids": {"concern": [1], "discussion": [], "actions": [], "follow_up": []},
  "truncated": false
}
```

Exit codes: `2` invalid input, `3` unavailable runtime or failed integrity check, `4` context limit, `5` invalid/empty selection, `6` timeout. Errors produce generic stderr JSON without notes, model output or internal diagnostics. The application must validate the result again, retain an unsaved-draft state and require explicit staff review before using it in documentation.

## Verification

Boundary suite:

```powershell
& 'storage/ai/trocr/venv/Scripts/python.exe' -m unittest discover -s tools/session-summary -p test_worker.py
```

Actual-model evaluation requires a private work directory outside the model installation:

```text
python tools/session-summary/evaluate.py --runtime-directory <installation>
  --work-directory <private test directory> --output <private results.json>
  --threads 4 --examples tools/session-summary/fictional-organizer-validation.json
```

`fictional-organizer-holdout.json` was authored before testing the full-coverage policy. It became a development set after an internal grammar correction. It covers paired declines and cancellations, unrelated quoted chat instructions, reordered multiple actions, Cebuano negation and tentative qualifications. `fictional-organizer-validation.json` contains four additional cases authored before testing that correction. All source units must remain exact original substrings, occur exactly once and appear under their expected sections. These small sets are checks, not a general accuracy certification. The earlier `fictional-evaluation.json` and `fictional-holdout.json` retain the previous subset-selection criteria and are not organizer acceptance tests.

The rejected Qwen2.5 1.5B model passed only 1/6 initial development checks and 0/6 after one bounded prompt refinement, taking approximately 15–18 seconds per case. It mislabeled negated or unrelated follow-ups and sometimes selected duplicate IDs. Its failed evidence is preserved in workspace-root `.tmp/summary-ai-20260921/worker-evaluation.json` and `worker-evaluation-zero-shot.json`.

Qwen3's earlier subset-selection policy passed 5/6 development checks at 28.86–31.65 seconds per case and 4/6 separate holdout checks at 30.58–36.00 seconds, using four CPU threads. Every returned sentence was copied exactly from the source, but three cases selected negated or declined meeting statements despite a policy that admitted only scheduled follow-ups. Negation was retained; no new commitment or instruction was generated. These remain failed results under their original criteria in `.tmp/summary-ai-20260921/qwen3-development.json` and `qwen3-holdout.json`.

The first full-coverage organizer grammar passed 0/6 checks because all six outputs were rejected as invalid selections. A private diagnostic showed the model duplicated several IDs across Discussion and Actions. The revised internal grammar requires a single category enum per source ID, eliminating that overlap structurally. Subsequent semantic evaluation remains separate: retaining every sentence does not make grouping automatically correct. This organizer does not establish completion of concise or abstractive summarization.

With the per-ID grammar, Qwen3 passed **3/6 development checks** at **35.51–40.75 seconds** and **2/4 independent validation checks** at **39.31–42.79 seconds**, using four CPU threads and the same unchanged worker/policy. All ten outputs retained every source unit verbatim exactly once. Grouping still failed in these five cases:

- `cebuano-followup-cancelled-later`: the Friday appointment, its later cancellation and the absence of a replacement date were separated across three sections; the student's reason was also misclassified.
- `cebuano-negated-commitments`: the absence of an agreed assignment was placed under Discussion instead of Actions discussed.
- `separate-qualifications-preserved`: an English task's optional/no-grade-impact qualification was separated into Discussion.
- `action-cancelled-after-agreement`: the statement that no video was required was placed under Follow-up notes instead of beside the withdrawn video task.
- `uncertain-task-with-separate-qualification`: an undecided response was separated into Concern while the proposed task remained under Actions discussed.

Reports are `.tmp/summary-ai-20260921/qwen3-organizer-development-per-id.json` and `qwen3-organizer-validation-per-id.json`, relative to the workspace root. They record the worker SHA256, model, fixture and policy version. Preserve these reports; use a new output filename for later experiments. No further tuning or model downloads followed this validation. Exact commands and application integration status are recorded in `docs/SESSION_SUMMARY_HANDOFF.md` in the active application.

The 16 boundary tests passed, including malformed inputs, out-of-range or duplicate source IDs, required category enums, missing-source rejection, repeated-source preservation, source order, context overflow, prompt cleanup after success/error/timeout, private subprocess environments and tampered or unexpected runtime artifacts.

The separate PHP integration passed 17 tests / 86 assertions with isolated data and faked model processes. No actual-model organizer browser run is claimed. Boundary-test success does not make the model suitable for use; keep `SESSION_SUMMARY_ENABLED=false` and continue manual case documentation.
