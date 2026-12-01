"""Public author-release schema, source-family and split audit; no model code."""
from collections import Counter,defaultdict
import csv
import hashlib
import json
from pathlib import Path
import re
import sys
import unicodedata
import xml.etree.ElementTree as ET
import zipfile

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/student-complaints-public-audit'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data


def load(path):
    with path.open(encoding='utf-8-sig',newline='') as stream:return list(csv.DictReader(stream,strict=True))


def write(path,value):core.write_json(path,value,exclusive=True)


def xlsx_rows(path):
    ns={'m':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    with zipfile.ZipFile(path) as archive:
        shared=[]
        if 'xl/sharedStrings.xml' in archive.namelist():
            shared=[''.join(n.text or '' for n in item.findall('.//m:t',ns)) for item in ET.fromstring(archive.read('xl/sharedStrings.xml'))]
        raw=[]
        for row in ET.fromstring(archive.read('xl/worksheets/sheet1.xml')).findall('m:sheetData/m:row',ns):
            vals={}
            for cell in row.findall('m:c',ns):
                col=''.join(c for c in cell.get('r') if c.isalpha());v=cell.find('m:v',ns)
                value=v.text if v is not None else ''.join(n.text or '' for n in cell.findall('.//m:t',ns))
                vals[col]=shared[int(value)] if cell.get('t')=='s' else value or ''
            raw.append(vals)
    header=raw[0]
    return [{header.get(k,k):v for k,v in row.items()} for row in raw[1:] if any(row.values())]


def norm(text):return ' '.join(unicodedata.normalize('NFKC',text).casefold().split())


def stripped(text):
    t=norm(text)
    # Generic observed public augmentation suffixes. Used only for grouping,
    # never to rewrite an exported candidate or infer its priority.
    endings=(r'\s*(?:please look into it|needs attention|kindly verify and take action|requesting a quick check|'
             r'would appreciate a resolution soon|this is affecting regular activities)[.!]*\s*$',r'\s*\(variation-\d+\)[.!]*\s*$')
    while True:
        before=t
        for p in endings:t=re.sub(p,'',t).strip()
        if t==before:break
    return re.sub(r'[^\w\s]','',t)


def duplicate_counts(rows,fn):
    c=Counter(fn(r) for r in rows)
    return {'unique':len(c),'duplicate_groups':sum(v>1 for v in c.values()),
        'rows_in_duplicate_groups':sum(v for v in c.values() if v>1),'extra_copies':sum(v-1 for v in c.values())}


def main():
    out=ROOT/'structural'
    if out.exists():raise RuntimeError('Structural audit exists; preserve it.')
    downloaded=core.json_read(ROOT/'download-manifest.json')
    for item in downloaded['files']:assert core.sha_file(ROOT/item['path'])==item['sha256']
    ihec=WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit'
    old=core.json_read(ihec/'completion-manifest.json')
    before=core.json_read(ihec/'structural/preservation-before.json')
    before[str((ihec/'completion-manifest.json').relative_to(WORKSPACE))]=core.sha_file(ihec/'completion-manifest.json')
    for name,sha in old['files'].items():before[str((ihec/name).relative_to(WORKSPACE))]=sha
    for name,sha in old['source_hashes'].items():before[str((HERE.parent/'ihec-public-audit'/name).relative_to(WORKSPACE))]=sha
    addendum=core.json_read(ihec/'byte-format-addendum-manifest.json')
    before[str((ihec/'byte-format-addendum-manifest.json').relative_to(WORKSPACE))]=core.sha_file(ihec/'byte-format-addendum-manifest.json')
    for name,sha in addendum['new_files'].items():before[str(Path(name))]=sha
    for name,sha in before.items():assert core.sha_file(WORKSPACE/name)==sha,name
    out.mkdir();write(out/'preservation-before.json',before)
    splits={name:load(ROOT/'source'/name) for name in ('train.csv','test.csv')}
    csv_rows=splits['train.csv']+splits['test.csv'];csv_ids={r['ID'] for r in csv_rows}
    workbook=xlsx_rows(ROOT/'source/university_students_complaints.xlsx');by_id={r['ID']:r for r in workbook}
    assert len(by_id)==len(workbook)==396 and len(csv_ids)==len(csv_rows)==332
    fields=['Complaint_Description','Category','Severity','Complaint_Group_ID','Student_Dept','Aspects','Responsible_Departments','Primary_Department']
    differing=Counter(k for row in csv_rows for k in fields if row[k]!=by_id[row['ID']][k])
    assert not differing,differing
    assert set(r['ID'] for r in splits['train.csv']).isdisjoint(r['ID'] for r in splits['test.csv'])
    rows=sorted(workbook,key=lambda r:int(r['ID']));group=data.Groups(len(rows));maps=[{} for _ in range(3)]
    for i,row in enumerate(rows):
        for value,index in zip((row['Complaint_Group_ID'],norm(row['Complaint_Description']),stripped(row['Complaint_Description'])),maps):
            if value in index:group.join(i,index[value])
            else:index[value]=i
    related=[{'example_id':r['ID'],'concern_text':stripped(r['Complaint_Description'])} for r in rows]
    near_groups,pairs,_=data.related_groups(related,.85)
    indices={r['ID']:i for i,r in enumerate(rows)}
    for g in near_groups:
        for r in g[1:]:group.join(indices[g[0]['example_id']],indices[r['example_id']])
    family={r['ID']:'USC-F'+str(group.find(i)).zfill(3) for i,r in enumerate(rows)}
    buckets=defaultdict(list)
    for r in rows:buckets[family[r['ID']]].append(r)
    native={r['ID']:name for name,rs in splits.items() for r in rs}
    def cross(fn):
        a={fn(r) for r in splits['train.csv']};b={fn(r) for r in splits['test.csv']}
        return {'train_groups':len(a),'test_groups':len(b),'shared_groups':len(a&b),
            'test_rows_sharing_train_group':sum(fn(r) in a for r in splits['test.csv'])}
    cross_split={'declared_group_id':cross(lambda r:r['Complaint_Group_ID']),
        'exact_text':cross(lambda r:r['Complaint_Description']),
        'normalized_text':cross(lambda r:norm(r['Complaint_Description'])),
        'stripped_text':cross(lambda r:stripped(r['Complaint_Description'])),
        'expanded_family':cross(lambda r:family[r['ID']])}
    catalog=[]
    for key,rs in sorted(buckets.items()):
        eligible=[r for r in rs if native.get(r['ID'])=='train.csv']
        candidate=min(eligible,key=lambda r:int(r['ID'])) if eligible else None
        catalog.append({'family_id':key,'rows':len(rs),'source_ids':[r['ID'] for r in rs],
            'declared_groups':sorted({r['Complaint_Group_ID'] for r in rs},key=int),
            'categories':dict(Counter(r['Category'] for r in rs)),
            'source_severities':dict(Counter(r['Severity'] for r in rs)),
            'csv_train_members':sum(native.get(r['ID'])=='train.csv' for r in rs),
            'csv_test_members':sum(native.get(r['ID'])=='test.csv' for r in rs),
            'workbook_only_members':sum(r['ID'] not in native for r in rs),
            'representative':min(rs,key=lambda r:int(r['ID'])),
            'train_representative':candidate})
    write(out/'family-membership.public.json',family);write(out/'family-catalog.public.json',catalog)
    write(out/'near-pairs.public.json',pairs)
    result={'downloaded_files':len(downloaded['files']),
        'csv_rows':len(csv_rows),'csv_split_rows':{k:len(v) for k,v in splits.items()},'xlsx_rows':len(rows),
        'xlsx_only_records':len(rows)-len(csv_rows),'csv_values_match_xlsx_for_model_relevant_fields':True,
        'csv_categories':dict(Counter(r['Category'] for r in csv_rows)),
        'xlsx_categories':dict(Counter(r['Category'] for r in rows)),
        'csv_original_severity':dict(Counter(r['Severity'] for r in csv_rows)),
        'xlsx_original_severity':dict(Counter(r['Severity'] for r in rows)),
        'declared_csv_groups':len({r['Complaint_Group_ID'] for r in csv_rows}),
        'declared_xlsx_groups':len({r['Complaint_Group_ID'] for r in rows}),
        'expanded_families':len(buckets),
        'families_merging_multiple_declared_ids':sum(len(c['declared_groups'])>1 for c in catalog),
        'expanded_families_with_source_severity_conflicts':sum(len(c['source_severities'])>1 for c in catalog),
        'additional_near_pair_edges_after_wrapper_stripping':len(pairs),'native_split_overlap':cross_split,
        'duplicates':{scope:{key:duplicate_counts(rs,fn) for key,fn in {
            'exact':lambda r:r['Complaint_Description'],'normalized':lambda r:norm(r['Complaint_Description']),
            'wrapper_stripped':lambda r:stripped(r['Complaint_Description'])}.items()}
            for scope,rs in (('csv',csv_rows),('xlsx',rows))},
        'blank_text':sum(not r['Complaint_Description'].strip() for r in rows),
        'missing_group_id':sum(not r['Complaint_Group_ID'].strip() for r in rows),
        'original_74_seed_block_present':all(str(i) in by_id for i in range(1,75)),
        'qualification':'Grouped wording families are not verified independent student events. Workbook expands public audit scope but no extra workbook-only row is silently accepted for training.',
        'preserved_historical_hashes':len(before),'model_loaded_or_scored':False}
    write(out/'audit.json',result)
    for name,sha in before.items():assert core.sha_file(WORKSPACE/name)==sha,name
    print(json.dumps(result,indent=2))


if __name__=='__main__':main()
