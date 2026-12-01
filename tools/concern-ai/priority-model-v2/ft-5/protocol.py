"""Fixed FT-5 controls. No model, application or database imports."""
from collections import defaultdict
import random

APPROVED_NUMBERS=(1,4,5,6,10,13,14,15,19,20,21,23,25,26,27,28,29,30,31,33,37,38,39,40,44,45,46,47,48)
HOLD_NUMBERS=(2,3,7,8,11,12,18,22,36)
EXCLUDED_NUMBERS=(9,16,17,24,32,34,35,41,42,43)
APPROVED=tuple(f'FT5-PUB-{n:03d}' for n in APPROVED_NUMBERS)
HOLD=tuple(f'FT5-PUB-{n:03d}' for n in HOLD_NUMBERS)
EXCLUDED=tuple(f'FT5-PUB-{n:03d}' for n in EXCLUDED_NUMBERS)
D3_SHA='f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8'
DEV_SHA='8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d'
SETTINGS={
 'experiment':'FT-5 controlled targeted D3 continuation','model_id':'FacebookAI/xlm-roberta-base',
 'revision':'e73636d4f797dec63c3081bb6ed5c7b0bb3f2089',
 'starting_checkpoint':'.tmp/priority-model-v2/ft-2/runs/D/epoch-3',
 'starting_adapter_sha256':D3_SHA,'class_mapping':{'0':'Low','1':'Moderate','2':'High'},
 'seed':20261111,'max_length':256,'learning_rate':5e-6,'optimizer':'AdamW','weight_decay':.01,
 'gradient_clip':1.,'batch_size':8,'gradient_accumulation':2,'effective_batch_size':16,
 'optimizer_attempts':60,'sampled_draws':960,'loss':'standard cross-entropy','class_loss_weights':None,
 'scheduler':'linear','warmup_fraction':.10,'warmup_attempts':6,
 'scheduler_provenance':'Retain the existing D3/FT-3 linear schedule with 10% warmup; user did not specify a different scheduler.',
 'optimizer_state':'New AdamW/scheduler/scaler for continuation, trained D3 model weights retained.',
 'AMP':'Existing CUDA fp16/GradScaler behavior; skipped attempts recorded, not compensated.',
 'gradient_checkpointing':'Existing non-reentrant behavior',
 'LoRA':{'rank':8,'alpha':16,'dropout':.1,'targets':['query','value'],'base_encoder_frozen':True,'existing_classifier_retained':True},
 'new_source_probability_within_class':.30,'rehearsal_probability_within_class':.70,
 'variants':{'FT5-A':{'class_probabilities':[1/3,1/3,1/3]},'FT5-B':{'class_probabilities':[.25,.30,.45]}},
 'A_probability_notation':'Normalize the user rounded 0.3333/0.3333/0.3333 to exactly one-third each.',
 'sampling':'Inverse-CDF class, independent Bernoulli new/rehearsal source, uniform record within source/class; with replacement.',
 'checkpoint_rule':'Exactly final checkpoint after 60 attempts; no intermediate DEV60-eligible checkpoint.',
 'prediction_rule':'Fixed three-class argmax, no thresholds or calibration.',
 'selection_order':['overall_accuracy','macro_f1','high_recall','balanced_accuracy'],
 'replacement_rule':'A new candidate must strictly exceed D3 overall accuracy. Exact A/B metric ties retain A by predeclared conservative order.',
 'panel_development_target_correct':54,'DEV60_role':'Development/model-selection only; repeatedly used and not untouched final evidence.',
 'Stanford_validation_scoring':False,'Stanford_test_scoring':False,'UPenn_scoring':False,'future_final_access':False,
 'project_approval_qualification':'Project proponent/research-team approval, NOT independent expert validation.',
}


def draw_indices(rows,probabilities,seed=20261111,draws=960):
    if len(probabilities)!=3 or abs(sum(probabilities)-1)>1e-12 or any(p<0 for p in probabilities):
        raise ValueError('Three nonnegative class probabilities must sum to one.')
    pools=defaultdict(list)
    for i,r in enumerate(rows):pools[(r['label_id'],r['ft5_source'])].append(i)
    if any(not pools[(label,'rehearsal')] for label in range(3)):
        raise ValueError('Original D3 rehearsal examples are required for all classes.')
    rng=random.Random(seed);result=[]
    for _ in range(draws):
        value=rng.random();label=0 if value<probabilities[0] else (1 if value<sum(probabilities[:2]) else 2)
        requested='new_approved' if rng.random()<.30 else 'rehearsal'
        source=requested if pools[(label,requested)] else 'rehearsal'
        result.append(rng.choice(pools[(label,source)]))
    return result


def selection_key(metrics):
    return (metrics['accuracy'],metrics['macro_f1'],metrics['per_class']['High']['recall'],metrics['balanced_accuracy'])


def choose_champion(metrics):
    eligible=[v for v in ('FT5-A','FT5-B') if metrics[v]['accuracy']>metrics['D3']['accuracy']]
    return max(eligible,key=lambda v:selection_key(metrics[v])) if eligible else 'D3'
