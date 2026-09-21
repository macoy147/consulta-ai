# Study-load and teaching-load OCR testing

Updated: 2026-09-21

The default reader uses **Tesseract.js 7.0.0**. Optional local **TrOCR** is available when its model/runtime is installed and enabled. Both pages accept printed English PDF, JPG, PNG and WebP files up to 8 MB. Images are limited to 24 megapixels; PDFs must be unlocked and contain 1-20 pages. Start with fictional samples, then compare authorized documents against every extracted field and subject row. Successful recognition on a small set does not establish general accuracy.

## PDF page selection and review

1. Sign in as a student and open **Study-load OCR**. Choose `tests/Fixtures/samples/study-load-two-pages.pdf`.
2. Confirm that the preview starts at **PDF page 1 of 2**, showing the fictional cover.
3. Choose **page 2**, then **Read page** with **Standard (Tesseract)** selected. Compare all eight identity/term fields and three subject rows with the sample expectations below.
4. Correct a field and try changing pages. Declining replacement must keep the correction, selected page and preview. Cancelling preparation must prevent a late result from replacing them.
5. Confirm review, save, reopen and export. The draft must remain unverified; no document preview should survive a reload.
6. Choose `tests/Fixtures/samples/study-load-image-only.pdf` and read its single page. It has no extractable PDF text and must still be recognized from rendered pixels.
7. Try an invalid, password-protected, over-8-MB or over-20-page PDF. The error must preserve any existing review and source preview. Choose a PNG afterwards: PDF page controls should disappear and image recognition should remain available.

Each PDF reading processes one selected page. Changing pages replaces the review after confirmation; it does not append or merge subjects. Save or download a needed draft before replacing it. The original PDF remains in the browser. Standard reads the rendered pixels there; optional TrOCR sends only the selected page's prepared image to the application's own server. Saved drafts contain reviewed fields and extracted text, not the PDF.

## Optional TrOCR check

Select **Reader → TrOCR**, then **Try the sample**, or choose a file and use **Read image** / **Read page** as appropriate. Allow roughly 30 seconds on the tested CPU; a busy/unavailable model returns a status rather than silently switching readers. Compare every field, particularly repeated ID digits, names, enrollment status and subject codes. In the recorded student-image evaluation, the sample's subject rows matched but its ID required correction; one supplied portal image needed name/status and a subject-code correction. These image results do not establish TrOCR accuracy for every PDF page. Save only after comparing with the source.

TrOCR uploads a prepared image to the application's own server for local processing, then deletes the temporary file. Standard processes the image in the browser. Cancellation discards late results; already-running server work can continue until completion or timeout. See [TrOCR setup and measured results](TROCR_HANDOFF.md).

The fictional student PDF compatibility check sent only a rendered PNG and returned three subject rows in 47.6 seconds. It matched 20 of 21 subject cells exactly and all 21 after case/whitespace normalization; identity fields matched 3 of 8 exactly and 7 of 8 after that normalization. The ID still lost a zero and required correction. This confirms that the selected-page workflow reaches the local model, not that TrOCR is the more accurate reader. Standard remains recommended for these samples.

## Portal study-load check

1. Open version3.0 at http://127.0.0.1:8002 and sign in as a student.
2. Open **Study-load OCR**. Refresh with **Ctrl+F5** after updating the application.
3. Choose the study-load JPG/PNG/WebP, keep **Standard (Tesseract)** selected and choose **Read image**. For a PDF, select its page and choose **Read page**.
4. Compare the name, ID, program, year, section, semester, school year and printed status with the preview.
5. For the supplied five-subject layout, expect five rows. Check leading zeros in EDP codes, subject-code spacing, blank/L types, units, days, full time ranges and rooms. Do not infer faculty assignments.
6. Correct any discrepancies, confirm review and save only if the draft should replace this account's current OCR draft.

Two authorized five-row portal images passed exact comparison of all eight fields and 35 subject cells each with Standard. A separate fictional portal test needed two whitespace corrections, which saved and reopened correctly. Unreadable time values should leave an identifiable subject available for correction and display a review warning. Decorative logo/barcode text can also produce a warning; inspect the source before accepting the result. These examples are a bounded evaluation, not an accuracy guarantee.

Standard now rereads uncertain text regions at several contrast thresholds. A replacement requires agreement from multiple stronger-confidence readings while retaining already confident words. Disagreement keeps the earlier reading and may add a review warning. Do not treat the absence of a warning as proof of correctness or substitute known student values into the recognition result.

## Faculty teaching-load check

Sign in as faculty and open **Teaching-load OCR → Try the sample**, keeping Standard selected. The five expected fields are Jordan Example, SAMPLE-FAC-01, Sample Computing Department, First Semester and 2026-2027. Compare all eight cells in each row:

| EDP code | Subject code | Type | Units | Section | Days | Time | Room |
| --- | --- | --- | --- | --- | --- | --- | --- |
| EDP-401-A | IT401 | LEC | 3 | 4A | MWF | 08:00-09:00 | R-401 |
| EDP-402-B | IT402 | LAB | 1 | 4B | TTH | 09:00-10:30 | LAB-2 |
| EDP-403-C | GE403 | LEC | 3 | 4C | FRI | 13:00-14:00 | R-303 |

The current fictional faculty sample produced all five fields and 22 of 24 exact cells with Standard; two subject codes needed manual correction. Its TrOCR run produced no parsed faculty fields or class rows, so faculty TrOCR accuracy remains unresolved. Do not present either result as perfect recognition. Use Standard for the faculty sample, check the source and correct the codes before exercising save/reopen/export. See [teaching-load implementation limits](TEACHING_LOAD_OCR_HANDOFF.md) and [sample sources](TEACHING_LOAD_SAMPLE_SOURCES.md).

After saving, verify that the draft belongs only to that faculty account and that verified teaching assignments, class schedules, consultation availability and record access remain unchanged. Faculty and student drafts must not appear in another account's reader.

## First test: read the sample

1. Sign in as a student. Open **Study-load OCR** in the menu.
2. Choose **Try the sample**. Wait for reading to finish.
3. Compare the fields and all subject cells against the preview. Use **Open full-size image** if needed.
4. Confirm that the result shows **Fictional sample** and **Unverified draft**.

Expected student fields:

| Field | Expected value |
| --- | --- |
| Student name | Alex Sample |
| Student ID | 20000001 |
| Course / program | BSIT |
| Year level | Third Year |
| Section | 3B |
| Semester | First Semester |
| School year | 2026-2027 |
| Status printed on document | Sample only |

Expected subjects:

| EDP code | Subject code | Type | Units | Days | Time | Room |
| --- | --- | --- | --- | --- | --- | --- |
| EDP-311-A | IT311 | LEC | 3 | MWF | 08:00-09:00 | LAB-1 |
| EDP-312-A | IT312 | LEC | 3 | TTH | 09:00-10:30 | LAB-2 |
| EDP-107-A | GE107 | LEC | 3 | MWF | 10:00-11:00 | R-301 |

## Review and draft checks

| What to try | Expected result |
| --- | --- |
| Download the sample image, choose that file, and press **Read image**. | The same three subjects and identity are extracted through normal file upload. |
| Open **Original extracted text**. | The original reading remains visible, including text that did not become a field. |
| Correct a field or subject cell. | The correction stays in the form; the review checkbox becomes unchecked. |
| Add a subject row, fill it, then remove it. | Rows are editable and removable. No more than 40 rows can be added. |
| Try to save without checking the review box, or with no student name/ID, or a subject missing its EDP/subject code. | Saving is blocked and the incomplete control is identified. |
| Review the values, check the box, and save. | A saved status appears; the result stays an unverified draft. Saving replaces this account's previous OCR draft. |
| Refresh the page or leave and reopen it. | Saved corrections and rows return. The original image preview does not return because the image was not stored. |
| Check the review box and choose **Download draft**. | A JSON file contains the reviewed values, `verified: false`, and `is_sample: true` for the built-in sample. |
| Edit a field after checking the review box. | The box clears and another review is required before saving/exporting. |
| Change a field, then choose **Read image**, **Read page**, another file/sample or another PDF page. Dismiss the replacement confirmation. | Unsaved corrections and the selected source remain. Accepting the confirmation allows the new reading to replace them. |
| Press **Cancel reading** while reading, preparing a PDF page or loading the sample. | Controls become available, and an existing result is not overwritten by a late response. |
| Open the page on a phone. | Buttons and fields remain usable; the subject table scrolls inside its card without making the whole page scroll sideways. |

Use a test account for saving exercises: each account has one OCR draft, so saving the sample can replace a draft already saved by that account.

## File and access checks

| Input or situation | What to assess |
| --- | --- |
| Straight, well-lit printed English JPG/PNG/WebP. | Compare every extracted value against the image. Missing fields or mismatched subject rows need manual correction. |
| Slightly blurred, skewed, dark, or cropped study load. | Record missing/wrong values and any warnings. The reader may produce partial or incorrect text without detecting every mistake; successful completion alone is not a pass for accuracy. |
| Blank image or image with no text. | A no-readable-text message should appear when the recognizer returns no text. If it guesses text, do not accept it as a valid study load. |
| PDF containing 1-20 pages, up to 8 MB. | Page selection and preview are available. Only the selected page is recognized; pages are not automatically merged. |
| Invalid, password-protected or over-20-page PDF. | An error appears; any previous review and preview remain available. |
| Image over 8 MB, over 24 megapixels, or a side over 12,000 pixels. | It is rejected with a size message; the existing draft remains available. |
| Guest or account with a different role opening the OCR address. | Guests are directed to sign in; non-student roles cannot access the student reader. |
| A second student account opens the reader. | The first student's saved draft is not visible. |
| Compare **Verified study load** before and after saving an OCR draft. | Official enrollment, subjects, faculty assignments, routing, and schedules are unchanged. |

For each new document, record the browser/device, image quality, reading time, expected subject count, detected count, wrong/missing fields and cells, and whether manual correction can recover the result. Keep the original comparison local and remove personal details before sharing evidence.

## Current limits and continuing evaluation

- Printed English image files and selected PDF pages. Handwriting, automatic merging of multiple pages and more than 40 subject rows per draft remain unsupported.
- Images are bounded to a longest side of 3,000 pixels. Small screenshots below 1,500 pixels are enlarged up to 3x with high-quality smoothing; enlargement cannot restore missing image detail.
- The fictional student sample and two supplied portal images passed exact Standard field comparison; another fictional portal layout needed whitespace corrections. Faculty sample recognition still needs code corrections. Representative institutional document sets and varied capture conditions have not been evaluated.
- PDF pages are rendered locally with bundled PDF.js. The PDF itself is not sent to the server; TrOCR receives only the prepared page image. Saved drafts remain private and unverified.
- TrOCR's local printed-text worker includes text-region handling but still makes recognition errors. Student-image measurements and the failed faculty sample evaluation are separate evidence; neither establishes general accuracy on PDFs or official forms.
- OCR does not verify enrollment or faculty assignments, infer the assigned teacher, update availability or grant permissions. Importing a reviewed draft into official records is not implemented.

Implementation evidence and references are in [OCR_HANDOFF.md](OCR_HANDOFF.md). The website's system overview and visual walkthrough belong on the landing page; workspace pages retain concise controls, statuses, and validation.

## PDF verification and historical checks

- September 21 PDF browser verification passed selected page recognition, image-only PDF recognition, correction/save/reopen/export, declined page replacement, cancellation with a late render, invalid/oversized/password/over-20-page rejection, mobile layout and switching back to PNG. Standard matched all eight fields and 21 subject cells from each fictional document. Evidence: workspace-root `.tmp/ocr-pdf-20260921/results/pdf-final/`. No external runtime requests or browser errors occurred. The delay used for the cancellation check affected delivery timing only; recognition used actual rendered pixels.

The checkpoints below preceded PDF support and the latest quality refinement. Their counts and formerly unsupported-file checks describe those earlier builds.

- 2026-09-21: supplied real image passed all8fields/35subjectcells; original fictional sample and review workflow passed; additional fictional five-row portal passed with two spacing corrections. Final full isolated suite: **344 tests / 3,014 assertions**. Evidence: workspace-root `.tmp/portal-ocr-20260920/`; actual personal data is restricted to its private subfolder. The real document was not saved as a draft. Detailed scope is in OCR_HANDOFF.md.
- 2026-09-15: the real browser reader correctly extracted all **8 student fields and 21 subject cells** from the fictional sample, using the simplified page.
- Correction/save/reopen/export, repeated review, replacement protection, sample cancellation, ordinary image upload, unsupported PDF, an image over 8 MB, a blank image, and recovery of the saved draft all passed. Desktop and mobile screenshots were inspected; the mobile page fit the viewport. No browser errors or external runtime requests occurred.
- Evidence is in workspace-root `.tmp/page-tour-20260914/ocr-check-20260915/`, including `workflow-results.json`, `actual-sample-extraction.json`, and screenshots. These checks used the isolated test app at port 8368 with its separate SQLite database and storage. Public walkthrough images were captured before test corrections.
- The full Laravel suite passed **32 tests / 336 assertions** after the page cleanup, with SQLite in memory and no connection to the working database. This does not measure recognition quality on official school forms.
