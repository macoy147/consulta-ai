"""Final reporting only; no inference, tuning or improvement/error-case analysis."""
from pathlib import Path
import json
import re

from method import ROOT,HERE,WORKSPACE,MODEL,MODEL_DIGEST,sha,load,write,rows


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Final evaluation report already sealed. Stop.')
    seal=load(ROOT/'frozen-final-run.json');pseal=load(ROOT/'predictions-frozen.json')
    cohort=load(ROOT/'cohort-check.json');m=load(ROOT/'metrics.json');hardware=load(ROOT/'hardware.json')
    for name,digest in seal['files'].items():assert sha(WORKSPACE/name)==digest,name
    for name,digest in seal['model_files'].items():assert sha(WORKSPACE/name)==digest,name
    preservation=load(ROOT/'v02-preservation-before.json')
    for name,digest in preservation['files'].items():assert sha(WORKSPACE/name)==digest,name
    assert sha(ROOT/'predictions/predictions.jsonl')==pseal['predictions_sha256']
    assert sha(ROOT/'protected/final90.gold.jsonl')==seal['gold_sha256']
    assert sha(cohort['source_path'])==cohort['source_sha256']
    assert sha(ROOT/'protected/CONSULTA_AI_FINAL90_FROZEN_READY_FOR_QWEN.xlsx')==cohort['source_sha256']
    assert load(ROOT/'cleanup.json')['server_stopped']
    verification=load(ROOT/'results/workbook-verification.json');assert verification['rows']==90 and verification['visual_review_passed']
    workbook=Path(verification['workbook']);assert workbook.exists()
    values=rows(ROOT/'predictions/predictions.jsonl');assert len(values)==90
    for p in values:assert 'priority' not in p['extraction'] and 'thinking' not in p['metadata']
    placement=pseal['placement']['models'];assert len(placement)==1
    loaded=placement[0];vram=loaded.get('size_vram',0);size=loaded.get('size',0)
    device='CPU only' if not vram else 'GPU only' if vram==size else 'Mixed CPU/GPU'
    log=(ROOT/'setup/ollama.stderr.log').read_text(encoding='utf-8',errors='replace')
    assert 'Ollama cloud disabled: true' in log
    layers=re.findall(r'offloaded (\d+/\d+) layers',log)
    elapsed=load(ROOT/'progress/case-090.json')['elapsed_seconds']
    matrix=m['confusion_matrix'];u=m['possible_urgent'];per=m['per_class']
    perlines='\n'.join(f"{name} — Precision: {per[name]['precision']:.12f} | Recall: {per[name]['recall']:.12f} | F1: {per[name]['f1']:.12f} | Support: {per[name]['support']}" for name in ('Low','Moderate','High'))
    errors='\n'.join(f"- {name}: {count}" for name,count in m['error_directions'].items())
    text=f'''# CONSULTA.AI FINAL90 — FROZEN HELD-OUT EVALUATION

Cases evaluated: 90

## PRIORITY CLASSIFICATION

Correct: {m['correct']}/90  
Incorrect: {m['incorrect']}/90  
Overall Accuracy: {m['accuracy']*100:.6f}%  
Balanced Accuracy: {m['balanced_accuracy']*100:.6f}%  
Macro Precision: {m['macro_precision']:.12f}  
Macro Recall: {m['macro_recall']:.12f}  
Macro F1: {m['macro_f1']:.12f}

Expected benchmark: 90.00% (81/90)  
Benchmark status: **{m['benchmark_status']}**  
**{m['benchmark_statement']}**

Per-class (precision/recall/F1 on0–1 scale):

{perlines}

Confusion Matrix, actual rows / predicted columns, **Low / Moderate / High**:

```text
{chr(10).join(' '.join(map(str,r)) for r in matrix)}
```

Error directions:

{errors}

Prediction distribution: `{json.dumps(m['prediction_distribution'])}`.

## POSSIBLE URGENT

Positive class: Yes. This is separate from priority accuracy, not a fourth class.

TP: {u['TP']}  
FP: {u['FP']}  
FN: {u['FN']}  
TN: {u['TN']}  
Precision: {u['precision']:.12f}  
Recall: {u['recall']:.12f}  
F1: {u['f1']:.12f}  
Accuracy: {u['accuracy']*100:.6f}%

## FINAL INTERPRETATION

The frozen Qwen3 4B + deterministic Rubric v2.1 hybrid v0.2 method **{'reached' if m['correct']>=81 else 'did not reach'}** the expected90% overall Priority benchmark on the90 selected frozen Final90 cases. Its held-out Final90 accuracy is **{m['correct']}/90 = {m['accuracy']*100:.6f}%**. The earlier85/90 =94.444444% CAL90 result remains development/calibration performance and was not used as final accuracy or to select this run.

This is the one-time result on the user-designated frozen held-out cohort. Workbook novelty/finalization fields are recorded attestations, not a new independent proof of authoring lineage or expert validation. The evaluation did not perform source-family screening, case replacement or post-result label review. Results do not establish accuracy for all student populations or clinical/safety-risk assessment. Neither the benchmark nor any errors trigger a system change. No prediction, prompt, rule, schema, setting, model or label was modified after comparison. No alternative run was selected. No training, tuning, integration or improvement analysis follows this report.

## SOURCE AND LABEL SEPARATION

Source: `CONSULTA_AI_FINAL90_FROZEN_READY_FOR_QWEN.xlsx`, Master Review, only Keep for Final90?=Yes. All90 selected IDs were unique and concerns nonblank. Source labels exactly matched39 Low /21 Moderate /30 High and7 Urgent Yes /83 No. Recorded language metadata: `{json.dumps(cohort['language_metadata_counts'])}`. The excluded rows were never inferred. No source text, label or selection was rewritten.

Intake calculated aggregate counts in a separate mechanical process without displaying individual labels. The inference-only JSONL contained exactly Candidate ID and Student Concern. Candidate ID tracked saved results; Qwen received only the exact frozen system prompt plus original concern text, fresh per case. No language tag, reviewer labels, final labels, rationale, novelty/status, expected class or prior prediction was supplied. The generation process was denied gold/XLSX files and historical protected corpora. All90 raw extractions and deterministic decisions were saved and sealed before scoring opened individual human labels. No retries, manual corrections or case-specific exceptions occurred.

Novelty field values: `{json.dumps(cohort['novelty_field_counts'])}`. Review status values: `{json.dumps(cohort['review_status_counts'])}`. These frozen source decisions were used as provided; no reviewer credentials or independent validation claim was fabricated.

Source SHA-256: `{cohort['source_sha256']}`.  
Gold SHA-256: `{seal['gold_sha256']}`.  
Inference-only SHA-256: `{cohort['input_sha256']}`.  
Sealed prediction SHA-256: `{pseal['predictions_sha256']}`.  
Authorization text SHA-256: `{cohort['request_sha256']}`.

## EXACT FROZEN METHOD REUSE

The actual unchanged v0.2 functions `client.extract`, `decision.decide`, `decision.resolve` and `decision.metrics` were imported from their original source paths and hash-checked. The frozen v0.2 consistency resolution and imminent-critical-blockage derivation were retained; a simpler raw-flag/v0.1 rule was not substituted. Raw booleans/excerpts and effective flags are both retained in the machine-readable predictions, and the results table includes all11 raw flags plus effective-signal audit fields.

Exact model: `{MODEL}`. Digest: `{MODEL_DIGEST}`. Quantization: {seal['model']['details']['quantization_level']}. Model size: {seal['model']['size']:,}bytes. Runtime: Ollama{seal['runtime_version']['version']}. All model blobs matched before/after evaluation; prior files were copied unchanged into an isolated store. No new download, model switch or model fine-tuning.

Identical configuration: temperature0, seed20261111, context4096, output cap2048, six CPU threads, think=false, same structured schema, no conversation history/examples/labels, no correctness-based retries. Endpoint remains `http://127.0.0.1:11438`; cloud disabled and confirmed in logs. The client rejects proxies/redirects and the inference process permits only the owned loopback destination. No cloud/paid inference API or external concern transmission. Hidden reasoning was discarded and is not stored/displayed.

Prompt SHA-256: `{seal['prompt_sha256']}`.  
Schema SHA-256: `{seal['schema_sha256']}`.  
Inference configuration SHA-256: `{seal['configuration_sha256']}`.  
Decision specification SHA-256: `{seal['decision_specification_sha256']}`.

CPU: {hardware['CPU']}, {hardware['logical_threads']}logical threads; RAM {hardware['RAM_bytes']:,}bytes. GPU: {hardware['GPU']}. Actual placement: **{device}**, {layers[-1] if layers else 'unrecorded'}layers offloaded; VRAM allocation {vram:,}bytes. Prediction-pass wall time: **{elapsed:.2f}seconds ({elapsed/60:.2f}minutes)**. Maximum prompt tokens {max(p['metadata']['prompt_eval_count'] for p in values)}; maximum generated tokens {max(p['metadata']['eval_count'] for p in values)}. Frozen completion/context checks were applied without changing settings.

Raw routine/current-impact contradictions: {m['raw_contradictions']}. Evidence-contract defects: `{json.dumps(m['evidence_contract_defect_counts'])}`, across {m['records_with_evidence_defects']}records. These diagnostics are separate from accuracy; no excerpt or flag was repaired and no error analysis for method improvement was performed.

## RESULTS AND PRESERVATION

Results workbook: `{workbook.relative_to(WORKSPACE).as_posix()}`.  
Results CSV: `{(ROOT/'results/CONSULTA_AI_FINAL90_QWEN_V02_RESULTS.csv').relative_to(WORKSPACE).as_posix()}`.

Both contain Candidate ID, language metadata, exact concern, all11 evidence flags, predicted/human priority, priority correctness, predicted/human Possible Urgent and escalation correctness. Full raw excerpts, model timings, effective flags and consistency derivations remain in sealed JSON artifacts. The frozen review workbook was not overwritten.

All **{len(preservation['files'])} permanent v0.2 reference hashes** matched after evaluation. Source workbook SHA remained unchanged. Only new isolated final-evaluation source/documents and ignored artifacts were created. No CAL90 rerun, DEV60, Stanford/UPenn or FT concern access, working database/service or Laravel/configuration changes occurred. The owned local server was unloaded/stopped after the completed pass. Source/method/data/output hashes are recorded in completion-manifest.json. Stop here; no further evaluation or system changes are authorized by this result.
'''
    path=HERE/'FINAL90_HELDOUT_REPORT.md'
    with path.open('x',encoding='utf-8',newline='\n') as f:f.write(text)
    files=[p for p in HERE.iterdir() if p.is_file()]+[p for p in ROOT.iterdir() if p.is_file()]
    for directory in ('input','protected','predictions','progress','setup','method-reference','results'):
        files += [p for p in (ROOT/directory).rglob('*') if p.is_file() and p.suffix!='.log']
    write(ROOT/'completion-manifest.json',{'purpose':'FINAL90 one-time frozen held-out evaluation','correct':m['correct'],'total':90,
        'accuracy':m['accuracy'],'benchmark_status':m['benchmark_status'],'method_unchanged':True,
        'source_workbook_unchanged':True,'permanent_v02_hashes_matched':len(preservation['files']),
        'model_inference_cases':90,'retries':0,'no_tuning_or_further_experiment':True,
        'files':{str(p.relative_to(WORKSPACE)):sha(p) for p in files},'model_files':seal['model_files']})
    print('CONSULTA.AI FINAL90 — FROZEN HELD-OUT EVALUATION')
    print(json.dumps({'correct':m['correct'],'incorrect':m['incorrect'],'accuracy':m['accuracy'],
        'balanced_accuracy':m['balanced_accuracy'],'macro_precision':m['macro_precision'],'macro_recall':m['macro_recall'],
        'macro_f1':m['macro_f1'],'per_class':per,'confusion_matrix':matrix,'error_directions':m['error_directions'],
        'possible_urgent':u,'benchmark_status':m['benchmark_status'],'report':str(path),'workbook':str(workbook)}),flush=True)


if __name__=='__main__':main()
