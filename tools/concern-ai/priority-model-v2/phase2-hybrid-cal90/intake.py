"""Register the exact whole-workbook-approved humanized cohort, without inference."""
from collections import Counter
from datetime import datetime,timezone
import hashlib
import json
from pathlib import Path
import shutil
import xml.etree.ElementTree as ET
import zipfile

from client import ROOT,WORKSPACE,MODEL_DIGEST,sha,write

SOURCE = Path('C:/Users/Carl/Downloads/CONSULTA_AI_PHASE2_CAL90_HUMANIZED_FOR_REVIEW.xlsx')
SOURCE_SHA = '35c1cc4961c6b433b6de60212ece959f62758774fda383cd4b7a07ed074ab466'
REQUEST = Path('C:/Users/Carl/.codex/attachments/dfa6812d-2fe8-4f61-940b-a4a6b1a99266/Pasted text.txt')
NS = {'s':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}


def read_sheets(path):
    with zipfile.ZipFile(path) as z:
        strings=[]
        if 'xl/sharedStrings.xml' in z.namelist():
            strings=[''.join(t.text or '' for t in si.iterfind('.//s:t',NS))
                     for si in ET.fromstring(z.read('xl/sharedStrings.xml')).findall('s:si',NS)]
        rels={r.attrib['Id']:r.attrib['Target'] for r in ET.fromstring(z.read('xl/_rels/workbook.xml.rels'))}
        data={}
        for sheet in ET.fromstring(z.read('xl/workbook.xml')).findall('s:sheets/s:sheet',NS):
            name=sheet.attrib['name']
            if name not in ('Human review','AI proposals','Humanization log'):
                continue
            target=rels[sheet.attrib['{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id']]
            target=target.lstrip('/') if target.startswith('/') else 'xl/'+target
            out=[]
            for row in ET.fromstring(z.read(target)).findall('s:sheetData/s:row',NS):
                values={'_row':int(row.attrib['r'])}
                for c in row.findall('s:c',NS):
                    v=c.find('s:v',NS);kind=c.attrib.get('t')
                    val=strings[int(v.text)] if kind=='s' and v is not None else ''.join(t.text or '' for t in c.iterfind('.//s:t',NS)) if kind=='inlineStr' else v.text if v is not None else ''
                    values[''.join(t for t in c.attrib['r'] if t.isalpha())]=val
                if str(values.get('A','')).startswith('CAL2-'):
                    out.append(values)
            data[name]=out
        return data


def jsonl(path,values):
    path.parent.mkdir(parents=True,exist_ok=True)
    with path.open('x',encoding='utf-8',newline='\n') as stream:
        for value in values:
            stream.write(json.dumps(value,ensure_ascii=False,allow_nan=False)+'\n')


def main():
    if (ROOT/'approval.json').exists():
        raise SystemExit('Already registered; preserve the frozen current package.')
    assert sha(SOURCE)==SOURCE_SHA,'Exact approved workbook hash changed. Stop.'
    data=read_sheets(SOURCE)
    human=data['Human review'];logs=data['Humanization log'];proposals=data['AI proposals']
    assert len(human)==len(logs)==len(proposals)==90
    for rows in (human,logs,proposals):
        assert len({r['A'] for r in rows})==90
    log={r['A']:r for r in logs};proposal={r['A']:r for r in proposals}
    assert {r['A'] for r in human}==set(log)==set(proposal)
    assert len({r['M'] for r in human})==90 and all(r['M'].strip() for r in human)
    assert len({r['E'] for r in proposals})==90 and all(r['E'].strip() for r in proposals)
    assert len({r['C'] for r in human})==90
    gold=[];text_only=[];hash_records=[]
    for r in human:
        case_id=r['A'];h=log[case_id];p=proposal[case_id]
        text=r['C'];digest=hashlib.sha256(text.encode('utf-8')).hexdigest()
        assert text.strip() and text==h['F']
        assert digest==h['H']==p['H'],'Current humanized text hash mismatch: '+case_id
        assert hashlib.sha256(h['E'].encode('utf-8')).hexdigest()==h['G']
        # Only explicit human final decisions are used. Administrative blanks
        # remain untouched and do not defeat the latest whole-workbook approval.
        priority=r.get('D','').strip();urgent=r.get('E','').strip()
        assert priority in ('Low','Moderate','High') and urgent in ('Yes','No')
        assert priority==h['C'] and urgent==h['D'],'Final decision conflict: '+case_id
        assert r['B'] in ('english','cebuano_english','taglish')
        gold.append({'case_id':case_id,'concern_text':text,'text_sha256':digest,
                     'human_priority':priority,'human_possible_urgent':urgent=='Yes',
                     'language_style':r['B'],'scenario_family_id':p['E'],
                     'source_group_id':r['M'],'source_sheet':'Human review','source_row':r['_row'],
                     'label_source':'Human final priority / Human Possible Urgent; explicit values',
                     'whole_workbook_approval':True})
        text_only.append({'case_id':case_id,'concern_text':text,'text_sha256':digest})
        hash_records.append({'case_id':case_id,'current_text_sha256':digest,
                             'pre_humanization_sha256':h['G'],
                             'scenario_family_id':p['E'],'source_group_id':r['M']})
    (ROOT/'protected').mkdir(parents=True,exist_ok=True)
    workbook=ROOT/'protected'/SOURCE.name;shutil.copyfile(SOURCE,workbook)
    assert sha(workbook)==SOURCE_SHA
    jsonl(ROOT/'protected/cal90.gold.jsonl',gold)
    jsonl(ROOT/'input/text-only.jsonl',text_only)
    write(ROOT/'protected/text-hash-register.json',hash_records)
    cross=Counter((r['human_priority'],r['language_style']) for r in gold)
    approval={
        'registered_at_utc':datetime.now(timezone.utc).isoformat(),'approval_date_client':'2026-11-12',
        'approval_basis':'User supplied explicit research-team approval of this exact current humanized workbook as a whole, including manually reviewed/corrected final priority and escalation decisions.',
        'request_path':str(REQUEST),'request_sha256':sha(REQUEST),
        'workbook_original_path':str(SOURCE),'workbook_sha256':SOURCE_SHA,
        'records':90,'unique_case_ids':90,'unique_scenario_family_ids':90,'unique_source_groups':90,
        'current_text_hashes_verified':90,'pre_humanization_hashes_verified':90,
        'class_distribution':dict(Counter(r['human_priority'] for r in gold)),
        'possible_urgent_distribution':{'Yes':sum(r['human_possible_urgent'] for r in gold),'No':sum(not r['human_possible_urgent'] for r in gold)},
        'language_distribution':dict(Counter(r['language_style'] for r in gold)),
        'cross_distribution':{p:{l:cross[p,l] for l in ('english','cebuano_english','taglish')} for p in ('Low','Moderate','High')},
        'explicit_human_priority_rows':90,'explicit_human_escalation_rows':90,'proposed_label_fallback_rows':0,
        'blank_administrative_cells':{name:sum(not r.get(col,'').strip() for r in human) for col,name in [('F','review_status'),('G','reviewer_alias'),('H','review_date'),('I','human_rationale'),('J','novelty_confirmed')]},
        'administrative_blank_policy':'Not rejection; superseded by explicit whole-workbook approval. Source cells not filled or rewritten.',
        'human_review_qualification':{'initial_authorship':'Researcher/AI-assisted fictional concerns',
            'wording':'Received a humanization pass',
            'decisions':'Priority and escalation manually reviewed/corrected and approved by research team',
            'validation':'Research-team validation, NOT independent expert validation',
            'reviewer_credentials':None,'reviewer_identity':'Not provided; no credentials invented',
            'lineage_limit':'Prior authoring assistant had project context; whole-workbook approval is a qualified research-team attestation, not proof of independent generation lineage.'},
        'label_separation':'Registration reconciles labels/counts. Inference reads separate ID/text/hash only; labels are unavailable to that process and are not supplied to Qwen.',
        'artifacts':{'gold_sha256':sha(ROOT/'protected/cal90.gold.jsonl'),
                     'text_only_sha256':sha(ROOT/'input/text-only.jsonl'),
                     'text_hash_register_sha256':sha(ROOT/'protected/text-hash-register.json')},
        'inference_calls_before_registration':0,'protected_old_evaluation_opened':False}
    write(ROOT/'approval.json',approval)
    # Reuse the verified public local weights through a separate copied store.
    prior=WORKSPACE/'.tmp/priority-model-v2/local-llm-qwen3'
    old_models=prior/'runtime/models';models=ROOT/'runtime/models'
    rel=Path('manifests/registry.ollama.ai/library/qwen3/4b-instruct')
    old_manifest=old_models/rel;manifest=json.loads(old_manifest.read_text(encoding='utf-8'))
    original=old_models/'blobs'/('sha256-'+MODEL_DIGEST)
    assert sha(original)==MODEL_DIGEST
    record=json.loads(original.read_text(encoding='utf-8'))
    origin_layers=[r for r in manifest['layers'] if r['digest']=='sha256:'+MODEL_DIGEST]
    assert len(origin_layers)==1 and record['config']==manifest['config']
    assert record['layers']==[r for r in manifest['layers'] if r not in origin_layers]
    verified={}
    for item in manifest['layers']+[manifest['config']]:
        relative=Path('blobs')/item['digest'].replace(':','-')
        src=old_models/relative;dst=models/relative
        assert src.stat().st_size==item['size'] and 'sha256:'+sha(src)==item['digest']
        dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(src,dst)
        assert sha(dst)==item['digest'].split(':')[1]
        verified[str(dst.relative_to(WORKSPACE))]=sha(dst)
    # Use the exact original registry manifest, already present and verified
    # inside Ollama's provenance wrapper. This preserves the registry digest
    # when opening a copied store without the old runtime's index cache.
    write(ROOT/'setup/source-wrapper-manifest.json',manifest)
    dst=models/rel;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(original,dst)
    assert sha(dst)==MODEL_DIGEST
    verified[str(dst.relative_to(WORKSPACE))]=sha(dst)
    write(ROOT/'setup/model-files.json',{'expected_model_digest':MODEL_DIGEST,'files':verified,'prior_weights_copied_unchanged':True,'new_network_download':False})
    metadata=json.loads((prior/'setup/portable-runtime.json').read_text(encoding='utf-8'))
    metadata={k:v for k,v in metadata.items() if k!='files'}
    assert sha(metadata['executable'])==metadata['executable_sha256']
    write(ROOT/'setup/portable-runtime.json',metadata)
    print(json.dumps({k:approval[k] for k in ('records','workbook_sha256','class_distribution','language_distribution','possible_urgent_distribution','blank_administrative_cells')},ensure_ascii=True))
    print(json.dumps({'approval_manifest_sha256':sha(ROOT/'approval.json'),'verified_model_digest':MODEL_DIGEST,'model_file_hashes':len(verified),'network_download':False}))


if __name__=='__main__':main()
