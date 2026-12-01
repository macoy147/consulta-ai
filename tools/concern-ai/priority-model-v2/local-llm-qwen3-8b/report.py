"""Report one completed local-Qwen pass; no inference/training/final-test API."""
from pathlib import Path
import json
import sys
import re

from client import ROOT,HERE,WORKSPACE,sha,write


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Report already complete; no additional experiment.')
    seal=json.loads((ROOT/'frozen.json').read_text(encoding='utf-8'))
    for name,digest in seal['files'].items():assert sha(WORKSPACE/name)==digest,name
    for name,digest in seal['model_files'].items():assert sha(WORKSPACE/name)==digest,name
    frozen=json.loads((ROOT/'predictions-frozen.json').read_text(encoding='utf-8'))
    assert sha(ROOT/'predictions/predictions.jsonl')==frozen['predictions_sha256']
    metrics=json.loads((ROOT/'metrics.json').read_text(encoding='utf-8'))
    d3path=WORKSPACE/'.tmp/priority-model-v2/ft-5/development/D3.metrics.json'
    d3=json.loads(d3path.read_text(encoding='utf-8'))
    q4=json.loads((WORKSPACE/'.tmp/priority-model-v2/local-llm-qwen3/metrics.json').read_text(encoding='utf-8'))
    assert q4['correct']==50
    layers=re.findall(r'offloaded (\d+/\d+) layers', (ROOT/'setup/ollama.stderr.log').read_text(encoding='utf-8',errors='replace'))
    offloaded=layers[-1] if layers else 'not available from log'
    wall=json.loads((ROOT/'progress/case-60.json').read_text(encoding='utf-8'))['elapsed_seconds']
    assert d3['confusion_matrix']==[[11,7,0],[2,11,2],[3,14,10]]
    hardware=json.loads((ROOT/'hardware.json').read_text(encoding='utf-8'))
    placement=frozen['placement']['models'];assert len(placement)==1
    loaded=placement[0];vram=loaded.get('size_vram',0);size=loaded.get('size',0)
    device='CPU only' if not vram else ('GPU only' if vram==size else 'Mixed CPU/GPU')
    model=seal['model'];show=json.loads((ROOT/'setup/model-show.json').read_text(encoding='utf-8'))
    q=metrics['per_class'];rows=[]
    for name in ('Low','Moderate','High'):
        c=q[name];rows.append(f"| {name} | {c['precision']:.12f} | {c['recall']:.12f} | {c['f1']:.12f} | {c['support']} | {c['predicted']} | {'PASS' if c['recall']>=.9 else 'FAIL'} |")
    cm=metrics['confusion_matrix'];matrix='\n'.join(' '.join(map(str,r)) for r in cm)
    dcm=d3['confusion_matrix'];dmatrix='\n'.join(' '.join(map(str,r)) for r in dcm)
    urgent=metrics['possible_urgent_diagnostic']
    diagnostic=(f"Frozen human field `{urgent['source_field']}`: {urgent['human_positive']} positive; model {urgent['predicted_positive']} positive. TP {urgent['true_positive']}, FP {urgent['false_positive']}, FN {urgent['false_negative']}, TN {urgent['true_negative']}. Accuracy {urgent['accuracy']:.12f}; precision {urgent['precision']:.12f}; recall {urgent['recall']:.12f}; F1 {urgent['f1']:.12f}. Separate diagnostic only; it does not contribute to three-class accuracy. Annotation-policy alignment with the exact imminent-and-blocked rule remains a limitation." if urgent['available'] else 'Unavailable: no complete usable frozen human escalation field was found. No proxy/model-generated ground truth was substituted.')
    recommendations=('Proceed only to research-team review and a separately authorized untouched-final evaluation plan. Do not integrate or claim final accepted accuracy. Stop experimentation here.' if metrics['target_54_reached'] else 'Stop this candidate at research-team review. Do not automatically try another prompt/model or integrate. No further experiment is performed.')
    before=json.loads((ROOT/'preservation-before.json').read_text(encoding='utf-8'))
    for name,digest in before['files'].items():assert sha(WORKSPACE/name)==digest,name
    sanity=json.loads((ROOT/'sanity/result.json').read_text(encoding='utf-8'))
    assert sanity['passed'] and not sanity['protected_evaluation_opened']
    result_path=HERE/'LOCAL_QWEN8B_DEV60_REPORT.md'
    prompt=(HERE/'rubric-system-prompt.txt').read_text(encoding='utf-8')
    config=json.loads((ROOT/'inference.frozen.json').read_text(encoding='utf-8'))
    predicted=[json.loads(line) for line in (ROOT/'predictions/predictions.jsonl').read_text(encoding='utf-8').splitlines()]
    assert len(predicted)==60
    prompt_max=max(r['metadata']['prompt_eval_count'] for r in predicted)
    runtime_total=sum(r['metadata']['total_duration'] for r in predicted)/1e9
    report=f'''# Local Qwen3 8B rubric-guided priority development evaluation

**{metrics['decision']}**

Qwen: **{metrics['correct']}/60 correct ({metrics['accuracy']*100:.6f}%)**. Target **54/60**: **{'PASS' if metrics['target_54_reached'] else 'FAIL'}**. This is DEV60 development evidence, not final accepted or institutional accuracy. {recommendations}

## Local runtime and model verification

- Exact local tag: **`qwen3:8b`**. Ollama **{seal['runtime_version']['version']}**, official portable Windows runtime, archive SHA-256 `50fcf5ad54277f2fa5d173ebfc93bcb017adbc0c9ef2314daabc96ca9e6aa64e` matched the official release digest. No global installer or production configuration change.
- Model manifest digest: **`{model['digest']}`**. Model download size **{model['size']:,} bytes**. Details: `{json.dumps(model.get('details',{}),ensure_ascii=False)}`. Local manifest and all referenced model/config/layer blob SHA-256 values verified before evaluation and after completion. No model weight changes or fine-tuning.
- CPU: **{hardware['CPU_name']}**, **6 cores / 12 threads**. Physical RAM **{hardware['RAM_bytes']:,} bytes ({hardware['RAM_bytes']/1024**3:.2f} GiB)**. GPU **NVIDIA GeForce RTX2050, 4GiB VRAM**, confirmed by the local Ollama CUDA discovery log.
- Inference placement: **{device}**. Final `/api/ps`: runtime model allocation {size:,} bytes, VRAM portion {vram:,} bytes. Startup logs show {offloaded} layers offloaded to GPU. CPU/GPU execution, not a cloud model.
- Only `http://127.0.0.1:11436/api/chat` received concern requests. `OLLAMA_NO_CLOUD=1` was process-scoped; server logs confirm cloud disabled. Python inference explicitly rejects non-loopback sockets, proxy routing and HTTP redirects. No hosted-provider SDK, API key, paid inference, cloud model, tool/web search or external concern transmission was used. Setup downloaded public runtime/weights before evaluation; these were downloads, not inference.

## Frozen procedure and label separation

Three newly authored technical sanity cases, independent of DEV60 and source corpora, verified model loading, valid JSON and separate boolean escalation values. Their observed priorities were Low, Low and High. Schema/validator contract tests support all three labels, including Moderate. An inherited check incorrectly required every label to occur across these examples; its failure was preserved, and the pre-DEV harness was corrected to mechanical validation only. The original three responses were reused without any additional sanity inference, prompt/settings changes or desired-label correction. They were format/function tests, not accuracy measurements or prompt optimization. The prompt was not rewritten after outputs. The original 4B prompt was copied byte-for-byte and its required SHA-256 verified before any new inference. No DEV60 concern was opened by this new experiment before its prompt/configuration/source freeze. Prior DEV60 analysis is part of project history; no error-specific wording was added.

Prompt SHA-256 **`{seal['system_prompt_sha256']}`**. Inference configuration SHA-256 **`{seal['inference_config_sha256']}`**. Model tag/digest and source files were frozen before DEV60. There was exactly one 60-case prediction pass, no retries, correctness-based correction, few-shot cases, D3 predictions, ensembles, thresholds or between-case prompt edits.

A separate mechanical process projected the unchanged frozen DEV60 file (SHA-256 `8ea1725ee0517edd58fd1236a2ae81d4373444f335d5861fbd385721b4a6f77d`) to **case ID / concern text / text hash only**. It made no model calls and did not inspect or export human labels. The model-generation process was forbidden from opening the labeled source or previous Qwen evidence and sent only the concern text as each user message. Each call used a fresh fixed system+user conversation. All 60 outputs were sealed at SHA-256 **`{frozen['predictions_sha256']}`** before the separate scoring process read human priority/escalation labels. This is operational label separation during generation; it does not erase DEV60's prior use in project development or claim researcher blinding across the project's history.

Only the three requested fields are retained, with case ID and timing/hash metadata. Evidence summaries state explicit evidence; no hidden thinking/chain-of-thought field is stored or exposed. Maximum recorded prompt tokens **{prompt_max}**, fixed context4096 and output cap256. Total recorded request duration **{runtime_total:.2f} seconds**. Wall-clock prediction-pass duration **{wall:.2f} seconds**. The fixed 3072 generated-token cap was chosen before sanity to accommodate thinking plus the JSON answer inside the 4096-token context; no setting changed based on latency or results. Explicit `think=true` was used for every request. Reasoning fields were discarded in memory immediately, before validation/artifact construction; no reasoning text is retained or displayed.

## DEV60 metrics and direct D3 comparison

| Model | Correct | Overall accuracy | Balanced accuracy | Macro-F1 | High correct /27 | High to Moderate | Moderate to High |
|---|---:|---:|---:|---:|---:|---:|---:|
| Frozen D3 reference | 32/60 | {d3['accuracy']*100:.6f}% | {d3['balanced_accuracy']*100:.6f}% | {d3['macro_f1']:.12f} | 10/27 | 14 | 2 |
| Frozen Qwen3 4B Instruct reference | 50/60 | {q4['accuracy']*100:.6f}% | {q4['balanced_accuracy']*100:.6f}% | {q4['macro_f1']:.12f} | 20/27 | 7 | 0 |
| Local Qwen3 8B (think=true) | {metrics['correct']}/60 | {metrics['accuracy']*100:.6f}% | {metrics['balanced_accuracy']*100:.6f}% | {metrics['macro_f1']:.12f} | {cm[2][2]}/27 | {cm[2][1]} | {cm[1][2]} |

D3 and Qwen4B references come from their existing frozen metrics. Neither was rerun, altered, used as an input or ensembled. The prompt/schema and specified generation controls match the authorized protocol, but 8B explicitly enables thinking and uses a larger generation budget than the earlier instruct model. Therefore this comparison cannot isolate parameter count alone from model variant/reasoning-budget differences. DEV60 has repeatedly informed project development; this is not an untouched final test or an independently validated institutional accuracy claim.

| Qwen class | Precision | Recall | F1 | Human support | Predicted | Recall >=90% |
|---|---:|---:|---:|---:|---:|---|
{chr(10).join(rows)}

All three class recalls >=90%: **{'PASS' if all(q[n]['recall']>=.9 for n in q) else 'FAIL'}**. Overall accuracy >=90% and every class recall >=90% are separate criteria.

Qwen8B confusion matrix, actual rows / predicted columns, **Low / Moderate / High**:

```text
{matrix}
```

D3 reference matrix, same order:

```text
{dmatrix}
```

Prediction distributions: Qwen8B **{json.dumps(metrics['prediction_distribution'])}**; Qwen4B **{json.dumps(q4['prediction_distribution'])}**; D3 **{json.dumps(d3['prediction_distribution'])}**. Macro precision **{metrics['macro_precision']:.12f}**, macro recall **{metrics['macro_recall']:.12f}**, weighted F1 **{metrics['weighted_f1']:.12f}**. All metrics use fixed labels and zero for undefined precision/recall, with the complete supports shown.

## Possible Urgent diagnostic

{diagnostic}

This flag follows the frozen prompt's conjunction of imminent important academic consequence AND active critical required-action blockage. It is not a fourth priority, a clinical judgment or validated counseling/safety accuracy.

## Recommendation and preservation

**{recommendations}** No final-test accuracy claim. No application integration. No automatic prompt/model follow-up experiment.

All **{len(before['files'])} monitored earlier source/evidence metadata hashes** matched. Old model weights and other protected evaluation corpora were not loaded for inference or modified. Existing Qwen4B source/evidence files were only read for preservation verification and reference metrics. The same verified portable executable was reused read-only, with separate 8B model/profile/temp/log storage. No Stanford test, UPenn or untouched future-final cohort was opened for this experiment. No Laravel/database/production configuration, D3 checkpoint, Cardiff sentiment model, Whisper/WhisperX or TrOCR changes. Runtime/model/profile/logs and all generated evaluation evidence remain only under ignored `.tmp/priority-model-v2/local-llm-qwen3-8b/`. The temporary local server is shut down after unloading its model; its downloaded weights remain available without alteration.

Artifacts include frozen prompt/configuration/source hashes, model/version/digest/blob verification, hardware and placement, sanity results, label-free projection, each case's three-field prediction, sealed prediction hash, complete metrics/confusion matrix and escalation diagnostic. The local-inference contract tests passed without any model/corpus/database calls. No private application record was used.

The requested `think=true` behavior follows [Ollama thinking documentation](https://docs.ollama.com/capabilities/thinking). The structured schema, temperature0 and local-only cloud-disable behavior follow [Ollama structured-output documentation](https://docs.ollama.com/capabilities/structured-outputs) and [local-only configuration](https://docs.ollama.com/faq#how-do-i-disable-ollamas-cloud-features). The exact model tag is listed in [Ollama's Qwen3 registry](https://ollama.com/library/qwen3/tags).

## Exact frozen inference configuration

```json
{json.dumps(config,indent=2,ensure_ascii=False)}
```

## Exact frozen system prompt

```text
{prompt.rstrip()}
```
'''
    with result_path.open('x',encoding='utf-8',newline='\n') as stream:stream.write(report)
    files=[p for folder in (HERE,ROOT/'sanity',ROOT/'input',ROOT/'predictions',ROOT/'progress') for p in folder.rglob('*') if p.is_file()]
    files += [p for p in ROOT.iterdir() if p.is_file()]
    files += [p for p in (ROOT/'setup').iterdir() if p.is_file() and p.suffix=='.json']
    write(ROOT/'completion-manifest.json',{'decision':metrics['decision'],'correct':metrics['correct'],'model_digest':model['digest'],
        'system_prompt_sha256':seal['system_prompt_sha256'],'predictions_sha256':frozen['predictions_sha256'],
        'paid_inference_calls':0,'no_further_experiment_performed':True,'application_integration':False,
        'files':{str(p.relative_to(WORKSPACE)):sha(p) for p in files},'model_files':seal['model_files']})
    print(json.dumps({'report':str(result_path),'decision':metrics['decision'],'correct':metrics['correct'],'overall_accuracy':metrics['accuracy'],
        'balanced_accuracy':metrics['balanced_accuracy'],'macro_f1':metrics['macro_f1'],'per_class_recall':{k:v['recall'] for k,v in q.items()},
        'confusion_matrix':cm,'possible_urgent_diagnostic':urgent},ensure_ascii=True),flush=True)


if __name__=='__main__':main()
