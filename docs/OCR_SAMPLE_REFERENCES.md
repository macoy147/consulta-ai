# Study-load OCR sample references

Checked 2026-09-14. This is a fictional development sample, pending authorized official study-load material from the project team.

## Sources and limits

- The repository's root `PROJECT_CONTEXT.md`, section **Verified UCLM study-load structure**, supplies the project's previously confirmed study-load header and class-row fields. Its guidance also requires human review of OCR results and a separate authoritative class-offering source for faculty assignment.
- [University of Cebu BSIT prospectus, effective school year 2023-2024](https://enrollment.uc.edu.ph/college/PROS/ITCS/%28BSIT%292023-2024_BSIT.pdf) is a public document on the university's enrollment domain. It provides reference examples of academic-document terminology: student identity, program, year, semester, course code, and units. It is a curriculum prospectus, not evidence of an official study-load layout. No student record or official form design was copied.
- [University of Cebu student portal](https://students.uc.edu.ph/) exposes a login page. It was checked as an official-domain reference, but provides no publicly visible study-load form and was not used to infer the form's exact layout.

## Sample contents

- `public/samples/study-load-sample.svg`: editable source, 1600 by 1800 pixels.
- `public/samples/study-load-sample.png`: crisp raster fixture for the browser OCR engine.
- `tests/Fixtures/study-load-sample.txt`: expected document text, independent of OCR recognition errors.

The document prominently says **FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD**. Alex Sample, student ID 20000001, all class identifiers, the schedule, rooms, and enrollment status are synthetic. The short subject codes IT311, IT312, and GE107 follow the application's development example rather than claim to reproduce the university's current curriculum. The template uses the requested initial fields; it is not a complete reproduction of every field listed in the project context. No instructor is invented or inferred.

Replace or extend the sample only after an authorized, appropriately redacted official study load is available. An official sample is needed to evaluate recognition of the real layout; accuracy on this clean synthetic fixture does not establish real-world OCR accuracy.
