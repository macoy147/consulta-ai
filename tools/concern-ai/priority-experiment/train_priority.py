"""Isolated XLM-R + LoRA priority experiment. No application imports or integration."""
import argparse
from collections import Counter
import contextlib
import csv
from datetime import datetime, timezone
import gc
import hashlib
import importlib.metadata
import json
import math
import os
from pathlib import Path
import platform
import random
import sys
import time

import audit
from metrics import LABELS, NAMES, classification_metrics, training_class_weights

MODEL_ID = "FacebookAI/xlm-roberta-base"
REVISION = "e73636d4f797dec63c3081bb6ed5c7b0bb3f2089"
SEED = 20261101
ROOT = audit.WORKSPACE / ".tmp/priority-model-experiment"
DATA = audit.WORKSPACE / ".tmp/priority-dataset-prepared"


def write_json(path, value):
    path.parent.mkdir(parents=True, exist_ok=True)
    audit.write_json(path, value)


def read_json(path):
    return json.loads(path.read_text(encoding="utf-8"))


def isolate(offline=True):
    ROOT.mkdir(parents=True, exist_ok=True)
    os.environ.update(HF_HOME=str(ROOT / "hf-cache"), HF_HUB_DISABLE_IMPLICIT_TOKEN="1",
                      HF_HUB_DISABLE_TELEMETRY="1", DO_NOT_TRACK="1", TOKENIZERS_PARALLELISM="false",
                      CUBLAS_WORKSPACE_CONFIG=":4096:8", HF_HUB_DISABLE_XET="1")
    if offline:
        os.environ.update(HF_HUB_OFFLINE="1", TRANSFORMERS_OFFLINE="1")
    protected = tuple((audit.WORKSPACE / name).resolve() for name in
                      ("app", "bootstrap", "config", "database", "resources", "routes", "storage"))
    def guard(event, args):
        if event == "sqlite3.connect":
            raise RuntimeError("SQLite access is prohibited in the priority experiment.")
        if event == "open" and isinstance(args[0], (str, bytes, os.PathLike)):
            path = Path(os.fsdecode(args[0])).resolve()
            if any(path == folder or path.is_relative_to(folder) for folder in protected):
                raise RuntimeError("Application/storage access is prohibited in the priority experiment.")
        if offline and event == "socket.connect":
            raise RuntimeError("Network connections are prohibited during offline training/evaluation.")
    sys.addaudithook(guard)


def runtime():
    import numpy as np
    import torch
    torch.set_num_threads(4)
    random.seed(SEED)
    np.random.seed(SEED)
    torch.manual_seed(SEED)
    if torch.cuda.is_available():
        torch.cuda.manual_seed_all(SEED)
    torch.backends.cudnn.deterministic = True
    torch.backends.cudnn.benchmark = False
    torch.use_deterministic_algorithms(True, warn_only=True)
    return torch, torch.device("cuda" if torch.cuda.is_available() else "cpu")


def environment(torch, device):
    return {"python": platform.python_version(), "platform": platform.platform(),
            "packages": {name: importlib.metadata.version(name) for name in
                         ("torch", "transformers", "peft", "accelerate", "tokenizers", "safetensors", "numpy", "huggingface-hub", "sentencepiece")},
            "device": str(device), "cuda_runtime": torch.version.cuda,
            "gpu": torch.cuda.get_device_name(0) if device.type == "cuda" else None,
            "gpu_total_bytes": torch.cuda.get_device_properties(0).total_memory if device.type == "cuda" else None,
            "seed": SEED, "deterministic_algorithms": "enabled, warn_only=True; cross-hardware bitwise identity not guaranteed"}


def read_split(name):
    filename = f"stanford.{name}.csv" if name != "upenn" else "upenn.external-evaluation.csv"
    path = DATA / filename
    summary = read_json(DATA / "preparation.json")
    expected = next(row for row in summary["artifacts"] if row["filename"] == filename)
    if audit.sha256_file(path) != expected["sha256"]:
        raise ValueError("Dataset artifact hash mismatch: " + filename)
    with path.open(encoding="utf-8", newline="") as stream:
        rows = list(csv.DictReader(stream))
    for row in rows:
        if row["mapped_priority"] not in LABELS or not row["post_text"].strip():
            raise ValueError("Invalid prepared text/label.")
        if hashlib.sha256(row["post_text"].encode("utf-8")).hexdigest() != row["post_text_sha256"]:
            raise ValueError("Prepared source text/hash mismatch.")
    return rows


def tokenizer():
    from transformers import AutoTokenizer
    return AutoTokenizer.from_pretrained(str(ROOT / "pretrained"), local_files_only=True, use_fast=True)


def base_model():
    from transformers import AutoModelForSequenceClassification
    return AutoModelForSequenceClassification.from_pretrained(str(ROOT / "pretrained"), local_files_only=True,
        use_safetensors=True, num_labels=3, id2label=dict(enumerate(NAMES)), label2id={name: i for i, name in enumerate(NAMES)},
        attn_implementation="sdpa")


def new_model(torch, device):
    from peft import LoraConfig, TaskType, get_peft_model
    model = get_peft_model(base_model(), LoraConfig(task_type=TaskType.SEQ_CLS, r=8, lora_alpha=16,
        lora_dropout=0.1, target_modules=["query", "value"], modules_to_save=["classifier"], bias="none"))
    model.gradient_checkpointing_enable(gradient_checkpointing_kwargs={"use_reentrant": False})
    return model.to(device)


def load_model(path, device):
    from peft import PeftModel
    return PeftModel.from_pretrained(base_model(), str(path), local_files_only=True).to(device)


def encoded(rows, tok, max_length):
    values = tok([row["post_text"] for row in rows], truncation=True, max_length=max_length, padding=False)
    return [{key: value[i] for key, value in values.items()} for i in range(len(rows))]


def batch(indices, rows, tokens, tok, torch, device):
    inputs = tok.pad([tokens[i] for i in indices], padding=True, pad_to_multiple_of=8, return_tensors="pt")
    return {key: value.to(device) for key, value in inputs.items()}, torch.tensor([LABELS[rows[i]["mapped_priority"]] for i in indices], device=device)


def autocast(torch, device):
    return torch.amp.autocast("cuda", dtype=torch.float16) if device.type == "cuda" else contextlib.nullcontext()


def example_losses(logits, labels, weights, torch):
    losses = torch.nn.functional.cross_entropy(logits.float(), labels, reduction="none")
    return losses if weights is None else losses * weights[labels]


def evaluate(model, rows, tokens, tok, torch, device, max_length, prefix, batch_size=8):
    model.eval()
    predictions, probabilities = [], []
    with torch.inference_mode():
        for start in range(0, len(rows), batch_size):
            inputs, _ = batch(list(range(start, min(start + batch_size, len(rows)))), rows, tokens, tok, torch, device)
            with autocast(torch, device):
                logits = model(**inputs).logits
            if not torch.isfinite(logits).all():
                raise ValueError("Nonfinite evaluation logits.")
            probs = logits.float().softmax(-1).cpu().tolist()
            probabilities.extend(probs)
            predictions.extend(max(range(3), key=lambda i: value[i]) for value in probs)
    metrics = classification_metrics([LABELS[row["mapped_priority"]] for row in rows], predictions)
    metrics.update(max_length=max_length, input="post_text only", label_mapping=dict(enumerate(NAMES)))
    write_json(Path(str(prefix) + ".metrics.json"), metrics)
    write_json(Path(str(prefix) + ".confusion-matrix.json"), {"matrix": metrics["confusion_matrix"], **metrics["confusion_matrix_axes"]})
    columns = ["dataset_id", "source_revision", "record_number", "csv_record_number", "csv_line_start", "csv_line_end",
               "post_text_sha256", "original_urgency_value", "true_label_id", "true_label", "predicted_label_id", "predicted_label",
               "probability_low", "probability_moderate", "probability_high", "token_length", "truncated"]
    lengths = tok([row["post_text"] for row in rows], truncation=False, padding=False, verbose=False)["input_ids"]
    with Path(str(prefix) + ".predictions.csv").open("w", encoding="utf-8", newline="") as stream:
        writer = csv.DictWriter(stream, fieldnames=columns)
        writer.writeheader()
        for i, row in enumerate(rows):
            output = {key: row[key] for key in columns[:8]}
            output.update(true_label_id=LABELS[row["mapped_priority"]], true_label=NAMES[LABELS[row["mapped_priority"]]],
                predicted_label_id=predictions[i], predicted_label=NAMES[predictions[i]],
                probability_low=probabilities[i][0], probability_moderate=probabilities[i][1], probability_high=probabilities[i][2],
                token_length=len(lengths[i]), truncated=len(lengths[i]) > max_length)
            writer.writerow(output)
    return metrics


def download():
    from huggingface_hub import snapshot_download
    path = snapshot_download(MODEL_ID, revision=REVISION, token=False, local_dir=str(ROOT / "pretrained"),
        allow_patterns=["config.json", "tokenizer.json", "tokenizer_config.json", "sentencepiece.bpe.model", "model.safetensors"], max_workers=2)
    files = [{"filename": item.name, "bytes": item.stat().st_size, "sha256": audit.sha256_file(item)} for item in sorted(Path(path).iterdir()) if item.is_file()]
    if not (Path(path) / "model.safetensors").is_file():
        raise ValueError("Safetensors base model download is incomplete.")
    write_json(ROOT / "pretrained-manifest.json", {"model_id": MODEL_ID, "revision": REVISION, "files": files})


def smoke():
    torch, device = runtime()
    tok = tokenizer()
    train = read_split("train")
    rows = [row for label in LABELS for row in [item for item in train if item["mapped_priority"] == label][:4]]
    tokens = encoded(rows, tok, 128)
    model = new_model(torch, device)
    optimizer = torch.optim.AdamW([param for param in model.parameters() if param.requires_grad], lr=2e-4)
    scaler = torch.amp.GradScaler("cuda", enabled=device.type == "cuda")
    trainable = sum(param.numel() for param in model.parameters() if param.requires_grad)
    before = {name: value.detach().cpu().clone() for name, value in model.named_parameters() if value.requires_grad}
    weights = torch.tensor(training_class_weights(train), dtype=torch.float32, device=device)
    losses = []
    start = time.perf_counter()
    model.train()
    for offset in range(0, len(rows), 4):
        inputs, labels = batch(list(range(offset, offset + 4)), rows, tokens, tok, torch, device)
        optimizer.zero_grad(set_to_none=True)
        with autocast(torch, device):
            logits = model(**inputs).logits
            loss = example_losses(logits, labels, weights if offset == 4 else None, torch).mean()
        if logits.shape != (4, 3) or not torch.isfinite(loss):
            raise ValueError("Smoke produced invalid logits/loss.")
        scaler.scale(loss).backward()
        scaler.step(optimizer)
        scaler.update()
        losses.append(loss.item())
    changed = any(not torch.equal(before[name], value.detach().cpu()) for name, value in model.named_parameters() if value.requires_grad)
    if not changed:
        raise ValueError("No trainable parameter changed during smoke.")
    checkpoint = ROOT / "smoke/checkpoint"
    model.save_pretrained(str(checkpoint), safe_serialization=True)
    tok.save_pretrained(str(checkpoint))
    metrics = evaluate(model, rows, tokens, tok, torch, device, 128, ROOT / "smoke/training-sample")
    del model, optimizer, before
    gc.collect()
    if device.type == "cuda":
        torch.cuda.empty_cache()
    reloaded = load_model(checkpoint, device)
    inputs, _ = batch([0], rows, tokens, tok, torch, device)
    reloaded.eval()
    with torch.inference_mode(), autocast(torch, device):
        assert reloaded(**inputs).logits.shape == (1, 3)
    write_json(ROOT / "smoke/result.json", {"passed": True, "environment": environment(torch, device), "records": len(rows),
        "observed_label_ids": sorted({LABELS[row["mapped_priority"]] for row in rows}), "losses": losses,
        "forward_backward_parameter_update": changed, "checkpoint_written_and_reloaded": True,
        "trainable_parameters": trainable, "elapsed_seconds": time.perf_counter() - start,
        "smoke_metrics": metrics, "metric_scope": "Training-only smoke sample; not a quality estimate or selection score",
        "no_application_or_database_access": True, "fresh_full_training_required": True})
    print("SMOKE PASSED", flush=True)


def lengths():
    if not read_json(ROOT / "smoke/result.json")["passed"]:
        raise ValueError("Successful smoke is required first.")
    tok = tokenizer()
    analysis, all_values = {}, []
    for name in ("train", "validation", "test"):
        rows = read_split(name)
        values = [len(ids) for ids in tok([row["post_text"] for row in rows], truncation=False, padding=False, verbose=False)["input_ids"]]
        all_values.extend(values)
        analysis[name] = {"records": len(values), "median": audit.percentile(values, .5), "p90": audit.percentile(values, .9),
            "p95": audit.percentile(values, .95), "p99": audit.percentile(values, .99), "max": max(values),
            "truncation": {str(limit): {"records": sum(value > limit for value in values), "percentage": 100 * sum(value > limit for value in values) / len(values)} for limit in (128, 256, 384, 512)}}
    chosen = next((limit for limit in (128, 256, 384, 512) if analysis["train"]["truncation"][str(limit)]["percentage"] <= 5), 512)
    combined = {"records": len(all_values), "median": audit.percentile(all_values, .5), "p90": audit.percentile(all_values, .9),
        "p95": audit.percentile(all_values, .95), "p99": audit.percentile(all_values, .99), "max": max(all_values),
        "truncation": {str(limit): {"records": sum(value > limit for value in all_values), "percentage": 100 * sum(value > limit for value in all_values) / len(all_values)} for limit in (128, 256, 384, 512)}}
    write_json(ROOT / "token-length-analysis.json", {"model_id": MODEL_ID, "revision": REVISION,
        "includes_special_tokens": True, "percentile_method": "linear interpolation at (n-1)q", "by_split": analysis, "all_clean_stanford": combined,
        "chosen_max_length": chosen, "decision": "Smallest candidate with <=5% truncation of TRAINING examples, capped at 512. Validation/test length summaries are descriptive only; neither labels nor their statistics select length."})
    print(json.dumps({"chosen_max_length": chosen, "train": analysis["train"]}), flush=True)


def capacity():
    torch, device = runtime()
    tok = tokenizer()
    max_length = read_json(ROOT / "token-length-analysis.json")["chosen_max_length"]
    rows = read_split("train")
    tokens = encoded(rows, tok, max_length)
    longest = sorted(range(len(rows)), key=lambda i: -len(tokens[i]["input_ids"]))
    attempts = []
    for size in (8, 4, 2, 1):
        model = new_model(torch, device)
        try:
            inputs, labels = batch(longest[:size], rows, tokens, tok, torch, device)
            start = time.perf_counter()
            model.train()
            with autocast(torch, device):
                loss = example_losses(model(**inputs).logits, labels, None, torch).mean()
            loss.backward()
            if device.type == "cuda":
                torch.cuda.synchronize()
            attempts.append({"batch_size": size, "passed": True, "forward_backward_seconds": time.perf_counter() - start})
            break
        except torch.OutOfMemoryError:
            attempts.append({"batch_size": size, "passed": False, "reason": "CUDA out of memory on longest training examples"})
        finally:
            model = inputs = labels = loss = None
            gc.collect()
            if device.type == "cuda":
                torch.cuda.empty_cache()
    else:
        raise ValueError("No batch size passed the capacity probe.")
    weights = training_class_weights(rows)
    artifact_hashes = {entry["filename"]: entry["sha256"] for entry in read_json(DATA / "preparation.json")["artifacts"] if entry["filename"] in
                      {"stanford.train.csv", "stanford.validation.csv", "stanford.test.csv", "upenn.external-evaluation.csv"}}
    plan = {"model_id": MODEL_ID, "resolved_revision": REVISION, "environment": environment(torch, device),
        "meaning": "AI-assisted text-based faculty attention priority: Low, Moderate, or High.",
        "urgent": "Outside this classifier; separate escalation/human-reviewed state", "label_mapping": dict(enumerate(NAMES)),
        "method": "LoRA attention query/value adapters plus new trainable three-class classification head; base encoder parameters frozen",
        "lora": {"rank": 8, "alpha": 16, "dropout": .1, "target_modules": ["query", "value"], "modules_to_save": ["classifier"]},
        "seed": SEED, "learning_rate": 2e-4, "batch_size": size, "gradient_accumulation": max(1, 16 // size),
        "effective_batch_size": 16, "epochs": 2, "optimizer": "AdamW", "weight_decay": .01,
        "scheduler": "linear decay with 10% warmup optimizer steps", "max_gradient_norm": 1.0,
        "max_length": max_length, "mixed_precision": "CUDA fp16 autocast with GradScaler" if device.type == "cuda" else "float32",
        "gradient_checkpointing": True, "gradient_checkpointing_use_reentrant": False,
        "class_weights": weights, "class_weight_source": "Stanford TRAINING split only: N/(3*n_class)",
        "class_weight_counts": dict(Counter(row["mapped_priority"] for row in rows)),
        "weighted_loss_normalization": "Weighted per-example cross-entropy SUM divided by actual effective-batch record count. Weights have training-frequency-weighted mean one.",
        "variants": ["baseline", "weighted"], "selection": "Highest validation Macro-F1 across epochs and variants; exact ties prefer baseline, then earlier epoch",
        "test_policy": "No test/UPenn model-selection scores; evaluate selected checkpoint once on each frozen held-out cohort after selection is persisted",
        "artifact_hashes": artifact_hashes, "capacity_probes": attempts, "application_or_database_access": False,
        "created_before_full_training": True, "smoke_checkpoint_reused_for_training": False}
    write_json(ROOT / "training-manifest.json", plan)
    print(json.dumps({"batch_size": size, "max_length": max_length, "weights": weights, "capacity_probes": attempts}), flush=True)


def train(variant):
    torch, device = runtime()
    plan = read_json(ROOT / "training-manifest.json")
    path = ROOT / variant
    if (path / "result.json").exists():
        raise ValueError("Completed variant already exists; refusing accidental retraining.")
    path.mkdir(parents=True, exist_ok=True)
    tok = tokenizer()
    train_rows, validation_rows = read_split("train"), read_split("validation")
    tokens, val_tokens = encoded(train_rows, tok, plan["max_length"]), encoded(validation_rows, tok, plan["max_length"])
    model = new_model(torch, device)
    trainable = [param for param in model.parameters() if param.requires_grad]
    optimizer = torch.optim.AdamW(trainable, lr=plan["learning_rate"], weight_decay=plan["weight_decay"])
    from transformers import get_linear_schedule_with_warmup
    size, accumulation = plan["batch_size"], plan["gradient_accumulation"]
    micro_steps = math.ceil(len(train_rows) / size)
    update_steps = math.ceil(micro_steps / accumulation) * plan["epochs"]
    scheduler = get_linear_schedule_with_warmup(optimizer, int(.1 * update_steps), update_steps)
    scaler = torch.amp.GradScaler("cuda", enabled=device.type == "cuda")
    weights = torch.tensor(plan["class_weights"], device=device) if variant == "weighted" else None
    history, best_f1, best_epoch, global_step, skipped_updates = [], -1, None, 0, 0
    start_all = time.perf_counter()
    for epoch in range(1, plan["epochs"] + 1):
        order = list(range(len(train_rows)))
        random.Random(SEED + epoch).shuffle(order)
        model.train()
        optimizer.zero_grad(set_to_none=True)
        epoch_loss, start_epoch = 0.0, time.perf_counter()
        for micro, start in enumerate(range(0, len(order), size)):
            indices = order[start:start + size]
            inputs, labels = batch(indices, train_rows, tokens, tok, torch, device)
            group_start = (micro // accumulation) * accumulation * size
            denominator = min(size * accumulation, len(order) - group_start)
            with autocast(torch, device):
                losses = example_losses(model(**inputs).logits, labels, weights, torch)
                loss = losses.sum() / denominator
            if not torch.isfinite(loss):
                raise ValueError("Nonfinite training loss.")
            scaler.scale(loss).backward()
            epoch_loss += losses.detach().sum().item()
            if (micro + 1) % accumulation == 0 or micro + 1 == micro_steps:
                scaler.unscale_(optimizer)
                torch.nn.utils.clip_grad_norm_(trainable, 1.0)
                previous_scale = scaler.get_scale()
                scaler.step(optimizer)
                scaler.update()
                if scaler.get_scale() >= previous_scale:
                    scheduler.step()
                else:
                    skipped_updates += 1
                optimizer.zero_grad(set_to_none=True)
                global_step += 1
            if (micro + 1) % 100 == 0:
                progress = {"variant": variant, "epoch": epoch, "micro_batch": micro + 1, "micro_batches": micro_steps,
                    "optimizer_step_attempts": global_step, "optimizer_updates": global_step - skipped_updates,
                    "amp_skipped_updates": skipped_updates, "mean_training_loss": epoch_loss / (start + len(indices)),
                    "elapsed_epoch_seconds": time.perf_counter() - start_epoch}
                write_json(path / "progress.json", progress)
                print(json.dumps(progress), flush=True)
        metrics = evaluate(model, validation_rows, val_tokens, tok, torch, device, plan["max_length"], path / f"validation-epoch-{epoch}", batch_size=size)
        item = {"epoch": epoch, "optimizer_step_attempts": global_step, "optimizer_updates": global_step - skipped_updates,
                "amp_skipped_updates": skipped_updates, "mean_training_loss": epoch_loss / len(train_rows),
                "validation_metrics": metrics, "elapsed_epoch_seconds": time.perf_counter() - start_epoch}
        history.append(item)
        write_json(path / "history.json", history)
        if metrics["macro_f1"] > best_f1:
            best_f1, best_epoch = metrics["macro_f1"], epoch
            model.save_pretrained(str(path / "best-checkpoint"), safe_serialization=True)
            tok.save_pretrained(str(path / "best-checkpoint"))
            write_json(path / "best-validation.json", item)
        print(json.dumps({"variant": variant, "epoch": epoch, "validation_macro_f1": metrics["macro_f1"], "high": metrics["per_class"]["High"]}), flush=True)
    write_json(path / "result.json", {"variant": variant, "completed": True, "best_epoch": best_epoch,
        "best_validation_macro_f1": best_f1, "elapsed_seconds": time.perf_counter() - start_all,
        "trainable_parameters": sum(param.numel() for param in trainable), "total_parameters": sum(param.numel() for param in model.parameters()),
        "class_weights": plan["class_weights"] if variant == "weighted" else None,
        "optimizer_step_attempts": global_step, "optimizer_updates": global_step - skipped_updates, "amp_skipped_updates": skipped_updates,
        "checkpoint": str(path / "best-checkpoint"), "test_or_upenn_used": False})


def select():
    variants = [read_json(ROOT / name / "result.json") for name in ("baseline", "weighted")]
    chosen = max(variants, key=lambda row: (row["best_validation_macro_f1"], row["variant"] == "baseline", -row["best_epoch"]))
    write_json(ROOT / "selected-model.json", {"selected_variant": chosen["variant"], "checkpoint": chosen["checkpoint"],
        "best_epoch": chosen["best_epoch"], "primary_metric": "validation Macro-F1", "validation_macro_f1": chosen["best_validation_macro_f1"],
        "candidates": variants, "rationale": "Highest validation Macro-F1 only; exact ties prefer baseline then earlier epoch.",
        "test_results_available_at_selection": False, "upenn_used_for_tuning": False,
        "selected_at_utc": datetime.now(timezone.utc).isoformat()})
    print(json.dumps(chosen), flush=True)


def final_evaluate():
    torch, device = runtime()
    chosen, plan = read_json(ROOT / "selected-model.json"), read_json(ROOT / "training-manifest.json")
    lock = ROOT / "final-evaluation-started.json"
    if lock.exists():
        raise ValueError("Final evaluation was already started; refusing repeated test-set evaluation.")
    test_rows, upenn_rows = read_split("test"), read_split("upenn")
    train_rows, val_rows = read_split("train"), read_split("validation")
    hashes = {row["post_text_sha256"] for row in train_rows + val_rows + test_rows}
    if hashes & {row["post_text_sha256"] for row in upenn_rows}:
        raise ValueError("External cohort overlaps a Stanford split.")
    tok = tokenizer()
    model = load_model(Path(chosen["checkpoint"]), device)
    write_json(lock, {"selected_variant": chosen["selected_variant"], "selection_sha256": audit.sha256_file(ROOT / "selected-model.json"),
                      "started_at_utc": datetime.now(timezone.utc).isoformat(), "attempt": 1})
    results = {}
    for name, rows in (("stanford-test", test_rows), ("upenn-external", upenn_rows)):
        tokens = encoded(rows, tok, plan["max_length"])
        results[name] = evaluate(model, rows, tokens, tok, torch, device, plan["max_length"], ROOT / name, batch_size=plan["batch_size"])
        print(json.dumps({"cohort": name, "metrics": results[name]}), flush=True)
    write_json(ROOT / "final-evaluation-complete.json", {"completed": True, "selected_variant": chosen["selected_variant"], "results": results,
        "evaluation_passes_per_cohort": 1, "training_or_tuning_after_test": False, "application_integration": False})


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("phase", choices=("download", "smoke", "lengths", "capacity", "train", "select", "evaluate"))
    parser.add_argument("--variant", choices=("baseline", "weighted"))
    args = parser.parse_args()
    isolate(offline=args.phase != "download")
    try:
        if args.phase == "train":
            if args.variant is None:
                parser.error("--variant required for train")
            train(args.variant)
        else:
            {"download": download, "smoke": smoke, "lengths": lengths, "capacity": capacity,
             "select": select, "evaluate": final_evaluate}[args.phase]()
    except Exception as error:
        write_json(ROOT / f"failure-{args.phase}-{args.variant or 'none'}.json", {"phase": args.phase, "variant": args.variant,
            "error_type": type(error).__name__, "message": str(error), "created_at_utc": datetime.now(timezone.utc).isoformat()})
        raise


if __name__ == "__main__":
    main()
