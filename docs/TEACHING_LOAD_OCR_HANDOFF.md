# Faculty teaching-load OCR — unfinished local work

## September 21: PDF intake and Standard accuracy verified

PDF page selection and image-only PDF reading are implemented. The newest supplied PNG and earlier JPG each match all 8 student fields and 35 subject cells; the newest PNG also passes on working port8002 without saving real data. Final isolated suite: **364 tests / 3,284 assertions**. Twelve PDF browser checks, twelve student workflow checks and eight refinement safeguards passed. Faculty Standard review/save/reload/export is verified with two flagged subject-code corrections; faculty TrOCR accuracy remains unresolved. See [OCR_PDF_HANDOFF.md](OCR_PDF_HANDOFF.md) for evidence and limits. Earlier descriptions of PDF support as absent are historical.


Updated September 21, 2026. Branch `version-3.0`; last published commit remains `ac6a6b41b3642719cf7f7781700119aaa302f821`.

## Scope and current files

New faculty-only page at `/faculty/teaching-load/ocr`, linked from the sidebar and Availability & slots. Five faculty/term fields and eight class columns including section. Standard/Tesseract and the existing optional local TrOCR service feed a separate TeachingLoadOcrParser. Reviewed drafts are private files at `ocr/teaching-load/{authenticated account ID}/draft.json`; the server fixes `document_type=teaching_load` and `verified=false`. No migration, academic import, faculty assignment or availability creation.

New controller/parser and tests, view, routes and shared OCR JavaScript are local/unpublished. The shared script defaults to the unchanged student schema unless the faculty view sets `data-document-type=teaching_load`. The sample source, text and rendered PNG are fictional; primary references are recorded in TEACHING_LOAD_SAMPLE_SOURCES.md. Original HTML was rendered to 1600×1100 and visually inspected.

## Actual evidence and failures

- Backend/parser focused isolated tests passed **17 tests / 227 assertions**, including role/owner separation, bounds, raw preservation, no academic writes, malformed times and repeated EDP meetings. Shared TrOCR feature tests use a fake reader; they do not establish model accuracy.
- First actual Standard browser evaluation recognized all five identity fields but dropped two rows because the raw subject codes were `1T401` and `1T402`. Parser subsequently fixed generically to retain digit-leading alphanumeric codes and warn, without substituting characters. The actual raw output now produces all three rows in the parser regression. **Browser rerun after this fix has not executed.** Initial evidence: workspace `.tmp/faculty-ocr-20260921/results/faculty/`.
- Actual TrOCR request returned 200 after about24 seconds but badly misrecognized the faculty image: **zero parsed fields and zero parsed rows**. This is a failed accuracy evaluation, not successful faculty OCR. Raw evidence: `.tmp/faculty-ocr-20260921/results/trocr-initial/trocr-response.json`. No model/worker fix has been made. Diagnose generic low-resolution/crop/preprocessing behavior and compare against previously passing student images; do not inject expected text or special-case identities/codes.
- `tools/ocr-assets/check-teaching-load-flow.mjs` records raw results before manual correction and exercises both engines, file/sample input, review/save/reload/export, failure preservation and mobile layout. It currently fails at raw TrOCR row-count validation. `OCR_E2E_ENGINE=tesseract` runs the Standard portion only. Test instance requires explicit OCR_E2E_ISOLATED=true and loopback8368/8369.
- JavaScript syntax checks passed for shared script, new browser helper and modified capture/gallery tools. Full suite, student browser regression, faculty end-to-end saving, working-app smoke and new screenshot capture are **not finished**.
- Browser rerun was rejected because automatic approval review itself hit the account usage limit. The reviewer explicitly said this was a review failure, not an unsafe-action finding, and prohibited bypassing approval. Subagents also hit the usage limit. Resolve that limit before retrying escalated browser execution.

## Resume checklist

1. Run Standard faculty browser workflow after the parser correction; record exact five-field/24-cell comparison and distinguish manual code corrections.
2. Diagnose actual TrOCR recognition failure on the new sample with real inference. Preserve student/portal accuracy. If faculty accuracy remains unsuitable, report that limitation rather than claiming completion.
3. Run student shared-JavaScript regression and full isolated application suite after final runtime changes. Independent code review was interrupted before findings.
4. Finish fictional faculty captures and landing gallery checks. Public tour/docs edits are local drafts; do not publish a missing image or claim50 verified screens. Tools now have a --faculty-only option and explicit fixture guards.
5. Finalize accurate README/landing descriptions and internal readiness/handoff records, then publish only version-3.0 after verification. Preserve2.0refs and all private data.

The disposable fixture uses workspace `.tmp/trocr-20260920/fixture-env.ps1`, its existing fictional database/storage and port8369. Server started hidden as PHP PID18392 at September21 12:30:30local; verify process identity before cleanup. Working8002 and fixture8369 both returned200. Do not reset either database or restart retired8001.

## PDF question from the latest user message

Read-only XML extraction of `new ver partial 1/IORequiem CONSULTAAI (for Oral Defense).docx` confirms the literature-review section **OCR for Administrative Automation and Scheduling** mentions scanned files, PDFs and images. Figure22 describes student/faculty academic-document uploads; the reviewed passage does not explicitly specify accepted extensions. Other PDF mentions concern report exports, a separate feature. Do not describe this as a precise approved PDF-upload specification.

Current OCR UI/API accepts JPG, PNG and WebP, not native PDFs. Direct PDF intake remains unimplemented. A future intake step should handle PDF pages before passing a selected page to the image reader and review workflow. The user has raised PDF support as a concern; no PDF implementation or completed test is recorded here.

To avoid broken public previews while capture is blocked, the faculty tour config entry, landing shortcut and README image block are deferred. After capturing public/images/page-tour/faculty-teaching-load-ocr.jpg, add faculty key teaching-load-ocr with its private-draft description to config/page-tour.php, restore the landing shortcut data-tour-shortcut=faculty-teaching-load-ocr and README screenshot, then update the README count to50. Capture inventory/gallery checker already expect50.
