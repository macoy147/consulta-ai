"""Isolated evidence-only Ollama client; concern traffic is loopback-only."""
import hashlib
import json
import os
from pathlib import Path
import sys
import urllib.request

from decision import FIELDS, validate_extraction, evidence_checks

HERE = Path(__file__).resolve().parent
WORKSPACE = HERE.parents[3]
ROOT = WORKSPACE/'.tmp/priority-model-v2/phase2-hybrid-v0.2'
BASE_URL = 'http://127.0.0.1:11438'
MODEL = 'qwen3:4b-instruct'
MODEL_DIGEST = '0edcdef34593eac1aa2be9c7d06c432dcf81945adca5eca2f27662c18f168ba0'
SCHEMA = {'type': 'object', 'additionalProperties': False,
          'required': list(FIELDS), 'properties': {
              field: {'type': 'object', 'additionalProperties': False,
                      'required': ['value', 'evidence'],
                      'properties': {'value': {'type': 'boolean'},
                                     'evidence': {'type': 'string', 'maxLength': 240}}}
              for field in FIELDS}}
OPTIONS = {'temperature': 0, 'seed': 20261111, 'num_ctx': 4096,
           'num_predict': 2048, 'num_thread': 6}
CONFIG = {'model': MODEL, 'expected_digest': MODEL_DIGEST,
          'endpoint': BASE_URL+'/api/chat', 'stream': False, 'think': False,
          'format': SCHEMA, 'options': OPTIONS, 'keep_alive': '10m',
          'transport_timeout_seconds': 600, 'retries': 0,
          'conversation': 'Fresh fixed system + original concern only. No labels, history, IDs, previous predictions, examples or DEV60 information.',
          'grounding_policy': 'Flag invalid excerpts without changing extracted booleans, re-predicting or manually correcting the deterministic output.',
          'thinking': 'Disabled explicitly; any reasoning field is discarded before artifact construction.'}


def sha(path):
    result = hashlib.sha256()
    with Path(path).open('rb') as stream:
        for chunk in iter(lambda: stream.read(1024*1024), b''):
            result.update(chunk)
    return result.hexdigest()


def write(path, value):
    Path(path).parent.mkdir(parents=True, exist_ok=True)
    with Path(path).open('x', encoding='utf-8', newline='\n') as stream:
        json.dump(value, stream, ensure_ascii=False, indent=2, allow_nan=False)


def guard(gold=False):
    prohibited = [WORKSPACE/n for n in ('app','bootstrap','config','database','resources','routes','storage')]
    prohibited += [WORKSPACE/'.tmp'/n for n in ('priority-dataset','priority-dataset-audit','priority-model-experiment')]
    prohibited += [WORKSPACE/'.tmp/priority-model-v2/phase2-hybrid', WORKSPACE/'tools/concern-ai/priority-model-v2/phase2-hybrid-cal90']
    prohibited += [WORKSPACE/'.tmp/priority-model-v2'/n for n in ('ft-1','ft-2','ft-3','ft-4e','ft-4r','ft-5','local-llm-qwen3','local-llm-qwen3-8b')]
    def audit(event,args):
        if event == 'socket.connect':
            address = args[1]
            if not isinstance(address,tuple) or address[:2] != ('127.0.0.1',11438):
                raise RuntimeError('Only the owned localhost evidence endpoint is allowed.')
        if event == 'sqlite3.connect':
            raise RuntimeError('Database access prohibited.')
        if event == 'open' and isinstance(args[0],(str,bytes,Path)):
            path = Path(os.fsdecode(args[0])).resolve()
            if path.name.startswith('.env') or any(path.is_relative_to(p) for p in prohibited):
                raise RuntimeError('Application/old corpus or evaluation artifact unavailable.')
            if path.name in ('development.frozen.jsonl','stanford.test.csv','upenn.external-evaluation.csv'):
                raise RuntimeError('Protected evaluation input prohibited.')
            if not gold and (path.suffix.lower()=='.xlsx' or path.is_relative_to(ROOT/'protected')):
                raise RuntimeError('Human labels unavailable to inference process.')
            mode,flags = args[1:3]
            writing = isinstance(mode,str) and any(c in mode for c in 'wax+') or flags & (os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND)
            if writing and path.is_relative_to(WORKSPACE) and not path.is_relative_to(ROOT):
                raise RuntimeError('Write outside isolated approved CAL90 run prohibited.')
    sys.addaudithook(audit)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):
        raise RuntimeError('Redirects prohibited.')


def request(endpoint,payload=None,timeout=600):
    if endpoint not in ('version','tags','show','ps','chat','generate'):
        raise RuntimeError('Only local model/inference metadata endpoints are permitted.')
    blob = None if payload is None else json.dumps(payload,ensure_ascii=False,allow_nan=False).encode('utf-8')
    req = urllib.request.Request(BASE_URL+'/api/'+endpoint,data=blob,headers={'Content-Type':'application/json'})
    with urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect()).open(req,timeout=timeout) as response:
        return json.load(response)


def identity():
    found = [m for m in request('tags',timeout=15).get('models',[]) if m.get('name')==MODEL]
    if len(found)!=1 or found[0]['digest'].removeprefix('sha256:')!=MODEL_DIGEST:
        raise RuntimeError('Exact frozen 4B model absent or digest changed. Stop.')
    if found[0].get('remote_host') or found[0].get('remote_model'):
        raise RuntimeError('Remote inference prohibited.')
    return found[0]


def extract(text,prompt):
    if not isinstance(text,str) or not text.strip():
        raise ValueError('Nonempty concern text required.')
    payload = {'model':MODEL,'messages':[{'role':'system','content':prompt},{'role':'user','content':text}],
               'stream':False,'think':False,'format':SCHEMA,'options':OPTIONS,'keep_alive':'10m'}
    response = request('chat',payload,timeout=CONFIG['transport_timeout_seconds'])
    response.get('message',{}).pop('thinking',None)
    response.pop('thinking',None)
    if response.get('model')!=MODEL or not response.get('done') or response.get('done_reason')!='stop':
        raise ValueError('Model mismatch or incomplete response. No retry.')
    parsed = validate_extraction(json.loads(response['message']['content']))
    metadata = {k:response.get(k) for k in ('model','created_at','done','done_reason','total_duration','load_duration','prompt_eval_count','eval_count','eval_duration','prompt_eval_duration')}
    if (metadata.get('prompt_eval_count') or 0)+OPTIONS['num_predict']>=OPTIONS['num_ctx']:
        raise ValueError('Unsafe context budget; no silent truncation or rerun.')
    return parsed, metadata, evidence_checks(parsed,text)
