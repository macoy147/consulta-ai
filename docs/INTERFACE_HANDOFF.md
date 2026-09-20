# Professional interface and landing walkthrough

Updated: 2026-09-20
Status: implemented and verified.

## Latest office workflow verification — September 20

The active application is `version 3.0/Consulta.AI`, branch `version-3.0`, at **http://127.0.0.1:8002**, with its own database/storage and `consulta30_session`. Earlier port 8001 checkpoints below describe the preserved 2.0 milestone. See VERSION_HANDOFF.md for separation from the historical MySQL application on port 8000.

Dean navigation is **Academic cases → case → Office records → New Dean decision**. Guidance/SAO can accept its exact named referral, open the case and choose **Office records → New intervention**. The case page supports private office drafts/corrections, explicit publication, separate student/staff messages, Philippine follow-up dates, private completion results and cancellation history. Students and referring staff see only the published message intended for them. Concise controls and necessary validation/status messages remain on working pages; explanations and screenshot captions remain on the landing page.

The real five-role browser workflow passed draft privacy, Dean edit/publication/cancellation, Guidance intervention through accepted limited referral access, unfinished-work guards, separate audience messages, follow-up completion, outdated-tab rejection and read-only history after referral resolution. No browser errors, failed responses or external requests occurred. Published private notes, titles, reasons and follow-up results were absent from shared views.

All **49 fictional walkthrough captures** passed desktop/mobile width checks, with actual sample OCR still reading Alex Sample / 20000001 and the expected three subject rows. The four case previews were then recaptured with the office section in view, after restoring only the guarded fictional fixture. The final landing check passed all 49 images, role/page selection, previous/next, OCR shortcut, keyboard enlargement/Escape/focus return, mobile and no-script fallback. The public screenshots contain fictional sample content, not private test markers. Dean and Guidance office previews were visually inspected.

Full isolated suite: **324 tests / 2,855 assertions passed**. Working app 8002 also passed five-role sign-in/navigation, separate-session and actual sample OCR checks without case-record changes. Evidence under workspace-root `.tmp/office-workflow-browser-20260920/results/`: `phpunit-results.json`, `office-browser-results.json`, `capture-results.json`, `office-capture-results.json`, `actual-ocr-extraction.json`, `landing-results.json` and `working-smoke.json`. Browser write scenarios used disposable SQLite data and separate private storage.

The capture helper supports `--office-only` to refresh these four case previews and waits for responsive transitions before capturing. Public screenshots remain 1440 × 1000 viewport previews rather than complete scrolling page captures. See OFFICE_WORKFLOW_HANDOFF.md for access/lifecycle details and DEMONSTRATION_CHECKLIST.md for manual test steps. TrOCR and the other manuscript AI integrations remain pending; office records are written by staff. Human acceptance is not implied by automated evidence. Previous milestones below retain their original counts and evidence.

## Previous manual action-plan verification — September 19

Authorized staff use **Case → Action plans → New action plan → Publish to student**. Students use **Case history → Case → Action plans → Acknowledge plan**. The existing case page now supports private drafts, task text and Philippine calendar due dates, explicit publication, acknowledgment, staff-recorded completion/cancellation and retained history. Finished labels mean every task has a recorded terminal outcome; cancelled tasks remain visibly cancelled. Staff results and cancellation reasons remain private. Overview text and feature explanations stay on the landing page.

Matching draft-edit, task-outcome and plan-cancellation forms reopen after validation and preserve their own safe scalar input. Malformed array input redisplays without a server error, task keys are normalized, and failed plan input does not populate the separate consultation-note form. Old revisions require a refresh. Published instructions remain fixed; replacement requires cancelling the old plan and creating a new draft.

The final real browser workflow passed draft privacy, task add/remove, corrections, publication, generic notifications, stale/refreshed acknowledgment, Faculty/Dean actions, limited-referral exclusion, private staff results, retained published/cancelled history and metadata-only audit checks. Unfinished drafts/published plans blocked case closure; appointment cancellation retained the open case and outstanding tasks. Case closure succeeded after plans finished. All **49 fictional walkthrough captures**, actual sample OCR and landing gallery checks also passed.

Full isolated suite: **261 tests / 2,395 assertions passed**, including **38 action-plan tests / 349 assertions**. Evidence under workspace-root `.tmp/action-plans-browser-20260919/results/`: `action-plan-results.json`, `capture-results.json`, `actual-ocr-extraction.json`, `landing-results.json` and `phpunit-results.json`, with desktop/mobile draft, published-student, finished-staff and closed-history captures. The final workflow result contains no browser errors, failed responses or external requests.

After verification, the guarded working upgrade added `case_action_plans` and `case_action_plan_items` following backup `storage/app/private/development-backups/before-migration-20260919-044355-e4e9e8.sqlite`. All 18 core record counts and appointment instants stayed unchanged; preserved version 2.0/MySQL was untouched. See ACTION_PLAN_HANDOFF.md for the exact access, storage and lifecycle scope.

This is manual action planning. AI plan suggestions, automated task reminders and repeated/scheduled follow-up meetings remain pending; OCR is still Tesseract.js, and TrOCR is unimplemented. The 90% target is not a verified completion percentage. Previous milestones below retain their original evidence and counts.

## Previous reports and Excel verification — September 19

Faculty, Dean, Guidance/SAO and Administrator now use **Reports → From / To → Apply dates → Download Excel**. Date controls, reset, aggregate metrics, daily activity and download actions follow the concise-interface rule. System explanations and report walkthrough captions remain on the landing page. Cases are counted by opening date, with their current status and priority; referrals are counted by sent date. Date boundaries and generated times use Philippine time (UTC+8).

Staff case analytics include only cases permitted for full-case access, excluding cases available solely through limited referral context. Administrator reports show aggregate data only. Every Excel workbook contains aggregate Summary and Daily activity sheets, with no private case rows. Current access is checked again for export, and successful exports create generic audit entries.

All **49 fictional walkthrough captures**, actual sample OCR and landing gallery checks passed. The four report screenshots were then recaptured after spacing adjustments. Real browser checks passed for all four report roles, applied date filters, daily totals, empty periods, reset, actual downloads and export audit entries. Five downloaded XLSX files independently passed openpyxl validation, including expected counts and absence of formulas or private identifiers. Full isolated suite: **223 tests / 2,046 assertions passed**.

Evidence under workspace-root `.tmp/reports-browser-20260918/results/`: `capture-results.json`, `report-capture-results.json`, `landing-results.json`, `report-results.json`, `workbook-validation.json` and `phpunit-results.json`, with related screenshots and downloads. Browser writes used disposable SQLite data and separate storage; reports required no database migration. Version 2.0 and its MySQL records remain preserved.

This earlier checkpoint covers reports/export work; the later manual action-plan milestone is recorded above. OCR remains Tesseract.js with the fictional sample, and TrOCR remains pending. Previous milestones below retain their original evidence and test counts.

## Latest Philippine-time and audit verification — September 18

All 49 fictional screenshots were refreshed after local-time labels and the working Administrator Audit logs page were added. Desktop/mobile width checks, actual sample OCR and every landing gallery check passed. The landing FAQ explains Philippine time; working pages retain concise labels, controls and genuine records/status messages.

A real browser transaction proposed and confirmed the same 1:00 PM Philippine-time slot across faculty and student screens. Administrator action/account/local-date filters selected its generic audit entry, without the private appointment note. Read-only audit controls and mobile widths passed. The five-role notification/referral/read/cancellation flow also passed again. No browser errors, failed responses or external requests occurred in the final successful runs.

Evidence: workspace-root `.tmp/time-audit-browser-20260918/results/`, including `capture-results.json`, `landing-results.json`, `notification-results.json`, `time-audit-results.json`, actual OCR extraction and desktop/mobile captures. Full isolated suite: **192 tests / 1,588 assertions passed**. See TIME_HANDOFF.md and AUDIT_HANDOFF.md. An expired disposable reminder was refreshed before rerunning the browser checks; production records were not reset. Mobile screenshots were recaptured after responsive transitions for visual review.

The subsequent appointment revision update adds hidden form values and a concise outdated-page validation message. Real multiple-tab confirmation/cancellation rejection and successful refreshed confirmation passed; `proposal-version-results.json` and `stale-appointment-mobile.png` hold the evidence. Final full suite: **204 tests / 1,719 assertions passed** (`phpunit-results.json`). Existing walkthrough screenshots remain accurate because visible normal-page content is unchanged. Audit desktop/mobile, appointment mobile and outdated-page message captures were visually inspected. Browser write flows mutate this disposable fixture; use a fresh separate fixture before repeating the whole sequence.

## Latest notification verification — September 17

The five role notification pages now show real personal inboxes, All/Unread filters, unread sidebar counts, Open/Mark all actions and exact Delivered/Read times. Dean, Guidance/SAO and Administrator notification captions no longer claim Coming soon. Overview/explanation text remains on the landing page. This changes presentation and permitted delivery, not private-case access.

All 49 fictional screenshots were refreshed; desktop/mobile, actual OCR and all landing gallery checks passed. Real browser transactions across all five roles confirmed persisted first-read timestamps, mark-all, unread filters, named referrals and due reminders. Student cancellation removed its old reminder and delivered a generic unread provider alert. No browser errors, failed responses or external requests occurred; student and Guidance mobile captures were visually inspected.

Evidence: workspace-root `.tmp/notifications-browser-20260917/{results,landing-results,flow-results}`. Full isolated suite: **154 tests / 1,370 assertions passed**. See NOTIFICATION_HANDOFF.md for scheduler, privacy and UTC/external-delivery limitations.

## Latest lifecycle verification — September 16

All **49 fictional walkthrough screenshots** were refreshed after lifecycle integration. Desktop/mobile width checks, actual sample OCR and all landing gallery/navigation/keyboard/no-script checks passed again. Separate real-browser transactions verified completed/no-show attendance, case closure/reopening, preserved attendance/cancellation history and student confirmation/cancellation. Staff-only reasons were absent from the student's case. No browser errors, failed responses or external requests occurred.

Evidence under workspace-root `.tmp/lifecycle-browser-20260916/`: `results/capture-results.json`, `flow-results/lifecycle-results.json`, `landing-results/landing-results.json` and screenshots. Desktop reopened-case and student mobile activity layouts were visually inspected. Mobile captures disable animation to avoid photographing the sidebar midway through its responsive transition.

Working pages retain concise headings, controls and record activity; explanations remain in landing captions. See LIFECYCLE_HANDOFF.md for behavior, 119-test verification and limits. The prior milestone below remains historical evidence.

## September 16 development milestone

This is the active `90 Percent Development/Consulta.AI` copy. Version 2.0 remains preserved. The development app uses its own SQLite data/storage/session cookie at **http://127.0.0.1:8001**; guarded startup passed and the app was started for review. Use `start-consulta-development.bat` if it is stopped.

- Academic routing now provides Classes & instructors, Subjects, Academic terms and Enrollments. All pages follow the permanent concise-interface rule. Explanations and screenshots remain on the landing page.
- Case/referral pages now reflect the tested access policy. The Guidance example shows limited referral context; administrator reports show aggregate counts. Landing captions and the planned-module FAQ were updated accordingly.
- Refreshed **49 fictional-data screenshots**: Student 11, Faculty 11, Dean 7, Guidance/SAO 7, Administrator 11, account access 2. This adds the terms, subjects and enrollment tabs. Every page returned HTTP 200 at its expected URL, fit 1440px desktop and 390px mobile widths, and had no browser errors or external runtime requests.
- All 49 landing images decoded at 1440×1000. Role/page selection, previous/next, OCR shortcut, keyboard enlargement/Escape/focus return, mobile and no-JavaScript fallback passed. Enrollment and limited-referral captures were visually inspected.
- The browser performed actual OCR on the original sample, yielding Alex Sample / 20000001 and all three expected subject rows. This remains a synthetic fixture, not official-form accuracy evidence.
- A separate browser transaction registered a fictional student, verified no initial study load, saved administrator-verified enrollment with a source reference, required renewed verification on subsequent edits, showed the exact enrolled class to the student, and routed a new request to its assigned instructor. Mobile enrollment editing passed. No browser errors, failed responses or external requests occurred.
- Combined automated suite: **92 tests / 896 assertions passed** with SQLite in memory and separate storage. Browser writes used another disposable database; no version 2.0/MySQL records changed.

Evidence under workspace-root `.tmp/deadline-browser-20260916/`: `results/capture-results.json`, `results/actual-ocr-extraction.json`, `landing-results/landing-results.json`, `academic-results/academic-flow-results.json`, and related screenshots. Public screenshots were captured before the enrollment write scenario. The test-only server on 8368 can be stopped after validation; 8001 is the development application.

Capture troubleshooting: the first run stopped on a test-script comparison that omitted the new tab query strings. Comparing path plus query fixed the harness, and the full 49-page rerun passed. Browser launch requires the approved process permission in this environment. These were tooling issues, not unresolved application failures.

## Preserved September 15 baseline

The remaining counts and paths below describe the inherited version 2.0 milestone, not the current 49-screen inventory.

## User decision

The landing page is the home for the system overview, feature explanations, and visual walkthrough. Every other page should look like a professional user-facing website, with concise headings, controls, labels, and necessary status or validation messages. This is a presentation rule; authentication and role permissions remain in place. The permanent rule is also recorded in workspace-root `AGENTS.md` and `PROJECT_CONTEXT.md`.

## Completed changes

- Removed explanatory introductions, repeated workflow/prototype banners, implementation notes, future-AI cards, and displayed demo credentials from working pages. Updated active proposal views and legacy role views while retaining actual concern, routing, assessment, and case-note content.
- Kept required consent, input constraints, error messages, progress, fictional-sample labels, and unverified-draft status. Unavailable modules use a compact Coming soon state.
- Added a System guide link in the signed-in sidebar, leading to the landing page’s `#walkthrough` section. Replaced dashboard placeholder material with working role shortcuts and removed a hardcoded zero follow-up metric.
- Expanded the landing page with the system overview, six feature explanations, workflow, screenshot explorer, OCR testing instructions, and FAQ covering current versus planned behavior.
- The explorer covers all 46 non-landing screen/role combinations: Student 11, Faculty 11, Dean 7, Guidance / SAO 7, Administrator 8, and account access 2. Shared profile screens are shown for each role. Redirects, health checks, and file-serving endpoints are not pages in the tour.
- Each screenshot is a 1440 × 1000 JPEG viewport capture of the real application, using fictional identities and harmless sample records. The complete set is about 3.26 MB. Images load lazily, and a selected screenshot can be enlarged. Role/page buttons, previous/next controls, keyboard activation, Escape, and focus restoration are supported. Without JavaScript, all screenshots and captions remain available.
- No working database schema or record changes were needed. Screenshot and OCR browser tests used separate SQLite data and storage.

## Files and navigation

- Landing: `resources/views/auth/landing.blade.php` and `resources/views/layouts/public.blade.php`.
- Tour captions/inventory: `config/page-tour.php`; markup: `resources/views/partials/page-tour.blade.php`.
- Tour styling/behavior: `public/css/landing-tour.css`, `public/js/landing-tour.js`.
- Screenshot assets: `public/images/page-tour/{role}-{screen}.jpg`.
- Capture tool: `tools/ocr-assets/capture-page-tour.mjs`; landing browser check: `tools/ocr-assets/check-page-tour.mjs`.
- OCR testing guide: `docs/OCR_TEST_CHECKLIST.md`; implementation history: `docs/OCR_HANDOFF.md`.
- Landing navigation: open `/`, then Page walkthrough. Signed-in navigation: System guide. OCR navigation: Student → Study-load OCR → Try the sample. The sample reads automatically; uploaded files require Read image.

## Verification

- All 46 captured screens returned HTTP 200 without redirects or browser errors. All fit both 1440 px desktop and 390 px mobile viewports. No external requests were needed. Capture rejects the original seeded names before writing public images.
- All 46 gallery images loaded with the expected dimensions. Role/page selection, previous/next, the direct OCR shortcut, keyboard enlargement, Escape/close, returned focus, mobile navigation, and the no-JavaScript fallback passed. No broken responses, browser errors, or external requests were observed. Desktop, mobile, and enlarged preview images were visually inspected.
- Full Laravel suite: 32 tests / 336 assertions passed with SQLite in memory after the copy changes. The obsolete descriptive-copy assertion was replaced with actual consultation form-control assertions.
- Expanded OCR browser check: all 8 identity fields and 21 subject cells matched the sample. Correction/save/reopen/export, renewed review, unsaved replacement protection, cancellation, normal upload/full-size preview, unsupported PDF, oversized image, blank image, and saved-draft recovery passed. This is a clean synthetic sample result, not an official-form accuracy benchmark.
- JavaScript/PHP syntax, Blade compilation, and whitespace checks passed.

Evidence is under workspace-root `.tmp/page-tour-20260914/`: `results/capture-results.json`, `landing-check-20260915/landing-results.json`, and `ocr-check-20260915/workflow-results.json`, with related screenshots/extraction files.

## Maintaining the walkthrough

Use an isolated, explicitly seeded SQLite instance and separate `LARAVEL_STORAGE_PATH` whenever refreshing public screenshots. Replace all visible identities and case content with fictional data before capture. The existing fixture setup and sanitized seed are retained under workspace-root `.tmp/page-tour-20260914/`; inspect their guards before rerunning. Public images were captured before OCR tests edited the draft.

The capture tool requires `PAGE_TOUR_BASE_URL=http://127.0.0.1:8368`, `PAGE_TOUR_ISOLATED=true`, and a writable `PAGE_TOUR_OUTPUT`. The landing check needs that base URL and an output directory. Both use the installed headless Edge browser and the local Playwright dependency. Do not point browser write tests at the working database or private storage. When a page changes, update its caption and screenshot together.

The current screenshots are viewport previews, not complete scrolling captures of long forms. Enlarging shows the same captured viewport. Coming-soon pages are labeled honestly in both the application and captions.
