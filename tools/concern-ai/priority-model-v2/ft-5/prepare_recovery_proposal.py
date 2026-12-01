"""Prepare, but do not apply or execute, an FT-5 logging-only recovery patch."""
import difflib
import hashlib
import json
import math
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-5'


def safe_gradient_norm(value):
    if math.isfinite(value):return {'gradient_norm_before_clip':value,'gradient_norm_nonfinite':None}
    return {'gradient_norm_before_clip':None,'gradient_norm_nonfinite':('NaN' if math.isnan(value) else ('positive_infinity' if value>0 else 'negative_infinity'))}


def main():
    proposal=ROOT/'recovery-proposal';proposal.mkdir(exist_ok=False)
    path=HERE/'experiment.py';original=path.read_text(encoding='utf-8')
    # A single diagnostic field becomes JSON-safe. All numerical training,
    # sampling, scheduler, clipping and AMP operations remain byte-identical.
    old="'gradient_norm_before_clip':float(norm),"
    new="'gradient_norm_before_clip':float(norm) if __import__('math').isfinite(float(norm)) else None,\n            'gradient_norm_nonfinite':None if __import__('math').isfinite(float(norm)) else ('NaN' if __import__('math').isnan(float(norm)) else ('positive_infinity' if float(norm)>0 else 'negative_infinity')),"
    assert original.count(old)==1
    corrected=original.replace(old,new)
    compile(corrected,str(path),'exec')
    (proposal/'experiment.proposed.py').write_text(corrected,encoding='utf-8',newline='\n')
    (proposal/'logging-only.patch').write_text(''.join(difflib.unified_diff(original.splitlines(True),corrected.splitlines(True),fromfile='experiment.py.frozen',tofile='experiment.py.proposed')),encoding='utf-8')
    checks=[]
    for value,expected in [(5.25,5.25),(float('inf'),None),(float('-inf'),None),(float('nan'),None)]:
        record=safe_gradient_norm(value)
        assert record['gradient_norm_before_clip']==expected
        json.dumps(record,allow_nan=False)
        checks.append(record)
    evidence={'status':'PROPOSED_ONLY_NOT_APPLIED','original_execution_sha256':hashlib.sha256(path.read_bytes()).hexdigest(),
        'proposed_execution_sha256':hashlib.sha256((proposal/'experiment.proposed.py').read_bytes()).hexdigest(),
        'frozen_protocol_sha256':hashlib.sha256((ROOT/'protocol.frozen.json').read_bytes()).hexdigest(),
        'tests':checks,'training_settings_changed':False,'model_weights_changed':False,
        'requested_recovery':'Preserve failed A attempt and original code/seal; authorize one clean A retry from D3 with same frozen settings/draws/seed, then B and only then DEV60. No exact continuation possible without lost optimizer/RNG states.'}
    (proposal/'proposal.json').write_text(json.dumps(evidence,indent=2,allow_nan=False),encoding='utf-8')
    print(json.dumps({k:evidence[k] for k in ('status','original_execution_sha256','proposed_execution_sha256','frozen_protocol_sha256')},indent=2))


if __name__=='__main__':main()
