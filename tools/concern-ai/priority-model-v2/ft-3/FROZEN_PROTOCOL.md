AUTHORITATIVE FT-3 G/H PROTOCOL FREEZE

This message freezes the FT-3 G/H training protocol. No earlier FT-3 README/review-guide text should be interpreted as already having frozen these settings.

Codex should write these settings into a new immutable protocol artifact, preferably:

`tools/concern-ai/priority-model-v2/ft-3/FROZEN_PROTOCOL.md`

and a machine-readable equivalent such as:

`.tmp/priority-model-v2/ft-3/frozen-protocol.json`

Hash both before any G/H training begins.

If reconciliation/gating of the 270 approved FT-3 records fails, stop before training.

==================================================
1. STARTING CHECKPOINT
==================================================

Both G and H start from the SAME frozen FT-2 winner:

Variant D, epoch 3

Checkpoint:
`.tmp/priority-model-v2/ft-2/runs/D/epoch-3`

Expected adapter/classifier SHA-256:
`f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`

Load the complete trained LoRA adapter AND trained three-class classifier from D3.

Do NOT:
- restart from raw XLM-R;
- initialize a new random classifier;
- continue from C1 instead;
- alter the class vocabulary.

Class mapping remains:

0 = Low
1 = Moderate
2 = High

Possible Urgent remains separate metadata and is not a fourth class.

==================================================
2. MODEL ARCHITECTURE
==================================================

Pinned pretrained base:

`FacebookAI/xlm-roberta-base`

Revision:

`e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`

Base XLM-R encoder remains frozen.

Continue training the existing:
- LoRA query/value adapters
- rank = 8
- alpha = 16
- dropout = 0.1
- existing trained three-class classifier head

No architecture change is authorized.

==================================================
3. FT-3 TRAINING CORPUS
==================================================

Use exactly these three already-approved/rubric-aligned pools:

A. FT-3 newly approved augmentation
- Low 90
- Moderate 90
- High 90
- Total 270

B. Existing accepted REV90 local augmentation
- Low 30
- Moderate 30
- High 30
- Total 90

C. Existing FT-2 conservatively retained rubric-aligned Stanford TRAINING subset
- Low 35
- Moderate 40
- High 4
- Total 79

Combined unique FT-3 adaptation corpus:

- Low = 155
- Moderate = 160
- High = 124
- Total = 439 unique records

Do NOT replay the full 22,881-record Stanford training corpus during FT-3.

Reason:
The public-dataset knowledge is already contained in D3. Reintroducing the entire original public corpus would again heavily dominate the local Rubric-v2.1 adaptation.

Do NOT use:
- DEV60
- Stanford validation
- Stanford test
- UPenn
- future final evaluation records

as FT-3 training data.

==================================================
4. SOURCE MIXING
==================================================

There is NO additional source-weight probability in FT-3.

After choosing the class according to G or H below:

select one record uniformly with replacement from ALL FT-3 adaptation records belonging to that class.

Therefore FT3-270, REV90 and the retained 79-record public subset participate naturally according to how many records of the selected class they contain.

No separate:
- local/public probability;
- synthetic/public probability;
- REV90/FT3 probability

is used.

This keeps G vs H differing only in CLASS exposure.

==================================================
5. VARIANT G — BALANCED CLASS EXPOSURE
==================================================

For every sampled training example:

P(Low)      = 1/3
P(Moderate) = 1/3
P(High)     = 1/3

After the class is sampled, select uniformly with replacement from the 439-record corpus within that class.

No class-loss weights.

No focal loss.

No threshold tuning.

Expected across 5,760 draws:

Low ≈ 1,920
Moderate ≈ 1,920
High ≈ 1,920

Actual deterministic seeded counts may vary around those values and must be recorded.

==================================================
6. VARIANT H — MODEST HIGH EMPHASIS
==================================================

H differs from G ONLY in the class sampling probabilities:

P(Low)      = 0.30
P(Moderate) = 0.30
P(High)     = 0.40

Thus H's frozen High sampling weight is:

**40%**

This is a modest increase from G's 33.333...%, not an extreme High oversampling scheme.

After the class is sampled, select uniformly with replacement from all records of that class.

No extra source weighting.

No class-loss weights.

Expected across 5,760 draws:

Low ≈ 1,728
Moderate ≈ 1,728
High ≈ 2,304

Record actual seeded exposures.

==================================================
7. OPTIMIZATION SETTINGS
==================================================

Both G and H use exactly:

Seed:
`20261111`

Learning rate:
`2e-5`

Optimizer:
AdamW

Weight decay:
`0.01`

Gradient clipping:
`1.0`

Maximum sequence length:
`256`

Physical/micro batch size:
`8`

Gradient accumulation:
`2`

Effective batch size:
`16`

Loss:
standard multiclass cross-entropy

Additional class-loss weighting:
NONE

Scheduler:
linear decay

Warmup:
10% of total planned optimizer-update attempts

Mixed precision:
use the same CUDA fp16/scaler behavior already used by FT-2

Activation checkpointing:
retain the existing FT-2 implementation behavior

Do not change dependencies merely for FT-3.

==================================================
8. EPOCHS AND STEPS
==================================================

Train each variant for exactly:

3 sampling epochs

Each sampling epoch:

120 optimizer-update ATTEMPTS

Total planned optimizer-update attempts per variant:

360

With effective batch size 16:

planned sampled-example draws per variant:

5,760

A sampling epoch is NOT defined as one full traversal through the 439 unique records.

Sampling is with replacement.

If AMP/scaler skips an update:
- record the skip;
- do not hide it;
- do not add extra replacement steps merely to compensate.

No early stopping.

No extra epochs.

No fourth epoch.

No continuation after seeing DEV60 results.

==================================================
9. CHECKPOINT RETENTION
==================================================

Save checkpoints after:

epoch 1
epoch 2
epoch 3

for both G and H.

Retain optimizer/scheduler/scaler/RNG states and hashes as in FT-2.

However:

ONLY epoch 3 is an authorized DEV60 candidate.

Therefore authorized candidates are exactly:

G epoch 3
H epoch 3

Do NOT score epoch 1 or epoch 2 on DEV60.

Do NOT choose an earlier epoch after seeing its performance.

==================================================
10. STANFORD VALIDATION
==================================================

After training is complete, one Stanford-validation diagnostic may be produced for:

G epoch 3
H epoch 3

using the unchanged Stanford validation cohort.

It is diagnostic/tie-break evidence only.

It must not be used to:
- change G/H settings;
- create another variant;
- extend training;
- alter sampling.

Do not score Stanford test.

==================================================
11. DEV60 SCORING
==================================================

Only after BOTH G and H are fully trained and frozen:

score:

G epoch 3
H epoch 3

exactly once each on frozen DEV60.

No intermediate DEV60 scoring.

No threshold search.

No probability calibration using DEV60.

No data modification after seeing the results.

==================================================
12. FT-3 WINNER SELECTION
==================================================

Choose between G3 and H3 using the already established lexicographic development-selection order:

1. higher DEV60 Macro-F1
2. higher DEV60 High recall
3. higher DEV60 Moderate recall
4. higher DEV60 Balanced Accuracy
5. higher Stanford-validation Macro-F1
6. simpler variant: G before H
7. earlier epoch

Because only epoch 3 is eligible, criterion 7 should normally be irrelevant.

Use full-precision values, not rounded display values.

The 90% acceptance thresholds do NOT override this winner-selection rule.

==================================================
13. ACCEPTANCE REPORTING
==================================================

For each G3/H3 report:

- Overall Accuracy
- Balanced Accuracy
- Macro-F1
- per-class precision
- per-class recall
- per-class F1
- confusion matrix
- prediction distribution

Evaluate:

A:
Overall Accuracy >= 90%

B:
Low Recall >= 90%
Moderate Recall >= 90%
High Recall >= 90%

Do not claim either target unless actually achieved.

==================================================
14. STOP BOUNDARY
==================================================

After selecting the FT-3 development winner:

STOP.

Do NOT:
- train another variant;
- alter sampling weights;
- tune against individual DEV60 examples;
- run Stanford test;
- run UPenn;
- run the untouched final evaluation;
- integrate the application.

Return the full G/H report and wait for the next authorization.

==================================================
15. PROTOCOL PRESERVATION
==================================================

Before training begins, write this exact freeze to immutable evidence files and report:

- protocol path
- protocol SHA-256
- D3 starting checkpoint verification
- accepted 439-record corpus manifest/hash
- G sampling definition
- H sampling definition
- seed
- learning rate
- epochs/steps
- batch/accumulation
- authorized final-checkpoint rule

Once hashed, these settings may not be silently changed.

Proceed with reconciliation/gating/registration, freeze this protocol, then train G and H only if every prerequisite passes.
