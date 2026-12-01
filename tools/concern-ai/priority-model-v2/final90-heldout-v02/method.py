"""Read-only binding to the actual permanently frozen v0.2 implementation."""
import hashlib
import importlib
import json
import os
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/final90-heldout-v02'
V02_SOURCE=WORKSPACE/'tools/concern-ai/priority-model-v2/phase2-hybrid-v0.2'
V02_DATA=WORKSPACE/'.tmp/priority-model-v2/phase2-hybrid-v0.2'


def sha(path):
    h=hashlib.sha256()
    with Path(path).open('rb') as stream:
        for part in iter(lambda:stream.read(1024*1024),b''):h.update(part)
    return h.hexdigest()


def load(path):return json.loads(Path(path).read_text(encoding='utf-8-sig'))


# These are method metadata/source files, not any prior concern or prediction.
V02_SEAL=load(V02_DATA/'frozen.json')
SOURCE_HASHES={}
for filename in ('client.py','decision.py','extraction-prompt.txt'):
    p=V02_SOURCE/filename;relative=str(p.relative_to(WORKSPACE))
    expected=V02_SEAL['files'][relative]
    if sha(p)!=expected:raise RuntimeError('Permanent v0.2 method differs: '+filename)
    SOURCE_HASHES[relative]=expected
sys.path.insert(0,str(V02_SOURCE))
frozen_client=importlib.import_module('client')
frozen_decision=importlib.import_module('decision')
assert Path(frozen_client.__file__).resolve()==V02_SOURCE/'client.py'
assert Path(frozen_decision.__file__).resolve()==V02_SOURCE/'decision.py'
assert frozen_client.CONFIG==load(V02_DATA/'inference.frozen.json')
assert frozen_client.SCHEMA==load(V02_DATA/'schema.frozen.json')
assert frozen_client.MODEL_DIGEST=='0edcdef34593eac1aa2be9c7d06c432dcf81945adca5eca2f27662c18f168ba0'

# Direct function bindings: no classification/extraction reimplementation.
extract=frozen_client.extract
decide=frozen_decision.decide
resolve=frozen_decision.resolve
metrics=frozen_decision.metrics
request=frozen_client.request
identity=frozen_client.identity
FIELDS=frozen_decision.FIELDS
CLASSES=frozen_decision.CLASSES
CONFIG=frozen_client.CONFIG
MODEL=frozen_client.MODEL
MODEL_DIGEST=frozen_client.MODEL_DIGEST


def write(path,value):
    Path(path).parent.mkdir(parents=True,exist_ok=True)
    with Path(path).open('x',encoding='utf-8',newline='\n') as f:
        json.dump(value,f,ensure_ascii=False,indent=2,allow_nan=False)


def rows(path):return [json.loads(s) for s in Path(path).read_text(encoding='utf-8').splitlines() if s.strip()]


def verify_sources():
    for name,digest in SOURCE_HASHES.items():
        if sha(WORKSPACE/name)!=digest:raise RuntimeError('Frozen method source changed.')


def verify_input(value):
    if len(value)!=90 or len({r.get('Candidate ID') for r in value})!=90:
        raise ValueError('Exactly90 unique selected candidate IDs are required.')
    for record in value:
        if set(record)!={'Candidate ID','Student Concern'}:
            raise ValueError('Inference input must contain only Candidate ID and Student Concern.')
        if any(not isinstance(record[k],str) or not record[k].strip() for k in record):
            raise ValueError('Empty/invalid tracking ID or concern.')
    return value


def guard(gold=False):
    forbidden=[WORKSPACE/p for p in ('app','bootstrap','config','database','resources','routes','storage')]
    forbidden += [WORKSPACE/'.tmp'/p for p in ('priority-dataset','priority-dataset-audit','priority-model-experiment')]
    forbidden += [WORKSPACE/'.tmp/priority-model-v2'/p for p in ('ft-1','ft-2','ft-3','ft-4e','ft-4r','ft-5','phase2-hybrid','phase2-hybrid-v0.2','local-llm-qwen3','local-llm-qwen3-8b')]
    def audit(event,args):
        if event=='socket.connect':
            address=args[1]
            if not isinstance(address,tuple) or address[:2]!=('127.0.0.1',11438):
                raise RuntimeError('Only the owned loopback frozen-method endpoint is allowed.')
        if event=='sqlite3.connect':raise RuntimeError('Database access prohibited.')
        if event=='open' and isinstance(args[0],(str,bytes,Path)):
            p=Path(os.fsdecode(args[0])).resolve()
            if p.name.startswith('.env') or any(p.is_relative_to(d) for d in forbidden):
                raise RuntimeError('Application, prior prediction or protected historical corpus unavailable.')
            if not gold and (p.suffix.casefold()=='.xlsx' or p.is_relative_to(ROOT/'protected')):
                raise RuntimeError('Human ground truth unavailable during inference.')
            mode,flags=args[1:3]
            writing=isinstance(mode,str) and any(c in mode for c in 'wax+') or flags&(os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND)
            if writing and p.is_relative_to(WORKSPACE) and not p.is_relative_to(ROOT):
                raise RuntimeError('Write outside isolated Final90 evaluation prohibited.')
    sys.addaudithook(audit)
