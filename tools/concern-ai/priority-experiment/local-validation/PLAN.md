# Local human validation plan for review

Plan version: `consulta-local-validation-v1`. November 1, 2026 (Asia/Manila). Status: **framework prepared; labeling plan not yet reviewed; no dataset population or model evaluation authorized by this checkpoint**.

## Purpose and frozen model

Assess whether the existing Stanford-trained faculty-attention priority classifier generalizes to realistic CONSULTA.AI/UCLM-style concerns in English and code-switched language. This is human-labeled external validation, not training, model selection, threshold tuning or application integration.

The frozen research baseline is the selected **baseline variant, epoch 2**, `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`, with its existing LoRA adapters/classifier. Adapter SHA-256: `293c824fd51146b3a57757ec6272082446383ab787a573fcb75e2793ce915047`. Its max length remains 256; predictions use fixed argmax, IDs 0=Low, 1=Moderate, 2=High. Urgent remains outside the classifier. No accuracy for Cebuano-English or Taglish is established by framework preparation.

`frozen-baseline.json` pins 14 existing model/tokenizer/selection/manifest files and four prior-cohort hashes. Read-only hash inspection verifies identity; it does not instantiate a model or evaluate it. Inference will verify those files before and after a reviewed run and refuse changed weights. It uses the existing pinned environment, disables gradients/dropout, and creates no optimizer or training routine. Training artifacts, prior datasets, source code and human input are read-only to that runtime.

## Proposed sample design

Aim for **90–150 distinct concerns**, with **120** as an initial planning target. Approximately 40 human-confirmed Low, 40 Moderate and 40 High examples would help inspect minority-class behavior. These targets are a design aid, not labels to assign in advance.

One proposed 120-example coverage grid is:

| Language style | Low target | Moderate target | High target | Total target |
| --- | ---: | ---: | ---: | ---: |
| English | 14 | 13 | 13 | 40 |
| Cebuano-English | 13 | 14 | 13 | 40 |
| Taglish | 13 | 13 | 14 | 40 |
| Total | 40 | 40 | 40 | 120 |

These numbers are **not populated records or ground truth**. Human labels decide the realized distribution. Do not change a label to fill a cell. If coverage is inadequate, review whether to collect additional distinct human-authored cases before the corpus is frozen. `other` is supported and reported separately; any inclusion should be agreed in the plan, with language details and human reviewer competence documented. Do not claim stable language-level performance from sparse cells.

Proposed content coverage includes routine academic clarification, access/participation obstacles, coursework progress difficulties, scheduling and highly time-sensitive academic blockers. Do not equate negative emotion or code-switching with High. Exclude out-of-scope Urgent/escalation cases. Avoid a dataset made only of obvious cue words, translated copies or variants of one incident.

Begin with human-authored fictional material. A separately approved deidentified source may be considered only after human privacy review; no application export/query is part of this framework. This deliberately balanced convenience sample cannot estimate real-world class prevalence or population accuracy. Report fictional and deidentified composition transparently.

## Human annotation and review

Use the [labeling guide](LABELING_GUIDE.md). Prefer two independent human labels for every example, with faculty-attention expertise and language competence represented. At minimum, review every disagreement, ambiguity and code-switched example. The second reviewer should be blind to the first label; all labelers must be blind to model output. Record reviewer/adjudicator aliases in notes or a controlled annotation log, with no student identities or actual personal labeler names in the CSV.

Keep primary and second labels, including disagreements. Human adjudication resolves disagreements; the tool has no auto-label or auto-adjudication feature. Rationale is required. A single human label is supported by the schema but should be an explicit reviewed plan choice, not an accidental substitute for the recommended process. Report second-label coverage and unresolved cases during review. The approval record's `adjudication_complete` attests that no unresolved decisions remain.

No example text is supplied by this framework. The committed CSV contains a header only. No model prediction, public Stanford label or generated label is local ground truth.

## Future execution after review

1. Review this plan: proposed size/language coverage, source/privacy process, labeler competence, single/two-reviewer policy, adjudication and the interpretation limits.
2. Humans create and label the corpus under ignored `.tmp/priority-local-validation/input/`, using the unchanged template columns.
3. Run checks only. Required fields, allowed enums, label provenance fields, duplicate IDs/exact texts, unresolved disagreement and obvious identifier patterns are checked. Exact matches to all four prior Stanford/UPenn cohorts block evaluation. Near duplicates, indirect identities, authorship and fluent labeling still need human review.
4. Complete privacy/annotation/adjudication review without showing predictions to labelers. Freeze the exact CSV bytes and record the dataset SHA-256 plus frozen-reference SHA-256 in a copy of `review-template.json`. A nonidentifying reviewer alias and ISO timestamp with timezone are required. True flags are human attestations, never values set by the script.
5. Only after explicit labeling-plan/evaluation authorization, run the prepared `evaluate` command with the reviewed approval record. The unapproved template cannot authorize a run. Changed CSV bytes invalidate its approval; a persisted dataset-hash run marker prevents accidental repeated evaluation.
6. Review performance and errors. Do not train on these labels, tune thresholds, replace the baseline, inspect alternate checkpoints against this dataset or integrate anything as part of this framework.

The CSV checker warns about counts outside 90–150 or absent classes/languages rather than fabricating examples or forcing balance. Any invalid/unresolved row blocks the entire evaluation; it is never silently excluded. Exact duplicates are rejected rather than counted repeatedly. Human adjudicated labels take precedence explicitly; otherwise primary human labels are used only if no recorded disagreement exists.

## Prepared future outputs

Only a future authorized run will create a new `.tmp/priority-local-validation/results/<run>/` directory with:

- `metrics.json`: accuracy, macro precision/recall/F1, weighted F1, per-class precision/recall/F1/support, confusion matrix, prediction distribution, truncation and per-language metrics/support; frozen model/input/approval hashes and runtime metadata.
- `confusion-matrix.json`: actual rows, predicted columns, Low/Moderate/High order.
- `predictions.csv`: original human fields, explicit effective-label source, text hash, fixed-model probabilities/prediction and token/truncation counts.
- `misclassified.json` and `misclassified.csv`: original concern text, human label/rationale and model prediction for human review.

Language style is human-declared metadata and is never passed into the model. The only model input is `concern_text`; no human label, rationale, source type or labeler metadata enters prediction. No examples in a style means null metrics, not a made-up accuracy of zero. For present styles, three-class macro metrics retain zero-support classes, with support and a small-sample caution. Interpret High precision/recall and false positives/negatives explicitly. Original text stays intact even when the frozen tokenizer truncates it; no length/threshold is retuned against local results.

## Current evidence and stop boundary

Framework tests use tiny synthetic mechanics fixtures and manually supplied hypothetical labels/probability vectors. They test schema, adjudication, privacy flags, immutable-reference checks, review gating, metrics stratification and error lists. They do not load the checkpoint, label real concerns, populate the target corpus or establish language accuracy.

No new dependencies, baseline changes, app changes, database access or Cardiff sentiment changes are required. This task ends with the header-only template, tooling and guide. The model-loading/inference path remains unexecuted pending review of the human-labeling plan.
