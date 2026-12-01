"""Frozen FT-2 D/E second-stage training and one-shot development evaluation."""
from collections import Counter,defaultdict
import gc
import json
import math
import os
from pathlib import Path
import random
import sys
import time

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import train as ft1

ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-2'


def guard():
    temp=ROOT/'runtime-temp';temp.mkdir(exist_ok=True)
    os.environ.update(HF_HUB_OFFLINE='1',TRANSFORMERS_OFFLINE='1',HF_HUB_DISABLE_IMPLICIT_TOKEN='1',
        HF_HUB_DISABLE_TELEMETRY='1',DO_NOT_TRACK='1',TOKENIZERS_PARALLELISM='false',
        PYTHONDONTWRITEBYTECODE='1',HF_HOME=str(ROOT/'cache/huggingface'),TORCH_HOME=str(ROOT/'cache/torch'),
        CUBLAS_WORKSPACE_CONFIG=':4096:8',TMP=str(temp),TEMP=str(temp),TMPDIR=str(temp))
    protected=tuple((WORKSPACE/n).resolve() for n in ('app','bootstrap','config','database','resources','routes','storage'))
    def writing(p):
        if not isinstance(p,(str,bytes,os.PathLike)):return
        path=Path(os.fsdecode(p)).resolve()
        if path.is_relative_to(WORKSPACE) and not path.is_relative_to(ROOT):raise RuntimeError('FT-2 write outside isolated output prohibited.')
    def audit(event,args):
        if event in ('socket.connect','sqlite3.connect'):raise RuntimeError('No network/database connections in FT-2.')
        if event=='open' and isinstance(args[0],(str,bytes,os.PathLike)):
            p=Path(os.fsdecode(args[0])).resolve()
            if p.name.startswith('.env') or any(p.is_relative_to(q) for q in protected):raise RuntimeError('Application/private inputs prohibited.')
            mode,flags=args[1],args[2]
            if isinstance(mode,str) and any(c in mode for c in 'wax+') or flags & (os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND):writing(p)
        if event in ('os.remove','os.rmdir','os.mkdir','os.chmod'):writing(args[0])
        if event in ('os.rename','os.replace'):writing(args[0]);writing(args[1])
    sys.addaudithook(audit)


def plan():
    p=core.json_read(ROOT/'protocol.frozen.json')
    execution=ROOT/'execution-code.frozen.json'
    if execution.exists():
        frozen=core.json_read(execution)
        if frozen['protocol_sha256']!=core.sha_file(ROOT/'protocol.frozen.json') or frozen['experiment_source_sha256']!=core.sha_file(Path(__file__)):
            raise RuntimeError('Frozen FT-2 code/protocol changed.')
    for name,sha in p['training_source_hashes'].items():
        if core.sha_file(HERE/name)!=sha:raise RuntimeError('Frozen preparation source changed.')
    manifest=core.json_read(ROOT/'reviewed-training/manifest.json')
    assert core.sha_file(ROOT/'reviewed-training/manifest.json')==p['training_manifest_sha256']
    for name,sha in manifest['artifacts'].items():assert core.sha_file(ROOT/'reviewed-training'/name)==sha
    checkpoint=Path(p['starting_checkpoint'])
    assert ft1.checkpoint_hashes(checkpoint)==p['starting_checkpoint_hashes']
    ft1.load_plan()
    return p,manifest


def load_model(checkpoint,torch,device,training=False):
    from transformers import AutoModelForSequenceClassification
    from peft import PeftModel
    from safetensors.torch import load_file
    base=AutoModelForSequenceClassification.from_pretrained(str(WORKSPACE/'.tmp/priority-model-experiment/pretrained'),
        local_files_only=True,token=False,use_safetensors=True,num_labels=3,
        id2label=dict(enumerate(core.NAMES)),label2id={n:i for i,n in enumerate(core.NAMES)},attn_implementation='sdpa')
    model=PeftModel.from_pretrained(base,str(checkpoint),local_files_only=True,is_trainable=training).to(device)
    saved=load_file(str(Path(checkpoint)/'adapter_model.safetensors'),device='cpu')
    actual=model.state_dict()
    for name,value in saved.items():
        key=name.replace('.lora_A.weight','.lora_A.default.weight').replace('.lora_B.weight','.lora_B.default.weight')
        if '.classifier.' in key:key=key.replace('.classifier.','.classifier.modules_to_save.default.')
        if not torch.equal(value,actual[key].detach().cpu()):raise RuntimeError('Saved adapter/classifier not loaded exactly: '+key)
    if training:model.gradient_checkpointing_enable(gradient_checkpointing_kwargs={'use_reentrant':False})
    return model


def runtime(p):
    torch,device=ft1.runtime()
    import numpy as np
    random.seed(p['seed']);np.random.seed(p['seed']);torch.manual_seed(p['seed'])
    if device.type=='cuda':torch.cuda.manual_seed_all(p['seed'])
    return torch,device


def draw_indices(rows,variant,seed,updates):
    rng=random.Random(seed)
    by_class=defaultdict(list);by_source=defaultdict(list)
    for i,r in enumerate(rows):
        by_class[r['label_id']].append(i);by_source[(r['label_id'],r['ft2_source'])].append(i)
    output=[]
    for _ in range(updates*16):
        label=rng.randrange(3)
        if variant=='D':pool=by_class[label]
        else:pool=by_source[(label,'local' if rng.random()<.75 else 'public')]
        output.append(rng.choice(pool))
    return output


def train_variant(variant):
    p,manifest=plan()
    if not (ROOT/'execution-code.frozen.json').exists():
        core.write_json(ROOT/'execution-code.frozen.json',{'protocol_sha256':core.sha_file(ROOT/'protocol.frozen.json'),
            'experiment_source_sha256':core.sha_file(Path(__file__)),'frozen_before_training':True,'created_at_utc':core.now()},exclusive=True)
    output=ROOT/'runs'/variant
    if output.exists():raise RuntimeError('FT-2 variant already started; no automatic restart.')
    output.mkdir(parents=True)
    core.write_json(output/'started.json',{'created_at_utc':core.now(),'variant':variant,'protocol_sha256':core.sha_file(ROOT/'protocol.frozen.json')},exclusive=True)
    public=core.read_records(ROOT/'reviewed-training/public.rubric-proposed.jsonl')
    local=core.read_records(ROOT/'reviewed-training/local90.accepted.jsonl')
    rows=[dict(r,ft2_source='public') for r in public]+[dict(r,ft2_source='local') for r in local]
    torch,device=runtime(p);tok=ft1.tokenizer()
    model=load_model(p['starting_checkpoint'],torch,device,training=True)
    params=[v for v in model.parameters() if v.requires_grad]
    names=[n for n,v in model.named_parameters() if v.requires_grad]
    assert all('lora_' in n or 'classifier.modules_to_save' in n for n in names)
    tokens=ft1.tokenized(rows,tok)
    lengths=[len(v) for v in tok([r['concern_text'] for r in rows],truncation=False,verbose=False)['input_ids']]
    optimizer=torch.optim.AdamW(params,lr=p['learning_rate'],weight_decay=p['weight_decay'])
    from transformers import get_linear_schedule_with_warmup
    total=p['epochs']*p['optimizer_steps_per_epoch']
    scheduler=get_linear_schedule_with_warmup(optimizer,int(total*p['warmup_fraction']),total)
    scaler=torch.amp.GradScaler('cuda',enabled=device.type=='cuda')
    core.write_json(output/'run-manifest.json',{'variant':variant,'settings':p,'environment':ft1.environment(torch,device),
        'starting_all_52_adapter_classifier_tensors_exact':True,'trainable_parameters':sum(v.numel() for v in params),
        'training_unique_records':len(rows),'training_classes':core.distribution(rows),'public_records':len(public),'local_records':len(local),
        'token_length_max':max(lengths),'truncated_at_256':sum(n>256 for n in lengths),
        'from_scratch':False,'random_new_adapter_or_head_used_for_training':False},exclusive=True)
    history=[];draws=[];attempts=0;skips=0;start=time.perf_counter()
    for epoch in range(1,p['epochs']+1):
        indices=draw_indices(rows,variant,p['seed']+epoch,p['optimizer_steps_per_epoch'])
        source_counts=Counter();class_counts=Counter();loss_sum=0.;model.train();optimizer.zero_grad(set_to_none=True)
        for step in range(p['optimizer_steps_per_epoch']):
            for micro in range(2):
                ids=indices[step*16+micro*8:step*16+(micro+1)*8]
                for i in ids:
                    source_counts[rows[i]['ft2_source']]+=1;class_counts[rows[i]['priority']]+=1
                    draws.append({'epoch':epoch,'step':step+1,'example_id':rows[i]['example_id'],'text_sha256':rows[i]['text_sha256'],
                        'source':rows[i]['ft2_source'],'priority':rows[i]['priority']})
                inputs,labels=ft1.batch(ids,rows,tokens,tok,torch,device)
                with ft1.cast(torch,device):loss=ft1.losses(model(**inputs).logits,labels,None,torch).sum()/16
                if not torch.isfinite(loss):raise RuntimeError('Nonfinite FT-2 loss.')
                scaler.scale(loss).backward();loss_sum+=loss.detach().item()
            scaler.unscale_(optimizer);torch.nn.utils.clip_grad_norm_(params,p['gradient_clip'])
            old=scaler.get_scale();scaler.step(optimizer);scaler.update();attempts+=1
            if scaler.get_scale()>=old:scheduler.step()
            else:skips+=1
            optimizer.zero_grad(set_to_none=True)
            if (step+1)%30==0:
                progress={'variant':variant,'epoch':epoch,'step':step+1,'steps_per_epoch':p['optimizer_steps_per_epoch'],
                    'mean_loss':loss_sum/(step+1),'elapsed_seconds':time.perf_counter()-start,'AMP_skips':skips}
                core.write_json(output/'progress.json',progress);print(json.dumps(progress),flush=True)
        ckpt=output/f'epoch-{epoch}'
        model.save_pretrained(str(ckpt),safe_serialization=True);tok.save_pretrained(str(ckpt))
        torch.save({'optimizer':optimizer.state_dict(),'scheduler':scheduler.state_dict(),'scaler':scaler.state_dict(),
            'rng':torch.get_rng_state(),'cuda_rng':torch.cuda.get_rng_state_all() if device.type=='cuda' else [],'epoch':epoch},ckpt/'training-state.pt')
        core.write_json(ckpt/'hashes.json',ft1.checkpoint_hashes(ckpt),exclusive=True)
        history.append({'epoch':epoch,'mean_training_loss':loss_sum/p['optimizer_steps_per_epoch'],
            'sampled_sources':dict(source_counts),'sampled_classes':dict(class_counts),'optimizer_attempts':attempts,
            'successful_updates':attempts-skips,'AMP_skips':skips,'checkpoint_hashes':ft1.checkpoint_hashes(ckpt)})
        core.write_json(output/'history.json',history)
    core.write_jsonl(output/'sampling-provenance.jsonl',draws)
    # Stanford VALIDATION is only a frozen fallback diagnostic. Test/UPenn are
    # unavailable to this prediction path. Only final epoch is a candidate.
    _,original_public=ft1.load_plan()
    val=core.read_records(core.ROOT/original_public['validation_artifact'])
    val_tokens=ft1.tokenized(val,tok)
    val_lengths=[len(v) for v in tok([r['concern_text'] for r in val],truncation=False,verbose=False)['input_ids']]
    validation=ft1.evaluate_development(model,val,val_tokens,val_lengths,tok,torch,device,output/'Stanford-validation-final')
    core.write_json(output/'complete.json',{'variant':variant,'epochs':3,'candidate_epoch':3,'elapsed_seconds':time.perf_counter()-start,
        'Stanford_validation':validation,'candidate_checkpoint':str((output/'epoch-3').relative_to(ROOT)),
        'candidate_hashes':ft1.checkpoint_hashes(output/'epoch-3'),'DEV60_scored':False},exclusive=True)
    print(json.dumps({'variant':variant,'training_complete':True,'DEV60_scored':False}),flush=True)


def score():
    p,_=plan()
    if (ROOT/'development-scoring-started.json').exists():raise RuntimeError('One-shot FT-2 development scoring already started.')
    completed={v:core.json_read(ROOT/f'runs/{v}/complete.json') for v in ('D','E')}
    frozen=core.json_read(core.ROOT/'input/development-manifest.json')
    assert frozen['sha256']=='8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d'
    assert core.sha_file(core.ROOT/frozen['artifact'])==frozen['sha256']
    rows=core.read_records(core.ROOT/frozen['artifact'])
    core.write_json(ROOT/'development-scoring-started.json',{'created_at_utc':core.now(),'DEV60_sha256':frozen['sha256'],
        'protocol_sha256':core.sha_file(ROOT/'protocol.frozen.json'),'candidates':['D epoch3','E epoch3']},exclusive=True)
    torch,device=runtime(p);tok=ft1.tokenizer();tokens=ft1.tokenized(rows,tok)
    lengths=[len(v) for v in tok([r['concern_text'] for r in rows],truncation=False,verbose=False)['input_ids']]
    candidates=[]
    for variant in ('D','E'):
        info=completed[variant];checkpoint=ROOT/info['candidate_checkpoint']
        assert ft1.checkpoint_hashes(checkpoint)==info['candidate_hashes']
        model=load_model(checkpoint,torch,device,training=False)
        metrics=ft1.evaluate_development(model,rows,tokens,lengths,tok,torch,device,ROOT/f'runs/{variant}/DEV60-final')
        item={'variant':variant,'epoch':3,'development':metrics,'Stanford_validation':info['Stanford_validation'],
            'checkpoint':str(checkpoint),'checkpoint_hashes':info['candidate_hashes'],'DEV60_sha256':frozen['sha256']}
        candidates.append(item);del model;gc.collect()
        if device.type=='cuda':torch.cuda.empty_cache()
    def key(c):
        m=c['development']
        return (m['macro_f1'],m['per_class']['High']['recall'],m['per_class']['Moderate']['recall'],
                m['balanced_accuracy'],c['Stanford_validation']['macro_f1'],-('D','E').index(c['variant']),-c['epoch'])
    winner=max(candidates,key=key)
    core.write_json(ROOT/'selected-model.json',{'selected':winner,'candidates':candidates,'selection_order':p['selection_order'],
        'variant_simplicity_order':['D','E'],'DEV60_is_development_not_final':True,'untouched_final_used':False},exclusive=True)
    print(json.dumps({'winner':winner['variant'],'metrics':winner['development'],'checkpoint':winner['checkpoint'],
        'adapter_sha256':winner['checkpoint_hashes']['adapter_model.safetensors']},indent=2))


if __name__=='__main__':
    guard()
    if len(sys.argv)==3 and sys.argv[1]=='train' and sys.argv[2] in ('D','E'):train_variant(sys.argv[2])
    elif sys.argv[1:]==['score']:score()
    else:raise SystemExit('Use train D, train E, or score. No final-test interface.')
