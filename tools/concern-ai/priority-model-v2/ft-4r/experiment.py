"""Single frozen R1 development evaluation. No training or final-test interface."""
from collections import Counter
import gc
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-4r'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import train as ft1
import overlay

D3=WORKSPACE/'.tmp/priority-model-v2/ft-2/runs/D/epoch-3'
D3_SHA='f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8'
DEV=core.ROOT/'input/development.frozen.jsonl'
DEV_SHA='8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d'
DIRECTIONS=[a+'->'+b for a,b in [('Low','Moderate'),('Low','High'),('Moderate','Low'),
    ('Moderate','High'),('High','Low'),('High','Moderate')]]
SELECTION=['macro_f1','High_recall','Moderate_recall','balanced_accuracy','simpler_system']


def guard():
    ROOT.mkdir(parents=True,exist_ok=True)
    temp=ROOT/'runtime-temp';temp.mkdir(exist_ok=True)
    os.environ.update(HF_HUB_OFFLINE='1',TRANSFORMERS_OFFLINE='1',HF_HUB_DISABLE_IMPLICIT_TOKEN='1',
        HF_HUB_DISABLE_TELEMETRY='1',DO_NOT_TRACK='1',TOKENIZERS_PARALLELISM='false',
        PYTHONDONTWRITEBYTECODE='1',HF_HOME=str(ROOT/'cache/huggingface'),TORCH_HOME=str(ROOT/'cache/torch'),
        CUBLAS_WORKSPACE_CONFIG=':4096:8',TMP=str(temp),TEMP=str(temp),TMPDIR=str(temp))
    protected=tuple((WORKSPACE/n).resolve() for n in ('app','bootstrap','config','database','resources','routes','storage'))
    def writing(value):
        if not isinstance(value,(str,bytes,os.PathLike)):return
        path=Path(os.fsdecode(value)).resolve()
        if path.is_relative_to(WORKSPACE) and not path.is_relative_to(ROOT):
            raise RuntimeError('FT-4R writes must stay in isolated output.')
    def audit(event,args):
        if event in ('socket.connect','sqlite3.connect'):raise RuntimeError('No network/database access in R1.')
        if event=='open' and isinstance(args[0],(str,bytes,os.PathLike)):
            p=Path(os.fsdecode(args[0])).resolve()
            if p.name.startswith('.env') or any(p.is_relative_to(q) for q in protected):
                raise RuntimeError('Application/private input prohibited.')
            mode,flags=args[1:3]
            if (isinstance(mode,str) and any(c in mode for c in 'wax+')) or flags & (
                os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND):writing(p)
        if event in ('os.remove','os.rmdir','os.mkdir','os.chmod'):writing(args[0])
        if event in ('os.rename','os.replace'):writing(args[0]);writing(args[1])
    sys.addaudithook(audit)


def loader():
    spec=importlib.util.spec_from_file_location('ft2_frozen_loader',HERE.parent/'ft-2/experiment.py')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    return module


def predict(texts,tok,torch,device):
    model=loader().load_model(D3,torch,device,training=False)
    model.requires_grad_(False);model.eval()
    assert model.config.id2label==dict(enumerate(core.NAMES)) and model.config.num_labels==3
    assert not any(v.requires_grad for v in model.parameters())
    encoded=tok(texts,max_length=256,truncation=True,padding=False)
    output=[]
    with torch.inference_mode():
        for start in range(0,len(texts),8):
            values=[{k:v[i] for k,v in encoded.items()} for i in range(start,min(start+8,len(texts)))]
            inputs=tok.pad(values,padding=True,pad_to_multiple_of=8,return_tensors='pt')
            with ft1.cast(torch,device):logits=model(**{k:v.to(device) for k,v in inputs.items()}).logits
            if logits.shape[1]!=3 or not torch.isfinite(logits).all():raise RuntimeError('Invalid D3 raw outputs.')
            output.extend(logits.float().cpu().tolist())
    del model;gc.collect()
    if device.type=='cuda':torch.cuda.empty_cache()
    return output


def key(name,m):
    return (m['macro_f1'],m['per_class']['High']['recall'],m['per_class']['Moderate']['recall'],
            m['balanced_accuracy'],name=='D3')


def digest(value):
    return hashlib.sha256(json.dumps(value,ensure_ascii=False,sort_keys=True,separators=(',',':'),allow_nan=False).encode()).hexdigest()


def prepare():
    if (ROOT/'prepare-started.json').exists():raise RuntimeError('R1 preparation already started.')
    assert core.sha_file(D3/'adapter_model.safetensors')==D3_SHA
    core.write_json(ROOT/'prepare-started.json',{'created_at_utc':core.now(),'candidate':'R1'},exclusive=True)
    reference=core.verify_reference();core.validate_runtime(reference)
    e50=WORKSPACE/'.tmp/priority-model-v2/ft-4e'
    seal=core.json_read(e50/'config.frozen.json')
    assert seal['checkpoint_hashes']['D3']==ft1.checkpoint_hashes(D3)
    before=core.json_read(e50/'preservation-before.json')
    for manifest in ('completion-manifest.json',):
        p=e50/manifest;m=core.json_read(p)
        before[str(p.relative_to(WORKSPACE))]=core.sha_file(p)
        for name,sha in m['files'].items():before[str((e50/name).relative_to(WORKSPACE))]=sha
        for name,sha in m['source_hashes'].items():
            before[str((HERE.parent/'ft-4e'/name).relative_to(WORKSPACE))]=sha
    for name,sha in before.items():assert core.sha_file(WORKSPACE/name)==sha,name
    assert core.sha_file(DEV)==DEV_SHA
    import test_sentinels
    sentinels=test_sentinels.run()
    torch,device=loader().runtime({'seed':20261111});tok=ft1.tokenizer()
    # Non-evaluation model plumbing only; rule expectations use explicit D3
    # stubs in the independent mechanics tests, not fabricated model accuracy.
    fictional=[case[2] for case in test_sentinels.CASES[:3]]
    raw=predict(fictional,tok,torch,device)
    sentinels.update(D3_all_52_tensors_loaded_exactly=True,D3_runtime_class_order=list(core.NAMES),
        D3_non_evaluation_logits=raw,environment=ft1.environment(torch,device),
        evaluation_records_parsed=False,author_prior_project_context_disclosed=True)
    core.write_json(ROOT/'sentinel-evidence.json',sentinels,exclusive=True)
    core.write_json(ROOT/'preservation-before.json',before,exclusive=True)
    config={'experiment':'FT-4R','candidate':'R1','model_id':core.MODEL_ID,'revision':core.REVISION,
        'D3_checkpoint':str(D3.relative_to(WORKSPACE)),'D3_adapter_sha256':D3_SHA,
        'D3_checkpoint_hashes':ft1.checkpoint_hashes(D3),'class_mapping':dict(enumerate(core.NAMES)),
        'input_field':'concern_text','model_max_length':256,
        'overlay_input':'complete original concern_text; no model-token truncation applied to rules',
        'batch_size':8,'padding_multiple':8,'seed':20261111,'precision':'Historical CUDA fp16 autocast',
        'rule_precedence':overlay.RULES['precedence'],'normalization':overlay.RULES['normalization'],
        'evidence_flag_definitions':overlay.RULES['definitions'],
        'complete_dictionary_sha256':core.sha_file(HERE/'RULES.json'),
        'possible_urgent':'Only rule1, G and H; separate boolean metadata, never fourth class or selection metric.',
        'no_thresholds':True,'no_training':True,'no_alternative_rules':True,
        'DEV60_sha256':DEV_SHA,'scoring_runs':1,'selection_order':SELECTION,'incumbent':'D3',
        'source_restriction':'Supplied frozen Rubric v2.1 concepts only; no DEV60/category/error phrases used as rule templates.',
        'sentinel_sha256':core.sha_file(ROOT/'sentinel-evidence.json'),
        'preservation_sha256':core.sha_file(ROOT/'preservation-before.json'),
        'aggregate_only_outputs':True,'case_text_or_IDs_exported':False,
        'Stanford_test':False,'UPenn':False,'future_final_test':False,'integration':False}
    core.write_json(ROOT/'config.frozen.json',config,exclusive=True)
    files=[HERE/name for name in ('FROZEN_PROTOCOL.md','RULES.json','overlay.py','author_rules.py',
        'test_sentinels.py','experiment.py')]+[core.HERE/'core.py',core.HERE/'train.py',
        HERE.parent/'ft-2/experiment.py',ROOT/'config.frozen.json',ROOT/'sentinel-evidence.json',ROOT/'preservation-before.json']
    freeze={'created_at_utc':core.now(),'before_DEV60_record_parsing':True,
        'files':{str(p.relative_to(WORKSPACE)):core.sha_file(p) for p in files}}
    core.write_json(ROOT/'freeze-seal.json',freeze,exclusive=True)
    print(json.dumps({'frozen':True,'DEV60_parsed':False,'D3_hash_verified':D3_SHA,
        'hashes':{p.name:core.sha_file(p) for p in (HERE/'FROZEN_PROTOCOL.md',HERE/'RULES.json',
            HERE/'overlay.py',ROOT/'config.frozen.json',ROOT/'freeze-seal.json')},
        'protected_inputs':len(before),'sentinel_tests':sentinels['tests_run'],'fictional_sentinels':24},indent=2))


def verify():
    freeze=core.json_read(ROOT/'freeze-seal.json')
    for name,sha in freeze['files'].items():assert core.sha_file(WORKSPACE/name)==sha,name
    before=core.json_read(ROOT/'preservation-before.json')
    for name,sha in before.items():assert core.sha_file(WORKSPACE/name)==sha,name
    config=core.json_read(ROOT/'config.frozen.json')
    assert ft1.checkpoint_hashes(D3)==config['D3_checkpoint_hashes']
    assert core.sha_file(DEV)==DEV_SHA
    core.verify_reference()
    return config,before


def score():
    config,before=verify()
    if (ROOT/'DEV60-scoring-started.json').exists():raise RuntimeError('R1 one-shot scoring already started.')
    core.write_json(ROOT/'DEV60-scoring-started.json',{'created_at_utc':core.now(),'candidate':'R1',
        'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json'),'DEV60_sha256':DEV_SHA},exclusive=True)
    # No evaluation record parsing occurs in preparation/authoring.
    rows=core.read_records(DEV)
    assert len(rows)==60 and core.distribution(rows)=={'low':18,'moderate':15,'high':27}
    assert all(r['priority']==r['human_priority'] for r in rows)
    texts=[r['concern_text'] for r in rows]
    assert all(core.text_sha(s)==r['text_sha256'] for s,r in zip(texts,rows))
    torch,device=loader().runtime({'seed':config['seed']});tok=ft1.tokenizer()
    raw=predict(texts,tok,torch,device)
    base=[max(range(3),key=lambda i:v[i]) for v in raw]
    truth=[core.LABELS[r['priority']] for r in rows]
    baseline=core.metrics(truth,base)
    baseline['truncated_records']=sum(len(v)>256 for v in tok(texts,truncation=False,verbose=False)['input_ids'])
    historical=core.json_read(D3.parent/'DEV60-final.metrics.json')
    if baseline!=historical:
        core.write_json(ROOT/'D3-drift.json',{'observed':baseline,'historical':historical},exclusive=True)
        raise RuntimeError('D3 aggregate drift: stop without retry/rule changes.')
    results=[overlay.apply(text,core.NAMES[b]) for text,b in zip(texts,base)]
    final=[core.LABELS[r['priority'].lower()] for r in results]
    metrics=core.metrics(truth,final)
    directions={d:{'count':0,'correct':0,'incorrect':0} for d in DIRECTIONS}
    changed=[i for i,(b,p) in enumerate(zip(base,final)) if b!=p]
    for i in changed:
        d=core.NAMES[base[i]]+'->'+core.NAMES[final[i]]
        directions[d]['count']+=1;directions[d]['correct' if final[i]==truth[i] else 'incorrect']+=1
    overrides={'total':len(changed),'directions':directions,
        'correct':sum(final[i]==truth[i] for i in changed),
        'incorrect':sum(final[i]!=truth[i] for i in changed),
        'rescued_wrong_to_correct':sum(base[i]!=truth[i] and final[i]==truth[i] for i in changed),
        'harmed_correct_to_wrong':sum(base[i]==truth[i] and final[i]!=truth[i] for i in changed),
        'wrong_to_different_wrong':sum(base[i]!=truth[i] and final[i]!=truth[i] for i in changed)}
    assert sum(d['count'] for d in directions.values())==overrides['total']
    assert overrides['correct']+overrides['incorrect']==overrides['total']
    assert sum(final[i]==truth[i] for i in range(60))-sum(base[i]==truth[i] for i in range(60))==(
        overrides['rescued_wrong_to_correct']-overrides['harmed_correct_to_wrong'])
    urgent_truth=[r['escalation_flag']=='Possible Urgent' for r in rows]
    assert sum(urgent_truth)==9
    tp=sum(y and r['possible_urgent'] for y,r in zip(urgent_truth,results))
    fp=sum(not y and r['possible_urgent'] for y,r in zip(urgent_truth,results))
    fn=sum(y and not r['possible_urgent'] for y,r in zip(urgent_truth,results))
    tn=60-tp-fp-fn;p=tp/(tp+fp) if tp+fp else 0.;r=tp/(tp+fn) if tp+fn else 0.
    urgent={'TP':tp,'FP':fp,'FN':fn,'TN':tn,'precision':p,'recall':r,
        'f1':2*p*r/(p+r) if p+r else 0.,'human_positive_support':9,
        'predicted_positive':tp+fp,'diagnostic_only':True,'used_for_selection':False}
    champion='R1' if key('R1',metrics)>key('D3',historical) else 'D3'
    report={'candidate':'R1','metrics':metrics,'D3_reference':historical,'overrides':overrides,
        'possible_urgent_diagnostic':urgent,'rules_triggered':dict(Counter(r['rule'] for r in results)),
        'evidence_flag_counts':{f:sum(r['flags'][f] for r in results) for f in overlay.FLAGS},
        'development_champion':champion,'R1_beats_D3':champion=='R1','selection_order':SELECTION,
        'selection_keys':{'D3':key('D3',historical),'R1':key('R1',metrics)},
        'D3_aggregate_matches_historical':True,'DEV60_sha256':DEV_SHA,
        'canonical_source_order_digest':digest([{'id':r['example_id'],'text_sha256':r['text_sha256']} for r in rows]),
        'canonical_D3_logits_digest':digest(raw),
        'canonical_decision_trace_digest':digest([{'id':r['example_id'],**d} for r,d in zip(rows,results)]),
        'raw_text_IDs_or_per_case_predictions_exported':False,
        'aggregate_only':True,'training':False,'final_test_evaluated':False,'application_integrated':False}
    core.write_json(ROOT/'results.aggregate.json',report,exclusive=True)
    core.write_json(ROOT/'R1.confusion-matrix.json',{'matrix':metrics['confusion_matrix'],**metrics['confusion_matrix_axes']},exclusive=True)
    verify()
    core.write_json(ROOT/'DEV60-scoring-complete.json',{'created_at_utc':core.now(),'scoring_runs':1,
        'development_champion':champion,'rules_unchanged_after_DEV60':True,'protected_hashes_unchanged':len(before),
        'aggregate_only':True,'training':False,'final_test_evaluated':False},exclusive=True)
    print(json.dumps(report,indent=2))


if __name__=='__main__':
    guard()
    if sys.argv[1:]==['prepare']:prepare()
    elif sys.argv[1:]==['score']:score()
    else:raise SystemExit('Use prepare or score. No training/test/UPenn command.')
