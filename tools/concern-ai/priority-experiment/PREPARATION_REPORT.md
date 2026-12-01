# Educational urgency data preparation checkpoint

Date: November 1, 2026 (Asia/Manila). Status: clean splits prepared and verified; no training or application integration started.

## Adopted experimental preprocessing rule

Policy identifier: `consulta-ai-ordinal-boundaries-v1`.

| Source | Low | Moderate | High |
| --- | --- | --- | --- |
| Stanford original urgency `u` | 1.0 ≤ u ≤ 3.0 | 3.0 < u ≤ 5.0 | 5.0 < u ≤ 7.0 |
| UPenn original urgency | 1–3 | 4–5 | 6–7 |

Stanford 3.5 maps to Moderate; 5.5 maps to High. All original cell strings and exact numeric values are retained without rounding. This is a **CONSULTA.AI operational preprocessing decision for the isolated experiment**. It preserves ordinal ordering and exactly reproduces the 2026 reported Stanford totals on the pinned source snapshot. It is not an assertion that the original Stanford authors explicitly documented these half-point assignments, and it does not alter production priority behavior.

The [2026 follow-up, Section 3.3/Table 2](https://educationaldatamining.org/edm2026/proceedings/2026.EDM.short-papers.257/index.html), supplies the comparison totals. The inspected publication does not resolve the half-point boundary operators explicitly. [AUDIT_REPORT.md](AUDIT_REPORT.md) retains the earlier candidate analysis and its historical review gate; the subsequent approved rule is implemented in `prepare.py`, with separate derived outputs.

## Raw source preservation

Repository revision: `ebf3695f01d2dec197253eb89499f4835bb7d0fa`, [pcla-code/forum-posts-urgency](https://github.com/pcla-code/forum-posts-urgency/tree/ebf3695f01d2dec197253eb89499f4835bb7d0fa).

| Source | Actual posts | Unchanged SHA-256 |
| --- | ---: | --- |
| `Stanford.csv` | 29,604 | `31e8885939604a20cd0a903d1e5ebca811b850530b8e9ed5169e1936628142f2` |
| `All_Courses_REDACTED_CODED.csv` | 3,503 | `403301d079abcea1acc318b7a63f766658350dbc0e85eead79f7befc65aa48c3` |

Raw CSVs remain only under ignored `.tmp/priority-dataset/`. No source dataset was edited or downloaded again. Both raw hashes/sizes are verified against `source.json` before preparation and hashes are rechecked afterward. There are no invalid labels or missing/blank post texts. UPenn's one trailing whitespace-only record is separately accounted for with original fields and line location; 3,503 actual posts are retained in its derived output.

Derived records include unmodified text, untouched original urgency string, exact decimal text, mapped priority, policy identifier, source metadata, full original CSV fields as JSON, source revision, record and physical-line references, SHA-256 text hash, stable `sha256:<digest>` group identifier, split and all exclusion reasons. No case/whitespace/Unicode/line-ending normalization occurs. These are exact-text groups, not semantic or near-duplicate detection.

## Stanford conflicts and clean population

An entire exact-text group is excluded if its original numeric urgency values or adopted mapped labels differ. Original spellings such as `1` and `1.0` represent the same numeric value. Different original values remain a conflict even if both map to Low. No voting, arbitrary representative label or silent removal is used.

| Population | Records | Low | Moderate | High |
| --- | ---: | ---: | ---: | ---: |
| Raw Stanford | **29,604** | **21,806** | **5,313** | **2,485** |
| Excluded conflicting groups | **281** | 262 | 16 | 3 |
| Clean Stanford | **29,323** | **21,544** | **5,297** | **2,482** |

The raw mapped distribution exactly matches the published verification target. Filtering legitimately changes those totals; clean totals are not forced to match the publication.

Stanford has 212 exact duplicate groups. **65 groups / 281 records** conflict on original numeric values; six of those groups also conflict on mapped priority. All members of those 65 groups are exported to `stanford.excluded-conflicts.csv`, with group/member details in `conflicting-groups.json`.

The other **147 duplicate groups / 410 records** are consistent and retained, representing 263 excess copies. Clean Stanford contains 29,060 distinct exact texts. Every retained group belongs entirely to one split. No consistent copies were dropped.

## Reproducible stratified split

Fixed seed: **20261101**. Verified runtime: Python 3.13; standard library only.

Within each mapped class, row targets use the ratio 8:1:1 and largest-remainder integer allocation, with train/validation/test tie order. Exact-text groups are first sorted by SHA-256, shuffled using `random.Random(seed)`, and stable-sorted by descending group size. Each whole group is assigned to the split with the largest remaining row deficit; ties again use train/validation/test order. Exported rows retain source-record order.

This provides reproducible row-weighted class stratification with indivisible groups. It is not uniform random sampling of groups. No source is mixed into another, no label is rounded, and no group is cut to force percentages.

| Split | Records | Percentage of clean Stanford | Low | Moderate | High | Unique exact texts |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Training | **23,458** | **79.998636%** | **17,235** | **4,237** | **1,986** | 23,195 |
| Validation | **2,933** | **10.002387%** | **2,155** | **530** | **248** | 2,933 |
| Test | **2,932** | **9.998977%** | **2,154** | **530** | **248** | 2,932 |
| Total | **29,323** | **100%** | **21,544** | **5,297** | **2,482** | **29,060** |

Every per-class integer target was met. Small deviations from exact 80/10/10 reflect integer per-class allocation; no forced fractional-record allocation was attempted. Under the documented largest-first algorithm, all 147 retained duplicate groups fall in training. Validation and test contain unique exact texts. This placement is reported explicitly because duplicate frequencies may affect later training analysis.

Actual text sets, text hashes and record IDs are pairwise disjoint across Stanford splits. Their union contains every clean record exactly once. All original-label conflicts are absent from the clean splits.

## UPenn overlap protection and future external evaluation

UPenn remains separate and contributes **zero records** to Stanford training or validation.

All **nine known shared exact texts** are identified in `cross-source-overlap.json`, using stable group hashes, original labels, source record numbers and Stanford split/exclusion locations. They cover 48 Stanford records and 12 UPenn records, or 60 combined. Six shared groups have differing original numeric values across their members; none has differing mapped classes. No cross-source label is reconciled or substituted.

| Location of shared text in Stanford | Shared text groups | Matching UPenn records | Handling |
| --- | ---: | ---: | --- |
| Training | 4 | **4** | Excluded from UPenn external evaluation |
| Validation | 0 | 0 | Same exclusion policy applies |
| Excluded Stanford conflict groups only | 4 | 7 | Retained if internally consistent in UPenn; absent from Stanford development |
| Held-out Stanford test only | 1 | **1** | Disclosed and retained under train/validation-only protection |

UPenn's own conflicting duplicate group contains **two records**, both Moderate, and is also excluded. Those records do not overlap the four development-overlap exclusions; union exclusions total **six records**.

| UPenn population | Records | Low | Moderate | High |
| --- | ---: | ---: | ---: | ---: |
| Raw | 3,503 | 2,830 | 623 | 50 |
| Own original-label conflict exclusion | 2 | 0 | 2 | 0 |
| Stanford train/validation overlap exclusion | 4 | 4 | 0 | 0 |
| Protected future external evaluation | **3,497** | **2,826** | **621** | **50** |

External class percentages are Low **80.812125%**, Moderate **17.758078%**, High **1.429797%**. Five internally consistent UPenn duplicate groups remain, containing ten records; UPenn is one external population and is not split or added to Stanford.

No protected UPenn record matches a Stanford training/validation text or hash. **One retained UPenn record matches Stanford's held-out test**, so those two evaluation populations must not be represented as mutually independent. The record is UPenn logical post 973 and Stanford logical post 22,504, group hash `c4955bb7d8453786aeb66317de1e8009058be7c86bdb92bfc2e98c38b3435ada`; exact CSV physical locations remain in the derived records. Retaining it follows the specified development-overlap policy. Any later requirement for completely disjoint evaluation populations needs a separate reviewed exclusion decision.

## Source files created or changed

Only `tools/concern-ai/priority-experiment/` contains source changes:

- Added `prepare.py`: approved exact-decimal mapping, source validation, conflict quarantine, group-stratified split, UPenn protection and machine-readable outputs.
- Added `test_prepare.py`: 15 synthetic tests for boundary mapping, exact preservation/grouping, original/mapped conflicts, split isolation, reproducibility, impossible ratio handling, UPenn overlap, provenance refusal and isolated paths.
- Added `PREPARATION_REPORT.md`: this checkpoint and review evidence.
- Updated `README.md`: current preparation contract, rule attribution, commands, algorithm and output inventory.

The earlier audit script, tests, mapping-review module and historical report remain unchanged. No existing concern worker, `model_spec.py`, Cardiff sentiment model, application priority logic, Laravel source/configuration, route or migration was changed. MySQL and SQLite were not accessed. No model was loaded, downloaded, trained or fine-tuned.

## Generated artifacts

All are under ignored `.tmp/priority-dataset-prepared/`, separate from raw sources, audit history, application storage and model files:

- `stanford.derived.csv`, `stanford.clean.csv`, `stanford.excluded-conflicts.csv`.
- `stanford.train.csv`, `stanford.validation.csv`, `stanford.test.csv`.
- `upenn.derived.csv`, `upenn.external-evaluation.csv`, `upenn.excluded.csv`.
- `preparation.json`, `conflicting-groups.json`, `cross-source-overlap.json`.
- Console/test logs, ignored independent verification/replay helpers, `independent-verification.json`, `reproducibility-verification.json` and `preservation-and-source-manifest.json`.

`preparation.json` binds nine data CSVs and two detail JSON files by byte size and SHA-256. It includes source checksums, mapping attribution, seed, algorithm, targets, actual distributions, percentages, conflict/overlap counts and verification results. `preparation_complete` means preparation succeeded; `training_performed` and `model_or_database_access` remain false. Dataset artifacts remain ignored and must not be committed.

## Exact execution and verification evidence

Commands executed from the workspace root:

```powershell
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment -p test_prepare.py -v
py -3.13 -B tools/concern-ai/priority-experiment/prepare.py --seed 20261101
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment -p 'test_*.py' -v
py -3.13 -B .tmp/priority-dataset-prepared/verify_prepared.py
py -3.13 -B .tmp/priority-dataset-prepared/verify_reproducibility.py
```

PowerShell used `*>` to save preparation console output in `console-summary.txt`, the initial 15-test run in `test-prepare.txt` and the full suite in `test-all.txt`; exit codes were checked. The preparation command was rerun after adding cross-source conflict flags. The replay helper executes the same preparation command with the same seed, saves `console-summary-replay.txt` and compares all eleven data artifacts. `New-Item` created only the ignored output directory. `Get-FileHash`/JSON checks verified source preservation; no application or database command was used.

Results:

- Initial preparation tests: **15 passed**.
- Combined existing audit and new preparation tests: **37 passed**, zero failures or skips. The older audit tests require an approved outside-sandbox run because Python temporary-directory ACLs are restricted in this Windows sandbox; fixtures remained under `.tmp/` and no database was involved. New preparation tests use ordinary isolated directories and passed within the sandbox.
- Independent verification, without importing preparation code, used `csv`, exact `Fraction` arithmetic and SHA-256. It reconciled every original cell, urgency, metadata field, source hash, raw/clean/excluded count, all split membership and distributions, all nine shared texts, both sources' conflicts, UPenn exclusions and all eleven artifact hashes.
- Replaying the actual dataset preparation with seed 20261101 reproduced all eleven data artifacts byte-for-byte and identical provenance/counts. Only the run timestamp in `preparation.json` changes.
- All **204 existing protected files** retained their baseline hashes. Preservation evidence and current experiment source hashes are in the ignored manifest. Original audit evidence was not overwritten.

No new Python dependency was installed or required.

## Review gate

The prepared cohorts satisfy exact-text split isolation and the stated UPenn development-overlap rule. This does not establish semantic/near-duplicate isolation, student-level independence, model quality or suitability of forum actionability as application priority. The single disclosed test-to-test overlap remains a limit on claims of independent evaluation populations.

Stop after these verified preparation artifacts. Training and production integration remain unapproved.
