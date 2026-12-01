"""FT-1 offline training/development only. There is deliberately no final-test command."""
import argparse
import contextlib
import gc
import importlib.metadata
import json
import math
from pathlib import Path
import platform
import random
import sys
import time

import core
import data


def runtime():
    import numpy as np
    import torch
    random.seed(core.SEED); np.random.seed(core.SEED); torch.manual_seed(core.SEED)
    if torch.cuda.is_available(): torch.cuda.manual_seed_all(core.SEED)
    torch.set_num_threads(4)
    torch.backends.cudnn.benchmark = False
    torch.backends.cudnn.deterministic = True
    torch.use_deterministic_algorithms(True, warn_only=True)
    return torch, torch.device('cuda' if torch.cuda.is_available() else 'cpu')


def environment(torch, device):
    return {'python': platform.python_version(), 'device': str(device),
            'gpu': torch.cuda.get_device_name(0) if device.type == 'cuda' else None,
            'cuda_runtime': torch.version.cuda,
            'packages': {p: importlib.metadata.version(p) for p in
                         ('torch', 'transformers', 'peft', 'accelerate', 'tokenizers', 'safetensors', 'numpy', 'huggingface-hub', 'sentencepiece')},
            'determinism': 'Fixed seeds, deterministic algorithms warn_only=True; CUDA bitwise replay not guaranteed.'}


def tokenizer():
    from transformers import AutoTokenizer
    return AutoTokenizer.from_pretrained(str(core.WORKSPACE/'.tmp/priority-model-experiment/pretrained'),
                                         local_files_only=True, token=False, use_fast=True)


def model_new(torch, device):
    from transformers import AutoModelForSequenceClassification
    from peft import LoraConfig, TaskType, get_peft_model
    base = AutoModelForSequenceClassification.from_pretrained(
        str(core.WORKSPACE/'.tmp/priority-model-experiment/pretrained'), local_files_only=True,
        token=False, use_safetensors=True, num_labels=3, id2label=dict(enumerate(core.NAMES)),
        label2id={name: i for i, name in enumerate(core.NAMES)}, attn_implementation='sdpa')
    model = get_peft_model(base, LoraConfig(task_type=TaskType.SEQ_CLS, r=8, lora_alpha=16,
        lora_dropout=.1, target_modules=['query', 'value'], modules_to_save=['classifier'], bias='none'))
    model.gradient_checkpointing_enable(gradient_checkpointing_kwargs={'use_reentrant': False})
    return model.to(device)


def cast(torch, device):
    return torch.amp.autocast('cuda', dtype=torch.float16) if device.type == 'cuda' else contextlib.nullcontext()


def losses(logits, labels, weights, torch):
    result = torch.nn.functional.cross_entropy(logits.float(), labels, reduction='none')
    return result if weights is None else result * weights[labels]


def tokenized(rows, tok):
    result = tok([core.input_text(row) for row in rows], max_length=256, truncation=True, padding=False)
    return [{key: value[i] for key, value in result.items()} for i in range(len(rows))]


def batch(indices, rows, tokens, tok, torch, device):
    values = tok.pad([tokens[i] for i in indices], padding=True, pad_to_multiple_of=8, return_tensors='pt')
    return {k: v.to(device) for k, v in values.items()}, torch.tensor([core.LABELS[rows[i]['priority']] for i in indices], device=device)


def evaluate_development(model, rows, tokens, lengths, tok, torch, device, prefix):
    """Only the passed Stanford-validation/local-development rows; no test loading."""
    model.eval(); decisions, predictions = [], []
    with torch.inference_mode():
        for start in range(0, len(rows), 8):
            indices = list(range(start, min(start+8, len(rows))))
            inputs, _ = batch(indices, rows, tokens, tok, torch, device)
            with cast(torch, device): logits = model(**inputs).logits
            if not torch.isfinite(logits).all(): raise core.ContractError('Nonfinite development logits.')
            probs = logits.float().softmax(-1).cpu().tolist()
            for i, scores in zip(indices, probs):
                choice = max(range(3), key=lambda c: scores[c]); decisions.append(choice)
                predictions.append({'example_id': rows[i]['example_id'], 'text_sha256': rows[i]['text_sha256'],
                    'true_label': rows[i]['priority'], 'predicted_label': core.NAMES[choice],
                    'probabilities': dict(zip(core.NAMES, scores)), 'token_count': lengths[i], 'truncated': lengths[i] > 256})
    metrics = core.metrics([core.LABELS[row['priority']] for row in rows], decisions)
    metrics['truncated_records'] = sum(value > 256 for value in lengths)
    core.write_json(Path(str(prefix)+'.metrics.json'), metrics, exclusive=True)
    core.write_jsonl(Path(str(prefix)+'.predictions.jsonl'), predictions)
    core.write_json(Path(str(prefix)+'.confusion-matrix.json'), {'matrix': metrics['confusion_matrix'], **metrics['confusion_matrix_axes']}, exclusive=True)
    return metrics


def checkpoint_hashes(path):
    return {p.name: core.sha_file(p) for p in sorted(path.iterdir()) if p.is_file() and p.name != 'hashes.json'}


def smoke():
    """Mechanical token tensors only: no corpus concerns or fabricated C examples."""
    result_path = core.ROOT/'smoke/result.json'
    if result_path.exists(): raise core.ContractError('Completed smoke already exists.')
    reference = core.verify_reference(); core.validate_runtime(reference)
    results = {}
    for variant in ('A', 'B'):
        torch, device = runtime(); tok = tokenizer()
        assert tok('', add_special_tokens=True)['input_ids']
        model = model_new(torch, device)
        labels = torch.tensor([0, 0, 0, 1, 1, 2], device=device)
        # Arbitrary token IDs verify tensor plumbing, never a text/label research dataset.
        ids = torch.arange(6*32, device=device).reshape(6, 32) % 97 + 4
        inputs = {'input_ids': ids, 'attention_mask': torch.ones_like(ids)}
        weights = torch.tensor(core.weights_from_counts({'low': 3, 'moderate': 2, 'high': 1}), device=device) if variant == 'B' else None
        params = [p for p in model.parameters() if p.requires_grad]
        before = [p.detach().cpu().clone() for p in params]
        optimizer = torch.optim.AdamW(params, lr=2e-4, weight_decay=.01)
        scaler = torch.amp.GradScaler('cuda', enabled=device.type == 'cuda')
        model.train(); loss_values=[]
        for _ in range(3):
            optimizer.zero_grad(set_to_none=True)
            with cast(torch, device): value = losses(model(**inputs).logits, labels, weights, torch).mean()
            if not torch.isfinite(value): raise core.ContractError('Smoke loss is nonfinite.')
            scaler.scale(value).backward(); scaler.unscale_(optimizer)
            torch.nn.utils.clip_grad_norm_(params, 1.); scaler.step(optimizer); scaler.update()
            loss_values.append(value.item())
        changed = any(not torch.equal(a, p.detach().cpu()) for a,p in zip(before, params))
        if not changed: raise core.ContractError('Smoke made no trainable parameter update.')
        out = core.ROOT/'smoke'/variant/'checkpoint'
        model.save_pretrained(str(out), safe_serialization=True); tok.save_pretrained(str(out))
        core.write_json(out/'hashes.json', checkpoint_hashes(out), exclusive=True)
        model.eval()
        with torch.inference_mode(), cast(torch, device): before_logits = model(**inputs).logits.float().cpu()
        del model, optimizer, params, before; gc.collect()
        if device.type == 'cuda': torch.cuda.empty_cache()
        from peft import PeftModel
        fresh = model_new(torch, device)
        # Unload the new untrained adapter before loading the smoke adapter/head.
        base = fresh.unload(); del fresh
        reloaded = PeftModel.from_pretrained(base, str(out), local_files_only=True, is_trainable=False).to(device)
        reloaded.eval()
        with torch.inference_mode(), cast(torch, device): after_logits = reloaded(**inputs).logits.float().cpu()
        if not torch.allclose(before_logits, after_logits, atol=.01, rtol=.01):
            raise core.ContractError('Smoke checkpoint reload differs.')
        decisions=after_logits.argmax(-1).tolist()
        results[variant]={'passed': True, 'parameter_update': changed, 'checkpoint_reload_matched': True,
            'losses': loss_values, 'mechanical_metrics': core.metrics(labels.cpu().tolist(), decisions),
            'environment': environment(torch, device)}
        del reloaded, base, inputs, ids, labels, weights, scaler; gc.collect()
        if device.type == 'cuda': torch.cuda.empty_cache()
    core.verify_reference()
    result={'passed': True, 'variants': results, 'scope': 'Mechanical token tensors, no concern corpus, no quality evidence, no C examples.',
            'full_training_starts_fresh': True, 'final_evaluation_performed': False}
    core.write_json(result_path, result, exclusive=True)
    print(json.dumps({'smoke_passed': True, 'variants': list(results), 'device': results['A']['environment']['device']}), flush=True)


def initialize(public_path):
    manifest = core.json_read(public_path); core.verify_artifacts(manifest)
    if not manifest['training_ready'] or manifest['pilot_records'] != 60:
        raise core.ContractError('Register the protected 60 pilot texts before full training.')
    if core.sha_file(manifest['pilot_text_path']) != manifest['pilot_text_sha256']:
        raise core.ContractError('Protected pilot text changed.')
    if not core.json_read(core.ROOT/'smoke/result.json')['passed']:
        raise core.ContractError('A/B mechanical smoke must pass first.')
    reference=core.verify_reference(); core.validate_runtime(reference)
    result={'settings': core.SETTINGS, 'public_manifest_path': str(Path(public_path).resolve()),
        'public_manifest_sha256': core.sha_file(public_path), 'class_weights_B_C': manifest['class_weights_B_and_C'],
        'source_hashes': {p.name: core.sha_file(p) for p in (core.HERE/'core.py', core.HERE/'data.py', core.HERE/'train.py')},
        'frozen_reference_sha256': core.REFERENCE_SHA, 'created_at_utc': core.now(),
        'local_development_pending': True, 'C_pending_supplied_verified_synthetic': True,
        'future_final_evaluation_prohibited': True}
    core.write_json(core.ROOT/'training-manifest.json', result, exclusive=True)
    print(json.dumps(result, indent=2), flush=True)


def load_plan():
    plan=core.json_read(core.ROOT/'training-manifest.json')
    if plan['settings'] != json.loads(json.dumps(core.SETTINGS)):
        raise core.ContractError('FT-1 fixed settings changed.')
    for name, digest in plan['source_hashes'].items():
        if core.sha_file(core.HERE/name) != digest: raise core.ContractError('Frozen FT-1 execution code changed.')
    path=Path(plan['public_manifest_path'])
    if core.sha_file(path) != plan['public_manifest_sha256']: raise core.ContractError('Frozen public manifest changed.')
    public=core.json_read(path); core.verify_artifacts(public)
    for name, digest in public['source_hashes'].items():
        if core.sha_file(core.WORKSPACE/name)!=digest: raise core.ContractError('Frozen source cohort changed.')
    if core.sha_file(public['pilot_text_path']) != public['pilot_text_sha256']: raise core.ContractError('Pilot protection changed.')
    core.validate_runtime(core.verify_reference())
    return plan, public


def register_synthetic(path):
    plan, public=load_plan()
    if list(core.ROOT.glob('runs/*/development-epoch-*.metrics.json')):
        raise core.ContractError('Synthetic quantity must freeze before inspecting local-development scores.')
    if (core.ROOT/'input/synthetic-manifest.json').exists(): raise core.ContractError('C input already frozen.')
    before=core.sha_file(path)
    pilot=core.annotation_texts(public['pilot_text_path'], expected=60)
    rows=data.accepted_synthetic(path, public, pilot)
    if core.sha_file(path) != before: raise core.ContractError('Synthetic input changed while reading.')
    output=core.ROOT/'input/synthetic.accepted.jsonl'; core.write_jsonl(output, rows)
    result={'input_sha256': before, 'artifact': str(output.relative_to(core.ROOT)), 'sha256': core.sha_file(output),
        'records': len(rows), 'classes': core.distribution(rows), 'rubric': core.RUBRIC,
        'class_weights': plan['class_weights_B_C'], 'class_weights_source': 'canonical public training only, same as B',
        'actual_quantity_frozen_before_local_scores': True, 'human_claims_are_attestations_not_proof': True}
    core.write_json(core.ROOT/'input/synthetic-manifest.json', result, exclusive=True)
    print(json.dumps(result, indent=2))


def train(variant):
    plan, public=load_plan()
    train_rows=core.read_records(core.ROOT/public['train_artifact'])
    if variant == 'C':
        extra=core.json_read(core.ROOT/'input/synthetic-manifest.json')
        path=core.ROOT/extra['artifact']
        if core.sha_file(path) != extra['sha256']: raise core.ContractError('Frozen C input differs.')
        train_rows += core.read_records(path)
    val_rows=core.read_records(core.ROOT/public['validation_artifact'])
    output=core.ROOT/'runs'/variant
    if (output/'started.json').exists(): raise core.ContractError('Variant already started; no accidental rerun/resume.')
    core.write_json(output/'started.json', {'variant':variant,'created_at_utc':core.now(),
        'training_manifest_sha256':core.sha_file(core.ROOT/'training-manifest.json')}, exclusive=True)
    torch,device=runtime(); tok=tokenizer(); model=model_new(torch,device)
    params=[p for p in model.parameters() if p.requires_grad]
    optimizer=torch.optim.AdamW(params, lr=2e-4, weight_decay=.01)
    from transformers import get_linear_schedule_with_warmup
    micro_steps=math.ceil(len(train_rows)/8); total_steps=math.ceil(micro_steps/2)*4
    scheduler=get_linear_schedule_with_warmup(optimizer, int(.1*total_steps),total_steps)
    scaler=torch.amp.GradScaler('cuda',enabled=device.type=='cuda')
    weights=torch.tensor(plan['class_weights_B_C'],dtype=torch.float32,device=device) if variant in ('B','C') else None
    tokens=tokenized(train_rows,tok); val_tokens=tokenized(val_rows,tok)
    val_lengths=[len(ids) for ids in tok([r['concern_text'] for r in val_rows],truncation=False,verbose=False)['input_ids']]
    lengths=[len(ids) for ids in tok([r['concern_text'] for r in train_rows],truncation=False,verbose=False)['input_ids']]
    sorted_lengths=sorted(lengths)
    def quantile(q):
        p=(len(sorted_lengths)-1)*q; a=int(p); b=min(a+1,len(sorted_lengths)-1)
        return sorted_lengths[a]+(sorted_lengths[b]-sorted_lengths[a])*(p-a)
    core.write_json(output/'run-manifest.json', {'variant':variant,'settings':core.SETTINGS,'environment':environment(torch,device),
        'train_records':len(train_rows),'class_distribution':core.distribution(train_rows),
        'class_weights':plan['class_weights_B_C'] if variant in ('B','C') else None,
        'weights_from': 'real canonical public training only', 'sampling':'uniform seeded shuffle, no resampling',
        'trainable_parameters':sum(p.numel() for p in params),'total_parameters':sum(p.numel() for p in model.parameters()),
        'training_manifest_sha256':core.sha_file(core.ROOT/'training-manifest.json'),
        'token_lengths':{'median':quantile(.5),'p90':quantile(.9),'p95':quantile(.95),'p99':quantile(.99),'maximum':max(lengths),
                        'truncated_at_256':sum(n>256 for n in lengths)},
        'test_or_upenn_inference':False,'selection_pending_frozen_local_development':True},exclusive=True)
    history=[]; skipped=0; attempts=0; start_all=time.perf_counter()
    for epoch in range(1,5):
        order=list(range(len(train_rows)));random.Random(core.SEED+epoch).shuffle(order)
        model.train();optimizer.zero_grad(set_to_none=True);loss_sum=0.;start_epoch=time.perf_counter()
        for micro,start in enumerate(range(0,len(order),8)):
            indices=order[start:start+8]; inputs,labels=batch(indices,train_rows,tokens,tok,torch,device)
            denominator=min(16,len(order)-(micro//2)*16)
            with cast(torch,device):
                per=losses(model(**inputs).logits,labels,weights,torch);value=per.sum()/denominator
            if not torch.isfinite(value): raise core.ContractError('Nonfinite training loss.')
            scaler.scale(value).backward();loss_sum+=per.detach().sum().item()
            if (micro+1)%2==0 or micro+1==micro_steps:
                scaler.unscale_(optimizer);torch.nn.utils.clip_grad_norm_(params,1.)
                old=scaler.get_scale();scaler.step(optimizer);scaler.update();attempts+=1
                if scaler.get_scale()>=old:scheduler.step()
                else:skipped+=1
                optimizer.zero_grad(set_to_none=True)
            if (micro+1)%100==0:
                progress={'variant':variant,'epoch':epoch,'micro_batch':micro+1,'micro_batches':micro_steps,
                    'loss':loss_sum/(start+len(indices)),'elapsed_epoch_seconds':time.perf_counter()-start_epoch,
                    'attempted_optimizer_steps':attempts,'amp_skipped_updates':skipped}
                core.write_json(output/'progress.json',progress);print(json.dumps(progress),flush=True)
        checkpoint=output/f'epoch-{epoch}'
        model.save_pretrained(str(checkpoint),safe_serialization=True);tok.save_pretrained(str(checkpoint))
        torch.save({'optimizer':optimizer.state_dict(),'scheduler':scheduler.state_dict(),'scaler':scaler.state_dict(),
            'torch_rng':torch.get_rng_state(),'cuda_rng':torch.cuda.get_rng_state_all() if device.type=='cuda' else [],
            'epoch':epoch,'attempts':attempts,'skipped':skipped},checkpoint/'training-state.pt')
        core.write_json(checkpoint/'hashes.json',checkpoint_hashes(checkpoint),exclusive=True)
        val=evaluate_development(model,val_rows,val_tokens,val_lengths,tok,torch,device,output/f'validation-epoch-{epoch}')
        item={'epoch':epoch,'mean_training_loss':loss_sum/len(train_rows),'stanford_validation':val,
            'checkpoint':str(checkpoint.relative_to(core.ROOT)),'checkpoint_hashes':core.json_read(checkpoint/'hashes.json'),
            'attempted_optimizer_steps':attempts,'optimizer_updates':attempts-skipped,'amp_skipped_updates':skipped,
            'elapsed_epoch_seconds':time.perf_counter()-start_epoch}
        history.append(item);core.write_json(output/'history.json',history)
        print(json.dumps({'variant':variant,'epoch':epoch,'validation_macro_f1':val['macro_f1'],
                         'local_selection':'waiting for frozen adjudicated v2.1 pilot'}),flush=True)
    core.verify_reference()
    core.write_json(output/'complete.json', {'variant':variant,'completed_epochs':4,'elapsed_seconds':time.perf_counter()-start_all,
        'all_epoch_checkpoints_saved':True,'selected_model':None,'final_evaluation_performed':False},exclusive=True)


def freeze_development(path, review_path):
    _,public=load_plan();rows=core.annotation_texts(path,expected=60);review=core.json_read(review_path)
    if review.get('dataset_sha256') != core.sha_file(path) or review.get('rubric_version') != core.RUBRIC:
        raise core.ContractError('Review must bind exact v2.1 human development labels.')
    flags=('labels_human_supplied','adjudication_complete','labelers_blinded_to_model_predictions','development_only_not_training_or_final')
    if any(review.get(f) is not True for f in flags) or not review.get('reviewer_alias'):
        raise core.ContractError('Development adjudication/review is incomplete.')
    pilot={r['example_id']:r['concern_text'] for r in core.annotation_texts(public['pilot_text_path'],expected=60)}
    if {r['example_id'] for r in rows}!=set(pilot):raise core.ContractError('Development IDs differ from protected pilot.')
    for row in rows:
        if core.input_text(row)!=pilot[row['example_id']] or row.get('rubric_version')!=core.RUBRIC:
            raise core.ContractError('Development text or rubric differs from protected pilot.')
        a=row.get('human_priority');b=row.get('second_label');gold=row.get('adjudicated_label')
        if a not in core.LABELS or b and b not in core.LABELS or gold and gold not in core.LABELS:
            raise core.ContractError('Only Low/Moderate/High human development labels.')
        if b and a!=b and not gold:raise core.ContractError('Disagreement requires human adjudication.')
        if not row.get('rationale'):raise core.ContractError('Human rationale required.')
        row.update(priority=gold or a,label_id=core.LABELS[gold or a],text_sha256=core.text_sha(core.input_text(row)))
    target=core.ROOT/'input/development.frozen.jsonl';core.write_jsonl(target,rows)
    core.write_json(core.ROOT/'input/development-manifest.json',{'artifact':str(target.relative_to(core.ROOT)),
        'sha256':core.sha_file(target),'review_sha256':core.sha_file(review_path),'source_sha256':core.sha_file(path),
        'records':60,'classes':core.distribution(rows),'rubric':core.RUBRIC,'development_only':True},exclusive=True)


def score_local(variant):
    load_plan()
    if not (core.ROOT/'input/synthetic-manifest.json').exists():
        raise core.ContractError('Freeze C data quantity before inspecting local-development candidate scores.')
    frozen=core.json_read(core.ROOT/'input/development-manifest.json');path=core.ROOT/frozen['artifact']
    if core.sha_file(path)!=frozen['sha256']:raise core.ContractError('Frozen local development changed.')
    rows=core.read_records(path);history=core.json_read(core.ROOT/'runs'/variant/'history.json')
    if len(history)!=4:raise core.ContractError('Score only a completed four-epoch variant.')
    torch,device=runtime();tok=tokenizer();tokens=tokenized(rows,tok)
    lengths=[len(ids) for ids in tok([r['concern_text'] for r in rows],truncation=False,verbose=False)['input_ids']]
    from peft import PeftModel
    for item in history:
        checkpoint=core.ROOT/item['checkpoint']
        if checkpoint_hashes(checkpoint)!=item['checkpoint_hashes']:raise core.ContractError('Candidate checkpoint changed.')
        prefix=core.ROOT/'runs'/variant/f"development-epoch-{item['epoch']}"
        if Path(str(prefix)+'.metrics.json').exists():raise core.ContractError('Local scoring already started/completed; no repeated scoring.')
        fresh=model_new(torch,device);base=fresh.unload();del fresh
        model=PeftModel.from_pretrained(base,str(checkpoint),local_files_only=True,is_trainable=False).to(device)
        metrics=evaluate_development(model,rows,tokens,lengths,tok,torch,device,prefix)
        core.write_json(Path(str(prefix)+'.binding.json'),{'development_sha256':frozen['sha256'],
                        'adapter_sha256':item['checkpoint_hashes']['adapter_model.safetensors']},exclusive=True)
        del model,base;gc.collect()
        if device.type=='cuda':torch.cuda.empty_cache()
        print(json.dumps({'variant':variant,'epoch':item['epoch'],'local_macro_f1':metrics['macro_f1']}),flush=True)


def select():
    load_plan();development=core.json_read(core.ROOT/'input/development-manifest.json')
    if core.sha_file(core.ROOT/development['artifact'])!=development['sha256']:raise core.ContractError('Development frozen artifact changed.')
    candidates=[]
    for variant in ('A','B','C'):
        if core.json_read(core.ROOT/'runs'/variant/'complete.json')['completed_epochs']!=4:
            raise core.ContractError('Exactly A/B/C must complete before selection.')
        for item in core.json_read(core.ROOT/'runs'/variant/'history.json'):
            prefix=core.ROOT/'runs'/variant/f"development-epoch-{item['epoch']}"
            binding=core.json_read(Path(str(prefix)+'.binding.json'))
            if binding['development_sha256']!=development['sha256']:raise core.ContractError('Candidate scored on different development version.')
            if checkpoint_hashes(core.ROOT/item['checkpoint'])!=item['checkpoint_hashes']:raise core.ContractError('Candidate checkpoint changed.')
            candidates.append({**item,'variant':variant,'local_development':core.json_read(Path(str(prefix)+'.metrics.json'))})
    chosen=core.choose_candidate(candidates)
    core.write_json(core.ROOT/'selected-model.json',{'selected':chosen,'selection_order':core.SETTINGS['selection_order'],
        'development_sha256':development['sha256'],'candidates':candidates,'created_at_utc':core.now(),
        'test_or_upenn_or_future_final_used':False,'final_evaluation_performed':False},exclusive=True)
    print(json.dumps({'selected_variant':chosen['variant'],'epoch':chosen['epoch']},indent=2))


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    sub=parser.add_subparsers(dest='phase',required=True)
    sub.add_parser('smoke')
    initialize_parser=sub.add_parser('initialize');initialize_parser.add_argument('--public-manifest',type=Path,required=True)
    training=sub.add_parser('train');training.add_argument('--variant',choices=('A','B','C'),required=True)
    synthetic=sub.add_parser('register-synthetic');synthetic.add_argument('--input',type=Path,required=True)
    dev=sub.add_parser('freeze-development');dev.add_argument('--input',type=Path,required=True);dev.add_argument('--review',type=Path,required=True)
    score=sub.add_parser('score-development');score.add_argument('--variant',choices=('A','B','C'),required=True)
    sub.add_parser('select')
    args=parser.parse_args();core.offline_guard()
    try:
        if args.phase=='smoke':smoke()
        elif args.phase=='initialize':initialize(args.public_manifest)
        elif args.phase=='train':train(args.variant)
        elif args.phase=='register-synthetic':register_synthetic(args.input)
        elif args.phase=='freeze-development':freeze_development(args.input,args.review)
        elif args.phase=='score-development':score_local(args.variant)
        elif args.phase=='select':select()
    except Exception as error:
        failure=core.ROOT/'failures'/f"{args.phase}-{time.time_ns()}.json"
        core.write_json(failure,{'phase':args.phase,'type':type(error).__name__,'message':str(error),'created_at_utc':core.now()},exclusive=True)
        raise


if __name__=='__main__':main()
