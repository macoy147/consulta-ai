# Human-labeled local validation framework

Status: **prepared only; no examples collected, no labels generated, no model loaded or evaluated**. The selected Stanford baseline remains frozen. Review [PLAN.md](PLAN.md) and [LABELING_GUIDE.md](LABELING_GUIDE.md) before population or inference.

## Files and schema

- `template.csv`: header-only UTF-8 CSV, with no placeholder cases or labels.
- `LABELING_GUIDE.md`: the approved Low/Moderate/High meanings and human annotation/privacy process.
- `PLAN.md`: proposed 90–150-example design, coverage, review and future evaluation protocol.
- `review-template.json`: all approval flags false, hashes/reviewer/timestamp blank.
- `frozen-baseline.json`: file hashes and immutable identity of the selected Stanford baseline; no weights are committed.
- `validate.py`: standard-library schema/review checks and a separately gated, lazy-loaded inference path.
- `test_validate.py`: synthetic tooling tests; no checkpoint/model evaluation.

Columns: `example_id`, `concern_text`, `language_style`, `human_priority`, `labeler_id`, `labeler_role`, `second_label`, `adjudicated_label`, `rationale`, `source_type`, `notes`. Either labeler ID or role is required. Language values: `english`, `cebuano_english`, `taglish`, `other`. Human label values: `low`, `moderate`, `high`. Source values: `fictional`, `deidentified`. Rationale is required; notes/second/adjudicated labels are optional subject to the adjudication rules. Identifiers must be aliases, not real people or account IDs.

Adjudicated human labels are used when present; a recorded second label is required for adjudication. Otherwise primary labels are used only when no second label disagrees. No label is auto-filled, averaged, translated or selected by the model. Incomplete or unresolved records block scoring. Privacy-pattern checks are incomplete; human review remains mandatory.

## Checks that do not load a model

From the project root:

```powershell
py -3.13 -B tools/concern-ai/priority-experiment/local-validation/validate.py check --draft --input tools/concern-ai/priority-experiment/local-validation/template.csv
py -3.13 -B tools/concern-ai/priority-experiment/local-validation/validate.py inspect-baseline
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment/local-validation -p test_validate.py -v
```

`check --draft` exits 0 for a parsed draft and reports missing/incomplete fields; it does not approve evaluation. The intentionally empty template reports zero examples/labels and not-ready status. Without `--draft`, non-ready checks exit 2. Invalid CSV schemas or refused paths exit 2 in either mode. `inspect-baseline` reads file hashes only, with no tensor/model loading. Diagnostic JSON can be saved with `--report` to a new file under ignored `.tmp/priority-local-validation/checks/`.

Copy the template to `.tmp/priority-local-validation/input/human-labeled.csv` only after the labeling plan is reviewed. Keep populated datasets, review records and all generated results ignored. Do not put real student-identifying information in any field. Do not access the application's database to populate this exercise.

## Future evaluation command: do not run at this stage

After the human labeling plan and corpus are explicitly reviewed, complete a copy of `review-template.json` under the ignored input directory. Bind it to the checker's CSV SHA-256 and `inspect-baseline`'s reference SHA-256. The script never grants these approvals. Attestations record declared human review; they cannot prove authorship/fluency/privacy automatically.

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-experiment/local-validation/validate.py evaluate --input .tmp/priority-local-validation/input/human-labeled.csv --approval .tmp/priority-local-validation/input/reviewed-approval.json --output .tmp/priority-local-validation/results/reviewed-run-01
```

This command is documentation for a future reviewed run; it has **not** been executed. There are no train/checkpoint/threshold/max-length overrides. The model remains the same selected baseline with length 256, three-class argmax and offline inference only. Frozen file hashes and exact cohort overlap checks run before prediction; hashes/input integrity are checked afterward. Any prior-cohort exact text match, label disagreement, missing review, changed input hash or changed checkpoint causes refusal. A dataset-hash run marker prevents accidental repeated inference on the same local corpus. An interrupted authorized inference run requires review of its marker/error before any retry; there is no automatic repeat.

Results include overall/per-class metrics, confusion/prediction distributions, human-declared language-style strata, all predictions and misclassified concerns for human review. Missing language strata have no scores. The tool neither estimates language identity nor establishes population-level Cebuano/Taglish accuracy. Evaluation labels are never training inputs. Existing Cardiff sentiment, production priorities, Laravel and databases remain outside this workflow.

## Preparation checkpoint

The framework was prepared November 1, 2026 (Asia/Manila). **14 synthetic tests passed.** The empty-template check confirmed **zero examples and zero labels**, not-ready status, and no model load/evaluation. Read-only inspection verified all **14 pinned baseline files**, including the unchanged selected adapter. No live model loading/inference path was exercised; those operations remain pending plan review. Synthetic probability vectors in unit tests are mechanics fixtures, not Cebuano/Taglish quality evidence.

Executed commands beyond the test command above:

```powershell
py -3.13 -B .tmp/priority-local-validation/make_frozen_reference.py
py -3.13 -B tools/concern-ai/priority-experiment/local-validation/validate.py check --draft --input tools/concern-ai/priority-experiment/local-validation/template.csv --report .tmp/priority-local-validation/checks/empty-template.json
py -3.13 -B tools/concern-ai/priority-experiment/local-validation/validate.py inspect-baseline --report .tmp/priority-local-validation/checks/frozen-baseline.json
```

The first command captured existing file hashes only, without importing Torch/Transformers or instantiating the model. The helper and test/diagnostic logs remain ignored. The source addition is this eight-file `local-validation/` directory; the parent experiment README links the framework. Hash checks verified 16 earlier source files, all 14 pinned baseline files and all 204 protected application/configuration files unchanged. The parent experiment README was intentionally updated. Earlier experiment results were not modified. Preservation evidence is in ignored `.tmp/priority-local-validation/preservation-and-source-manifest.json`.

No local corpus, populated labels, review approval, model evaluation metrics or model predictions were created. The next stage is review of the proposed human-labeling plan. No training, threshold tuning, baseline replacement, production integration, database access or Cardiff model modification occurred.
