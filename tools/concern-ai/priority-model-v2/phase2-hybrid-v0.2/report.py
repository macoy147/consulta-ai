"""Report the single sealed calibration run; never calls a model."""
import json
from pathlib import Path
import re

from client import ROOT,HERE,WORKSPACE,CONFIG,sha,write,MODEL,MODEL_DIGEST


def load(path):return json.loads(Path(path).read_text(encoding='utf-8-sig'))


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Report already completed. No further experiment.')
    seal=load(ROOT/'frozen.json');approved=load(ROOT/'approval.json');metrics=load(ROOT/'metrics.json')
    baseline_root=WORKSPACE/'.tmp/priority-model-v2/phase2-hybrid/cal90-approved-run'
    baseline=load(baseline_root/'metrics.json');assert baseline['correct']==79
    preservation=load(ROOT/'v0.1-preservation-before.json')
    for name,digest in preservation['files'].items():assert sha(WORKSPACE/name)==digest,name
    consistency=metrics['consistency_validation']
    predictions=load(ROOT/'predictions-frozen.json');hardware=load(ROOT/'hardware.json')
    for name,digest in seal['files'].items():assert sha(WORKSPACE/name)==digest,name
    for name,digest in seal['model_files'].items():assert sha(WORKSPACE/name)==digest,name
    assert sha(ROOT/'predictions/predictions.jsonl')==predictions['predictions_sha256']
    assert sha(ROOT/'protected/cal90.gold.jsonl')==seal['gold_sha256']
    assert sha(approved['workbook_original_path'])==approved['workbook_sha256']
    assert load(ROOT/'cleanup.json')['server_stopped']
    analysis=load(ROOT/'error-analysis.json')
    output=[json.loads(line) for line in (ROOT/'predictions/predictions.jsonl').read_text(encoding='utf-8').splitlines()]
    assert len(output)==90
    placement=predictions['placement']['models'];assert len(placement)==1
    device=placement[0];vram=device.get('size_vram',0);size=device.get('size',0)
    mode='CPU only' if not vram else 'GPU only' if size==vram else 'Mixed CPU/GPU'
    stderr=(ROOT/'setup/ollama.stderr.log').read_text(encoding='utf-8',errors='replace')
    offloaded=re.findall(r'offloaded (\d+/\d+) layers',stderr)
    assert 'Ollama cloud disabled: true' in stderr
    layers=offloaded[-1] if offloaded else 'not recorded'
    elapsed=load(ROOT/'progress/case-90.json')['elapsed_seconds']
    request_duration=sum(r['metadata']['total_duration'] for r in output)/1e9
    maximum_prompt=max(r['metadata']['prompt_eval_count'] for r in output)
    maximum_output=max(r['metadata']['eval_count'] for r in output)
    q=metrics['per_class'];cm=metrics['confusion_matrix'];urgent=metrics['possible_urgent']
    per='\n'.join(f"| {name} | {q[name]['precision']:.12f} | {q[name]['recall']:.12f} | {q[name]['f1']:.12f} | {q[name]['support']} | {q[name]['predicted']} | {'PASS' if q[name]['recall']>=.9 else 'FAIL'} |" for name in ('Low','Moderate','High'))
    language='\n'.join(f"| {name} | {v['correct']}/{v['total']} | {v['accuracy']*100:.6f}% |" for name,v in metrics['per_language'].items())
    patterns='\n'.join(f"- **{item['name']}**: {item['count']} records. {item['finding']} Cases: {', '.join(item['case_ids'])}." for item in analysis['categories']) or 'No classification or escalation errors found; excerpt validation still reported separately.'
    prompt=(HERE/'extraction-prompt.txt').read_text(encoding='utf-8')
    target=metrics['correct']>=81
    recommendation='Freeze the v0.2 method and evidence. Do not tune CAL90 again, run DEV60 or the final test, or integrate. Preparation of an untouched final evaluation set is a later separately authorized task.' if target else 'Stop and return the frozen error analysis for research-team review. No v0.3, prompt/rule changes, retries or further experiment is authorized automatically.'
    report=f'''# Hybrid Rubric Method v0.2 calibration report

**{metrics['decision']}**

**{metrics['correct']}/90 correct ({metrics['accuracy']*100:.6f}%)**. Primary target81/90: **{'PASS' if target else 'FAIL'}**. This is calibration development evidence, not final accepted or institutional accuracy. {recommendation}

## CAL90 reconciliation and approval

The exact current workbook was preserved without regeneration, paraphrasing, relabeling or rewriting. Ninety unique Case IDs, ninety unique scenario-family IDs and ninety unique source groups were verified. All current concern hashes match the humanization log and its current-hash register; all pre-humanization hashes also reconcile. Explicit Human final priority and Human Possible Urgent cells exist for all90 cases and agree with the humanization log. No proposed-label fallback was used.

Actual approved distribution: **Low {approved['class_distribution']['Low']}, Moderate {approved['class_distribution']['Moderate']}, High {approved['class_distribution']['High']}**. Possible Urgent **Yes {approved['possible_urgent_distribution']['Yes']}, No {approved['possible_urgent_distribution']['No']}**. Languages **{json.dumps(approved['language_distribution'])}**. Final classes were not forced back to30/30/30.

Whole-workbook research-team approval dated2026-11-12 is recorded from the supplied instruction at SHA-256 `{approved['request_sha256']}`. Administrative blanks were preserved and were not treated as rejection: `{json.dumps(approved['blank_administrative_cells'])}`. This is a new explicitly authorized intake workflow; the old draft gate and historical source were not modified.

The cases were initially researcher/AI-assisted authored, received a humanization pass, and priority/escalation decisions were manually reviewed/corrected and research-team approved. **Research-team validation, NOT independent expert validation.** No reviewer credentials or missing row-level signatures were invented. Prior generator project context remains a lineage limitation; approval is not proof of independently blinded scenario generation.

- Workbook SHA-256: `{approved['workbook_sha256']}`.
- Approval manifest SHA-256: `{seal['approval_manifest_sha256']}`.
- Frozen gold SHA-256: `{seal['gold_sha256']}`.
- Sealed extraction/prediction SHA-256: `{predictions['predictions_sha256']}`.

## Local model and frozen method

Local **Ollama {seal['runtime_version']['version']}**, exact model **`{MODEL}`**, digest **`{MODEL_DIGEST}`**. Quantization **{seal['model']['details']['quantization_level']}**, model size **{seal['model']['size']:,} bytes**. Prior verified model files were copied unchanged into a separate store, and all model/config/manifest blob hashes verified before and after execution. No download, model modification or fine-tuning.

The v0.2 store uses the verified canonical registry manifest copied unchanged from v0.1. No fresh manifest repair, model replacement, public download or settings search occurred.

Only `http://127.0.0.1:11438` was available to inference; cloud disabled with process-scoped `OLLAMA_NO_CLOUD=1`, confirmed by the server log. No hosted-provider SDK, API key, cloud model, paid/metered inference or external concern transmission was used. Proxy routing and redirects are disabled; generation's socket guard refuses non-loopback destinations. The owned server was unloaded and stopped after this run. No global environment or production configuration changed.

CPU **{hardware['CPU']}**, 6 physical cores / {hardware['logical_CPU_threads']} logical threads. RAM **{hardware['RAM_bytes']:,} bytes ({hardware['RAM_bytes']/1024**3:.2f}GiB)**. GPU **{hardware['GPU']}**. Actual placement **{mode}**, {layers} layers offloaded; model runtime allocation {size:,} bytes, VRAM portion {vram:,} bytes. Prediction-pass wall time **{elapsed:.2f}seconds ({elapsed/60:.2f}minutes)**; sum of request durations **{request_duration:.2f}seconds**.

Temperature0, seed20261111, context{CONFIG['options']['num_ctx']}, output cap{CONFIG['options']['num_predict']}, CPU threads{CONFIG['options']['num_thread']}, explicit think=false, structured JSON, fresh fixed system+concern only, no history/examples/labels/previous predictions. Maximum recorded prompt tokens {maximum_prompt}; maximum generated tokens {maximum_output}. No setting changed after results. Hidden reasoning was discarded if present and is not stored/displayed. Unit contracts used synthetic in-memory fixtures, no extra model sanity/evaluation call.

Before the v0.2 pass, the model, prompt, schema, configuration, decision specification, unchanged data registration, preregistration and source were frozen. The entire v0.1 extraction prompt remains an exact byte prefix; only the authorized general A-E consistency clarifications were appended. Schema and all generation options match v0.1; only the owned loopback endpoint differs. This is one preregistered combined prompt/rule revision, not an ablation separating their effects. CAL90 had already informed development; preregistration occurred before this rerun, not before the project first saw CAL90. This is reused calibration evidence, not untouched final-test performance. Intake calculated approved distributions separately; the generation process could not open XLSX/gold labels, previous predictions, DEV60, Stanford/UPenn or FT corpora. All90 extractions and programmatic decisions were sealed before scoring. No manual output correction, threshold, retry or second pass.

- Extraction prompt SHA-256: `{seal['prompt_sha256']}`.
- Schema SHA-256: `{seal['schema_sha256']}`.
- Inference configuration SHA-256: `{seal['configuration_sha256']}`.
- Deterministic specification SHA-256: `{seal['decision_specification_sha256']}`.

Qwen outputs only the eleven boolean/evidence objects. The decision code preserves raw flags and first logs the raw routine-only/current-impact contradiction. Routine-only forces effective current impact false. Then the authorized conjunction of imminent consequence and active critical blockage derives effective critical-deadline-blocker and current impact true. Priority uses the effective flags: High if effective current impact and any High indicator, otherwise Moderate if effective current impact, otherwise Low. This ordered derivation has no case-ID, label, language or previous-prediction input. Possible Urgent remains the raw conjunction and is separate from class. Excerpt defects never alter flags. Raw extraction and effective/derived flags remain separately auditable.

## Frozen v0.1 versus v0.2 comparison

| Method | Correct | Overall accuracy | Balanced accuracy | Macro-F1 |
|---|---:|---:|---:|---:|
| Frozen v0.1 | 79/90 | {baseline['accuracy']*100:.6f}% | {baseline['balanced_accuracy']*100:.6f}% | {baseline['macro_f1']:.12f} |
| v0.2 | {metrics['correct']}/90 | {metrics['accuracy']*100:.6f}% | {metrics['balanced_accuracy']*100:.6f}% | {metrics['macro_f1']:.12f} |

All **{len(preservation['files'])} v0.1 artifact/model hashes** matched after v0.2 execution. No prior predictions were supplied to Qwen or substituted for this new pass.

## Consistency and evidence validation

Raw routine-only/current-impact contradictions: **{consistency['raw_contradiction_count']} records**. Their IDs and the complete effective-flag trace are saved in `consistency-summary.pre-score.json` and each prediction artifact. These were computed and sealed before gold scoring. Imminent-blockage derivation applied in **{consistency['imminent_blockage_derivation_count']} records**; it changed at least one effective signal in **{consistency['derived_signal_change_count']} records**. Routine-only co-occurring with imminent blockage: **{consistency['routine_only_with_imminent_blockage_count']} records**. If that combination occurs, the preregistered order applies routine consistency first and the requested safety derivation second; it is not resolved using a label.

Evidence-contract defects: **{sum(metrics['grounding_validation_issue_counts'].values())} field-level defects across {metrics['records_with_grounding_issues']} records**, by type `{json.dumps(metrics['grounding_validation_issue_counts'])}`. The exact substring check does not normalize case or whitespace, and no evidence defect changes the flags or priority. FALSE evidence must be empty. Defects remain defects even if the class is correct; raw strings were not repaired.

## Calibration metrics

| Metric | Result |
|---|---:|
| Correct | {metrics['correct']}/90 |
| Overall accuracy | {metrics['accuracy']*100:.6f}% |
| Balanced accuracy | {metrics['balanced_accuracy']*100:.6f}% |
| Macro-F1 | {metrics['macro_f1']:.12f} |
| Macro precision | {metrics['macro_precision']:.12f} |

| Class | Precision | Recall | F1 | Human support | Predicted | Recall >=90% |
|---|---:|---:|---:|---:|---:|---|
{per}

Every class recall>=90%: **{'PASS' if all(v['recall']>=.9 for v in q.values()) else 'FAIL'}**. This is separate from the primary overall target. High recall is **{q['High']['recall']*100:.6f}% ({cm[2][2]}/{q['High']['support']})**; any weakness remains visible regardless of the overall outcome.

Confusion matrix, actual rows / predicted columns, Low / Moderate / High:

```text
{chr(10).join(' '.join(map(str,r)) for r in cm)}
```

Prediction distribution: **{json.dumps(metrics['prediction_distribution'])}**. Priority error routes: `{json.dumps(metrics['priority_error_routes'])}`. Low to Moderate: **{cm[0][1]}**; High to Moderate: **{cm[2][1]}**.

## Per-language accuracy

| Language style | Correct / total | Accuracy |
|---|---:|---:|
{language}

Small fictional language strata are calibration evidence, not independently validated Cebuano/Taglish or institutional accuracy.

## Possible Urgent diagnostic

TP **{urgent['TP']}**, FP **{urgent['FP']}**, FN **{urgent['FN']}**, TN **{urgent['TN']}**. Precision **{urgent['precision']:.12f}**, recall **{urgent['recall']:.12f}**, F1 **{urgent['f1']:.12f}**. Human positives {urgent['human_positive']}; predicted positives {urgent['predicted_positive']}. This field is not a fourth class and does not affect three-class accuracy. No clinical or safety-risk validation is claimed.

## Frozen-output error analysis

Grounding defects: **{metrics['records_with_grounding_issues']} records**, issue counts `{json.dumps(metrics['grounding_validation_issue_counts'])}`. Excerpts were checked literally, without normalization or manual correction. Invalid/missing excerpts are not represented as verified supporting quotations. A correct priority does not prove that every evidence signal is correct.

{patterns}

{analysis['qualification']}

The approved workbook supplies priority/escalation ground truth, not eleven independently human-annotated evidence flags. Error routes and post-hoc concern review identify candidate extraction failures and rubric boundary issues; they do not establish per-boolean precision/recall or reveal hidden model reasoning. No errors were used to revise the prompt, schema, rules, settings or labels.

## Preservation and stop boundary

{recommendation} There was no DEV60 access, Stanford test, UPenn, FT training-corpus use, future-final access, Qwen fine-tuning, application integration, database access or production configuration change. The entire frozen v0.1 method, prompt, predictions, reports and models were preserved unchanged, as verified by their recorded hashes. No v0.3 was created or run. Only new experiment source/documents were added; generated evidence remains in ignored `{ROOT.relative_to(WORKSPACE).as_posix()}`. Exact commands are in README.md; source/data/evaluation hashes are in the completion manifest. No additional model or experiment is performed after this report.

## Exact frozen extraction prompt

```text
{prompt.rstrip()}
```
'''
    path=HERE/'V02_CALIBRATION_REPORT.md'
    with path.open('x',encoding='utf-8',newline='\n') as stream:stream.write(report)
    files=[p for p in HERE.iterdir() if p.is_file()]
    files += [p for p in ROOT.iterdir() if p.is_file()]
    for directory in ('input','protected','predictions','progress','setup'):
        files += [p for p in (ROOT/directory).rglob('*') if p.is_file() and p.suffix not in ('.log',)]
    write(ROOT/'completion-manifest.json',{'decision':metrics['decision'],'correct':metrics['correct'],
        'records':90,'model_digest':MODEL_DIGEST,'prompt_sha256':seal['prompt_sha256'],
        'prediction_sha256':predictions['predictions_sha256'],'paid_inference_calls':0,
        'no_further_experiment_performed':True,'v0_1_preservation_hashes_matched':len(preservation['files']),'files':{str(p.relative_to(WORKSPACE)):sha(p) for p in files},
        'model_files':seal['model_files']})
    print(json.dumps({'report':str(path),'decision':metrics['decision'],'correct':metrics['correct'],
        'accuracy':metrics['accuracy'],'balanced_accuracy':metrics['balanced_accuracy'],'macro_f1':metrics['macro_f1'],
        'per_class':q,'consistency_validation':consistency,'per_language':metrics['per_language'],'possible_urgent':urgent,'duration_seconds':elapsed}),flush=True)


if __name__=='__main__':main()
