"""Mechanical Final90 selection/count verification and label separation only."""
from collections import Counter
from datetime import datetime,timezone
import hashlib
from pathlib import Path
import shutil
import xml.etree.ElementTree as ET
import zipfile

from method import ROOT,WORKSPACE,V02_DATA,V02_SEAL,sha,write,load

SOURCE=Path('C:/Users/Carl/Downloads/for qwen/CONSULTA_AI_FINAL90_FROZEN_READY_FOR_QWEN.xlsx')
EXPECTED_SHA='969dae7300391381abc0967699f8e2b6ed877391f81b2bc43b2845e842d517e1'
REQUEST=Path('C:/Users/Carl/.codex/attachments/9b4561d3-fceb-4f04-b99b-357cc34437ab/Pasted text.txt')
NS={'s':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
HEADERS=['Candidate ID','Language Style','Student Concern','Scenario Family','Keep for Final90?',
         'Reviewer A Priority','Reviewer A Possible Urgent','Reviewer B Priority','Reviewer B Possible Urgent',
         'Final Adjudicated Priority','Final Possible Urgent','Short Human Rationale','Novelty Confirmed','Review Status']


def master_rows(path):
    with zipfile.ZipFile(path) as z:
        strings=[]
        if 'xl/sharedStrings.xml' in z.namelist():
            strings=[''.join(t.text or '' for t in r.iterfind('.//s:t',NS)) for r in ET.fromstring(z.read('xl/sharedStrings.xml')).findall('s:si',NS)]
        rels={r.attrib['Id']:r.attrib['Target'] for r in ET.fromstring(z.read('xl/_rels/workbook.xml.rels'))}
        sheet=next(r for r in ET.fromstring(z.read('xl/workbook.xml')).findall('s:sheets/s:sheet',NS) if r.attrib['name']=='Master Review')
        target=rels[sheet.attrib['{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id']]
        target=target.lstrip('/') if target.startswith('/') else 'xl/'+target
        values=[]
        for row in ET.fromstring(z.read(target)).findall('s:sheetData/s:row',NS):
            cells={}
            for c in row.findall('s:c',NS):
                v=c.find('s:v',NS);kind=c.attrib.get('t')
                cells[''.join(x for x in c.attrib['r'] if x.isalpha())]=strings[int(v.text)] if kind=='s' and v is not None else ''.join(q.text or '' for q in c.iterfind('.//s:t',NS)) if kind=='inlineStr' else v.text if v is not None else ''
            if int(row.attrib['r'])==1:
                assert [cells.get(chr(65+i),'') for i in range(14)]==HEADERS
                continue
            if not cells.get('A','').strip():continue
            if cells.get('E','').strip().casefold()=='yes':
                values.append({**dict(zip(HEADERS,[cells.get(chr(65+i),'') for i in range(14)])),'source_row':int(row.attrib['r'])})
        return values


def check_counts(selected):
    findings=[]
    priorities=Counter(r['Final Adjudicated Priority'].strip() for r in selected)
    urgent=Counter(r['Final Possible Urgent'].strip() for r in selected)
    if len(selected)!=90:findings.append('Expected exactly90 selected Yes rows.')
    if priorities!={'Low':39,'Moderate':21,'High':30}:findings.append('Expected Low39/Moderate21/High30.')
    if urgent!={'Yes':7,'No':83}:findings.append('Expected Possible Urgent Yes7/No83.')
    if len({r['Candidate ID'] for r in selected})!=90:findings.append('Candidate IDs are not unique.')
    if any(not r['Student Concern'].strip() for r in selected):findings.append('A selected concern is blank.')
    return findings,dict(priorities),dict(urgent)


def main():
    import json
    if (ROOT/'cohort-check.json').exists():raise SystemExit('Final90 already registered; preserve the one-time evaluation state.')
    assert sha(SOURCE)==EXPECTED_SHA,'Frozen workbook SHA differs; stop.'
    selected=master_rows(SOURCE);problems,priority,urgent=check_counts(selected)
    if problems:
        write(ROOT/'intake-discrepancy.json',{'discrepancies':problems,'selected':len(selected),'priority':priority,'urgent':urgent,'inference_calls':0})
        raise SystemExit('Final90 count/schema discrepancy; stopped without modification or inference.')
    (ROOT/'protected').mkdir(parents=True,exist_ok=True);(ROOT/'input').mkdir(exist_ok=True)
    copy=ROOT/'protected'/SOURCE.name;shutil.copyfile(SOURCE,copy);assert sha(copy)==EXPECTED_SHA
    gold=[];inference=[];hashes=[]
    for r in selected:
        identifier=r['Candidate ID'];text=r['Student Concern'];digest=hashlib.sha256(text.encode('utf-8')).hexdigest()
        inference.append({'Candidate ID':identifier,'Student Concern':text})
        hashes.append({'Candidate ID':identifier,'text_sha256':digest})
        gold.append({'Candidate ID':identifier,'Language Style':r['Language Style'],'Student Concern':text,
            'Human Final Priority':r['Final Adjudicated Priority'].strip(),
            'Human Final Possible Urgent':r['Final Possible Urgent'].strip(),
            'text_sha256':digest,'source_sheet':'Master Review','source_row':r['source_row'],
            'Scenario Family':r['Scenario Family'],'Novelty Confirmed':r['Novelty Confirmed'],'Review Status':r['Review Status']})
    for path,records in ((ROOT/'input/inference-only.jsonl',inference),(ROOT/'input/text-hashes.jsonl',hashes),(ROOT/'protected/final90.gold.jsonl',gold)):
        with path.open('x',encoding='utf-8',newline='\n') as f:
            for record in records:f.write(json.dumps(record,ensure_ascii=False)+'\n')
    write(ROOT/'cohort-check.json',{'registered_at_utc':datetime.now(timezone.utc).isoformat(),
        'source_path':str(SOURCE),'source_sha256':EXPECTED_SHA,'sheet':'Master Review',
        'selection':'Keep for Final90? = Yes only','selected_records':90,'unique_candidate_ids':90,
        'priority_counts':priority,'possible_urgent_counts':urgent,
        'language_metadata_counts':dict(Counter(r['Language Style'] for r in selected)),
        'novelty_field_counts':dict(Counter(r['Novelty Confirmed'] for r in selected)),
        'review_status_counts':dict(Counter(r['Review Status'] for r in selected)),
        'ground_truth_source':'Explicit Final Adjudicated Priority / Final Possible Urgent; no reviewer/AI label fallback',
        'inference_fields':['Candidate ID','Student Concern'],
        'input_sha256':sha(ROOT/'input/inference-only.jsonl'),'text_hash_register_sha256':sha(ROOT/'input/text-hashes.jsonl'),
        'gold_sha256':sha(ROOT/'protected/final90.gold.jsonl'),
        'request_sha256':sha(REQUEST),'no_source_rewrite':True,'model_inference_calls':0,
        'provenance_qualification':'User-designated frozen held-out cohort with workbook novelty/finalization attestations. No new cross-source novelty study or independent expert-validation claim is made by this evaluation.'})
    # Method metadata/weights only: no calibration concern/prediction is copied.
    models=ROOT/'runtime/models';model_files={}
    for name,digest in V02_SEAL['model_files'].items():
        src=WORKSPACE/name;assert sha(src)==digest
        relative=src.relative_to(V02_DATA/'runtime/models');dst=models/relative
        dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(src,dst);assert sha(dst)==digest
        model_files[str(dst.relative_to(WORKSPACE))]=digest
    write(ROOT/'setup/model-files.json',{'files':model_files,'expected_digest':V02_SEAL['model_digest'],'new_download':False})
    metadata=load(V02_DATA/'setup/portable-runtime.json');assert sha(metadata['executable'])==metadata['executable_sha256']
    write(ROOT/'setup/portable-runtime.json',metadata)
    for name in ('inference.frozen.json','schema.frozen.json','decision.frozen.json'):
        dst=ROOT/'method-reference'/name;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(V02_DATA/name,dst)
        assert sha(dst)==sha(V02_DATA/name)
    reference=load(WORKSPACE/'.tmp/priority-model-v2/final-evaluation-preparation/v02-permanent-freeze-reference.json')
    write(ROOT/'v02-preservation-before.json',reference)
    print(json.dumps({'Final90_selected':90,'priority_counts':priority,'possible_urgent_counts':urgent,
        'source_sha256':EXPECTED_SHA,'inference_fields':['Candidate ID','Student Concern'],
        'human_labels_exported_to_inference':False,'model_inference_calls':0}),flush=True)


if __name__=='__main__':main()
