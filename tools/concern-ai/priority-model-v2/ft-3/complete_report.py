"""Verify saved FT-3 evidence and report aggregates; no model inference or training."""
from collections import Counter
import csv
import json
import os
from pathlib import Path

import experiment as e
from verify_ft1 import reconcile

core=e.core
ROOT=e.ROOT
HERE=e.HERE
WORKSPACE=e.WORKSPACE


def main():
    if (ROOT/'training-completion-manifest.json').exists():
        raise RuntimeError('FT-3 completion already recorded; no overwrite.')
    p=e.plan()
    intake=ROOT/'signed-intake/human-3e6d6d5d9056c2f7'
    before=core.json_read(intake/'preservation-before.json')
    historical=core.json_read(core.ROOT/'preservation-before.json')
    for name,sha in {**before,**historical}.items():
        assert core.sha_file(WORKSPACE/name)==sha,name
    core.verify_reference()
    registration=core.json_read(ROOT/'input/augmentation-manifest.json')
    for name,sha in registration['source_hashes'].items():
        assert core.sha_file(name)==sha,name
    assert core.sha_file(ROOT/registration['artifact'])==registration['sha256']
    assert core.sha_file(intake/'gate-rerun.json')==registration['gate_evidence_sha256']
    assert core.sha_file(intake/'reconciliation.json')==registration['reconciliation_sha256']
    assert not core.json_read(intake/'gate-rerun.json')['failures']
    corpus=core.read_records(ROOT/'training/corpus.frozen.jsonl')
    actual={r['example_id']:r for r in corpus}
    assert len(actual)==439
    for source,name in (('FT3_270',ROOT/'input/augmentation.accepted.jsonl'),
                        ('REV90',core.ROOT/'input/synthetic.accepted.jsonl'),
                        ('FT2_public79',WORKSPACE/'.tmp/priority-model-v2/ft-2/reviewed-training/public.rubric-proposed.jsonl')):
        original=core.read_records(name)
        assert all({k:v for k,v in actual[r['example_id']].items() if k not in ('ft3_source','label_id')}==
                   {k:v for k,v in r.items() if k!='label_id'} for r in original)
    validation=core.read_records(WORKSPACE/p['Stanford_validation_path'])
    dev=core.read_records(core.ROOT/'input/development.frozen.jsonl')
    selected=core.json_read(ROOT/'selected-model.json')
    candidates=selected['candidates']
    assert [c['variant'] for c in candidates]==['G','H']
    winner=max(candidates,key=e.selection_key)
    assert winner==selected['selected']
    checkpoint_files=prediction_rows=0
    exposure={}
    for c in candidates:
        variant=c['variant'];output=ROOT/'runs'/variant
        assert c['epoch']==3 and c['DEV60_sha256']==e.DEV_SHA
        assert e.ft1.checkpoint_hashes(Path(c['checkpoint']))==c['checkpoint_hashes']
        assert core.json_read(output/'run-manifest.json')['starting_all_52_adapter_classifier_tensors_exact']
        for label,rows,key in (('DEV60',dev,'development'),('Stanford-validation',validation,'Stanford_validation')):
            prefix=output/(label+'-final')
            metrics=core.json_read(Path(str(prefix)+'.metrics.json'))
            assert metrics==c[key]
            reconcile(rows,core.read_records(Path(str(prefix)+'.predictions.jsonl')),metrics)
            assert core.json_read(Path(str(prefix)+'.confusion-matrix.json'))=={
                'matrix':metrics['confusion_matrix'],**metrics['confusion_matrix_axes']}
            prediction_rows+=len(rows)
        history=core.json_read(output/'history.json')
        assert [h['epoch'] for h in history]==[1,2,3]
        for h in history:
            assert e.ft1.checkpoint_hashes(output/f"epoch-{h['epoch']}")==h['checkpoint_hashes']
            checkpoint_files+=len(h['checkpoint_hashes'])
        attempts=core.json_read(output/'optimizer-attempts.json')
        assert len(attempts)==360 and [a['attempt'] for a in attempts]==list(range(1,361))
        assert sum(a['AMP_skipped'] for a in attempts)==history[-1]['AMP_skips']
        draws=core.read_records(output/'sampling-provenance.jsonl')
        schedule=core.json_read(ROOT/f'training/{variant}.draws.frozen.json')
        assert len(draws)==5760
        for i,draw in enumerate(draws):
            row=corpus[schedule['indices'][i]]
            assert draw['draw']==i+1
            assert (draw['example_id'],draw['text_sha256'],draw['priority'],draw['source'])==(
                row['example_id'],row['text_sha256'],row['priority'],row['ft3_source'])
        for epoch,h in enumerate(history,1):
            chunk=draws[(epoch-1)*1920:epoch*1920]
            assert dict(Counter(r['source'] for r in chunk))==h['sampled_sources']
            assert dict(Counter(r['priority'] for r in chunk))==h['sampled_classes']
        assert Counter(r['priority'] for r in draws)==Counter(schedule['actual_class_exposures'])
        exposure[variant]={'draws':5760,'unique_seen':len({r['example_id'] for r in draws}),
            'classes':dict(Counter(r['priority'] for r in draws)),
            'sources':dict(Counter(r['source'] for r in draws)),
            'history':history,'successful_updates':360-history[-1]['AMP_skips'],
            'AMP_skips':history[-1]['AMP_skips']}
        assert not list(output.glob('DEV60-epoch*'))
    baseline=core.json_read(WORKSPACE/'.tmp/priority-model-v2/ft-2/selected-model.json')['selected']
    assert baseline['variant']=='D' and baseline['epoch']==3
    assert baseline['checkpoint_hashes']['adapter_model.safetensors']==e.D3_SHA
    # Aggregate table only: no individual DEV60 text/error analysis or tuning.
    columns=['candidate','accuracy','balanced_accuracy','macro_f1']
    columns += [f'{name.lower()}_{metric}' for name in core.NAMES for metric in ('precision','recall','f1','support','predicted')]
    columns += ['A_accuracy_90','B_low_recall_90','B_moderate_recall_90','B_high_recall_90','B_all_recalls_90']
    table=[]
    for c in [baseline]+candidates:
        m=c['development'];r={'candidate':f"{c['variant']} epoch {c['epoch']}",
            **{k:m[k] for k in ('accuracy','balanced_accuracy','macro_f1')},
            'A_accuracy_90':m['criteria']['A_accuracy'],'B_all_recalls_90':m['criteria']['B_overall']}
        for name in core.NAMES:
            r.update({f'{name.lower()}_{k}':m['per_class'][name][k] for k in ('precision','recall','f1','support','predicted')})
            r[f'B_{name.lower()}_recall_90']=m['criteria']['B_class_recall'][name]
        table.append(r)
    with (ROOT/'development-comparison.csv').open('x',encoding='utf-8',newline='') as stream:
        writer=csv.DictWriter(stream,fieldnames=columns);writer.writeheader();writer.writerows(table)
    result={'completed_at_utc':core.now(),'registration':registration,
        'protocol_sha256':core.sha_file(ROOT/'frozen-protocol.json'),
        'authoritative_protocol_sha256':core.sha_file(HERE/'FROZEN_PROTOCOL.md'),
        'corpus_manifest':core.json_read(ROOT/'training/manifest.json'),
        'candidates':candidates,'selected':winner,'FT2_D3_reference':baseline,
        'sampling_and_training':exposure,'checkpoint_file_hashes_verified':checkpoint_files,
        'saved_prediction_rows_verified':prediction_rows,'previous_files_preserved':len(before),
        'historical_files_preserved':len(historical),'new_final_evaluation_performed':False,
        'Stanford_test_scored':False,'UPenn_scored':False,'application_integrated':False,
        'development_only':True,'contract_tests_passed':6,
        'qualification':'Repeated, small, context-exposed local development cohort; not final-test or independent validation. Guided research-team sign-off is not expert validation; origin attestation is not lineage proof.',
        'production_readiness_established':False}
    core.write_json(ROOT/'final-results.json',result,exclusive=True)
    lines=['# FT-3 execution report','',
        'Completed the authorized G/H continuation and one-shot final-checkpoint development comparison. No final-test evaluation or application integration was performed. Historical FT-3 review documents and all v1/FT-1/FT-2 evidence remain unchanged.','',
        '## Intake and frozen evidence','',
        'All 270 signed cases reconciled exactly by ID, original text, proposed/final priority, source group, language and escalation. Signed JSON supplies per-ID attestations; the signed workbook supplies the complete original tuple. No candidate text or label was rewritten.','',
        'The unchanged exact/normalized/transitive near-duplicate gate (0.85) and DEV60 lexical threshold (0.50) passed with zero exclusions. Comparisons covered DEV60, Stanford validation/test, UPenn, canonical public training, REV90, FT-2 public material, earlier untrained candidates and FT-3 internally. Semantic/origin approval is the qualified human attestation, not an embedding-derived proof of independence.','',
        registration['human_review_qualification'],'',
        'Accepted FT-3: 270 = 90 Low / 90 Moderate / 90 High; 90 English / 90 Cebuano-English / 90 Taglish; 270 unique IDs/groups. Escalation metadata: No 252 / Possible Urgent 18. Escalation never enters the three-class vocabulary.','',
        'Training corpus: accepted FT-3 270 + unchanged REV90 90 + retained FT-2 Stanford TRAINING 79 = 439 unique records, Low 155 / Moderate 160 / High 124. The 79 public operational labels are retained AI-assisted proposals, not human/expert ground truth. Original urgency values and source metadata are preserved. No full Stanford replay.','',
        '| Artifact | SHA-256 |','| --- | --- |']
    hash_paths=[HERE/'FROZEN_PROTOCOL.md',ROOT/'frozen-protocol.json',ROOT/'freeze-seal.json',
        ROOT/'input/augmentation.accepted.jsonl',ROOT/'input/augmentation-manifest.json',
        ROOT/'training/corpus.frozen.jsonl',ROOT/'training/manifest.json']
    for path in hash_paths:
        lines.append(f'| `{path.relative_to(WORKSPACE)}` | `{core.sha_file(path)}` |')
    lines += ['', '## Training','',
        f'Both variants continued from FT-2 D epoch 3: `{p["starting_checkpoint"]}`, adapter/classifier SHA-256 `{e.D3_SHA}`. All 52 saved adapter/head tensors were checked for exact equality before training. The pretrained base is `{core.MODEL_ID}` at `{core.REVISION}`. This was not training from scratch; no randomly initialized classifier was used for optimization.','',
        'Base encoder frozen; existing LoRA query/value r8, alpha16, dropout0.1 and trained classifier retained. Seed20261111; AdamW LR2e-5, weight decay0.01, clip1; max256; microbatch8, accumulation2, effective16; standard cross-entropy, no loss weights/focal loss. Linear schedule, 36 warmup attempts / 360 planned attempts. CUDA fp16/GradScaler and non-reentrant activation checkpointing reuse FT-2 behavior. Scheduler advances on successful updates, as in FT-2; AMP skips are recorded without compensatory attempts.','',
        'Three sampling epochs, 120 update attempts and 1,920 replacement draws each: 360 attempts / 5,760 draws per variant. G class probabilities are 1/3 each; H probabilities are 0.30/0.30/0.40. Class is sampled first, then one record uniformly within the entire class pool. No source weighting. A single seeded random stream and frozen draw schedules preserve exact exposures.','',
        'All epochs/checkpoints and optimizer/scheduler/scaler/Python/NumPy/Torch/CUDA RNG state are retained. Only epoch3 was scored on DEV60, once per variant after both completed. One unchanged Stanford-validation diagnostic was computed per final checkpoint. No early stopping, extra variants or post-score adjustment.','']
    for variant in ('G','H'):
        run=core.json_read(ROOT/f'runs/{variant}/run-manifest.json')
        env=run['environment'];x=exposure[variant]
        lines += [f'### {variant} training','',f'Environment: `{json.dumps(env,ensure_ascii=False)}`.','',
            f"Actual sampled classes: `{x['classes']}`; sources: `{x['sources']}`; unique concerns seen: {x['unique_seen']}/439. Truncated training concerns: {run['truncated_at_256']}/439; maximum token length: {run['token_length_max']}.",'',
            '| Epoch | Mean CE loss | Attempts cumulative | Successful cumulative | AMP skips cumulative | Adapter/classifier SHA-256 |',
            '| --- | ---: | ---: | ---: | ---: | --- |']
        for h in x['history']:
            lines.append(f"| {h['epoch']} | {h['mean_training_loss']:.12f} | {h['optimizer_attempts']} | {h['successful_updates']} | {h['AMP_skips']} | `{h['checkpoint_hashes']['adapter_model.safetensors']}` |")
        lines.append('')
    lines += ['## Development comparison','',
        'Metrics below are development results, not untouched-final acceptance. DEV60 support: Low18 / Moderate15 / High27. Overall90% requires54/60; per-class90% requires at least17/18,14/15,25/27 correct. Full-precision metrics, predictions and source references are in the ignored JSON/CSV artifacts.','',
        '| Candidate | Accuracy | Balanced accuracy | Macro-F1 | Low recall | Moderate recall | High recall |',
        '| --- | ---: | ---: | ---: | ---: | ---: | ---: |']
    for c in [baseline]+candidates:
        m=c['development']
        lines.append(f"| {c['variant']} epoch {c['epoch']} | {m['accuracy']*100:.6f}% | {m['balanced_accuracy']*100:.6f}% | {m['macro_f1']:.12f} | {m['per_class']['Low']['recall']*100:.6f}% | {m['per_class']['Moderate']['recall']*100:.6f}% | {m['per_class']['High']['recall']*100:.6f}% |")
    for c in candidates:
        m=c['development'];v=c['variant']
        lines += ['',f'### {v} epoch3 complete metrics','',
            '| Class | Precision | Recall | F1 | Support | Predicted |','| --- | ---: | ---: | ---: | ---: | ---: |']
        for name in core.NAMES:
            q=m['per_class'][name]
            lines.append(f"| {name} | {q['precision']:.12f} | {q['recall']:.12f} | {q['f1']:.12f} | {q['support']} | {q['predicted']} |")
        lines += ['', 'Confusion matrix: actual rows / predicted columns, Low / Moderate / High.','',
            '```text',*[' '.join(f'{n:2d}' for n in r) for r in m['confusion_matrix']],'```','',
            f"Prediction distribution: `{m['prediction_distribution']}`.",'',
            f"Acceptance A (overall >=90%): **{'PASS' if m['criteria']['A_accuracy'] else 'FAIL'}**. B (every class recall >=90%): **{'PASS' if m['criteria']['B_overall'] else 'FAIL'}**. Individual recall decisions: `{m['criteria']['B_class_recall']}`.",'',
            f"Stanford-validation diagnostic: `{json.dumps(c['Stanford_validation'],ensure_ascii=False)}`.",'',
            f"Final checkpoint: `{c['checkpoint']}`; adapter/classifier SHA-256 `{c['checkpoint_hashes']['adapter_model.safetensors']}`."]
    first_difference=next((name for i,name in enumerate(e.SELECTION_ORDER)
                           if e.selection_key(candidates[0])[i]!=e.selection_key(candidates[1])[i]),'identical keys')
    lines += ['', '## Frozen selection and stop boundary','',
        f"Selected **{winner['variant']} epoch3** under the fixed lexicographic rule. First distinguishing criterion: `{first_difference}`. Rule: {', '.join(e.SELECTION_ORDER)}. No threshold tuning, epoch substitution or extra variant was performed.",'',
        f"Selected checkpoint: `{winner['checkpoint']}`; adapter/classifier SHA-256 `{winner['checkpoint_hashes']['adapter_model.safetensors']}`.",'',
        'The small DEV60 cohort has been reused for model selection and prior project context was available during generation. Qualified research-team origin approval and lexical gates cannot prove absence of all semantic/evaluation contamination. Guided review is not independent expert validation. CUDA efficient attention emitted a nondeterminism warning despite warn-only deterministic settings; fixed-seed bitwise replay is not guaranteed. Loader initialization warnings refer to the temporary base classifier, which is overwritten and checked against all saved D3 head tensors before any optimization. AMP skips are retained transparently. No clinical/counseling/safety-risk or validated UCLM accuracy is claimed.','',
        f'Verified {checkpoint_files} checkpoint-file hashes and {prediction_rows} saved prediction rows. All {len(before)} pre-intake files and {len(historical)} historical protected files match their snapshots. Six in-memory mechanics tests passed. No application/database tests, network access, database connection or production service was used.','',
        'No Stanford-test/UPenn/future-final inference was performed. Existing source files were read for hashes/leakage screening only. The future final test remains unused; application readiness is not established by development performance. Stop after this selection.','',
        '## Files and commands','',
        'Added only under `tools/concern-ai/priority-model-v2/ft-3/`: `register_signed.py`, `FROZEN_PROTOCOL.md`, `experiment.py`, `freeze_training.py`, `test_contracts.py`, `complete_report.py`, `EXECUTION_REPORT.md`. Existing FT-3 review files were preserved. Derived datasets, manifests, schedules, checkpoints, metrics and predictions stay under ignored `.tmp/priority-model-v2/ft-3/`. No v1, FT-1/FT-2, local-validation or application files were modified.','',
        'Exact experiment commands (PowerShell, repository root):','', '```powershell']
    for script in ('register_signed.py','test_contracts.py','freeze_training.py','experiment.py train G',
                   'experiment.py train H','experiment.py score','complete_report.py'):
        lines.append("& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-3/"+script)
    lines += ['```','']
    report=HERE/'EXECUTION_REPORT.md'
    with report.open('x',encoding='utf-8',newline='\n') as stream:
        stream.write('\n'.join(lines))
    # Avoid traversing the preserved workbook-build node_modules junction.
    files={}
    for folder,dirs,names in os.walk(ROOT,followlinks=False):
        dirs[:]=[d for d in dirs if d not in ('node_modules','__pycache__','runtime-temp','cache') and not (Path(folder)/d).is_symlink()]
        for name in names:
            path=Path(folder)/name
            if path.name!='training-completion-manifest.json':
                files[str(path.relative_to(ROOT))]=core.sha_file(path)
    core.write_json(ROOT/'training-completion-manifest.json',{'completed_at_utc':core.now(),'files':files,
        'project_source_hashes':{q.name:core.sha_file(q) for q in HERE.iterdir() if q.is_file()},
        'selected_variant':winner['variant'],'selected_epoch':3,
        'selected_adapter_sha256':winner['checkpoint_hashes']['adapter_model.safetensors'],
        'report_sha256':core.sha_file(report),'historical_files_preserved':True,
        'final_evaluation_performed':False,'application_integrated':False},exclusive=True)
    print(json.dumps({'selected':winner['variant'],'metrics':winner['development'],
        'checkpoint':winner['checkpoint'],'adapter_sha256':winner['checkpoint_hashes']['adapter_model.safetensors'],
        'checkpoint_file_hashes_verified':checkpoint_files,'saved_prediction_rows_verified':prediction_rows,
        'report':str(report),'final_evaluation_performed':False},indent=2))


if __name__=='__main__':
    main()
