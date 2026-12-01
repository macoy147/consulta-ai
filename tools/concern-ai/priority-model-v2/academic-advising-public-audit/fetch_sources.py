"""Download only the specified public Zenodo record and its public data/docs."""
import hashlib
import json
from pathlib import Path
from datetime import datetime,timezone
import urllib.request

WORKSPACE=Path(__file__).resolve().parents[4]
ROOT=WORKSPACE/'.tmp/priority-model-v2/academic-advising-public-audit'


def fetch(url,path):
    req=urllib.request.Request(url,headers={'User-Agent':'CONSULTA-AI-public-data-audit'})
    with urllib.request.urlopen(req,timeout=60) as response:blob=response.read()
    path.parent.mkdir(parents=True,exist_ok=True)
    with path.open('xb') as stream:stream.write(blob)
    entry={'url':url,'path':str(path.relative_to(ROOT)),'bytes':len(blob),
        'sha256':hashlib.sha256(blob).hexdigest(),'md5':hashlib.md5(blob).hexdigest()}
    print(json.dumps(entry),flush=True)
    return blob,entry


def main():
    if (ROOT/'download-manifest.json').exists():raise RuntimeError('Sources already pinned; preserve them.')
    blob,entry=fetch('https://zenodo.org/api/records/23657403',ROOT/'metadata/zenodo-record.json')
    record=json.loads(blob);entries=[entry]
    assert str(record['id'])=='23657403'
    for item in record['files']:
        name=item['key']
        if Path(name).name!=name:raise RuntimeError('Unexpected nested public filename.')
        if Path(name).suffix.lower() not in ('.csv','.txt','.md','.json'):raise RuntimeError('Unexpected source format; do not execute or extract it.')
        url=item['links'].get('self') or item['links'].get('content')
        _,entry=fetch(url,ROOT/'source'/name)
        entry['zenodo_checksum']=item['checksum']
        assert item['checksum']=='md5:'+entry['md5']
        entries.append(entry)
    manifest={'record_id':record['id'],'doi':record['metadata'].get('doi'),'version':record['metadata'].get('version'),
        'published':record['metadata'].get('publication_date'),'record_created':record.get('created'),
        'record_updated':record.get('updated'),'retrieved_at_utc':datetime.now(timezone.utc).isoformat(),
        'files':entries,'public_files_only':True,'downloaded_code_executed':False}
    with (ROOT/'download-manifest.json').open('x',encoding='utf-8') as stream:json.dump(manifest,stream,indent=2)
    print(json.dumps({'record':record['id'],'version':manifest['version'],'files':len(entries)}))


if __name__=='__main__':main()
