"""Sequential authorized FT-1 A/B runner with captured child exit codes/logs."""
import argparse
import json
from pathlib import Path
import subprocess
import sys
import time

import core


def run_phase(name, args):
    path=core.ROOT/'logs'/f'{name}.txt';path.parent.mkdir(parents=True,exist_ok=True)
    with path.open('x',encoding='utf-8') as log:
        print(json.dumps({'phase':name,'started':core.now(),'log':str(path)}),flush=True)
        result=subprocess.run([sys.executable,'-B',*args],cwd=core.WORKSPACE,stdout=log,stderr=subprocess.STDOUT)
    core.write_json(core.ROOT/'logs'/f'{name}.exit.json',{'returncode':result.returncode,'ended':core.now()},exclusive=True)
    if result.returncode:raise RuntimeError(f'{name} failed with exit {result.returncode}; inspect {path}')
    print(json.dumps({'phase':name,'completed':core.now()}),flush=True)


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--public-manifest',type=Path,required=True)
    parser.add_argument('--smoke-only',action='store_true')
    args=parser.parse_args()
    # No execution-plan change or restart is hidden by this convenience runner.
    source=str(core.HERE/'train.py')
    if not (core.ROOT/'smoke/result.json').exists():run_phase('smoke',[source,'smoke'])
    if args.smoke_only:return
    if not (core.ROOT/'training-manifest.json').exists():
        run_phase('initialize',[source,'initialize','--public-manifest',str(args.public_manifest.resolve())])
    for variant in ('A','B'):
        if (core.ROOT/'runs'/variant/'complete.json').exists():
            print(json.dumps({'variant':variant,'already_completed':True}),flush=True)
        else:run_phase('train-'+variant,[source,'train','--variant',variant])
    core.write_json(core.ROOT/'AB-complete.json',{'completed_at_utc':core.now(),'variants':['A','B'],
        'selection_performed':False,'C_waiting_for_supplied_data':True,'final_evaluation_performed':False},exclusive=True)


if __name__=='__main__':main()
