# Educational forum urgency dataset audit and preparation

This isolated experiment audits published educational urgency data, prepares protected cohorts and trains a separate text-based faculty attention priority classifier. Audit/preparation use Python 3.10+ and the standard library. Training uses its own ignored virtual environment and pinned dependencies. No stage imports the production concern worker, starts Laravel or connects to a database.

## Sources

[Švábenský et al. (2023), *Towards Generalizable Detection of Urgency of Discussion Forum Posts*](https://educationaldatamining.org/EDM2023/proceedings/2023.EDM-short-papers.29/index.html) describes the datasets in the [supplementary repository](https://github.com/pcla-code/forum-posts-urgency).

| Audit identifier | File | Research role |
| --- | --- | --- |
| `upenn_2023` | `All_Courses_REDACTED_CODED.csv` | UPenn training/cross-validation source |
| `stanford_2014` | `Stanford.csv` | External test source derived from Stanford MOOCPosts |

Both use `post_text` and `Urgency_1_7`. Stanford's `Urgency Practice` and `CourseType` columns remain metadata. Source identities are retained; combined statistics do not pool the datasets for training. The upstream README notes a later redaction correction, so a current repository snapshot does not establish byte-for-byte reproduction of the 2023 study.

## Label validity and mapping

UPenn keeps the integer mapping: 1–3 → `low`, 4–5 → `moderate`, 6–7 → `high`. Numerically integral spellings such as `1.0` are valid, with the original cell retained.

Stanford accepts all thirteen published half-step values from 1 through 7, including 1.5, 2.5, 3.5, 4.5, 5.5 and 6.5. Half-points are valid labels. Exact `Decimal` validation avoids binary floating-point conversion and never rounds a value. `original_urgency_label` and `original_urgency_value` both retain the untouched source cell string; `urgency_value` is its exact decimal text. These strings should be read as decimals rather than floating-point approximations.

The [2026 follow-up, *Cross-Context Urgency Detection in MOOC Forums*](https://educationaldatamining.org/edm2026/proceedings/2026.EDM.short-papers.257/index.html), Section 3.3/Table 2, gives integer bands and Stanford totals 21,806 / 5,313 / 2,485. Its inspected HTML/PDF do not explicitly assign 3.5 or 5.5 and do not link an implementation.

The preparation stage adopts **CONSULTA.AI operational preprocessing rule `consulta-ai-ordinal-boundaries-v1`**: Low for 1 ≤ u ≤ 3, Moderate for 3 < u ≤ 5, High for 5 < u ≤ 7. Thus 3.5 maps to Moderate and 5.5 maps to High. This approved experiment decision preserves ordering and reproduces the reported totals. It is not attributed to the original Stanford authors and does not change application priority behavior.

The preceding audit's `stanford_mapping_review.py` compares four explicitly documented contiguous candidates. Each retains the stated integer groups. Here `u` is the original urgency, with no rounding:

| Candidate | Low | Moderate | High | 3.5 | 5.5 |
| --- | --- | --- | --- | --- | --- |
| `upper_upper` | 1 ≤ u ≤ 3 | 3 < u ≤ 5 | 5 < u ≤ 7 | Moderate | High |
| `lower_upper` | 1 ≤ u ≤ 3.5 | 3.5 < u ≤ 5 | 5 < u ≤ 7 | Low | High |
| `upper_lower` | 1 ≤ u ≤ 3 | 3 < u ≤ 5.5 | 5.5 < u ≤ 7 | Moderate | Moderate |
| `lower_lower` | 1 ≤ u ≤ 3.5 | 3.5 < u ≤ 5.5 | 5.5 < u ≤ 7 | Low | Moderate |

Only `upper_upper` reproduces the reported totals on the audited bytes. That consistency result is part of the rationale for its subsequent operational adoption; it does not prove the authors' algorithm. The audit program and its earlier outputs intentionally retain the historical candidate-only state. The new `prepare.py` assigns adopted classes in a separate output directory. It refuses invalid/blank/malformed source records rather than silently removing them.

## Running

Keep downloaded CSV files only in ignored `.tmp/priority-dataset/`. An optional `source.json` manifest supplies the full source revision, filenames, byte sizes and SHA-256 hashes. Supplied hashes and sizes are verified; without a manifest, provenance remains unverified. The script does not download anything.

```powershell
py -3.13 -B tools/concern-ai/priority-experiment/audit.py
py -3.13 -B tools/concern-ai/priority-experiment/prepare.py --seed 20261101
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment -p 'test_*.py' -v
```

Use an equivalent Python command on other platforms. Both scripts accept `--input-directory` and `--output-directory`. The audit additionally accepts `--samples-per-class` (1–20, default 3); preparation accepts `--seed` (default 20261101). Input/output must be separate, non-overlapping directories under this workspace's `.tmp/`; source directories cannot receive dataset artifacts. Tests create only disposable synthetic CSV fixtures under `.tmp/priority-dataset-audit-tests/` and `.tmp/priority-preparation-tests/`.

Exit 0 means structural parsing completed without manifest mismatch; it does not approve training or settle label policy. Exit 2 indicates missing inputs, incomplete parsing, malformed rows, manifest mismatch or invalid invocation.

## Preparation outputs and splitting policy

`prepare.py` requires the pinned `source.json` manifest and verifies both raw CSV hashes/sizes before reading them. Raw files remain unchanged. Its default output is ignored `.tmp/priority-dataset-prepared/`, separate from audit history, application storage and model files.

Exact text equality defines a group, without case, whitespace, Unicode or line-ending normalization. SHA-256 of the UTF-8 cell text provides a stable grouping identifier, shared across sources. Hash collisions cause refusal. Original source fields, label strings, exact decimal values, metadata and record/physical-line references remain in every derived record.

An entire duplicate group is excluded from clean data if either original numeric values or mapped classes conflict. No majority vote or selected label replaces the originals. Consistent duplicate copies remain. Within each mapped class, 80/10/10 row targets use largest-remainder integer apportionment. Groups start sorted by hash, are shuffled using `random.Random(20261101)`, then stable-sorted largest first. Each whole group goes to the split with the largest remaining row deficit; ties use train/validation/test order. This is deterministic row-weighted stratification, not a uniform random draw of groups. Actual counts and deviations are reported rather than splitting groups to force a ratio.

UPenn stays separate. Its own conflicting duplicate groups are excluded. The historical preparation script protects against Stanford training/validation. Before training, `protect_external.py` extends that protection to **all Stanford splits**, removing the one remaining test match without regenerating Stanford splits. Current external evaluation has **3,496 records: 2,825 Low, 621 Moderate, 50 High**. Shared texts occurring only in excluded Stanford conflict groups do not occur in the clean Stanford splits. The earlier preparation report retains its historical counts; `external-cleanup.json` and the training report describe the current cohort.

| File in `.tmp/priority-dataset-prepared/` | Contents |
| --- | --- |
| `preparation.json` | Adopted policy/attribution, seed, algorithm, input provenance, exact counts/distributions, exclusion and overlap policies, verification and artifact hashes |
| `stanford.derived.csv` | All 29,604 source posts, exact original labels, adopted classes, metadata, group hashes and split/exclusion status |
| `stanford.clean.csv` | All 29,323 nonconflicting posts, with their assigned splits |
| `stanford.train.csv`, `stanford.validation.csv`, `stanford.test.csv` | The three disjoint, group-preserving partitions |
| `stanford.excluded-conflicts.csv` | All records from excluded Stanford conflict groups, preserving original labels |
| `upenn.derived.csv` | All original UPenn posts with adopted classes and evaluation/exclusion status |
| `upenn.external-evaluation.csv` | Protected future external-evaluation population; no records added to Stanford training |
| `upenn.excluded.csv` | UPenn conflict/Stanford development-overlap exclusions with every applicable reason |
| `conflicting-groups.json` | Within-source original/mapped label conflicts, exact values and all member references |
| `cross-source-overlap.json` | All nine shared exact texts identified by stable hashes, source member references, conflict flags and Stanford split/exclusion locations |

The script loads no model and accesses no database or network. Exit 0 indicates completed preparation; exit 2 indicates a source, path, integrity or allocation error. Completion does not authorize training. [PREPARATION_REPORT.md](PREPARATION_REPORT.md) records actual counts, test evidence and the review gate.

## Isolated priority-model training

The first approved training experiment uses **`FacebookAI/xlm-roberta-base`**, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`, with new LoRA adapters and a new three-class head. The Cardiff sentiment model is not a training input and is never overwritten. LoRA is used to fit the 4 GB CUDA GPU; the base weights remain frozen. Input is original post text only; outputs are 0=Low, 1=Moderate, 2=High. Its meaning is **AI-assisted text-based faculty attention priority**. Urgent remains a separate escalation/human-reviewed state outside this classifier.

All dependencies, source-model downloads, adapters/checkpoints, predictions and metrics live under ignored `.tmp/priority-model-experiment/`. Raw sources and the Stanford train/validation/test files remain unchanged. Audit/preparation scripts remain independent of the training dependencies. Training uses a separate environment with CUDA PyTorch 2.8.0 and `requirements-training.txt`; the fully resolved environment is saved with results.

Execution order, from the project root:

```powershell
py -3.13 -B tools/concern-ai/priority-experiment/protect_external.py
$priorityPython = './.tmp/priority-model-experiment/venv/Scripts/python.exe'
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py download
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py smoke
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py lengths
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py capacity
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py train --variant baseline
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py train --variant weighted
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py select
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py evaluate
```

The smoke run must pass before sequence analysis/full training. The capacity phase freezes the training manifest before either full variant. Sequence length is chosen using training text statistics only. Inverse-frequency loss weights use training counts only. Both variants use the same seed, backbone, architecture and settings. Best epochs and final variant are selected solely by validation Macro-F1. Only the selected checkpoint receives one Stanford-test and one UPenn-external evaluation; a persisted start marker refuses accidental repeated final evaluation. Prediction files retain source record references and truncation flags. Offline phases reject network connections, SQLite connections and protected application/storage file access.

`metrics.py` computes accuracy, macro precision/recall/F1, weighted F1, per-class precision/recall/F1/support, prediction distribution and a confusion matrix with actual rows/predicted columns. Undefined class metrics are zero and macro averages always include all three classes. `test_training.py` tests asymmetric matrices, missing predictions, class weights, validation-only selection and all-split external protection. Fixed seeds do not promise cross-device bitwise replay; observed attention-kernel nondeterminism is recorded.

[TRAINING_REPORT.md](TRAINING_REPORT.md) is the current model-experiment checkpoint. Its status distinguishes completed phases from work still in progress. Training approval does not authorize application integration or establish clinical, counseling or safety-risk accuracy.

The first experiment is complete. Validation selected the baseline at epoch 2 (Macro-F1 0.664087 versus weighted 0.649379). Selected-model Stanford test Macro-F1 was 0.694125; fully protected UPenn Macro-F1 was 0.454609. External High precision/recall/F1 were 0.031142 / 0.180000 / 0.053097, finding 9 of 50 High records with 280 false High predictions. **These results do not support integration.** No external-data tuning or application integration followed. Full metrics, confusion matrices, prediction distributions, settings, hashes and limits are in the training report.

## Human-labeled local validation framework

The Stanford baseline remains frozen. [local-validation/PLAN.md](local-validation/PLAN.md) proposes a 90–150-example human-labeled CONSULTA.AI/UCLM-style validation set, with a 120-example coverage target across English, Cebuano-English and Taglish. The [CSV template](local-validation/template.csv) contains headers only; the [labeling guide](local-validation/LABELING_GUIDE.md) defines the three attention levels and human adjudication/privacy process.

[local-validation/validate.py](local-validation/validate.py) provides checks and a future review-gated inference command using the exact selected baseline. It does not generate labels, train, tune thresholds or select a new model. Current approval flags are false; no local corpus is populated and no model inference/evaluation has run. Results by language style remain unmeasured. [local-validation/README.md](local-validation/README.md) records commands, schema, output contracts and current preparation evidence. Review the human-labeling plan before population or evaluation.

## Historical audit outputs

`audit.py` outputs default to ignored `.tmp/priority-dataset-audit/`. These preserve the earlier candidate-review state; preparation does not overwrite them. Audit JSON schema version 2 distinguishes valid labels from adopted mappings at that stage.

| File | Contents |
| --- | --- |
| `audit.json` | Source identity/revision/hash, complete value counts, quality findings, lengths, percentages, duplicate counts and mapping review |
| `upenn_2023.prepared.csv` | All UPenn data records, original labels, adopted mapping, original fields and metadata |
| `stanford_2014.prepared.csv` | All Stanford records and exact original labels; final classes blank; four separate candidate columns |
| `stanford-value-distribution.csv` | Every distinct Stanford numeric value and exact count, candidate classes and boundary flag |
| `stanford-mapping-review.json` | Published target, explicit candidate rules/counts/percentages/deltas, evidence limits, affected record references and review gate |
| `stanford-candidate-distributions.csv` | Candidate class counts versus target; clearly marked unadopted |
| `stanford-boundary-records.csv` | Full affected records for 3.5 and 5.5, exact original values, record/line locations, hashes and candidate assignments |
| `class-distributions.csv` | Adopted UPenn mapping counts/percentages only; Stanford has no final distribution |
| `samples.json` | UPenn examples per mapped class; Stanford examples per original urgency value, with candidate assignments and no final class |
| `duplicates.json` | Within/cross-source exact-text groups, original labels and source/record references |

Prepared records retain original CSV field lists as JSON, unmodified post text, exact labels, source identity/revision, logical record number, physical CSV line range and metadata. No records are deduplicated, relabeled, cleaned, stemmed or split. `usable_text_and_label` means structural/text/annotation validity only; it does not imply an adopted class or training readiness.

## Audit-stage definitions

- Strict UTF-8/BOM-aware CSV parsing handles quoted commas and multiline fields without altering embedded line endings. Headers are excluded from record counts.
- Wholly whitespace physical CSV records are separately accounted for with original fields and locations. Quoted/delimited empty fields remain data records and are audited.
- `original_urgency_distribution` counts every valid numeric value, including halves. `original_integer_urgency_distribution` is an explicitly named subset. Raw spellings remain in `observed_label_values` and every prepared row.
- Final class percentages use the adopted mapped population. UPenn currently has 3,503 mapped rows. Stanford has zero assigned rows; zeros in assigned counts describe no assignment, not a three-class population distribution. Its mapped-population percentages are null. Candidate percentages use all 29,604 valid Stanford labels and remain separate.
- Exact duplicates compare decoded nonblank text cells with no case/whitespace/Unicode normalization. Excess counts exclude each group's first member. Original numeric-label disagreements are retained. Final mapped-label conflict counts are null where Stanford mapping is pending.
- `exact_text_occurrences` describes the population in that particular prepared export; boundary-only export counts may differ from full-source counts. Source-wide groups remain in `duplicates.json`.
- Character counts use decoded Unicode characters; words use whitespace splitting rather than tokenizer tokens. Percentiles linearly interpolate `(n−1)q`; standard deviation is population standard deviation.
- Samples use distinct usable texts near evenly spaced character-length quantiles with source-order tie breaks. They are deterministic inspection examples, not a statistically representative evaluation set. Default output contains 9 UPenn and 39 Stanford examples.

[AUDIT_REPORT.md](AUDIT_REPORT.md) and [PREPARATION_REPORT.md](PREPARATION_REPORT.md) retain historical audit/preparation evidence. [TRAINING_REPORT.md](TRAINING_REPORT.md) records the current experiment. Application integration requires subsequent review. Forum actionability has not been validated as an operational application priority policy.
