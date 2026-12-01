"""Audit saved FT-1 mappings/errors and prepare public-only rubric proposals.

No synthetic generation, no DEV60 derivatives, no training or model inference.
"""
from collections import Counter,defaultdict
import json
from pathlib import Path
import re
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data
import train
from verify_ft1 import reconcile

ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-2'


def main():
    plan,public=train.load_plan()
    loading=core.json_read(ROOT/'forensic/loading-audit.json')
    assert loading['historical_exact_saved_tensors']==loading['clean_exact_saved_tensors']==52
    assert loading['max_sentinel_logit_difference_between_loaders']==0
    out=ROOT/'preparation'
    if out.exists():raise RuntimeError('Preparation exists; no overwrite.')
    out.mkdir()
    frozen=core.json_read(core.ROOT/'input/development-manifest.json')
    dev=core.read_records(core.ROOT/frozen['artifact'])
    tok=train.tokenizer()
    assert core.sha_file(core.ROOT/frozen['artifact'])==frozen['sha256']
    assert all(core.input_text(r)==r['concern_text']==r['original_source_fields']['Concern Text'] for r in dev)
    assert all(r['label_id']==core.LABELS[r['priority']]==core.LABELS[r['original_source_fields']['Final Priority'].lower()] for r in dev)
    direct=tok([r['concern_text'] for r in dev],max_length=256,truncation=True,padding=False)
    actual=train.tokenized(dev,tok)
    assert all(all(actual[i][k]==v[i] for k,v in direct.items()) for i in range(60))
    # Unlabeled fictional sentinels: wrong metadata cannot alter model input.
    sentinel={'concern_text':'[FICTIONAL IMPLEMENTATION SENTINEL] Turquoise tokens form a hexagon.',
              'post_text':'WRONG FIELD','rationale':'WRONG FIELD','priority':'WRONG FIELD','proposed_escalation':'WRONG FIELD'}
    expected=tok(sentinel['concern_text'],max_length=256,truncation=True,padding=False)
    assert train.tokenized([sentinel],tok)[0]==expected
    assert core.metrics([0,1,2],[0,1,2])['confusion_matrix']==[[1,0,0],[0,1,0],[0,0,1]]
    assert [max(range(3),key=lambda c:r[c]) for r in [[3,2,1],[1,3,2],[1,2,3]]]==[0,1,2]
    raw=core.read_records(core.ROOT/public['train_artifact'])
    assert core.weights_from_counts(core.distribution(raw))==plan['class_weights_B_C']
    for variant in ('A','B','C'):
        run=core.json_read(core.ROOT/f'runs/{variant}/run-manifest.json')
        assert run['settings']['labels']=={'0':'Low','1':'Moderate','2':'High'}
        assert run['class_weights']==(plan['class_weights_B_C'] if variant in ('B','C') else None)
        for epoch in range(1,5):
            prefix=core.ROOT/f'runs/{variant}/development-epoch-{epoch}'
            saved=core.json_read(Path(str(prefix)+'.metrics.json'))
            reconcile(dev,core.read_records(Path(str(prefix)+'.predictions.jsonl')),saved)
            binding=core.json_read(Path(str(prefix)+'.binding.json'))
            assert binding['development_sha256']==frozen['sha256']
    mappings={'mapping':core.LABELS,'DEV60_original_labels_and_ids_match':True,'tokenizer_received_exact_original_concern_text':True,
        'wrong_field_sentinel_passed':True,'argmax_columns_and_serialization_verified':True,
        'all_720_saved_predictions_and_binding_DEV60_hashes_reconciled':True,
        'class_weight_order':list(core.NAMES),'class_weights':plan['class_weights_B_C'],
        'loading_audit':loading,'implementation_or_label_mapping_bug_found':False,
        'historical_DEV60_results_not_regenerated':True}
    core.write_json(ROOT/'forensic/mapping-audit.json',mappings,exclusive=True)
    # Only aggregate error categories are exported. No DEV60 text, paraphrases
    # or per-case training records enter the FT-2 preparation directory.
    categories={
        'routine_information_planning_or_concept_clarification':[1,2,3,16,21,22,23,36,41,42,43,56],
        'isolated_low_assessment_with_other_work_okay':[4,24,44],
        'work_or_caregiving_tardiness':[17,37,57],
        'single_missed_task':[5,25,45],
        'repeated_quiz_failure_and_persistent_difficulty':[6,26,46],
        'multiple_missing_tasks_and_declining_performance':[7,27,47],
        'repeated_absence_with_learning_backlog':[8,28,48],
        'multiple_major_assessment_failures':[9,29,49],
        'severe_accumulated_absence_and_major_outputs':[10,30,50],
        'repeated_major_project_rejection_near_milestone':[11,31,51],
        'progression_approval_blocker_near_cutoff':[12,32,52],
        'same_day_active_submission_exam_or_clearance_blocker':[13,14,15,33,34,35,53,54,55],
        'illness_multiple_labs_and_assessments_missed':[18,38,58],
        'unresolved_difficulty_after_previous_help':[19,39,59],
        'withdrawal_decision_while_still_passing':[20,40,60]}
    assert sorted(n for group in categories.values() for n in group)==list(range(1,61))
    category_by_id={f'P{n:03d}':name for name,group in categories.items() for n in group}
    pred=core.read_records(core.ROOT/'runs/C/development-epoch-1.predictions.jsonl')
    combined=list(zip(dev,pred))
    aggregate={}
    for field in ('category','language_style'):
        buckets=defaultdict(list)
        for row,p in combined:
            buckets[category_by_id[row['example_id']] if field=='category' else row['language_style']].append((row,p))
        aggregate[field]={name:{'records':len(items),'correct':sum(core.LABELS[r['priority']]==core.NAMES.index(p['predicted_label']) for r,p in items),
            'actual_classes':dict(Counter(r['priority'] for r,p in items)),
            'prediction_distribution':dict(Counter(p['predicted_label'] for r,p in items)),
            'confusion_matrix':core.metrics([core.LABELS[r['priority']] for r,p in items],[core.NAMES.index(p['predicted_label']) for r,p in items])['confusion_matrix']}
            for name,items in buckets.items()}
    aggregate['causal_qualification']='Observed domain/rubric mismatch and very low local-training exposure are evidence-backed hypotheses; no single causal ablation establishes their relative contributions. No label inversion or loading error was found.'
    aggregate['local_fraction_of_FT1_C_training']=90/22971
    core.write_json(out/'C1-error-taxonomy-aggregate-only.json',aggregate,exclusive=True)
    # Clear direct requests and actual participation problems only. These are
    # proposed operational labels, not claims of human or expert annotation.
    exclude=re.compile(r'(?i)(as a (?:teacher|parent)|my students|when i was|years ago|used to|in my school|i teach|my (?:son|daughter)|<blockquote|^>|hypothetic)')
    low=re.compile(r'(?i)(^(?:hi[!,. ]+|hello[!,. ]+)?(?:where (?:can i|do i|is|are)|when (?:will|is|are)|what (?:is|are|format)|could (?:you|someone) clarify|can (?:you|someone) (?:clarify|explain))|(?:grading (?:policy|scheme)|office hours|syllabus).{0,55}\?)')
    current=re.compile(r'(?i)(\bi (?:can.?t|cannot|am unable to|couldn.?t|could not|am having|have been trying|am trying)|\bmy (?:submission|answer|essay|assignment|homework|progress|quiz|account)|\bi submitted|\bi have (?:completed|finished)|\bi get (?:an? )?error)')
    impact=re.compile(r'(?i)(submit|upload|access|peer (?:review|feedback)|progress bar|not (?:show|record)|incomplete|error|not saved|missing|cannot complete)')
    concern=re.compile(r'(?i)(problem|error|can.?t|cannot|unable|not (?:show|record|work|saved)|missing|lost|doesn.?t|won.?t|couldn.?t|could not)')
    selected=[]; excluded_counts=Counter()
    # A tiny set of clear serious impacts was inspected in full from the
    # canonical TRAINING pool, independent of DEV60 language or examples.
    high_ids={'train:26201':'Previously submitted assessed essay, feedback and peer-review work lost; the deadline prevents replacement and the whole assessment score is at risk.',
              'train:25003':'Explicit inability to participate and complete course assignments affects eligibility for course completion; a multi-requirement completion consequence is stated.'}
    for row in raw:
        text=row['concern_text']; words=len(text.split()); identity=row['example_id']
        label=None; reason=None
        if identity in high_ids:
            label='high';reason=high_ids[identity]
        elif words<5 or words>140 or exclude.search(text):
            excluded_counts['length_or_historical_teacher_discussion']+=1;continue
        elif current.search(text) and impact.search(text) and concern.search(text):
            # Cases with explicit finality, serious score risk or loss remain
            # ambiguous for Moderate and are excluded unless above reviewed.
            if re.search(r'(?i)(fail|all (?:my|the)|lost|deadline|no time|too late|certificate|graduat|drop out)',text):
                excluded_counts['ambiguous_severity_or_finality']+=1;continue
            label='moderate';reason='First-person current academic-system/participation obstacle; no explicit substantial accumulated or completion-threatening consequence stated.'
        elif low.search(text) and '?' in text and not concern.search(text) and not re.search(r'(?i)(fail|missed|behind|late|struggl|grade.{0,20}(?:wrong|incorrect)|urgent|asap|deadline.{0,20}(?:today|tomorrow))',text):
            label='low';reason='Direct routine course-information or clarification question; no explicit current academic participation problem or serious consequence stated.'
        else:
            excluded_counts['insufficient_or_ambiguous_rubric_evidence']+=1;continue
        selected.append({**row,'public_original_priority':row['priority'],'proposed_rubric_priority':label,
            'priority':label,'label_id':core.LABELS[label],'rubric_version':'v2.1',
            'rubric_label_origin':'AI_assisted_conservative_operational_proposal_not_human_ground_truth',
            'rubric_rationale':reason,'human_verified_rubric_label':False,'source_role':'canonical_public_training_only'})
    # Limit dominant classes deterministically; do not fabricate High records.
    capped=[]
    for label in core.LABELS:
        subset=sorted([r for r in selected if r['priority']==label],key=lambda r:core.text_sha(r['example_id']))
        capped.extend(subset[:80])
    capped.sort(key=lambda r:r['example_id'])
    if any(core.distribution(capped)[k]==0 for k in core.LABELS):
        raise RuntimeError('No clear public examples in a class; stop for data review.')
    assert all(r['role']=='train' for r in capped)
    local_manifest=core.json_read(core.ROOT/'input/synthetic-manifest.json')
    local=core.read_records(core.ROOT/local_manifest['artifact'])
    assert len(local)==90 and core.sha_file(core.ROOT/local_manifest['artifact'])==local_manifest['sha256']
    # Existing canonical pool already protects every public record; repeat
    # proposed subset/local relationships against protected material by the
    # unchanged gate without inventing verification flags for public proposals.
    data.accepted_synthetic(core.ROOT/local_manifest['artifact'],public,core.annotation_texts(public['pilot_text_path'],expected=60))
    core.write_jsonl(out/'public-rubric-proposed.jsonl',capped)
    core.write_jsonl(out/'accepted-local90.copy.jsonl',local)
    manifest={'public_foundation':'Original 22,881 canonical Stanford TRAINING rows already learned by starting C1; second-stage subset is selected only from this pool.',
        'public_records':len(capped),'public_proposed_distribution':core.distribution(capped),
        'public_labeling_qualification':'AI-assisted deterministic operational proposals; not human/expert validated. Original urgency and priority preserved separately. Ambiguous cases excluded.',
        'public_original_to_proposed':dict(Counter(r['public_original_priority']+'->'+r['priority'] for r in capped)),
        'local_records':90,'local_distribution':core.distribution(local),'local_review_qualification':'Research-team guided batch sign-off; not independent expert validation.',
        'new_synthetic_records':0,'UPenn_used_for_training':False,'DEV60_or_derivatives_used_for_training':False,
        'excluded_public_counts':dict(excluded_counts),'local_existing_gate_passed':True,
        'artifacts':{p.name:core.sha_file(p) for p in out.glob('*.jsonl')},
        'source_public_manifest_sha256':plan['public_manifest_sha256'],'local_source_sha256':local_manifest['sha256'],
        'needs_public_proposal_review_before_training':True}
    core.write_json(out/'manifest.json',manifest,exclusive=True)
    print(json.dumps(manifest,indent=2))


if __name__=='__main__':main()
