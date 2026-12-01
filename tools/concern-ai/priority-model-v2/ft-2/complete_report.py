"""Verify existing FT-2 artifacts and publish aggregate-only development results."""
import ast
from collections import Counter,defaultdict
import csv
import json
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import train as ft1
from verify_ft1 import reconcile

ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-2'


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Completion already recorded; no overwrite.')
    p=core.json_read(ROOT/'protocol.frozen.json')
    executable=core.json_read(ROOT/'execution-code.frozen.json')
    assert executable['protocol_sha256']==core.sha_file(ROOT/'protocol.frozen.json')
    assert executable['experiment_source_sha256']==core.sha_file(HERE/'experiment.py')
    for name,sha in p['training_source_hashes'].items():assert core.sha_file(HERE/name)==sha
    preservation=core.json_read(ROOT/'forensic/FT1-preservation-before.json')
    historical=core.json_read(core.ROOT/'preservation-before.json')
    for name,sha in {**preservation,**historical}.items():assert core.sha_file(WORKSPACE/name)==sha,name
    core.verify_reference()
    frozen=core.json_read(core.ROOT/'input/development-manifest.json')
    assert core.sha_file(core.ROOT/frozen['artifact'])==frozen['sha256']
    rows=core.read_records(core.ROOT/frozen['artifact'])
    selected=core.json_read(ROOT/'selected-model.json')
    candidates=selected['candidates']; assert len(candidates)==2
    public=core.read_records(ROOT/'reviewed-training/public.rubric-proposed.jsonl')
    local=core.read_records(ROOT/'reviewed-training/local90.accepted.jsonl')
    actual_training={r['example_id']:r for r in public+local}
    original_plan,original_public=ft1.load_plan()
    originals={r['example_id']:r for r in core.read_records(core.ROOT/original_public['train_artifact'])}
    for r in public:
        assert r['concern_text']==originals[r['example_id']]['concern_text']
        assert r['original_urgency_value']==originals[r['example_id']]['original_urgency_value']
        assert r['public_original_priority']==originals[r['example_id']]['priority']
        assert r['proposed_label_human_verified'] is False
    assert core.sha_file(ROOT/'reviewed-training/local90.accepted.jsonl')=='9b05b037498bddfe181b031ddf09beab5a597de6c8dae63cfe1032d50eda810e'
    validation=core.read_records(core.ROOT/original_public['validation_artifact'])
    verified_predictions=0;verified_checkpoint_files=0;exposure={}
    for c in candidates:
        variant=c['variant'];output=ROOT/'runs'/variant
        assert c['epoch']==3 and ft1.checkpoint_hashes(Path(c['checkpoint']))==c['checkpoint_hashes']
        assert c['DEV60_sha256']==frozen['sha256']
        saved=core.json_read(output/'DEV60-final.metrics.json')
        assert saved==c['development']
        reconcile(rows,core.read_records(output/'DEV60-final.predictions.jsonl'),saved)
        assert core.json_read(output/'DEV60-final.confusion-matrix.json')=={'matrix':saved['confusion_matrix'],**saved['confusion_matrix_axes']}
        val=core.json_read(output/'Stanford-validation-final.metrics.json')
        reconcile(validation,core.read_records(output/'Stanford-validation-final.predictions.jsonl'),val)
        assert val==c['Stanford_validation'];verified_predictions+=60+len(validation)
        history=core.json_read(output/'history.json')
        assert [r['epoch'] for r in history]==[1,2,3]
        for item in history:
            assert ft1.checkpoint_hashes(output/f"epoch-{item['epoch']}")==item['checkpoint_hashes']
            verified_checkpoint_files+=len(item['checkpoint_hashes'])
        draws=core.read_records(output/'sampling-provenance.jsonl')
        assert len(draws)==3*120*16
        for r in draws:
            assert r['example_id'] in actual_training
            assert r['text_sha256']==actual_training[r['example_id']]['text_sha256']
        exposure[variant]={'sampled_records':len(draws),'sampled_sources':dict(Counter(r['source'] for r in draws)),
            'sampled_classes':dict(Counter(r['priority'] for r in draws)),
            'unique_public_seen':len({r['example_id'] for r in draws if r['source']=='public'}),
            'unique_local_seen':len({r['example_id'] for r in draws if r['source']=='local'}),
            'history':history}
    assert all(core.json_read(ROOT/'logs'/(name+'.exit.json'))['returncode']==0 for name in ('contract-tests','train-D','train-E','DEV60-once'))
    def key(c):
        m=c['development']
        return (m['macro_f1'],m['per_class']['High']['recall'],m['per_class']['Moderate']['recall'],m['balanced_accuracy'],c['Stanford_validation']['macro_f1'],-('D','E').index(c['variant']),-c['epoch'])
    winner=max(candidates,key=key);assert winner==selected['selected']
    # Aggregate categories reuse the saved analysis definitions, never export
    # protected texts or per-case derived training material.
    tree=ast.parse((HERE/'audit_and_prepare.py').read_text(encoding='utf-8'))
    definition=next(n.value for n in ast.walk(tree) if isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id=='categories' for t in n.targets))
    categories=ast.literal_eval(definition)
    category_by_id={f'P{i:03d}':name for name,ids in categories.items() for i in ids}
    pred=core.read_records(ROOT/'runs'/winner['variant']/'DEV60-final.predictions.jsonl')
    buckets=defaultdict(list)
    for row,pr in zip(rows,pred):buckets[category_by_id[row['example_id']]].append((row,pr))
    errors={name:{'records':len(items),'correct':sum(core.NAMES[core.LABELS[r['priority']]]==q['predicted_label'] for r,q in items),
        'actual_classes':dict(Counter(r['priority'] for r,q in items)),
        'prediction_distribution':dict(Counter(q['predicted_label'] for r,q in items))} for name,items in buckets.items()}
    core.write_json(ROOT/'remaining-errors-aggregate-only.json',errors,exclusive=True)
    baseline=core.json_read(core.ROOT/'runs/C/development-epoch-1.metrics.json')
    result={'completed_at_utc':core.now(),'scoring_or_mapping_bug_found':False,
        'root_cause_qualification':'No implementation defect established. Operational-label/domain mismatch and 0.391798% local unique-record exposure are evidence-backed explanations, not isolated causal proof.',
        'data':core.json_read(ROOT/'reviewed-training/manifest.json'),'protocol':p,'exposure':exposure,
        'candidates':candidates,'selected':winner,'FT1_C1_baseline_same_DEV60':baseline,
        'v1_comparison':'No historical v1 DEV60 scores exist; v1 public test results use different cohorts/constructs and are not a comparable local baseline. No new v1/test/UPenn inference was performed.',
        'best_adapter_sha256':winner['checkpoint_hashes']['adapter_model.safetensors'],
        'not_trained_from_scratch':True,'all_52_C1_tensors_loaded_before_updates':True,
        'new_synthetic_records':0,'public_labels_are_AI_proposals_not_human_expert_truth':True,
        'DEV60_used_only_for_development_selection':True,'untouched_final_test_used':False,
        'FT1_files_unchanged':len(preservation),'historical_files_unchanged':len(historical),
        'checkpoint_files_verified':verified_checkpoint_files,'saved_predictions_verified':verified_predictions,
        'remaining_error_categories':errors,'production_integration_ready':False}
    core.write_json(ROOT/'final-results.json',result,exclusive=True)
    report=HERE/'FT2_REPORT.md'
    text=report.read_text(encoding='utf-8')
    old='Phases 1–3 completed. No implementation/label-mapping bug was found, so FT-1 scores were not regenerated. Exactly D/E were predeclared in `protocol.frozen.json`; six isolated contract tests passed. D/E second-stage training is in progress. No FT-2 DEV60 scores exist yet. Later completion evidence will record actual outcomes without modifying this frozen protocol or old artifacts.'
    new='All authorized phases completed. No scoring/loading/mapping bug was found; FT-1 evidence was not regenerated. D and E each completed the frozen three sampling epochs from C1, then only their predeclared final checkpoints were scored once on frozen DEV60. D won the primary Macro-F1 criterion. Neither variant reached either 90% interpretation. All original evidence was preserved; no further tuning, final-test evaluation or application integration follows.'
    assert text.count(old)==1;text=text.replace(old,new)
    lines=['','## Phase 5: one-shot development results','',
        '| Candidate | Accuracy | Balanced accuracy | Macro-F1 | Low recall | Moderate recall | High recall |',
        '| --- | ---: | ---: | ---: | ---: | ---: | ---: |']
    for name,m in [('FT-1 C1',baseline)]+[(c['variant']+' epoch 3',c['development']) for c in candidates]:
        lines.append(f"| {name} | {m['accuracy']*100:.6f}% | {m['balanced_accuracy']*100:.6f}% | {m['macro_f1']:.12f} | {m['per_class']['Low']['recall']*100:.6f}% | {m['per_class']['Moderate']['recall']*100:.6f}% | {m['per_class']['High']['recall']*100:.6f}% |")
    m=winner['development']
    lines += ['',f"**Selected: {winner['variant']} epoch 3**, by the highest DEV60 Macro-F1. No tie-breaker was needed. Accuracy improved from C1's {baseline['accuracy']*100:.6f}% to {m['accuracy']*100:.6f}%, but this is reused development evidence, not untouched-final acceptance.",'',
        f"Checkpoint: `{winner['checkpoint']}`.",'',f"Adapter/classifier SHA-256: `{winner['checkpoint_hashes']['adapter_model.safetensors']}`.",'',
        f"A — overall accuracy >=90%: **{'PASS' if m['criteria']['A_accuracy'] else 'FAIL'}**.",'',
        f"B — every class recall >=90%: **{'PASS' if m['criteria']['B_overall'] else 'FAIL'}**. Per-class decisions: {m['criteria']['B_class_recall']}.",'',
        'DEV60 support is Low 18 / Moderate 15 / High 27. Overall 90% requires 54/60 correct; class recalls require at least 17/18, 14/15 and 25/27. Decisions use unrounded counts. Neither candidate passes either interpretation. These are development metrics only.','',
        'The observed improvement supports further research into rubric adaptation but does not establish generalization or production readiness. Stronger local emphasis in E did not improve over D; no extra variant or mixing-ratio search was run. No clinical/counseling/safety-risk accuracy is claimed.','']
    for c in candidates:
        v=c['development'];variant=c['variant']
        lines += [f"### {variant} epoch 3: complete class results",'',
            f"Macro precision {v['macro_precision']:.12f}; macro recall {v['macro_recall']:.12f}; weighted F1 {v['weighted_f1']:.12f}.",'',
            '| Class | Precision | Recall | F1 | Support | Predicted |','| --- | ---: | ---: | ---: | ---: | ---: |']
        for name in core.NAMES:
            q=v['per_class'][name];lines.append(f"| {name} | {q['precision']:.12f} | {q['recall']:.12f} | {q['f1']:.12f} | {q['support']} | {q['predicted']} |")
        lines += ['', 'Confusion matrix: actual rows / predicted columns, Low–Moderate–High.','', '```text',
            *[' '.join(f'{n:2d}' for n in row) for row in v['confusion_matrix']], '```','',
            f"Prediction distribution: {v['prediction_distribution']}.",'',
            f"Stanford-validation Macro-F1 (unchanged public ordinal-proxy labels): {c['Stanford_validation']['macro_f1']:.12f}. This is not the local rubric target and was not used to change training settings.",'',
            f"Adapter SHA-256: `{c['checkpoint_hashes']['adapter_model.safetensors']}`.",'',
            f"Actual exposures: {exposure[variant]['sampled_sources']}; class draws {exposure[variant]['sampled_classes']}. All {exposure[variant]['unique_local_seen']} accepted local concerns were seen. Each variant used 5,760 total draws, not 5,760 new records.",'',
            '| Epoch | Training loss | Successful updates (cumulative) | AMP skips (cumulative) |', '| --- | ---: | ---: | ---: |']
        for h in exposure[variant]['history']:
            lines.append(f"| {h['epoch']} | {h['mean_training_loss']:.12f} | {h['successful_updates']} | {h['AMP_skips']} |")
        lines.append('')
    c1=core.json_read(ROOT/'preparation/C1-error-taxonomy-aggregate-only.json')['category']
    lines += ['## Remaining aggregate error categories','', '| Category | Cases | C1 correct | Selected FT-2 correct |','| --- | ---: | ---: | ---: |']
    for name,v in errors.items():lines.append(f"| {name.replace('_',' ')} | {v['records']} | {c1[name]['correct']} | {v['correct']} |")
    lines += ['', 'The table describes saved development errors only. It does not authorize copying or paraphrasing these cases into training. Missing the targets ends this experiment; no further adaptation or final-test use is performed.','',
        '## Phase 6: verification, files and limitations','',
        f"Verified {verified_checkpoint_files} FT-2 checkpoint-file hashes across six retained epochs and {verified_predictions} saved Stanford-validation/DEV60 predictions. All {len(preservation)} original FT-1/source files and {len(historical)} historical/application protected files match the pre-forensic snapshots. Frozen v1 references and original Stanford/test/UPenn source hashes remain intact. DEV60 labels/text and the original C1 prediction files were not changed.",'',
        'No new v1 DEV60 baseline was scored: historical v1 public test metrics are from different cohorts and targets and are not a comparable local baseline. FT-1 C1 is the exact same-cohort reference above. Neither Stanford test nor UPenn nor the future final cohort was scored. No database or application service was accessed.','',
        'Important limitations: public rubric labels are AI-assisted proposals, four public High examples provide limited diversity, accepted synthetic cases use repetitive templates and guided research-team review, local language coverage is small, DEV60 is reused development data, and CUDA replay is not guaranteed bitwise. These results do not establish validated UCLM or production accuracy.','',
        'Final commands (using the same existing Python environment):','', '```text',
        'tools/concern-ai/priority-model-v2/ft-2/experiment.py score',
        'tools/concern-ai/priority-model-v2/ft-2/complete_report.py','```','',
        'Training/scoring were run through a sequential subprocess logger; exact source/commands, stdout/stderr, child exit codes, sampling IDs/source hashes, settings, data hashes and optimizer/RNG checkpoints are stored under the ignored FT-2 root. All six in-memory/forensic contract tests and all child phases exited successfully. No hidden retries or extra variants were run.','',
        'New project files are confined to `tools/concern-ai/priority-model-v2/ft-2/`: forensic.py, audit_and_prepare.py, freeze_protocol.py, experiment.py, test_contracts.py, complete_report.py and this report. All datasets, weights, logits/probabilities, manifests and logs remain under ignored `.tmp/priority-model-v2/ft-2/`. Existing v1/FT-1 reports and application artifacts are unchanged.','']
    report.write_text(text+'\n'.join(lines),encoding='utf-8',newline='\n')
    files={str(q.relative_to(ROOT)):core.sha_file(q) for q in ROOT.rglob('*') if q.is_file() and q.name!='completion-manifest.json'}
    core.write_json(ROOT/'completion-manifest.json',{'completed_at_utc':core.now(),'files':files,
        'project_source_hashes':{q.name:core.sha_file(q) for q in HERE.iterdir() if q.is_file()},
        'report':str(report.relative_to(WORKSPACE)),'report_sha256':core.sha_file(report),
        'selected_variant':winner['variant'],'selected_epoch':3,'selected_adapter_sha256':winner['checkpoint_hashes']['adapter_model.safetensors'],
        'overall_90_percent_achieved':m['criteria']['A_accuracy'],'all_class_recalls_90_percent_achieved':m['criteria']['B_overall'],
        'untouched_final_test_used':False,'application_integrated':False,'training_from_scratch':False,
        'historical_and_FT1_files_unchanged':True},exclusive=True)
    print(json.dumps({'selected':winner['variant'],'checkpoint':winner['checkpoint'],'adapter_sha256':winner['checkpoint_hashes']['adapter_model.safetensors'],
        'metrics':m,'FT1_files_preserved':len(preservation),'historical_files_preserved':len(historical),
        'report':str(report),'untouched_final_test_used':False},indent=2))


if __name__=='__main__':main()
