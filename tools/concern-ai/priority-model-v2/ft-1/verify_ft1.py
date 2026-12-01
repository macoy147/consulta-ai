"""Reconcile saved A/B artifacts and scoped preservation; no inference/training."""
from collections import Counter
import json
import math
from pathlib import Path

import core


def reconcile(rows, predictions, saved):
    if len(rows)!=len(predictions)!=saved['records']:
        raise core.ContractError('Prediction row-count mismatch.')
    if len(rows)!=len(predictions) or len(rows)!=saved['records']:
        raise core.ContractError('Prediction support mismatch.')
    matrix=[[0]*3 for _ in range(3)]
    for row,pred in zip(rows,predictions):
        if row['example_id']!=pred['example_id'] or row['text_sha256']!=pred['text_sha256']:
            raise core.ContractError('Prediction/source reference mismatch.')
        if row['priority']!=pred['true_label']:raise core.ContractError('Prediction truth differs from fixed validation.')
        values=[pred['probabilities'][name] for name in core.NAMES]
        if any(not math.isfinite(v) or not 0<=v<=1 for v in values) or not math.isclose(sum(values),1,abs_tol=1e-5):
            raise core.ContractError('Invalid saved probabilities.')
        choice=max(range(3),key=lambda i:values[i])
        if pred['predicted_label']!=core.NAMES[choice]:raise core.ContractError('Saved decision is not fixed argmax.')
        if pred['truncated']!=(pred['token_count']>256):raise core.ContractError('Saved truncation differs.')
        matrix[core.LABELS[row['priority']]][choice]+=1
    if matrix!=saved['confusion_matrix']:raise core.ContractError('Confusion matrix reconciliation failed.')
    recall=[];precision=[];f1=[]
    for i,name in enumerate(core.NAMES):
        support=sum(matrix[i]);predicted=sum(r[i] for r in matrix)
        p=matrix[i][i]/predicted if predicted else 0.;r=matrix[i][i]/support if support else 0.
        f=2*p*r/(p+r) if p+r else 0.
        for key,expected in (('support',support),('predicted',predicted),('precision',p),('recall',r),('f1',f)):
            if not math.isclose(saved['per_class'][name][key],expected,abs_tol=1e-12):
                raise core.ContractError('Per-class metric reconciliation failed.')
        recall.append(r);precision.append(p);f1.append(f)
    expected={'accuracy':sum(matrix[i][i] for i in range(3))/len(rows),'balanced_accuracy':sum(recall)/3,
              'macro_precision':sum(precision)/3,'macro_recall':sum(recall)/3,'macro_f1':sum(f1)/3,
              'weighted_f1':sum(f1[i]*sum(matrix[i]) for i in range(3))/len(rows)}
    if any(not math.isclose(saved[key],value,abs_tol=1e-12) for key,value in expected.items()):
        raise core.ContractError('Aggregate metric reconciliation failed.')
    return expected


def main():
    before=core.json_read(core.ROOT/'preservation-before.json')
    changed=[name for name,digest in before.items() if core.sha_file(core.WORKSPACE/name)!=digest]
    if changed:raise core.ContractError('Protected historical/application files changed: '+str(changed))
    reference=core.verify_reference()
    plan=core.json_read(core.ROOT/'training-manifest.json')
    if plan['settings']!=json.loads(json.dumps(core.SETTINGS)):raise core.ContractError('Fixed training settings differ.')
    for name,digest in plan['source_hashes'].items():
        if core.sha_file(core.HERE/name)!=digest:raise core.ContractError('Frozen execution source changed.')
    if core.sha_file(plan['public_manifest_path'])!=plan['public_manifest_sha256']:raise core.ContractError('Public manifest changed.')
    public=core.json_read(plan['public_manifest_path']);core.verify_artifacts(public)
    for name,digest in public['source_hashes'].items():
        if core.sha_file(core.WORKSPACE/name)!=digest:raise core.ContractError('Protected source cohort changed.')
    train=core.read_records(core.ROOT/public['train_artifact']);validation=core.read_records(core.ROOT/public['validation_artifact'])
    pilot=core.annotation_texts(public['pilot_text_path'],expected=60)
    if core.sha_file(public['pilot_text_path'])!=public['pilot_text_sha256']:raise core.ContractError('Pilot text snapshot changed.')
    registration=core.json_read(core.ROOT/'input/pilot-registration.json')
    workbook_same=core.sha_file(registration['source_path'])==registration['source_sha256']
    if not workbook_same:raise core.ContractError('Original workbook changed during this task.')
    if {r['leakage_group_id'] for r in train}&{r['leakage_group_id'] for r in validation}:raise core.ContractError('Group crosses split.')
    for item in reference['reference_datasets']:
        if not item['path'].endswith('stanford.train.csv'):
            protected=core.read_records(core.WORKSPACE/item['path'])
            if {core.normalized(r['concern_text']) for r in train}&{core.normalized(core.input_text(r)) for r in protected}:
                raise core.ContractError('Training exact/normalized overlap with protected cohort.')
    if {core.normalized(r['concern_text']) for r in train}&{core.normalized(r['concern_text']) for r in pilot}:
        raise core.ContractError('Training exact/normalized overlap with pilot.')
    counts=Counter(r['priority'] for r in train);N=len(train)
    q=[math.sqrt(N/(3*counts[name])) for name in core.LABELS];Z=sum(counts[name]/N*q[i] for i,name in enumerate(core.LABELS))
    weights=[v/Z for v in q]
    if weights!=plan['class_weights_B_C']:raise core.ContractError('Training-only square-root weight derivation differs.')
    histories={};checkpoint_files=0
    for variant in ('A','B'):
        base=core.ROOT/'runs'/variant
        complete=core.json_read(base/'complete.json');history=core.json_read(base/'history.json')
        if complete['completed_epochs']!=4 or [x['epoch'] for x in history]!=[1,2,3,4]:
            raise core.ContractError('Four completed epochs required for A and B.')
        run=core.json_read(base/'run-manifest.json')
        if run['class_weights']!=(weights if variant=='B' else None):raise core.ContractError('Variant loss/weights differ.')
        summaries=[]
        for item in history:
            checkpoint=core.ROOT/item['checkpoint']
            for filename,digest in item['checkpoint_hashes'].items():
                if core.sha_file(checkpoint/filename)!=digest:raise core.ContractError('Epoch checkpoint file differs.')
                checkpoint_files+=1
            prefix=base/f"validation-epoch-{item['epoch']}"
            saved=core.json_read(Path(str(prefix)+'.metrics.json'))
            if saved!=item['stanford_validation']:raise core.ContractError('History metric differs from saved metric.')
            summary=reconcile(validation,core.read_records(Path(str(prefix)+'.predictions.jsonl')),saved)
            summary.update(epoch=item['epoch'],adapter_sha256=item['checkpoint_hashes']['adapter_model.safetensors'],
                High=saved['per_class']['High'],optimizer_updates=item['optimizer_updates'],amp_skipped_updates=item['amp_skipped_updates'])
            summaries.append(summary)
        histories[variant]=summaries
    forbidden=[core.ROOT/'selected-model.json',core.ROOT/'final-evaluation-started.json',core.ROOT/'final-evaluation-complete.json',core.ROOT/'runs/C/started.json']
    if any(p.exists() for p in forbidden):raise core.ContractError('Unexpected selection/final/C execution for this delivery.')
    report={'verified_at_utc':core.now(),'protected_files_unchanged':len(before),'frozen_model_files_matched':len(reference['files']),
        'original_workbook_unchanged':workbook_same,'training_records':len(train),'training_classes':dict(counts),
        'validation_records':len(validation),'validation_classes':core.distribution(validation),'pilot_texts_protected':len(pilot),
        'weights_verified_training_only':weights,'checkpoint_file_hashes_verified':checkpoint_files,'epoch_checkpoints':8,
        'validation_predictions_reconciled':len(validation)*8,'histories':histories,
        'local_development_selection_performed':False,'C_trained':False,'final_test_evaluated':False,
        'Stanford_test_or_UPenn_inference':False,'application_integration':False,'database_access':False}
    core.write_json(core.ROOT/'verification-complete.json',report,exclusive=True)
    print(json.dumps(report,indent=2))


if __name__=='__main__':main()
