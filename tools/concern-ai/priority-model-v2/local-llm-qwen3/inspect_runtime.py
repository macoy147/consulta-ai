"""Public runtime metadata only; no concern/evaluation/application inputs."""
import ctypes
from datetime import datetime,timezone
import hashlib
import json
import os
from pathlib import Path
import shutil
import urllib.request

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/local-llm-qwen3'


def main():
    folder=ROOT/'setup';folder.mkdir(parents=True,exist_ok=True)
    path=folder/'release-metadata.json'
    if path.exists():raise RuntimeError('Preserve pinned runtime metadata.')
    req=urllib.request.Request('https://api.github.com/repos/ollama/ollama/releases/latest',headers={'User-Agent':'CONSULTA-AI-local-evaluation-setup'})
    with urllib.request.urlopen(req,timeout=40) as response:blob=response.read()
    with path.open('xb') as stream:stream.write(blob)
    info=json.loads(blob)
    assets=[{'name':a['name'],'bytes':a['size'],'url':a['browser_download_url'],'digest':a.get('digest')} for a in info['assets']]
    disk=shutil.disk_usage(WORKSPACE)
    from ctypes import wintypes
    total=ctypes.c_ulonglong();free=ctypes.c_ulonglong();available=ctypes.c_ulonglong()
    ok=ctypes.windll.kernel32.GetDiskFreeSpaceExW(ctypes.c_wchar_p(str(WORKSPACE)),ctypes.byref(available),ctypes.byref(total),ctypes.byref(free))
    result={'repository':'ollama/ollama','tag':info['tag_name'],'published_at':info['published_at'],
        'assets':assets,'metadata_sha256':hashlib.sha256(blob).hexdigest(),'recorded_at_utc':datetime.now(timezone.utc).isoformat(),
        'disk':{'total':disk.total,'used':disk.used,'free':disk.free},'Windows_disk_query_ok':bool(ok),'Windows_available_bytes':available.value}
    with (folder/'runtime-inspection.json').open('x',encoding='utf-8') as stream:json.dump(result,stream,indent=2)
    print(json.dumps(result,indent=2),flush=True)


if __name__=='__main__':main()
