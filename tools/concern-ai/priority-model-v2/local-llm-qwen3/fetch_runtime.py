"""Fetch the pinned official portable Ollama archive into ignored storage."""
from datetime import datetime,timezone
import hashlib
import json
from pathlib import Path,PurePosixPath
import shutil
import time
import urllib.request
import zipfile

HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/local-llm-qwen3'


def main():
    metadata=json.loads((ROOT/'setup/runtime-inspection.json').read_text(encoding='utf-8'))
    asset=next(a for a in metadata['assets'] if a['name']=='ollama-windows-amd64.zip')
    folder=ROOT/'setup';archive=folder/asset['name'];partial=archive.with_suffix('.zip.partial')
    complete=folder/'portable-runtime.json'
    if complete.exists():raise RuntimeError('Portable runtime already verified; preserve it.')
    if not archive.exists():
        if partial.exists():raise RuntimeError('Partial download exists. Inspect it before a resumed transport download.')
        request=urllib.request.Request(asset['url'],headers={'User-Agent':'CONSULTA-AI-local-evaluation-setup'})
        start=time.monotonic();count=0;next_progress=128*1024*1024
        with urllib.request.urlopen(request,timeout=60) as response,partial.open('xb') as stream:
            for chunk in iter(lambda:response.read(1024*1024),b''):
                stream.write(chunk);count+=len(chunk)
                if count>=next_progress:
                    print(json.dumps({'downloaded_bytes':count,'total_bytes':asset['bytes'],'elapsed_seconds':time.monotonic()-start}),flush=True)
                    next_progress+=128*1024*1024
        assert count==asset['bytes'],'Unexpected runtime asset size.'
        partial.rename(archive)
    digest=hashlib.sha256()
    with archive.open('rb') as stream:
        for chunk in iter(lambda:stream.read(1024*1024),b''):digest.update(chunk)
    assert asset['digest']=='sha256:'+digest.hexdigest(),'Official archive checksum failed; do not execute.'
    target=(ROOT/'runtime'/('ollama-'+metadata['tag'])).resolve();target.mkdir(parents=True,exist_ok=False)
    entries=[]
    with zipfile.ZipFile(archive) as zip_stream:
        assert sum(i.file_size for i in zip_stream.infolist())<10*1024**3
        for info in zip_stream.infolist():
            relative=PurePosixPath(info.filename.replace('\\','/'))
            if relative.is_absolute() or '..' in relative.parts or ':' in info.filename:raise RuntimeError('Unsafe archive member.')
            destination=(target/str(relative)).resolve()
            if not destination.is_relative_to(target):raise RuntimeError('Archive member escapes isolated runtime.')
            if info.is_dir():destination.mkdir(parents=True,exist_ok=True);continue
            destination.parent.mkdir(parents=True,exist_ok=True)
            with zip_stream.open(info) as src,destination.open('xb') as out:shutil.copyfileobj(src,out,1024*1024)
            entries.append({'path':str(destination.relative_to(ROOT)),'bytes':info.file_size})
    executable=target/'ollama.exe';assert executable.is_file()
    result={'release':metadata['tag'],'official_download':asset['url'],'archive_sha256':digest.hexdigest(),
        'official_digest_matched':True,'runtime_directory':str(target),'executable':str(executable),
        'executable_sha256':hashlib.sha256(executable.read_bytes()).hexdigest(),'files':entries,
        'prepared_at_utc':datetime.now(timezone.utc).isoformat(),'global_installer_used':False}
    with complete.open('x',encoding='utf-8') as stream:json.dump(result,stream,indent=2)
    print(json.dumps({k:result[k] for k in ('release','archive_sha256','official_digest_matched','executable')}),flush=True)


if __name__=='__main__':main()
