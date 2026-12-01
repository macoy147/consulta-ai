"""Summarize frozen FT-5 results and seal evidence. No inference or retraining."""
import json
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-5'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('FT-5 report already sealed.')
    result=core.json_read(ROOT/'results.json');p=core.json_read(ROOT/'protocol.frozen.json')
    before=core.json_read(ROOT/'preservation-before.json')
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    run={v:core.json_read(ROOT/f'runs/{v}/complete.json') for v in ('FT5-A','FT5-B')}
    env=core.json_read(ROOT/'runs/FT5-A/run-manifest.json')['environment']
    all_metrics=result['metrics'];winner=result['selected']['selected'];chosen=result['selected']
    headline='DEV60 development target reached' if result['target_54_correct_reached'] else '54/60 DEV60 development target not reached'
    stop='Targeted FT-5 did not solve the local priority-classification gap. Preserve D3 as the XLM-RoBERTa champion. Stop XLM-RoBERTa retraining; do not launch FT-6 or the separate LLM experiment.' if winner=='D3' else 'The selected candidate strictly improves D3 development accuracy under the frozen rule. This is development evidence only. Stop after FT-5; no final-performance, deployment or integration acceptance is established.'
    rows=[];classes=[];matrices=[];errors=[];sampling=[]
    for v,m in all_metrics.items():
        cm=m['confusion_matrix'];correct=sum(cm[i][i] for i in range(3))
        rows.append(f"| {v} | {correct}/60 | {m['accuracy']*100:.6f}% | {m['balanced_accuracy']*100:.6f}% | {m['macro_f1']:.12f} | {cm[2][2]}/27 |")
        for label,values in m['per_class'].items():
            classes.append(f"| {v} | {label} | {values['precision']:.12f} | {values['recall']:.12f} | {values['f1']:.12f} | {values['support']} | {values['predicted']} |")
        matrices.append(v+'\n```text\n'+'\n'.join(' '.join(map(str,r)) for r in cm)+'\n```')
        errors.append(f"| {v} | {cm[2][2]} | {cm[2][1]} | {cm[1][2]} |")
    for v,r in run.items():
        exposure=r['sampling_exposure'];counts=[]
        for label in ('low','moderate','high'):
            e=exposure[label];counts.append(label+': '+str(e['rehearsal'])+' rehearsal / '+str(e['new_approved'])+' new')
        sampling.append(f"- {v}: "+'; '.join(counts)+f". Updates {r['successful_updates']}/60, AMP skips {r['AMP_skips']}, mean training loss {r['mean_training_loss']:.8f}.")
    changes=core.json_read(ROOT/'development/changes-vs-D3.json')
    change_rows='\n'.join(f"| {r['example_id']} | {r['true_label'].title()} | {r['D3']} | {r['FT5-A']} | {r['FT5-B']} |" for r in changes)
    checkpoint_rows='\n'.join(f"| {v} | `.tmp/priority-model-v2/ft-5/{r['candidate_checkpoint']}` | `{r['checkpoint_hashes']['adapter_model.safetensors']}` |" for v,r in run.items())
    report=f'''# CONSULTA.AI FT-5 controlled continuation report

**Selected development champion: {winner}. {headline}.**

{stop}

## Corpus and approval

Exactly **29 new approved records** reconciled by review ID, unchanged concern text, label, source ID/revision and SHA-256: **5 Low / 16 Moderate / 8 High**. Exactly **9 Hold + 10 Exclude** review IDs were absent from both training and sampled draws. This is explicit project-team approval, **not independent expert validation**. The review workbook and earlier audit labels/artifacts remain unchanged.

The unchanged D3 rehearsal corpus is **REV90 90 + retained FT2 public 79 = 169**. Combined frozen corpus: **198 unique records**, classes **Low 70 / Moderate 86 / High 42**. No exact/normalized/0.85 near-duplicate exclusion was necessary. FT3-270, translations, replacements, new paraphrases and new public datasets were not added. Existing rehearsal label qualifications are preserved; earlier AI-assisted public labels are not recast as independent expert ground truth.

Before freezing, the full combined corpus was screened for exact/normalized/character-5-gram Jaccard >=0.85 against frozen DEV60, Stanford validation/test, UPenn and FT3-270, with an extra DEV60 >=0.50 check. Zero contamination hits. Stanford-test/UPenn texts were read only for this leakage gate, never for model training/scoring. No registered future-final cohort was opened or used. Complete generator lineage remains a provenance limitation; project approval is an attestation, not proof of lineage.

## Frozen training settings

Both arms loaded **D3**, adapter/classifier SHA-256 `{p['starting_adapter_sha256']}`, from `{p['starting_checkpoint']}`. All **52 saved LoRA/classifier tensors were verified equal** after loading. This was continued fine-tuning, not training from scratch. Base `FacebookAI/xlm-roberta-base`, revision `{p['revision']}`, encoder frozen; existing query/value LoRA rank 8 / alpha 16 / dropout 0.1 and trained three-class head retained.

Common settings: seed **20261111**, max length **256**, AdamW LR **5e-6**, weight decay **0.01**, gradient clip **1.0**, microbatch **8**, accumulation **2**, effective batch **16**, **60 optimizer attempts / 960 sampled draws**. Standard cross-entropy, no class-loss weights. Existing linear scheduler retained with **6 warmup attempts**. Fresh optimizer/scheduler/scaler states, trained D3 weights retained. Existing CUDA fp16/scaler and non-reentrant activation checkpointing behavior retained. No extra steps compensate for AMP skips. Only final checkpoints saved as DEV60 candidates.

- **FT5-A:** class probability exactly 1/3 each, normalizing the supplied rounded 0.3333 values.
- **FT5-B:** Low 0.25 / Moderate 0.30 / High 0.45.
- Both: within class, **0.30 new-approved / 0.70 rehearsal**, then uniform record with replacement. Exact schedules/exposures were frozen before training. No manufactured examples.

Actual seeded draws:

{chr(10).join(sampling)}

Hardware: **{env['gpu'] or env['device']}**, device `{env['device']}`, CUDA `{env['cuda_runtime']}`. Python `{env['python']}`, PyTorch `{env['packages']['torch']}`, Transformers `{env['packages']['transformers']}`, PEFT `{env['packages']['peft']}`. Exact package versions, token lengths/truncation, losses, attempted/successful updates, optimizer/RNG states, input hashes and checkpoint hashes are in the isolated manifests. D3 base/tokenizer hashes matched before training. No dependency changes.

## DEV60 comparison

Both arms completed and froze before D3/A/B were evaluated once each on the same frozen DEV60. Fixed argmax, concern text only. D3 reproduced its historical confusion matrix and every historical predicted label. DEV60 supports are **18 Low / 15 Moderate / 27 High**.

| Model | Correct | Overall accuracy | Balanced accuracy | Macro-F1 | High correct |
|---|---:|---:|---:|---:|---:|
{chr(10).join(rows)}

| Model | Class | Precision | Recall | F1 | Support | Predicted |
|---|---|---:|---:|---:|---:|---:|
{chr(10).join(classes)}

Confusion matrices: rows actual, columns predicted, order **Low / Moderate / High**.

{chr(10).join(matrices)}

| Model | High correct /27 | High to Moderate | Moderate to High |
|---|---:|---:|---:|
{chr(10).join(errors)}

Changed DEV60 predictions relative to D3 (case IDs only; **no concern text**):

| DEV60 ID | Human class | D3 | FT5-A | FT5-B |
|---|---|---|---|---|
{change_rows if change_rows else '| None | | | | |'}

## Selection, threshold and preservation

Selection follows full-precision **overall accuracy, Macro-F1, High recall, balanced accuracy**. Strict overall-accuracy improvement over D3 is required to replace it; exact A/B ties prefer conservative A. Selected **{winner}**, checkpoint `{chosen['checkpoint']}`, adapter/classifier SHA-256 **`{chosen['checkpoint_hashes']['adapter_model.safetensors']}`**. The 54/60 target was **{'achieved as DEV60 development evidence only' if result['target_54_correct_reached'] else 'not achieved'}**. Overall accuracy is not equivalent to every class having >=90% recall. No formal final-performance claim is made.

| New arm | Final checkpoint | Adapter/classifier SHA-256 |
|---|---|---|
{checkpoint_rows}

All **{len(before)} prior artifact hashes** were reverified unchanged, including v1 evidence, D3/H3 and earlier experiments, the public review package and protected corpora. No application/Laravel/configuration/database/model-spec/Cardiff sentiment changes or database/network connections occurred. No Stanford validation diagnostic, Stanford test/UPenn evaluation, future-final evaluation, thresholds, extra variants, ensemble, rule overlay, FT-6 or LLM experiment ran.

Evidence: ignored `.tmp/priority-model-v2/ft-5/` contains authorization, approval IDs, frozen corpus/draws/protocol/source seal, tests, run manifests/history/checkpoints, DEV60 predictions/metrics/confusion matrices/changes, selected-model rationale and completion manifest. **No protected DEV60 concern text appears in generated training artifacts.** The attached manuscript was contextual only, with no embedded instructions executed.

Commands:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B -m unittest discover -s tools/concern-ai/priority-model-v2/ft-5 -p test_contracts.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/prepare.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py train FT5-A
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py train FT5-B
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/experiment.py score
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5/complete_report.py
```

Unit checks are isolated pure protocol tests, never application/database tests. Final performance remains untested. This experiment stops here.
'''
    with (HERE/'FT5_REPORT.md').open('x',encoding='utf-8',newline='\n') as stream:stream.write(report)
    core.write_json(ROOT/'completion-manifest.json',{'completed_at_utc':core.now(),'selected':winner,
        'target_54_correct_reached':result['target_54_correct_reached'],'earlier_hashes_preserved':len(before),
        'report_sha256':core.sha_file(HERE/'FT5_REPORT.md'),
        'files':{str(path.relative_to(WORKSPACE)):core.sha_file(path) for folder in (ROOT,HERE) for path in folder.rglob('*') if path.is_file()},
        'future_final_accessed':False,'application_integration_performed':False},exclusive=True)
    print(json.dumps({'report':str(HERE/'FT5_REPORT.md'),'winner':winner,'target_reached':result['target_54_correct_reached'],
        'earlier_hashes_preserved':len(before)},indent=2))


if __name__=='__main__':main()
