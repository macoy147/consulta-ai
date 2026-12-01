"""Bounded FT5-A forensic replay. No candidate training/checkpoint/scoring API.

Two independent D3 replays perform ONLY attempts 1-3 updates, then attempt 4
forward/backward without clipping/step. All isolation/precision probes have zero
optimizer updates. Existing FT-5 artifacts and hyperparameters remain read-only.
"""
from collections import Counter
import contextlib
import gc
import hashlib
import importlib.util
import json
import math
import os
from pathlib import Path
import random
import sys
import time

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-5-forensics'
FT5=WORKSPACE/'.tmp/priority-model-v2/ft-5'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import train as ft1


def number(value):
    value=float(value)
    return value if math.isfinite(value) else ('NaN' if math.isnan(value) else ('+Infinity' if value>0 else '-Infinity'))


def write(path,value):core.write_json(path,value,exclusive=True)


def guard():
    temp=ROOT/'runtime-temp';temp.mkdir(parents=True,exist_ok=True)
    os.environ.update(HF_HUB_OFFLINE='1',TRANSFORMERS_OFFLINE='1',HF_HUB_DISABLE_IMPLICIT_TOKEN='1',
        HF_HUB_DISABLE_TELEMETRY='1',DO_NOT_TRACK='1',TOKENIZERS_PARALLELISM='false',PYTHONDONTWRITEBYTECODE='1',
        HF_HOME=str(ROOT/'cache/huggingface'),TORCH_HOME=str(ROOT/'cache/torch'),CUBLAS_WORKSPACE_CONFIG=':4096:8',
        TMP=str(temp),TEMP=str(temp),TMPDIR=str(temp))
    app=tuple((WORKSPACE/n).resolve() for n in ('app','bootstrap','config','database','resources','routes','storage'))
    def writing(value):
        if not isinstance(value,(str,bytes,os.PathLike)):return
        path=Path(os.fsdecode(value)).resolve()
        if path.is_relative_to(WORKSPACE) and not path.is_relative_to(ROOT):raise RuntimeError('Forensic write outside isolated output prohibited.')
    def audit(event,args):
        if event in ('socket.connect','sqlite3.connect'):raise RuntimeError('Forensics is offline and database-free.')
        if event=='open' and isinstance(args[0],(str,bytes,os.PathLike)):
            path=Path(os.fsdecode(args[0])).resolve()
            if path.name.startswith('.env') or any(path.is_relative_to(p) for p in app):raise RuntimeError('Application/private inputs prohibited.')
            if path.name in ('development.frozen.jsonl','stanford.test.csv','stanford.validation.csv','upenn.external-evaluation.csv'):
                raise RuntimeError('Forensic replay cannot open evaluation concern corpora.')
            mode,flags=args[1],args[2]
            if (isinstance(mode,str) and any(c in mode for c in 'wax+')) or flags&(os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND):writing(path)
        if event in ('os.remove','os.rmdir','os.mkdir','os.chmod'):writing(args[0])
        if event in ('os.rename','os.replace'):writing(args[0]);writing(args[1])
    sys.addaudithook(audit)


def loader():
    spec=importlib.util.spec_from_file_location('unchanged_ft2_loader',HERE.parent/'ft-2/experiment.py')
    module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
    return module


def stats(tensor,torch):
    x=tensor.detach();finite=torch.isfinite(x);values=x[finite]
    return {'dtype':str(x.dtype),'shape':list(x.shape),'finite':bool(finite.all()),
        'nan':int(torch.isnan(x).sum()),'positive_infinity':int(torch.isposinf(x).sum()),'negative_infinity':int(torch.isneginf(x).sum()),
        'min':number(x.min()) if x.numel() else None,'max':number(x.max()) if x.numel() else None,
        'finite_abs_max':float(values.abs().max()) if values.numel() else None}


def gradient_stats(model,torch,divisor=1.):
    norm=torch.zeros((),dtype=torch.float64,device=next(model.parameters()).device)
    bad=[];max_abs=0.;dtypes=set()
    for name,p in model.named_parameters():
        if not p.requires_grad or p.grad is None:continue
        g=p.grad.detach()/divisor;dtypes.add(str(g.dtype));norm+=g.double().square().sum()
        finite=torch.isfinite(g)
        if not bool(finite.all()):bad.append({'parameter':name,**stats(g,torch)})
        else:max_abs=max(max_abs,float(g.abs().max()))
    return {'finite':not bad,'global_l2_float64':number(norm.sqrt()),'first_nonfinite_parameter':bad[0]['parameter'] if bad else None,
        'nonfinite_parameters':bad,'gradient_dtypes':sorted(dtypes),'finite_parameter_grad_abs_max':max_abs}


def parameter_finite(model,torch):
    return all(bool(torch.isfinite(p).all()) for p in model.parameters())


def optimizer_finite(optimizer,torch):
    return all(bool(torch.isfinite(v).all()) for state in optimizer.state.values() for v in state.values() if torch.is_tensor(v))


def snapshot_rng(torch):
    import numpy as np
    return {'torch':torch.get_rng_state().clone(),'cuda':[r.clone() for r in torch.cuda.get_rng_state_all()],
        'python':random.getstate(),'numpy':np.random.get_state()}


def restore_rng(value,torch):
    import numpy as np
    torch.set_rng_state(value['torch']);torch.cuda.set_rng_state_all(value['cuda']);random.setstate(value['python']);np.random.set_state(value['numpy'])


def snapshot_weights(model):return {n:p.detach().cpu().clone() for n,p in model.named_parameters() if p.requires_grad}


def restore_weights(model,weights,torch):
    with torch.no_grad():
        for n,p in model.named_parameters():
            if p.requires_grad:p.copy_(weights[n].to(p.device))
    model.zero_grad(set_to_none=True)


def batch_references(indices,rows,lengths):
    return [{'draw_position':i+1,'example_id':rows[index]['example_id'],
        'source_record_id':rows[index].get('source_record_id',rows[index].get('source_record_ref',rows[index].get('original_synthetic_id',rows[index]['example_id']))),
        'source_dataset':rows[index].get('source_dataset',rows[index].get('source_id',rows[index].get('rehearsal_origin'))),
        'priority':rows[index]['priority'],'token_length':lengths[index],'text_sha256':rows[index]['text_sha256'],
        'source':rows[index]['ft5_source']} for i,index in enumerate(indices)]


def attach_trace(model,torch,trace,context):
    """Observe layer-11 LoRA-A intermediates without returning/replacing gradients."""
    handles=[]
    for name,module in model.named_modules():
        if not name.endswith('encoder.layer.11.attention.self.value.lora_A.default'):continue
        def forward_hook(mod,args,output,module_name=name):
            if not context.get('enabled') or not output.requires_grad:return
            x=args[0].detach().float().clone()
            label={k:context[k] for k in ('phase','micro','scale')}
            forward=stats(output,torch);input_stats=stats(x,torch)
            def backward_hook(g):
                # Independent FP32 matrix product for the SAME upstream gradient
                # and activation. Observer only; never returned to autograd.
                with torch.no_grad(),torch.autocast('cuda',enabled=False):
                    ref=g.detach().reshape(-1,g.shape[-1]).float().T @ x.reshape(-1,x.shape[-1])
                    finite=torch.isfinite(ref)
                    item={'module':module_name,**label,'activation_input':input_stats,'activation_output':forward,
                        'scaled_output_gradient':stats(g,torch),'fp32_reference_scaled_weight_gradient':stats(ref,torch),
                        'fp32_reference_unscaled_weight_gradient':stats(ref/label['scale'],torch),
                        'reference_entries_exceeding_fp16_range':int((ref.abs()>torch.finfo(torch.float16).max).sum()),
                        'reference_narrowed_to_fp16_nonfinite':int((~torch.isfinite(ref.half())).sum())}
                    trace.append(item)
                return None
            output.register_hook(backward_hook)
        handles.append(module.register_forward_hook(forward_hook))
    assert len(handles)==1
    return handles


def replay(p,rows,indices,replicate,probe_after=False):
    torch,device=loader().runtime(p)
    if device.type!='cuda':raise RuntimeError('Original failure was CUDA fp16; CPU replay cannot diagnose the same failure.')
    tok=ft1.tokenizer();model=loader().load_model(WORKSPACE/p['starting_checkpoint'],torch,device,training=True)
    assert parameter_finite(model,torch)
    initial_weights=snapshot_weights(model)
    parameters=[v for v in model.parameters() if v.requires_grad]
    tokens=ft1.tokenized(rows,tok)
    lengths=[len(v) for v in tok([r['concern_text'] for r in rows],truncation=False,verbose=False)['input_ids']]
    assert all(r['text_sha256']==core.text_sha(r['concern_text']) for r in rows)
    vocab=model.config.vocab_size
    malformed=[]
    for i,t in enumerate(tokens):
        if not t['input_ids'] or any(v<0 or v>=vocab for v in t['input_ids']) or any(v not in (0,1) for v in t['attention_mask']):malformed.append(rows[i]['example_id'])
    assert not malformed
    optimizer=torch.optim.AdamW(parameters,lr=p['learning_rate'],weight_decay=p['weight_decay'])
    from transformers import get_linear_schedule_with_warmup
    scheduler=get_linear_schedule_with_warmup(optimizer,p['warmup_attempts'],p['optimizer_attempts'])
    scaler=torch.amp.GradScaler('cuda',enabled=True)
    environment=ft1.environment(torch,device)
    attempts=[];trace=[];context={'enabled':False}
    hooks=attach_trace(model,torch,trace,context)
    model.train();optimizer.zero_grad(set_to_none=True)
    pre4=None
    for attempt in range(1,5):
        assert attempt<=4
        if attempt==4:
            pre4={'weights':snapshot_weights(model),'rng':snapshot_rng(torch),'scale':scaler.get_scale()}
            context.update(enabled=True,phase=f'replay-{replicate}-attempt-4',scale=scaler.get_scale())
        chosen=indices[(attempt-1)*16:attempt*16];micros=[];loss_sum=0.
        entry={'attempt':attempt,'records':batch_references(chosen,rows,lengths),'scale':scaler.get_scale(),
            'optimizer_learning_rate_before_attempt':optimizer.param_groups[0]['lr'],'parameters_finite_before':parameter_finite(model,torch),
            'optimizer_state_finite_before':optimizer_finite(optimizer,torch),'optimizer_state_entries':len(optimizer.state)}
        for micro in range(2):
            context['micro']=micro+1
            ids=chosen[micro*8:(micro+1)*8]
            inputs,labels=ft1.batch(ids,rows,tokens,tok,torch,device)
            with ft1.cast(torch,device):
                logits=model(**inputs).logits
                per_example=ft1.losses(logits,labels,None,torch)
                loss=per_example.sum()/16
            info={'micro':micro+1,'padded_shape':list(inputs['input_ids'].shape),'input_dtype':str(inputs['input_ids'].dtype),
                'label_dtype':str(labels.dtype),'logits':stats(logits,torch),'loss':number(loss.detach()),
                'per_example_loss':[number(v) for v in per_example.detach().cpu().tolist()],'loss_dtype':str(loss.dtype)}
            assert bool(torch.isfinite(loss)) and bool(torch.isfinite(logits).all())
            scaler.scale(loss).backward();loss_sum+=float(loss.detach())
            info['accumulated_scaled_gradients']=gradient_stats(model,torch)
            micros.append(info)
        scaler.unscale_(optimizer)
        entry.update(loss=loss_sum,microbatches=micros,gradient_before_clipping=gradient_stats(model,torch),
                     optimizer_updated=False,clipping_performed=False)
        if attempt<=3:
            if not entry['gradient_before_clipping']['finite']:raise RuntimeError('Failure moved before attempt 4. Preserve partial evidence; no optimizer continuation.')
            norm=torch.nn.utils.clip_grad_norm_(parameters,p['gradient_clip'],error_if_nonfinite=True)
            scale=scaler.get_scale();scaler.step(optimizer);scaler.update()
            if scaler.get_scale()>=scale:scheduler.step();entry['optimizer_updated']=True
            entry['clipping_performed']=True;entry['clip_returned_norm']=number(norm)
            entry['parameters_finite_after']=parameter_finite(model,torch)
            optimizer.zero_grad(set_to_none=True)
        else:
            entry['optimizer_update_prohibited']='Diagnostic attempt 4 stops after gradient capture, regardless of finiteness.'
        attempts.append(entry)
        write(ROOT/f'replay-{replicate}/attempt-{attempt}.json',entry)
        print(json.dumps({'phase':'replay','replicate':replicate,'attempt':attempt,'loss':loss_sum,
            'gradient_finite':entry['gradient_before_clipping']['finite'],
            'first_bad_parameter':entry['gradient_before_clipping']['first_nonfinite_parameter'],
            'optimizer_updated':entry['optimizer_updated']}),flush=True)
    result={'replicate':replicate,'attempts':attempts,'environment':environment,'trace':trace,
        'optimizer_updates_at_most':3,'attempt4_optimizer_update':False,'malformed_token_ids':malformed,
        'vocabulary_size':vocab,'parameter_dtype_counts':dict(Counter(str(v.dtype) for v in model.parameters())),
        'initial_optimizer_state_empty':attempts[0]['optimizer_state_entries']==0}
    write(ROOT/f'replay-{replicate}/summary.json',result)
    if probe_after:
        probes(model,torch,device,tok,tokens,rows,indices,lengths,pre4,initial_weights,trace,context)
    for hook in hooks:hook.remove()
    del model,optimizer,parameters,initial_weights,pre4,tokens;gc.collect();torch.cuda.empty_cache()
    return result


def probes(model,torch,device,tok,tokens,rows,indices,lengths,pre4,initial_weights,trace,context):
    chosen=indices[48:64]
    results=[]
    # Every probe restores the SAME pre-attempt4 model/RNG. No optimizer object
    # is stepped here. Loss contribution remains sum(CE)/16 even for a subset.
    def probe(name,positions,amp=True,scale=None,weights=None):
        actual_scale=pre4['scale'] if scale is None else scale
        restore_weights(model,weights or pre4['weights'],torch);restore_rng(pre4['rng'],torch);model.train()
        model.zero_grad(set_to_none=True)
        context.update(enabled=True,phase=name,scale=actual_scale)
        losses=[];logits_stats=[]
        # Preserve original 8+8 order when full; smaller subsets are requested
        # diagnostic combinations, not alternative training batches.
        selected=[chosen[pos] for pos in positions]
        for micro,start in enumerate(range(0,len(selected),8),1):
            context['micro']=micro
            ids=selected[start:start+8]
            inputs,labels=ft1.batch(ids,rows,tokens,tok,torch,device)
            cm=ft1.cast(torch,device) if amp else torch.autocast('cuda',enabled=False)
            with cm:
                logits=model(**inputs).logits
                loss=ft1.losses(logits,labels,None,torch).sum()/16
            losses.append(number(loss.detach()));logits_stats.append(stats(logits,torch))
            assert bool(torch.isfinite(loss)) and bool(torch.isfinite(logits).all())
            (loss*actual_scale).backward()
        result={'probe':name,'positions_1_based':[i+1 for i in positions],'records':batch_references(selected,rows,lengths),
            'AMP_fp16_forward':amp,'diagnostic_backward_multiplier':actual_scale,
            'loss_denominator_unchanged':16,'loss':sum(v for v in losses),'logits':logits_stats,
            'scaled_gradients':gradient_stats(model,torch),'unscaled_gradient_reference':gradient_stats(model,torch,actual_scale),
            'optimizer_updates':0,'training_configuration_changed':False,'model_state':'fresh_D3' if weights is initial_weights else 'after_first_3_replay_updates',
            'limitation':'Smaller combinations change padding/dropout kernel shape; these are attribution probes, never new training variants.'}
        results.append(result);write(ROOT/f'probes/{name}.json',result)
        print(json.dumps({'phase':'probe','name':name,'gradient_finite':result['unscaled_gradient_reference']['finite'],
                         'first_bad_parameter':result['unscaled_gradient_reference']['first_nonfinite_parameter']}),flush=True)
        return result
    full=probe('full-batch-repeat',list(range(16)))
    probe('micro-1-alone',list(range(8)))
    probe('micro-2-alone',list(range(8,16)))
    for i in range(16):probe(f'individual-{i+1:02d}',[i])
    for i in range(0,16,2):probe(f'pair-{i+1:02d}-{i+2:02d}',[i,i+1])
    for i in range(0,16,4):probe(f'quartet-{i+1:02d}-{i+4:02d}',list(range(i,i+4)))
    # No-update numerical controls. They diagnose AMP loss-scale overflow and do
    # not amend any training hyperparameter or adopt a new precision setting.
    probe('fp16-unscaled-backward-control',list(range(16)),scale=1.)
    probe('fp32-same-scaled-loss-control',list(range(16)),amp=False)
    probe('fp16-half-scaled-backward-control',list(range(16)),scale=pre4['scale']/2)
    probe('fresh-D3-same-batch-control',list(range(16)),weights=initial_weights)
    restore_weights(model,pre4['weights'],torch);restore_rng(pre4['rng'],torch)
    write(ROOT/'probes/summary.json',{'probes':results,'all_optimizer_updates':0,'no_candidate_checkpoint_saved':True})
    write(ROOT/'layer11-trace.json',trace)


def main():
    if (ROOT/'diagnostic-started.json').exists():raise RuntimeError('Diagnostic already started; inspect evidence rather than rerun silently.')
    guard()
    p=core.json_read(FT5/'protocol.frozen.json')
    original=core.json_read(FT5/'stopped-manifest.json')
    for name,digest in original['files'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    assert core.sha_file(FT5/'training/corpus.frozen.jsonl')==p['training_corpus_sha256']
    assert ft1.checkpoint_hashes(WORKSPACE/p['starting_checkpoint'])==p['starting_checkpoint_hashes']
    for name,digest in p['pretrained_hashes'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    rows=core.read_records(FT5/'training/corpus.frozen.jsonl')
    indices=core.json_read(FT5/'training/FT5-A.draws.frozen.json')['indices']
    assert len(rows)==198 and len(indices)==960
    write(ROOT/'diagnostic-started.json',{'created_at_utc':core.now(),'scope':'Two bounded four-attempt replays; only first three attempts may update in-memory weights. No checkpoints. No evaluation.',
        'protocol_sha256':core.sha_file(FT5/'protocol.frozen.json'),'corpus_sha256':p['training_corpus_sha256'],
        'D3_sha256':p['starting_adapter_sha256'],'source_sha256':core.sha_file(Path(__file__)),
        'precision_controls':'No optimizer updates. Frozen training hyperparameters/configuration never changed.'})
    first=replay(p,rows,indices,1,probe_after=True)
    second=replay(p,rows,indices,2,probe_after=False)
    for name,digest in original['files'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    write(ROOT/'diagnostic-complete.json',{'complete':True,'repeat_attempt4_nonfinite':[not r['attempts'][3]['gradient_before_clipping']['finite'] for r in (first,second)],
        'in_memory_optimizer_steps_per_replay':[sum(a['optimizer_updated'] for a in r['attempts']) for r in (first,second)],
        'attempt4_and_probe_optimizer_updates':0,'new_checkpoint_saved':False,'FT5_original_artifacts_unchanged':True,
        'DEV60_or_other_eval_opened':False,'no_fix_applied':True})
    print(json.dumps(core.json_read(ROOT/'diagnostic-complete.json')),flush=True)


if __name__=='__main__':main()
