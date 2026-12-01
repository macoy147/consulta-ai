"""Isolated, fixed FT-3 G/H continuation. No test, UPenn or application command."""
from collections import Counter, defaultdict
import gc
import importlib.util
import json
import os
from pathlib import Path
import random
import sys
import time

HERE = Path(__file__).resolve().parent
WORKSPACE = HERE.parents[3]
ROOT = WORKSPACE / '.tmp/priority-model-v2/ft-3'
sys.path.insert(0, str(HERE.parent / 'ft-1'))
import core
import train as ft1

D3_SHA = 'f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8'
DEV_SHA = '8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d'
PROBABILITIES = {'G': [1/3, 1/3, 1/3], 'H': [.30, .30, .40]}
SELECTION_ORDER = ['DEV60_macro_f1', 'DEV60_high_recall', 'DEV60_moderate_recall',
                   'DEV60_balanced_accuracy', 'Stanford_validation_macro_f1',
                   'simpler_G_before_H', 'earlier_epoch']


def guard():
    """Same offline/app boundary as FT-2, with FT-3-only workspace writes."""
    temp = ROOT / 'runtime-temp'
    temp.mkdir(exist_ok=True)
    os.environ.update(HF_HUB_OFFLINE='1', TRANSFORMERS_OFFLINE='1',
        HF_HUB_DISABLE_IMPLICIT_TOKEN='1', HF_HUB_DISABLE_TELEMETRY='1',
        DO_NOT_TRACK='1', TOKENIZERS_PARALLELISM='false', PYTHONDONTWRITEBYTECODE='1',
        HF_HOME=str(ROOT/'cache/huggingface'), TORCH_HOME=str(ROOT/'cache/torch'),
        CUBLAS_WORKSPACE_CONFIG=':4096:8', TMP=str(temp), TEMP=str(temp), TMPDIR=str(temp))
    protected = tuple((WORKSPACE/n).resolve() for n in
                      ('app', 'bootstrap', 'config', 'database', 'resources', 'routes', 'storage'))
    def writing(value):
        if not isinstance(value, (str, bytes, os.PathLike)):
            return
        path = Path(os.fsdecode(value)).resolve()
        if path.is_relative_to(WORKSPACE) and not path.is_relative_to(ROOT):
            raise RuntimeError('FT-3 write outside isolated output prohibited.')
    def audit(event, args):
        if event in ('socket.connect', 'sqlite3.connect'):
            raise RuntimeError('No network/database connections in FT-3.')
        if event == 'open' and isinstance(args[0], (str, bytes, os.PathLike)):
            path = Path(os.fsdecode(args[0])).resolve()
            if path.name.startswith('.env') or any(path.is_relative_to(p) for p in protected):
                raise RuntimeError('Application/private inputs prohibited.')
            mode, flags = args[1], args[2]
            if (isinstance(mode, str) and any(c in mode for c in 'wax+')) or flags & (
                    os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND):
                writing(path)
        if event in ('os.remove', 'os.rmdir', 'os.mkdir', 'os.chmod'):
            writing(args[0])
        if event in ('os.rename', 'os.replace'):
            writing(args[0]); writing(args[1])
    sys.addaudithook(audit)


def loader():
    """Reuse the unchanged FT-2 loader, including its exact saved-tensor check."""
    spec = importlib.util.spec_from_file_location('ft2_frozen_loader', HERE.parent/'ft-2/experiment.py')
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def plan():
    seal = core.json_read(ROOT/'freeze-seal.json')
    for name, digest in seal['files'].items():
        if core.sha_file(WORKSPACE/name) != digest:
            raise RuntimeError('FT-3 frozen source/protocol/corpus changed: '+name)
    p = core.json_read(ROOT/'frozen-protocol.json')
    checkpoint = WORKSPACE/p['starting_checkpoint']
    assert ft1.checkpoint_hashes(checkpoint) == p['starting_checkpoint_hashes']
    assert p['starting_checkpoint_hashes']['adapter_model.safetensors'] == D3_SHA
    assert core.sha_file(core.ROOT/'input/development.frozen.jsonl') == DEV_SHA
    ft1.load_plan()
    return p


def draw_indices(rows, probabilities, seed, draws):
    """Common inverse-CDF class draw, then uniform within class; no source draw."""
    if len(probabilities) != 3 or abs(sum(probabilities)-1) > 1e-12:
        raise ValueError('Exactly three class probabilities summing to one required.')
    pools = defaultdict(list)
    for i, row in enumerate(rows):
        pools[core.LABELS[row['priority']]].append(i)
    if any(not pools[c] for c in range(3)):
        raise ValueError('Every class requires training records.')
    rng = random.Random(seed)
    result = []
    for _ in range(draws):
        value = rng.random()
        label = 0 if value < probabilities[0] else (1 if value < sum(probabilities[:2]) else 2)
        result.append(rng.choice(pools[label]))
    return result


def selection_key(candidate):
    m = candidate['development']
    return (m['macro_f1'], m['per_class']['High']['recall'],
            m['per_class']['Moderate']['recall'], m['balanced_accuracy'],
            candidate['Stanford_validation']['macro_f1'],
            -('G', 'H').index(candidate['variant']), -candidate['epoch'])


def train_variant(variant):
    p = plan()
    output = ROOT/'runs'/variant
    if output.exists():
        raise RuntimeError('FT-3 variant already started; no automatic restart.')
    output.mkdir(parents=True)
    core.write_json(output/'started.json', {'created_at_utc':core.now(), 'variant':variant,
        'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json')}, exclusive=True)
    rows = core.read_records(ROOT/'training/corpus.frozen.jsonl')
    schedule = core.json_read(ROOT/f'training/{variant}.draws.frozen.json')
    indices = draw_indices(rows, p['variants'][variant]['class_probabilities'], p['seed'], 5760)
    assert indices == schedule['indices']
    torch, device = loader().runtime(p)
    tok = ft1.tokenizer()
    model = loader().load_model(WORKSPACE/p['starting_checkpoint'], torch, device, training=True)
    parameters = [v for v in model.parameters() if v.requires_grad]
    names = [n for n,v in model.named_parameters() if v.requires_grad]
    assert len(names) == 52 and all('lora_' in n or 'classifier.modules_to_save' in n for n in names)
    assert model.config.num_labels == 3 and model.config.id2label == dict(enumerate(core.NAMES))
    assert set(model.peft_config['default'].target_modules) == {'query', 'value'}
    cfg = model.peft_config['default']
    assert (cfg.r, cfg.lora_alpha, cfg.lora_dropout) == (8, 16, .1)
    tokens = ft1.tokenized(rows, tok)
    lengths = [len(v) for v in tok([r['concern_text'] for r in rows], truncation=False, verbose=False)['input_ids']]
    optimizer = torch.optim.AdamW(parameters, lr=p['learning_rate'], weight_decay=p['weight_decay'])
    from transformers import get_linear_schedule_with_warmup
    scheduler = get_linear_schedule_with_warmup(optimizer, p['warmup_attempts'], p['total_optimizer_attempts'])
    scaler = torch.amp.GradScaler('cuda', enabled=device.type == 'cuda')
    core.write_json(output/'run-manifest.json', {'variant':variant, 'settings':p,
        'environment':ft1.environment(torch,device), 'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json'),
        'starting_all_52_adapter_classifier_tensors_exact':True, 'trainable_parameter_names':names,
        'trainable_parameters':sum(v.numel() for v in parameters),
        'training_unique_records':len(rows), 'training_classes':core.distribution(rows),
        'training_sources':dict(Counter(r['ft3_source'] for r in rows)),
        'token_length_max':max(lengths), 'truncated_at_256':sum(n>256 for n in lengths),
        'from_scratch':False, 'random_new_adapter_or_head_used_for_training':False}, exclusive=True)
    history = []; draws = []; attempt_log = []
    attempts = skips = 0
    start = time.perf_counter()
    for epoch in range(1, p['epochs']+1):
        sources = Counter(); classes = Counter(); loss_sum = 0.
        model.train(); optimizer.zero_grad(set_to_none=True)
        for step in range(p['optimizer_attempts_per_epoch']):
            offset = ((epoch-1)*p['optimizer_attempts_per_epoch']+step)*16
            for micro in range(2):
                ids = indices[offset+micro*8:offset+(micro+1)*8]
                for i in ids:
                    row = rows[i]; sources[row['ft3_source']] += 1; classes[row['priority']] += 1
                    draws.append({'draw':len(draws)+1, 'epoch':epoch, 'attempt':step+1,
                        'example_id':row['example_id'], 'text_sha256':row['text_sha256'],
                        'source':row['ft3_source'], 'priority':row['priority']})
                inputs, labels = ft1.batch(ids, rows, tokens, tok, torch, device)
                with ft1.cast(torch,device):
                    loss = ft1.losses(model(**inputs).logits, labels, None, torch).sum()/16
                if not torch.isfinite(loss):
                    raise RuntimeError('Nonfinite FT-3 loss.')
                scaler.scale(loss).backward(); loss_sum += loss.detach().item()
            scaler.unscale_(optimizer)
            norm = torch.nn.utils.clip_grad_norm_(parameters,p['gradient_clip'])
            old = scaler.get_scale(); lr = optimizer.param_groups[0]['lr']
            scaler.step(optimizer); scaler.update(); attempts += 1
            skipped = scaler.get_scale() < old
            if skipped: skips += 1
            else: scheduler.step()
            attempt_log.append({'attempt':attempts, 'epoch':epoch, 'learning_rate_used':lr,
                'scaler_before':old, 'scaler_after':scaler.get_scale(), 'AMP_skipped':skipped,
                'gradient_norm':float(norm) if torch.isfinite(norm) else None})
            optimizer.zero_grad(set_to_none=True)
            if (step+1)%30 == 0:
                progress = {'variant':variant,'epoch':epoch,'attempt_in_epoch':step+1,
                    'mean_loss':loss_sum/(step+1),'elapsed_seconds':time.perf_counter()-start,'AMP_skips':skips}
                core.write_json(output/'progress.json',progress)
                print(json.dumps(progress),flush=True)
        ckpt = output/f'epoch-{epoch}'
        model.save_pretrained(str(ckpt),safe_serialization=True); tok.save_pretrained(str(ckpt))
        import numpy as np
        torch.save({'optimizer':optimizer.state_dict(),'scheduler':scheduler.state_dict(),
            'scaler':scaler.state_dict(),'python_rng':random.getstate(),'numpy_rng':np.random.get_state(),
            'torch_rng':torch.get_rng_state(),
            'cuda_rng':torch.cuda.get_rng_state_all() if device.type=='cuda' else [],
            'sampling_seed':p['seed'],'sampling_draw_offset':epoch*1920,'epoch':epoch,
            'optimizer_attempts':attempts,'successful_updates':attempts-skips,'AMP_skips':skips},ckpt/'training-state.pt')
        hashes = ft1.checkpoint_hashes(ckpt)
        core.write_json(ckpt/'hashes.json',hashes,exclusive=True)
        history.append({'epoch':epoch,'mean_training_loss':loss_sum/p['optimizer_attempts_per_epoch'],
            'sampled_sources':dict(sources),'sampled_classes':dict(classes),
            'optimizer_attempts':attempts,'successful_updates':attempts-skips,'AMP_skips':skips,
            'checkpoint_hashes':hashes})
        core.write_json(output/'history.json',history)
        core.write_json(output/'optimizer-attempts.json',attempt_log)
    core.write_jsonl(output/'sampling-provenance.jsonl',draws)
    core.write_json(output/'training-complete.json',{'variant':variant,'epochs':3,
        'optimizer_attempts':attempts,'successful_updates':attempts-skips,'AMP_skips':skips,
        'draws':len(draws),'candidate_hashes':ft1.checkpoint_hashes(output/'epoch-3'),
        'DEV60_scored':False},exclusive=True)
    # The single diagnostic is only for final epoch 3; no test/UPenn loading.
    val = core.read_records(WORKSPACE/p['Stanford_validation_path'])
    val_tokens = ft1.tokenized(val,tok)
    val_lengths = [len(v) for v in tok([r['concern_text'] for r in val],truncation=False,verbose=False)['input_ids']]
    validation = ft1.evaluate_development(model,val,val_tokens,val_lengths,tok,torch,device,output/'Stanford-validation-final')
    core.write_json(output/'complete.json',{'variant':variant,'epochs':3,'candidate_epoch':3,
        'elapsed_seconds':time.perf_counter()-start,'Stanford_validation':validation,
        'candidate_checkpoint':str((output/'epoch-3').relative_to(ROOT)),
        'candidate_hashes':ft1.checkpoint_hashes(output/'epoch-3'),'DEV60_scored':False},exclusive=True)
    print(json.dumps({'variant':variant,'training_complete':True,'DEV60_scored':False}),flush=True)


def score():
    p = plan()
    if (ROOT/'development-scoring-started.json').exists():
        raise RuntimeError('One-shot FT-3 development scoring already started.')
    completed = {v:core.json_read(ROOT/f'runs/{v}/complete.json') for v in ('G','H')}
    for variant,info in completed.items():
        assert info['candidate_epoch']==3 and info['epochs']==3
        assert ft1.checkpoint_hashes(ROOT/info['candidate_checkpoint'])==info['candidate_hashes']
    path = core.ROOT/'input/development.frozen.jsonl'
    assert core.sha_file(path)==DEV_SHA
    rows = core.read_records(path)
    assert core.distribution(rows)=={'low':18,'moderate':15,'high':27}
    core.write_json(ROOT/'development-scoring-started.json',{'created_at_utc':core.now(),
        'DEV60_sha256':DEV_SHA,'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json'),
        'both_variants_completed_and_frozen':True,'candidates':['G epoch3','H epoch3']},exclusive=True)
    torch,device = loader().runtime(p); tok = ft1.tokenizer()
    tokens = ft1.tokenized(rows,tok)
    lengths = [len(v) for v in tok([r['concern_text'] for r in rows],truncation=False,verbose=False)['input_ids']]
    candidates = []
    for variant in ('G','H'):
        info = completed[variant]; checkpoint = ROOT/info['candidate_checkpoint']
        model = loader().load_model(checkpoint,torch,device,training=False)
        metrics = ft1.evaluate_development(model,rows,tokens,lengths,tok,torch,device,ROOT/f'runs/{variant}/DEV60-final')
        candidates.append({'variant':variant,'epoch':3,'development':metrics,
            'Stanford_validation':info['Stanford_validation'],'checkpoint':str(checkpoint),
            'checkpoint_hashes':info['candidate_hashes'],'DEV60_sha256':DEV_SHA})
        del model; gc.collect()
        if device.type=='cuda': torch.cuda.empty_cache()
    winner = max(candidates,key=selection_key)
    core.write_json(ROOT/'selected-model.json',{'selected':winner,'candidates':candidates,
        'selection_order':SELECTION_ORDER,'selection_keys':{c['variant']:selection_key(c) for c in candidates},
        'variant_simplicity_order':['G','H'],'DEV60_is_development_not_final':True,
        'Stanford_test_scored':False,'UPenn_scored':False,'untouched_final_used':False,
        'application_integrated':False},exclusive=True)
    print(json.dumps({'winner':winner['variant'],'metrics':winner['development'],
        'checkpoint':winner['checkpoint'],'adapter_sha256':winner['checkpoint_hashes']['adapter_model.safetensors']},indent=2))


if __name__=='__main__':
    guard()
    if len(sys.argv)==3 and sys.argv[1]=='train' and sys.argv[2] in ('G','H'):
        train_variant(sys.argv[2])
    elif sys.argv[1:]==['score']:
        score()
    else:
        raise SystemExit('Use train G, train H, or score. No final-test interface.')
