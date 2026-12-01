Proceed with exactly ONE FT-4R experiment:

**FT-4R R1 = FT-2 D3 + frozen deterministic Rubric v2.1 rule overlay**

This is NOT additional neural-network training.

Do not modify D3.

Do not use individual DEV60 concerns to design, phrase, tune, or revise any rule.

The rule system must be created only from the already-established Rubric v2.1 operational definitions.

==================================================
1. BASE MODEL
==================================================

Use the current development champion:

FT-2 D epoch 3

Checkpoint:

`.tmp/priority-model-v2/ft-2/runs/D/epoch-3`

Expected adapter/classifier SHA-256:

`f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`

Class mapping:

0 = Low  
1 = Moderate  
2 = High

Possible Urgent is separate metadata and is NOT a fourth model class.

Verify the exact checkpoint/hash before proceeding.

==================================================
2. PURPOSE
==================================================

R1 tests whether an explicit Rubric v2.1 evidence layer can conservatively correct obvious boundary errors while retaining D3 as the underlying XLM-RoBERTa classifier.

Flow:

`concern_text`
→ D3 Low/Moderate/High prediction
→ frozen Rubric v2.1 evidence checks
→ final Low/Moderate/High
→ separate Possible Urgent flag

No probability threshold tuning is authorized.

==================================================
3. RULE SOURCE RESTRICTION
==================================================

Rules may be derived ONLY from these previously frozen Rubric v2.1 concepts:

LOW:
- routine clarification/planning/scheduling
- minor isolated issue
- optional/enrichment activity
- no meaningful current academic impact
- if no explicit current impact is stated, remain Low

MODERATE:
- a real academic/participation problem is already happening
- current academic impact exists
- problem remains reasonably recoverable
- no explicit substantial accumulation, severe consequence, unresolved escalation or major critical blocker

HIGH:
- substantial academic impact
- repeated/escalating difficulty
- accumulated major consequences
- unresolved difficulty despite prior assistance
- multiple major requirements affected
- explicit risk of failing/progression/completion
- critical required academic process blocked near a consequential deadline

POSSIBLE URGENT:
- separate escalation metadata
- an important consequence is imminent/same-day or next-day
AND
- the student is actively blocked from a critical required action

Do NOT construct rules from:
- individual DEV60 texts
- DEV60 case IDs
- DEV60-specific phrases
- the D3/H3 forensic category wording as templates
- prediction errors from individual evaluation cases
- Stanford validation/test
- UPenn
- future final-test records

The previous forensic report may justify performing this experiment, but it must NOT be used as a phrase/template source.

==================================================
4. FROZEN EVIDENCE FLAGS
==================================================

Before parsing DEV60, implement and freeze these abstract evidence flags.

A. `explicit_no_current_impact`

Evidence must affirmatively indicate that the concern is routine/optional/planning/informational OR that required/current academic work is unaffected.

Do not activate this flag from absence of negative words alone.

B. `explicit_current_impact`

Evidence must state an actual current academic/participation consequence, such as:
- missed/incomplete required work
- reduced/failed assessment result
- current attendance/participation loss
- current academic access/submission/record problem

C. `explicit_accumulated_or_repeated_impact`

Evidence must explicitly establish recurrence or accumulation, not merely one occurrence.

Examples of the TYPE of evidence:
- repeated
- several/multiple
- multiple major outputs
- repeated failure/rejection
- accumulated absence/backlog

Do not rely on a single alarming keyword.

D. `explicit_major_consequence`

Evidence must explicitly describe a serious academic consequence such as:
- failure risk
- progression blocked
- graduation/completion blocked
- mandatory placement/exam/project cannot proceed
- required major assessment cannot be completed

E. `explicit_unresolved_after_help`

Requires BOTH:
- prior support/remediation/consultation/correction effort occurred
AND
- the significant academic problem still remains unresolved

F. `explicit_multiple_major_requirements`

Requires explicit indication that more than one major academic requirement is materially affected.

G. `explicit_critical_blocker`

Requires an active inability to perform a required academic action.

A mere inconvenience, question, or future possibility does not satisfy it.

H. `explicit_imminent_deadline`

Requires explicit timing equivalent to:
- today
- this afternoon/evening
- tomorrow
- same-day
- next-day
- immediate closing/cutoff tied to the required action

Do not infer imminence from words such as “urgent,” “worried,” “important,” or “deadline” alone.

==================================================
5. MULTILINGUAL IMPLEMENTATION
==================================================

The evidence detector must support:

- English
- Cebuano-English
- Taglish

Create generic multilingual phrase/pattern dictionaries for the evidence flags above.

The dictionaries must be authored from Rubric v2.1 concepts only.

Do not open/parse DEV60 while authoring them.

Avoid keyword-only decisions.

Patterns should use conjunctions/context where necessary.

For example:

`repeated-word alone` ≠ High

`deadline-word alone` ≠ High

`failed-word alone` ≠ automatically High

The implementation must require the combination of evidence specified by the rules below.

==================================================
6. EXACT FINAL PRIORITY OVERLAY
==================================================

Use this exact precedence.

--------------------------------
RULE 1 — POSSIBLE URGENT / HIGH
--------------------------------

If:

`explicit_critical_blocker == True`

AND

`explicit_imminent_deadline == True`

then:

Final Priority = High

Possible Urgent = Yes

This rule has highest precedence.

--------------------------------
RULE 2 — STRONG HIGH
--------------------------------

Otherwise set Final Priority = High if ANY of these are true:

A.
`explicit_accumulated_or_repeated_impact`
AND
`explicit_major_consequence`

OR

B.
`explicit_unresolved_after_help`
AND
(
 `explicit_major_consequence`
 OR
 `explicit_accumulated_or_repeated_impact`
)

OR

C.
`explicit_multiple_major_requirements`
AND
`explicit_current_impact`

OR

D.
`explicit_critical_blocker`
AND
`explicit_major_consequence`

Possible Urgent remains No unless Rule 1 is satisfied.

--------------------------------
RULE 3 — STRONG LOW CORRECTION
--------------------------------

Otherwise, if:

`explicit_no_current_impact == True`

AND

none of the following are true:

- explicit_current_impact
- explicit_accumulated_or_repeated_impact
- explicit_major_consequence
- explicit_unresolved_after_help
- explicit_multiple_major_requirements
- explicit_critical_blocker

then:

Final Priority = Low

Possible Urgent = No

This rule may override an erroneous D3 Moderate/High prediction only when the text affirmatively states absence of meaningful current academic impact.

--------------------------------
RULE 4 — LOW → MODERATE CORRECTION
--------------------------------

Otherwise, if:

D3 predicts Low

AND

`explicit_current_impact == True`

then:

Final Priority = Moderate

Possible Urgent = No

Do NOT promote directly from Low to High here unless Rule 1 or Rule 2 was already satisfied.

--------------------------------
RULE 5 — KEEP D3
--------------------------------

Otherwise:

Final Priority = original D3 prediction

Possible Urgent = No unless Rule 1 applied.

==================================================
7. IMPORTANT CONSERVATIVE CONSTRAINTS
==================================================

Do not use:
- sentiment scores
- emotion intensity
- single-word urgency
- student distress alone
- “fail” alone
- “deadline” alone
- “exam” alone
- “graduation” alone
- “urgent” alone

as sufficient evidence.

Whole-context conjunctions are required.

Do not invent facts absent from the concern.

Use the lower adjacent level when evidence for the higher level is incomplete.

==================================================
8. FREEZE BEFORE DEV60
==================================================

Before DEV60 is parsed or scored, create and hash:

`tools/concern-ai/priority-model-v2/ft-4r/FROZEN_PROTOCOL.md`

`tools/concern-ai/priority-model-v2/ft-4r/RULES.json`

`tools/concern-ai/priority-model-v2/ft-4r/overlay.py`

`.tmp/priority-model-v2/ft-4r/config.frozen.json`

`.tmp/priority-model-v2/ft-4r/freeze-seal.json`

The freeze evidence must include:

- D3 checkpoint hash
- exact rule precedence
- complete multilingual pattern dictionary
- normalization behavior
- evidence-flag definitions
- class mapping
- Possible Urgent logic

Once sealed, no rule/pattern may change after DEV60 is inspected.

==================================================
9. PRE-EVALUATION TESTS
==================================================

Before DEV60 scoring, use only newly authored fictional sentinel concerns.

Sentinels must demonstrate at minimum:

1. routine optional/planning → Low
2. one recoverable current academic problem → Moderate
3. repeated major impact → High
4. prior help + unresolved major problem → High
5. multiple major requirements affected → High
6. same-day active critical blocker → High + Possible Urgent
7. alarming keyword but no current impact → Low
8. one failed quiz with recovery remaining → Moderate

Include English, Cebuano-English and Taglish coverage.

Sentinels are implementation tests only and are not evaluation evidence.

==================================================
10. DEV60 ONE-SHOT EVALUATION
==================================================

Only after the complete rule system is frozen:

run D3 once through R1 on frozen DEV60.

Do not revise the rule system afterward.

Report:

- Overall Accuracy
- Balanced Accuracy
- Macro-F1

For Low:
- precision
- recall
- F1

For Moderate:
- precision
- recall
- F1

For High:
- precision
- recall
- F1

Also report:
- confusion matrix
- prediction distribution
- number of D3 predictions overridden
- override direction counts:
  - Low→Moderate
  - Low→High
  - Moderate→Low
  - Moderate→High
  - High→Low
  - High→Moderate
- how many overrides were correct vs incorrect

Aggregate only.

Do not export DEV60 concern text into the report.

==================================================
11. POSSIBLE URGENT DIAGNOSTIC
==================================================

DEV60 contains separate human escalation metadata.

Report R1 Possible Urgent:

- TP
- FP
- FN
- TN
- precision
- recall
- F1

This is diagnostic only.

It is NOT a fourth-class metric.

It is NOT part of the development winner-selection criterion.

==================================================
12. DEVELOPMENT SELECTION
==================================================

Compare R1 against incumbent D3.

D3 reference:

Accuracy:
53.333333%

Balanced Accuracy:
57.160494%

Macro-F1:
0.542654814244

Low recall:
61.111111%

Moderate recall:
73.333333%

High recall:
37.037037%

Use this fixed selection order:

1. higher Macro-F1
2. higher High recall
3. higher Moderate recall
4. higher Balanced Accuracy
5. simpler system

If all earlier criteria tie exactly, D3 wins because a single model is simpler than the hybrid overlay.

Do not use Possible Urgent metrics to select the three-class priority winner.

==================================================
13. MENTOR ACCEPTANCE TARGETS
==================================================

Report both:

A:
Overall Accuracy >= 90%

B:
Low Recall >= 90%
Moderate Recall >= 90%
High Recall >= 90%

Do not claim success unless actual results meet them.

==================================================
14. STRICT STOP BOUNDARY
==================================================

After the one R1 DEV60 evaluation:

STOP.

Do NOT:
- alter a pattern
- add a synonym
- change a conjunction
- introduce R2
- change rule precedence
- tune using DEV60 errors
- change D3 logits/probability thresholds
- perform additional neural training
- run Stanford test
- run UPenn
- run the untouched final test
- integrate the rule overlay into Laravel/the application

Return the complete execution/preservation report.

If R1 fails to beat D3:
retain D3.

If R1 beats D3:
report R1 as the new development candidate, but still do not touch the final cohort until separately authorized.

Proceed now with FT-4R R1 only.