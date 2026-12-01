"""One approved CAL90 evidence pass and a separate post-seal scoring phase."""
from collections import Counter
import ctypes
from datetime import datetime,timezone
import json
import os
from pathlib import Path
import sys
import time
import winreg

from client import HERE,ROOT,WORKSPACE,CONFIG,SCHEMA,MODEL,MODEL_DIGEST,sha,write,guard,request,identity,extract
from decision import FIELDS,HIGH_FIELDS,decide,resolve,metrics,CLASSES


def now():return datetime.now(timezone.utc).isoformat()
def load(path):return json.loads(Path(path).read_text(encoding='utf-8-sig'))
def rows(path):return [json.loads(line) for line in Path(path).read_text(encoding='utf-8').splitlines() if line.strip()]


def frozen():
    seal=load(ROOT/'frozen.json')
    for name,digest in seal['files'].items():
        if sha(WORKSPACE/name)!=digest:raise RuntimeError('Frozen method changed: '+name)
    identity()
    return seal


def freeze():
    guard()
    if (ROOT/'frozen.json').exists():raise RuntimeError('Already frozen; preserve this method.')
    approved=load(ROOT/'approval.json');assert approved['records']==90
    registration=load(ROOT/'registration.json')
    assert CONFIG['options']==registration['v0_1_inference_options']
    assert (HERE/'extraction-prompt.txt').read_bytes().startswith(
        (ROOT/'setup/v0.1-prompt-prefix.txt').read_bytes())
    assert sha(ROOT/'setup/v0.1-prompt-prefix.txt')==registration['v0_1_prompt_sha256']
    assert sha(ROOT/'input/text-only.jsonl')==approved['artifacts']['text_only_sha256']
    model=identity();version=request('version');assert version['version']=='0.40.16'
    show=request('show',{'model':MODEL})
    assert not show.get('remote_host') and not show.get('remote_model')
    assert 'REMOTE ' not in show.get('modelfile','')
    write(ROOT/'setup/model-show.json',show)
    model_files=load(ROOT/'setup/model-files.json')
    for name,digest in model_files['files'].items():assert sha(WORKSPACE/name)==digest
    write(ROOT/'schema.frozen.json',SCHEMA);write(ROOT/'inference.frozen.json',CONFIG)
    assert sha(ROOT/'schema.frozen.json')==registration['v0_1_schema_sha256']
    specification={'method_version':'v0.2','rubric_version':'v2.1','signals':list(FIELDS),'class_order':list(CLASSES),
        'High':{'required':FIELDS[0],'any_of':list(HIGH_FIELDS)},
        'Moderate':'Otherwise, meaningful_current_academic_impact == true',
        'Low':'Otherwise',
        'possible_urgent':{'all_of':list(FIELDS[9:])},
        'resolution_order':[
            'Record raw routine-only AND raw current-impact contradiction; preserve raw extraction.',
            'If routine-only true, force effective current impact false.',
            'If imminent consequence AND active critical blockage true, derive effective critical-deadline-blocker and effective current impact true.',
            'Apply High/Moderate/Low to effective flags; Possible Urgent remains raw imminent AND raw blockage.'
        ],
        'tie_break':'Lower adjacent level unless explicit evidence satisfies the higher-level condition.',
        'no_case_overrides':True,
        'excerpt_errors':'Report without flipping booleans, manually fixing predictions or replaying cases.'}
    write(ROOT/'decision.frozen.json',specification)
    with winreg.OpenKey(winreg.HKEY_LOCAL_MACHINE,r'HARDWARE\DESCRIPTION\System\CentralProcessor\0') as key:
        cpu=winreg.QueryValueEx(key,'ProcessorNameString')[0].strip()
    class Memory(ctypes.Structure):
        _fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong)]+[(n,ctypes.c_ulonglong) for n in ('total_physical','available_physical','total_page','available_page','total_virtual','available_virtual','extended')]
    memory=Memory();memory.length=ctypes.sizeof(memory)
    assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(memory))
    write(ROOT/'hardware.json',{'CPU':cpu,'logical_CPU_threads':os.cpu_count(),
        'physical_CPU_cores':6,'core_count_source':'Prior verified read-only hardware discovery on this workstation.',
        'RAM_bytes':memory.total_physical,'available_RAM_at_freeze':memory.available_physical,
        'GPU':'NVIDIA GeForce RTX 2050, 4 GiB; actual placement captured from owned local runtime.'})
    files=[p for p in HERE.iterdir() if p.is_file()]
    files += [ROOT/p for p in ('approval.json','registration.json','v0.1-preservation-before.json','schema.frozen.json','inference.frozen.json','decision.frozen.json','hardware.json','input/text-only.jsonl','setup/local-server.json','setup/portable-runtime.json','setup/model-show.json','setup/model-files.json','setup/v0.1-prompt-prefix.txt')]
    write(ROOT/'frozen.json',{'frozen_at_utc':now(),'model':model,'model_digest':MODEL_DIGEST,
        'runtime_version':version,'prompt_sha256':sha(HERE/'extraction-prompt.txt'),
        'schema_sha256':sha(ROOT/'schema.frozen.json'),'configuration_sha256':sha(ROOT/'inference.frozen.json'),
        'decision_specification_sha256':sha(ROOT/'decision.frozen.json'),
        'approval_manifest_sha256':sha(ROOT/'approval.json'),
        'workbook_sha256':approved['workbook_sha256'],
        'gold_sha256':approved['artifacts']['gold_sha256'],
        'model_files':model_files['files'],
        'files':{str(p.relative_to(WORKSPACE)):sha(p) for p in files},
        'calibration_inference_started':False,'paid_inference_calls':0,
        'data_separation':'Intake reconciled explicit labels/counts. Generation process cannot open human labels, any XLSX or previous evaluation/training corpora.'})
    print(json.dumps({'frozen':True,'model_digest':MODEL_DIGEST,'prompt_sha256':sha(HERE/'extraction-prompt.txt'),
        'schema_sha256':sha(ROOT/'schema.frozen.json'),'decision_sha256':sha(ROOT/'decision.frozen.json'),
        'calibration_predictions':0}),flush=True)


def predict():
    guard();seal=frozen()
    if (ROOT/'generation-started.json').exists():raise RuntimeError('The single CAL90 pass has already started. No rerun.')
    values=rows(ROOT/'input/text-only.jsonl')
    assert len(values)==90 and len({r['case_id'] for r in values})==90
    assert all(set(r)=={'case_id','concern_text','text_sha256'} for r in values)
    prompt=(HERE/'extraction-prompt.txt').read_text(encoding='utf-8')
    write(ROOT/'generation-started.json',{'started_at_utc':now(),'cases':90,'frozen_manifest_sha256':sha(ROOT/'frozen.json'),
        'human_labels_available_to_generation':False,'retries':0,'concern_text_only':True})
    output=ROOT/'predictions/predictions.jsonl';output.parent.mkdir(exist_ok=True)
    start=time.monotonic()
    with output.open('x',encoding='utf-8',newline='\n') as stream:
        for i,r in enumerate(values,1):
            try:
                extraction,metadata,issues=extract(r['concern_text'],prompt)
            except Exception as error:
                write(ROOT/'generation-failure.json',{'case_id':r['case_id'],'completed':i-1,
                    'error':type(error).__name__+': '+str(error),'retried':False,'human_labels_opened':False})
                raise
            result={'case_id':r['case_id'],'text_sha256':r['text_sha256'],
                'extraction':extraction,**decide(extraction),'consistency':resolve(extraction),
                'evidence_validation_issues':issues,'metadata':metadata}
            write(ROOT/f'predictions/{r["case_id"]}.json',result)
            stream.write(json.dumps(result,ensure_ascii=False,allow_nan=False)+'\n');stream.flush();os.fsync(stream.fileno())
            progress={'completed':i,'total':90,'elapsed_seconds':time.monotonic()-start,'human_labels_opened':False}
            write(ROOT/f'progress/case-{i:02d}.json',progress)
            print(json.dumps(progress),flush=True)
    identity()
    predicted=rows(output);assert len(predicted)==90 and {r['case_id'] for r in predicted}=={r['case_id'] for r in values}
    consistency={'computed_before_gold_scoring':True,
        'raw_contradiction_count':sum(p['consistency']['raw_contradiction'] for p in predicted),
        'raw_contradiction_case_ids':[p['case_id'] for p in predicted if p['consistency']['raw_contradiction']],
        'imminent_blockage_derivation_count':sum(p['consistency']['imminent_blockage_derivation_applied'] for p in predicted),
        'derived_signal_change_count':sum(bool(p['consistency']['derived_signal_changes']) for p in predicted),
        'routine_only_with_imminent_blockage_count':sum(p['consistency']['routine_only_with_imminent_blockage'] for p in predicted)}
    write(ROOT/'consistency-summary.pre-score.json',consistency)
    write(ROOT/'predictions-frozen.json',{'frozen_at_utc':now(),'records':90,'predictions_sha256':sha(output),
        'model_digest':MODEL_DIGEST,'prompt_sha256':seal['prompt_sha256'],
        'schema_sha256':seal['schema_sha256'],'configuration_sha256':seal['configuration_sha256'],
        'decision_sha256':seal['decision_specification_sha256'],
        'consistency_summary_sha256':sha(ROOT/'consistency-summary.pre-score.json'),
        'placement':request('ps'),'human_labels_opened_during_generation':False,
        'all_extractions_and_deterministic_predictions_sealed_before_scoring':True})
    print(json.dumps({'predictions_frozen':90,'human_labels_opened':False}),flush=True)


def score():
    guard(gold=True)
    if (ROOT/'metrics.json').exists():raise RuntimeError('Scoring already complete.')
    seal=frozen();predicted=rows(ROOT/'predictions/predictions.jsonl');pseal=load(ROOT/'predictions-frozen.json')
    assert sha(ROOT/'predictions/predictions.jsonl')==pseal['predictions_sha256']
    assert sha(ROOT/'protected/cal90.gold.jsonl')==seal['gold_sha256']
    approved=load(ROOT/'approval.json')
    assert sha(approved['workbook_original_path'])==approved['workbook_sha256']
    assert sha(ROOT/'protected/CONSULTA_AI_PHASE2_CAL90_HUMANIZED_FOR_REVIEW.xlsx')==approved['workbook_sha256']
    gold=rows(ROOT/'protected/cal90.gold.jsonl');by_id={r['case_id']:r for r in gold}
    assert len(gold)==len(predicted)==90 and set(by_id)=={p['case_id'] for p in predicted}
    for p in predicted:
        assert p['text_sha256']==by_id[p['case_id']]['text_sha256']
        assert {k:p[k] for k in ('priority','possible_urgent')}==decide(p['extraction'])
        assert p['consistency']==resolve(p['extraction'])
    actual=[by_id[p['case_id']]['human_priority'] for p in predicted]
    calculated=[p['priority'] for p in predicted]
    result=metrics(actual,calculated)
    tp=sum(p['possible_urgent'] and by_id[p['case_id']]['human_possible_urgent'] for p in predicted)
    fp=sum(p['possible_urgent'] and not by_id[p['case_id']]['human_possible_urgent'] for p in predicted)
    fn=sum(not p['possible_urgent'] and by_id[p['case_id']]['human_possible_urgent'] for p in predicted)
    tn=90-tp-fp-fn;precision=tp/(tp+fp) if tp+fp else 0.;recall=tp/(tp+fn) if tp+fn else 0.
    urgent={'TP':tp,'FP':fp,'FN':fn,'TN':tn,'precision':precision,'recall':recall,
        'f1':2*precision*recall/(precision+recall) if precision+recall else 0.,
        'accuracy':(tp+tn)/90,'human_positive':tp+fn,'predicted_positive':tp+fp,
        'separate_from_priority':True}
    languages={}
    for language in ('english','cebuano_english','taglish'):
        subset=[p for p in predicted if by_id[p['case_id']]['language_style']==language]
        correct=sum(p['priority']==by_id[p['case_id']]['human_priority'] for p in subset)
        languages[language]={'correct':correct,'total':len(subset),'accuracy':correct/len(subset)}
    review=[]
    for p in predicted:
        g=by_id[p['case_id']]
        if p['priority']!=g['human_priority'] or p['possible_urgent']!=g['human_possible_urgent'] or p['evidence_validation_issues']:
            review.append({**g,'predicted_priority':p['priority'],'predicted_possible_urgent':p['possible_urgent'],
                'extraction':p['extraction'],'evidence_validation_issues':p['evidence_validation_issues'],
                'priority_error':p['priority']!=g['human_priority'],
                'escalation_error':p['possible_urgent']!=g['human_possible_urgent']})
    with (ROOT/'error-review-input.jsonl').open('x',encoding='utf-8',newline='\n') as stream:
        for r in review:stream.write(json.dumps(r,ensure_ascii=False)+'\n')
    issue_counts=Counter(issue['issue'] for p in predicted for issue in p['evidence_validation_issues'])
    routes=Counter(g+' -> '+p for g,p in zip(actual,calculated) if g!=p)
    consistency=load(ROOT/'consistency-summary.pre-score.json')
    assert sha(ROOT/'consistency-summary.pre-score.json')==pseal['consistency_summary_sha256']
    write(ROOT/'metrics.json',{**result,'possible_urgent':urgent,'per_language':languages,
        'consistency_validation':consistency,
        'grounding_validation_issue_counts':dict(issue_counts),
        'records_with_grounding_issues':sum(bool(p['evidence_validation_issues']) for p in predicted),
        'priority_error_routes':dict(routes),
        'decision':'HYBRID RUBRIC v0.2 CALIBRATION TARGET REACHED' if result['correct']>=81 else 'HYBRID RUBRIC v0.2 CALIBRATION TARGET NOT REACHED',
        'predictions_sha256':pseal['predictions_sha256'],'scored_at_utc':now(),
        'error_analysis_limit':'No human eleven-signal ground truth. Routing/excerpt findings and post-hoc text review do not establish per-signal accuracy.'})
    write(ROOT/'confusion-matrix.json',{'matrix':result['confusion_matrix'],**result['confusion_matrix_axes']})
    print(json.dumps({**result,'possible_urgent':urgent,'per_language':languages,'priority_error_routes':dict(routes),
        'grounding_validation_issue_counts':dict(issue_counts),'consistency_validation':consistency}),flush=True)


if __name__=='__main__':
    command=sys.argv[1:]
    if command==['freeze']:freeze()
    elif command==['predict']:predict()
    elif command==['score']:score()
    else:raise SystemExit('Only freeze, predict, score. No training, tuning or final-test interface.')
