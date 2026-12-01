# Phase 2 calibration review

This isolated research stage prepares a new 90-case fictional calibration cohort for human review. It does not run Qwen, evaluate DEV60, train a model or integrate an application feature.

The design targets 30 proposed Low, 30 Moderate and 30 High concerns, with 30 English, 30 Cebuano-English and 30 Taglish concerns. Each proposed priority/language cell contains ten cases. These are drafting targets, not human ground truth. Preserve reviewers' final judgments even if the accepted distribution changes.

The review workbook and candidate JSONL remain under ignored `.tmp/priority-model-v2/phase2-hybrid/`. The workbook opens on the human review sheet. AI-proposed labels and rationales are on a separate visible sheet. Human labels, escalation judgments, reviewer identity, review date, rationale and novelty confirmation start blank. Every review status starts Pending.

## Human approval gate

Every retained case requires an explicit human final label of Low, Moderate or High, an explicit approval status, human escalation decision, reviewer alias, review date, rationale and source-family novelty/exclusion confirmation. Blank or partial rows remain pending. Approved status alone is insufficient. Excluded or revised cases must be resolved before claiming a complete approved 90-case cohort. Do not infer human labels from AI proposals or formulas.

Reviewers should label from the concern text and Rubric v2.1 before consulting the proposal sheet. Review English/Cebuano-English/Taglish naturalness and scenario identity. Flag copied situations, translated variants of existing cases, insufficient evidence, ambiguous boundaries and unnatural wording. Record corrections explicitly. Freeze a reviewed cohort and its provenance before any inference. Do not replace labels with model outputs.

## Origin qualification

The draft concerns are newly authored fictional material for Phase 2, not retrieved or transformed from existing records. The authoring assistant has prior DEV60/project context. No DEV60, Stanford, UPenn, FT training record, prior public record or final-test text was opened during this authoring task. Newly written wording and unique IDs do not prove independent generation lineage. Human scenario-family novelty and evaluation-exclusion review is required before acceptance. Broad rubric themes can overlap earlier material even where actual scenarios differ.

Only internal exact/normalized duplicates are checked at this stage. There is no claim of a completed semantic comparison against protected corpora or an origin guarantee. Protected final-test material remains unopened. A verifier responsible for source separation must reject suspicious derivatives without copying or rewriting protected material into this cohort.

## Authorized later method

After explicit human approval, the authorized local model is `qwen3:4b-instruct`, for evidence extraction only. It must not choose a priority class. Each true boolean must be accompanied by a concise exact excerpt from the concern. The authorized deterministic specification is preserved in `rule-specification.json`; it is not a production rule change. No extraction prompt, model inference or calibration evaluation is run before the human gate passes.

High requires meaningful current academic impact plus at least one of the six specified High indicators. Otherwise current impact gives Moderate; otherwise Low. Possible Urgent independently requires both imminent consequence and an active critical required-action block. Routine/minor fields are descriptive evidence and do not override this explicit rule order. Conflicting evidence should be reported rather than silently edited.

Calibration is development data, not an untouched final test. Synthetic composition, balanced class design, authoring context and guided human review limit generalization claims. A target cannot be claimed before complete frozen predictions are scored against approved human labels. No DEV60 tuning or inference, final testing or application integration is authorized at this stage.
