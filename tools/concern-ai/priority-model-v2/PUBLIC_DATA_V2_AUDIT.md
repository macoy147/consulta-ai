# Priority Model v2: public-data eligibility audit

Audit date: November 9, 2026 (Asia/Manila). Status: **Stage 1 complete; no new dataset admitted to training; no training or final evaluation performed.**

The experimental task remains text-based faculty attention priority: **0 = Low, 1 = Moderate, 2 = High**. Urgent is a separate human-reviewed escalation state, never a fourth model class. Public forum actionability is a research proxy; it does not establish CONSULTA.AI/UCLM, counseling, clinical or safety-risk accuracy.

## Decision

There is **no verified, immediately incorporable additional three-class training corpus** in this audit. The University Students Complaints release has an explicit public license and downloadable files, but needs human relabeling, scope/privacy review and paraphrase-group auditing. UNITE and the Indian MOOC study are credible research leads whose actual urgency-data releases and reuse terms were not verified. Other educational labels examined do not supply priority ground truth.

The existing Stanford training partition is the available research starting point, subject to the dataset-rights qualification below. UPenn is currently evaluation evidence, not unused additional training data. No combination, augmentation quantity, balancing method, new split, final-test cohort or v2 configuration is selected here. Stage 2 remains pending review.

## 1. Preserved baseline and inspected evidence

The existing area `../priority-experiment/` is historical evidence and remains unchanged, including its `local-validation/` and `demo/` subdirectories. There is no sibling `tools/concern-ai/local-validation/` in this checkout.

The selected v1 baseline is `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`, plus the standard-cross-entropy LoRA adapter/classifier, epoch 2, at `.tmp/priority-model-experiment/baseline/best-checkpoint/`. Adapter SHA-256: `293c824fd51146b3a57757ec6272082446383ab787a573fcb75e2793ce915047`. Its max length is 256 and decisions use fixed argmax. Selection used validation Macro-F1; it is not an integrated application priority model.

Local sources inspected, with line anchors at audit time:

- [Preparation implementation](../priority-experiment/prepare.py): mapping lines 20–36, conflict filtering 67–89, grouped splitting 92–140, historical external protection 143–173.
- [All-split external protection](../priority-experiment/protect_external.py): lines 29–93.
- [Training implementation](../priority-experiment/train_priority.py): prepared input loading 84–98, training/selection 317–403, final evaluation 407–428.
- [Training report](../priority-experiment/TRAINING_REPORT.md), [preparation report](../priority-experiment/PREPARATION_REPORT.md), and ignored source/preparation/training/selection/final-metrics manifests.
- [Local-validation plan](../priority-experiment/local-validation/PLAN.md), [labeling guide](../priority-experiment/local-validation/LABELING_GUIDE.md), [reference](../priority-experiment/local-validation/frozen-baseline.json), and [validator](../priority-experiment/local-validation/validate.py), especially lines 138–187 and 276–319.
- [Application concern handoff](../../../docs/CONCERN_AI_HANDOFF.md) and [AI roadmap](../../../docs/AI_MODEL_ROADMAP.md) describe the older category/sentiment application workflow, not the isolated trained priority classifier. Those documents were read, not updated.

Actual data/model paths below are workspace-root-relative; no corpus or model payload belongs in this new source directory. Any future authorized v2 payloads would use separate ignored `.tmp/priority-model-v2/` storage. Root `.gitignore:41` already ignores `/.tmp/`; this audit creates no such payload directory.

## 2. Existing datasets, roles and mappings

### Provenance and current populations

The local source manifest pins `pcla-code/forum-posts-urgency` revision `ebf3695f01d2dec197253eb89499f4835bb7d0fa`. Raw data remains under `.tmp/priority-dataset/`; prepared artifacts remain under `.tmp/priority-dataset-prepared/`.

| Raw file | Source identifier | Posts | SHA-256 |
| --- | --- | ---: | --- |
| `Stanford.csv` | `stanford_2014` | 29,604 | `31e8885939604a20cd0a903d1e5ebca811b850530b8e9ed5169e1936628142f2` |
| `All_Courses_REDACTED_CODED.csv` | `upenn_2023` | 3,503 | `403301d079abcea1acc318b7a63f766658350dbc0e85eead79f7befc65aa48c3` |

One wholly whitespace UPenn physical record is separately accounted for in preparation evidence, not counted as an additional post. Raw Stanford mapping yields Low 21,806 / Moderate 5,313 / High 2,485. Conflict exclusion removes 281 records: 262 / 16 / 3. Clean Stanford is 29,323: 21,544 / 5,297 / 2,482.

| Current artifact | Role in CONSULTA.AI v1 | Low | Moderate | High | Total |
| --- | --- | ---: | ---: | ---: | ---: |
| `stanford.train.csv` | Training only | 17,235 | 4,237 | 1,986 | 23,458 |
| `stanford.validation.csv` | Epoch/variant selection | 2,155 | 530 | 248 | 2,933 |
| `stanford.test.csv` | Final held-out benchmark, already evaluated | 2,154 | 530 | 248 | 2,932 |
| `upenn.external-evaluation.csv` | External benchmark, already evaluated | 2,825 | 621 | 50 | 3,496 |

These are CONSULTA.AI experiment roles. They differ from the original 2023 study's UPenn-training/Stanford-test roles; copying a publication's role names would misdescribe this checkout.

| Frozen prepared artifact | SHA-256 |
| --- | --- |
| `stanford.train.csv` | `59a33050f40b67f9d081402eea499872c474058a18f257c332c36cc199761dc0` |
| `stanford.validation.csv` | `d5230ec0381758e1bf68441ad2bfbaaa925f7b64891da71f3c079e6ce08736e2` |
| `stanford.test.csv` | `080a67705d4e7392204dcddf5161e0d7fca293732d713c5983c0f88a1e2ae61c` |
| `upenn.external-evaluation.csv` | `aaa96d862246f2b810cce4a42f4fdb91f31bf49b9b4e93488632e37272ca8711` |

### Exact operational mapping

| Dataset | Low | Moderate | High |
| --- | --- | --- | --- |
| Stanford | `1.0 <= u <= 3.0` | `3.0 < u <= 5.0` | `5.0 < u <= 7.0` |
| UPenn | 1, 2, 3 | 4, 5 | 6, 7 |

Stanford accepts all 13 half-step values from 1 through 7; no rounding occurs. In particular, 3.5 maps to Moderate and 5.5 to High. This is the approved CONSULTA.AI operational rule, preserving ordinal ordering and reproducing the reported raw three-class totals; it is **not** attributed to an explicit Stanford-author half-point boundary specification. Original cell strings and exact decimal values remain in derived records.

The source construct concerns response actionability. Its seven anchors can be paraphrased as: 1 no need to read; 2 optional non-actionable reading; 3 potentially interesting but non-actionable; 4 optional response; 5 a response is useful and a teaching assistant may suffice; 6 instructor response is advisable; 7 instructor response is necessary. Human coding and valid Stanford half-points are documented in [Švábenský et al. (2023), sections 3.3 and 3.6](https://educationaldatamining.org/EDM2023/proceedings/2023.EDM-short-papers.29/2023.EDM-short-papers.29.pdf).

The local human guide instead operationalizes Low as routine faculty attention, Moderate as timely attention for affected academic progress/participation, and High as prompt attention for serious, escalating or highly time-sensitive concerns. Alignment between those meanings and public actionability labels remains an external-validity question. A source's phrase “extremely urgent” does not add an emergency/escalation class to this model.

## 3. Duplicate and overlap protections already implemented

- Group identity is exact decoded `post_text` equality and SHA-256 of its UTF-8 bytes. There is no case, whitespace, line-ending or Unicode normalization. Hash inconsistency/collision causes refusal.
- Stanford excludes the whole group when original numeric labels **or** mapped classes disagree: 65 groups / 281 records, including six groups whose mapped classes disagree. No voting or relabeling resolves them. Original-label conflicts within one mapped class are also excluded.
- Consistent Stanford duplicates remain: 147 groups / 410 records, 263 excess copies. Every retained group stays in one split; all such groups landed in training. Validation and test contain unique exact texts.
- Splits use seed `20261101`, per-class 80/10/10 largest-remainder row targets, hash sorting, seeded shuffling, stable largest-group-first ordering and assignment to the largest remaining row deficit. This is row-weighted grouping, not uniform random sampling of groups.
- Nine raw cross-source shared texts were identified. Current UPenn protection excludes five records matching any clean Stanford split plus two records from an UPenn original-label conflict group: seven exclusions, leaving 3,496. The final cleanup removed UPenn record 973, which matched Stanford test record 22,504, without changing Stanford split bytes. Four shared groups occur only in excluded Stanford conflicts and do not occur in clean Stanford splits.
- UPenn retains five consistent duplicate pairs: 10 records / five unique texts. These do not cross sources but slightly reweight its row-level metrics.
- `prepare.py` retains the historical train/validation-only exclusion policy. `protect_external.py` supplies current all-split protection, and final evaluation refuses any UPenn/Stanford split overlap. Re-running only historical preparation would not reproduce the final protected cohort; no preparation command was run here.
- `local-validation/validate.py` checks exact overlap against all four pinned cohorts and refuses changed references. Its header-only corpus is evaluation-only; approval flags remain false. It supplies no additional training examples.

A read-only recount during this audit verified current cohort counts, all four artifact hashes, all 14 model/reference file hashes and zero pairwise exact-text/hash intersections across the four cohorts. Near-duplicate, paraphrase, translation, shared-student, thread, course and temporal isolation are **not** established by those checks. Public mirrors and differently processed copies are not new independent datasets.

## 4. Evaluation evidence that training reuse would invalidate

| Proposed reuse | Consequence for a future v2 claim |
| --- | --- |
| Move Stanford validation into training | It cannot select or validate the resulting model; a separate validation partition would be required. |
| Train on Stanford test, including its paraphrases/translations | That cohort cannot remain a held-out test for v2. |
| Add current UPenn external records to training | UPenn ceases to be an external evaluation of that v2 model, even if its filename is unchanged. |
| Tune weights, augmentation amounts, checkpoints or thresholds using either old final benchmark | The inspected cohort becomes development evidence, not an untouched confirmatory test. |
| Train on future local-validation labels | Breaches the current evaluation-only plan and invalidates independence for that trained model. No such reuse is authorized. |
| Pool new source “test” files into training | Their original test role is surrendered for v2; source split names do not preserve independence. |

Historical v1 results remain valid descriptions of the frozen v1 experiment if preserved; they do not become results of a new trained model. Both v1 final benchmarks have already been inspected and motivate v2, so they are not genuinely unseen confirmatory tests for this new research cycle. They can be identified as previously exposed comparison benchmarks, with that limitation disclosed. No untouched v2 final test is designated or created in Stage 1. A reviewed independent final-test protocol is still needed before any training/augmentation decisions.

## 5. Public candidate eligibility records

Recommendation meanings: **USE** is restricted to the stated role and eligibility conditions; **USE WITH RELABELING** requires new human priority annotation before supervised use; **AUXILIARY ONLY** supplies no priority ground truth; **REJECT** excludes the current release from the v2 training pool. An unresolved access/license gate overrides semantic suitability. Counts for new candidates are publisher-reported, not independently recounted: no new dataset payloads were downloaded.

### A. Stanford MOOCPosts — USE, existing training/development pool only, subject to rights confirmation

- **Citation/domain/language/count:** Agrawal and Paepcke (2014), Stanford MOOCPosts; English MOOC discussions; 29,604 raw posts in the pinned local copy, with current roles above.
- **Location:** existing [Stanford.csv](https://github.com/pcla-code/forum-posts-urgency/blob/main/Stanford.csv); the original archive is linked by that repository. This is the same source, not additional data.
- **Terms:** the original access page/archive terms could not be inspected successfully. A [research-author distribution](https://github.com/lsha49/LL_EDU_FORUM_CLASSIFIERS) explicitly describes research-purpose use. This supports a research-use lead, not a verified original-owner blanket redistribution/augmentation license. The [urgency repository README](https://github.com/pcla-code/forum-posts-urgency) describes its MIT license as applying to Python code; do not infer that it licenses every dataset.
- **Labels/humans/compatibility:** human-rated 1–7 response urgency, including published half-points; definitions and adopted mapping above. Direct reuse of that mapping is defensible only as the existing actionability proxy, not proof of local priority semantics.
- **Duplicate/paraphrase risk:** exact conflicts/copies already documented; other mirrors, binary versions and course subsets can overlap. Near duplicates remain unaudited.
- **Eligibility:** retain current training/validation boundaries. Test records are not additional training data. Resolve dataset-specific reuse conditions before a new training run; frozen historical evidence stays unchanged.

### B. UPenn educational urgency — USE, protected external benchmark only; not additional training

- **Citation/domain/language/count:** Švábenský et al. (2023); English posts from nine UPenn MOOCs; 3,503 raw / 3,496 protected external records locally.
- **Location:** [All_Courses_REDACTED_CODED.csv](https://github.com/pcla-code/forum-posts-urgency/blob/main/All_Courses_REDACTED_CODED.csv). Per-course/coder files in that repository are components of this corpus, not independent additions.
- **Terms:** research data is publicly distributed, but the [README](https://github.com/pcla-code/forum-posts-urgency) explicitly scopes MIT to Python code. A separate dataset license covering new reuse/derivatives was not verified. Publication availability is not a substitute for data terms.
- **Labels/humans/compatibility:** manually coded ordinal response urgency, integers 1–7; see [the study's labeling protocol](https://educationaldatamining.org/EDM2023/proceedings/2023.EDM-short-papers.29/2023.EDM-short-papers.29.pdf), sections 3.3/3.6. Existing integer mapping is technically consistent with its actionability construct, while local validity remains unmeasured.
- **Duplicate/paraphrase risk:** nine known shared raw text groups, retained internal pairs and possible near duplicates; per-course and anonymization variants can reproduce existing examples.
- **Eligibility:** preserve the current benchmark. Moving any of it into v2 training requires explicit surrender of its external role and an independent evaluation source, as well as verified reuse terms. No such move occurred.

### C. University Students Complaints — USE WITH RELABELING, conditional

**Citation/location:** Md. Al Amin (2026), [author dataset card and files](https://huggingface.co/datasets/alaminxpro/university-students-complaints/tree/main); observed README revision prefix `ce141f8`, not a fully pinned ingestion snapshot. Download locations are the listed `train.csv`, `test.csv` and original XLSX. **Terms:** publisher declares CC BY 4.0; retain attribution, license and modification provenance. **Count/language/domain:** reported 332 English university complaints; train 273/test 59, 186 complaint groups. **Labels:** Low 27, Medium 99, High 98, Urgent 108; category/department/aspect labels are separate. The card names severity levels but supplies no operational boundary rubric or annotator/agreement/augmentation provenance sufficient to verify human priority ground truth. **Compatibility:** related student concerns, but institutional complaint severity is not established as faculty-response priority. Direct mapping, including Medium→Moderate, is not defensible yet. **Risk:** `Complaint_Group_ID` explicitly links paraphrases; cross-split group isolation is unverified, and XLSX/CSV/mirrors may repeat records. **Conditions:** human relabeling under the CONSULTA.AI rubric, privacy/scope review, provenance clarification and group/overlap audit. Source Urgent records need separate scope review; never automatically collapse them into High. No usable priority-training count is established.

### D. UNITE / FutureLearn urgency — REJECT for current inclusion; access and three-class evidence unresolved

**Citation:** Alrajhi et al., [Solving the imbalanced data issue](https://doi.org/10.1007/s11257-023-09381-y), online 2023, journal volume 2024, section 3.1.1. **Domain/language/count:** English FutureLearn Big Data discussions; 8,263 raw comments, 5,786 valid annotated comments, 4,622 selected UNITE comments (4,292 non-urgent / 330 urgent). **Humans/labels:** four expert annotators used 1–7 urgency; the released-in-study task collapses 1–3 versus 4–7 into binary response need. Reported initial agreement was low (alpha 0.33). **Location/terms:** the paper and institutional publication record are accessible; no actual downloadable urgency-data package or dataset-specific reuse license was verified. The paper describes future availability after ethical cleansing; article open access does not establish corpus access rights. **Compatibility:** related construct, but binary urgent combines prospective Moderate and High; it cannot be reversed into three classes. Original ordinal annotations, if legitimately obtained, would need separate label/provenance review. **Risk:** comments from one course, related threads and augmented variants; current sample overlap cannot be measured without data. No data request, scraping or permission acceptance occurred.

The [2026 CLARIN UNITE corpus](https://dspace-clarin-it.ilc.cnr.it/items/666e14cc-8e93-4922-ad00-a124d8fe84de/full) is a different English learner/chatbot corpus, not this urgency dataset. Its downloadable files/license must not be used as evidence that FutureLearn UNITE is available.

### E. Indian MOOC urgency (2026) — REJECT for current inclusion; no verified dataset release/terms

**Citation:** Shreya Singhal, [Cross-Context Urgency Detection in MOOC Forums](https://educationaldatamining.org/edm2026/proceedings/2026.EDM.short-papers.257/index.html), sections 3.1–3.3 and acknowledgments. **Count/language/domain:** reported 305 English Discourse posts from four Indian MOOC courses, 2024–2025. **Labels/humans:** two coders, adjudicated 1–7 response urgency, weighted kappa 0.7308; three reported actionability counts 78 / 134 / 93 correspond to bands 1–3 / 4–5 / 6–7. **Compatibility:** shared urgency anchors make those integer bands a plausible actionability mapping, not independently validated CONSULTA.AI priorities. **Location/terms:** publication accessible; no dataset download or explicit data license was located. The acknowledgment records permission granted to the study's author, not this project. The article's CC BY-NC-ND notice is not a dataset release. **Risk:** course/thread dependence, cross-corpus overlap and any redaction/synthetic variants remain unmeasured. Do not scrape the degree forum or infer permission from the published study. No records are eligible until an actual authorized release and terms are verified.

### F. NLPC-UOM student feedback — AUXILIARY ONLY; no priority labels

**Citation/location:** Herath et al. (2022), [Dataset and Baseline for Automatic Student Feedback Analysis](https://aclanthology.org/2022.lrec-1.219/); [author dataset files/card](https://huggingface.co/datasets/NLPC-UOM/Student_feedback_analysis_dataset). **Terms/count/language/domain:** README reports MIT, 3,000 annotated English university feedback texts; the resource includes XMI/XML and derived annotation/task files. **Labels/humans:** human annotations cover aspects, opinion spans and sentiment, including document-level Positive/Neutral/Negative; these describe polarity, not response urgency. **Compatibility/direct mapping:** Negative is not High and Neutral is not Moderate; no three-class priority mapping is supported. It could supply separately reviewed domain material or a future human-relabeling source, not ready priority supervision. **Risk:** annotator exports, sentence/aspect reconstructions and derived TSVs can repeat one original feedback document; the general HF viewer reports incompatible schemas. Neither viewer rows nor every exported span should be counted as independent concerns. Original document grouping and a dedicated extraction audit would be necessary before any separate authorized use. No sentiment model or sentiment evaluation was changed.

### G. Moodle-Content — REJECT for direct priority training

**Citation:** Sha et al. (2021), [Which Hammer should I Use?](https://educationaldatamining.org/EDM2021/virtual/static/pdf/EDM21_paper_28.pdf), section 3.1. **Count/domain/language:** 3,703 Monash coursework forum posts; English examples, but release-wide language metadata not independently verified. **Labels/humans:** content-relevant 2,339 / content-irrelevant 1,364; junior teaching staff labels reviewed by two senior staff. These indicate relation to taught knowledge/skills, not priority. **Location/terms:** the [author code repository](https://github.com/lsha49/LL_EDU_FORUM_CLASSIFIERS) supplies a Stanford archive, not a verified Moodle-Content release/license; actual Moodle data access remains unresolved. **Compatibility/direct mapping:** neither relevance label determines Low/Moderate/High; no direct mapping. **Risk:** same-thread/course dependence and paraphrase overlap unmeasured. Its educational topic and binary labels do not make it urgency supervision. No Moodle records were acquired.

## 6. Eligibility gates for review, not an executed experiment design

Before incorporating any additional material, a separate reviewed v2 preparation stage would have to establish:

1. A legitimate dataset-level license/access grant covering the intended research use and derivatives; record exact version, file hashes, citation, conditions and source URL. No access agreements are accepted or author messages sent by this audit.
2. A documented semantic crosswalk supported by definitions and examples, or independent human relabeling with disagreement/adjudication records. Keep original labels. Unknown annotation authorship is not silently upgraded to human ground truth.
3. Scope/privacy checks: text-only input; no identity/demographic/routing metadata as predictors; out-of-scope escalation records handled separately. Public availability does not establish absence of identifiers or local relevance.
4. One cross-source leakage audit using exact text hashes, normalized-text screening and reviewed paraphrase/translation/incident relationships. Where related records are identified, their connected group stays wholly in one partition. Preserve source group IDs; qualify any missing student/thread/course grouping.
5. Independent validation and an untouched final-test plan, with role/hash manifests frozen before fitting or augmentation. Existing v1 benchmark exposure and any surrendered source-test role must be explicit. No test-based adjustment of weights, augmentation amount, max length, checkpoint or thresholds.
6. Any later synthetic/augmented samples remain training-only and inherit a training parent's group. Record parent/source IDs, method, generator/version/seed/prompt where applicable and human semantic review. Reject additions that alter academic impact, deadline, escalation or negation. Screen against validation/test via predeclared non-label-based overlap controls; report removals without performance-driven retries. Never generate training examples from evaluation concerns.

These are acceptance conditions for a later proposal, not permission to populate the existing evaluation-only local-validation framework or to run Stage 2. Training-only class statistics would determine weights/sampling; augmentation does not create independent human annotations or prove a performance gain.

## 7. Required eventual evaluation contract and 90% criteria

No v2 scores exist. A future selected model must be fixed using validation metrics first, then evaluated once on its designated untouched final test. Report test identity/hash, original class supports, accuracy, balanced accuracy, Macro-F1, precision/recall/F1 for every class and an actual-row/predicted-column confusion matrix in Low/Moderate/High order. Prediction distribution, source/language strata, uncertainty and limitations should remain visible. Do not rebalance or augment evaluation rows to improve reported scores.

For three supported classes, balanced accuracy is `(recall_Low + recall_Moderate + recall_High) / 3`; accuracy is the support-weighted mean recall. Macro-F1 is the unweighted mean of the three class F1 scores. Report A and B separately using unrounded values:

- **A:** `accuracy >= 0.90`.
- **B:** `recall_Low >= 0.90 AND recall_Moderate >= 0.90 AND recall_High >= 0.90`, with an individual pass/fail for each recall.

High overall accuracy does not imply B. Balanced accuracy of 90% also does not guarantee every recall is 90%. If a class lacks support, its recall criterion is not established. With all classes supported, B mathematically implies A, but A does not imply B. Neither criterion establishes clinical or institutional validity.

For context only, saved v1 results are summarized below without running inference. Balanced accuracy equals the existing stored Macro-Recall; this identity requires no new test pass. Values displayed are rounded percentages, and decisions use the saved full precision.

| Historical v1 cohort | Accuracy | Balanced accuracy | Macro-F1 | Low recall | Moderate recall | High recall | A | B |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | --- | --- |
| Stanford test, N=2,932 | 84.242838% | 67.626486% | 69.412502% | 95.125348% | 54.528302% | 53.225806% | FAIL | FAIL (Low passes; Moderate/High fail) |
| UPenn external, N=3,496 | 75.400458% | 49.476532% | 45.460875% | 82.442478% | 47.987118% | 18.000000% | FAIL | FAIL (all three fail) |

Sources: existing `.tmp/priority-model-experiment/stanford-test.metrics.json` and `upenn-external.metrics.json`. These remain historical baseline results, not v2 or UCLM accuracy claims. Published binary-urgency results from other papers cannot demonstrate this experiment's three-class criteria.

## 8. Audit evidence and stop boundary

Only this document is added, under the separate `tools/concern-ai/priority-model-v2/` area. Evidence gathering used read-only source/manifest inspection, standard-library hashing/CSV recounts, and public publisher/author pages. No dependency installation, dataset ingestion, dataset regeneration, augmentation, model inference, training, application startup or database access occurred.

All 157 inventoried existing experiment/prepared-data/local-validation/model/report files are preserved by before/after SHA-256 comparison. The 14 pinned model files and four cohort hashes also match their frozen reference. This inventory excludes environments/caches; it does not assert a whole-workspace or database checksum. The two older application AI documents were included in preservation checks and remain unchanged.

Access limitations: several raw/API/pinned-page requests and the original Stanford access/archive page could not be fetched by the browsing service. Accessible author cards, publication text, file listings and existing pinned local evidence were used instead. New corpus payload hashes, independently parsed row counts, annotator provenance and exact/paraphrase overlap rates were not invented where unavailable. A missing verified release is an audit finding, not proof that no release exists anywhere.

**Stage 1 ends here. Additional public-data incorporation, Stage 2 design, collection/relabeling, new splits, augmentation, training and final evaluation remain pending review.**
