"""Report the completed authorized AMP-corrected FT-5; no inference or tuning."""
from collections import Counter
import json
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-5'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import train as ft1


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Completed FT-5 already sealed.')
    authorization=core.json_read(ROOT/'amp-lifecycle-authorization.json')
    before=core.json_read(ROOT/'preservation-before.json')
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    for name,digest in authorization['archive_hashes'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    for name,digest in authorization['forensic_files'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    forensic=WORKSPACE/'.tmp/priority-model-v2/ft-5-forensics/completion-manifest.json'
    assert core.sha_file(forensic)==authorization['forensic_completion_sha256']
    assert core.sha_file(ROOT/'protocol.frozen.json')==authorization['protocol_sha256']
    p=core.json_read(ROOT/'protocol.frozen.json');result=core.json_read(ROOT/'results.json')
    selected=result['selected'];metrics=result['metrics'];winner=selected['selected']
    runs={v:core.json_read(ROOT/f'runs/{v}/complete.json') for v in ('FT5-A','FT5-B')}
    histories={v:core.json_read(ROOT/f'runs/{v}/history.json') for v in runs}
    environments={v:core.json_read(ROOT/f'runs/{v}/run-manifest.json') for v in runs}
    initial_scalers={v:environments[v]['initial_GradScaler_state'] for v in runs}
    assert initial_scalers['FT5-A']==initial_scalers['FT5-B']
    assert initial_scalers['FT5-A']['scale']==65536. and initial_scalers['FT5-A']['backoff_factor']==.5
    approval=core.json_read(ROOT/'approval-registration.json');corpus=core.read_records(ROOT/'training/corpus.frozen.jsonl')
    assert len(corpus)==198 and Counter(r['priority'] for r in corpus)=={'low':70,'moderate':86,'high':42}
    assert len(approval['approved'])==29 and len(approval['hold'])==9 and len(approval['excluded'])==10
    assert {r['example_id'] for r in corpus if r['ft5_source']=='new_approved'}==set(approval['approved'])
    forbidden=set(approval['hold'])|set(approval['excluded'])
    assert not forbidden&{r['example_id'] for r in corpus}
    overflow_rows=[];run_rows=[];sampling_rows=[];checkpoint_rows=[];metric_rows=[];class_rows=[];error_rows=[];matrices=[]
    for v,r in runs.items():
        h=histories[v];assert len(h)==60 and [e['attempt'] for e in h]==list(range(1,61))
        assert r['optimizer_attempts']==60 and r['successful_updates']+r['AMP_skips']==60
        assert ft1.checkpoint_hashes(ROOT/r['candidate_checkpoint'])==r['checkpoint_hashes']
        draws=core.read_records(ROOT/f'runs/{v}/sampling-provenance.jsonl')
        frozen=core.json_read(ROOT/f'training/{v}.draws.frozen.json')
        assert len(draws)==960 and all(d['example_id']==corpus[i]['example_id'] for d,i in zip(draws,frozen['indices']))
        assert not forbidden&{d['example_id'] for d in draws}
        assert environments[v]['settings']['starting_adapter_sha256']==p['starting_adapter_sha256']
        assert environments[v]['starting_all_52_adapter_classifier_tensors_exact'] is True
        for e in h:
            assert e['discarded_gradients_cleared'] and e['scheduler_advanced']==(not e['optimizer_update_skipped'])
            assert e['underlying_optimizer_calls']==(0 if e['AMP_skipped'] else 1)
            if e['AMP_skipped']:
                assert not e['clipping_performed'] and e['scale_after']<e['scale_before'] and e['affected_parameters']
                for a in e['affected_parameters']:
                    overflow_rows.append(f"| {v} | {e['attempt']} | {e['scale_before']:g} | {e['scale_after']:g} | `{a['parameter']}` | {a['positive_infinity']} / {a['negative_infinity']} / {a['nan']} | Yes |")
        run_rows.append(f"| {v} | 60 | {r['successful_updates']} | {r['AMP_skips']} | {r['mean_training_loss']:.9f} | {h[-1]['learning_rate_after_attempt']:.12g} |")
        for label,e in r['sampling_exposure'].items():
            sampling_rows.append(f"| {v} | {label.title()} | {e['rehearsal']} | {e['new_approved']} | {e['rehearsal']+e['new_approved']} |")
        checkpoint_rows.append(f"| {v} | `.tmp/priority-model-v2/ft-5/{r['candidate_checkpoint']}` | `{r['checkpoint_hashes']['adapter_model.safetensors']}` |")
    for v,m in metrics.items():
        cm=m['confusion_matrix'];correct=sum(cm[i][i] for i in range(3))
        metric_rows.append(f"| {v} | {correct}/60 | {m['accuracy']*100:.6f}% | {m['balanced_accuracy']*100:.6f}% | {m['macro_f1']:.12f} | {'PASS' if correct>=54 else 'FAIL'} |")
        error_rows.append(f"| {v} | {cm[2][2]}/27 | {cm[2][1]} | {cm[1][2]} |")
        for name,c in m['per_class'].items():
            class_rows.append(f"| {v} | {name} | {c['precision']:.12f} | {c['recall']:.12f} | {c['f1']:.12f} | {c['support']} | {c['predicted']} |")
        matrices.append(f"{v}\n```text\n"+'\n'.join(' '.join(map(str,line)) for line in cm)+'\n```')
    changes=core.json_read(ROOT/'development/changes-vs-D3.json')
    change_rows='\n'.join(f"| {r['example_id']} | {r['true_label'].title()} | {r['D3']} | {r['FT5-A']} | {r['FT5-B']} |" for r in changes)
    target=result['target_54_correct_reached']
    outcome='DEV60 development target reached' if target else 'DEV60 development target not reached'
    if winner=='D3':
        interpretation='Targeted FT-5 did not solve the local priority-classification gap. D3 remains the XLM-RoBERTa development champion. Stop XLM-RoBERTa retraining; no FT-6 or LLM experiment is authorized or performed here.'
    else:
        interpretation=f'{winner} strictly beats D3 overall accuracy and is the development champion under the frozen order. This is development/model-selection evidence only, not final accepted accuracy or permission to integrate. No further experiment is performed.'
    env=environments['FT5-A']['environment']
    report=f'''# CONSULTA.AI corrected FT-5 execution report

**Selected development champion: {winner}. {outcome}.**

{interpretation}

## Corpus and preserved protocol

Exactly **29 approved new public concerns** were eligible: **5 Low / 16 Moderate / 8 High**. All **9 Hold + 10 Exclude** IDs were absent from both the training corpus and both 960-draw schedules. D3 rehearsal remains **REV90 90 + retained FT2 public 79 = 169**. Total **198 unique records**, **70 Low / 86 Moderate / 42 High**. No corpus, label, source ID/hash, record selection, sampling schedule or objective changed. Approval is project-team approval, **not independent expert validation**.

Both arms independently loaded frozen **D3**, not each other and not raw XLM-R. D3 adapter/classifier SHA-256: `f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8`. All **52** saved LoRA/classifier tensors were verified equal after loading. Base `FacebookAI/xlm-roberta-base`, revision `e73636d4f797dec63c3081bb6ed5c7b0bb3f2089`, frozen encoder, existing query/value rank8 / alpha16 / dropout0.1 and trained three-class head retained. Classes remain Low, Moderate, High; Possible Urgent remains separate metadata.

Unchanged settings: **seed20261111; max length256; LR5e-6; AdamW; weight decay0.01; clip1.0; microbatch8; accumulation2; effective batch16; 60 attempts; 960 draws; standard cross-entropy; no class weights**. Existing linear schedule with six warmup attempts, CUDA fp16, GradScaler and non-reentrant activation checkpointing retained. **A** uses uniform classes. **B** uses **0.25 Low / 0.30 Moderate / 0.45 High**. Both use within-class **30% new-approved / 70% rehearsal** probability and uniform sampling with replacement. Initial scaler configurations match exactly: **scale65536, growth2, backoff0.5, growth interval2000**. No replacement attempts or replayed batches.

Original protocol SHA-256 remains **`{authorization['protocol_sha256']}`**. The sole authorized correction restores the existing scaler overflow lifecycle and explicit safety/logging. Original failed runs, source/seals, stop reports and all forensic evidence are preserved. Historical `FT5_REPORT.md` remains the technical-stop report; this corrected report supersedes it as the current execution result.

## AMP execution and safety

Nonfinite gradients are logged, never clamped, zero-substituted or passed through `nan_to_num`. For understood scaled Inf overflow, clipping is omitted; `GradScaler.step` skips the underlying optimizer call and `update` uses its existing backoff. Discarded gradients are cleared afterward. The scheduler advances only after a real optimizer update. Nonfinite forward logits/loss, weights, optimizer state, invalid scaler recovery, NaN gradients or nonfinite gradients without scale amplification remain fatal. No fatal condition occurred in the completed arms.

| Arm | Attempts | Successful optimizer calls | AMP skips | Mean training loss | Final scheduler LR |
|---|---:|---:|---:|---:|---:|
{chr(10).join(run_rows)}

Each skipped batch consumed one of the original 60 attempts. No update was applied for a skipped batch, no extra attempt was added, and the original 960 sampled IDs remain in exact order.

| Arm | Attempt | Scale before | Scale after | Affected parameter | +Inf / -Inf / NaN | Optimizer skipped |
|---|---:|---:|---:|---|---|---|
{chr(10).join(overflow_rows) if overflow_rows else '| None | | | | | | |'}

Actual fixed sampled exposures:

| Arm | Class | Rehearsal draws | New-approved draws | Total |
|---|---|---:|---:|---:|
{chr(10).join(sampling_rows)}

Hardware: **{env['gpu']}**, `{env['device']}`, CUDA **{env['cuda_runtime']}**, Python **{env['python']}**, PyTorch **{env['packages']['torch']}**, Transformers **{env['packages']['transformers']}**, PEFT **{env['packages']['peft']}**. Existing attention determinism remains warn-only; bitwise cross-run identity is not guaranteed. All 198 inputs fit at256 tokens (maximum254), so **zero training records were truncated**. No dependency/configuration/backend changes.

## Frozen DEV60 comparison

Both final checkpoints completed and were hash-frozen before the single authorized D3/A/B DEV60 comparison. Concern text only, fixed argmax, no threshold/calibration search. D3 reproduced its historical confusion matrix and every historical prediction. DEV60 supports remain **18 Low / 15 Moderate / 27 High**. It is repeatedly used development data, not an untouched final test.

| Model | Correct | Overall accuracy | Balanced accuracy | Macro-F1 | >=54/60 |
|---|---:|---:|---:|---:|---|
{chr(10).join(metric_rows)}

Per-class precision, recall and F1 are proportions; predicted counts give the prediction distribution:

| Model | Class | Precision | Recall | F1 | Support | Predicted |
|---|---|---:|---:|---:|---:|---:|
{chr(10).join(class_rows)}

Confusion matrices: rows actual / columns predicted, order **Low, Moderate, High**.

{chr(10).join(matrices)}

| Model | High correct | High to Moderate | Moderate to High |
|---|---:|---:|---:|
{chr(10).join(error_rows)}

Prediction changes relative to D3, case references only; no protected concern text:

| DEV60 ID | Human label | D3 | FT5-A | FT5-B |
|---|---|---|---|---|
{change_rows if changes else '| None | | | | |'}

## Selection, checkpoints and stop boundary

Selection used full precision in this frozen order: **overall accuracy, Macro-F1, High recall, balanced accuracy**. A new model must **strictly beat D3 accuracy** to replace it; exact A/B metric ties retain conservative A. Selected **{winner}**, path **`{selected['checkpoint']}`**, adapter/classifier SHA-256 **`{selected['checkpoint_hashes']['adapter_model.safetensors']}`**.

| Arm | Final checkpoint | Adapter/classifier SHA-256 |
|---|---|---|
{chr(10).join(checkpoint_rows)}

**{outcome}.** The target is **54/60 = 90% overall accuracy**; this is separate from every class having90% recall. No final accepted accuracy claim is made. No untouched final evaluation has occurred and no application integration is authorized or performed.

## Evidence and preservation

Eight isolated protocol/numeric-fixture tests passed. They check real scaler skip/backoff, unchanged nonfinite gradients before the skip, zero unsafe optimizer calls, no scheduler movement on skips, clearing discarded gradients, finite update behavior and fatal NaN/corrupt-state handling. No application/database tests were run.

All **{len(before)} prior experiment hashes**, **{len(authorization['forensic_files'])} forensic files** and **{len(authorization['archive_hashes'])} archived stopped-execution files** matched. Original failed attempts/code/seals/reports remain under ignored `failed-attempts/` and `execution-revisions/`. No old model or historical report was overwritten. All generated model weights and evaluation artifacts stay in ignored `.tmp/priority-model-v2/ft-5/`. Machine-readable approval, corpus, draws, protocol/source seals, history including every scale/skip, optimizer/scaler/RNG state, checkpoint hashes, DEV60 metrics/predictions/confusion matrices/changes, selection and completion evidence are preserved.

No DEV60 text entered training artifacts. No Stanford-test, UPenn or untouched future-final evaluation was run. No future-final cohort was opened. No Laravel, database, production configuration, concern worker, Cardiff sentiment model, model specification or application behavior changed. No FT-6, new public-data search, synthetic generation, hyperparameter/threshold/seed/class-weight changes, extra epochs, ensemble, rule overlay or LLM experiment occurred.

Commands:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B -m unittest discover -s tools/concern-ai/priority-model-v2/ft-5 -p 'test_*.py'
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py train FT5-A
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py train FT5-B
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py score
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/corrected_report.py
```

**Execution stops after this comparison. No further experimentation or integration.**
'''
    report_path=HERE/'FT5_CORRECTED_REPORT.md'
    with report_path.open('x',encoding='utf-8',newline='\n') as stream:stream.write(report)
    core.write_json(ROOT/'corrected-verification.json',{'both_arms_completed':True,'same_initial_scaler':initial_scalers,
        '60_attempts_and_960_frozen_draws_each':True,'approved29_only':True,'hold9_exclude10_not_used':True,
        'original_protocol_unchanged':True,'overflow_optimizer_calls_zero':True,'scheduler_only_successful_updates':True,
        'preserved_prior_hashes':len(before),'preserved_forensic_files':len(authorization['forensic_files']),
        'preserved_archive_files':len(authorization['archive_hashes']),'no_final_test_or_integration':True},exclusive=True)
    with (ROOT/'EXECUTION_STATUS.md').open('w',encoding='utf-8') as stream:
        stream.write(f'# FT-5 completed\n\nA and B completed and froze, then D3/A/B were evaluated once on DEV60. Champion: {winner}. {outcome}.\n\nCurrent report: tools/concern-ai/priority-model-v2/ft-5/FT5_CORRECTED_REPORT.md. No final test, FT-6 or integration. Prior stopped/forensic evidence preserved.\n')
    files=[path for folder in (ROOT,HERE) for path in folder.rglob('*') if path.is_file()]
    core.write_json(ROOT/'completion-manifest.json',{'completed_at_utc':core.now(),'selected':winner,'development_target_reached':target,
        'selected_adapter_sha256':selected['checkpoint_hashes']['adapter_model.safetensors'],
        'prior_experiment_hashes_preserved':len(before),'forensic_files_preserved':len(authorization['forensic_files']),
        'archived_stop_files_preserved':len(authorization['archive_hashes']),
        'files':{str(path.relative_to(WORKSPACE)):core.sha_file(path) for path in files},
        'final_test_accessed':False,'application_integration_performed':False},exclusive=True)
    print(json.dumps({'report':str(report_path),'winner':winner,'target_reached':target,
        'metrics':{v:{'correct':sum(m['confusion_matrix'][i][i] for i in range(3)),'accuracy':m['accuracy'],'macro_f1':m['macro_f1']} for v,m in metrics.items()},
        'selected_adapter_sha256':selected['checkpoint_hashes']['adapter_model.safetensors']},indent=2))


if __name__=='__main__':main()
