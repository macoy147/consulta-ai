# Sample document and model-input policy

Updated: 2026-09-16.

The user confirmed that official school forms are not available yet and authorized internet references and clearly labeled placeholders for development. Continue building and testing with fictional materials; obtaining official forms is not a prerequisite for the sample workflow.

## What a placeholder means

- Use original fictional content and a visible `FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD` label. Keep `is_sample: true` and `official: false` in structured fixtures.
- Use invented names, sample identifiers, and `example.test` addresses. Do not use real student concerns, staff signatures, school seals, or a copied institutional layout that suggests approval.
- References inform document categories and generic fields. Another institution's form or process is not an approved UCLM form, policy, escalation protocol, or enrollment source.
- A sample input does not imply a simulated model. Preserve real OCR over image pixels. Do not return a prewritten answer and describe it as recognition, classification, or summarization.
- Expected fields and reviewer notes in fixtures are test expectations, not model predictions, clinical labels, or an accuracy benchmark.
- Reviewed sample drafts remain unverified. They must not silently create official enrollment, teaching assignments, permissions, or routing authority.
- On working pages retain only concise sample/unverified status, functional controls, and necessary messages. Put explanatory context on the landing page or in development documentation.

## Inputs by feature

| Feature | Input needed for development | Current sample / next action |
|---|---|---|
| Student study-load OCR | A readable image plus expected extracted fields | Keep the existing Alex Sample PNG/SVG and tests/Fixtures/study-load-sample.txt unchanged. It is the actual OCR regression fixture. |
| Faculty teaching-load OCR | A fictional schedule image with faculty identity, term, class identifiers, and meeting blocks | A text planning fixture is supplied below. Image intake, parsing, human review, and official import need their own implementation and tests; this text file does not add faculty OCR support. |
| Concern classification and sentiment | Fictional student-written concern text | Use consultation-intake.json. No official paper form is technically necessary for this input. Human review remains required. |
| Session summarization and follow-up suggestions | Fictional session notes or a clearly identified sample transcript | Use session-notes.txt. Test whether drafts preserve stated facts and leave absent facts unknown. This does not establish an LLM integration. |
| Speech transcription | Consented audio of a fictional script, with a human reference transcript | session-notes.txt can inform a later script. No audio is supplied and no Whisper/WhisperX support is claimed by these fixtures. |
| Referral intake and return status | A fictional minimal referral packet with purpose, receiving office, relevant context, and handoff state | Use referral-example.json. Institutional consent/visibility rules still need authoritative confirmation. |
| Reports and trends | An isolated dataset of fictional events and outcomes | Keep public screenshots and sample reports separate from live student records; do not present sample trends as research findings. |

The existing OCR reader uses locally bundled Tesseract.js and accepts images. Its upstream project does not directly support PDF input. The Microsoft TrOCR printed checkpoint targets single text-line images; using it for a full schedule requires additional page/line handling and structured parsing. Neither source requires an official school-branded form to exercise recognition. [Tesseract.js](https://github.com/naptha/tesseract.js), [Microsoft TrOCR printed model card](https://huggingface.co/microsoft/trocr-base-printed).

## Primary references reviewed

Accessed 2026-09-16. These sources support the bounded uses stated here; they do not validate UCLM's official formats.

| Reference | What it supports | What was not established |
|---|---|---|
| [University of Cebu BSIT prospectus](https://enrollment.uc.edu.ph/college/PROS/ITCS/%28BSIT%292023-2024_BSIT.pdf) | Academic terms, course codes, units, and lecture/laboratory terminology. | It is a curriculum prospectus, not a study-load or teaching-load template. Sample EDP codes, class times, and faculty assignments are invented. |
| [CBSUA Calabanga college forms](https://sites.google.com/cbsua.edu.ph/cas-data-management-system/college-forms) | Lists class schedules, faculty workload, teaching arrangements, and student consultation forms as separate document categories. | Embedded form layouts were not adopted or treated as UCLM requirements. |
| [UPOU academic advising page](https://sites.google.com/upou.edu.ph/aa-program-fed-upou/home-associate-in-arts-program/for-new-aa-students/academic-advising) | Uses pre-advising information about intended and previously completed courses to support enrollment advice. | UPOU load limits, deadlines, and transfer rules are not UCLM rules. |
| [Cebu Doctors' University Guidance Services Office](https://cdu.edu.ph/guidance-services-office/) | Distinguishes consent/intake for voluntary counseling, referral forms for referred students, and follow-up services. | No UCLM consent wording, emergency protocol, or specific confidential-note access rule was obtained. |
| [University of Batangas counseling and wellness services](https://ub.edu.ph/counseling-and-psychological-wellness-center-department/) | Describes referral intake, staff contact, scheduling, and feedback to the referring person. | The sample packet remains our original design, not a copy of that university's form. |

Other search results were not adopted as templates: the Batangas State University manual could not be fully retrieved; the City College of Cagayan de Oro manual exceeded the browser fetch size. Third-party student uploads were excluded as authority for institutional forms. No online form was submitted and no school was contacted.

## Added fictional fixtures

All new fixtures live in `tests/Fixtures/samples/` and are development inputs only. They are not automatically imported, displayed publicly, or treated as official records:

- `consultation-intake.json`: four fictional concern types with separate human-review expectations.
- `session-notes.txt`: original academic consultation notes with agreed actions and explicit unknowns.
- `referral-example.json`: a minimal fictional support referral and expected confidentiality boundaries.
- `teaching-load-sample.txt`: a proposed fictional teaching schedule for a later faculty-ingestion slice.

## Office workflow samples — September 20, 2026

`tests/Fixtures/samples/office-records.json` supplies original fictional Dean decision and Guidance intervention/aftercare inputs. Recorded dates and follow-up dates are assigned from the Philippine calendar in isolated tests. Private reasons/results are separate from optional student and referrer messages. These are manual records, not OCR inputs or model predictions; no official paper form is needed to test their workflow.

Primary references reviewed September 19: [UP Cebu appeal for readmission](https://our.upcebu.edu.ph/wp-content/uploads/2017/02/UPC-FORM-Appeal-for-Readmission-1.pdf) informs the generic reason/review/decision fields; the [CDU Guidance office](https://cdu.edu.ph/guidance-services-office/) distinguishes intake, referral and follow-up; [University of Batangas counseling services](https://ub.edu.ph/counseling-and-psychological-wellness-center-department/) describes feedback to the referring person. No institutional layout, signature, consent text, clinical protocol or UCLM policy is copied or implied.

## When official materials become available

Obtain authorized blank or redacted examples, document their source/version, and adapt the parser separately from the sample regression case. Evaluate varied layouts and image quality with held-out examples, record field/row accuracy and omissions, and retain human review. For enrollment/teaching-load import, verify against an authorized institutional source; a student's OCR correction is not institutional verification. Update the manuscript/model comparison in MANUSCRIPT_SCOPE_BASELINE.md if the agreed engine or scope changes.

## Validation of this documentation slice

The existing public OCR sample and application/model code were not changed. The JSON fixtures were syntax-checked, and sample/unofficial labels were checked across the fixture set. These checks validate the materials' structure, not model accuracy or new functionality.
