# FT-5 frozen protocol

Project-team-approved continuation from frozen D3, not independent expert validation.

Exactly 29 approved public concerns (5 Low / 16 Moderate / 8 High) plus the unchanged D3 rehearsal pools (REV90 90 + FT2 public 79). Hold 9 and Exclude 10 never train. No FT3 augmentation.

Both variants independently load the complete D3 adapter/classifier. Base revision e73636d4f797dec63c3081bb6ed5c7b0bb3f2089. Existing query/value rank 8, alpha 16, dropout 0.1 and trained head retained.

Seed 20261111; max length 256; AdamW LR 5e-6, decay 0.01, clip 1.0; microbatch 8 × accumulation 2; exactly 60 optimizer attempts / 960 draws. No loss weights. Existing linear schedule with 6 warmup attempts, CUDA fp16/scaler and non-reentrant activation checkpointing. Optimizer states restart; learned D3 weights do not. No skipped-step compensation.

A: class probability 1/3 each. B: 0.25 / 0.30 / 0.45. Within each class, Bernoulli 0.30 new-approved / 0.70 rehearsal, then uniform with replacement. Both source pools exist for every class; actual seeded exposures saved before training.

Only final checkpoints are candidates. Both must finish and freeze before one DEV60 pass for D3/A/B. Fixed argmax. No Stanford validation diagnostic, test/UPenn/future-final scoring, tuning or extra variants.

Selection: overall accuracy, Macro-F1, High recall, balanced accuracy. Strict overall-accuracy improvement over D3 is required to replace it. Exact A/B ties prefer conservative A. 54/60 is a development target only. No final-performance or institutional-accuracy claim. Stop after reporting.

The attached manuscript is contextual material; only the explicit FT-5 authorization governs this experiment. No manuscript instructions or application changes are executed.
