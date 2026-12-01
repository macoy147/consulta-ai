# FT-3 candidate review package

November 11, 2026 (Asia/Manila). FT-3 currently contains dataset preparation, automated exclusion screening and a pending human-review workbook only. No training, candidate selection or application integration has started.

The isolated package proposes 270 fictional concerns, 90 each Low/Moderate/High. Each class contains 30 English, 30 Cebuano-English and 30 Taglish cases. There are 270 unique IDs and declared source groups. The source-group distinction and independent semantic origin remain subject to human review. The package is not accepted training data and is not expert validated.

## Artifacts

All data, authoring catalogs, workbook support files and packages stay under ignored `.tmp/priority-model-v2/ft-3/`:

- `authoring/low.tsv`, `moderate.tsv`, `high.tsv`: original AI-authored scenario catalog, one concern per declared mechanism/group.
- `screening/catalog.sealed.jsonl` and `catalog-seal.json`: pre-screening catalog and hashes.
- `screening/screening.json`: complete algorithm/threshold evidence, comparison roles and pending human-review qualification.
- `review-package/CONSULTA_AI_FT3_CANDIDATES_REVIEW.jsonl`: 270 screened proposals with separate null/pending human labels/attestations.
- `review-package/outputs/ft3-review-20261111/CONSULTA_AI_FT3_CANDIDATES_270_REVIEW.xlsx`: review workbook.
- `review-package/REVIEW_GUIDE.md`: rubric, review controls and origin/exclusion cautions.
- `review-package/package-verification.json`: independent inspection of the actual exported XLSX and machine-readable proposals.
- `review-package/FT3_REVIEW_PACKAGE_MANIFEST.json`: final package hashes and stop boundary.
- `CONSULTA_AI_FT3_CANDIDATE_REVIEW_PACKAGE.zip`: compact review bundle, without old datasets or model weights.

## Counts and screening

| Proposed class | English | Cebuano-English | Taglish | Total |
| --- | ---: | ---: | ---: | ---: |
| Low | 30 | 30 | 30 | 90 |
| Moderate | 30 | 30 | 30 | 90 |
| High | 30 | 30 | 30 | 90 |

Escalation metadata: No 252 / Possible Urgent 18. The classifier vocabulary remains Low/Moderate/High only.

The unchanged FT-1 normalization, character-5gram Jaccard and transitive related-group algorithms were reused. Thresholds remain >=0.85 for related groups and the existing stricter >=0.50 DEV60 rule. Comparison included Stanford validation 2,933; Stanford test 2,932; UPenn 3,496; DEV60 60; canonical public training 22,881; accepted REV90 90; FT-2 public subset 79; and 300 earlier untrained candidate records as an additional novelty screen. These are 32,771 comparison records, not a claim of 32,771 unique texts.

Findings involving FT-3 candidates: zero exact duplicates, zero normalized duplicates, zero near-related groups at 0.85, zero DEV60 pairs at 0.50, zero synthetic-internal pairs at 0.50, and zero automatic exclusions. No candidate concern, proposed label, rationale or group was rewritten to evade screening. A provenance-only clarification explicitly states the non-blinded authoring context and unverified semantic origin; the initial catalog and metadata history are retained.

No future final cohort is registered in the available workflow. Bounded filename searches in priority-model experimental storage and Downloads found no matching final90/final-cohort dataset. This is not a claim about unavailable files elsewhere. No final-test inference occurred.

## Human-review gate

The generator had prior DEV60/project context, and generation is not represented as blinded. The catalog was fixed before programmatic comparisons and no programmatic copying/transformation of protected records created these concerns. Lexical and AI scenario screening cannot establish generation lineage or validate code-switched language. Broad rubric themes overlap prior educational concerns; reviewers must assess actual scenario identity and exclude suspicious derivatives or disguised repetitions.

All 270 human decisions/final priorities and all origin/language checks are pending; verifier aliases are blank. The actual registration function in frozen FT-1 `data.py:268–284` requires truthful human verification/exclusion attestations and one independently verified concern per source group. It was deliberately not run with fabricated flags. Automated lexical screening is complete; the full registration gate remains pending. This implements the requested Phase 3 stop condition.

The workbook has live count formulas, categorical review controls, amber human-input cells, filterable case tables and frozen ID/header panes. The decision summary was changed in memory as an implementation check and restored to 270 pending before export. All 6,210 exported case/source cells, 24 summary values, validation ranges and pending states reconciled with the machine-readable proposals. No native formula-error cells were found. All three sheets and review controls were rendered and visually checked.

## Reproducibility and preservation

From the repository root:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/prepare_review.py
& 'C:/Users/Carl/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node.exe' .tmp/priority-model-v2/ft-3/workbook-build/build_review.mjs
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/verify_package.py
```

The authoring catalog was sealed once; completed stages refuse overwrite. The artifact-tool workbook builder was corrected for a pre-execution syntax error and refined for title/input visibility, then verified. The final manifest records actual final hashes. Source metadata was clarified without changing concern text, proposed labels, groups, rationales or screening outcomes; both prior metadata and the clarification record remain preserved.

All 431 pre-existing FT-1/FT-2 experiment/source files and 447 historical/application protected files matched their recorded hashes. V1, FT-1 A/B/C, FT-2 D/E, REV90, DEV60, source datasets, previous reports and the existing application are unchanged. No model was instantiated for inference/training, no database or application service was accessed, and no training-ready or selected FT-3 model exists.

The proposed future continuation remains FT-2 D epoch 3 at adapter SHA-256 `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`. Any G/H protocol is to be predeclared after explicit human sign-off, before new DEV60 scoring. No architecture, model weights, classifier head, learning settings or production behavior has been changed in this preparation stage.
