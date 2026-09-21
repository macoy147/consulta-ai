# Fictional teaching-load sample

Reference review: September 21, 2026.

The teaching-load sample is an original development document with invented faculty details, identifiers, subjects and schedules. Its visible label reads `FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD`. It contains no school branding, seal, signature or real personal information.

## Public institutional references

These primary sources informed generic field selection. Neither establishes the University of Cebu's official teaching-load format, approval process, workload rules or identifier conventions.

| Reference | Fields supported by the source | Use in the sample |
| --- | --- | --- |
| [UP Diliman National Institute of Physics: U.P. Form 67, Faculty Service Record](https://nip.upd.edu.ph/app/uploads/2019/10/fsr_template.pdf) | Faculty name, department, semester/academic year, subject, section code, room, days, time and course credit. | Informed the identity, term and class schedule fields. The original institutional layout, credit calculations, consultation-hour requirements and certification wording were not copied. |
| [Philippine Normal University: Report on Loads for Full-Time Faculty](https://pwebss.pnu.edu.ph/pnu/facultyload/facultyloadfulltime.pdf.php?FCODE=) | Course, department, days, time, room and year/section; separate regular and additional load sections. | Supports including class identifiers and meeting details together. The public endpoint was read with an empty faculty-code parameter; it returned blank/N/A entries. No personal faculty record was requested or used. Workload formulas and approval requirements were not adopted. |

Faculty ID and EDP code are project-specific test fields. `LEC`/`LAB`, day abbreviations and the 24-hour time notation are deliberate fixture choices. All values are invented; the sample does not validate official assignments, room availability, contact-hour rules or teaching-load totals.

## Source files and expected content

- `tests/Fixtures/samples/teaching-load-sample.html`: original 1,600-pixel-wide document, using high-contrast Arial text and a simple eight-column table for image rendering.
- `tests/Fixtures/teaching-load-sample.txt`: plain-text expectations for parser tests. Pipes delimit cells in this reference text; the rendered document has separate table cells without printed pipe characters.
- `tests/Fixtures/samples/teaching-load-sample.txt`: the earlier planning-only fixture. It remains unchanged and is distinct from the new executable regression input.

The new sample contains five faculty/term fields and three class rows, with eight cells per row. The invented faculty identity is Jordan Example / SAMPLE-FAC-01. The term is First Semester, school year 2026-2027, in Sample Computing Department. The class identifiers are EDP-401-A, EDP-402-B and EDP-403-C.

Image recognition must operate on the rendered pixels. This reference text supplies test expectations, not a prewritten recognition result. A passing sample test demonstrates only this input's behavior; it does not establish accuracy on official or varied teaching-load documents. Reviewed OCR drafts remain unverified and must not silently create faculty assignments, enrollment records or scheduling authority.
