"""Download only the requested public local model; no inference requests."""
from datetime import datetime,timezone
import json
from pathlib import Path
import urllib.request
from client import ROOT,BASE_URL,MODEL,request,model_identity,write


def main():
    if (ROOT/'setup/model-downloaded.json').exists():raise RuntimeError('Model already pinned; do not pull/replace it.')
    assert request('version',timeout=15)['version']=='0.40.16'
    req=urllib.request.Request(BASE_URL+'/api/pull',data=json.dumps({'model':MODEL,'stream':True}).encode(),headers={'Content-Type':'application/json'})
    last=-1;events=[]
    with urllib.request.build_opener(urllib.request.ProxyHandler({})).open(req,timeout=1800) as response:
        for line in response:
            item=json.loads(line)
            if item.get('error'):raise RuntimeError(item['error'])
            total=item.get('total') or 0;completed=item.get('completed') or 0
            pct=int(completed*100/total) if total else -1
            if pct>=last+5 or total==0:
                events.append(item);print(json.dumps(item),flush=True);last=pct
    model=model_identity()
    show=request('show',{'model':MODEL},timeout=30)
    if show.get('remote_model') or show.get('remote_host') or 'REMOTE ' in show.get('modelfile',''):raise RuntimeError('Cloud/remote model prohibited.')
    write(ROOT/'setup/pull-events.json',events)
    write(ROOT/'setup/model-show.json',show)
    write(ROOT/'setup/model-downloaded.json',{'downloaded_at_utc':datetime.now(timezone.utc).isoformat(),'model':model,
        'endpoint':BASE_URL,'inference_requests_made':0,'public_weight_download_only':True})
    print(json.dumps({'model_downloaded':MODEL,'digest':model['digest'],'size':model['size']}),flush=True)


if __name__=='__main__':main()
