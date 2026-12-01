# Priority Model v2: controlled experiment design

Date: November 9, 2026 (Asia/Manila). Protocol proposal: `consulta-priority-v2-protocol-1`.

**Status: design only, pending review and execution authorization.** No source data, annotations, splits, augmentation, training code, model, predictions or evaluation results are created by this document. The [Stage 1 audit](PUBLIC_DATA_V2_AUDIT.md) remains unchanged. Its unresolved dataset-rights and annotation conditions remain prerequisites, not presumed approvals.

## 1. Research question and fixed boundaries

Compare a small number of training procedures for **AI-assisted text-based faculty attention priority**, using concern text alone:

| ID | Class | Human operational meaning |
| --- | --- | --- |
| 0 | Low | Routine/non-urgent faculty attention. |
| 1 | Moderate | Timely faculty attention because academic progress or participation is affected. |
| 2 | High | Prompt faculty attention for a serious, escalating or highly time-sensitive concern. |

Urgent is outside the classifier. A separate eligibility field can mark an escalation case; it is not a class and is never converted automatically to High. Source sentiment, department routing, complaint category and a source's word “Medium” do not determine these labels.

The existing Stanford-trained priority baseline, every v1 checkpoint/manifest/report/output, the existing local-validation framework and demo remain read-only historical evidence. No new model initializes from the selected v1 adapter. Each v2 candidate starts fresh from the same pinned pretrained base and a new head/adapter. Laravel, production workers, Cardiff sentiment, configuration, databases, registration and application priorities are outside this experiment.

## 2. Dataset membership and roles

### Public development material

| Source | Proposed v2 use | Conditions and exclusions |
| --- | --- | --- |
| Existing Stanford train | Public training pool | Verify dataset reuse conditions from Stage 1. Derive a separate v2 view from the frozen train file; never reassign v1 validation/test records to training. |
| Existing Stanford validation | Public validation diagnostic | Remains validation-only. Separate v2 canonical/group-filtered view; never part of training. |
| Al Amin university complaints, original `train.csv` | Additional human-relabelled public train/public validation groups | Requires pinned licensed release, privacy/scope review and independent relabeling. Original Low/Medium/High/Urgent labels remain metadata, not target labels. |
| Al Amin original `test.csv` and equivalent XLSX rows | Protected source holdout; not used for selection or training | Entire matching/paraphrase groups are blocked from the additional training/validation pool. No need to open its severity labels for that exclusion. No claim that its source split is already group-safe. |
| Stanford test and protected UPenn external | Previously exposed comparison benchmarks | Excluded from all v2 training and selection. Kept byte-identical; see final evaluation section. |
| UNITE, Indian MOOC, NLPC-UOM, Moodle-Content or other additions | Not admitted in protocol 1 | No silent substitution if the complaints source fails eligibility. A changed source list requires a protocol amendment before training. |

Two source configurations are not run as an extra search. The three proposed variants all use the **same eligible Stanford-plus-complaints development pool**. If complaints cannot supply accepted human-labeled groups in all three classes, or its access/provenance gates remain unresolved, this combined-data experiment does not start. A Stanford-only fallback would be a separately reviewed protocol, not mislabeled as a public-data combination experiment.

Stanford retains the operational mapping: `1 <= u <= 3` Low; `3 < u <= 5` Moderate; `5 < u <= 7` High. Valid half-points remain exact, including 3.5→Moderate and 5.5→High. These are CONSULTA.AI preprocessing boundaries, not an assertion of original-author endorsement. Label provenance distinguishes public urgency proxies from newly adjudicated human local-priority labels.

### Additional independent human-authored evaluation material

Propose two **new v2-only** cohorts, not population of the existing local-validation framework:

| Cohort | Target | Role | Source |
| --- | ---: | --- | --- |
| `local-development` | 90 independent concerns: 30 per class | Primary checkpoint/variant selection | New human-authored fictional academic concerns, independently labeled. |
| `local-final` | 300 independent concerns: 100 per class | Primary untouched final test | Separate new human-authored fictional academic concerns; separate authorship/incident families from development and augmentation. |

Neither cohort is training data. This protocol does **not** test learning from code-switched local training labels; it tests transfer from the selected public training pool. Fictional, quota-sampled examples do not estimate real student prevalence or population accuracy. No real student export, database query, deidentification operation or student record is part of collection. A real/deidentified source would require a separately approved provenance/privacy amendment.

Proposed exact coverage targets, after independent annotation:

| Cohort / language style | Low | Moderate | High | Total |
| --- | ---: | ---: | ---: | ---: |
| Development: English | 10 | 10 | 10 | 30 |
| Development: Cebuano-English | 10 | 10 | 10 | 30 |
| Development: Taglish | 10 | 10 | 10 | 30 |
| Final: English | 34 | 33 | 33 | 100 |
| Final: Cebuano-English | 33 | 34 | 33 | 100 |
| Final: Taglish | 33 | 33 | 34 | 100 |

These are proposed recruitment/selection quotas, not preassigned labels or existing records. Authors receive the task scope and coverage dimensions, not a required answer for each concern. Two qualified humans label independently, blind to all model outputs and each other's labels; a third resolves disagreements. Code-switched examples require language-competent reviewers. Record agreement and pre-adjudication confusion, not just final consensus.

Use broad academic situations, varied expressions and plausible context, including indirect requests, negation, quotations and time pressure. Do not create templates containing a class's trigger phrase, translate one incident into multiple test rows, imitate benchmark examples, or make label quotas a reason to change a judgment. Content that cannot receive a justified label is quarantined.

A custodian assigns authoring teams/batches to development or final before collection; final authors cannot author development/training augmentations. At the end of a fixed, reviewed collection window, label and group the entire candidate pool. Select eligible independent concerns within each cell by ascending `SHA256("20261109|" + example_id)`; excess candidates remain unused/quarantined, not later training data. If any target is short, stop before training and review the collection plan. Do not quietly reduce the final sample or collect replacements after seeing predictions. The final corpus remains absent until separately authorized human preparation.

## 3. Exact proposed storage and record contracts

Only source/protocol documents belong in `tools/concern-ai/priority-model-v2/`. Future authorized payloads use a **new versioned root**, separate from every v1 directory:

```text
.tmp/priority-model-v2/protocol-1/
  provenance/
    sources.json                 # identity, revision, rights, source-file hashes
    permissions/                 # copies/references to dataset-level grants
    v1-readonly-reference.json    # copied hashes/identities; never replace v1 reference
  raw/<source_id>/<revision>/     # immutable acquired public files
  annotations/
    complaints.labels.jsonl      # original + independent human decisions
    local-development.labels.jsonl
  audit/
    records.jsonl                # accepted/quarantined records and reasons
    groups.jsonl                 # connected membership and evidence
    overlap.jsonl                # train/validation/holdout exclusions
    annotation-agreement.json
  prepared/
    train.real.jsonl
    validation.public.jsonl
    validation.local.jsonl
    augmentation.parents.jsonl
    train.augmentation.jsonl     # C only; human-reviewed derived examples
    test-regression.references.json
  manifests/
    dataset.json
    split-assignments.jsonl
    protocol-freeze.json
    selected-model.json
    final-evaluation-started.json
    final-evaluation-complete.json
  runs/{A,B,C}/                  # new checkpoints, settings, history, validation outputs
  evaluation/
    local-final/{v2-selected,v1-reference}/
    stanford-historical/v2-selected/
    upenn-historical/v2-selected/
```

Logical custodian vault, outside training/evaluation-development access:

```text
custodian-vault/protocol-1/
  local-final.records.jsonl      # texts, human labels/rationales and grouping evidence
  local-final.gold.jsonl
  final-cohort-manifest.json
  signed-review.json
```

The vault is a proposed access boundary, **not a directory created by this task**. A `.tmp` path or filename alone does not enforce blinding. Before execution, the reviewer must designate an actual custodian-controlled account/environment/storage location. Trainers receive final cohort hashes/counts/coverage and leakage pass/fail evidence, not texts or gold labels. The approved one-time final evaluator receives text and scoring access only after selection is locked. Human annotators/custodian may see the final text and gold to prepare it, but may not tune a model.

JSONL uses UTF-8, one logical concern per row; embedded newlines remain escaped within its original text. No empty concerns. The following `priority-record-v2-1` schema applies to accepted and quarantined records (nullable fields are retained, not fabricated):

| Fields | Contract |
| --- | --- |
| `schema_version`, `example_id` | Fixed schema version; stable globally namespaced nonidentifying ID. |
| `concern_text`, `text_sha256`, `normalized_text_sha256` | Original decoded text, exact UTF-8 hash and screening-normalization hash; only original text enters the tokenizer. |
| `source_id`, `source_revision`, `source_file_sha256`, `source_record_ref` | Traceability to exact source bytes/record or human authoring batch; no student identifier. |
| `original_label`, `original_label_definition_ref` | Exact source label as a string; Stanford decimal strings are not converted to binary floats or rounded. Null for newly authored text. |
| `human_label_1`, `human_label_2`, `adjudicated_label`, `rationale` | Independent decisions and explanation; required for complaints/local cohorts. Public Stanford source labels are not falsely recorded as newly supplied local human decisions. |
| `priority`, `label_id`, `label_origin`, `mapping_policy_id` | `low/moderate/high` and `0/1/2`; origin `published_ordinal_proxy`, `human_adjudicated` or `human_verified_augmentation`; mapping/guide version required. Null target for excluded/unresolved material. |
| `language_style`, `source_type` | Human-reviewed language metadata, with unknown explicitly allowed for unreviewed public language style; source type `public`, `fictional` or `derived_augmentation`. |
| `source_group_id`, `author_group_alias`, `incident_group_id` | Source paraphrase ID and nonidentifying related-author/incident controls where known. Missing fields do not establish independence. |
| `leakage_group_id`, `canonical_example_id`, `duplicate_member_ids` | Deterministic connected group, selected representative and full member provenance. |
| `role`, `eligibility_status`, `exclusion_reasons` | Roles `train`, `validation_public`, `validation_local`, `final_test`, `historical_test`, `quarantine`; explicit reasons include unresolved label, rights, privacy, overlap and out-of-scope escalation. |
| `is_augmented`, `parent_example_id`, `augmentation_method`, `augmentation_seed`, `augmentation_review_ref` | False/null for originals; complete parent/method/review provenance for C. |
| `reviewer_aliases`, `review_record_ref` | Nonidentifying annotation/privacy/provenance attestations. No actual student or account data. |

Inference exports contain `example_id`, original `concern_text`, text hash and source reference only. Gold labels, language, metadata and rationales cannot enter model input. Scoring joins on IDs; predictions retain ID, text hash, model hash, logits/probabilities, argmax label, full token length and truncation. Manifests record each artifact's SHA-256, bytes, rows, class/source/language distributions, group counts, exclusions and exact software versions. A path is not evidence of a frozen artifact until these checks exist.

## 4. Grouping, leakage screening and splitting

### Screening rules fixed before collection/modeling

1. Exact original-text hash and normalized-text hash equality link records. Screening normalization is Unicode NFKC, case-folding and whitespace collapsing; punctuation/digits are preserved. This transformation never replaces model input or label evidence.
2. For normalized strings of at least 25 characters, character 5-gram set Jaccard similarity `>= 0.85` automatically links a near-duplicate group. Pairs with `0.50 <= J < 0.85` receive human review. For every newly added/augmented concern, additionally review its top five lexical matches across development and protected cohorts, even below 0.50. Empty n-gram sets are not treated as similarity 1. Shorter texts require exact checks plus human review of their top matches.
3. Link all known source paraphrase IDs, common incident/template families, translations and augmentation parent relationships. Human-confirmed paraphrases also link. Shared topic alone does not establish paraphrase equivalence; reviewers record their decision and any automatic over-grouping. Do not break an automatic link after looking at model results.
4. Use the transitive closure of these links. For newly authored/local material, a shared authoring-family alias is an additional split constraint. Existing public data may lack author/thread/course IDs; disclose that limitation rather than derive identities from demographic fields.
5. Conflicting target labels within an exact/related concern group cause quarantine pending independent annotation review. No majority vote or model-assisted choice. Preserve original labels even when independent human adjudication legitimately differs from source severity metadata. Original v1 conflicts remain excluded; do not recover them as easy additional data.

Lexical screening cannot guarantee semantic/translation isolation; manual provenance review and that residual limitation remain explicit. The custodian runs predeclared text-only comparisons against sealed final texts without revealing gold or final content to trainers. No similarity threshold is selected using classification performance.

### Allocation and canonicalization

- Keep all original v1 split files byte-identical. A v2-only view may remove training/validation groups that overlap protected cohorts or fail the strengthened audit. Record before/after counts and reasons. Never move a v1 held-out record into training to repair a group.
- Protect v1 Stanford test, UPenn external, all Al Amin original-test groups, new local-development and new local-final. If a training candidate links to any protected group, exclude its **whole training group**. If a public-validation candidate links to a historical or final holdout, exclude it from the v2 validation view. If a new local-development/final group links to any public original, known translation, prior local-validation material or the other local cohort, quarantine the new group before corpus freeze. Never displace a frozen test example to save a training example.
- Use one canonical original per accepted related-concern group in v2 training and validation; choose the smallest namespaced source-record ID in UTF-8 lexicographic order, with member references retained. This removes uncontrolled duplicate weighting. Stanford's existing train has 23,195 unique exact texts **before** additional normalization/paraphrase/protected-overlap filtering; the final v2 count is unknown. Do not report 23,458 as independent examples.
- For eligible human-relabelled Al Amin original-train groups, first set aside any group linking to frozen Stanford validation as public-validation-only. Among the remaining free groups, require at least five eligible independent groups in every class; otherwise stop for review. Allocate these free groups 80%/20% train/public-validation **by group**, stratified by adjudicated priority, seed `20261109`. Within each class sort group IDs, shuffle with one Python `random.Random(seed)` instance using class order Low/Moderate/High, then assign `floor(0.8*g)` groups to training and the rest to validation. Add the forced-validation groups afterward and report the actual ratio. This ensures additional train and validation support in all three classes. Counts are determined after relabeling, not inferred from the source's severity histogram. No test group participates.
- Public validation joins the eligible canonical Stanford validation view and the eligible complaints validation groups. Local development remains a separate 90-case selection set, not pooled into an accuracy denominator with the much larger public corpus.
- Final 300 cases are one distinct canonical incident per row, no translated copies, augmentations or source paraphrase variants. Gold annotations and exclusions are resolved before freezing it. Actual counts replace targets only through a reviewed protocol amendment before any training.

Prepared count contract: `N_real_train = N_eligible_canonical_Stanford_train + N_eligible_complaints_train`. Class counts are `n_L, n_M, n_H` on that real pool; these quantities are deliberately not invented today. All variants use the exact same real-data hashes and validation sets.

## 5. Three variants, no open-ended search

| Variant | Real training data | Loss/balancing | Additional data | Primary comparison |
| --- | --- | --- | --- | --- |
| **A: public combination** | Common frozen real pool above | Standard unweighted cross-entropy; uniform shuffle, no replacement | None | Basic combined-data learner. |
| **B: tempered class weighting** | Identical to A | Square-root inverse-frequency class weights, no resampling | None | B versus A isolates the specified loss weighting. |
| **C: controlled paraphrases** | Identical to A | Standard unweighted cross-entropy; no weighted sampler or class weights | At most 200 additional Moderate and 200 High examples | C versus A tests limited augmentation; not weighting plus augmentation. |

The frozen v1 model is a descriptive reference, not a fourth tunable candidate. Changing data and canonicalization means A-versus-v1 is not a causal estimate of the effect of adding complaints alone. No extra Stanford-only v2 run is included in this first three-variant budget. C-versus-B also cannot isolate a single mechanism; the interpretable ablations are each versus A.

### B: exact class weights

Use **real training counts only**, after group filtering/canonicalization:

```text
N = n_L + n_M + n_H
q_c = sqrt(N / (3 * n_c))
Z = sum((n_c / N) * q_c for c in [L, M, H])
w_c = q_c / Z
```

All classes must have positive support. This makes the training-frequency-weighted mean weight one. Weighted per-example losses are summed and divided by the actual accumulated batch record count. Do not calculate weights from validation, old test, UPenn, local final, or the source's pre-filter histogram. No focal loss, SMOTE, undersampling, weighted sampler or inverse-frequency exponent sweep is included. Square root is a fixed proposed choice, not a claim of superiority.

### C: exact augmentation budget and review

For class `c` in Moderate/High, set `a_c = min(200, n_c, max(0, n_L - n_c))`; add no Low paraphrases. These are maximum accepted additions, not a target that permits lowering review standards. If a class is not smaller than Low, its budget is zero. Select at most `a_c` distinct real training parents by ascending `SHA256("20261110|" + parent_example_id)`.

One qualified human writes **one** paraphrase per selected parent, without model outputs or protected examples. A second qualified human independently assigns the proposed paraphrase's priority and checks it against the parent's meaning. Accept only if it matches the parent's assigned priority and preserves academic impact, deadline/time context, negation, actor, modality and escalation. Reject added facts, changed deadlines, exaggerated distress and unsupported safety content. No LLM, translation engine, automatic labeler or unreviewed synonym replacement is used in protocol 1.

Run the fixed exact/normalized/near-duplicate/provenance checks against validation and all protected test cohorts, including the custodian's final texts. An exact/normalized duplicate of a training original is rejected as no new text; a paraphrase of its own training parent is expected, remains in the same leakage group and is not independent evidence. A link to a protected cohort causes rejection and review of the original parent group. Resolve such groups before freezing the common real pool and variants; do not let variants acquire different real-data membership.

No replacement attempt for rejected paraphrases; no extra parents to fill rejected slots. A newly discovered parent/holdout relationship invalidates provisional preparation: stop for group-audit review before freezing any variant, rather than silently changing parent selection or real membership. Report generated/accepted/rejected counts and reasons. If no valid additions survive, C is skipped as infeasible, not reported as a distinct augmentation experiment. If only a small number survive, report that count and the limited strength of the intervention. Freeze all accepted text, reviews, parent IDs and counts before any full training. The maximum is 400 additional rows across independent parents; the final number is unknown. C has slightly more optimizer steps at two epochs, so any effect includes that exposure difference; report its steps/time rather than claiming a matched-compute experiment.

## 6. Fixed learner, resources and validation selection

Proposed settings preserve the existing small-GPU architecture, not its trained parameters:

| Setting | Fixed proposal |
| --- | --- |
| Base | `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`; verified local safetensors/tokenizer read-only. |
| Trainable components | New LoRA on `query`/`value`: rank 8, alpha 16, dropout 0.1, bias `none`; new three-class classifier head saved with adapter. Encoder weights frozen. |
| Sequence/decision | Max length 256; right truncation; dynamic padding to multiple of eight; fixed three-class argmax, no threshold calibration. |
| Optimizer | AdamW; learning rate `2e-4`; weight decay `0.01`; clip gradient norm at 1.0. |
| Schedule | Two epochs per variant; linear decay, 10% warmup of planned optimizer updates. No early stopping or LR/epoch sweep. |
| Batching | Batch 8, gradient accumulation 2, effective batch 16 except final partial group. Uniform shuffle each epoch with `20261109 + epoch`; no weighted sampling. |
| Seeds | Preparation/training `20261109`; augmentation-parent ordering `20261110`; uncertainty resampling `20261111`. Same initial training seed for A/B/C. |
| Execution | Existing isolated dependency versions inspected first; CUDA fp16/GradScaler and non-reentrant activation checkpointing where supported. Record actual package versions, device, skipped updates and nondeterminism. |
| Hardware fallback | Training-only smoke/capacity probe may lower micro-batch from 8 to 4, 2 or 1 while increasing accumulation to keep 16, before any full variant. Freeze one common setting for all candidates. If no feasible configuration, stop; do not silently change architecture or sequence length. |

No packages or weights are installed/loaded now. Planned tokenizer analysis uses only real training text to describe the fixed 256-token choice; all cohorts later report full token lengths/truncation. If that analysis motivates a different length, amend/freeze the protocol before full training rather than choosing it from final-test text or results.

**Primary selection metric:** Macro-F1 on the separate 90-case local-development cohort. Public validation is diagnostic and a predeclared tie-break, not pooled with local data. After each epoch, evaluate both fixed validation cohorts. Select the best epoch/variant lexicographically by:

1. Greater local-development Macro-F1.
2. Greater local-development High recall.
3. Greater local-development High precision.
4. Greater public-validation Macro-F1.
5. Simpler variant order A, then B, then C.
6. Earlier epoch.

Treat metric differences at most `1e-12` as ties at each numeric comparison. No Stanford-test, UPenn or local-final score participates, and satisfying a 90% validation number is not an additional selection rule. At most six epoch checkpoints are compared across three variants. Do not retrain the selected model on train-plus-validation before final evaluation; select its existing checkpoint bytes. This is a one-seed pilot, not a variance or optimizer study.

## 7. Final-test strategy and exact claims

### Primary final test

The new 300-case `local-final` corpus is the sole primary untouched final test in protocol 1. Its independent annotation, authorship/incident separation, leakage screening, quotas, hashes and custody must be accepted **before training**. The custody review is an attestation with technical access controls; it cannot prove independence automatically.

After checkpoint selection, persist a selection manifest and final-evaluation authorization binding: protocol hash, real/augmented/validation/final artifact hashes, source/rights and labeling-review versions, selected checkpoint hash, full frozen inference settings and planned comparison models/cohorts. Only then unseal the final evaluator. Evaluate the **selected v2 model once** on this test. Also evaluate the existing frozen v1 reference once on the same final cohort as a preregistered paired comparison, saving every new artifact only in v2 storage. Do not write to or revise v1 evidence.

### Secondary historical comparisons

Evaluate the selected v2 checkpoint once on the unchanged Stanford test and fully protected UPenn external cohort, after the same freeze. Label those reports **previously exposed benchmark comparisons**, not unseen confirmatory evidence. Reuse stored v1 predictions/metrics for their historical reference; do not run every v2 candidate or rerun v1 on the old cohorts. No benchmark is added to training. Report source-specific results separately; do not merge denominators to advertise a larger final test.

### Metrics and pass/fail

For every cohort/model evaluated report accuracy, balanced accuracy, Macro-F1, macro precision/recall, weighted F1, per-class precision/recall/F1/support, confusion matrix, prediction distribution and truncation. Confusion rows are actual and columns predicted, order Low/Moderate/High. Include language-style support and metrics on the primary final test; sparse cells are descriptive, not validated population language performance. Inspect High false positives/negatives explicitly.

Use unrounded values to evaluate separately:

- **A:** overall accuracy `>= 0.90`.
- **B-Low:** Low recall `>= 0.90`.
- **B-Moderate:** Moderate recall `>= 0.90`.
- **B-High:** High recall `>= 0.90`.
- **B overall:** all three recall criteria pass.

For the proposed 300-case balanced final test, A means at least 270 correct; B means at least 90 of each class's 100 correct. Accuracy and balanced accuracy happen to coincide under these equal supports, but B is still stronger: recalls 100%, 100%, 70% give 90% accuracy and fail B. A missing class means B cannot be established, not that an undefined recall passes.

Report 95% Wilson intervals for accuracy and each recall, plus 2,000 fixed-seed class-stratified incident-group bootstrap replicates for Macro-F1 and the paired v2-minus-v1 difference (both predictions retained together per sampled concern). For this test one row represents one distinct incident group. These intervals condition on the collected incident units; shared author/team style may add dependence, so they do not quantify all uncertainty about the population or annotation process. Report point-estimate threshold results separately from intervals; 90/100 observed recall is not proof that population recall is at least 90%. With quota selection and fictional examples, even passing A/B is limited to this collected benchmark. It does not establish real-world prevalence, UCLM deployment accuracy or counseling/safety-risk accuracy.

If selected v2 fails any criterion or underperforms v1, record that outcome without switching to another v2 variant based on the test. A later correction/tuning cycle requires a new protocol and fresh confirmatory evidence. Interrupted evaluation requires review of saved markers and completed predictions, not an automatic rerun. No final-test driven edits, threshold changes, additional augmentation or dataset replacement.

## 8. Proposed execution sequence and review gates

| Step | Future action | Required output / stop condition |
| --- | --- | --- |
| 0 | Review this design | Approve sources, human labeling/custody plan, 90/300 targets, canonicalization, variants, metrics and resource limit. No execution approval is inferred today. |
| 1 | Resolve public-source rights/provenance | Pin files/licenses; verify complaints group semantics and source annotation provenance. Stop if combined-data eligibility is unmet. |
| 2 | Author/independently annotate local cohorts and relabel eligible complaints | Human decisions, disagreements/adjudication, privacy and scope evidence; no model predictions. Existing local-validation remains untouched. |
| 3 | Audit full candidate pool and related groups | Fixed screening, source-test group exclusion, conflict quarantine, custodian final-overlap checks, source/class/language counts. Stop on unresolved overlap or quota failure. |
| 4 | Derive canonical real train/validation views and C paraphrases | Same real pool for A/B/C; training-only accepted augmentation; fixed seed, all counts/hashes and exclusion reports. No training yet. |
| 5 | Freeze datasets and final custody; review preparation | Source rights/annotation acceptance, sealed final manifest, dataset manifest and no-leakage checks. Obtain explicit authorization before smoke/full training. |
| 6 | Run isolated training-only smoke and capacity checks | Verify tokenizer, three labels, forward/backward, checkpoint reload, metric plumbing and no application/network/DB access; freeze common batching/environment. Synthetic tests validate boundaries; no final data used. |
| 7 | Train A, B and feasible C fresh, two epochs each | Save histories/checkpoints and fixed validation metrics; no final or historical-test inference. A failed variant is recorded, not replaced by a new hyperparameter search. |
| 8 | Select by the declared validation ordering | Persist selected checkpoint/manifest hashes and exact settings. Freeze before any final evaluation authorization. |
| 9 | One authorized final evaluation phase | Selected v2 on new final and two historical cohorts; frozen v1 on new final only. Save immutable predictions, metrics, confusion matrices and A/B decisions in v2 storage. |
| 10 | Human review and stop | Report all counts/exclusions, settings, selection, uncertainty, failures and generalization limits. No application integration or further tuning. |

Future lightweight contract tests must cover original half-point mapping, source-label preservation, source-test/paraphrase exclusion, transitive grouping, conflict quarantine, canonicalization, reproducible allocation, train-only weight derivation, augmentation parent/split rules, frozen selection before evaluation, metrics/A-versus-B distinction and no production/database dependencies. They are requirements for a later implementation, not tests added or run now.

## 9. Current delivery and preservation

The only addition in this Stage 2 task is this design document. No directories shown in the proposed payload/vault trees have been provisioned by this task. Stage 1 findings remain findings as of their audit; no new dataset availability or rights verification is claimed here.

Before/after SHA-256 verification covers 158 existing source, audit, prepared-data, local-validation, checkpoint, manifest, report and evaluation files, including the Stage 1 audit. No protected file is changed. This is a scoped preservation inventory, not a whole-workspace/database checksum. All operational preparation, labeling, augmentation, model loading, smoke runs, training, final testing and integration remain unperformed and pending review.
