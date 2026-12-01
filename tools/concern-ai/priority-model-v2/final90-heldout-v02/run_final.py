"""One-time held-out harness around the actual frozen v0.2 functions."""
from collections import Counter
import csv
import ctypes
from datetime import datetime,timezone
import hashlib
import json
import os
from pathlib import Path
import sys
import time
import winreg

from method import (ROOT,HERE,WORKSPACE,V02_SOURCE,V02_SEAL,SOURCE_HASHES,CONFIG,MODEL,MODEL_DIGEST,
                    FIELDS,CLASSES,sha,write,load,rows,guard,verify_sources,verify_input,
                    extract,decide,resolve,metrics,identity,request)


def now():return datetime.now(timezone.utc).isoformat()


def verified_run():
    seal=load(ROOT/'frozen-final-run.json')
    for name,digest in seal['files'].items():
        if sha(WORKSPACE/name)!=digest:raise RuntimeError('Frozen final harness/method/input changed: '+name)
    verify_sources();identity()
    return seal


def freeze():
    guard()
    if (ROOT/'frozen-final-run.json').exists():raise RuntimeError('Final90 run already frozen.')
    cohort=load(ROOT/'cohort-check.json');assert cohort['selected_records']==90
    assert cohort['priority_counts']=={'Low':39,'Moderate':21,'High':30}
    assert cohort['possible_urgent_counts']=={'Yes':7,'No':83}
    assert sha(ROOT/'input/inference-only.jsonl')==cohort['input_sha256']
    verify_input(rows(ROOT/'input/inference-only.jsonl'))
    assert sha(ROOT/'input/text-hashes.jsonl')==cohort['text_hash_register_sha256']
    assert load(ROOT/'method-reference/inference.frozen.json')==CONFIG
    assert sha(ROOT/'method-reference/inference.frozen.json')==V02_SEAL['configuration_sha256']
    assert sha(ROOT/'method-reference/schema.frozen.json')==V02_SEAL['schema_sha256']
    assert sha(ROOT/'method-reference/decision.frozen.json')==V02_SEAL['decision_specification_sha256']
    verify_sources();model=identity();version=request('version');assert version['version']=='0.40.16'
    show=request('show',{'model':MODEL});assert not show.get('remote_host') and not show.get('remote_model')
    assert 'REMOTE ' not in show.get('modelfile','')
    write(ROOT/'setup/model-show.json',show)
    models=load(ROOT/'setup/model-files.json')
    for name,digest in models['files'].items():assert sha(WORKSPACE/name)==digest
    with winreg.OpenKey(winreg.HKEY_LOCAL_MACHINE,r'HARDWARE\DESCRIPTION\System\CentralProcessor\0') as key:
        cpu=winreg.QueryValueEx(key,'ProcessorNameString')[0].strip()
    class Memory(ctypes.Structure):
        _fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong)]+[(n,ctypes.c_ulonglong) for n in ('total_physical','available_physical','total_page','available_page','total_virtual','available_virtual','extended')]
    m=Memory();m.length=ctypes.sizeof(m);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(m))
    write(ROOT/'hardware.json',{'CPU':cpu,'logical_threads':os.cpu_count(),'RAM_bytes':m.total_physical,
        'GPU':'NVIDIA GeForce RTX2050,4GiB; actual placement recorded after inference'})
    files=[p for p in HERE.iterdir() if p.is_file()]
    files += [ROOT/n for n in ('cohort-check.json','hardware.json','input/inference-only.jsonl','input/text-hashes.jsonl',
        'method-reference/inference.frozen.json','method-reference/schema.frozen.json','method-reference/decision.frozen.json',
        'setup/model-show.json','setup/local-server.json','setup/portable-runtime.json','setup/model-files.json')]
    references={str(p.relative_to(WORKSPACE)):sha(p) for p in files};references.update(SOURCE_HASHES)
    write(ROOT/'frozen-final-run.json',{'frozen_at_utc':now(),'purpose':'One-time Final90 held-out evaluation; not development/calibration/tuning',
        'selected_records':90,'source_workbook_sha256':cohort['source_sha256'],'gold_sha256':cohort['gold_sha256'],
        'model':model,'model_digest':MODEL_DIGEST,'runtime_version':version,
        'prompt_sha256':V02_SEAL['prompt_sha256'],'schema_sha256':V02_SEAL['schema_sha256'],
        'configuration_sha256':V02_SEAL['configuration_sha256'],'decision_specification_sha256':V02_SEAL['decision_specification_sha256'],
        'reuse':'Actual immutable v0.2 client.extract, decision.decide, decision.resolve and decision.metrics functions imported by exact source path; no replacement classifier.',
        'method_detail':'Frozen v0.2 uses effective flags after routine consistency and imminent-critical-blockage derivation; its simplified rubric description is not substituted for the actual code.',
        'input_fields':['Candidate ID','Student Concern'],'gold_available_to_inference':False,
        'expected_accuracy_benchmark':.9,'expected_correct_benchmark':81,'benchmark_reporting_only':True,
        'files':references,'model_files':models['files'],'paid_inference_calls':0,'inference_started':False})
    print('FINAL90 verified and frozen. Human labels will remain hidden during inference. No tuning will be performed.',flush=True)
    print(json.dumps({'prompt_sha256':V02_SEAL['prompt_sha256'],'model_digest':MODEL_DIGEST,'source_sha256':cohort['source_sha256'],'cases':90}),flush=True)


def predict():
    guard();seal=verified_run()
    if (ROOT/'generation-started.json').exists():raise RuntimeError('One-time Final90 pass already started. No automatic retry or alternate run.')
    cases=verify_input(rows(ROOT/'input/inference-only.jsonl'))
    hashes={r['Candidate ID']:r['text_sha256'] for r in rows(ROOT/'input/text-hashes.jsonl')}
    assert len(hashes)==90
    prompt=(V02_SOURCE/'extraction-prompt.txt').read_text(encoding='utf-8')
    assert sha(V02_SOURCE/'extraction-prompt.txt')==seal['prompt_sha256']
    write(ROOT/'generation-started.json',{'started_at_utc':now(),'cases':90,'frozen_run_sha256':sha(ROOT/'frozen-final-run.json'),
        'human_labels_available':False,'model_input':'Fixed frozen v0.2 system prompt + Student Concern only; Candidate ID is tracking metadata, not a label/input instruction.',
        'retry_count':0,'previous_predictions_available':False})
    output=ROOT/'predictions/predictions.jsonl';output.parent.mkdir(exist_ok=True);started=time.monotonic()
    with output.open('x',encoding='utf-8',newline='\n') as f:
        for index,r in enumerate(cases,1):
            candidate=r['Candidate ID'];text=r['Student Concern']
            assert hashlib.sha256(text.encode('utf-8')).hexdigest()==hashes[candidate]
            try:raw,metadata,issues=extract(text,prompt)
            except Exception as error:
                write(ROOT/'generation-failure.json',{'candidate_id':candidate,'completed_before_failure':index-1,
                    'error':type(error).__name__+': '+str(error),'retry_performed':False,'gold_opened':False})
                raise
            prediction={'Candidate ID':candidate,'text_sha256':hashes[candidate],'extraction':raw,
                **decide(raw),'consistency':resolve(raw),'evidence_validation_issues':issues,'metadata':metadata}
            write(ROOT/f'predictions/case-{index:03d}.json',prediction)
            f.write(json.dumps(prediction,ensure_ascii=False,allow_nan=False)+'\n');f.flush();os.fsync(f.fileno())
            progress={'completed':index,'total':90,'elapsed_seconds':time.monotonic()-started,'human_labels_opened':False}
            write(ROOT/f'progress/case-{index:03d}.json',progress);print(json.dumps(progress),flush=True)
    identity();verify_sources()
    predicted=rows(output);assert len(predicted)==90 and {p['Candidate ID'] for p in predicted}=={r['Candidate ID'] for r in cases}
    write(ROOT/'predictions-frozen.json',{'frozen_at_utc':now(),'records':90,'predictions_sha256':sha(output),
        'model_digest':MODEL_DIGEST,'prompt_sha256':seal['prompt_sha256'],'schema_sha256':seal['schema_sha256'],
        'configuration_sha256':seal['configuration_sha256'],'decision_sha256':seal['decision_specification_sha256'],
        'placement':request('ps'),'all_raw_extractions_and_decisions_saved':True,
        'human_labels_opened_during_generation':False,'sealed_before_gold_reveal':True,'prediction_retries':0})
    print('Predictions frozen. Human ground truth may now be revealed for evaluation.',flush=True)


def score():
    guard(gold=True);seal=verified_run()
    if (ROOT/'metrics.json').exists():raise RuntimeError('Final90 already scored. No alternate selection or score overwrite.')
    pseal=load(ROOT/'predictions-frozen.json');assert pseal['records']==90 and pseal['sealed_before_gold_reveal']
    assert sha(ROOT/'predictions/predictions.jsonl')==pseal['predictions_sha256']
    assert sha(ROOT/'protected/final90.gold.jsonl')==seal['gold_sha256']
    cohort=load(ROOT/'cohort-check.json')
    assert sha(cohort['source_path'])==cohort['source_sha256']
    assert sha(ROOT/'protected/CONSULTA_AI_FINAL90_FROZEN_READY_FOR_QWEN.xlsx')==cohort['source_sha256']
    gold=rows(ROOT/'protected/final90.gold.jsonl');by_id={r['Candidate ID']:r for r in gold}
    predicted=rows(ROOT/'predictions/predictions.jsonl')
    assert len(gold)==len(predicted)==len(by_id)==90
    assert set(by_id)=={p['Candidate ID'] for p in predicted}
    for p in predicted:
        assert p['text_sha256']==by_id[p['Candidate ID']]['text_sha256']
        assert {k:p[k] for k in ('priority','possible_urgent')}==decide(p['extraction'])
        assert p['consistency']==resolve(p['extraction'])
    result=metrics([by_id[p['Candidate ID']]['Human Final Priority'] for p in predicted],[p['priority'] for p in predicted])
    assert {name:result['per_class'][name]['support'] for name in CLASSES}=={'Low':39,'Moderate':21,'High':30}
    tp=sum(p['possible_urgent'] and by_id[p['Candidate ID']]['Human Final Possible Urgent']=='Yes' for p in predicted)
    fp=sum(p['possible_urgent'] and by_id[p['Candidate ID']]['Human Final Possible Urgent']=='No' for p in predicted)
    fn=sum(not p['possible_urgent'] and by_id[p['Candidate ID']]['Human Final Possible Urgent']=='Yes' for p in predicted)
    tn=90-tp-fp-fn;precision=tp/(tp+fp) if tp+fp else 0.;recall=tp/(tp+fn) if tp+fn else 0.
    urgent={'TP':tp,'FP':fp,'FN':fn,'TN':tn,'accuracy':(tp+tn)/90,'precision':precision,'recall':recall,
        'f1':2*precision*recall/(precision+recall) if precision+recall else 0.,'positive_class':'Yes','human_positive':tp+fn,'predicted_positive':tp+fp}
    assert urgent['human_positive']==7
    matrix=result['confusion_matrix']
    directions={f'{CLASSES[i]} -> {CLASSES[j]}':matrix[i][j] for i,j in ((0,1),(0,2),(1,0),(1,2),(2,0),(2,1))}
    issues=Counter(q['issue'] for p in predicted for q in p['evidence_validation_issues'])
    result={**result,'incorrect':90-result['correct'],'possible_urgent':urgent,'error_directions':directions,
        'expected_benchmark':.9,'benchmark_correct_count':81,
        'benchmark_status':'REACHED' if result['correct']>=81 else 'NOT REACHED',
        'benchmark_statement':'EXPECTED BENCHMARK REACHED' if result['correct']>=81 else 'EXPECTED BENCHMARK NOT REACHED',
        'interpretation':'Held-out Final90 result for the fixed v0.2 method on the user-designated frozen cohort. CAL90 remains development performance, not final accuracy.',
        'raw_contradictions':sum(p['consistency']['raw_contradiction'] for p in predicted),
        'evidence_contract_defect_counts':dict(issues),'records_with_evidence_defects':sum(bool(p['evidence_validation_issues']) for p in predicted),
        'predictions_sha256':pseal['predictions_sha256'],'scored_at_utc':now(),'no_prediction_or_label_changes':True}
    write(ROOT/'metrics.json',result)
    write(ROOT/'confusion-matrix.json',{'matrix':matrix,**result['confusion_matrix_axes']})
    output_rows=[]
    for p in predicted:
        g=by_id[p['Candidate ID']]
        output_rows.append({'Candidate ID':g['Candidate ID'],'Language Style':g['Language Style'],'Student Concern':g['Student Concern'],
            **{field:p['extraction'][field]['value'] for field in FIELDS},
            'Qwen/Rubric Predicted Priority':p['priority'],'Human Final Priority':g['Human Final Priority'],
            'Priority Correct?':'Yes' if p['priority']==g['Human Final Priority'] else 'No',
            'Predicted Possible Urgent':'Yes' if p['possible_urgent'] else 'No',
            'Human Final Possible Urgent':g['Human Final Possible Urgent'],
            'Urgent Correct?':'Yes' if p['possible_urgent']==(g['Human Final Possible Urgent']=='Yes') else 'No',
            'Effective Current Impact':p['consistency']['effective_flags'][FIELDS[0]],
            'Effective Critical Deadline Blocker':p['consistency']['effective_flags'][FIELDS[8]],
            'Raw Consistency Failure':p['consistency']['raw_contradiction'],
            'Imminent Blockage Derivation Applied':p['consistency']['imminent_blockage_derivation_applied'],
            'Evidence Contract Defect Count':len(p['evidence_validation_issues'])})
    write(ROOT/'results/rows.json',output_rows)
    csv_path=ROOT/'results/CONSULTA_AI_FINAL90_QWEN_V02_RESULTS.csv'
    with csv_path.open('x',encoding='utf-8-sig',newline='') as f:
        writer=csv.DictWriter(f,fieldnames=list(output_rows[0]));writer.writeheader();writer.writerows(output_rows)
    print(json.dumps({k:result[k] for k in ('correct','incorrect','accuracy','balanced_accuracy','macro_precision','macro_recall','macro_f1','per_class','confusion_matrix','error_directions','possible_urgent','benchmark_status','raw_contradictions','evidence_contract_defect_counts','records_with_evidence_defects')}),flush=True)


if __name__=='__main__':
    args=sys.argv[1:]
    if args==['freeze']:freeze()
    elif args==['predict']:predict()
    elif args==['score']:score()
    else:raise SystemExit('Only freeze, predict, score. No training, tuning, calibration or alternate-evaluation interface.')
