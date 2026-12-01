# Published urgency dataset audit checkpoint

Date: November 1, 2026 (Asia/Manila). Status: corrected audit complete; final Stanford mapping pending review; no training started.

## Result and correction

Stanford contains 29,604 valid urgency annotations, including 12,868 valid half-points. No Stanford label is invalid. All original numeric values and source cell strings are preserved without rounding or exclusion. The earlier integer-only interpretation is superseded; its source and generated evidence are archived under ignored `.tmp/priority-dataset-audit/previous-integer-only/`.

One candidate, 3.5 → Moderate and 5.5 → High, exactly reproduces the 2026 follow-up's totals. The inspected publication does not explicitly specify these boundary assignments. A matching distribution does not establish an author-supported implementation. **No final Stanford mapping has been selected.** All 29,604 Stanford final classes remain blank, with candidate assignments stored separately. The 3,370 boundary-affected records are exported for review.

## Source snapshot and scope

Repository: [pcla-code/forum-posts-urgency](https://github.com/pcla-code/forum-posts-urgency/tree/ebf3695f01d2dec197253eb89499f4835bb7d0fa), revision `ebf3695f01d2dec197253eb89499f4835bb7d0fa`.

| File | Bytes | SHA-256 |
| --- | ---: | --- |
| `All_Courses_REDACTED_CODED.csv` | 2,096,551 | `403301d079abcea1acc318b7a63f766658350dbc0e85eead79f7befc65aa48c3` |
| `Stanford.csv` | 10,844,051 | `31e8885939604a20cd0a903d1e5ebca811b850530b8e9ed5169e1936628142f2` |

Both source files retain their earlier download hashes. They, the upstream README/license and download provenance remain only under ignored `.tmp/priority-dataset/`. The upstream MIT declaration explicitly addresses Python code; this audit does not establish a blanket dataset-license claim. The upstream redaction correction also limits claims of exact reproduction of the original study snapshot.

Changes for this correction are confined to `tools/concern-ai/priority-experiment/`:

- `audit.py`: source-specific half-step validation, complete original-value counts, preserved exact labels, pending Stanford final mapping and separate candidate outputs.
- `stanford_mapping_review.py` (new): four explicit candidate rules, target comparison and affected-record references; no final mapping selection.
- `test_audit.py`: 22 synthetic-data tests, including six valid half-points, precision preservation, boundary candidates, target totals and round-trip exports.
- `README.md` and `AUDIT_REPORT.md`: corrected contract, methodology evidence and checkpoint.

The experiment's existing `.gitignore` is unchanged. No production worker, `model_spec.py`, model, Laravel source, configuration, priority logic, migration or application behavior was changed. Neither database was accessed. No upstream training code was executed.

## Methodology investigation

The [2023 primary paper](https://educationaldatamining.org/EDM2023/proceedings/2023.EDM-short-papers.29/index.html), Section 3.6, explicitly recognizes Stanford's half-point urgency annotations. They are part of the published scale.

[Singhal (2026), *Cross-Context Urgency Detection in MOOC Forums*](https://educationaldatamining.org/edm2026/proceedings/2026.EDM.short-papers.257/index.html), Section 3.3/Table 2 ([PDF page 3](https://educationaldatamining.org/edm2026/proceedings/2026.EDM.short-papers.257/2026.EDM.short-papers.257.pdf)), reports integer bands 1–3 / 4–5 / 6–7 and Stanford class totals 21,806 / 5,313 / 2,485. The inspected HTML and PDF do not explicitly specify half-point boundary operators or assignments for 3.5 and 5.5. No implementation is linked in those versions; targeted title/code searches did not locate a linked follow-up implementation.

Pinned upstream code was inspected as text, without executing it:

- [`main.py`, `prepare_data`](https://github.com/pcla-code/forum-posts-urgency/blob/ebf3695f01d2dec197253eb89499f4835bb7d0fa/main.py): parses floating labels and explicitly retains `.5` values. Its optional binary cutoff uses `> 4`; it does not implement the follow-up's three-class mapping.
- [`process-Stanford.py`](https://github.com/pcla-code/forum-posts-urgency/blob/ebf3695f01d2dec197253eb89499f4835bb7d0fa/process-Stanford.py): uses `int(round(float(...)))` to print seven-bin frequencies. This reporting helper does not document a three-level actionability rule. Its rounding was not adopted.

Downloaded research HTML/PDF and inert `.py.txt` inspection copies, URLs and hashes are under ignored `.tmp/priority-dataset-audit/research/`. This investigation establishes a methodological ambiguity in the inspected materials, rather than claiming that no clarification exists anywhere.

## Exact counts and parsing

| Measure | UPenn | Stanford |
| --- | ---: | ---: |
| Raw CSV data records, excluding header | 3,504 | 29,604 |
| Whitespace-only CSV records, separately accounted for | 1 | 0 |
| Actual post/data records | **3,503** | **29,604** |
| Missing or blank post text | 0 | 0 |
| Invalid urgency labels | **0** | **0** |
| Valid fractional labels | 0 | **12,868** |
| Structurally usable text/annotation records | 3,503 | 29,604 |
| Adopted final class assignments | 3,503 | **0, pending review** |
| Decode/quote/header/column-count errors | 0 | 0 |
| Source manifest mismatches | 0 | 0 |

Total actual posts: **33,107**. UPenn's trailing whitespace-only record, `[" "]`, is at physical line 9,166. It remains explicitly accounted for in JSON with raw contents and location. It is not a post with missing text. Quoted/delimited blank fields are handled separately and would remain data records. An early parsing diagnostic is retained within the archived audit evidence.

Both files use `post_text` and `Urgency_1_7`. UPenn's `id`/`post_time` and Stanford's `Urgency Practice`/`CourseType` are preserved as metadata. UTF-8, quoted commas and multiline fields parsed successfully; original cells and embedded line endings are unchanged.

## Every distinct original numeric urgency

| Urgency | UPenn count | Stanford count |
| --- | ---: | ---: |
| 1 | 1,276 | 3,501 |
| 1.5 | 0 | 3,946 |
| 2 | 1,220 | 6,427 |
| 2.5 | 0 | 4,624 |
| 3 | 334 | 3,308 |
| 3.5 | 0 | 1,380 |
| 4 | 373 | 812 |
| 4.5 | 0 | 862 |
| 5 | 250 | 2,259 |
| 5.5 | 0 | 1,990 |
| 6 | 48 | 415 |
| 6.5 | 0 | 66 |
| 7 | 2 | 14 |
| **Total** | **3,503** | **29,604** |

Exact decimal parsing preserves each value without rounding; both original-label columns retain the raw source cell string in every prepared row. Missing/invalid values would remain explicit rather than being silently dropped.

## UPenn adopted mapping

| Class | Original labels | Records | Percentage of 3,503 |
| --- | --- | ---: | ---: |
| Low | 1–3 | 2,830 | 80.787896% |
| Moderate | 4–5 | 623 | 17.784756% |
| High | 6–7 | 50 | 1.427348% |

## Stanford candidate boundary analysis

These are the four contiguous, order-preserving boundary choices retaining the stated integer groups, rather than an arbitrary reassignment search. Values 1.5/2.5, 4.5 and 6.5 agree across these candidates. Only 3.5 and 5.5 differ. All rows participate in every candidate; none is rounded or excluded.

| Candidate | Low range | Moderate range | High range | 3.5 → | 5.5 → | Low | Moderate | High | Matches target |
| --- | --- | --- | --- | --- | --- | ---: | ---: | ---: | --- |
| `upper_upper` | 1 ≤ u ≤ 3 | 3 < u ≤ 5 | 5 < u ≤ 7 | Moderate | High | **21,806** | **5,313** | **2,485** | Yes |
| `lower_upper` | 1 ≤ u ≤ 3.5 | 3.5 < u ≤ 5 | 5 < u ≤ 7 | Low | High | 23,186 | 3,933 | 2,485 | No |
| `upper_lower` | 1 ≤ u ≤ 3 | 3 < u ≤ 5.5 | 5.5 < u ≤ 7 | Moderate | Moderate | 21,806 | 7,303 | 495 | No |
| `lower_lower` | 1 ≤ u ≤ 3.5 | 3.5 < u ≤ 5.5 | 5.5 < u ≤ 7 | Low | Moderate | 23,186 | 5,923 | 495 | No |

Each candidate totals **29,604**. Percentages and exact deltas against the published target are in `stanford-mapping-review.json`. The exact match is a computed consistency result on the pinned data, not verification of the follow-up's implementation. All candidates remain unadopted. Stanford final `mapped_priority` is blank and `mapping_status` is `pending_review` for the full source; JSON final mapping is null. No final Stanford distribution is written to `class-distributions.csv`.

Affected records: **1,380 at 3.5 + 1,990 at 5.5 = 3,370**. [stanford-boundary-records.csv](../../../.tmp/priority-dataset-audit/stanford-boundary-records.csv) identifies every affected source record with original fields/text/value, source identity/revision, record number, logical CSV record, physical line range, text hash and all candidate assignments. JSON contains the same record references. No final choice has been made.

## Duplicate findings

| Measure | UPenn | Stanford |
| --- | ---: | ---: |
| Unique nonblank exact texts | 3,497 | 29,125 |
| Duplicate groups | 6 | 212 |
| Records in duplicate groups | 12 | 691 |
| Excess duplicate records | **6** | **479** |
| Groups with differing original numeric labels | 1 | 65 |
| Final mapped-label conflict groups | 0 | Pending / null |

Nine exact texts occur across both sources, covering 60 records. Six shared groups have different original labels. Cross-source final mapped-label conflicts remain null pending Stanford mapping. Equality uses actual decoded text without normalization. All duplicates and disagreements remain intact in ignored `duplicates.json`; no reconciliation or split was performed.

## Unmodified text lengths and samples

| Measure | UPenn | Stanford |
| --- | ---: | ---: |
| Characters: min / median / max | 3 / 287 / 11,471 | 1 / 236 / 2,525 |
| Mean characters | 572.3717 | 349.3387 |
| 95th-percentile characters | 2,498.7 | 1,059 |
| Whitespace words: min / median / max | 1 / 49 / 1,739 | 1 / 40 / 497 |
| Mean whitespace words | 96.1670 | 59.3819 |

Full percentiles and population standard deviations are in `audit.json`; whitespace words are not tokenizer tokens. `samples.json` contains 48 deterministic inspection examples: three per adopted UPenn class (9) and three per original Stanford urgency value (39). Stanford samples retain exact labels and separate candidates without final classes. Samples and full texts remain only in ignored outputs.

## Commands and verification

The initial audit resolved the repository revision through the public GitHub commit API and downloaded only into ignored storage. Relevant initial data commands, not repeated for this correction:

```powershell
curl.exe --fail --location --silent --show-error --retry 2 --max-time 90 https://raw.githubusercontent.com/pcla-code/forum-posts-urgency/ebf3695f01d2dec197253eb89499f4835bb7d0fa/All_Courses_REDACTED_CODED.csv --output .tmp/priority-dataset/All_Courses_REDACTED_CODED.csv
curl.exe --fail --location --silent --show-error --retry 2 --max-time 90 https://raw.githubusercontent.com/pcla-code/forum-posts-urgency/ebf3695f01d2dec197253eb89499f4835bb7d0fa/Stanford.csv --output .tmp/priority-dataset/Stanford.csv
```

This correction inspected primary HTML/PDF sources and pinned code as text. Research downloads used `curl.exe --fail --location --silent --show-error --retry 1 --max-time 60 URL --output IGNORED_PATH`; exact URLs and SHA-256 hashes are in `research/source-manifest.json`. No downloaded upstream Python was run.

Executed audit and verification commands:

```powershell
py -3.13 -B tools/concern-ai/priority-experiment/audit.py
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment -p test_audit.py -v
py -3.13 -B .tmp/priority-dataset-audit/verify_outputs.py
```

PowerShell redirected the current audit output to `console-summary-v2.txt` and tests to `test-output-final.txt`; exit codes were checked. Restricted network/proxy access required approved research downloads. A known Windows sandbox ACL issue with Python temporary directories required running the synthetic fixture tests outside the sandbox, still solely under `.tmp/`. Neither adjustment involved an application or database command.

**22 tests passed.** Independent reconciliation uses standard-library `csv`, exact `Fraction` arithmetic and hashes without importing the experiment. It verifies every original cell/label, source hashes, all value counts, four candidate assignments/counts, all 3,370 boundary references, blank final Stanford classes, duplicate excess, nine shared texts and 48 samples. Evidence is in `independent-verification.json` and the saved logs.

All 204 files in the pre-existing protected-file hash manifest retain their baseline hashes. The current experiment source hashes and preservation check are recorded in `preservation-and-source-manifest.json`. This check covers existing protected source/configuration files; no application/database runtime was started.

## Suitability and review gate

Both datasets are technically parseable with complete, valid annotations and recoverable source metadata. UPenn's integer mapping is prepared. Stanford remains a suitable source for a reviewed next-stage design, but its final three-class mapping is deliberately unresolved.

Before fine-tuning, review the half-point boundary evidence, duplicate/label-conflict handling and cross-source shared texts before selecting any split. UPenn has only 50 High examples, including two original label-7 examples. Class imbalance, source separation and the domain difference between MOOC actionability and CONSULTA.AI priorities require an explicit later evaluation design. Available metadata must be assessed before claiming student/course-independent evaluation.

**Stop here for review.** No training, model selection, model integration, database access or production change was performed. The next action is a reviewed Stanford boundary decision, not fine-tuning.

## Current machine-readable artifacts

All under ignored [`.tmp/priority-dataset-audit/`](../../../.tmp/priority-dataset-audit/): `audit.json` (schema 2), both source-specific prepared CSVs, `class-distributions.csv` (UPenn only), `stanford-value-distribution.csv`, `stanford-candidate-distributions.csv`, `stanford-mapping-review.json`, `stanford-boundary-records.csv`, `samples.json`, `duplicates.json`, verification logs and manifests. They remain separate from production data, storage and model files. No dataset file belongs in a commit.
