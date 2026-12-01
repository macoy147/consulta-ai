"""Zero-update, fresh-D3 attribution at the original batch/dropout shapes.

Only numeric forensic probes. No data/config change, checkpoint, or evaluation.
"""
import hashlib
import json
import math
from pathlib import Path
import sys
import types

from diagnose import ROOT,FT5,WORKSPACE,HERE,guard,loader,stats,gradient_stats,snapshot_rng,restore_rng,write,number,batch_references
import core
import train as ft1


def main():
    if (ROOT/'context/summary.json').exists():raise RuntimeError('Context probe already complete.')
    guard();p=core.json_read(FT5/'protocol.frozen.json')
    rows=core.read_records(FT5/'training/corpus.frozen.jsonl')
    indices=core.json_read(FT5/'training/FT5-A.draws.frozen.json')['indices']
    torch,device=loader().runtime(p);tok=ft1.tokenizer()
    model=loader().load_model(WORKSPACE/p['starting_checkpoint'],torch,device,training=True);model.train()
    tokens=ft1.tokenized(rows,tok);lengths=[len(t['input_ids']) for t in tokens]
    parameters=[v for v in model.parameters() if v.requires_grad]
    before={n:v.detach().cpu().clone() for n,v in model.named_parameters() if v.requires_grad}
    # Consume the same first-three-attempt forward/backward RNG operations with
    # fixed D3 weights. NO optimizer, scheduler, clipping or weight update exists.
    for attempt in range(3):
        model.zero_grad(set_to_none=True)
        for micro in range(2):
            ids=indices[attempt*16+micro*8:attempt*16+(micro+1)*8]
            inputs,labels=ft1.batch(ids,rows,tokens,tok,torch,device)
            with ft1.cast(torch,device):loss=ft1.losses(model(**inputs).logits,labels,None,torch).sum()/16
            (loss*65536.).backward()
    model.zero_grad(set_to_none=True)
    chosen=indices[48:64];micro_rng=[];trace=[];context={'enabled':False}
    handles=[]
    def observe(module,args,output):
        if not context.get('enabled') or not output.requires_grad:return
        x=args[0].detach().float().clone();phase=context['phase'];micro=context['micro'];scale=context['scale']
        def hook(g):
            with torch.no_grad(),torch.autocast('cuda',enabled=False):
                ref=g.detach().reshape(-1,g.shape[-1]).float().T @ x.reshape(-1,x.shape[-1])
                index=int(ref.abs().argmax());rr=index//ref.shape[1];cc=index%ref.shape[1]
                contributions=[]
                for i in range(g.shape[0]):
                    single=g[i].detach().float().T @ x[i]
                    contributions.append({'within_micro_position':i+1,'reference_scaled_max_coordinate_contribution':number(single[rr,cc]),
                        'reference_scaled_abs_max':float(single.abs().max()),'all_finite':bool(torch.isfinite(single).all())})
                trace.append({'phase':phase,'micro':micro,'scale':scale,'coordinate':[rr,cc],
                    'forward_input_dtype':str(args[0].dtype),'activation_dtype':str(output.dtype),'output_gradient':stats(g,torch),
                    'reference_scaled_weight_gradient':stats(ref,torch),'reference_unscaled_at_coordinate':number(ref[rr,cc]/scale),
                    'reference_fp16_cast_infinity_count':int(torch.isinf(ref.half()).sum()),
                    'per_example_contributions':contributions,'contribution_sum_at_coordinate':sum(r['reference_scaled_max_coordinate_contribution'] for r in contributions)})
            return None
        output.register_hook(hook)
    target=next(module for name,module in model.named_modules() if name.endswith('encoder.layer.11.attention.self.value.lora_A.default'))
    handles.append(target.register_forward_hook(observe))
    full=[]
    for micro in range(2):
        micro_rng.append(snapshot_rng(torch));context.update(enabled=True,phase='original-shaped-full',micro=micro+1,scale=65536.)
        ids=chosen[micro*8:(micro+1)*8];inputs,labels=ft1.batch(ids,rows,tokens,tok,torch,device)
        with ft1.cast(torch,device):logits=model(**inputs).logits;loss=ft1.losses(logits,labels,None,torch).sum()/16
        (loss*65536.).backward()
        full.append({'micro':micro+1,'records':batch_references(ids,rows,lengths),'loss':float(loss.detach()),
            'logits':stats(logits,torch),'accumulated_scaled_gradients':gradient_stats(model,torch)})
    masked=[]
    for micro in range(2):
        ids=chosen[micro*8:(micro+1)*8]
        for local in range(8):
            model.zero_grad(set_to_none=True);restore_rng(micro_rng[micro],torch)
            context.update(phase=f'context-matched-record-{micro*8+local+1}',micro=micro+1,scale=65536.)
            inputs,labels=ft1.batch(ids,rows,tokens,tok,torch,device)
            with ft1.cast(torch,device):
                logits=model(**inputs).logits;losses=ft1.losses(logits,labels,None,torch)
                # Isolate the unchanged per-record contribution, keeping the
                # original full microbatch shape, padding and dropout context.
                loss=losses[local]/16
            (loss*65536.).backward()
            masked.append({'position':micro*8+local+1,'example_id':rows[ids[local]]['example_id'],
                'loss_contribution':float(loss.detach()),'scaled_gradients':gradient_stats(model,torch)})
    # Prove the installed scaler's skip/backoff contract with a single numeric
    # fixture, never the D3 model. A pre-step hook forbids an optimizer call.
    fixture=torch.nn.Parameter(torch.tensor([1.],device=device));optimizer=torch.optim.AdamW([fixture],lr=p['learning_rate'])
    called=[]
    def forbid_step(*args,**kwargs):
        called.append(True);raise RuntimeError('Numeric fixture optimizer must never step.')
    optimizer.register_step_pre_hook(forbid_step)
    scaler=torch.amp.GradScaler('cuda',enabled=True)
    original=fixture.detach().clone();value=fixture*torch.tensor([float('inf')],device=device)
    scaler.scale(value.sum()).backward();scaler.unscale_(optimizer)
    scale_before=scaler.get_scale();scaler.step(optimizer);scaler.update();scale_after=scaler.get_scale()
    assert not called and torch.equal(original,fixture) and scale_after==scale_before*.5
    for n,v in model.named_parameters():
        if v.requires_grad:assert torch.equal(v.detach().cpu(),before[n]),n
    result={'model_state':'Fresh D3, all weights unchanged; first three batches replay RNG without optimizer updates.',
        'same_frozen_draws_1_through_4':True,'all_optimizer_updates':0,'full_microbatches':full,
        'context_matched_individual_loss_contributions':masked,'reference_trace':trace,
        'scaler_numeric_contract':{'D3_model_used':False,'optimizer_step_calls':len(called),'parameter_unchanged':True,
            'loss_scale_before':scale_before,'loss_scale_after':scale_after,'existing_backoff_factor':.5,
            'meaning':'Installed GradScaler skips a flagged-inf update and reduces scale. This is a numeric fixture, not an applied FT5 fix.'},
        'no_fix_applied':True,'no_candidate_or_model_checkpoint_saved':True}
    write(ROOT/'context/summary.json',result)
    print(json.dumps({'context_probe_complete':True,'zero_optimizer_updates':True,
        'full_batch_nonfinite':not full[-1]['accumulated_scaled_gradients']['finite'],
        'context_matched_individuals_nonfinite':[r['example_id'] for r in masked if not r['scaled_gradients']['finite']],
        'scaler_contract':result['scaler_numeric_contract']}),flush=True)


if __name__=='__main__':main()
