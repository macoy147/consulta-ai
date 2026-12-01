"""Download the pinned public author release only; never execute remote code."""
import hashlib
import json
from pathlib import Path
import urllib.request
from datetime import datetime,timezone

WORKSPACE=Path(__file__).resolve().parents[4]
ROOT=WORKSPACE/'.tmp/priority-model-v2/student-complaints-public-audit'
REPO='alaminxpro/university-students-complaints'


def fetch(url,path):
    req=urllib.request.Request(url,headers={'User-Agent':'CONSULTA-AI-public-data-audit'})
    with urllib.request.urlopen(req,timeout=60) as response:blob=response.read()
    path.parent.mkdir(parents=True,exist_ok=True)
    with path.open('xb') as stream:stream.write(blob)
    item={'url':url,'path':str(path.relative_to(ROOT)),'bytes':len(blob),'sha256':hashlib.sha256(blob).hexdigest()}
    print(json.dumps(item),flush=True)
    return blob,item


def main():
    if (ROOT/'download-manifest.json').exists():raise RuntimeError('Already pinned; preserve source snapshot.')
    blob,meta=fetch('https://huggingface.co/api/datasets/'+REPO,ROOT/'metadata/huggingface-api.json')
    info=json.loads(blob);sha=info['sha'];files=[meta]
    for item in info['siblings']:
        name=item['rfilename']
        if Path(name).suffix.lower() in ('.csv','.xlsx','.md','.json','.txt') or Path(name).name.upper().startswith('LICENSE'):
            _,record=fetch(f'https://huggingface.co/datasets/{REPO}/resolve/{sha}/{name}',ROOT/'source'/name);files.append(record)
    with (ROOT/'download-manifest.json').open('x',encoding='utf-8') as stream:
        json.dump({'repository':REPO,'revision':sha,'retrieved_at_utc':datetime.now(timezone.utc).isoformat(),
                   'last_modified':info.get('lastModified'),'files':files,'remote_code_executed':False},stream,indent=2)
    print(json.dumps({'revision':sha,'files':len(files)}),flush=True)


if __name__=='__main__':main()
