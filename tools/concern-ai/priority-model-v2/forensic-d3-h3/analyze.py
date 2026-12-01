"""Aggregate-only saved-prediction analysis. Standard library; no model execution."""
import ast
from collections import Counter, defaultdict
import csv
from datetime import datetime, timezone
import hashlib
import json
import math
from pathlib import Path
import sys

sys.dont_write_bytecode = True
HERE = Path(__file__).resolve().parent
WORKSPACE = HERE.parents[3]
ROOT = WORKSPACE/'.tmp/priority-model-v2/forensic-d3-h3'
NAMES = ('Low', 'Moderate', 'High')
DEV_SHA = '8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d'
CHECKPOINT_SHAS = {
    'D3':'f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8',
    'H3':'09af0d7b974fee4eaa16bf0274ed9f5b829b6ac2097507d706520184df24cf13'}


def sha(path):
    result = hashlib.sha256()
    with Path(path).open('rb') as stream:
        for block in iter(lambda:stream.read(1024*1024), b''):
            result.update(block)
    return result.hexdigest()


def read(path):
    return json.loads(Path(path).read_text(encoding='utf-8'))


def records(path):
    return [json.loads(s) for s in Path(path).read_text(encoding='utf-8').splitlines() if s.strip()]


def write(path, value):
    path.parent.mkdir(parents=True, exist_ok=True)
    with path.open('x', encoding='utf-8', newline='\n') as stream:
        json.dump(value, stream, indent=2, ensure_ascii=False, allow_nan=False)
        stream.write('\n')


def aggregate(items):
    transitions = [[0]*3 for _ in range(3)]
    for _,d,h in items:
        transitions[NAMES.index(d['predicted_label'])][NAMES.index(h['predicted_label'])] += 1
    n = len(items)
    dc = sum(d['predicted_label']=='High' for _,d,h in items)
    hc = sum(h['predicted_label']=='High' for _,d,h in items)
    result = {'records':n,'D3_correct_High':dc,'H3_correct_High':hc,
        'D3_High_recall':dc/n,'H3_High_recall':hc/n,'recall_change_pp':100*(hc-dc)/n,
        'lost_correct':sum(d['predicted_label']=='High' and h['predicted_label']!='High' for _,d,h in items),
        'gained_correct':sum(d['predicted_label']!='High' and h['predicted_label']=='High' for _,d,h in items),
        'both_correct':sum(d['predicted_label']=='High' and h['predicted_label']=='High' for _,d,h in items),
        'both_wrong':sum(d['predicted_label']!='High' and h['predicted_label']!='High' for _,d,h in items),
        'D3_predictions':{k:sum(d['predicted_label']==k for _,d,h in items) for k in NAMES},
        'H3_predictions':{k:sum(h['predicted_label']==k for _,d,h in items) for k in NAMES},
        'prediction_transition_matrix':transitions,
        'transition_axes':{'rows':'D3 prediction','columns':'H3 prediction','order':NAMES}}
    for model,index in (('D3',1),('H3',2)):
        result[model+'_mean_High_probability'] = sum(x[index]['probabilities']['High'] for x in items)/n
        result[model+'_mean_High_minus_Moderate_margin'] = sum(
            x[index]['probabilities']['High']-x[index]['probabilities']['Moderate'] for x in items)/n
    changes = [h['probabilities']['High']-d['probabilities']['High'] for _,d,h in items]
    result.update(mean_High_probability_change=sum(changes)/n,
        High_probability_decreased=sum(v<0 for v in changes),
        High_probability_increased=sum(v>0 for v in changes),
        High_probability_unchanged=sum(v==0 for v in changes),
        truncated_D3=sum(d['truncated'] for _,d,h in items),
        truncated_H3=sum(h['truncated'] for _,d,h in items))
    return result


def reconcile(rows, predictions, metrics):
    assert len(rows)==len(predictions)==metrics['records']==60
    by_id = {r['example_id']:r for r in rows}
    assert len(by_id)==60 and len({p['example_id'] for p in predictions})==60
    assert set(by_id)=={p['example_id'] for p in predictions}
    matrix = [[0]*3 for _ in range(3)]
    for p in predictions:
        r = by_id[p['example_id']]
        assert r['priority']==r['human_priority']==p['true_label']
        assert r['text_sha256']==p['text_sha256']==hashlib.sha256(r['concern_text'].encode()).hexdigest()
        probs = [p['probabilities'][k] for k in NAMES]
        assert all(math.isfinite(v) and 0<=v<=1 for v in probs)
        assert math.isclose(sum(probs),1,abs_tol=1e-5)
        assert p['predicted_label']==NAMES[max(range(3),key=lambda i:probs[i])]
        assert p['truncated']==(p['token_count']>256)
        matrix[NAMES.index(r['priority'].title())][NAMES.index(p['predicted_label'])] += 1
    assert matrix==metrics['confusion_matrix']
    assert math.isclose(sum(matrix[i][i] for i in range(3))/60,metrics['accuracy'],abs_tol=1e-12)
    for i,name in enumerate(NAMES):
        assert sum(matrix[i])==metrics['per_class'][name]['support']
        assert math.isclose(matrix[i][i]/sum(matrix[i]),metrics['per_class'][name]['recall'],abs_tol=1e-12)
    return {p['example_id']:p for p in predictions}


def main():
    if ROOT.exists() or (HERE/'FORENSIC_REPORT.md').exists():
        raise RuntimeError('Forensic output exists; preserve it rather than rerun/overwrite.')
    ft2 = WORKSPACE/'.tmp/priority-model-v2/ft-2'
    ft3 = WORKSPACE/'.tmp/priority-model-v2/ft-3'
    # Verify all completed evidence before analysis; no checkpoints are loaded.
    before = {}; verified = {}
    for name,folder,manifest_name in (('FT2',ft2,'completion-manifest.json'),
                                      ('FT3',ft3,'training-completion-manifest.json')):
        manifest_path = folder/manifest_name
        manifest = read(manifest_path)
        before[str(manifest_path.relative_to(WORKSPACE))] = sha(manifest_path)
        for filename,digest in manifest['files'].items():
            path = folder/filename
            assert sha(path)==digest,str(path)
            before[str(path.relative_to(WORKSPACE))] = digest
        for filename,digest in manifest['project_source_hashes'].items():
            path = WORKSPACE/f'tools/concern-ai/priority-model-v2/{name.lower().replace("ft", "ft-")}'/filename
            assert sha(path)==digest,str(path)
            before[str(path.relative_to(WORKSPACE))] = digest
        verified[name] = {'artifact_files':len(manifest['files']),
                          'source_files':len(manifest['project_source_hashes'])}
    dev_path = WORKSPACE/'.tmp/priority-model-v2/ft-1/input/development.frozen.jsonl'
    assert sha(dev_path)==DEV_SHA
    before[str(dev_path.relative_to(WORKSPACE))] = DEV_SHA
    rows = records(dev_path)
    models = {}
    for name,folder,variant in (('D3',ft2,'D'),('H3',ft3,'H')):
        checkpoint = folder/f'runs/{variant}/epoch-3'
        assert sha(checkpoint/'adapter_model.safetensors')==CHECKPOINT_SHAS[name]
        metrics = read(folder/f'runs/{variant}/DEV60-final.metrics.json')
        pred = records(folder/f'runs/{variant}/DEV60-final.predictions.jsonl')
        models[name] = {'metrics':metrics,'predictions':reconcile(rows,pred,metrics)}
    # Reuse the complete taxonomy established before FT-3. No new case-derived
    # training examples, raw text, paraphrases or per-case analysis are exported.
    category_path = WORKSPACE/'tools/concern-ai/priority-model-v2/ft-2/audit_and_prepare.py'
    tree = ast.parse(category_path.read_text(encoding='utf-8'))
    definition = next(n.value for n in ast.walk(tree) if isinstance(n,ast.Assign)
        and any(isinstance(t,ast.Name) and t.id=='categories' for t in n.targets))
    categories = ast.literal_eval(definition)
    assert sorted(i for group in categories.values() for i in group)==list(range(1,61))
    category_by_id = {f'P{i:03d}':k for k,ids in categories.items() for i in ids}
    items = [(r,models['D3']['predictions'][r['example_id']],models['H3']['predictions'][r['example_id']])
             for r in rows if r['priority']=='high']
    assert len(items)==27
    for r,d,h in items:
        assert d['token_count']==h['token_count'] and d['text_sha256']==h['text_sha256']
    buckets = {}
    for field in ('category','language_style','escalation_flag'):
        groups = defaultdict(list)
        for item in items:
            r=item[0]
            key=category_by_id[r['example_id']] if field=='category' else r[field]
            groups[key].append(item)
        buckets[field]={k:aggregate(v) for k,v in groups.items()}
        assert sum(v['records'] for v in buckets[field].values())==27
    total = aggregate(items)
    assert total['D3_correct_High']==10 and total['H3_correct_High']==5
    assert total['lost_correct']-total['gained_correct']==5
    for name,digest in before.items():
        assert sha(WORKSPACE/name)==digest,name
    write(ROOT/'preservation-before.json',before)
    result = {'created_at_utc':datetime.now(timezone.utc).isoformat(),
        'scope':'Saved D3/H3 DEV60 High-case predictions only; no new inference/training.',
        'DEV60_sha256':DEV_SHA,'checkpoint_adapter_hashes':CHECKPOINT_SHAS,
        'taxonomy_source':str(category_path.relative_to(WORKSPACE)),
        'taxonomy_sha256':sha(category_path),'taxonomy_predates_FT3':True,
        'verified_completed_evidence':verified,'High_cases':total,'breakdowns':buckets,
        'saved_all_class_reference':{k:v['metrics'] for k,v in models.items()},
        'aggregate_only':True,'case_IDs_or_text_exported':False,
        'new_model_inference':False,'training':False,'FT4_protocol_frozen':False,
        'final_test_or_UPenn_or_Stanford_test_scored':False,
        'observed_cause_vs_hypothesis':'Paired output regression is established. Training-corpus/sampling/optimization causes are not isolated by this D3-to-H3 comparison.',
        'probability_qualification':'Saved softmax outputs are uncalibrated model scores, not validated confidence or safety probabilities.',
        'human_review_qualification':'DEV60 was model-blinded but adjudication included rubric-based operational recommendations; synthetic review was guided research-team sign-off, not independent expert validation. Prior DEV60/project context was present during FT-3 generation; lexical gates/qualified origin approval are not lineage proof.'}
    write(ROOT/'aggregate-analysis.json',result)
    columns=['category','records','D3_correct_High','H3_correct_High','lost_correct','gained_correct',
             'both_correct','both_wrong','recall_change_pp','D3_mean_High_probability',
             'H3_mean_High_probability','mean_High_probability_change']
    with (ROOT/'category-comparison.csv').open('x',encoding='utf-8',newline='') as stream:
        writer=csv.DictWriter(stream,fieldnames=columns)
        writer.writeheader()
        for category,a in buckets['category'].items():
            writer.writerow({'category':category,**{k:a[k] for k in columns if k!='category'}})
    lines=['# D3 versus H3: DEV60 High forensic analysis','',
        'Analysis date: November 11, 2026 (Asia/Manila). Scope: saved predictions only; no model inference, training, threshold changes, new variants or FT-4 freeze. All previously completed evidence remains unchanged.','',
        '## Verified comparison','',
        'Matched all 60 saved predictions per model to the frozen DEV60 ID, text hash and human label, validated fixed argmax/probabilities/confusion matrices, then restricted the paired analysis to all 27 human-High cases. Input token counts match and none of these 27 cases was truncated. Both models use the same three-class vocabulary. Possible Urgent is separate human-reviewed metadata.','',
        f"D3 recognized **10/27 (37.037037%)** High cases; H3 recognized **5/27 (18.518519%)**. Net loss: five cases / **18.518519 percentage points**. Lost previously correct: **{total['lost_correct']}**; newly correct: **{total['gained_correct']}**; both correct: **{total['both_correct']}**; both wrong: **{total['both_wrong']}**.",'',
        f"Among human-High cases, D3 predicted `{total['D3_predictions']}`; H3 predicted `{total['H3_predictions']}`. These are subset distributions, not the full-cohort distributions.",'',
        'Prediction transition matrix: D3 rows / H3 columns; Low, Moderate, High. This is a paired prediction-transition matrix, not a ground-truth confusion matrix.','',
        '```text',*[' '.join(f'{v:2d}' for v in row) for row in total['prediction_transition_matrix']],'```','',
        '## Category comparison','',
        'Categories reuse the unchanged pre-FT-3 taxonomy in `ft-2/audit_and_prepare.py`; no new case-specific templates or training records were created. Counts within a category are descriptive and very small.','',
        '| Existing category | High cases | D3 correct | H3 correct | Lost correct | Gained correct |',
        '| --- | ---: | ---: | ---: | ---: | ---: |']
    for category,a in buckets['category'].items():
        lines.append(f"| {category.replace('_',' ')} | {a['records']} | {a['D3_correct_High']} | {a['H3_correct_High']} | {a['lost_correct']} | {a['gained_correct']} |")
    lines += ['', 'Regressions below mean a D3-correct High prediction became non-High; persistent errors are counted separately.','']
    for category,a in buckets['category'].items():
        if a['lost_correct'] or a['gained_correct']:
            lines.append(f"- **{category.replace('_',' ')}:** lost {a['lost_correct']}, gained {a['gained_correct']}; correct {a['D3_correct_High']} -> {a['H3_correct_High']}/{a['records']}; D3 predictions {a['D3_predictions']}, H3 {a['H3_predictions']}.")
    lines += ['', '## Language and escalation metadata','',
        '| Stratum | High cases | D3 correct | H3 correct | Lost | Gained |',
        '| --- | ---: | ---: | ---: | ---: | ---: |']
    for field in ('language_style','escalation_flag'):
        for key,a in buckets[field].items():
            lines.append(f"| {field}: {key} | {a['records']} | {a['D3_correct_High']} | {a['H3_correct_High']} | {a['lost_correct']} | {a['gained_correct']} |")
    lines += ['',
        'These are overlapping breakdowns of the same 27 cases, not independent cohorts. Language variants and scenario families are related; no inferential claim of population language accuracy is supported. Possible Urgent results describe the three-class model on that metadata subgroup, not performance of an Urgent classifier or safety detector.','',
        '## Score movement and interpretation','',
        f"Mean saved High softmax score: D3 {total['D3_mean_High_probability']:.12f}, H3 {total['H3_mean_High_probability']:.12f}; mean change {total['mean_High_probability_change']:.12f}. High score decreased in {total['High_probability_decreased']}/27 cases, increased in {total['High_probability_increased']}/27. These scores are not calibrated probabilities of safety or faculty action need.",'',
        '| Category | Mean High score D3 | Mean High score H3 | Change |','| --- | ---: | ---: | ---: |']
    for category,a in buckets['category'].items():
        lines.append(f"| {category.replace('_',' ')} | {a['D3_mean_High_probability']:.6f} | {a['H3_mean_High_probability']:.6f} | {a['mean_High_probability_change']:+.6f} |")
    dm=models['D3']['metrics'];hm=models['H3']['metrics']
    lines += ['',
        f"On the full DEV60 cohort, D3 High precision/F1 were {dm['per_class']['High']['precision']:.12f}/{dm['per_class']['High']['f1']:.12f}; H3 High precision/F1 were {hm['per_class']['High']['precision']:.12f}/{hm['per_class']['High']['f1']:.12f}. H3's perfect observed High precision comes from only five High predictions; it does not offset 22 missed High cases. Overall accuracy stayed 32/60 despite the lost High detections because non-High-class correct predictions rose from 22 to 27. Macro-F1 fell from {dm['macro_f1']:.12f} to {hm['macro_f1']:.12f}.",'',
        'The paired artifacts establish a shift in outputs; they do not identify a unique training cause. D3-to-H3 simultaneously adds the approved FT3 material, performs more optimizer updates, changes sampling exposure and uses a different learning rate from FT-2. Corpus composition, optimization effects and public/local rubric mismatch remain hypotheses, not isolated causes. H3 versus G3 is the authorized sampling ablation; neither model should be tuned further from this analysis. No alternate checkpoint, threshold or model was selected here.','',
        '## Constraints for a later FT-4 review','',
        'The category and transition counts above are the evidence available for a later protocol discussion. This analysis does not freeze any FT-4 corpus, sampling probabilities, loss, steps, learning rate, starting checkpoint or candidate-selection rule. DEV60 is now repeatedly inspected development evidence. None of its concerns, paraphrases, translations or scenario derivatives may enter training. New training sources must be independently originated and remain subject to the existing exclusion gates. An untouched, independently labeled final cohort remains necessary; no target accuracy or integration readiness follows from DEV60.','',
        result['human_review_qualification'],'',
        '## Evidence, preservation and execution','',
        '| Input | SHA-256 |','| --- | --- |',
        f'| Frozen DEV60 | `{DEV_SHA}` |',
        f"| D3 adapter/classifier | `{CHECKPOINT_SHAS['D3']}` |",
        f"| H3 adapter/classifier | `{CHECKPOINT_SHAS['H3']}` |",
        f'| Existing taxonomy source | `{sha(category_path)}` |','',
        f"Verified all FT-2 {verified['FT2']['artifact_files']} artifacts / {verified['FT2']['source_files']} source files and FT-3 {verified['FT3']['artifact_files']} artifacts / {verified['FT3']['source_files']} source files against their completion manifests. Rechecked {len(before)} protected input/source hashes after analysis. No input was modified. Checkpoints were byte-hashed, never deserialized into a model.",'',
        'Only this new analysis directory and ignored `.tmp/priority-model-v2/forensic-d3-h3/` outputs were created. No application, database, v1, FT-1/FT-2/FT-3 source/evidence, local-validation or frozen protocol was modified. No Stanford test/UPenn/future-final prediction was computed; existing historical files were read for preservation hashing only.','',
        'Exact command:','', '```powershell',
        "& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/forensic-d3-h3/analyze.py",'```','',
        'Outputs: `aggregate-analysis.json`, `category-comparison.csv`, `preservation-before.json`, `analysis-manifest.json` under the ignored analysis root; this aggregate-only report and the standard-library analysis script under the new source directory. No case IDs, concern text, rationales or per-case probability rows are exported.','']
    with (HERE/'FORENSIC_REPORT.md').open('x',encoding='utf-8',newline='\n') as stream:
        stream.write('\n'.join(lines))
    for name,digest in before.items():
        assert sha(WORKSPACE/name)==digest,name
    write(ROOT/'analysis-manifest.json',{'created_at_utc':datetime.now(timezone.utc).isoformat(),
        'input_hashes':before,'output_hashes':{str(p.relative_to(WORKSPACE)):sha(p) for p in
            (ROOT/'aggregate-analysis.json',ROOT/'category-comparison.csv',ROOT/'preservation-before.json',
             HERE/'analyze.py',HERE/'FORENSIC_REPORT.md')},
        'training_or_inference_performed':False,'FT4_protocol_frozen':False})
    print(json.dumps({'High_cases':total,'categories':buckets['category'],
        'language':buckets['language_style'],'escalation':buckets['escalation_flag'],
        'report':str(HERE/'FORENSIC_REPORT.md'),'protected_hashes_unchanged':len(before)},indent=2))


if __name__=='__main__':
    main()
