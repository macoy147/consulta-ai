"""Reconcile saved E50 predictions and publish aggregates; no model execution."""
import csv
import json
from pathlib import Path

import experiment as e
from verify_ft1 import reconcile

core=e.core
ROOT=e.ROOT
HERE=e.HERE
WORKSPACE=e.WORKSPACE


def main():
    if (ROOT/'completion-manifest.json').exists() or (HERE/'EXECUTION_REPORT.md').exists():
        raise RuntimeError('E50 report already finalized; preserve existing evidence.')
    config=e.verify_freeze()
    completed=core.json_read(ROOT/'DEV60-scoring-complete.json')
    assert completed['candidate']=='E50' and completed['scoring_runs']==1
    comparison=core.json_read(ROOT/'comparison.json')
    rows=core.read_records(e.DEV)
    predictions=core.read_records(ROOT/'E50.DEV60.predictions.jsonl')
    metrics=core.json_read(ROOT/'E50.DEV60.metrics.json')
    assert metrics==comparison['metrics']['E50']
    reconcile(rows,[dict(p,probabilities=p['ensemble_softmax_scores']) for p in predictions],metrics)
    raw={name:core.json_read(ROOT/f'{name}.DEV60.raw-logits.json') for name in e.MODELS}
    for name,artifact in raw.items():
        assert artifact['label_order']==list(core.NAMES) and len(artifact['rows'])==60
        for row,pr,r in zip(rows,predictions,artifact['rows']):
            assert (row['example_id'],row['text_sha256'])==(r['example_id'],r['text_sha256'])
            assert pr[name+'_raw_logits']==r['raw_logits']
    for p in predictions:
        averaged=e.average_logits([p['D3_raw_logits']],[p['H3_raw_logits']])[0]
        assert averaged==p['ensemble_raw_logits']
        assert p['predicted_label']==core.NAMES[e.decisions([averaged])[0]]
    assert core.json_read(ROOT/'E50.DEV60.confusion-matrix.json')=={
        'matrix':metrics['confusion_matrix'],**metrics['confusion_matrix_axes']}
    reference=comparison['metrics']
    champion='E50' if e.selection_key('E50',metrics)>e.selection_key('D3',reference['D3']) else 'D3'
    assert comparison['development_champion']==champion
    columns=['candidate','accuracy','balanced_accuracy','macro_f1']
    columns += [f'{name}_{key}' for name in core.NAMES for key in ('precision','recall','f1','support','predicted')]
    columns += ['A_overall_accuracy_90','B_all_class_recalls_90']
    with (ROOT/'development-comparison.csv').open('x',encoding='utf-8',newline='') as stream:
        writer=csv.DictWriter(stream,fieldnames=columns);writer.writeheader()
        for name in ('D3','H3','E50'):
            m=reference[name]
            r={'candidate':name,**{k:m[k] for k in ('accuracy','balanced_accuracy','macro_f1')},
               'A_overall_accuracy_90':m['criteria']['A_accuracy'],'B_all_class_recalls_90':m['criteria']['B_overall']}
            for label in core.NAMES:
                r.update({f'{label}_{k}':m['per_class'][label][k] for k in ('precision','recall','f1','support','predicted')})
            writer.writerow(r)
    sentinel=core.json_read(ROOT/'sentinel-evidence.json')
    before=core.json_read(ROOT/'preservation-before.json')
    lines=['# FT-4E E50 execution report','',
        'Completed November 11, 2026 (Asia/Manila). Exactly one fixed ensemble was evaluated once on frozen DEV60. No model training, threshold tuning, new examples, alternate weights or application integration occurred.','',
        '## Frozen models and pre-inference checks','',
        f'Base: `{core.MODEL_ID}`, revision `{core.REVISION}`. Raw logit columns are Low / Moderate / High (0 / 1 / 2). Possible Urgent remains separate metadata.','',
        '| Constituent | Checkpoint | Adapter/classifier SHA-256 |','| --- | --- | --- |']
    for name,info in e.MODELS.items():
        lines.append(f"| {name} | `{info['checkpoint']}` | `{info['adapter_sha256']}` |")
    lines += ['',
        'Both complete checkpoint-file sets matched their saved hashes. Identical saved tokenizer file hashes were verified; vocabulary, special IDs, normalization/pre-tokenization/post-processing/decoder, padding/truncation sides and sentinel encoding also matched the historical tokenizer. Both pinned training protocols record the same base revision and label mapping. The unchanged loader verified every one of the 52 adapter/classifier tensors after loading; all parameters were frozen for inference.','',
        'Five in-memory mechanical tests passed: exact equal-weight column averaging/tie behavior, a raw-logit-versus-probability-averaging counterexample, invalid schema rejection, concern_text-only/three-class contract and single-checkpoint tie preference. On three clearly marked fictional, unlabeled non-evaluation sentinel strings, each model returned exactly identical raw logits on repeated calls, including after irrelevant metadata changes. No DEV60 records were parsed during preparation.','',
        'Model input was exactly `concern_text`; labels, rationales, language and escalation fields were not tokenized. Inference retained max_length256, batch8, dynamic padding to a multiple of8, evaluation/inference mode, seed20261111 and CUDA fp16 autocast. Models were loaded sequentially to bound GPU memory.','',
        'The frozen calculation was `argmax(0.50 * D3_raw_logits + 0.50 * H3_raw_logits)`. No softmax, hard-label averaging or voting was used before mixing. Saved softmax of the averaged logits is an uncalibrated reproducibility artifact.','',
        '| Pre-DEV60 frozen artifact | SHA-256 |','| --- | --- |']
    for p in (HERE/'FROZEN_PROTOCOL.md',HERE/'experiment.py',ROOT/'config.frozen.json',ROOT/'sentinel-evidence.json',ROOT/'freeze-seal.json'):
        lines.append(f'| `{p.relative_to(WORKSPACE)}` | `{core.sha_file(p)}` |')
    lines += ['', 'The seal was written only after successful sentinel checks and before the single DEV60 inference run. Scoring refuses an existing start marker or altered frozen references.','',
        f"Environment: `{json.dumps(sentinel['environment'],ensure_ascii=False)}`.",'',
        '## Development comparison','',
        'DEV60 support: Low18 / Moderate15 / High27. D3/H3 references are historical metrics; the raw-logit constituent passes required for E50 reproduced their complete aggregate metrics exactly. Only E50 is a new candidate.','',
        '| Candidate | Accuracy | Balanced accuracy | Macro-F1 | Low recall | Moderate recall | High recall |',
        '| --- | ---: | ---: | ---: | ---: | ---: | ---: |']
    for name in ('D3','H3','E50'):
        m=reference[name]
        lines.append(f"| {name} | {m['accuracy']*100:.6f}% | {m['balanced_accuracy']*100:.6f}% | {m['macro_f1']:.12f} | {m['per_class']['Low']['recall']*100:.6f}% | {m['per_class']['Moderate']['recall']*100:.6f}% | {m['per_class']['High']['recall']*100:.6f}% |")
    lines += ['', '## E50 complete metrics','',
        f"Accuracy {metrics['accuracy']:.12f}; balanced accuracy {metrics['balanced_accuracy']:.12f}; Macro-F1 {metrics['macro_f1']:.12f}; macro precision {metrics['macro_precision']:.12f}; weighted F1 {metrics['weighted_f1']:.12f}.",'',
        '| Class | Precision | Recall | F1 | Support | Predicted |','| --- | ---: | ---: | ---: | ---: | ---: |']
    for name in core.NAMES:
        p=metrics['per_class'][name]
        lines.append(f"| {name} | {p['precision']:.12f} | {p['recall']:.12f} | {p['f1']:.12f} | {p['support']} | {p['predicted']} |")
    lines += ['', 'Confusion matrix: actual rows / predicted columns, Low / Moderate / High.','',
        '```text',*[' '.join(f'{n:2d}' for n in row) for row in metrics['confusion_matrix']],'```','',
        f"Prediction distribution: `{metrics['prediction_distribution']}`. Truncated inputs: {metrics['truncated_records']}/60.",'',
        '## Frozen development selection and acceptance','',
        'Selection order: Macro-F1, High recall, Moderate recall, balanced accuracy, simpler single checkpoint. Full-precision values were used. D3 is the incumbent and must be beaten by E50 under this order; a complete tie retains D3. No Stanford-validation scoring or extra tie-break criterion was introduced.','']
    ekey=e.selection_key('E50',metrics);dkey=e.selection_key('D3',reference['D3'])
    distinguishing=next((e.SELECTION[i] for i in range(len(ekey)) if ekey[i]!=dkey[i]),'exact tie; incumbent retained')
    lines += [f'**Development champion: {champion}.** First distinguishing E50-versus-D3 criterion: `{distinguishing}`.',
        f"E50 beats D3: **{'YES' if champion=='E50' else 'NO'}**. E50 Macro-F1 change versus D3: {metrics['macro_f1']-reference['D3']['macro_f1']:+.12f}.",'']
    lines += [f"A: overall accuracy >=90%: **{'PASS' if metrics['criteria']['A_accuracy'] else 'FAIL'}**.",'']
    for name in core.NAMES:
        lines.append(f"B-{name}: recall >=90%: **{'PASS' if metrics['criteria']['B_class_recall'][name] else 'FAIL'}**.")
    lines += ['',f"B-overall: all three recalls >=90%: **{'PASS' if metrics['criteria']['B_overall'] else 'FAIL'}**.",'',
        'For this cohort, overall90% requires54/60 correct; class recall90% requires at least17/18 Low,14/15 Moderate and25/27 High. This is development acceptance reporting only; DEV60 is repeatedly used development evidence and cannot establish independent generalization or final-test success.','',
        '## Preservation, limitations and stop boundary','',
        f'All {len(before)} protected input/source hashes matched before and after the run, including historical D3/H3 evidence, the forensic report, v1 model references and frozen DEV60. Checkpoint files and model weights were not written. All 60 E50 saved predictions were independently reconciled against source IDs/hashes, labels, raw arithmetic, fixed argmax, confusion matrix and per-class/aggregate metrics.','',
        'No training, optimizer, augmentation or new examples were used. No 60/40,70/30,class-specific weights, thresholds, calibration, voting or alternative ensemble was tried. No Stanford-test/UPenn/future-final inference was performed. No Laravel, database, production configuration, existing local-validation, concern worker, Cardiff model or production priority behavior was accessed for this experiment or modified.','',
        'The base-model constructor emits a temporary classifier-initialization warning before the saved adapter/classifier is loaded; exact tensor-equality checks verified the final loaded constituents. There were no sentinel, model-integrity, constituent-drift or scoring failures. Fixed-seed CUDA bitwise replay across environments is not guaranteed. E50 uses twice the constituent inference work and is a development candidate only; these results do not establish clinical, safety-risk, counseling or validated UCLM accuracy.','',
        'Human-review qualifications from earlier experiments remain unchanged: guided research-team sign-off is not independent expert validation; prior DEV60/project context and qualified origin attestations do not prove generation lineage. No evaluation-derived training material was created here.','',
        'Stop after this comparison. No model integration, alternative ensemble, additional tuning or untouched-final evaluation is authorized.','',
        '## Files, commands and machine evidence','',
        'New source files only under `tools/concern-ai/priority-model-v2/ft-4e/`: `FROZEN_PROTOCOL.md`, `experiment.py`, `test_contracts.py`, `report.py`, `EXECUTION_REPORT.md`. All machine evidence remains in ignored `.tmp/priority-model-v2/ft-4e/`. Existing historical reports/protocols were not edited.','',
        'Exact commands from the repository root:','', '```powershell']
    for script in ('test_contracts.py','experiment.py prepare','experiment.py score','report.py'):
        lines.append("& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4e/"+script)
    lines += ['```','',
        'Machine evidence includes the frozen config/seal, sentinel results, preservation snapshot, single-run start/completion markers, both raw-logit artifacts, E50 predictions/metrics/confusion matrix, full-precision comparison JSON/CSV and final completion manifest. Raw concern text is not exported.','']
    report=HERE/'EXECUTION_REPORT.md'
    with report.open('x',encoding='utf-8',newline='\n') as stream:stream.write('\n'.join(lines))
    e.verify_freeze()
    files={str(p.relative_to(ROOT)):core.sha_file(p) for p in ROOT.iterdir() if p.is_file()}
    core.write_json(ROOT/'completion-manifest.json',{'completed_at_utc':core.now(),'candidate':'E50',
        'development_champion':champion,'E50_beats_D3':champion=='E50','files':files,
        'source_hashes':{p.name:core.sha_file(p) for p in HERE.iterdir() if p.is_file()},
        'protected_input_hashes_matched':len(before),'saved_E50_predictions_verified':60,
        'mechanical_tests_passed':5,'sentinel_checks_passed':True,'constituent_metrics_match_historical':True,
        'scoring_runs':1,'training':False,'final_test_evaluated':False,'application_integrated':False},exclusive=True)
    print(json.dumps({'report':str(report),'development_champion':champion,'E50':metrics,
        'protected_inputs_unchanged':len(before),'saved_predictions_verified':60},indent=2))


if __name__=='__main__':main()
