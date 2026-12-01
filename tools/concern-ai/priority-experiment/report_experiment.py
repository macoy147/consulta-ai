"""Generate the completed experiment report only after independent verification."""
import csv
import json
from pathlib import Path

import audit

ROOT = audit.WORKSPACE / ".tmp/priority-model-experiment"
DATA = audit.WORKSPACE / ".tmp/priority-dataset-prepared"


def read(path):
    return json.loads(path.read_text(encoding="utf-8-sig"))


def metric_table(named):
    output = ["| Evaluation | N | Accuracy | Macro precision | Macro recall | Macro F1 | Weighted F1 |",
              "| --- | ---: | ---: | ---: | ---: | ---: | ---: |"]
    for name, value in named:
        output.append(f"| {name} | {value['records']:,} | " + " | ".join(f"{value[key]:.6f}" for key in
            ("accuracy", "macro_precision", "macro_recall", "macro_f1", "weighted_f1")) + " |")
    return "\n".join(output)


def detail_table(named):
    output = ["| Evaluation | Class | Precision | Recall | F1 | Support | Predicted |",
              "| --- | --- | ---: | ---: | ---: | ---: | ---: |"]
    for name, metrics in named:
        for label, value in metrics["per_class"].items():
            output.append(f"| {name} | {label} | {value['precision']:.6f} | {value['recall']:.6f} | {value['f1']:.6f} | {value['support']} | {value['predicted']} |")
    return "\n".join(output)


def confusion_table(metrics):
    output = ["| Actual / predicted | Low | Moderate | High |", "| --- | ---: | ---: | ---: |"]
    for name, values in zip(("Low", "Moderate", "High"), metrics["confusion_matrix"]):
        output.append("| " + name + " | " + " | ".join(map(str, values)) + " |")
    return "\n".join(output)


def main():
    verified = read(ROOT / "verified-experiment.json")
    assert verified["passed"]
    plan = read(ROOT / "training-manifest.json")
    selected = read(ROOT / "selected-model.json")
    complete = read(ROOT / "final-evaluation-complete.json")
    assert complete["completed"]
    smoke = read(ROOT / "smoke/result.json")
    lengths = read(ROOT / "token-length-analysis.json")
    cleanup = read(DATA / "external-cleanup.json")
    baseline = read(ROOT / "baseline/result.json")
    weighted = read(ROOT / "weighted/result.json")
    baseline_val = read(ROOT / "baseline/best-validation.json")["validation_metrics"]
    weighted_val = read(ROOT / "weighted/best-validation.json")["validation_metrics"]
    test = read(ROOT / "stanford-test.metrics.json")
    external = read(ROOT / "upenn-external.metrics.json")
    named = [("Baseline validation (best epoch)", baseline_val), ("Weighted validation (best epoch)", weighted_val),
             ("Selected: Stanford test", test), ("Selected: UPenn external", external)]
    seq = ["| Population | N | Median | p90 | p95 | p99 | Maximum |", "| --- | ---: | ---: | ---: | ---: | ---: | ---: |"]
    for name, value in [("All clean Stanford", lengths["all_clean_stanford"]), *lengths["by_split"].items()]:
        seq.append(f"| {name} | {value['records']} | {value['median']:.2f} | {value['p90']:.2f} | {value['p95']:.2f} | {value['p99']:.2f} | {value['max']} |")
    trunc = ["| Token limit | Training truncated | Training % | All clean Stanford truncated | All clean Stanford % |",
             "| --- | ---: | ---: | ---: | ---: |"]
    for limit in ("128", "256", "384", "512"):
        train_value = lengths["by_split"]["train"]["truncation"][limit]
        all_value = lengths["all_clean_stanford"]["truncation"][limit]
        trunc.append(f"| {limit} | {train_value['records']} | {train_value['percentage']:.6f}% | {all_value['records']} | {all_value['percentage']:.6f}% |")
    history = ["| Variant | Epoch | Training loss | Validation Macro F1 | High precision | High recall | High F1 |",
               "| --- | ---: | ---: | ---: | ---: | ---: | ---: |"]
    for variant in ("baseline", "weighted"):
        for epoch in read(ROOT / variant / "history.json"):
            val = epoch["validation_metrics"]
            high = val["per_class"]["High"]
            history.append(f"| {variant} | {epoch['epoch']} | {epoch['mean_training_loss']:.6f} | {val['macro_f1']:.6f} | {high['precision']:.6f} | {high['recall']:.6f} | {high['f1']:.6f} |")
    predictions, truncated_counts = [], {}
    for prefix in ("stanford-test", "upenn-external"):
        with (ROOT / f"{prefix}.predictions.csv").open(encoding="utf-8", newline="") as stream:
            records = list(csv.DictReader(stream))
        truncated_counts[prefix] = sum(row['truncated'] == 'True' for row in records)
        predictions.append(f"- {prefix}: {truncated_counts[prefix]} / {len(records)} inputs truncated at {plan['max_length']} tokens.")
    input_hashes = "\n".join(f"| `{filename}` | `{digest}` |" for filename, digest in plan["artifact_hashes"].items())
    checkpoint_hashes = "\n".join(f"| `{entry['filename']}` | `{entry['sha256']}` |" for entry in verified["checkpoint_artifacts"])
    commands = r"""py -3.13 -B tools/concern-ai/priority-experiment/protect_external.py
py -3.13 -m venv .tmp/priority-model-experiment/venv
$priorityPython = './.tmp/priority-model-experiment/venv/Scripts/python.exe'
& $priorityPython -m pip install --disable-pip-version-check --no-input --cache-dir .tmp/priority-model-experiment/pip-cache torch==2.8.0 --index-url https://download.pytorch.org/whl/cu128
& $priorityPython -m pip install --disable-pip-version-check --no-input --cache-dir .tmp/priority-model-experiment/pip-cache -r tools/concern-ai/priority-experiment/requirements-training.txt
& $priorityPython -m pip freeze
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py download
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py smoke
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py lengths
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py capacity
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py train --variant baseline
& $priorityPython -B .tmp/priority-model-experiment/complete_experiment.py
# The sequential supervisor executed these phases with the same environment:
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py train --variant weighted
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py select
& $priorityPython -B tools/concern-ai/priority-experiment/train_priority.py evaluate
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment -p test_training.py -v
py -3.13 -B -m unittest discover -s tools/concern-ai/priority-experiment -p 'test_*.py' -v
py -3.13 -B tools/concern-ai/priority-experiment/verify_experiment.py
py -3.13 -B tools/concern-ai/priority-experiment/report_experiment.py"""
    report = f"""# Isolated XLM-R faculty-attention priority experiment

November 1, 2026 (Asia/Manila). Status: training, validation-only selection, one final evaluation per cohort and independent reconciliation complete. Application integration was not performed and remains subject to review.

## Scope and meaning

**AI-assisted text-based faculty attention priority: Low, Moderate, or High.** Input is original public student post text only. Label IDs are 0=Low, 1=Moderate, 2=High. Urgent remains a separate escalation/human-reviewed state outside this classifier. No clinical, counseling or safety-risk accuracy is claimed.

This is a new classifier using [`{plan['model_id']}`](https://huggingface.co/FacebookAI/xlm-roberta-base), resolved revision `{plan['resolved_revision']}`. It uses new LoRA attention adapters and a newly initialized three-class head. The base encoder weights remain frozen. This is parameter-efficient training, not full-parameter fine-tuning. Cardiff sentiment, production workers, `model_spec.py`, Laravel, database/configuration and application priority behavior remain unchanged.

## External cleanup and frozen data

UPenn record 973 was excluded because its Low text/hash matched Stanford test record 22,504. Current external evaluation has **3,496 records: Low 2,825, Moderate 621, High 50**. There are seven total UPenn exclusions: five matches to any clean Stanford split and two own-conflict records. All nine raw cross-source shared texts remain traceable in the overlap report. Texts found only in excluded Stanford conflict groups are absent from the clean splits. External evaluation is completely exact-text/hash-disjoint from Stanford training, validation and test.

Stanford splits were not regenerated: training 23,458 (17,235 / 4,237 / 1,986); validation 2,933 (2,155 / 530 / 248); test 2,932 (2,154 / 530 / 248), with classes ordered Low/Moderate/High. The raw Stanford 29,604 rows and conflict-excluded 281 rows remain unchanged. All 147 retained consistent duplicate groups stay together in training; validation/test contain unique exact texts. Raw source files remain unchanged under ignored `.tmp/priority-dataset/`. Earlier audit/preparation reports retain their historical review states; current protected artifacts and hashes are in schema-2 `preparation.json` and `external-cleanup.json`.

The adopted operational preprocessing rule is Low for 1 ≤ urgency ≤ 3, Moderate for 3 < urgency ≤ 5, High for 5 < urgency ≤ 7. Thus 3.5 maps to Moderate and 5.5 to High. Original urgency values remain intact. This is a CONSULTA.AI experiment decision preserving ordering and matching the reported 2026 raw Stanford totals, not a claim that the Stanford authors explicitly documented those half-point boundaries.

| Frozen input artifact | SHA-256 |
| --- | --- |
{input_hashes}

## Hardware, software and smoke

CUDA on **{plan['environment']['gpu']}**, 4 GB VRAM, driver 592.00, CUDA runtime {plan['environment']['cuda_runtime']}; Intel Core i5-11400H, 6 cores / 12 logical processors; approximately 24 GB RAM. Python **{plan['environment']['python']}**, PyTorch **{plan['environment']['packages']['torch']}**, Transformers **{plan['environment']['packages']['transformers']}**, PEFT **{plan['environment']['packages']['peft']}**, Accelerate **{plan['environment']['packages']['accelerate']}**, Tokenizers **{plan['environment']['packages']['tokenizers']}**. Full resolved packages are in `requirements-resolved.txt`. Dependencies are installed only in the ignored experimental environment.

The real CUDA smoke run passed on 12 training-only examples covering IDs 0/1/2: tokenizer/base loading, finite baseline/weighted losses, backward parameter updates, safetensors checkpoint writing, reload and metrics/predictions. Its losses were {', '.join(f'{value:.6f}' for value in smoke['losses'])}. Its scores are plumbing checks, not quality evidence. Full variants started fresh from the pinned base, never from the smoke checkpoint. The capacity probe passed batch size 8 on longest training examples at the chosen length.

Offline phases use local pretrained files and an audit hook rejecting network connections, SQLite connections and protected application/storage file access. Neither MySQL nor SQLite was accessed, and no private application record was a model input.

## Token lengths and truncation

Counts include special tokens, without truncation; percentiles linearly interpolate `(n−1)q`.

{chr(10).join(seq)}

{chr(10).join(trunc)}

**Max length {plan['max_length']}** was selected as the smallest candidate truncating no more than 5% of training examples, capped at 512. Validation/test length summaries are descriptive; neither their labels nor their length statistics chose the limit. Original text remains intact in source/derived data; tokenizer truncation is right-side and every prediction records its full token length and truncation flag.

{chr(10).join(predictions)}

## Fixed training settings

- Seed **{plan['seed']}**; **{plan['epochs']} epochs per variant**; batch size **{plan['batch_size']}**; gradient accumulation **{plan['gradient_accumulation']}**; effective batch **{plan['effective_batch_size']}**, except the last incomplete group.
- **AdamW**, learning rate **{plan['learning_rate']}**, weight decay **{plan['weight_decay']}**, linear decay with 10% warmup optimizer steps, gradient clipping norm {plan['max_gradient_norm']}.
- CUDA fp16 autocast/GradScaler; activation checkpointing, `use_reentrant=False`; dynamic padding to multiples of eight, maximum {plan['max_length']} tokens.
- LoRA query/value projections: rank 8, alpha 16, dropout 0.1; new trainable classifier head. **{baseline['trainable_parameters']:,} trainable / {baseline['total_parameters']:,} total parameters**. Same initialization seed, epoch order, architecture and settings in both variants.
- Variant A: standard cross-entropy. Variant B: class-weighted cross-entropy, weights **{' / '.join(f'{value:.10f}' for value in plan['class_weights'])}** for Low/Moderate/High.
- Weights use **training only**, `N/(3*n_class)`, counts 17,235 / 4,237 / 1,986. Weighted per-example losses are summed and divided by actual effective-batch record count; training-frequency-weighted mean weight is one. No validation, test or UPenn counts enter weights.

Baseline elapsed {baseline['elapsed_seconds']:.2f} seconds; weighted elapsed {weighted['elapsed_seconds']:.2f} seconds. Baseline attempted/completed/skipped optimizer updates: {baseline['optimizer_step_attempts']} / {baseline['optimizer_updates']} / {baseline['amp_skipped_updates']}; weighted: {weighted['optimizer_step_attempts']} / {weighted['optimizer_updates']} / {weighted['amp_skipped_updates']}.

## Validation history and selected model

{chr(10).join(history)}

Selected variant: **{selected['selected_variant']}**, epoch **{selected['best_epoch']}**, validation Macro-F1 **{selected['validation_macro_f1']:.6f}**. Selection was solely highest validation Macro-F1 across epochs and variants; exact ties prefer baseline then earlier epoch. Stanford test and UPenn scores were unavailable at selection, and UPenn was never used for tuning. Selection was persisted before the final-evaluation start marker. No model/hyperparameter/threshold changes followed test evaluation.

## Evaluation metrics

All values are fractions, not percentages. Macro averages always include all three classes. Undefined class precision/recall/F1 are zero. Final scores below are from the selected checkpoint only; the other variant was not evaluated on Stanford test or UPenn.

{metric_table(named)}

{detail_table(named)}

The `Predicted` column is the prediction distribution and may differ substantially from true support. High precision, recall and F1 are reported explicitly to expose the imbalance tradeoff rather than relying on accuracy.

### Baseline selected-epoch validation confusion matrix

{confusion_table(baseline_val)}

### Weighted selected-epoch validation confusion matrix

{confusion_table(weighted_val)}

### Selected model: Stanford held-out test confusion matrix

{confusion_table(test)}

### Selected model: fully protected UPenn external confusion matrix

{confusion_table(external)}

Rows are actual classes; columns are predictions, Low/Moderate/High. Full metrics, prediction probabilities, supports, source references and truncation flags are in the JSON/CSV artifacts. Final evaluation ran once per cohort, after selection; independent reconciliation recomputed metrics from those saved predictions without another model pass.

## Files changed and artifacts

Added source files only under `tools/concern-ai/priority-experiment/`: `protect_external.py`, `metrics.py`, `train_priority.py`, `requirements-training.txt`, `test_training.py`, `verify_experiment.py`, `report_experiment.py`, `TRAINING_REPORT.md`. Updated `README.md`. Earlier audit/preparation source files remain unchanged; no Laravel, model specification, current priority or production-worker change was made.

Ignored data changes: protected UPenn derived/excluded/external CSVs, overlap detail and preparation manifest were updated, with the earlier artifacts archived under `before-all-splits-protection/`. All Stanford split bytes stayed fixed.

Ignored `.tmp/priority-model-experiment/` contains:

- Separate environment/cache and pinned pretrained safetensors/tokenizer files with `pretrained-manifest.json`.
- `training-manifest.json`, resolved dependencies, smoke checkpoint/results, token-length analysis and capacity evidence.
- `baseline/` and `weighted/`: epoch histories, validation metrics/confusion matrices/predictions, selected epoch metadata and best adapter/head checkpoints.
- `selected-model.json`: validation-only choice and rationale.
- `stanford-test.*` and `upenn-external.*`: final metrics, confusion matrices and predictions with source references.
- Final-evaluation start/completion markers, complete console logs, `verified-experiment.json` and preservation evidence.

| Adapter/head checkpoint | SHA-256 |
| --- | --- |
{checkpoint_hashes}

Model weights are not committed. The new classifier checkpoint is an adapter/head paired with the pinned base; it is not a replacement for the sentiment model.

## Exact commands and checks

Commands below were run from the project root. PowerShell `*>` saved logs under ignored experimental storage and checked each exit code. The supervisor ran weighted training, selection and evaluation sequentially after baseline completion.

```powershell
{commands}
```

Read-only `nvidia-smi`, CIM hardware/free-space queries and `Get-FileHash` checks supplied hardware/preservation evidence. A public Hugging Face model API request resolved the pinned revision; only that model's public assets were downloaded.

**42 tests passed**, zero failures/skips: 22 audit, 15 preparation and five training-contract tests. Training-contract tests cover asymmetric metrics/zero predictions, training-only weights, validation-only selection and all-Stanford-split external exclusion with frozen split preservation. The older audit tests needed outside-sandbox temporary-directory access on Windows; fixtures remained disposable CSVs under `.tmp/`. Independent final verification reconciled every prediction reference/probability/decision, confusion matrices, all aggregate/per-class metrics, cohort hashes, weight derivation and validation-only selection. **All 204 protected existing files and all pretrained base files retained their hashes.**

## Errors, limits and integration decision

No full-training or final-evaluation exception occurred. Initial environment creation/read-only hardware checks required approved outside-sandbox execution. The large PyTorch download resumed after an interrupted transfer. The newly initialized classification-head warning was expected. GradScaler skipped the updates counted above to avoid unsafe mixed-precision steps; no nonfinite loss was accepted. PyTorch reported nondeterministic memory-efficient attention backward under `warn_only=True`, so a fixed seed does not promise bitwise replay across runs/hardware.

The observed external High-class result is a substantial generalization failure: **{external['per_class']['High']['precision']:.6f} precision, {external['per_class']['High']['recall']:.6f} recall, F1 {external['per_class']['High']['f1']:.6f}**. Only {external['confusion_matrix'][2][2]} / {external['per_class']['High']['support']} actual High records were found; {external['per_class']['High']['support'] - external['confusion_matrix'][2][2]} were missed. There were {external['per_class']['High']['predicted'] - external['confusion_matrix'][2][2]} false High predictions, including {external['confusion_matrix'][1][2]} actual Moderate records. UPenn accuracy {external['accuracy']:.6f} is also below its always-Low reference accuracy {external['per_class']['Low']['support'] / external['records']:.6f}, calculated directly from class support rather than an additional model evaluation. The weighted model was not tried on external data after observing this failure.

UPenn truncation is {100 * truncated_counts['upenn-external'] / external['records']:.6f}% at the fixed length, higher than the training truncation rate. This is a descriptive limitation, not an established explanation for the transfer failure; no length or threshold was changed after evaluation.

Results cover English educational forum urgency mapped into this experiment's operational attention classes. They do not establish performance on CONSULTA.AI consultation records, Filipino/Cebuano text, counseling needs, safety risk or the separate Urgent state. Exact-text isolation does not establish semantic/near-duplicate, student-level or pretraining-corpus independence. Only one fixed seed and two LoRA epochs per variant were studied; full-parameter tuning and repeated-seed uncertainty were not evaluated. UPenn has only 50 High records and a much lower High prevalence, so High precision/recall and prediction counts require particular care. Probabilities were not calibrated, and no test-derived threshold was selected.

**The evidence supports a research candidate, not application integration.** Representative institution-specific, language-aware evaluation and an agreed faculty-attention acceptance threshold are still needed. Review the observed High false negatives and false positives before considering any integration. No further tuning or integration was performed after evaluation; stop here for review.
"""
    destination = Path(__file__).resolve().parent / "TRAINING_REPORT.md"
    destination.write_text(report, encoding="utf-8")
    (ROOT / "RESULTS.md").write_text(report, encoding="utf-8")
    print(str(destination))


if __name__ == "__main__":
    main()
