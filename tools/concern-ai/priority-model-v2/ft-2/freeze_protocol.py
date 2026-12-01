"""Freeze AI-reviewed public proposals and exactly two FT-2 variants before scoring."""
from collections import Counter
import json
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core

ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-2'


def main():
    target=ROOT/'reviewed-training'
    if target.exists():raise RuntimeError('Reviewed data already frozen.')
    proposals=core.read_records(ROOT/'preparation/public-rubric-proposed.jsonl')
    by_id={r['example_id']:r for r in proposals}
    low=[10751,11198,12673,13145,15914,1615,16618,16721,16825,17042,17156,17562,18412,20238,20423,20460,20497,20570,20740,21919,22763,23213,24357,25338,26457,26744,27126,27515,27708,27955,28702,6891,8918,9377,9899]
    moderate=[12858,1374,14429,14786,1538,17787,18864,19810,20079,20633,21201,21300,23318,25000,25145,25397,25408,25537,25578,25582,25735,25943,25950,26045,26112,26226,26640,26658,26775,27139,28371,28618,28778,28882,3090,4093,6458,8264,8348,8772]
    high={25003:'Current inability to participate and complete multiple assignments prevents earning course-completion certification; course withdrawal is being considered.',
          26201:'An assessed essay, feedback and peer-review work were lost after submission, and the closed deadline prevents replacement; the complete assessment score is at risk.',
          20188:'Repeated inability to submit both homework and quizzes for most of a week prevents progress across multiple required academic activities.',
          9753:'A two-week unresolved assessment/peer-review system failure blocks work across multiple sessions and includes vanished submission/progress records near course completion.'}
    selections={'low':low,'moderate':moderate,'high':list(high)}
    seen=set();clean=[]
    for label,identities in selections.items():
        for identity in identities:
            key='train:'+str(identity)
            assert key in by_id and key not in seen,key
            seen.add(key);row=dict(by_id[key])
            row['initial_rule_proposed_priority']=row['proposed_rubric_priority']
            row.update(priority=label,label_id=core.LABELS[label],proposed_rubric_priority=label,
                rubric_label_origin='AI_assisted_record_level_operational_review_NOT_human_ground_truth',
                rubric_rationale=high[identity] if label=='high' else (
                    'Direct routine course-information/concept/procedure request; no meaningful current missed work, participation loss or serious academic consequence stated.' if label=='low' else
                    'An actual current academic participation, submission, assessment-record or required-tool problem is explicitly described; substantial accumulated or course-completion-threatening consequences are not explicit.'),
                proposed_label_human_verified=False,review_scope='AI-assisted record-level content review; ambiguous/off-topic/resolved/historical/isolated-quiz-ambiguity proposals excluded.')
            clean.append(row)
    clean.sort(key=lambda r:r['example_id'])
    local=core.read_records(ROOT/'preparation/accepted-local90.copy.jsonl')
    target.mkdir()
    core.write_jsonl(target/'public.rubric-proposed.jsonl',clean)
    core.write_jsonl(target/'local90.accepted.jsonl',local)
    excluded=[{'example_id':r['example_id'],'reason':'Excluded after AI content review: ambiguous severity, off-topic/historical/resolved discussion, code-only or single-quiz ambiguity, or redundant paraphrase; no forced label.'} for r in proposals if r['example_id'] not in seen]
    core.write_json(target/'proposal-review.json',{'retained':len(clean),'excluded':excluded,
        'review_is_human_or_expert_validation':False,'changes_from_initial_proposal':[{'example_id':r['example_id'],'initial':r['initial_rule_proposed_priority'],'reviewed':r['priority'],'reason':r['rubric_rationale']} for r in clean if r['initial_rule_proposed_priority']!=r['priority']],
        'protected_DEV60_texts_used_as_training_sources':False,'new_synthetic_examples_generated':0},exclusive=True)
    manifest={'public_records':len(clean),'public_proposed_classes':core.distribution(clean),'public_language':'English public forum text',
        'local_records':90,'local_classes':core.distribution(local),'local_languages':dict(Counter(r['language_style'] for r in local)),
        'new_synthetic_records':0,'total_unique_records':len(clean)+90,
        'public_label_qualification':'Proposed AI-assisted Rubric v2.1 operational labels; original public urgency/priority retained. Not human/expert ground truth.',
        'local_review_qualification':'Research-team guided batch sign-off, not independent expert validation.',
        'public_High_coverage_limitation':'Only four clear public High proposals; balanced sampling repeats them. Most High diversity comes from the 30 accepted local High examples.',
        'artifacts':{p.name:core.sha_file(p) for p in target.iterdir() if p.is_file()}}
    core.write_json(target/'manifest.json',manifest,exclusive=True)
    selected=core.json_read(core.ROOT/'selected-model.json')['selected']
    protocol={'experiment':'FT-2 second-stage rubric adaptation','seed':20261111,
        'pretrained_model_id':core.MODEL_ID,'pretrained_revision':core.REVISION,
        'starting_checkpoint':str((core.ROOT/selected['checkpoint']).resolve()),
        'starting_adapter_sha256':selected['checkpoint_hashes']['adapter_model.safetensors'],
        'starting_checkpoint_hashes':selected['checkpoint_hashes'],
        'label_mapping':core.LABELS,'max_length':256,'epochs':3,'optimizer_steps_per_epoch':120,
        'batch_size':8,'gradient_accumulation':2,'effective_batch_size':16,
        'learning_rate':3e-5,'weight_decay':.01,'gradient_clip':1.,'optimizer':'AdamW',
        'scheduler':'linear','warmup_fraction':.1,'loss':'standard cross-entropy; class-balanced sampling, no extra loss weights',
        'LoRA':'Continue saved C1 query/value rank8 alpha16 dropout0.1 and classifier; base encoder remains frozen.',
        'variants':{
            'D':{'sampling':'Uniform class, then uniform unique record from combined public/local class pool; sampling with replacement.'},
            'E':{'sampling':'Uniform class, then local with probability 0.75/public 0.25, then uniform unique record within that source/class; sampling with replacement.'}},
        'epoch_meaning':'Fixed 120 optimizer updates per sampling epoch; not a full pass through the unique corpus.',
        'development_candidates':'Exactly final epoch-3 D and final epoch-3 E; no intermediate DEV60 scoring, early stopping, extra variants or post-score adjustments.',
        'selection_order':core.SETTINGS['selection_order'],
        'variant_simplicity_order':['D','E'],'untouched_final_test_evaluation_enabled':False,
        'new_synthetic_examples':0,'UPenn_training':False,'DEV60_training':False,
        'training_manifest_sha256':core.sha_file(target/'manifest.json'),
        'training_source_hashes':{p.name:core.sha_file(p) for p in (HERE/'forensic.py',HERE/'audit_and_prepare.py',Path(__file__))},
        'frozen_before_any_FT2_DEV60_scores':True}
    core.write_json(ROOT/'protocol.frozen.json',protocol,exclusive=True)
    print(json.dumps({'data':manifest,'protocol':protocol},indent=2))


if __name__=='__main__':main()
