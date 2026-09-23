# TrOCR integration checkpoint — September 21, 2026

## September24 Faculty preprocessing improvement

Faculty owner OCR and Admin teaching-load import now select a server-controlled teaching-load profile. It retains the existing segmentation and applies luminance threshold160 without the extra crop border. Student owner OCR and Student Admin import retain the original default image preparation and exact process command. Clients cannot choose the profile. Standard remains the default; existing model pin, offline execution, process limits, temporary cleanup, permissions and review/import boundaries are unchanged.

The original fictional Faculty image improved from no parsed rows to3/5 normalized metadata fields and24/24 literal table cells. A separate fictional Faculty PNG produced4/5 normalized fields and32/32 literal cells; its actual browser-rendered PDF page2 improved from3/5 to4/5 normalized fields with32/32 literal cells. Normalization ignores case and whitespace only. The Faculty ID label still has a recognition error; the original Faculty name also needs correction. No expected values, aliases or text substitutions enter inference.

A global preprocessing change was rejected because a previously correct Student subject code acquired an error. The final default Student rerun has byte-identical complete model text and per-region output to its original baseline, including the existing unresolved sample-ID error. Authorized real Student evidence remains private.

Active focused PHP regression passes70 tests/1,090 assertions and full regression passes945 tests/7,182 assertions; all18 Python boundary/profile tests pass. The first sandbox Python attempt failed on temporary-directory permissions; a workspace-contained run with normal permissions passed. Six actual integrated browser groups pass on isolated8380: Faculty original/independent PNG, Admin independent PNG/PDF page2, unchanged Student sample, role rejection and no-save preservation. Actual worker arguments confirm Faculty profile selection and unchanged Student defaults. All model text matches the frozen evidence, all non-login records/private drafts are preserved, temporary uploads are cleaned and there are no JavaScript/server/external errors. Private evidence: workspace `.tmp/faculty-trocr-20260924/browser-active/results/result.json`.

Working8002 Faculty Try the sample → TrOCR also passed against the same frozen model text and parsed values:1/5 literal metadata,3/5 normalized metadata,24/24 literal cells. All non-login table counts/hashes and private OCR draft bytes were preserved; no save/import/preview endpoint was called, the uploaded image was removed and no browser/server/external error occurred. Working settings, schema and processes were unchanged. Evidence: adjacent `working-result.json`. Source publication verification follows. The profile source patch excludes evaluation scripts, expected text, real documents and model weights. Earlier sections below retain their historical status.

## Current result

The optional local TrOCR reader is implemented and enabled in the working version3.0 app on port8002. Standard/Tesseract remains selected by default. Student → Study-load OCR → Reader → TrOCR runs the pinned model; review, correction, private draft save/reload/export and cancellation protections work. This is a student draft reader, not verified enrollment import or the full manuscript scheduling pipeline.

### Accuracy measured on this machine

| Input | Actual result | Review needed |
| --- | --- | --- |
| Original fictional sample | 3 rows / 21 subject cells correct; 7 of8 identity fields match after ignoring case and whitespace | Student ID loses one zero; name/year/status casing differs. Browser check corrects identity before saving. |
| Supplied real portal image | 5 rows; 32/35 cells exact, 34/35 after ignoring case/whitespace; 4/8 fields exact, 6/8 normalized | Name, printed enrollment status and one subject code need correction; two other subject codes differ in spacing. About28seconds. |
| Standard/Tesseract on the same real image | All8fields and35cells exact | Still requires the normal review confirmation. |

These two documents do not establish general accuracy or superiority over Standard. Raw real-document evidence is restricted to workspace-root `.tmp/trocr-20260921/private/`; never publish it or its source image. Public-safe sample evidence is in `.tmp/trocr-20260921/results/sample/`. Exact versus normalized matches are distinguished above; normalized checks ignore case and whitespace only and do not correct model characters.

### Completed verification and fixes

- Final Laravel suite: **345 tests /3,033 assertions**, isolated memory database/storage. **14 Python boundary tests** passed without loading model weights. Laravel's **12 TrOCR tests /122 assertions** use fake processes for access, limits, error mapping, lock, timeout, cleanup and metadata behavior.
- Actual browser sample inference ran locally with pinned safetensors. Required review, identity correction, save/reload/export, reader-label preservation and mobile layout passed. Unavailable and late/cancelled responses are explicitly mocked browser checks, not model accuracy evidence. No external runtime requests or browser errors.
- Actual 3,152,122-byte blank PNG upload reached the worker and returned422; the saved fictional draft survived. The initial PHP30-second timeout was reproduced and fixed. Recognition sets a bounded request budget above the210-second child-process timeout, allowing cleanup; the Windows launcher applies per-app8MB upload/10MB request settings without global PHP changes.
- Temporary uploads are deleted after success/failure/timeout; interrupted UUID uploads are removed by the next reader while holding the same lock. Both model-file sizes and SHA-256 hashes are validated against the local setup manifest. Inference is offline with local safetensors and no credential inheritance or text fallback.
- Generic pixel-based line splitting improves long text; no expected student/subject values are injected. Generation is deterministic, with a96-token region bound and explicit rejection of incomplete generations. Existing40subject/page/input limits remain.
- Working8002 passed both readers on the fictional sample without saving a draft. Standard took about1.9seconds and TrOCR about27seconds in that smoke check. Working server PID16608 started September21 07:12 local time; its app-isolation guard passed. No database migration/reset/reseed or official-record writes.
- README, landing privacy/reader FAQ, setup guide and this handoff reflect actual image handling. The working page retains concise controls/status. Setup is documented at `tools/trocr/README.md`; model weights, virtual environment, secrets, private images and drafts stay excluded from Git.

### Remaining scope

Broader accuracy evaluation and any tuning require authorized documents with separate evaluation data. Native PDF/handwriting/multipage reading, faculty teaching-load intake, registration integration, confirmed OCR-to-enrollment import, availability integration, production queue/concurrency and remaining manuscript AI models are not completed by this slice. Browser cancellation discards the result but cannot guarantee immediate server-process termination; bounded server work may continue until cleanup.

The September20 record below is historical and superseded by this result. Its reference to a preserved running8001 copy is obsolete; that folder was archived/deleted and must not be recreated.

## Historical September20 checkpoint

In progress and unpublished. The user redirected work to a groupmate's database-table-count and OCR failure concerns. Exact groupmate error/version/sample result is pending; do not assume their failure is TrOCR, which is not in the published branch yet.

## Saved implementation

- Isolated Python3.13 environment in ignored `storage/ai/trocr/venv`, CPU torch2.8.0 and pinned Transformers4.57.1/Pillow/numpy/sentencepiece. Pinned Microsoft `trocr-small-printed` revision `04e994ab854b0089d4929f48c2b4dbe2ce78a340`, safetensors plus tokenizer/config files under ignored `storage/ai/trocr/model`. Setup manifest identifies the model/revision. No global Python install or external inference API.
- `tools/trocr/worker.py` segments lines/cells and executes real offline TrOCR inference. No Tesseract text fallback. Download and benchmark helpers and dependency lock are saved beside it. The runtime agent stopped on usage limits before finishing its documentation/final handoff; inspect latest worker changes and tests before publishing.
- Laravel `TrOcrReader`, config/ocr.php, authenticated student recognition route/controller, and Reader selector in existing OCR UI. Standard/Tesseract remains default. TrOCR requires OCR_TROCR_ENABLED plus a prepared local model. Working .env has not been enabled. Temporary uploads are private and removed after completion/failure; process is locked and bounded to210seconds. Browser cancellation discards/aborts the request but server work may continue until completion/timeout.
- Draft reader metadata is explicitly unverified client metadata, not authenticated inference provenance. Existing draft review/ownership and official-enrollment separation remain unchanged.

## Verification and outstanding issues

Focused Laravel suite passed **17 tests /198 assertions**, including existing study-load tests. These fake model processes to test access, upload bounds, private cleanup, missing/busy/invalid model behavior, timeout, parsing and draft compatibility; they do not prove model accuracy.

Real initial CPU proof read all21subjectcells but misread name/ID in34.8seconds. After generic padding changes, `.tmp/trocr-20260920/benchmark-final.json` reports25.42seconds, normalizedCER0.01087/WER0.06186 and allidentityvalues/subjectcellspresent. These presence checks are not a final exact-field/browser result. Raw output is in the benchmark evidence. Inspect and validate the final worker; never correct recognizer output to expected fixture text or claim official-form accuracy.

Remaining before release: review/test final segmentation and generation limits; map worker `no_text`/`too_much_text` to422 rather than generic503; complete setup README/license/provenance; actual TrOCR browser correction/save/export/error/cancellation checks (`tools/ocr-assets/check-trocr-flow.mjs` was being prepared; inspect before running); full isolated suite; landing/README/privacy copy; sample capture; working enablement and smoke; progress handoff and Git release. Current PHP upload limit is2MB despite application8MB limit, so configure an isolated app-server limit or adapt the prepared-upload limit before claiming8MB TrOCR support. Do not change global PHP/database settings.

## Groupmate diagnosis evidence

The Standard/Tesseract browser workflow passed again against isolated port8369: all8identityfields/21subjectcells, normal file upload, correction/save/reload/export/re-review, cancellation, invalid/oversized/blank input and mobile checks, with no browser errors/external requests. Evidence: workspace `.tmp/trocr-20260920/results/standard/`. All22 asset checksum entries matched. `v2.0.0` omitted OCR assets; `v2.0.1` and currentpublished3.0 include23files counting the manifest. The groupmate's installed version and failure remain unknown.

Only disposable `.tmp/trocr-20260920/database.sqlite` was reset/seeded; working databases were not migrated/reset/reseeded. Fixture server PID20448 on8369 was stopped after verifying its PHP path and start time. Both working8001/8002 health endpoints still returned200. Working app8002 and preserved8001 remain separate. No publication of partial TrOCR work.

## Primary references

- https://huggingface.co/microsoft/trocr-small-printed — single-text-line model, not a full-page table parser.
- https://huggingface.co/microsoft/trocr-small-printed/tree/04e994ab854b0089d4929f48c2b4dbe2ce78a340 — pinned checkpoint.
- https://huggingface.co/docs/transformers/model_doc/trocr — processor/model inference.
- https://github.com/microsoft/unilm/blob/master/trocr/README.md and root LICENSE — upstream implementation/license reference; do not invent a separate model-weight license statement.
