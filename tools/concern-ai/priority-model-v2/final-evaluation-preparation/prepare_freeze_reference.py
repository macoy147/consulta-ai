"""Verify and reference the permanent v0.2 seal; no model/corpus evaluation."""
from datetime import datetime,timezone
import hashlib
import json
from pathlib import Path

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/final-evaluation-preparation'
V02=WORKSPACE/'.tmp/priority-model-v2/phase2-hybrid-v0.2'


def sha(path):
    result=hashlib.sha256()
    with Path(path).open('rb') as stream:
        for chunk in iter(lambda:stream.read(1024*1024),b''):result.update(chunk)
    return result.hexdigest()


def main():
    target=ROOT/'v02-permanent-freeze-reference.json'
    if target.exists():raise SystemExit('Reference exists. Preserve it; inspect current preparation state.')
    completion=json.loads((V02/'completion-manifest.json').read_text(encoding='utf-8'))
    seal=json.loads((V02/'frozen.json').read_text(encoding='utf-8'))
    assert completion['decision']=='HYBRID RUBRIC v0.2 CALIBRATION TARGET REACHED'
    assert completion['correct']==85
    files={**completion['files'],**completion['model_files']}
    files[str((V02/'completion-manifest.json').relative_to(WORKSPACE))]=sha(V02/'completion-manifest.json')
    for name,digest in files.items():
        path=(WORKSPACE/name).resolve()
        # The frozen manifest references only its method and CAL90 artifacts.
        # Never follow another manifest into unrelated protected corpora.
        assert path.is_relative_to(V02) or path.is_relative_to(WORKSPACE/'tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2')
        assert sha(path)==digest,name
    ROOT.mkdir(parents=True,exist_ok=True)
    reference={'recorded_at_utc':datetime.now(timezone.utc).isoformat(),
        'policy':'v0.2 permanently frozen; no prompt/rule/schema/config/model/CAL90 changes and no CAL90 rerun. Preparation only, no DEV60 access.',
        'freeze_type':'Content-hash preservation and explicit research policy. No claim of operating-system write protection.',
        'existing_v02_directory_modified':False,'hashes_verified':len(files),
        'model_digest':seal['model_digest'],'prompt_sha256':seal['prompt_sha256'],
        'schema_sha256':seal['schema_sha256'],'inference_configuration_sha256':seal['configuration_sha256'],
        'decision_specification_sha256':seal['decision_specification_sha256'],
        'CAL90_workbook_sha256':seal['workbook_sha256'],'CAL90_gold_sha256':seal['gold_sha256'],
        'calibration_reference_only':{'correct':85,'total':90,'not_rescored':True},
        'method_or_model_executed':False,'protected_corpus_comparison_performed':False,
        'files':files}
    with target.open('x',encoding='utf-8') as stream:json.dump(reference,stream,indent=2)
    print(json.dumps({'v02_hashes_verified':len(files),'v02_changed':False,'model_inference_calls':0,'CAL90_rerun':False,'DEV60_accessed':False,'freeze_reference_sha256':sha(target)}))


if __name__=='__main__':main()
