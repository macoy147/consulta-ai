"""Exactly two frozen FT-5 continuations and one DEV60 comparison. No test API."""
from collections import Counter
import gc
import importlib.util
import json
import math
import os
from pathlib import Path
import sys
import time

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-5'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import train as ft1
from protocol import SETTINGS,D3_SHA,DEV_SHA,draw_indices,choose_champion


class NumericalSafetyError(RuntimeError):
    def __init__(self,message,details=None):
        super().__init__(message);self.details=details or {}


def finite_optimizer_state(optimizer,torch):
    return all(bool(torch.isfinite(v).all()) for state in optimizer.state.values()
               for v in state.values() if torch.is_tensor(v))


def write_numerical_stop(out,attempt,error):
    def safe(value):
        if isinstance(value,float) and not math.isfinite(value):
            return 'NaN' if math.isnan(value) else ('+Infinity' if value>0 else '-Infinity')
        if isinstance(value,dict):return {k:safe(v) for k,v in value.items()}
        if isinstance(value,list):return [safe(v) for v in value]
        return value
    core.write_json(out/'numerical-stop.json',safe({'attempt':attempt,'error':str(error),
        'details':getattr(error,'details',{}),'further_fix_or_retry_authorized':False}),exclusive=True)


def finish_amp_attempt(named_parameters,optimizer,scaler,scheduler,clip,torch):
    """Keep the frozen scaler configuration; discard overflowed updates openly."""
    if not all(bool(torch.isfinite(v).all()) for _,v in named_parameters) or not finite_optimizer_state(optimizer,torch):
        raise NumericalSafetyError('Nonfinite weights or optimizer state before AMP finalization.')
    scale_before=float(scaler.get_scale())
    if not math.isfinite(scale_before) or scale_before<=0:
        raise NumericalSafetyError('Invalid GradScaler scale.',{'scale_before':scale_before})
    scaler.unscale_(optimizer)
    affected=[]
    parameters=[v for _,v in named_parameters]
    for name,value in named_parameters:
        if value.grad is not None and not bool(torch.isfinite(value.grad).all()):
            affected.append({'parameter':name,'dtype':str(value.grad.dtype),'nan':int(torch.isnan(value.grad).sum()),
                'positive_infinity':int(torch.isposinf(value.grad).sum()),'negative_infinity':int(torch.isneginf(value.grad).sum())})
    # The forensic diagnosis established scaled-backward Inf overflow. NaN or
    # nonfinite gradients without loss amplification are outside that diagnosis.
    if any(r['nan'] for r in affected) or (affected and scale_before<=1):
        raise NumericalSafetyError('Nonfinite gradient outside the understood scaled-Inf overflow path.',
            {'scale_before':scale_before,'affected_parameters':affected,'optimizer_update_performed':False})
    norm=None
    if not affected:
        try:norm=float(torch.nn.utils.clip_grad_norm_(parameters,clip,error_if_nonfinite=True))
        except RuntimeError as error:
            raise NumericalSafetyError('Unexpected nonfinite total norm or clipping failure.',{'error':str(error)}) from error
    # A pre-step hook measures real optimizer calls and refuses any unsafe one.
    calls=[]
    def observe_step(*args,**kwargs):
        if affected:raise NumericalSafetyError('GradScaler attempted to apply nonfinite gradients.')
        calls.append(True)
    handle=optimizer.register_step_pre_hook(observe_step)
    try:
        scaler.step(optimizer)
        scaler.update()
    finally:handle.remove()
    scale_after=float(scaler.get_scale());skipped=not calls
    if not math.isfinite(scale_after) or scale_after<=0 or (affected and (not skipped or scale_after>=scale_before)):
        raise NumericalSafetyError('GradScaler did not safely skip/back off.',
            {'scale_before':scale_before,'scale_after':scale_after,'optimizer_update_skipped':skipped,'affected_parameters':affected})
    if skipped and not affected:
        raise NumericalSafetyError('Unexpected optimizer skip without the diagnosed overflow.')
    if not skipped:scheduler.step()
    if not all(bool(torch.isfinite(v).all()) for v in parameters) or not finite_optimizer_state(optimizer,torch):
        raise NumericalSafetyError('Nonfinite weights or optimizer state after an attempt.')
    # Clear discarded gradients only after the skip/backoff has been recorded.
    optimizer.zero_grad(set_to_none=True)
    return {'scale_before':scale_before,'scale_after':scale_after,'affected_parameters':affected,
        'optimizer_update_skipped':skipped,'underlying_optimizer_calls':len(calls),
        'clipping_performed':not affected,'gradient_norm_before_clip':norm,
        'gradient_norm_nonfinite':'positive_or_negative_infinity' if affected else None,
        'discarded_gradients_cleared':True,'scheduler_advanced':not skipped}


def guard():
    temp=ROOT/'runtime-temp';temp.mkdir(exist_ok=True)
    os.environ.update(HF_HUB_OFFLINE='1',TRANSFORMERS_OFFLINE='1',HF_HUB_DISABLE_IMPLICIT_TOKEN='1',
        HF_HUB_DISABLE_TELEMETRY='1',DO_NOT_TRACK='1',TOKENIZERS_PARALLELISM='false',PYTHONDONTWRITEBYTECODE='1',
        HF_HOME=str(ROOT/'cache/huggingface'),TORCH_HOME=str(ROOT/'cache/torch'),CUBLAS_WORKSPACE_CONFIG=':4096:8',
        TMP=str(temp),TEMP=str(temp),TMPDIR=str(temp))
    app=tuple((WORKSPACE/n).resolve() for n in ('app','bootstrap','config','database','resources','routes','storage'))
    def write_check(value):
        if not isinstance(value,(str,bytes,os.PathLike)):return
        path=Path(os.fsdecode(value)).resolve()
        if path.is_relative_to(WORKSPACE) and not path.is_relative_to(ROOT):raise RuntimeError('FT-5 cannot write outside isolated output.')
    def audit(event,args):
        if event in ('socket.connect','sqlite3.connect'):raise RuntimeError('FT-5 network/database access prohibited.')
        if event=='open' and isinstance(args[0],(str,bytes,os.PathLike)):
            path=Path(os.fsdecode(args[0])).resolve()
            if path.name.startswith('.env') or any(path.is_relative_to(p) for p in app):raise RuntimeError('FT-5 application/private inputs prohibited.')
            if path.name in ('stanford.test.csv','upenn.external-evaluation.csv') or 'final-test' in path.parts or 'final-cohort' in path.parts:
                raise RuntimeError('FT-5 training/scoring cannot open protected final-test inputs.')
            mode,flags=args[1],args[2]
            if (isinstance(mode,str) and any(c in mode for c in 'wax+')) or flags&(os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND):write_check(path)
        if event in ('os.remove','os.rmdir','os.mkdir','os.chmod'):write_check(args[0])
        if event in ('os.rename','os.replace'):write_check(args[0]);write_check(args[1])
    sys.addaudithook(audit)


def loader():
    spec=importlib.util.spec_from_file_location('ft2_frozen_loader',HERE.parent/'ft-2/experiment.py')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    return module


def plan():
    seal=core.json_read(ROOT/'freeze-seal.json')
    for name,digest in seal['files'].items():
        if core.sha_file(WORKSPACE/name)!=digest:raise RuntimeError('Frozen FT-5 code/input/protocol changed: '+name)
    p=core.json_read(ROOT/'protocol.frozen.json')
    assert ft1.checkpoint_hashes(WORKSPACE/p['starting_checkpoint'])==p['starting_checkpoint_hashes']
    assert p['starting_checkpoint_hashes']['adapter_model.safetensors']==D3_SHA
    for name,digest in p['pretrained_hashes'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    assert core.sha_file(core.ROOT/'input/development.frozen.jsonl')==DEV_SHA
    assert core.sha_file(ROOT/'training/corpus.frozen.jsonl')==p['training_corpus_sha256']
    return p


def train_variant(variant):
    p=plan();out=ROOT/'runs'/variant
    if out.exists():raise RuntimeError('Variant already started. No automatic restart or extra run.')
    out.mkdir(parents=True)
    core.write_json(out/'started.json',{'variant':variant,'started_at_utc':core.now(),
        'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json')},exclusive=True)
    rows=core.read_records(ROOT/'training/corpus.frozen.jsonl')
    schedule=core.json_read(ROOT/f'training/{variant}.draws.frozen.json')
    indices=draw_indices(rows,p['variants'][variant]['class_probabilities'])
    assert indices==schedule['indices'] and len(indices)==960
    torch,device=loader().runtime(p);tok=ft1.tokenizer()
    model=loader().load_model(WORKSPACE/p['starting_checkpoint'],torch,device,training=True)
    names=[name for name,v in model.named_parameters() if v.requires_grad]
    assert len(names)==52 and all('lora_' in n or 'classifier.modules_to_save' in n for n in names)
    assert model.config.num_labels==3 and model.config.id2label==dict(enumerate(core.NAMES))
    cfg=model.peft_config['default'];assert (cfg.r,cfg.lora_alpha,cfg.lora_dropout)==(8,16,.1)
    assert set(cfg.target_modules)=={'query','value'}
    parameters=[v for v in model.parameters() if v.requires_grad]
    named_parameters=[(name,value) for name,value in model.named_parameters() if value.requires_grad]
    if not all(bool(torch.isfinite(value).all()) for value in model.parameters()):
        error=NumericalSafetyError('Nonfinite initial model weights.');write_numerical_stop(out,0,error);raise error
    tokens=ft1.tokenized(rows,tok)
    lengths=[len(v) for v in tok([r['concern_text'] for r in rows],truncation=False,verbose=False)['input_ids']]
    optimizer=torch.optim.AdamW(parameters,lr=p['learning_rate'],weight_decay=p['weight_decay'])
    from transformers import get_linear_schedule_with_warmup
    scheduler=get_linear_schedule_with_warmup(optimizer,p['warmup_attempts'],p['optimizer_attempts'])
    scaler=torch.amp.GradScaler('cuda',enabled=device.type=='cuda')
    core.write_json(out/'run-manifest.json',{'variant':variant,'settings':p,'environment':ft1.environment(torch,device),
        'starting_all_52_adapter_classifier_tensors_exact':True,'trainable_parameter_names':names,
        'trainable_parameters':sum(v.numel() for v in parameters),'from_scratch':False,
        'new_random_adapter_or_head_used_for_training':False,'input_text_field_only':'concern_text',
        'token_lengths':{'maximum':max(lengths),'truncated_at_256':sum(v>256 for v in lengths),'records':len(rows)},
        'initial_GradScaler_state':scaler.state_dict(),
        'AMP_lifecycle_authorization_sha256':core.sha_file(ROOT/'amp-lifecycle-authorization.json'),
        'sampling_exposure_frozen':schedule['exposure']},exclusive=True)
    model.train();optimizer.zero_grad(set_to_none=True);history=[];skips=0;start=time.perf_counter()
    for step in range(60):
        step_loss=0.
        if not all(bool(torch.isfinite(value).all()) for value in parameters) or not finite_optimizer_state(optimizer,torch):
            error=NumericalSafetyError('Nonfinite weights or optimizer state before an attempt.')
            write_numerical_stop(out,step+1,error);raise error
        for micro in range(2):
            ids=indices[step*16+micro*8:step*16+(micro+1)*8]
            inputs,labels=ft1.batch(ids,rows,tokens,tok,torch,device)
            with ft1.cast(torch,device):
                logits=model(**inputs).logits
                if not bool(torch.isfinite(logits).all()):
                    error=NumericalSafetyError('Nonfinite forward logits.',{'microbatch':micro+1})
                    write_numerical_stop(out,step+1,error);raise error
                loss=ft1.losses(logits,labels,None,torch).sum()/16
            if not bool(torch.isfinite(loss)):
                error=NumericalSafetyError('Nonfinite forward loss.',{'microbatch':micro+1,'loss':float(loss.detach())})
                write_numerical_stop(out,step+1,error);raise error
            scaler.scale(loss).backward();step_loss+=loss.detach().item()
        try:
            amp=finish_amp_attempt(named_parameters,optimizer,scaler,scheduler,p['gradient_clip'],torch)
        except NumericalSafetyError as error:
            write_numerical_stop(out,step+1,error);raise
        skipped=amp['optimizer_update_skipped']
        if skipped:skips+=1
        event={'attempt':step+1,'training_loss':step_loss,'AMP_skipped':skipped,
            'learning_rate_after_attempt':scheduler.get_last_lr()[0],**amp,
            'elapsed_seconds':time.perf_counter()-start}
        history.append(event);core.write_json(out/'history.json',history)
        if skipped:print(json.dumps({'variant':variant,'attempt':step+1,**amp}),flush=True)
        if (step+1)%10==0:
            progress={'variant':variant,'optimizer_attempts':step+1,'successful_updates':step+1-skips,'AMP_skips':skips,
                'mean_training_loss':sum(r['training_loss'] for r in history)/len(history),'elapsed_seconds':time.perf_counter()-start}
            core.write_json(out/'progress.json',progress);print(json.dumps(progress),flush=True)
    checkpoint=out/'final';model.save_pretrained(str(checkpoint),safe_serialization=True);tok.save_pretrained(str(checkpoint))
    import random
    import numpy as np
    torch.save({'optimizer':optimizer.state_dict(),'scheduler':scheduler.state_dict(),'scaler':scaler.state_dict(),
        'rng':torch.get_rng_state(),'cuda_rng':torch.cuda.get_rng_state_all() if device.type=='cuda' else [],
        'python_rng':random.getstate(),'numpy_rng':np.random.get_state(),'optimizer_attempts':60},checkpoint/'training-state.pt')
    hashes=ft1.checkpoint_hashes(checkpoint);core.write_json(checkpoint/'hashes.json',hashes,exclusive=True)
    core.write_jsonl(out/'sampling-provenance.jsonl',[{'draw':j+1,'example_id':rows[i]['example_id'],
        'text_sha256':rows[i]['text_sha256'],'priority':rows[i]['priority'],'source':rows[i]['ft5_source']} for j,i in enumerate(indices)])
    result={'variant':variant,'optimizer_attempts':60,'successful_updates':60-skips,'AMP_skips':skips,
        'mean_training_loss':sum(h['training_loss'] for h in history)/60,'elapsed_seconds':time.perf_counter()-start,
        'sampling_exposure':schedule['exposure'],'candidate_checkpoint':str(checkpoint.relative_to(ROOT)),
        'checkpoint_hashes':hashes,'DEV60_scored':False,'Stanford_validation_scored':False,
        'Stanford_test_scored':False,'UPenn_scored':False,'future_final_accessed':False}
    core.write_json(out/'complete.json',result,exclusive=True)
    print(json.dumps({'variant':variant,'complete':True,'adapter_sha256':hashes['adapter_model.safetensors'],'DEV60_scored':False}),flush=True)


def score():
    p=plan();started=ROOT/'development-scoring-started.json'
    if started.exists():raise RuntimeError('FT-5 DEV60 scoring already started; no repeated scoring.')
    complete={v:core.json_read(ROOT/f'runs/{v}/complete.json') for v in ('FT5-A','FT5-B')}
    for v,record in complete.items():assert ft1.checkpoint_hashes(ROOT/record['candidate_checkpoint'])==record['checkpoint_hashes']
    rows=core.read_records(core.ROOT/'input/development.frozen.jsonl')
    assert len(rows)==60 and Counter(r['priority'].lower() for r in rows)=={'low':18,'moderate':15,'high':27}
    core.write_json(started,{'started_at_utc':core.now(),'both_training_arms_complete_and_frozen':True,
        'DEV60_sha256':DEV_SHA,'candidates':['D3','FT5-A','FT5-B'],'protocol_sha256':core.sha_file(ROOT/'protocol.frozen.json')},exclusive=True)
    torch,device=loader().runtime(p);tok=ft1.tokenizer();tokens=ft1.tokenized(rows,tok)
    lengths=[len(v) for v in tok([r['concern_text'] for r in rows],truncation=False,verbose=False)['input_ids']]
    all_metrics={};checkpoints={'D3':WORKSPACE/p['starting_checkpoint'],**{v:ROOT/r['candidate_checkpoint'] for v,r in complete.items()}}
    old=core.read_records(WORKSPACE/'.tmp/priority-model-v2/ft-2/runs/D/DEV60-final.predictions.jsonl')
    old_by_id={r['example_id']:r for r in old}
    for variant in ('D3','FT5-A','FT5-B'):
        checkpoint=checkpoints[variant];model=loader().load_model(checkpoint,torch,device,training=False)
        prefix=ROOT/f'development/{variant}'
        metrics=ft1.evaluate_development(model,rows,tokens,lengths,tok,torch,device,prefix)
        all_metrics[variant]=metrics
        if variant=='D3':
            assert metrics['confusion_matrix']==[[11,7,0],[2,11,2],[3,14,10]],'D3 baseline inference differs from frozen reference; stop selection.'
            fresh=core.read_records(Path(str(prefix)+'.predictions.jsonl'))
            assert all(r['predicted_label']==old_by_id[r['example_id']]['predicted_label'] for r in fresh),'D3 case-level parity differs.'
        print(json.dumps({'variant':variant,'accuracy':metrics['accuracy'],'macro_f1':metrics['macro_f1'],
            'confusion_matrix':metrics['confusion_matrix']}),flush=True)
        del model;gc.collect()
        if device.type=='cuda':torch.cuda.empty_cache()
    winner=choose_champion(all_metrics)
    predictions={v:{r['example_id']:r for r in core.read_records(ROOT/f'development/{v}.predictions.jsonl')} for v in all_metrics}
    changes=[]
    for identity,baseline in predictions['D3'].items():
        if any(predictions[v][identity]['predicted_label']!=baseline['predicted_label'] for v in ('FT5-A','FT5-B')):
            changes.append({'example_id':identity,'true_label':baseline['true_label'],'D3':baseline['predicted_label'],
                'FT5-A':predictions['FT5-A'][identity]['predicted_label'],'FT5-B':predictions['FT5-B'][identity]['predicted_label']})
    core.write_json(ROOT/'development/changes-vs-D3.json',changes,exclusive=True)
    selected={'selected':winner,'checkpoint':str(checkpoints[winner].relative_to(WORKSPACE)),
        'checkpoint_hashes':ft1.checkpoint_hashes(checkpoints[winner]),'metrics':all_metrics[winner],
        'selection_order':p['selection_order'],'strict_accuracy_improvement_required':True,
        'DEV60_is_development_not_final':True,'final_evaluation_required':True,'integration_performed':False}
    core.write_json(ROOT/'selected-model.json',selected,exclusive=True)
    core.write_json(ROOT/'results.json',{'metrics':all_metrics,'selected':selected,'DEV60_sha256':DEV_SHA,
        'target_54_correct_reached':any(sum(m['confusion_matrix'][i][i] for i in range(3))>=54 for m in all_metrics.values()),
        'no_additional_experiment_authorized':True},exclusive=True)
    print(json.dumps({'winner':winner,'target_reached':core.json_read(ROOT/'results.json')['target_54_correct_reached'],
        'checkpoint':selected['checkpoint'],'adapter_sha256':selected['checkpoint_hashes']['adapter_model.safetensors']}),flush=True)


if __name__=='__main__':
    guard()
    if len(sys.argv)==3 and sys.argv[1]=='train' and sys.argv[2] in ('FT5-A','FT5-B'):train_variant(sys.argv[2])
    elif sys.argv[1:]==['score']:score()
    else:raise SystemExit('Only train FT5-A, train FT5-B, or score. No final-test/application interface.')
