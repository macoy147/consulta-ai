"""Copy already-available pinned model files offline into a NEW deployment store."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil


def main():
    parser=argparse.ArgumentParser();parser.add_argument('--source',required=True);parser.add_argument('--target',required=True)
    args=parser.parse_args();source=Path(args.source).resolve();target=Path(args.target).resolve()
    reference=json.loads(Path(__file__).with_name('model-files.json').read_text())
    if target.exists():raise SystemExit('Target already exists; do not overwrite an existing model store.')
    if 'priority-model-v2' in target.parts:raise SystemExit('Deployment must not write research artifacts.')
    for name,digest in reference['files'].items():
        path=source/name
        if hashlib.sha256(path.read_bytes()).hexdigest()!=digest:raise SystemExit('Source model integrity check failed: '+name)
    for name,digest in reference['files'].items():
        path=target/name;path.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(source/name,path)
        if hashlib.sha256(path.read_bytes()).hexdigest()!=digest:raise SystemExit('Copied model integrity check failed.')
    print('Pinned model files copied offline and hash-verified. No model download or research-artifact modification.')


if __name__=='__main__':main()
