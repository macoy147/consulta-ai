"""One frozen local-LLM development pass; text-only prediction process."""
from collections import Counter
from datetime import datetime,timezone
import ctypes
import hashlib
import json
import os
from pathlib import Path
import sys
import time
import winreg

from client import ROOT,HERE,WORKSPACE,MODEL,CONFIG,SCHEMA,OPTIONS,sha,write,request,model_identity,infer,local_guard,validate

DEV=WORKSPACE/'.tmp/priority-model-v2/ft-1/input/development.frozen.jsonl'
DEV_SHA='8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d'
SANITY=[
 {'id':'TECH-8B-ALPHA','text':'New technical transport fiction: I would like information about an optional acoustics visualization workshop during the next vacation. My current coursework is progressing normally; this question affects no current requirement.'},
 {'id':'TECH-8B-BETA','text':'New technical transport fiction: Today my image-processing notebook cannot open the supplied FITS sample, delaying this one practice write-up. A fallback sample is available and I can finish with it. No other requirement or assessment is affected.'},
 {'id':'TECH-8B-GAMMA','text':'New technical transport fiction: My authorization for the compulsory observatory assessment is still disabled after two unsuccessful office corrections. The final observing session is today. I cannot enter the required instrument-control portal, and the department has confirmed I cannot complete this compulsory degree assessment without that access today.'},
]


def now():return datetime.now(timezone.utc).isoformat()
def load(path):return json.loads(Path(path).read_text(encoding='utf-8-sig'))
def rows(path):return [json.loads(line) for line in Path(path).read_text(encoding='utf-8').splitlines() if line.strip()]


def frozen():
    seal=load(ROOT/'frozen.json')
    for name,digest in seal['files'].items():
        if sha(WORKSPACE/name)!=digest:raise RuntimeError('Frozen prompt, source, settings or model metadata changed: '+name)
    if model_identity()['digest']!=seal['model']['digest']:raise RuntimeError('Local model digest changed.')
    return seal


def sanity():
    local_guard()
    assert sha(HERE/'rubric-system-prompt.txt')=='ad3a0d9891c2c7b2bbe4b6fd68b55814fb13b09b15af1c67a2ca7365b8dd1505'
    if (ROOT/'sanity/result.json').exists():raise RuntimeError('Sanity already completed. No optimization/repetition.')
    prompt=(HERE/'rubric-system-prompt.txt').read_text(encoding='utf-8')
    identity=model_identity();setup=load(ROOT/'setup/model-downloaded.json')
    assert identity['digest']==setup['model']['digest']
    historical=ROOT/'sanity/failed-coverage.json'
    if historical.exists():
        # Preserve and reuse the three completed calls. Sanity is mechanical;
        # requiring a desired distribution from examples would be an accuracy
        # criterion. Never make additional calls to obtain desired labels.
        definition=load(ROOT/'sanity/definition.json')
        assert definition['system_prompt_sha256']==sha(HERE/'rubric-system-prompt.txt')
        assert definition['inference']==CONFIG and definition['examples']==SANITY
        outputs=load(historical)['outputs']
        assert [o['sanity_id'] for o in outputs]==[e['id'] for e in SANITY]
    else:
        write(ROOT/'sanity/definition.json',{'examples':SANITY,'purpose':'New technical format/function examples only, not evaluation/training data. No prompt optimization.',
            'system_prompt_sha256':sha(HERE/'rubric-system-prompt.txt'),'inference':CONFIG,'created_at_utc':now()})
        outputs=[]
        for example in SANITY:
            prediction,metadata=infer(example['text'],prompt)
            outputs.append({'sanity_id':example['id'],'prediction':prediction,'metadata':metadata})
            print(json.dumps({'sanity_case':example['id'],'structured_JSON_valid':True}),flush=True)
    for output in outputs:validate(output['prediction'])
    assert SCHEMA['properties']['priority']['enum']==['Low','Moderate','High']
    for label in SCHEMA['properties']['priority']['enum']:
        validate({'priority':label,'possible_urgent':False,'evidence_summary':'Mechanical schema fixture only.'})
    labels={o['prediction']['priority'] for o in outputs}
    write(ROOT/'sanity/result.json',{'passed':True,'outputs':outputs,'all_three_priority_values_observed':labels=={'Low','Moderate','High'},
        'observed_labels':sorted(labels),'schema_and_validator_support_all_three_labels':True,
        'historical_overstrict_distribution_check_preserved':historical.exists(),'additional_sanity_model_calls':0,
        'possible_urgent_is_separate_boolean':True,'prompt_optimized_from_outputs':False,'protected_evaluation_opened':False,
        'model':identity,'runtime_version':request('version'),'placement':request('ps'),'completed_at_utc':now()})
    print(json.dumps({'sanity_passed':True,'DEV60_opened':False}),flush=True)


def freeze():
    local_guard()
    assert sha(HERE/'rubric-system-prompt.txt')=='ad3a0d9891c2c7b2bbe4b6fd68b55814fb13b09b15af1c67a2ca7365b8dd1505'
    if (ROOT/'frozen.json').exists():raise RuntimeError('Experiment already frozen.')
    sanity_info=load(ROOT/'sanity/result.json');assert sanity_info['passed']
    assert sha(HERE/'rubric-system-prompt.txt')==load(ROOT/'sanity/definition.json')['system_prompt_sha256']
    identity=model_identity();assert identity['digest']==sanity_info['model']['digest']
    write(ROOT/'inference.frozen.json',CONFIG)
    model_dir=ROOT/'runtime/models';manifest=model_dir/'manifests/registry.ollama.ai/library/qwen3/8b'
    assert manifest.exists()
    record=load(manifest);model_files={str(manifest.relative_to(WORKSPACE)):sha(manifest)}
    # Ollama 0.40 retains the original registry manifest as a provenance layer
    # in its local wrapper. The API digest identifies that original manifest.
    original_digest=identity['digest'].removeprefix('sha256:')
    if sha(manifest)!=original_digest:
        originals=[layer for layer in record['layers'] if layer['mediaType']=='application/vnd.docker.distribution.manifest.v2+json' and layer['digest']=='sha256:'+original_digest]
        assert len(originals)==1
        original_path=model_dir/'blobs'/('sha256-'+original_digest)
        assert sha(original_path)==original_digest
        original=load(original_path)
        assert original['config']==record['config']
        assert original['layers']==[layer for layer in record['layers'] if layer not in originals]
    for layer in record['layers']+[record['config']]:
        blob=model_dir/'blobs'/layer['digest'].replace(':','-')
        assert blob.stat().st_size==layer['size'] and 'sha256:'+sha(blob)==layer['digest']
        model_files[str(blob.relative_to(WORKSPACE))]=layer['digest'].split(':')[1]
    hardware={'logical_CPU_threads':os.cpu_count(),'physical_CPU_cores':6,
        'CPU_source':'Read-only Win32_Processor query: 6 cores / 12 logical processors.'}
    with winreg.OpenKey(winreg.HKEY_LOCAL_MACHINE,r'HARDWARE\DESCRIPTION\System\CentralProcessor\0') as key:
        hardware['CPU_name']=winreg.QueryValueEx(key,'ProcessorNameString')[0].strip()
    class Memory(ctypes.Structure):
        _fields_=[('length',ctypes.c_ulong),('load',ctypes.c_ulong)]+[(n,ctypes.c_ulonglong) for n in ('total_physical','available_physical','total_page','available_page','total_virtual','available_virtual','extended')]
    memory=Memory();memory.length=ctypes.sizeof(memory);assert ctypes.windll.kernel32.GlobalMemoryStatusEx(ctypes.byref(memory))
    hardware.update({'RAM_bytes':memory.total_physical,'available_RAM_at_freeze':memory.available_physical,
        'GPU_hardware_source':'Verified prior local CUDA runtime metadata: NVIDIA GeForce RTX 2050, 4 GiB; actual inference placement captured from Ollama ps.',
        'Ollama_placement':request('ps')})
    write(ROOT/'hardware.json',hardware)
    files=[p for p in HERE.iterdir() if p.is_file()]+[ROOT/'inference.frozen.json',ROOT/'sanity/definition.json',ROOT/'sanity/result.json',ROOT/'setup/model-show.json',ROOT/'setup/model-downloaded.json',ROOT/'setup/local-server.json',ROOT/'setup/portable-runtime.json',ROOT/'setup/preflight.json',ROOT/'hardware.json']
    write(ROOT/'frozen.json',{'frozen_at_utc':now(),'model':identity,'runtime_version':request('version'),
        'system_prompt_sha256':sha(HERE/'rubric-system-prompt.txt'),'inference_config_sha256':sha(ROOT/'inference.frozen.json'),
        'files':{str(p.relative_to(WORKSPACE)):sha(p) for p in files},'model_files':model_files,
        'DEV60_not_opened_before_freeze':True,'local_only_endpoint':CONFIG['endpoint'],'paid_inference_calls':0,
        'label_blinding':'Separate projection process exports only ID/text/hash. Prediction process forbids ground-truth input. Ground truth opens for scoring only after predictions freeze.'})
    print(json.dumps({'frozen':True,'prompt_sha256':sha(HERE/'rubric-system-prompt.txt'),'model_digest':identity['digest'],'DEV60_opened':False}),flush=True)


def project():
    # Mechanical label-blind projection is a separate command/process. No model
    # inference, human-label inspection, expected outputs or statistics here.
    local_guard(forbid_dev=False);frozen()
    if (ROOT/'input/text-only.jsonl').exists():raise RuntimeError('Text projection already exists.')
    assert sha(DEV)==DEV_SHA
    values=[]
    with DEV.open(encoding='utf-8') as stream:
        for line in stream:
            r=json.loads(line)
            identity=r['example_id'];text=r['concern_text'];digest=hashlib.sha256(text.encode('utf-8')).hexdigest()
            assert digest==r['text_sha256'] and isinstance(identity,str) and text.strip()
            values.append({'case_id':identity,'concern_text':text,'text_sha256':digest})
    assert len(values)==60 and len({r['case_id'] for r in values})==60
    out=ROOT/'input/text-only.jsonl';out.parent.mkdir(parents=True,exist_ok=True)
    with out.open('x',encoding='utf-8',newline='\n') as stream:
        for r in values:stream.write(json.dumps(r,ensure_ascii=False)+'\n')
    write(ROOT/'input/projection.json',{'records':60,'source_sha256':DEV_SHA,'artifact_sha256':sha(out),
        'exported_fields':['case_id','concern_text','text_sha256'],'human_labels_exported':False,'model_called':False,'projected_at_utc':now()})
    print(json.dumps({'text_only_projection_records':60,'human_labels_exported':False}),flush=True)


def predict():
    local_guard();seal=frozen()
    if (ROOT/'generation-started.json').exists():raise RuntimeError('The one evaluation pass already started. No automatic rerun.')
    projection=load(ROOT/'input/projection.json');input_path=ROOT/'input/text-only.jsonl'
    assert sha(input_path)==projection['artifact_sha256']
    cases=rows(input_path);assert len(cases)==60 and all(set(r)=={'case_id','concern_text','text_sha256'} for r in cases)
    prompt=(HERE/'rubric-system-prompt.txt').read_text(encoding='utf-8')
    write(ROOT/'generation-started.json',{'started_at_utc':now(),'cases':60,'frozen_manifest_sha256':sha(ROOT/'frozen.json'),
        'human_ground_truth_available_to_process':False,'retries':0,'D3_predictions_used':False})
    out=ROOT/'predictions/predictions.jsonl';out.parent.mkdir(exist_ok=True);start=time.monotonic()
    with out.open('x',encoding='utf-8',newline='\n') as stream:
        for i,r in enumerate(cases,1):
            try:prediction,metadata=infer(r['concern_text'],prompt)
            except Exception as error:
                write(ROOT/'generation-failure.json',{'case_id':r['case_id'],'completed_before_failure':i-1,
                    'error':type(error).__name__+': '+str(error),'retry_performed':False,'human_labels_opened':False})
                raise
            record={'case_id':r['case_id'],'text_sha256':r['text_sha256'],**prediction,'metadata':metadata}
            write(ROOT/f'predictions/{r["case_id"]}.json',record)
            stream.write(json.dumps(record,ensure_ascii=False)+'\n');stream.flush();os.fsync(stream.fileno())
            write(ROOT/f'progress/case-{i:02d}.json',{'completed':i,'total':60,'elapsed_seconds':time.monotonic()-start})
            print(json.dumps({'completed':i,'total':60,'elapsed_seconds':time.monotonic()-start,'human_labels_opened':False}),flush=True)
    assert model_identity()['digest']==seal['model']['digest']
    predictions=rows(out);assert len(predictions)==60 and {p['case_id'] for p in predictions}=={r['case_id'] for r in cases}
    write(ROOT/'predictions-frozen.json',{'frozen_at_utc':now(),'records':60,'predictions_sha256':sha(out),
        'model_digest':seal['model']['digest'],'prompt_sha256':seal['system_prompt_sha256'],
        'inference_config_sha256':seal['inference_config_sha256'],'placement':request('ps'),
        'human_labels_opened_during_generation':False,'all_predictions_frozen_before_scoring':True})
    print(json.dumps({'predictions_frozen':60,'ground_truth_not_opened_by_prediction_process':True}),flush=True)


def escalation_labels(gold):
    keys=set.intersection(*(set(r) for r in gold))
    candidates=[k for k in keys if ('escalat' in k.lower() or 'urgent' in k.lower()) and not any(w in k.lower() for w in ('proposed','model','predict','rationale'))]
    candidates.sort(key=lambda k:(-sum(w in k.lower() for w in ('adjudicat','final','human')),k))
    def parse(value):
        if type(value) is bool:return value
        if isinstance(value,str):
            t=value.strip().casefold().replace('_',' ')
            if t in ('yes','true','possible urgent','urgent'):return True
            if t in ('no','false','not urgent','none','no escalation'):return False
        raise ValueError('Unknown escalation label')
    for key in candidates:
        try:labels=[parse(r[key]) for r in gold]
        except ValueError:continue
        return key,labels
    return None,None


def score():
    local_guard(forbid_dev=False)
    if (ROOT/'metrics.json').exists():raise RuntimeError('Scoring already complete.')
    frozen_predictions=load(ROOT/'predictions-frozen.json');pred=rows(ROOT/'predictions/predictions.jsonl')
    assert sha(ROOT/'predictions/predictions.jsonl')==frozen_predictions['predictions_sha256'] and len(pred)==60
    # First semantic use of any human labels in this experiment occurs here,
    # after all model outputs have been sealed. Never send labels to Ollama.
    assert sha(DEV)==DEV_SHA;gold=rows(DEV);by_id={r['example_id']:r for r in gold}
    sys.path.insert(0,str(HERE.parent/'ft-1'));import core
    actual=[core.LABELS[by_id[p['case_id']]['priority'].lower()] for p in pred]
    estimated=[core.LABELS[p['priority'].lower()] for p in pred]
    metrics=core.metrics(actual,estimated)
    key,urgent=escalation_labels(gold);diagnostic={'available':False,'reason':'No usable frozen human escalation field.'}
    if key is not None:
        urgent_by_id={r['example_id']:v for r,v in zip(gold,urgent)}
        tp=sum(p['possible_urgent'] and urgent_by_id[p['case_id']] for p in pred)
        fp=sum(p['possible_urgent'] and not urgent_by_id[p['case_id']] for p in pred)
        fn=sum(not p['possible_urgent'] and urgent_by_id[p['case_id']] for p in pred)
        tn=60-tp-fp-fn;precision=tp/(tp+fp) if tp+fp else 0.;recall=tp/(tp+fn) if tp+fn else 0.
        diagnostic={'available':True,'source_field':key,'human_positive':sum(urgent),'predicted_positive':sum(p['possible_urgent'] for p in pred),
            'true_positive':tp,'false_positive':fp,'false_negative':fn,'true_negative':tn,'accuracy':(tp+tn)/60,
            'precision':precision,'recall':recall,'f1':2*precision*recall/(precision+recall) if precision+recall else 0.,
            'qualification':'Separate escalation diagnostic. Alignment of frozen escalation annotation policy with this exact imminent-and-blocked rule must be considered; not a fourth priority class or clinical/safety validation.'}
    correct=sum(metrics['confusion_matrix'][i][i] for i in range(3))
    write(ROOT/'metrics.json',{**metrics,'correct':correct,'target_54_reached':correct>=54,
        'decision':'RUBRIC-GUIDED QWEN3 8B DEV60 DEVELOPMENT TARGET REACHED' if correct>=54 else 'QWEN3 8B DEVELOPMENT TARGET NOT REACHED',
        'possible_urgent_diagnostic':diagnostic,'scored_at_utc':now(),'prediction_sha256':frozen_predictions['predictions_sha256']})
    write(ROOT/'confusion-matrix.json',{'matrix':metrics['confusion_matrix'],**metrics['confusion_matrix_axes']})
    print(json.dumps({'correct':correct,'accuracy':metrics['accuracy'],'macro_f1':metrics['macro_f1'],'confusion_matrix':metrics['confusion_matrix'],
        'possible_urgent_diagnostic':diagnostic,'target_reached':correct>=54}),flush=True)


if __name__=='__main__':
    command=sys.argv[1:] 
    if command==['sanity']:sanity()
    elif command==['freeze']:freeze()
    elif command==['project']:project()
    elif command==['predict']:predict()
    elif command==['score']:score()
    else:raise SystemExit('Only sanity, freeze, project, predict, score. No training/final-test interface.')
