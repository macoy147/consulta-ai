# FT-1 Model C accepted-package intake

November 10, 2026 (Asia/Manila). **Screening completed; registration and training are blocked.** A and B remain completed at four epochs each. DEV60 remains frozen and unscored. No model was loaded for inference or training during this intake.

## Supplied package and integrity

The machine-readable source was `C:/Users/Carl/Downloads/CONSULTA_AI_Model_C_Training_300_ACCEPTED.jsonl`, accompanied by the same-named workbook and `_MANIFEST.json`. All three originals were preserved byte-for-byte under ignored `.tmp/priority-model-v2/ft-1/model-c-intake/accepted-9ec0093ed2041716/`. The workbook was read with ZIP/XML only, without editing or recalculation. All **5,100 fields** in `MODEL C TRAINING DATA!A2:Q301` match the 300 JSONL records.

| Source file | SHA-256 |
| --- | --- |
| Accepted JSONL | `9ec0093ed204171686ff1d47fa3aa1c52e56bf683eb65a14bd674a42d83e630d` |
| Accepted workbook | `b6129091b356b136b11452e044bf5043d73f1dfd69bdf0427106010fce73bcf4` |
| Accompanying manifest | `adc20f76b3f970d55f33fa4e48d59cd55bad91a6c8219b6c583223c984032dc2` |
| Protected active DEV60 JSONL | `8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d` |

The first two hashes match the supplied manifest. These are **source-intake hashes, not a completed C registration**. No `input/synthetic-manifest.json` or `input/synthetic.accepted.jsonl` was created.

| Cohort status | Total | Low | Moderate | High | English | Cebuano-English | Taglish | Escalation No | Possible Urgent |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Supplied accepted package | 300 | 100 | 100 | 100 | 100 | 100 | 100 | 292 | 8 |
| Withheld for semantic origin review | 32 | 4 | 4 | 24 | 10 | 12 | 10 | 28 | 4 |
| Other candidates pending clearance | 268 | 96 | 96 | 76 | 90 | 88 | 90 | 264 | 4 |

**Final frozen C augmentation quantity: not established. Registered/trained C records: zero.** The 268 pending records are not an approved substitute training cohort. Source labels, texts, rationales and escalation fields were not changed. Possible Urgent remains separate from the three-class vocabulary, `0 Low / 1 Moderate / 2 High`.

The accepted package records research-team sign-off on **75 scenario families covering 300 variants**. This is family-level research-team acceptance, **not independent case-by-case expert validation**. No such stronger claim was added.

## Existing lexical screening

The audit reused unchanged `data.related_groups`, normalization and character-5gram Jaccard calculations. It compared the candidates with 22,881 canonical public training records and 9,421 protected records: original Stanford validation 2,933, original Stanford test 2,932, protected UPenn 3,496, and DEV60 60. Public test/UPenn text was used for exclusion only. Their labels were not used for inference, weighting or selection. All 60 frozen development texts match the pre-training protected pilot exactly.

| Check | Finding |
| --- | --- |
| Exact-text duplicate groups involving C, including C/C | 0 |
| NFKC/casefold/whitespace duplicate groups involving C | 0 |
| Related groups involving C at existing Jaccard >= 0.85 | 0 |
| DEV60/C pairs at existing stricter Jaccard >= 0.50 | 0 |
| Synthetic/C pairs at Jaccard >= 0.50, diagnostic only | 538 |
| Largest synthetic/C Jaccard | 0.7202797202797203: C232 / C268 |
| Largest DEV60/C Jaccard | 0.16194331983805668: C201 / P009 |
| Automatic lexical exclusions | 0 |

The 0.50 synthetic/synthetic diagnostic is **not a newly adopted rejection threshold**. The supplied set also declares 75 semantic scenario families with four variants each. Lexical non-matches do not establish independence of translations, paraphrases or generation lineage. Exhaustive independent reconciliation covered 44,850 synthetic/synthetic pairs and 18,000 synthetic/DEV60 pairs.

## Semantic review and withheld IDs

An AI-assisted review compared all 300 texts in their 75 declared families with DEV60 academic events, consequences, timing, support history and requested actions. It used no classifier predictions. The following **possible scenario-reuse findings require origin review**; they are not proof that the generator copied a protected case. Changed course names, language or timing do not by themselves establish independent origin.

| Withheld source IDs | Source family | DEV60 references | Reason |
| --- | --- | --- | --- |
| C037, C038, C039, C040 | Elective Information | P003 | Future subjects fitting a study plan: same specific planning request. |
| C137, C138, C139, C140 | Device Failure One Task | P045 | Device failure causes one missed required activity, followed by catch-up support. |
| C201, C202, C203, C204 | Multiple Major Failures | P009, P029, P049 | Several failed major assessments with explicit subject-failure risk. |
| C217, C218, C219, C220 | Repeated Help Still Failing | P019, P039, P059 | Prior support did not resolve continuing failure in academic work. |
| C233, C234, C235, C236 | Exam Access Next Day | P014, P034, P054 | Examination access is blocked; timing differs. |
| C269, C270, C271, C272 | Grade Correction Graduation | P015, P055 | An unresolved grade-record issue threatens graduation processing. |
| C281, C282, C283, C284 | Medical Multiple Assessments | P018, P038, P058 | Illness causes several missed assessments with a nearby recovery window. |
| C285, C286, C287, C288 | Major Project Repeated Rejection | P011, P031, P051 | Repeated culminating-project rejection/failure near a milestone or defense. |

Each affected family was withheld in full; no variant was rewritten or selected as a representative. Original accepted labels remain intact. The other 67 families/268 records have no specific DEV60 reuse flag identified in this review, but **are not certified independent**. Generic shared educational subject matter alone was not treated as proven derivation. Semantic independence against every protected public text has not been established.

Every source row explicitly says: `Generator had project context including DEV60; requires Codex lexical/semantic derivative screening before acceptance`. The supplied family sign-off does not resolve generation lineage or supply the existing independent human evaluation-derivative/translation exclusion attestation. Lexical and AI-assisted semantic review cannot create that human attestation.

## Why registration/training did not proceed

The existing code is pinned by `training-manifest.json`; it was not changed or bypassed.

1. The raw source uses `synthetic_id`, title-case `priority`, and `language`, rather than the input gate's exact field names. Direct validation reports `Input needs unique nonblank example_id values.` Lossless aliases can address naming, but cannot establish missing review facts. The audit used aliases only for screening, never registration.
2. [data.py](data.py:261) requires generation provenance and verification metadata, including generator identity and human verifier alias. [data.py](data.py:268) requires explicit `human_verified`, `not_derived_from_evaluation` and `evaluation_exclusion_reviewed` attestations. The supplied records do not contain these fields. Family-level acceptance is preserved as acceptance, without inventing independent per-case validation or evaluation-independence claims.
3. [data.py](data.py:283) rejects repeated `source_group_id` values: `Use one independently verified synthetic concern per source group.` Truthfully retaining the supplied 75 family groups for 300 variants conflicts with this frozen gate. The audit did not invent 300 unrelated group IDs or arbitrarily choose one variant per family. The current gate refuses the whole file rather than choosing representatives.
4. The 32 possible DEV60 scenario-reuse cases above require origin review or exclusion in an explicitly reviewed candidate package. The remaining candidates still require truthful provenance/derivative clearance. No quantity was frozen before resolving these conditions.

**Next input needed:** a provenance-complete, reviewed candidate package that resolves the protected-derivative findings and satisfies the existing group gate, or an explicit separate protocol review of accepting multiple family variants under a family-aware gate. Such a protocol change has not been implemented. No independent case-by-case expert validation is demanded or claimed by this report; the issue is truthful group representation and protected-evaluation independence.

Only after these conditions are resolved can C quantity be registered, frozen before any DEV60 scores, and trained once with the unchanged authorized settings. No C epoch training/Stanford-validation metrics, checkpoint hashes or model-selection results exist. **A and B are ready; the full A/B/C comparison is not ready because C has not trained.** DEV60 scoring remains explicitly prohibited.

## Files and execution evidence

New FT-1 source/documentation:

- `tools/concern-ai/priority-model-v2/ft-1/screen_model_c_package.py`
- `tools/concern-ai/priority-model-v2/ft-1/MODEL_C_INTAKE_REPORT.md`

New ignored evidence under `.tmp/priority-model-v2/ft-1/model-c-intake/accepted-9ec0093ed2041716/`:

- Three byte-identical supplied-package copies and `workbook-read-only-extraction.json`.
- `preexisting-file-hashes.json`, `preservation-verification.json`, `checkpoint-preservation.json`.
- `screening.json`, `lexically-excluded.jsonl` (empty), `pending-clearance.jsonl` (original 300).
- `semantic-review.json`, `semantic-withheld.jsonl` (32), `remaining-pending-semantic-clearance.jsonl` (268).
- `supplementary-verification.json` and final `intake-status.json`.

Executed from the repository root:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-1/screen_model_c_package.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-1/screen_model_c_package.py --finish-review
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-1/screen_model_c_package.py --verify-checkpoints
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B .tmp/priority-model-v2/ft-1/model-c-intake/accepted-9ec0093ed2041716/finalize_intake_status.py
```

All four successful commands exited 0. The first command initially stopped while the training-process guard refused read-only application-source hashing during preservation verification. No source package was archived, registered or trained by that failed attempt. The new audit helper was corrected to follow the existing independent `verify_ft1.py` preservation approach: read-only file hashes, no application import/startup/database connection. The successful rerun performed the intake once. No training code or guards were modified. `git status` was unavailable because this workspace does not expose Git repository metadata; preservation was checked against recorded SHA-256 evidence instead.

Verification matched **all 64 A/B checkpoint-file hashes across eight epochs**, all pinned v1/reference/source artifacts checked by the existing frozen plan, **158 pre-existing FT-1 files**, and **447 historical/application protected files**. The original workbook/JSONL/manifest remain unchanged. No dependencies were installed, no network or database connections were made, and no disposable test fixtures were needed. No Laravel, configuration, Cardiff, production worker, existing local-validation or historical report was edited. Stanford-test, UPenn and future-final inference were not run.
