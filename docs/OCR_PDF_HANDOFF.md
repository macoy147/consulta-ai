# PDF intake and printed-text accuracy

Updated September21,2026. Active application: version3.0, port8002. No database migration or working-record import is required.

## Implemented behavior

- Student and faculty readers accept PDF, JPG, PNG and WebP files up to8MB. PDFs contain1–20pages; the selected page is read independently. Changing pages requires confirmation when a review has unsaved changes. Pages are not automatically merged into one draft.
- Locally bundled PDF.js6.3.289 renders the selected page in the browser, capped at3000pixels on the longest side. The original PDF is never sent to the application server. Standard uses the rendered pixels locally; optional TrOCR receives only the prepared page image through its existing private, bounded image endpoint.
- Loading and rendering are cancellable, with a30second preparation limit. Invalid, locked, oversized and over-limit files leave the prior source/review intact. Late work after cancellation cannot replace the current page.
- Standard requests Tesseract word geometry/confidence and rereads at most12uncertain groups using three local grayscale thresholds. A replacement requires at least two agreeing readings with confidence at least85 and at least10above the original group's minimum; high-confidence tokens must remain exact and in order. Other text/spacing is preserved, and unresolved groups generate a review warning. These scores are recognition heuristics, not calibrated probabilities or proof of correctness.
- Both parsers retain identifiable rows when extra/chained time ranges are ambiguous, leave uncertain time/room values blank and warn instead of silently selecting the first range. Missing whitespace before AM/PM is normalized without changing clock values. Raw extracted text remains available.
- Existing authentication, ownership, private draft storage and mandatory review remain. OCR does not verify enrollment, assign faculty, grant permissions or create consultation availability.

## Verified results

- New supplied PNG: actual application upload matches **all8student fields and35subject cells across5rows**, including the previously misread subject code. The same comparison passed on the working8002application without saving the real draft.
- Earlier supplied JPG: all8fields/35cells still match exactly. Real images and extracted identities remain private; do not publish them or use them as public fixtures.
- Existing fictional PNG: all8fields/21cells and full edit/save/reload/export/cancellation/error/mobile workflow passed after refinement integration.
- Two-page vector PDF, image-only PDF and subsequent PNG: each matches all8fields/21cells. **12PDFbrowser checks** passed, including page2selection, declined replacement, cancellation and late-render discard, review/save/reload/export, malformed/oversized/password/21page rejection and mobile layout. No browser errors or external requests.
- **8refinement safeguard checks** pass: consensus rejection, protected numeric/alphabetic token preservation, cancellation, failed reread preservation and bounded work. Actual offline comparison changes only the erroneous word in the new image; the earlier image and both fictional PNGs remain byte-for-byte unchanged.
- Final isolated application suite: **364tests /3,284assertions**, after the final parser formatting changes. Result file: `storage/testing-ocr-pdf-final/results.xml` (ignored). No working database reset/reseed.
- Faculty Standard workflow now passes file/sample reading, manual correction, private save/reload/export and mobile checks:5/5fields and22/24class cells exact before correction. Two subject codes still confuseIwith1 and remain flagged; manual corrections were tested. Faculty TrOCR's earlier zero-field/zero-row evaluation remains a failed accuracy case, not a completed model milestone.

Evidence is under workspace `.tmp/ocr-pdf-20260921/`: shareable fictional `results/`, private real-document `private/`, and scratch rejected inputs `fixtures/`. New real PNG app evidence is `private/new-png-app/`; working-app evidence is `private/working-new-png/`; earlier-image regression is `private/previous-jpg-app/`. Do not move private evidence into source or public assets.

## Reproduce

The existing disposable fixture is port8369 with `.tmp/trocr-20260920/fixture-env.ps1`. Keep its database/storage separate from working8002. Browser helpers under `tools/ocr-assets` use explicit fixture/output environment variables:

- `check-pdf-flow.mjs`: fictional vector/image PDFs and rejection/cancellation workflow; supply OCR_PDF_EXTRA_FIXTURES for locked/21page cases.
- `check-ocr-quality.mjs`: no database; bounded-refinement safeguard cases with explicitly simulated reader outputs.
- `smoke-workflow.mjs`: actual existing student sample and complete draft workflow.
- `check-portal-flow.mjs`: fictional portal or explicitly authorized private image/expectations; real-input mode never saves a draft.
- `check-teaching-load-flow.mjs` with OCR_E2E_ENGINE=tesseract: actual faculty Standard draft workflow. Its TrOCR branch remains an accuracy failure requiring separate work.

PDF fixtures are fictional and were rendered/visually inspected. PDF.js source, licenses and file hashes are in `public/vendor/pdfjs/manifest.json`; rebuild with the pinned dependency and `npm run copy-pdf-assets`. Original PDF pages are rendered to pixels; no expected fixture text is injected into OCR output.

## Remaining limits

These exact comparisons establish the behavior of the tested documents only. General100%accuracy, faculty TrOCR accuracy, handwriting, encrypted PDF entry, automatic multipage merging, verified academic import, official-form evaluation and broader capture-condition testing remain unfinished. The user explicitly prioritizes OCR/PDF accuracy over unrelated3.0work. Keep all real records private and preserve the frozen2.0milestone.

## Final interface and model transport checks

Twelve faculty pages were recaptured with fictional records. The landing gallery passed all50image/navigation/keyboard/mobile/no-script checks. Bundled PDF.js203files and Tesseract22manifest entries match hashes. Documentation links resolve.

Actual PDF page2 through TrOCR completed in47.6seconds: only image/png was uploaded (no original PDF bytes), pinnedmodel returned3rows,20/21cells exact and21/21ignoringwhitespace;3/8fields exact and7/8case/whitespace-normalized. The student ID still misses a zero. No real-value substitution, draft save or external request; temporary images were removed, leaving the stable reader.lock file. Evidence: results/pdf-trocr/.
