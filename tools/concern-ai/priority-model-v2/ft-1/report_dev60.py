"""Reconcile saved FT-1 DEV60 evidence and report the unchanged selector's winner.

No model loading, scoring, training, label changes, or application integration.
"""
import csv
import json
import math
from pathlib import Path

import core
import train
from verify_ft1 import reconcile

OUT = core.ROOT/'development-comparison'
REPORT = core.HERE/'DEV60_COMPARISON_REPORT.md'


def independent_key(candidate):
    m=candidate['local_development']
    return (m['macro_f1'],m['per_class']['High']['recall'],m['per_class']['Moderate']['recall'],
            m['balanced_accuracy'],candidate['stanford_validation']['macro_f1'],
            -{'A':0,'B':1,'C':2}[candidate['variant']],-candidate['epoch'])


def pct(value):
    return f'{value*100:.6f}%'


def main():
    if (OUT/'comparison.json').exists() or REPORT.exists():
        raise core.ContractError('DEV60 comparison report already exists; no overwrite.')
    plan,public=train.load_plan()
    preflight=core.json_read(OUT/'preflight.json')
    frozen=core.json_read(core.ROOT/'input/development-manifest.json')
    rows=core.read_records(core.ROOT/frozen['artifact'])
    if core.sha_file(core.ROOT/frozen['artifact']) != frozen['sha256'] or frozen['sha256']!=preflight['DEV60_sha256']:
        raise core.ContractError('DEV60 differs from preflight.')
    registration=core.json_read(core.ROOT/'protected-development/dev60-v2_1-f4d1a1ad20434f3e/development-registration-complete.json')
    if core.sha_file(core.ROOT/'input/development-manifest.json')!=registration['active_development_manifest_sha256']:
        raise core.ContractError('Frozen development manifest changed.')
    review=core.ROOT/'protected-development/dev60-v2_1-f4d1a1ad20434f3e/approved-development-review.json'
    if core.sha_file(review)!=frozen['review_sha256']:
        raise core.ContractError('Human development review changed.')
    selected=core.json_read(core.ROOT/'selected-model.json')
    if selected['development_sha256']!=frozen['sha256'] or selected['selection_order']!=plan['settings']['selection_order']:
        raise core.ContractError('Selected-model binding/order differs.')
    if selected['test_or_upenn_or_future_final_used'] or selected['final_evaluation_performed']:
        raise core.ContractError('Unexpected evaluation evidence in selection.')
    candidates=[]; hashes={}; checkpoint_files=0
    for variant in ('A','B','C'):
        if core.json_read(core.ROOT/f'runs/{variant}/complete.json')['completed_epochs']!=4:
            raise core.ContractError('Four completed epochs required.')
        if core.json_read(core.ROOT/f'logs/score-development-{variant}.exit.json')['returncode']!=0:
            raise core.ContractError('Development scoring child failed.')
        for item in core.json_read(core.ROOT/f'runs/{variant}/history.json'):
            checkpoint=core.ROOT/item['checkpoint']
            if train.checkpoint_hashes(checkpoint)!=item['checkpoint_hashes']:
                raise core.ContractError('Checkpoint differs.')
            checkpoint_files+=len(item['checkpoint_hashes'])
            prefix=core.ROOT/f"runs/{variant}/development-epoch-{item['epoch']}"
            paths={suffix:Path(str(prefix)+suffix) for suffix in ('.metrics.json','.predictions.jsonl','.confusion-matrix.json','.binding.json')}
            binding=core.json_read(paths['.binding.json']); metrics=core.json_read(paths['.metrics.json'])
            if binding!={'development_sha256':frozen['sha256'],'adapter_sha256':item['checkpoint_hashes']['adapter_model.safetensors']}:
                raise core.ContractError('Checkpoint/DEV60 binding differs.')
            predictions=core.read_records(paths['.predictions.jsonl'])
            reconcile(rows,predictions,metrics)
            if core.json_read(paths['.confusion-matrix.json'])!={'matrix':metrics['confusion_matrix'],**metrics['confusion_matrix_axes']}:
                raise core.ContractError('Confusion artifact differs.')
            cm=metrics['confusion_matrix']
            if metrics['prediction_distribution']!={name:sum(r[i] for r in cm) for i,name in enumerate(core.NAMES)}:
                raise core.ContractError('Prediction distribution differs.')
            criteria={'A_accuracy':sum(cm[i][i] for i in range(3))>=54,
                'B_class_recall':{name:cm[i][i]>=math.ceil(.9*sum(cm[i])) for i,name in enumerate(core.NAMES)}}
            criteria['B_overall']=all(criteria['B_class_recall'].values())
            if metrics['criteria']!=criteria:
                raise core.ContractError('Unrounded acceptance criteria differ.')
            for path in paths.values():
                hashes[str(path.relative_to(core.ROOT))]=core.sha_file(path)
            candidates.append({**item,'variant':variant,'local_development':metrics})
    if len(candidates)!=12 or len(selected['candidates'])!=12:
        raise core.ContractError('Exactly twelve candidates required.')
    ranked=sorted(candidates,key=independent_key,reverse=True)
    winner=ranked[0]; runner_up=ranked[1]
    if selected['selected']!=winner or selected['candidates']!=candidates or core.choose_candidate(candidates)!=winner:
        raise core.ContractError('Frozen selection does not match independently ranked candidates.')
    keys=core.SETTINGS['selection_order']
    decisive=next((keys[i] for i,(a,b) in enumerate(zip(independent_key(winner),independent_key(runner_up))) if a!=b),None)
    before=core.json_read(OUT/'preservation-before.json')
    historical=core.json_read(core.ROOT/'preservation-before.json')
    for name,digest in {**before,**historical}.items():
        if core.sha_file(core.WORKSPACE/name)!=digest:
            raise core.ContractError('Pre-existing protected file changed: '+name)
    if list(core.ROOT.glob('final-evaluation-*.json')):
        raise core.ContractError('Unexpected final-evaluation marker.')
    for name in ('selected-model.json','input/development-manifest.json','input/synthetic-manifest.json','training-manifest.json'):
        hashes[name]=core.sha_file(core.ROOT/name)
    for name in ('score-development-A','score-development-B','score-development-C','select-development'):
        for suffix in ('.txt','.exit.json'):
            path=core.ROOT/'logs'/(name+suffix)
            hashes[str(path.relative_to(core.ROOT))]=core.sha_file(path)
    result={'completed_at_utc':core.now(),'cohort':'Protected DEV60 local development; not final-test evidence',
        'records':60,'class_support':{'Low':18,'Moderate':15,'High':27},'DEV60_sha256':frozen['sha256'],
        'human_reference_qualification':'Research-team-approved Rubric v2.1 development labels; model-blinded labeling/adjudication. Adjudicator saw operational rule recommendations, not classifier predictions. Not completely unaided or independent expert validation.',
        'C_training_review_qualification':'Research-team guided batch sign-off for REV90; not independent expert validation.',
        'candidates':candidates,'ranking':[{'variant':c['variant'],'epoch':c['epoch'],'selection_tuple':independent_key(c)} for c in ranked],
        'selection_order':keys,'winner':winner,'runner_up':{'variant':runner_up['variant'],'epoch':runner_up['epoch']},
        'decisive_comparison_with_runner_up':decisive,
        'selected_checkpoint_absolute_path':str((core.ROOT/winner['checkpoint']).resolve()),
        'selected_checkpoint_hashes':winner['checkpoint_hashes'],
        'acceptance_scope':'DEV60 development-only; same cohort selected the winner; no untouched final acceptance established',
        'acceptance':winner['local_development']['criteria'],
        'minimum_correct_for_90_percent':{'overall':54,'Low':17,'Moderate':14,'High':25},
        'checkpoint_files_verified':checkpoint_files,'development_predictions_reconciled':12*60,
        'preexisting_FT1_files_unchanged':len(before),'historical_files_unchanged':len(historical),
        'research_candidate_selected_and_identified':True,'production_integration_readiness_established':False,
        'integration_readiness_limitation':'A development winner is available for subsequent engineering review, but final-test validation and application-specific integration/acceptance remain unperformed.',
        'retrained':False,'thresholds_tuned':False,'Stanford_test_UPenn_future_final_inference':False,
        'application_integrated':False,'database_access':False}
    core.write_json(OUT/'comparison.json',result,exclusive=True)
    flat=[]
    for c in candidates:
        m=c['local_development']
        record={'variant':c['variant'],'epoch':c['epoch'],'accuracy':m['accuracy'],'balanced_accuracy':m['balanced_accuracy'],
            'macro_precision':m['macro_precision'],'macro_recall':m['macro_recall'],'macro_f1':m['macro_f1'],
            'weighted_f1':m['weighted_f1'],'Stanford_validation_macro_f1':c['stanford_validation']['macro_f1'],
            'A_accuracy_pass':m['criteria']['A_accuracy'],'B_all_recalls_pass':m['criteria']['B_overall']}
        for name in core.NAMES:
            for metric,value in m['per_class'][name].items():record[name+'_'+metric]=value
        for i,a in enumerate(core.NAMES):
            for j,p in enumerate(core.NAMES):record['actual_'+a+'_predicted_'+p]=m['confusion_matrix'][i][j]
        flat.append(record)
    path=OUT/'comparison.csv'
    with path.open('x',encoding='utf-8',newline='') as stream:
        writer=csv.DictWriter(stream,fieldnames=list(flat[0]));writer.writeheader();writer.writerows(flat)
    m=winner['local_development']
    lines=['# FT-1 frozen DEV60 comparison and development selection','',
        'November 11, 2026 (Asia/Manila). All 12 retained A/B/C epoch checkpoints were scored once through the unchanged protected-development workflow. No model was retrained or modified. DEV60 contains 60 unchanged concerns: Low 18 / Moderate 15 / High 27. Urgent remains outside the three-class model.','',
        f"**Selected development winner: {winner['variant']}, epoch {winner['epoch']}.** The decisive field against the runner-up ({runner_up['variant']}, epoch {runner_up['epoch']}) is `{decisive}`. Comparisons use full-precision values before formatting; no alternative winner is chosen using the acceptance thresholds.",'',
        '## Complete checkpoint comparison','',
        '| Variant | Epoch | Accuracy | Balanced accuracy | Macro-F1 | High recall | Moderate recall | Stanford-validation Macro-F1 | A accuracy >=90% | B all recalls >=90% |',
        '| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- | --- |']
    for c in candidates:
        v=c['local_development']
        lines.append(f"| {c['variant']} | {c['epoch']} | {pct(v['accuracy'])} | {pct(v['balanced_accuracy'])} | {v['macro_f1']:.12f} | {pct(v['per_class']['High']['recall'])} | {pct(v['per_class']['Moderate']['recall'])} | {c['stanford_validation']['macro_f1']:.12f} | {'PASS' if v['criteria']['A_accuracy'] else 'FAIL'} | {'PASS' if v['criteria']['B_overall'] else 'FAIL'} |")
    lines += ['', '## Frozen selection order','',
        'Descending DEV60 Macro-F1, High recall, Moderate recall, Balanced Accuracy, Stanford-validation Macro-F1; then simpler variant A before B before C; then earlier epoch. The existing `core.choose_candidate` and a separately implemented tuple ranking agreed exactly. No final-test or UPenn results were used.','',
        'Ranked candidates (the full tuple is preserved in JSON):','']
    for index,c in enumerate(ranked,start=1):
        lines.append(f"{index}. {c['variant']} epoch {c['epoch']}: {list(independent_key(c))}")
    lines += ['', '## Selected checkpoint and acceptance interpretations','',
        f"Checkpoint: `{result['selected_checkpoint_absolute_path']}`.",'',
        f"Adapter/classifier SHA-256: `{winner['checkpoint_hashes']['adapter_model.safetensors']}`.",'',
        f"Selected-model record SHA-256: `{hashes['selected-model.json']}`.",'',
        f"DEV60 SHA-256: `{frozen['sha256']}`.",'',
        f"A — overall accuracy >=90%: **{'PASS' if m['criteria']['A_accuracy'] else 'FAIL'}**, {pct(m['accuracy'])}, {sum(m['confusion_matrix'][i][i] for i in range(3))}/60 correct. Requires at least 54/60.",'']
    for i,name in enumerate(core.NAMES):
        pc=m['per_class'][name]
        lines.append(f"- B-{name} — recall >=90%: **{'PASS' if m['criteria']['B_class_recall'][name] else 'FAIL'}**, {pct(pc['recall'])}, {m['confusion_matrix'][i][i]}/{pc['support']} correct. Requires {math.ceil(.9*pc['support'])}/{pc['support']}.")
    lines += ['',f"B-overall — all three recalls >=90%: **{'PASS' if m['criteria']['B_overall'] else 'FAIL'}**.",'',
        'These are development-cohort results, not untouched-final-test acceptance. DEV60 was used to choose among 12 checkpoints, so its winning score is susceptible to selection optimism. Overall accuracy and all-class recall acceptance are different criteria.','',
        '**Integration readiness:** one checkpoint is selected, hash-identified and available for subsequent integration engineering review. Production/institutional readiness is not established by this model-selection exercise. The separate untouched final evaluation and application-specific integration/acceptance have not occurred. No application changes are made.','',
        '## Per-checkpoint class metrics and confusion matrices','',
        'All matrices use actual rows and predicted columns in Low / Moderate / High order. Undefined precision/F1 uses zero, matching the frozen evaluator. No threshold tuning was performed.','']
    for c in candidates:
        v=c['local_development']
        lines += [f"### {c['variant']} epoch {c['epoch']}",'',
            f"Accuracy {pct(v['accuracy'])}; balanced accuracy {pct(v['balanced_accuracy'])}; Macro-F1 {v['macro_f1']:.12f}; macro precision {v['macro_precision']:.12f}; macro recall {v['macro_recall']:.12f}; weighted F1 {v['weighted_f1']:.12f}.",'',
            '| Class | Precision | Recall | F1 | Support | Predicted |','| --- | ---: | ---: | ---: | ---: | ---: |']
        for name in core.NAMES:
            pc=v['per_class'][name]
            lines.append(f"| {name} | {pc['precision']:.12f} | {pc['recall']:.12f} | {pc['f1']:.12f} | {pc['support']} | {pc['predicted']} |")
        lines += ['', '```text', *[' '.join(f'{n:2d}' for n in row) for row in v['confusion_matrix']], '```','',
            f"Adapter/classifier SHA-256: `{c['checkpoint_hashes']['adapter_model.safetensors']}`.",'']
    lines += ['## Provenance, preservation and evidence','',
        result['human_reference_qualification']+' C augmentation uses '+result['C_training_review_qualification'], '',
        f"All {checkpoint_files} checkpoint-file hashes, 720 saved DEV60 predictions, 12 metric sets, confusion matrices and checkpoint/cohort bindings reconciled. All {len(before)} pre-existing FT-1/source files and {len(historical)} historical/application protected files matched their recorded hashes. Frozen v1 reference checks passed. No database access, application startup, Stanford-test/UPenn/future-final inference, training, model modification or label/text change occurred.",'',
        'Machine-readable `development-comparison/comparison.json` contains full-precision metrics, all checkpoint hashes, ranking tuples and selected-model rationale; `comparison.csv` contains per-class metrics and all nine confusion-matrix cells for every checkpoint. Per-example probabilities, labels and source text hashes remain in each `runs/*/development-epoch-*.predictions.jsonl`. The evidence manifest hashes these files, bindings, logs, selection record and report.','',
        '## Exact execution commands','', '```powershell',
        "& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B -c \"import sys; sys.path.insert(0, 'tools/concern-ai/priority-model-v2/ft-1'); import core, run_ab; [run_ab.run_phase('score-development-'+v, [str(core.HERE/'train.py'), 'score-development', '--variant', v]) for v in ('A','B','C')]\"",
        "& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B -c \"import sys; sys.path.insert(0, 'tools/concern-ai/priority-model-v2/ft-1'); import core, run_ab; run_ab.run_phase('select-development', [str(core.HERE/'train.py'), 'select'])\"",
        "& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-1/report_dev60.py",'```','',
        'The unchanged scorer loads each adapter/classifier read-only with local files, inference mode and fixed argmax. Expected new-head initialization and existing PEFT configuration warnings may be present during fresh-base construction/unloading; all child phases exited 0 and checkpoint/cohort bindings were verified. No retry or repeated scoring occurred.','',
        'New source/documentation: `report_dev60.py` and this report. New ignored outputs: `development-comparison/`, 48 per-checkpoint DEV60 artifacts, scoring/selection logs and exit records, and `selected-model.json`. Earlier execution/intake reports remain historical and unchanged. Work stops after development selection.','']
    with REPORT.open('x',encoding='utf-8',newline='\n') as stream:
        stream.write('\n'.join(lines))
    for p in (OUT/'comparison.json',OUT/'comparison.csv'):
        hashes[str(p.relative_to(core.ROOT))]=core.sha_file(p)
    for p in (OUT/'preflight.json',OUT/'preservation-before.json'):
        hashes[str(p.relative_to(core.ROOT))]=core.sha_file(p)
    core.write_json(OUT/'evidence-manifest.json',{'completed_at_utc':core.now(),'artifacts_relative_to_FT1':hashes,
        'report':str(REPORT.relative_to(core.WORKSPACE)),'report_sha256':core.sha_file(REPORT),
        'report_source_sha256':core.sha_file(Path(__file__)),'selected_variant':winner['variant'],'selected_epoch':winner['epoch'],
        'model_checkpoint_hashes_verified':True,'protected_files_unchanged':True,'final_evaluation_performed':False,
        'application_integrated':False},exclusive=True)
    print(json.dumps({'selected_variant':winner['variant'],'selected_epoch':winner['epoch'],
        'metrics':m,'decisive_field':decisive,'checkpoint':result['selected_checkpoint_absolute_path'],
        'adapter_sha256':winner['checkpoint_hashes']['adapter_model.safetensors'],
        'production_readiness_established':False},indent=2))


if __name__=='__main__':main()
