"""Loopback-only structured Ollama client. No hosted-provider SDK or credentials."""
import hashlib
import json
import os
from pathlib import Path
import socket
import sys
import urllib.error
import urllib.request

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/local-llm-qwen3-8b'
BASE_URL='http://127.0.0.1:11436'
MODEL='qwen3:8b'
SCHEMA={'type':'object','additionalProperties':False,'properties':{
    'priority':{'type':'string','enum':['Low','Moderate','High']},
    'possible_urgent':{'type':'boolean'},'evidence_summary':{'type':'string','minLength':1,'maxLength':320}},
    'required':['priority','possible_urgent','evidence_summary']}
OPTIONS={'temperature':0,'seed':20261111,'num_ctx':4096,'num_predict':3072,'num_thread':6}
CONFIG={'model':MODEL,'endpoint':BASE_URL+'/api/chat','stream':False,'think':True,'format':SCHEMA,'options':OPTIONS,
        'keep_alive':'10m','conversation':'Fresh system+concern only for each case; no history, tools, D3 predictions, labels or examples.',
        'thinking':'Explicit think=true. Thinking content is immediately discarded; never logged, persisted, displayed or included in prediction artifacts.',
        'retries':0,'transport_timeout_seconds':900,'inference':'Local weights only; OLLAMA_NO_CLOUD=1.'}


def sha(path):
    result=hashlib.sha256()
    with Path(path).open('rb') as stream:
        for chunk in iter(lambda:stream.read(1024*1024),b''):result.update(chunk)
    return result.hexdigest()


def write(path,value):
    Path(path).parent.mkdir(parents=True,exist_ok=True)
    with Path(path).open('x',encoding='utf-8',newline='\n') as stream:json.dump(value,stream,ensure_ascii=False,indent=2,allow_nan=False)


def local_guard(forbid_dev=True):
    app=tuple((WORKSPACE/n).resolve() for n in ('app','bootstrap','config','database','resources','routes','storage'))
    def audit(event,args):
        if event=='socket.connect':
            address=args[1]
            if not isinstance(address,tuple) or address[0]!='127.0.0.1' or address[1]!=11436:
                raise RuntimeError('Only the fixed loopback Ollama socket is allowed.')
        if event=='sqlite3.connect':raise RuntimeError('Database access prohibited.')
        if event=='open' and isinstance(args[0],(str,bytes,Path)):
            p=Path(os.fsdecode(args[0])).resolve()
            if forbid_dev and p.is_relative_to(WORKSPACE/'.tmp/priority-model-v2/local-llm-qwen3'):
                raise RuntimeError('Previous Qwen artifacts unavailable in generation process.')
            if p.name.startswith('.env') or any(p.is_relative_to(d) for d in app):raise RuntimeError('Application/private input prohibited.')
            if p.name in ('stanford.test.csv','upenn.external-evaluation.csv') or (forbid_dev and p.name=='development.frozen.jsonl'):
                raise RuntimeError('Evaluation concern source unavailable in this process.')
            mode,flags=args[1],args[2]
            if ((isinstance(mode,str) and any(c in mode for c in 'wax+')) or flags&(os.O_WRONLY|os.O_RDWR|os.O_CREAT|os.O_TRUNC|os.O_APPEND)) and p.is_relative_to(WORKSPACE) and not p.is_relative_to(ROOT):
                raise RuntimeError('Write outside the isolated LLM experiment prohibited.')
    sys.addaudithook(audit)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs):raise RuntimeError('HTTP redirects are prohibited for local inference.')


def request(endpoint,payload=None,timeout=180):
    if endpoint not in ('version','tags','ps','show','chat','generate'):
        raise RuntimeError('Endpoint not allowed in inference client.')
    blob=None if payload is None else json.dumps(payload,ensure_ascii=False,allow_nan=False).encode('utf-8')
    req=urllib.request.Request(BASE_URL+'/api/'+endpoint,data=blob,headers={'Content-Type':'application/json'})
    with urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect()).open(req,timeout=timeout) as response:
        return json.load(response)


def model_identity():
    found=[m for m in request('tags',timeout=15).get('models',[]) if m.get('name')==MODEL or m.get('model')==MODEL]
    if len(found)!=1:raise RuntimeError('Exact requested local model tag is absent or ambiguous.')
    m=found[0]
    if m.get('remote_host') or m.get('remote_model') or 'cloud' in m.get('name',''):raise RuntimeError('Remote/cloud models prohibited.')
    return m


def validate(value):
    if not isinstance(value,dict) or set(value)!={'priority','possible_urgent','evidence_summary'}:raise ValueError('Exactly three structured fields required.')
    if value['priority'] not in ('Low','Moderate','High'):raise ValueError('Invalid priority; Urgent is not a class.')
    if type(value['possible_urgent']) is not bool:raise ValueError('Escalation must be a JSON boolean.')
    if not isinstance(value['evidence_summary'],str) or not 1<=len(value['evidence_summary'])<=320:raise ValueError('Short nonempty evidence summary required.')
    return value


def infer(text,prompt):
    if not isinstance(text,str) or not text.strip():raise ValueError('Nonempty concern text required.')
    payload={'model':MODEL,'messages':[{'role':'system','content':prompt},{'role':'user','content':text}],
        'format':SCHEMA,'stream':False,'think':True,'options':OPTIONS,'keep_alive':'10m'}
    response=request('chat',payload,timeout=CONFIG['transport_timeout_seconds'])
    # Drop any reasoning before validation, logging or artifact construction.
    response.get('message',{}).pop('thinking',None)
    response.pop('thinking',None)
    if response.get('model')!=MODEL or response.get('done') is not True or response.get('done_reason')!='stop':
        raise ValueError('Unexpected model identity or incomplete generation; no retry.')
    parsed=validate(json.loads(response['message']['content']))
    metadata={k:response.get(k) for k in ('model','created_at','done','done_reason','total_duration','load_duration','prompt_eval_count','eval_count','eval_duration','prompt_eval_duration')}
    if (response.get('prompt_eval_count') or 0)+OPTIONS['num_predict']>=OPTIONS['num_ctx']:raise ValueError('Context budget unsafe; no silent truncation or retry.')
    # Deliberately never save/display a thinking field or hidden reasoning.
    return parsed,metadata
