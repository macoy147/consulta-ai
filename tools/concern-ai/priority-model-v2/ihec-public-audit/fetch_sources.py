"""Download pinned public IHEC data/docs only. No external code execution/models."""
import hashlib
import json
from pathlib import Path
import urllib.request
from datetime import datetime,timezone

WORKSPACE=Path(__file__).resolve().parents[4]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit'


def fetch(url,path):
    if path.exists():raise RuntimeError('Preserve existing download: '+str(path))
    req=urllib.request.Request(url,headers={'User-Agent':'CONSULTA-AI-public-data-audit','Accept':'application/json' if '/api' in url else '*/*'})
    with urllib.request.urlopen(req,timeout=90) as response:blob=response.read()
    path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(blob)
    record={'url':url,'path':str(path.relative_to(ROOT)),'bytes':len(blob),'sha256':hashlib.sha256(blob).hexdigest()}
    print(json.dumps(record),flush=True)
    return blob,record


def main():
    ROOT.mkdir(parents=True,exist_ok=True)
    if (ROOT/'download-manifest.json').exists():raise RuntimeError('Sources already pinned.')
    entries=[]
    blob,item=fetch('https://huggingface.co/api/datasets/YogaSWD/indonesian-campus-complaints',ROOT/'metadata/huggingface-api.json');entries.append(item)
    hf=json.loads(blob);revision=hf['sha']
    for sibling in hf['siblings']:
        name=sibling['rfilename']
        if name.lower().endswith(('.csv','.md')) or name.upper().split('/')[-1].startswith('LICENSE'):
            blob,item=fetch(f'https://huggingface.co/datasets/YogaSWD/indonesian-campus-complaints/resolve/{revision}/{name}',ROOT/'huggingface'/name);entries.append(item)
    github={'available':False}
    try:
        blob,item=fetch('https://api.github.com/repos/YogUNI/indonesian-campus-complaints',ROOT/'metadata/github-api.json');entries.append(item)
        repo=json.loads(blob)
        blob,item=fetch(f"https://api.github.com/repos/YogUNI/indonesian-campus-complaints/commits/{repo['default_branch']}",ROOT/'metadata/github-commit.json');entries.append(item)
        commit=json.loads(blob)['sha'];github={'available':True,'commit':commit,'default_branch':repo['default_branch']}
        blob,item=fetch(f'https://api.github.com/repos/YogUNI/indonesian-campus-complaints/git/trees/{commit}?recursive=1',ROOT/'metadata/github-tree.json');entries.append(item)
        for node in json.loads(blob)['tree']:
            name=node['path'];suffix=Path(name).suffix.lower()
            if node['type']=='blob' and node.get('size',0)<2_000_000 and (suffix in ('.py','.md','.ipynb','.json','.yaml','.yml','.txt') or Path(name).name.upper().startswith('LICENSE')):
                blob,item=fetch(f'https://raw.githubusercontent.com/YogUNI/indonesian-campus-complaints/{commit}/{name}',ROOT/'github'/name);entries.append(item)
    except Exception as error:
        github['error']=str(error);print('GitHub retrieval limitation: '+str(error),flush=True)
    manifest={'retrieved_at_utc':datetime.now(timezone.utc).isoformat(),'huggingface_revision':revision,'github':github,'files':entries,
        'download_only':True,'external_code_executed':False,'model_training_or_inference':False}
    with (ROOT/'download-manifest.json').open('x',encoding='utf-8') as stream:json.dump(manifest,stream,ensure_ascii=False,indent=2)
    print(json.dumps({'huggingface_revision':revision,'github':github,'files':len(entries)}),flush=True)


if __name__=='__main__':main()
