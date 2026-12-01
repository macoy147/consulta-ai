"""One fixed E50 raw-logit ensemble, offline and development-only. No training."""
import gc
import importlib.util
import json
import math
import os
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-4e'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import train as ft1

MODELS={
    'D3':{'checkpoint':'.tmp/priority-model-v2/ft-2/runs/D/epoch-3',
          'adapter_sha256':'f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8'},
    'H3':{'checkpoint':'.tmp/priority-model-v2/ft-3/runs/H/epoch-3',
          'adapter_sha256':'09af0d7b974fee4eaa16bf0274ed9f5b829b6ac2097507d706520184df24cf13'}}
DEV=WORKSPACE/'.tmp/priority-model-v2/ft-1/input/development.frozen.jsonl'
DEV_SHA='8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d'
SENTINELS=[
    'FICTIONAL_SENTINEL_ALPHA: course portal test message 123.',
    'FICTIONAL_SENTINEL_BETA: Maayong adlaw, test message lamang 456.',
    'FICTIONAL_SENTINEL_GAMMA: Kumusta, halimbawa lang ito 789.']
SELECTION=['macro_f1','High_recall','Moderate_recall','balanced_accuracy','simpler_single_checkpoint']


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
            raise RuntimeError('FT-4E write outside isolated output prohibited.')
    def audit(event,args):
        if event in ('socket.connect','sqlite3.connect'):
            raise RuntimeError('FT-4E prohibits network/database connections.')
        if event=='open' and isinstance(args[0],(str,bytes,os.PathLike)):
            path=Path(os.fsdecode(args[0])).resolve()
            if path.name.startswith('.env') or any(path.is_relative_to(p) for p in protected):
                raise RuntimeError('Application/private inputs prohibited.')
            mode,flags=args[1:3]
            if (isinstance(mode,str) and any(c in mode for c in 'wax+')) or flags & (
                os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND):writing(path)
        if event in ('os.remove','os.rmdir','os.mkdir','os.chmod'):writing(args[0])
        if event in ('os.rename','os.replace'):writing(args[0]);writing(args[1])
    sys.addaudithook(audit)


def loader():
    spec=importlib.util.spec_from_file_location('ft2_frozen_loader',HERE.parent/'ft-2/experiment.py')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    return module


def model_texts(rows):
    texts=[r['concern_text'] for r in rows]
    if any(not isinstance(s,str) or not s.strip() for s in texts):
        raise ValueError('Nonblank concern_text is the only authorized text input.')
    return texts


def average_logits(d3,h3):
    if len(d3)!=len(h3) or not d3:raise ValueError('Matching nonempty logit rows required.')
    output=[]
    for a,b in zip(d3,h3):
        if len(a)!=3 or len(b)!=3 or not all(math.isfinite(v) for v in a+b):
            raise ValueError('Finite Low/Moderate/High raw logits required.')
        output.append([0.50*x+0.50*y for x,y in zip(a,b)])
    return output


def decisions(logits):
    return [max(range(3),key=lambda i:r[i]) for r in logits]


def selection_key(name,metrics):
    return (metrics['macro_f1'],metrics['per_class']['High']['recall'],
        metrics['per_class']['Moderate']['recall'],metrics['balanced_accuracy'],name!='E50')


def predict(model,texts,tok,torch,device):
    """Returns raw model outputs before softmax. Text list contains no metadata."""
    result=[];model.eval()
    encoded=tok(texts,max_length=256,truncation=True,padding=False)
    with torch.inference_mode():
        for start in range(0,len(texts),8):
            values=[{k:v[i] for k,v in encoded.items()} for i in range(start,min(start+8,len(texts)))]
            batch=tok.pad(values,padding=True,pad_to_multiple_of=8,return_tensors='pt')
            with ft1.cast(torch,device):
                logits=model(**{k:v.to(device) for k,v in batch.items()}).logits
            if logits.ndim!=2 or logits.shape[1]!=3 or not torch.isfinite(logits).all():
                raise RuntimeError('Invalid raw-logit column schema.')
            result.extend(logits.float().cpu().tolist())
    return result


def load_frozen(name,torch,device):
    info=MODELS[name];path=WORKSPACE/info['checkpoint']
    if core.sha_file(path/'adapter_model.safetensors')!=info['adapter_sha256']:
        raise RuntimeError('Frozen constituent hash differs.')
    model=loader().load_model(path,torch,device,training=False)
    assert model.config.num_labels==3
    assert model.config.id2label==dict(enumerate(core.NAMES))
    assert model.config.label2id=={n:i for i,n in enumerate(core.NAMES)}
    # All parameters are frozen for inference; no optimizer is constructed.
    model.requires_grad_(False);model.eval()
    assert not model.training and not any(p.requires_grad for p in model.parameters())
    return model


def prepare():
    if (ROOT/'prepare-started.json').exists() or (ROOT/'freeze-seal.json').exists():
        raise RuntimeError('E50 preparation already started; preserve evidence.')
    core.write_json(ROOT/'prepare-started.json',{'created_at_utc':core.now(),'candidate':'E50'},exclusive=True)
    reference=core.verify_reference();core.validate_runtime(reference)
    before={str(core.REFERENCE.relative_to(WORKSPACE)):core.sha_file(core.REFERENCE)}
    for item in reference['files']:before[item['path']]=item['sha256']
    forensic=WORKSPACE/'.tmp/priority-model-v2/forensic-d3-h3/analysis-manifest.json'
    previous=core.json_read(forensic)
    before.update(previous['input_hashes']);before.update(previous['output_hashes'])
    before[str(forensic.relative_to(WORKSPACE))]=core.sha_file(forensic)
    for path,digest in before.items():
        if core.sha_file(WORKSPACE/path)!=digest:raise RuntimeError('Historical evidence changed: '+path)
    assert core.sha_file(DEV)==DEV_SHA
    checkpoints={};tokenizer_hashes={};protocols={}
    for name,info in MODELS.items():
        path=WORKSPACE/info['checkpoint'];checkpoints[name]=ft1.checkpoint_hashes(path)
        assert checkpoints[name]==core.json_read(path/'hashes.json')
        assert checkpoints[name]['adapter_model.safetensors']==info['adapter_sha256']
        tokenizer_hashes[name]={n:checkpoints[name][n] for n in
            ('sentencepiece.bpe.model','tokenizer.json','tokenizer_config.json','special_tokens_map.json')}
        source=WORKSPACE/('.tmp/priority-model-v2/ft-2/protocol.frozen.json' if name=='D3'
                          else '.tmp/priority-model-v2/ft-3/frozen-protocol.json')
        p=core.json_read(source);protocols[name]=p
        assert (p['pretrained_model_id'],p['pretrained_revision'])==(core.MODEL_ID,core.REVISION)
        assert p['label_mapping']==core.LABELS and p['max_length']==256
    assert tokenizer_hashes['D3']==tokenizer_hashes['H3']
    torch,device=loader().runtime({'seed':20261111})
    from transformers import AutoTokenizer
    tokenizers={name:AutoTokenizer.from_pretrained(str(WORKSPACE/info['checkpoint']),
        local_files_only=True,token=False,use_fast=True) for name,info in MODELS.items()}
    tok=tokenizers['D3'];historical=ft1.tokenizer()
    for other in (tokenizers['H3'],historical):
        assert tok.get_vocab()==other.get_vocab()
        assert tok.all_special_ids==other.all_special_ids
        assert (tok.padding_side,tok.truncation_side)==(other.padding_side,other.truncation_side)
        assert tok(SENTINELS)==other(SENTINELS)
        a=json.loads(tok.backend_tokenizer.to_str());b=json.loads(other.backend_tokenizer.to_str())
        for key in ('normalizer','pre_tokenizer','post_processor','decoder'):
            assert a[key]==b[key],key
    rows=[{'concern_text':s,'human_priority':'DO_NOT_USE','notes':'DO_NOT_USE'} for s in SENTINELS]
    assert model_texts(rows)==SENTINELS
    changed=[dict(r,human_priority='CHANGED',notes='CHANGED',escalation_flag='Possible Urgent') for r in rows]
    assert model_texts(changed)==model_texts(rows)
    raw={};sentinel={}
    for name in MODELS:
        model=load_frozen(name,torch,device)
        a=predict(model,model_texts(rows),tok,torch,device)
        b=predict(model,model_texts(changed),tok,torch,device)
        assert a==b,'Sentinel repeated logits differ; stop before DEV60.'
        raw[name]=a
        sentinel[name]={'all_52_adapter_head_tensors_loaded_exactly':True,
            'label_mapping_verified':dict(enumerate(core.NAMES)),
            'raw_logit_shape':[len(a),3],'repeated_logits_exact':True,
            'metadata_change_cannot_change_model_text':True,'raw_logits':a}
        del model;gc.collect()
        if device.type=='cuda':torch.cuda.empty_cache()
    mixed=average_logits(raw['D3'],raw['H3'])
    assert mixed==average_logits(raw['D3'],raw['H3'])
    core.write_json(ROOT/'sentinel-evidence.json',{'sentinels':SENTINELS,'model_checks':sentinel,
        'identical_checkpoint_tokenizer_files':tokenizer_hashes,
        'common_tokenizer_matches_historical_vocab_special_ids_processing_and_sentinels':True,
        'ensemble_raw_logits':mixed,'ensemble_decisions':decisions(mixed),
        'environment':ft1.environment(torch,device),'evaluation_data_read_as_records':False,
        'sentinels_are_non_evaluation_and_unlabeled':True},exclusive=True)
    core.write_json(ROOT/'preservation-before.json',before,exclusive=True)
    config={'experiment':'FT-4E','candidate':'E50','models':MODELS,'checkpoint_hashes':checkpoints,
        'base_model':core.MODEL_ID,'base_revision':core.REVISION,'label_order':list(core.NAMES),
        'weights':{'D3':0.50,'H3':0.50},'operation':'argmax(0.50*D3_raw_logits + 0.50*H3_raw_logits)',
        'softmax_before_averaging':False,'hard_label_voting':False,'class_specific_rules':False,
        'calibration':False,'thresholds':None,'training':False,'alternate_candidates':False,
        'input_field':'concern_text','max_length':256,'batch_size':8,'pad_to_multiple_of':8,
        'seed':20261111,'precision':'Historical CUDA fp16 autocast; raw outputs cast float32; Python-number column average.',
        'tokenizer_source':MODELS['D3']['checkpoint'],'argmax_tie_rule':'First column Low/Moderate/High',
        'DEV60_path':str(DEV.relative_to(WORKSPACE)),'DEV60_sha256':DEV_SHA,
        'DEV60_scoring_runs':1,'selection_order':SELECTION,'incumbent':'D3',
        'incumbent_retained_on_exact_tie':True,'sentinel_evidence_sha256':core.sha_file(ROOT/'sentinel-evidence.json'),
        'preservation_snapshot_sha256':core.sha_file(ROOT/'preservation-before.json'),
        'environment':ft1.environment(torch,device),'Stanford_test':False,'UPenn':False,
        'future_final_test':False,'application_integration':False}
    core.write_json(ROOT/'config.frozen.json',config,exclusive=True)
    files=[HERE/'experiment.py',HERE/'test_contracts.py',HERE/'FROZEN_PROTOCOL.md',
        HERE.parent/'ft-2/experiment.py',core.HERE/'core.py',core.HERE/'train.py',
        ROOT/'config.frozen.json',ROOT/'sentinel-evidence.json',ROOT/'preservation-before.json']
    seal={'created_at_utc':core.now(),'frozen_before_DEV60_inference':True,
          'files':{str(p.relative_to(WORKSPACE)):core.sha_file(p) for p in files}}
    core.write_json(ROOT/'freeze-seal.json',seal,exclusive=True)
    print(json.dumps({'candidate':'E50','sentinels_passed':True,'DEV60_inference':False,
        'config_sha256':core.sha_file(ROOT/'config.frozen.json'),
        'implementation_sha256':core.sha_file(HERE/'experiment.py'),
        'protocol_sha256':core.sha_file(HERE/'FROZEN_PROTOCOL.md'),
        'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json'),
        'preserved_inputs':len(before)},indent=2))


def verify_freeze():
    seal=core.json_read(ROOT/'freeze-seal.json')
    for name,digest in seal['files'].items():
        assert core.sha_file(WORKSPACE/name)==digest,name
    for name,digest in core.json_read(ROOT/'preservation-before.json').items():
        assert core.sha_file(WORKSPACE/name)==digest,name
    config=core.json_read(ROOT/'config.frozen.json')
    for name,info in MODELS.items():
        assert ft1.checkpoint_hashes(WORKSPACE/info['checkpoint'])==config['checkpoint_hashes'][name]
    core.verify_reference()
    assert core.sha_file(DEV)==DEV_SHA
    return config


def score():
    config=verify_freeze()
    if (ROOT/'DEV60-scoring-started.json').exists():
        raise RuntimeError('E50 one-shot scoring already started; no rerun.')
    core.write_json(ROOT/'DEV60-scoring-started.json',{'created_at_utc':core.now(),'candidate':'E50',
        'DEV60_sha256':DEV_SHA,'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json')},exclusive=True)
    # First evaluation-record parsing happens only after the immutable freeze.
    rows=core.read_records(DEV)
    assert len(rows)==60 and core.distribution(rows)=={'low':18,'moderate':15,'high':27}
    texts=model_texts(rows)
    torch,device=loader().runtime({'seed':config['seed']})
    from transformers import AutoTokenizer
    tok=AutoTokenizer.from_pretrained(str(WORKSPACE/config['tokenizer_source']),local_files_only=True,token=False,use_fast=True)
    lengths=[len(ids) for ids in tok(texts,truncation=False,verbose=False)['input_ids']]
    raw={}
    for name in MODELS:
        model=load_frozen(name,torch,device)
        raw[name]=predict(model,texts,tok,torch,device)
        core.write_json(ROOT/f'{name}.DEV60.raw-logits.json',{'label_order':list(core.NAMES),
            'rows':[{'example_id':r['example_id'],'text_sha256':r['text_sha256'],'raw_logits':scores}
                    for r,scores in zip(rows,raw[name])]},exclusive=True)
        del model;gc.collect()
        if device.type=='cuda':torch.cuda.empty_cache()
    mixed=average_logits(raw['D3'],raw['H3']);choices=decisions(mixed)
    truth=[core.LABELS[r['priority']] for r in rows]
    metrics=core.metrics(truth,choices);metrics['truncated_records']=sum(n>256 for n in lengths)
    predictions=[]
    for i,(r,scores,choice) in enumerate(zip(rows,mixed,choices)):
        exps=[math.exp(v-max(scores)) for v in scores];z=sum(exps)
        predictions.append({'example_id':r['example_id'],'text_sha256':r['text_sha256'],
            'true_label':r['priority'],'predicted_label':core.NAMES[choice],
            'D3_raw_logits':raw['D3'][i],'H3_raw_logits':raw['H3'][i],'ensemble_raw_logits':scores,
            'ensemble_softmax_scores':dict(zip(core.NAMES,[v/z for v in exps])),
            'token_count':lengths[i],'truncated':lengths[i]>256})
    core.write_jsonl(ROOT/'E50.DEV60.predictions.jsonl',predictions)
    core.write_json(ROOT/'E50.DEV60.metrics.json',metrics,exclusive=True)
    core.write_json(ROOT/'E50.DEV60.confusion-matrix.json',{'matrix':metrics['confusion_matrix'],
        **metrics['confusion_matrix_axes']},exclusive=True)
    references={name:core.json_read((WORKSPACE/info['checkpoint']).parent/'DEV60-final.metrics.json')
                for name,info in MODELS.items()}
    for name in MODELS:
        observed=core.metrics(truth,decisions(raw[name]));observed['truncated_records']=sum(n>256 for n in lengths)
        if observed!=references[name]:
            core.write_json(ROOT/'constituent-drift.json',{'model':name,'observed':observed,'historical':references[name]},exclusive=True)
            raise RuntimeError('Constituent metrics drift; stop without retry or tuning.')
    all_metrics={**references,'E50':metrics}
    champion='E50' if selection_key('E50',metrics)>selection_key('D3',references['D3']) else 'D3'
    assert selection_key('D3',references['D3'])>selection_key('H3',references['H3'])
    comparison={'candidate':'E50','metrics':all_metrics,'selection_order':SELECTION,
        'selection_keys':{n:selection_key(n,m) for n,m in all_metrics.items()},
        'incumbent_before':'D3','development_champion':champion,'E50_beats_D3':champion=='E50',
        'constituent_aggregate_predictions_match_historical':True,
        'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json'),
        'development_only':True,'final_test_evaluated':False,'application_integrated':False}
    core.write_json(ROOT/'comparison.json',comparison,exclusive=True)
    verify_freeze()
    core.write_json(ROOT/'DEV60-scoring-complete.json',{'created_at_utc':core.now(),'candidate':'E50',
        'scoring_runs':1,'development_champion':champion,'preservation_verified':True,
        'training':False,'other_ensemble_weights':False,'final_test_evaluated':False},exclusive=True)
    print(json.dumps(comparison,indent=2))


if __name__=='__main__':
    guard()
    if sys.argv[1:]==['prepare']:prepare()
    elif sys.argv[1:]==['score']:score()
    else:raise SystemExit('Use prepare or score. No training/test/UPenn command.')
