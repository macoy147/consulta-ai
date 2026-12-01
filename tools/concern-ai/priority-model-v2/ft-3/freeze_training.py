"""Freeze the signed 270 + unchanged REV90 + FT-2 public79 and user protocol."""
from collections import Counter
from pathlib import Path
import json

import experiment as e
core = e.core
ROOT = e.ROOT
WORKSPACE = e.WORKSPACE


def main():
    if (ROOT/'freeze-seal.json').exists() or (ROOT/'training').exists() or (ROOT/'runs').exists():
        raise RuntimeError('FT-3 freeze/training already exists; do not regenerate.')
    _, public = e.ft1.load_plan()
    registration = core.json_read(ROOT/'input/augmentation-manifest.json')
    assert registration['actual_existing_gate_passed'] and registration['records']==270
    assert core.sha_file(ROOT/registration['artifact'])==registration['sha256']
    sources = {
        'FT3_270':(ROOT/'input/augmentation.accepted.jsonl',
                   'cb480078a27103b2bbef85254e46c1fbb84b7549cb174c5fb57156ee4c872102'),
        'REV90':(core.ROOT/'input/synthetic.accepted.jsonl',
                 '9b05b037498bddfe181b031ddf09beab5a597de6c8dae63cfe1032d50eda810e'),
        'FT2_public79':(WORKSPACE/'.tmp/priority-model-v2/ft-2/reviewed-training/public.rubric-proposed.jsonl',
                        '7f53f35b9699aff8521cbc5e375bf9e8fb8a45be1848af27479d04e9d6c845cb')}
    rows = []; source_hashes = {}; source_classes = {}
    for name,(path,sha) in sources.items():
        assert core.sha_file(path)==sha
        source_hashes[str(path.relative_to(WORKSPACE))]=sha
        current = core.read_records(path)
        source_classes[name]=core.distribution(current)
        for original in current:
            row = dict(original)
            assert row['text_sha256']==core.text_sha(row['concern_text'])
            assert row['priority'] in core.LABELS
            row.update(ft3_source=name,label_id=core.LABELS[row['priority']])
            rows.append(row)
    assert source_classes=={
        'FT3_270':{'low':90,'moderate':90,'high':90},
        'REV90':{'low':30,'moderate':30,'high':30},
        'FT2_public79':{'low':35,'moderate':40,'high':4}}
    assert len(rows)==439 and core.distribution(rows)=={'low':155,'moderate':160,'high':124}
    assert len({r['example_id'] for r in rows})==439
    assert len({r['text_sha256'] for r in rows})==439
    assert len({core.normalized(r['concern_text']) for r in rows})==439
    validation = core.ROOT/public['validation_artifact']
    dev = core.ROOT/'input/development.frozen.jsonl'
    assert core.sha_file(dev)==e.DEV_SHA
    # Existing gates already screened test/UPenn; no inference or tuning here.
    assert not {core.normalized(r['concern_text']) for r in rows} & {
        core.normalized(r['concern_text']) for path in (validation,dev) for r in core.read_records(path)}
    checkpoint = WORKSPACE/'.tmp/priority-model-v2/ft-2/runs/D/epoch-3'
    checkpoint_hashes = e.ft1.checkpoint_hashes(checkpoint)
    assert checkpoint_hashes==core.json_read(checkpoint/'hashes.json')
    assert checkpoint_hashes['adapter_model.safetensors']==e.D3_SHA
    config = core.json_read(checkpoint/'adapter_config.json')
    assert (config['r'],config['lora_alpha'],config['lora_dropout'])==(8,16,.1)
    assert set(config['target_modules'])=={'query','value'}
    target = ROOT/'training'
    target.mkdir()
    core.write_jsonl(target/'corpus.frozen.jsonl',rows)
    for variant, probabilities in e.PROBABILITIES.items():
        indices = e.draw_indices(rows,probabilities,20261111,5760)
        core.write_json(target/f'{variant}.draws.frozen.json',{'seed':20261111,
            'algorithm':'Python random.Random single stream; random() inverse-CDF class then choice(uniform class pool); no source weighting.',
            'class_probabilities':probabilities,'indices':indices,
            'actual_class_exposures':dict(Counter(rows[i]['priority'] for i in indices)),
            'actual_source_exposures':dict(Counter(rows[i]['ft3_source'] for i in indices))},exclusive=True)
    manifest = {'created_at_utc':core.now(),'unique_records':439,'classes':core.distribution(rows),
        'source_class_counts':source_classes,'sources':source_hashes,
        'languages':dict(Counter(r.get('language_style','english') for r in rows)),
        'accepted_FT3_manifest_sha256':core.sha_file(ROOT/'input/augmentation-manifest.json'),
        'human_review_qualification':registration['human_review_qualification'],
        'public_label_qualification':'79 Stanford training labels are retained FT-2 AI-assisted Rubric v2.1 proposals, not human/expert ground truth; original urgency labels preserved.',
        'REV90_review_qualification':'Explicit guided research-team sign-off; not independent expert validation.',
        'corpus_sha256':core.sha_file(target/'corpus.frozen.jsonl'),
        'sampling_artifact_hashes':{v:core.sha_file(target/f'{v}.draws.frozen.json') for v in ('G','H')},
        'full_Stanford_replay':False,'DEV60_training':False,'evaluation_inference_performed':False}
    core.write_json(target/'manifest.json',manifest,exclusive=True)
    protocol = {'experiment':'FT-3 G/H targeted continuation','rubric_version':'v2.1',
        'authoritative_text':str((e.HERE/'FROZEN_PROTOCOL.md').relative_to(WORKSPACE)),
        'authoritative_text_sha256':core.sha_file(e.HERE/'FROZEN_PROTOCOL.md'),
        'pretrained_model_id':core.MODEL_ID,'pretrained_revision':core.REVISION,
        'starting_checkpoint':str(checkpoint.relative_to(WORKSPACE)),
        'starting_checkpoint_hashes':checkpoint_hashes,'starting_adapter_sha256':e.D3_SHA,
        'from_scratch':False,'base_encoder_frozen':True,'continue_existing_trained_classifier':True,
        'label_mapping':core.LABELS,'Possible_Urgent':'Separate escalation metadata; not a class.',
        'LoRA':{'r':8,'alpha':16,'dropout':.1,'targets':['query','value'],'modules_to_save':['classifier']},
        'seed':20261111,'learning_rate':2e-5,'weight_decay':.01,'gradient_clip':1.,
        'optimizer':'AdamW','scheduler':'linear decay','warmup_fraction':.1,'warmup_attempts':36,
        'scheduler_step_behavior':'Retain FT-2: advance only after successful AMP optimizer step; 36 warmup/360 total planned attempts; no compensation attempts for skips.',
        'max_length':256,'batch_size':8,'gradient_accumulation':2,'effective_batch_size':16,
        'epochs':3,'optimizer_attempts_per_epoch':120,'total_optimizer_attempts':360,
        'draws_per_epoch':1920,'total_draws':5760,'loss':'standard multiclass cross-entropy',
        'class_loss_weights':None,'focal_loss':False,'source_weighting':None,
        'sampling_with_replacement':True,'variants':{v:{'class_probabilities':probs} for v,probs in e.PROBABILITIES.items()},
        'sampling_implementation':'Single Python random.Random(seed) stream across all 5760 draws per variant; inverse CDF then uniform record within class; frozen row order FT3 then REV90 then public79.',
        'mixed_precision':'Retain FT-2 CUDA fp16 autocast and GradScaler behavior; CPU unscaled fallback.',
        'activation_checkpointing':'Retain FT-2 non-reentrant implementation.',
        'corpus_manifest_sha256':core.sha_file(target/'manifest.json'),
        'Stanford_validation_path':str(validation.relative_to(WORKSPACE)),
        'Stanford_validation_sha256':core.sha_file(validation),'Stanford_validation_records':2900,
        'DEV60_sha256':e.DEV_SHA,'DEV60_role':'Development only; no training; both variants must finish before scoring.',
        'retained_epochs':[1,2,3],'authorized_DEV60_candidates':{'G':3,'H':3},
        'selection_order':e.SELECTION_ORDER,'variant_simplicity_order':['G','H'],
        'Stanford_validation_evaluations_per_variant':1,'DEV60_evaluations_per_variant':1,
        'early_stopping':False,'extra_epochs':False,'Stanford_test_evaluation':False,
        'UPenn_evaluation':False,'untouched_final_evaluation':False,'application_integration':False}
    core.write_json(ROOT/'frozen-protocol.json',protocol,exclusive=True)
    files = [e.HERE/'FROZEN_PROTOCOL.md',e.HERE/'experiment.py',Path(__file__),
             e.HERE/'test_contracts.py',e.HERE/'register_signed.py',
             e.HERE.parent/'ft-2/experiment.py',core.HERE/'train.py',core.HERE/'core.py',core.HERE/'data.py',
             ROOT/'frozen-protocol.json',target/'manifest.json',target/'corpus.frozen.jsonl',
             target/'G.draws.frozen.json',target/'H.draws.frozen.json',ROOT/'input/augmentation-manifest.json',
             ROOT/'input/augmentation.accepted.jsonl',validation,dev]
    seal = {'created_at_utc':core.now(),'frozen_before_G_H_training':True,
        'files':{str(path.relative_to(WORKSPACE)):core.sha_file(path) for path in files},
        'upstream_training_sources':source_hashes,'starting_checkpoint_hashes':checkpoint_hashes}
    core.write_json(ROOT/'freeze-seal.json',seal,exclusive=True)
    print(json.dumps({'protocol_sha256':core.sha_file(ROOT/'frozen-protocol.json'),
        'authoritative_markdown_sha256':protocol['authoritative_text_sha256'],
        'corpus_sha256':manifest['corpus_sha256'],'corpus_manifest_sha256':core.sha_file(target/'manifest.json'),
        'D3_adapter_verified':e.D3_SHA,'classes':manifest['classes'],
        'freeze_seal_sha256':core.sha_file(ROOT/'freeze-seal.json'),
        'actual_sampling':{v:core.json_read(target/f'{v}.draws.frozen.json')['actual_class_exposures'] for v in ('G','H')}},indent=2))


if __name__=='__main__':
    e.guard()
    main()
