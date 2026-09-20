# Study-load OCR testing

Updated: 2026-09-21

The default reader uses **Tesseract.js 7.0.0**. Optional local **TrOCR** is available when its model/runtime is installed and enabled. Start with the fictional sample, then compare authorized study-load images against every extracted field and subject row. One successful document does not establish accuracy for all school documents.

## Optional TrOCR check

Select **Reader → TrOCR**, then **Try the sample** or upload an image and choose **Read image**. Allow roughly30seconds on the tested CPU; a busy/unavailable model returns a status rather than silently switching readers. Compare every field, particularly repeated ID digits, names, enrollment status and subject codes. The sample's subject rows pass, but its ID requires a correction in the current model output. The supplied portal image needs name/status and one subject-code correction. Save only after comparing with the original. This is a model limitation, not a claim of verified institutional data.

TrOCR uploads a prepared image to the application's own server for local processing, then deletes the temporary file. Standard processes the image in the browser. Cancellation discards late results; already-running server work can continue until completion or timeout. See [TrOCR setup and measured results](TROCR_HANDOFF.md).

## Portal study-load check

1. Open version3.0 at http://127.0.0.1:8002 and sign in as a student.
2. Open **Study-load OCR**. Refresh with **Ctrl+F5** after updating the application.
3. Choose the study-load JPG/PNG/WebP, keep **Standard (Tesseract)** selected and choose **Read image**.
4. Compare the name, ID, program, year, section, semester, school year and printed status with the preview.
5. For the supplied five-subject layout, expect five rows. Check leading zeros in EDP codes, subject-code spacing, blank/L types, units, days, full time ranges and rooms. Do not infer faculty assignments.
6. Correct any discrepancies, confirm review and save only if the draft should replace this account's current OCR draft.

The supplied portal image passed exact comparison of all eight fields and 35 subject cells. A separate fictional portal test needed two whitespace corrections, which saved and reopened correctly. Unreadable time values should leave an identifiable subject available for correction and display a review warning. A general unrecognized-line warning can include decorative logo/barcode text; inspect the original text before accepting the result.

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
| Change a field, then choose **Read image** or another image/sample. Dismiss the replacement confirmation. | Unsaved corrections remain. Accepting the confirmation allows the new reading to replace them. |
| Press **Cancel reading** while reading/loading the sample. | Reading stops, controls become available, and an existing result is not overwritten by a late response. |
| Open the page on a phone. | Buttons and fields remain usable; the subject table scrolls inside its card without making the whole page scroll sideways. |

Use a test account for saving exercises: each account has one OCR draft, so saving the sample can replace a draft already saved by that account.

## Image and access checks

| Input or situation | What to assess |
| --- | --- |
| Straight, well-lit printed English JPG/PNG/WebP. | Compare every extracted value against the image. Missing fields or mismatched subject rows need manual correction. |
| Slightly blurred, skewed, dark, or cropped study load. | Record missing/wrong values and any warnings. The reader may produce partial or incorrect text without detecting every mistake; successful completion alone is not a pass for accuracy. |
| Blank image or image with no text. | A no-readable-text message should appear when the recognizer returns no text. If it guesses text, do not accept it as a valid study load. |
| PDF file. | It is rejected. A screenshot of one page can be tested as a supported image. |
| Image over 8 MB, over 24 megapixels, or a side over 12,000 pixels. | It is rejected with a size message; the existing draft remains available. |
| Guest or account with a different role opening the OCR address. | Guests are directed to sign in; non-student roles cannot access the student reader. |
| A second student account opens the reader. | The first student's saved draft is not visible. |
| Compare **Verified study load** before and after saving an OCR draft. | Official enrollment, subjects, faculty assignments, routing, and schedules are unchanged. |

For each new document, record the browser/device, image quality, reading time, expected subject count, detected count, wrong/missing fields and cells, and whether manual correction can recover the result. Keep the original comparison local and remove personal details before sharing evidence.

## Current limits and later TrOCR evaluation

- Printed English images only. Native PDF intake, handwriting, multiple pages, and more than 40 subject rows are outside this slice.
- Images are bounded to a longest side of 3,000 pixels. Small screenshots below 1,500 pixels are enlarged up to 3x with high-quality smoothing; enlargement cannot restore missing image detail.
- The original fictional sample and one supplied real portal image passed exact field comparison. Another fictional portal layout needed whitespace corrections. Varied lighting, blur, rotation, handwriting and a representative institutional document set have not been evaluated.
- The original image is processed in the browser; extracted text is sent to this application for parsing/saving. Saved drafts remain private and unverified.
- TrOCR's printed checkpoint recognizes individual text lines. A later integration needs page/line handling and evaluation on the same authorized documents before comparing its accuracy and speed with the current reader.
- OCR does not verify enrollment or infer the assigned teacher. Importing a reviewed draft into official records is not implemented.

Implementation evidence and references are in [OCR_HANDOFF.md](OCR_HANDOFF.md). The website's system overview and visual walkthrough belong on the landing page; workspace pages retain concise controls, statuses, and validation.

## Latest verification

- 2026-09-21: supplied real image passed all8fields/35subjectcells; original fictional sample and review workflow passed; additional fictional five-row portal passed with two spacing corrections. Final full isolated suite: **344 tests / 3,014 assertions**. Evidence: workspace-root `.tmp/portal-ocr-20260920/`; actual personal data is restricted to its private subfolder. The real document was not saved as a draft. Detailed scope is in OCR_HANDOFF.md.
- 2026-09-15: the real browser reader correctly extracted all **8 student fields and 21 subject cells** from the fictional sample, using the simplified page.
- Correction/save/reopen/export, repeated review, replacement protection, sample cancellation, ordinary image upload, unsupported PDF, an image over 8 MB, a blank image, and recovery of the saved draft all passed. Desktop and mobile screenshots were inspected; the mobile page fit the viewport. No browser errors or external runtime requests occurred.
- Evidence is in workspace-root `.tmp/page-tour-20260914/ocr-check-20260915/`, including `workflow-results.json`, `actual-sample-extraction.json`, and screenshots. These checks used the isolated test app at port 8368 with its separate SQLite database and storage. Public walkthrough images were captured before test corrections.
- The full Laravel suite passed **32 tests / 336 assertions** after the page cleanup, with SQLite in memory and no connection to the working database. This does not measure recognition quality on official school forms.
