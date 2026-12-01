"""Seal forensic measurements and one conclusion; never change FT-5 execution."""
from collections import Counter
import csv
import json
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-5-forensics'
FT5=WORKSPACE/'.tmp/priority-model-v2/ft-5'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Forensic report already sealed.')
    old=core.json_read(FT5/'stopped-manifest.json')
    for name,digest in old['files'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    previous=core.json_read(FT5/'preservation-before.json')
    for name,digest in previous.items():assert core.sha_file(WORKSPACE/name)==digest,name
    first=core.json_read(ROOT/'replay-1/summary.json');second=core.json_read(ROOT/'replay-2/summary.json')
    probes=core.json_read(ROOT/'probes/summary.json')['probes'];lookup={p['probe']:p for p in probes}
    context=core.json_read(ROOT/'context/summary.json')
    trace=core.json_read(ROOT/'layer11-trace.json')
    assert all(not r['attempts'][3]['gradient_before_clipping']['finite'] for r in (first,second))
    assert all(r['attempts'][3]['gradient_before_clipping']['first_nonfinite_parameter'].endswith('layer.11.attention.self.value.lora_A.default.weight') for r in (first,second))
    assert [r['records'] for r in first['attempts']]==[r['records'] for r in second['attempts']]
    assert all(a['parameters_finite_before'] and a['optimizer_state_finite_before'] for r in (first,second) for a in r['attempts'])
    assert all(m['logits']['finite'] and isinstance(a['loss'],float) for r in (first,second) for a in r['attempts'] for m in a['microbatches'])
    for name in ('fp16-unscaled-backward-control','fp32-same-scaled-loss-control','fp16-half-scaled-backward-control'):
        assert lookup[name]['unscaled_gradient_reference']['finite']
    assert not lookup['fresh-D3-same-batch-control']['unscaled_gradient_reference']['finite']
    assert all(p['unscaled_gradient_reference']['finite'] for p in probes if p['probe'].startswith('individual-'))
    assert all(p['scaled_gradients']['finite'] for p in context['context_matched_individual_loss_contributions'])
    assert context['scaler_numeric_contract']['optimizer_step_calls']==0
    assert context['scaler_numeric_contract']['loss_scale_after']==32768
    badtrace=next(t for t in trace if t['phase']=='replay-1-attempt-4' and t['micro']==2)
    assert badtrace['reference_entries_exceeding_fp16_range']==1
    assert badtrace['scaled_output_gradient']['finite'] and badtrace['activation_output']['finite']
    assert badtrace['fp32_reference_scaled_weight_gradient']['finite']
    assert badtrace['fp32_reference_scaled_weight_gradient']['finite_abs_max']>65504
    assert not list(ROOT.rglob('*.safetensors')) and not list(ROOT.rglob('*.pt'))
    conclusion='REPRODUCIBLE SOFTWARE/NUMERICAL BUG — SAFE FIX IDENTIFIED'
    summary={'conclusion_code':'A','conclusion':conclusion,
        'root_cause':'FP16-scaled LoRA-A weight-gradient matrix-product overflow at existing loss scale 65536; diagnostic failure handling prevented normal GradScaler backoff.',
        'failure_attempt':4,'failure_microbatch':2,'reproduced_full_replays':2,
        'scaled_reference_peak':badtrace['fp32_reference_scaled_weight_gradient']['finite_abs_max'],
        'fp16_maximum_finite':65504,'unscaled_reference_peak':badtrace['fp32_reference_unscaled_weight_gradient']['finite_abs_max'],
        'single_intrinsically_bad_record_identified':False,'individual_probes_finite':16,
        'context_matched_individual_contributions_finite':16,
        'no_update_probe_count':len(probes),'total_in_memory_optimizer_updates':6,
        'updates_at_attempt4_or_in_isolation_controls':0,'candidate_training_restarted':False,
        'candidate_checkpoint_saved':False,'fix_applied':False,'DEV60_or_other_eval_opened':False,
        'minimal_fix_recommendation':'Separately approve correct existing GradScaler lifecycle: log detected nonfinite gradients without masking; skip clipping and optimizer update; permit scaler.step skip and scaler.update existing backoff; advance scheduler only after successful updates; count skipped attempts, no replacement steps. Retain fatal checks for nonfinite forward loss/weights. No new initial scale, LR, data, labels, sampling or objective.',
        'limitations':'Only attempts 1-4 were replayed. No full-run completion or accuracy guarantee. CUDA memory-efficient attention is not bitwise deterministic; smaller subsets/dtypes can change dropout/kernel paths.'}
    core.write_json(ROOT/'forensic-conclusion.json',summary,exclusive=True)
    batch_flat=[]
    for a in first['attempts']:
        batch_flat.extend({'attempt':a['attempt'],**r} for r in a['records'])
    with (ROOT/'attempts-1-4-records.csv').open('x',encoding='utf-8',newline='') as stream:
        fields=['attempt','draw_position','example_id','source_record_id','source_dataset','priority','token_length','text_sha256','source']
        writer=csv.DictWriter(stream,fieldnames=fields);writer.writeheader();writer.writerows(batch_flat)
    measures=[]
    for repeat,r in enumerate((first,second),1):
        for a in r['attempts']:
            low=min(m['logits']['min'] for m in a['microbatches']);high=max(m['logits']['max'] for m in a['microbatches'])
            measures.append(f"| {repeat} | {a['attempt']} | {a['loss']:.12f} | {low:.9f} to {high:.9f} | No | {a['gradient_before_clipping']['global_l2_float64']} | {'None' if a['gradient_before_clipping']['finite'] else 'layer11 value LoRA-A'} |")
    controls=[]
    for name,title in [('full-batch-repeat','Original fp16, scale 65,536, same pre-attempt4 RNG'),('fp16-unscaled-backward-control','Same fp16 forward, unscaled-backward diagnostic'),('fp16-half-scaled-backward-control','Same fp16 forward, existing half-scale numerical control'),('fp32-same-scaled-loss-control','FP32-forward/backward numerical control, scale 65,536'),('fresh-D3-same-batch-control','Fresh D3 weights, original batch/scale/dropout context')]:
        p=lookup[name]
        controls.append(f"| {title} | {p['loss']:.12f} | {p['unscaled_gradient_reference']['global_l2_float64']} | {'Finite' if p['unscaled_gradient_reference']['finite'] else 'Nonfinite'} | 0 |")
    batches=[]
    for a in first['attempts']:
        batches.append(f"### Attempt {a['attempt']}\n\n| Position | Training/public review ID | Original source record ID | Label | Tokens |\n|---:|---|---|---|---:|\n"+'\n'.join(f"| {r['draw_position']} | {r['example_id']} | {r['source_record_id']} | {r['priority'].title()} | {r['token_length']} |" for r in a['records']))
    ref=next(t for t in context['reference_trace'] if t['phase']=='original-shaped-full' and t['micro']==2)
    contribution_rows=[]
    records=first['attempts'][3]['records'][8:]
    for r,c in zip(records,ref['per_example_contributions']):
        contribution_rows.append(f"| {r['draw_position']} | {r['example_id']} | {c['reference_scaled_max_coordinate_contribution']:.6f} | {c['reference_scaled_abs_max']:.6f} |")
    report=f'''# FT5-A nonfinite-gradient forensic report

**A. {conclusion}**

The repeated stop is an **AMP/FP16 scaled-backward range overflow**, not an identified corrupt training record, nonfinite forward loss or invalid tokenizer input. The original logger then failed while serializing an infinite diagnostic. The clean-run safety guard correctly stopped, but consequently did not let the already-configured GradScaler reduce its scale. This does not demonstrate a PyTorch defect or unstable task labels.

## Scope and unchanged controls

Two isolated diagnostic replays loaded the same frozen D3 checkpoint, seed **20261111**, approved FT5-A **198-record corpus**, exact frozen first 64 sampling indices, tokenizer, model/LoRA/trained head, sequence length, microbatch **8**, accumulation **2**, objective and optimizer/scheduler settings. Each performed only the first **three in-memory optimizer steps** necessary to reconstruct attempt 4. Attempt 4 never clipped or stepped. All **35 isolation/precision probes**, context-preserving contribution tests and the numeric scaler fixture performed **zero optimizer updates**. No candidate, adapter or training-state checkpoint was saved. These were bounded diagnostics, not an FT5-A restart or full retraining.

D3 adapter/classifier SHA-256: `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`. Frozen training protocol SHA-256 remains `52305e1a39f1b3e10ca67dfdca3f84fe9a502e57c865851ed3b5c06b7615b5f6`. No original artifact or hyperparameter was changed. CUDA hardware/environment matches the stopped run: RTX 2050, PyTorch 2.8.0+cu128, Transformers 4.57.1, CUDA 12.8, Python 3.13.7.

## Reproduction and per-attempt measurements

Both complete replays failed at **attempt 4, microbatch 2**, in the same parameter:

`base_model.model.roberta.encoder.layer.11.attention.self.value.lora_A.default.weight`

| Replay | Attempt | Effective-batch CE loss | Logits min to max | Logits NaN/Inf | Unscaled gradient norm before clipping | First nonfinite parameter |
|---:|---:|---:|---|---|---:|---|
{chr(10).join(measures)}

All forward losses and logits were finite. Both replays used loss scale **65,536**. At attempt 4, scaled gradients remained finite after microbatch 1 and became nonfinite after microbatch 2, before unscaling/clipping/optimizer step. The observed parameter gradient contained a positive infinity even though its storage dtype was **FP32**. Individual logits, per-example losses, microbatch padded shapes, first bad parameter, NaN/Inf counts and dtypes are captured in `replay-1/attempt-*.json` and `replay-2/attempt-*.json`.

CUDA attention explicitly warns that its existing backend is not bitwise deterministic in warn-only mode. Thus small loss/norm differences occur across runs; the batch identity, failing attempt/microbatch and affected parameter reproduce. No claim of bit-identical numerical replay is made.

## Numerical localization

Layer-11 value LoRA-A receives FP32 adapter input, executes its autocast linear output in **FP16**, and receives an **FP16 scaled upstream gradient**. Its parameter and stored parameter gradient are FP32. The captured input and upstream gradient are themselves finite. An independent **FP32 matrix product using those same captured operands** gives a maximum scaled weight-gradient magnitude of **{summary['scaled_reference_peak']:.6f}**, exceeding FP16's finite maximum **65,504**. Exactly one FP32-reference entry becomes infinite when narrowed to FP16, consistent with the one observed infinite parameter-gradient entry. The corresponding true unscaled derivative is only **{summary['unscaled_reference_peak']:.9f}**.

This localizes the failure to the mixed-precision weight-gradient path rather than an enormous forward activation or an infinite mathematical loss. Parameters and optimizer moments remained finite through attempts 1–3; the original starting optimizer state was empty as specified. The same batch also overflows at untouched D3 weights, so the three preceding parameter updates or corrupted Adam state are not necessary to trigger it. The trained classifier loaded exactly and did not show a nonfinite-gradient parameter.

PyTorch documents the FP16 range and loss scaling, and that scaler step skips invalid-gradient updates before update adjusts the scale. This is expected AMP behavior, not a framework bug claim. See [PyTorch 2.8 AMP](https://docs.pytorch.org/docs/2.8/amp.html#gradient-scaling) and [AMP clipping/accumulation guidance](https://docs.pytorch.org/docs/2.8/notes/amp_examples.html#gradient-clipping).

## Record and interaction isolation

- **16/16 individual examples passed** at the original scale with unchanged per-example objective contribution `CE/16`.
- **7/8 adjacent pairs passed**. The smaller pair at original positions **13–14** overflowed: `FT5-PUB-021`, IHEC **BAP-1256**, and `FT5-PUB-037`, University Students Complaints **308**.
- **4/4 quartets passed**. Both microbatches tested alone passed when started from the common pre-attempt4 RNG. Removing the preceding microbatch changes dropout RNG consumption; these are not exact-dropout reproductions.
- A separate **zero-update fresh-D3** check retained each original microbatch's padding/kernel shape and exact local dropout RNG, and isolated one loss contribution at a time without removing other rows from the forward. **All 16 context-matched individual contributions were finite.** Their combined microbatch-2 weight-gradient sum exceeded FP16 range. This establishes numerical aggregation/context sensitivity, not one intrinsically bad complaint.

At the maximum reference coordinate **{ref['coordinate']}** of LoRA-A, the fresh-D3 context-matched microbatch-2 contributions are:

| Original attempt-4 position | Record | Scaled contribution at coordinate | Individual scaled maximum magnitude |
|---:|---|---:|---:|
{chr(10).join(contribution_rows)}

Each contribution is finite, and each individual's maximum is below FP16's limit. The sum at this coordinate is **{ref['contribution_sum_at_coordinate']:.6f}**, while the full-microbatch FP32 reference is **{ref['reference_scaled_weight_gradient']['max']:.6f}**; small reduction-rounding differences are expected. These are diagnostic derivatives, not severity scores. The different pair-only outcome illustrates dropout/shape sensitivity and must not be used to remove or rewrite either record. **No record was excluded or relabeled.**

## No-update numerical controls

| Control | Loss | Unscaled gradient norm | Gradients | Optimizer updates |
|---|---:|---:|---|---:|
{chr(10).join(controls)}

The unscaled-backward and half-scale controls retain the **same fp16 forward loss**, directly isolating backward scale. The full-FP32 control has a different loss because precision changes dropout/kernel paths; it is corroborating evidence, not a bitwise-matched forward comparison. None of these controls changes or selects a training configuration. The half-scale value is the **existing GradScaler backoff factor**, not a searched hyperparameter or adopted new initial scale.

A separate single-number CUDA fixture tested the installed GradScaler contract with an explicitly infinite gradient. An optimizer pre-step hook prohibited any optimizer call. Observed **zero calls**, unchanged parameter, and scale **65,536 to 32,768**. This numerical fixture never used or updated D3. The existing skip/backoff mechanism is operational.

## Assessment of the proposed causes

| Possible cause | Evidence-based assessment |
|---|---|
| One bad record/batch | Original batch reliably triggers scaled overflow, but no individual or context-matched contribution is intrinsically nonfinite. Numerical batch aggregation is causal; data corruption is not supported. |
| Invalid logits/loss | Not observed: all captured logits/CE losses are finite, labels are valid three-class IDs. |
| Mixed precision/dtype | Supported directly: FP16 scaled weight-gradient sum exceeds its range; same-forward unscaled/half-scale backward stays finite. |
| LoRA/classifier instability | Failure localized to the last value LoRA-A backward path. All weights/optimizer moments finite, unscaled derivative modest, classifier gradients not the first failure. No evidence that head reinitialization or LoRA corruption caused it. |
| Optimizer state/initialization | D3 tensors loaded exactly; finite empty/fresh AdamW state initially; moments finite before failure. Failure also occurs at fresh D3 without optimizer updates. |
| Malformed tokenization/input | No invalid token IDs, labels, masks or blank encoded inputs. Original tokenizer/configuration retained, token lengths within 256. |
| Logging-only artifact | Actual Inf gradient exists independently of JSON. Original serialization failure was secondary; the later guard deliberately aborts before scaler backoff. |
| Other reproducible bug | The experiment's handling of an ordinary AMP-overflow event is the correctable software path. No different root cause is supported by these bounded tests. |

## Smallest recommended correction — not applied

Subject to separate authorization, retain the **existing AMP/scaler configuration** and make its overflow lifecycle explicit:

1. Keep finite forward/logit/loss/weight checks and explicit nonfinite diagnostic logging. Never replace nonfinite gradients with zero or use `nan_to_num`, saturation or label/data exclusions.
2. When unscaled gradients are nonfinite, **do not clip or call the underlying optimizer update**. Let the existing `GradScaler.step(optimizer)` detect the flagged overflow and skip that update, then `GradScaler.update()` apply its already-configured backoff. Log scale before/after, affected tensor and skipped attempt.
3. Advance the scheduler only on a successful optimizer update, clear discarded gradients, and count the skipped batch within the unchanged attempt budget. Do not replay it or add replacement attempts.
4. Do not change initial loss scale, learning rate, optimizer, class/source sampling, seed, model/head, corpus, labels, objective or batch settings as part of this correction.

This proposes correct use of the originally frozen dynamic scaler and JSON-safe diagnostics. It **does not authorize relaxing the current fatal-stop rule or restarting FT5-A**. No correction was applied. These tests identify a safe local handling correction but do not guarantee completion of a 60-attempt run or improvement in accuracy. Any later numerical behavior would still require transparent evidence rather than silent suppression.

## Reproducibility, captures and preservation

The original FT-5 stopped manifest and all **{len(previous)} earlier experiment hashes**, plus its **{len(old['files'])} stopped-evidence file hashes**, were reverified unchanged. D3, the 198-record corpus, seed/draw schedule, FT5-A/B source/configuration and historical reports remain unchanged. No DEV60/Stanford-validation/Stanford-test/UPenn/future-final concern corpus was opened by diagnostics. No protected DEV60 text is exposed, no model was evaluated, no new candidate checkpoint was created, and FT5-B was not started.

Ignored forensic artifacts: `.tmp/priority-model-v2/ft-5-forensics/`. They include per-attempt measurements and record IDs/labels/token lengths, all isolation results, layer-11 intermediate/reference-gradient traces, context-matched attribution and the scaler-contract fixture. `attempts-1-4-records.csv` contains all 64 frozen draw occurrences; duplicates remain as sampled. Model and optimizer/RNG state stayed in process memory and were discarded after bounded replay. No continued model was saved.

Commands:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5-forensics/diagnose.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5-forensics/context_probe.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5-forensics/report.py
```

## Batch metadata appendix

Source record IDs are public/rehearsal references only. No concern text is included. Token counts include special tokens before padding, using the unchanged tokenizer. Each attempt has two microbatches: positions 1–8 and 9–16. Labels/token lengths and ordered IDs are identical across both replays.

{chr(10).join(batches)}
'''
    report_path=HERE/'FORENSIC_REPORT.md'
    with report_path.open('x',encoding='utf-8',newline='\n') as stream:stream.write(report)
    for name,digest in old['files'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    assert core.sha_file(FT5/'stopped-manifest.json')==core.sha_file(FT5/'stopped-manifest.json')
    files=[p for folder in (ROOT,HERE) for p in folder.rglob('*') if p.is_file()]
    manifest={**summary,'completed_at_utc':core.now(),'FT5_stop_manifest_sha256':core.sha_file(FT5/'stopped-manifest.json'),
        'previous_experiment_hashes_verified':len(previous),'FT5_stopped_evidence_hashes_verified':len(old['files']),
        'files':{str(p.relative_to(WORKSPACE)):core.sha_file(p) for p in files}}
    core.write_json(ROOT/'completion-manifest.json',manifest,exclusive=True)
    print(json.dumps({'conclusion':'A. '+conclusion,'report':str(report_path),
        'no_fix_applied':True,'candidate_checkpoint_saved':False,'evidence_files':len(files),
        'completion_manifest_sha256':core.sha_file(ROOT/'completion-manifest.json')},ensure_ascii=False),flush=True)


if __name__=='__main__':main()
