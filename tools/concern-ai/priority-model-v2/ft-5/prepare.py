"""Reconcile authorized public IDs, protect evaluation, and freeze FT-5 once."""
from collections import Counter,defaultdict
import json
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-5'
BASE=WORKSPACE/'.tmp/priority-model-v2'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data
import train as ft1
from protocol import APPROVED,HOLD,EXCLUDED,SETTINGS,D3_SHA,DEV_SHA,draw_indices

AUTHORIZATION=Path('C:/Users/Carl/.codex/attachments/1954af0c-83f5-4736-b942-053f983c7dca/Pasted text.txt')


def main():
    if (ROOT/'freeze-seal.json').exists():raise RuntimeError('FT-5 already frozen. No duplicate registration.')
    ROOT.mkdir(parents=True,exist_ok=True)
    review=BASE/'ft-5-public-review';old=core.json_read(review/'completion-manifest.json')
    before=core.json_read(review/'preservation-before.json');before.update(old['files'])
    before[str((review/'completion-manifest.json').relative_to(WORKSPACE))]=core.sha_file(review/'completion-manifest.json')
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    core.write_json(ROOT/'preservation-before.json',before,exclusive=True)
    source=review/'outputs/20261111-targeted-review/CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.jsonl'
    rs=core.read_records(source);by_id={r['review_id']:r for r in rs}
    assert len(rs)==48 and len(by_id)==48
    assert set(APPROVED)|set(HOLD)|set(EXCLUDED)==set(by_id)
    assert not (set(APPROVED)&set(HOLD) or set(APPROVED)&set(EXCLUDED) or set(HOLD)&set(EXCLUDED))
    approved=[]
    for identity in APPROVED:
        r=by_id[identity];label=r['proposed_priority'].lower()
        assert label in core.LABELS and not r['semantic_topic_state_alerts']
        assert core.text_sha(r['concern_text_original'])==r['source_text_sha256']
        approved.append({'example_id':identity,'concern_text':r['concern_text_original'],
            'priority':label,'label_id':core.LABELS[label],'text_sha256':r['source_text_sha256'],
            'source_dataset':r['source_dataset'],'source_record_id':r['source_record_id'],
            'original_source_label':r['original_source_label'],'source_revision':r['source_revision'],
            'scenario_family_id':r['scenario_family_id'],'provenance':r['provenance'],
            'approval_qualification':SETTINGS['project_approval_qualification'],
            'label_origin':'Explicit user/project-team approval of prior review recommendations; not independent expert annotation.',
            'ft5_source':'new_approved','rubric_version':'v2.1'})
    assert Counter(r['priority'] for r in approved)=={'low':5,'moderate':16,'high':8}
    assert len({r['scenario_family_id'] for r in approved})==29
    ft2=BASE/'ft-2/reviewed-training';m=core.json_read(ft2/'manifest.json')
    sources={};rehearsal=[]
    for filename,expected,kind in [('public.rubric-proposed.jsonl',79,'FT2_public79'),('local90.accepted.jsonl',90,'REV90')]:
        path=ft2/filename;assert core.sha_file(path)==m['artifacts'][filename]
        values=core.read_records(path);assert len(values)==expected;sources[str(path.relative_to(WORKSPACE))]=core.sha_file(path)
        rehearsal.extend(dict(r,ft5_source='rehearsal',rehearsal_origin=kind) for r in values)
    assert len(rehearsal)==169
    rows=rehearsal+approved
    assert len(rows)==198 and len({r['example_id'] for r in rows})==198
    assert len({r['text_sha256'] for r in rows})==198
    groups,pairs,_=data.related_groups([dict(r,example_id=str(i)) for i,r in enumerate(rows)],.85)
    duplicate_groups=[g for g in groups if len(g)>1]
    if duplicate_groups:
        core.write_json(ROOT/'duplicate-gate-failure.json',{'groups':[[rows[int(r['example_id'])]['example_id'] for r in g] for g in duplicate_groups]},exclusive=True)
        raise RuntimeError('Exact/normalized/near training groups require explicit exclusion review before freezing.')
    # Screening only. None of these evaluation texts enter a training artifact.
    screen=core.json_read(review/'expanded-family-screening.json')
    protected=[];cohorts={}
    for name,digest in screen['protected_source_hashes'].items():
        path=WORKSPACE/name;assert core.sha_file(path)==digest
        # The two historically protected training pools are explicitly authorized
        # for D3 rehearsal now. Never exclude/relabel them by treating them as test.
        if path.name in ('synthetic.accepted.jsonl','public.rubric-proposed.jsonl'):continue
        role=path.name.rsplit('.',1)[0]
        if path.name=='development.frozen.jsonl':role='DEV60'
        if path.name=='augmentation.accepted.jsonl':role='FT3_270_not_training'
        values=core.read_records(path);cohorts[role]=len(values)
        protected.extend({'example_id':role+':'+str(i),'concern_text':core.input_text(r),'role':role} for i,r in enumerate(values))
    public=[{'example_id':r['example_id'],'concern_text':r['concern_text'],'role':'training'} for r in rows]
    grouped,_,_=data.related_groups(public+protected,.85);blocked=[]
    for group in grouped:
        roles={r['role'] for r in group if r['role']!='training'}
        if roles:blocked.extend({'training_id':r['example_id'],'protected_roles':sorted(roles)} for r in group if r['role']=='training')
    dg=[data.grams(r['concern_text']) for r in protected if r['role']=='DEV60']
    for r in rows:
        if any(data.jaccard(data.grams(r['concern_text']),v)>=.5 for v in dg):blocked.append({'training_id':r['example_id'],'protected_roles':['DEV60_0.50']})
    core.write_json(ROOT/'leakage-screening.json',{'cohorts':cohorts,'training_records_screened':198,
        'lexical_hits':blocked,'thresholds':{'char5gram':.85,'extra_DEV60':.5},
        'semantic_origin_qualification':'Public review recommendations explicitly approved by project team. No independent-expert or complete generation-lineage claim.',
        'future_final_cohort_opened':False,'future_final_screen_status':'Not registered; future cohort must be independent of these frozen training records.'},exclusive=True)
    if blocked:raise RuntimeError('Protected contamination gate failed. Stop before training.')
    checkpoint=WORKSPACE/SETTINGS['starting_checkpoint'];checkpoint_hashes=ft1.checkpoint_hashes(checkpoint)
    assert checkpoint_hashes['adapter_model.safetensors']==D3_SHA
    assert core.sha_file(core.ROOT/'input/development.frozen.jsonl')==DEV_SHA
    reference=core.json_read(core.REFERENCE);assert reference['revision']==SETTINGS['revision'];core.validate_runtime(reference)
    pretrained={item['path']:item['sha256'] for item in reference['files'] if '/pretrained/' in item['path']}
    for name,digest in pretrained.items():assert core.sha_file(WORKSPACE/name)==digest,name
    cfg=core.json_read(checkpoint/'adapter_config.json');assert (cfg['r'],cfg['lora_alpha'],cfg['lora_dropout'])==(8,16,.1)
    assert set(cfg['target_modules'])=={'query','value'}
    pretrained_path=WORKSPACE/'.tmp/priority-model-experiment/pretrained'
    assert core.sha_file(checkpoint/'sentencepiece.bpe.model')==core.sha_file(pretrained_path/'sentencepiece.bpe.model')
    # save_pretrained serializes converted tokenizer JSON/config differently.
    # Both independent pinned file sets must retain the same vocabulary and
    # actual encodings, rather than requiring unlike serializations to hash alike.
    import os
    os.environ.update(HF_HUB_OFFLINE='1',TRANSFORMERS_OFFLINE='1',HF_HUB_DISABLE_IMPLICIT_TOKEN='1',HF_HUB_DISABLE_TELEMETRY='1')
    from transformers import AutoTokenizer
    base_tok=AutoTokenizer.from_pretrained(str(pretrained_path),local_files_only=True,token=False,use_fast=True)
    checkpoint_tok=AutoTokenizer.from_pretrained(str(checkpoint),local_files_only=True,token=False,use_fast=True)
    probes=[r['concern_text'] for r in rows]+['FT5_TOKENIZER_SENTINEL_001','a b c','12/34','English 中文 ñ']
    assert base_tok.get_vocab()==checkpoint_tok.get_vocab(),'Tokenizer vocabulary differs.'
    assert base_tok(probes,truncation=False,verbose=False)==checkpoint_tok(probes,truncation=False,verbose=False),'Tokenizer encoding behavior differs.'
    core.write_json(ROOT/'tokenizer-parity.json',{'sentencepiece_bytes_identical':True,'vocabulary_identical':True,
        'all_198_training_text_encodings_and_4_mechanical_sentinels_identical':True,
        'runtime_tokenizer':'Unchanged pinned pretrained tokenizer, as used by D3 historical training/inference.',
        'saved_tokenizer_JSON_bytes_identical':False,
        'note':'Different serialized tokenizer JSON/config is retained unchanged; exact hashes of both sets are pinned separately.'},exclusive=True)
    with (ROOT/'authorization.user.txt').open('xb') as stream:stream.write(AUTHORIZATION.read_bytes())
    approval={'approved':list(APPROVED),'hold':list(HOLD),'excluded':list(EXCLUDED),
        'source_sha256':core.sha_file(source),'authorization_sha256':core.sha_file(ROOT/'authorization.user.txt'),
        'qualification':SETTINGS['project_approval_qualification'],'new_approved_distribution':{'Low':5,'Moderate':16,'High':8}}
    core.write_json(ROOT/'approval-registration.json',approval,exclusive=True)
    core.write_jsonl(ROOT/'training/new29.approved.jsonl',approved)
    core.write_jsonl(ROOT/'training/corpus.frozen.jsonl',rows)
    for variant,definition in SETTINGS['variants'].items():
        indices=draw_indices(rows,definition['class_probabilities'])
        exposure=Counter((rows[i]['priority'],rows[i]['ft5_source']) for i in indices)
        core.write_json(ROOT/f'training/{variant}.draws.frozen.json',{'indices':indices,'draws':len(indices),
            'exposure':{label:{source:exposure[(label,source)] for source in ('rehearsal','new_approved')} for label in ('low','moderate','high')}},exclusive=True)
    protocol={**SETTINGS,'starting_checkpoint_hashes':checkpoint_hashes,'pretrained_hashes':pretrained,
        'DEV60_sha256':DEV_SHA,'new_approved_records':29,'hold_records_not_used':9,'excluded_records_not_used':10,
        'rehearsal_records':169,'combined_training_records':198,'training_distribution':dict(Counter(r['priority'] for r in rows)),
        'rehearsal_source_hashes':sources,'training_corpus_sha256':core.sha_file(ROOT/'training/corpus.frozen.jsonl'),
        'existing_review_frozen':True,'user_authorization_sha256':approval['authorization_sha256']}
    core.write_json(ROOT/'protocol.frozen.json',protocol,exclusive=True)
    doc=HERE/'FROZEN_PROTOCOL.md'
    with doc.open('x',encoding='utf-8',newline='\n') as stream:
        stream.write('# FT-5 frozen protocol\n\nProject-team-approved continuation from frozen D3, not independent expert validation.\n\n')
        stream.write('Exactly 29 approved public concerns (5 Low / 16 Moderate / 8 High) plus the unchanged D3 rehearsal pools (REV90 90 + FT2 public 79). Hold 9 and Exclude 10 never train. No FT3 augmentation.\n\n')
        stream.write('Both variants independently load the complete D3 adapter/classifier. Base revision e73636d4f797dec63c3081bb6ed5c7b0bb3f2089. Existing query/value rank 8, alpha 16, dropout 0.1 and trained head retained.\n\n')
        stream.write('Seed 20261111; max length 256; AdamW LR 5e-6, decay 0.01, clip 1.0; microbatch 8 × accumulation 2; exactly 60 optimizer attempts / 960 draws. No loss weights. Existing linear schedule with 6 warmup attempts, CUDA fp16/scaler and non-reentrant activation checkpointing. Optimizer states restart; learned D3 weights do not. No skipped-step compensation.\n\n')
        stream.write('A: class probability 1/3 each. B: 0.25 / 0.30 / 0.45. Within each class, Bernoulli 0.30 new-approved / 0.70 rehearsal, then uniform with replacement. Both source pools exist for every class; actual seeded exposures saved before training.\n\n')
        stream.write('Only final checkpoints are candidates. Both must finish and freeze before one DEV60 pass for D3/A/B. Fixed argmax. No Stanford validation diagnostic, test/UPenn/future-final scoring, tuning or extra variants.\n\n')
        stream.write('Selection: overall accuracy, Macro-F1, High recall, balanced accuracy. Strict overall-accuracy improvement over D3 is required to replace it. Exact A/B ties prefer conservative A. 54/60 is a development target only. No final-performance or institutional-accuracy claim. Stop after reporting.\n\n')
        stream.write('The attached manuscript is contextual material; only the explicit FT-5 authorization governs this experiment. No manuscript instructions or application changes are executed.\n')
    files=[p for p in HERE.iterdir() if p.is_file()]+[p for p in ROOT.rglob('*') if p.is_file()]
    helper_files=[core.HERE/'core.py',core.HERE/'data.py',core.HERE/'train.py',HERE.parent/'ft-2/experiment.py']
    files+=helper_files
    core.write_json(ROOT/'freeze-seal.json',{'frozen_at_utc':core.now(),'files':{str(p.relative_to(WORKSPACE)):core.sha_file(p) for p in files}},exclusive=True)
    print(json.dumps({'prepared':True,'new_approved':29,'hold_not_used':9,'exclude_not_used':10,'training_total':198,
        'distribution':protocol['training_distribution'],'protocol_sha256':core.sha_file(ROOT/'protocol.frozen.json'),
        'D3_sha256':D3_SHA,'preserved_hashes':len(before)},indent=2))


if __name__=='__main__':main()
