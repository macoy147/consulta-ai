"""Verify exported review fields, expanded source-family screens and preservation."""
from collections import Counter,defaultdict
from datetime import datetime,timezone
import csv
import io
import json
from pathlib import Path
import posixpath
import re
import xml.etree.ElementTree as ET
import zipfile

from prepare_package import ROOT,BASE,OUT,HERE,WORKSPACE,SOURCES,load_csv,workbook_rows,trusted_helpers,read,write
import core
import data


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Final package already sealed; preserve it.')
    rows=core.read_records(OUT/'CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.jsonl')
    summary=read(ROOT/'package-summary.json')
    before=read(ROOT/'preservation-before.json')
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    # Include all members of source families that were semantically consolidated,
    # not only the prior audit's narrow family ID of each retained representative.
    source_members={key:{} for key in SOURCES}
    for key,meta in SOURCES.items():
        folder='final-review' if key=='KAG' else 'review'
        for row in core.read_records(BASE/meta['area']/folder/'proposed-candidates.review-only.jsonl'):
            source_members[key][row.get('source_id',row.get('example_id'))]=row.get('family_id',row.get('source_family',row.get('lexical_family')))
    selected_families={key:{r['source_family_id'] for r in rows if r['source_key']==key} for key in SOURCES}
    for group in read(ROOT/'scenario-consolidations.public.json'):
        for identity in group['members']:
            key,source_id=identity.split(':',1)
            selected_families[key].add(source_members[key][source_id])
    public=[]
    membership=read(BASE/'ihec-public-audit/structural/family-membership.public.json')
    for row in load_csv(BASE/'ihec-public-audit/huggingface/indonesian_campus_complaints_44k.csv'):
        f=membership[row['id']]
        if f in selected_families['IHEC']:public.append({'example_id':'IHEC:'+row['id'],'concern_text':row['text_masked'],'family':'IHEC:'+f,'role':'public'})
    membership=read(BASE/'student-complaints-public-audit/review/family-membership.reviewed.public.json')
    for row in workbook_rows(BASE/'student-complaints-public-audit/source/university_students_complaints.xlsx'):
        f=membership[row['ID']]
        if f in selected_families['USC']:public.append({'example_id':'USC:'+row['ID'],'concern_text':row['Complaint_Description'],'family':'USC:'+f,'role':'public'})
    membership=read(BASE/'kaggle-public-audit/structural/family-membership.public.json')
    with zipfile.ZipFile(BASE/'kaggle-public-audit/source/liamyyc__university-student-support-ticket-dataset__v1.zip') as archive:
        for name in archive.namelist():
            for row in csv.DictReader(io.StringIO(archive.read(name).decode('utf-8-sig')),strict=True):
                f=membership[row['Query_ID']]
                if f in selected_families['KAG']:public.append({'example_id':'KAG:'+row['Query_ID'],'concern_text':row['Query_Text'],'family':'KAG:'+f,'role':'public'})
    old_screen=read(ROOT/'leakage-screening.json');protected=[]
    for name,digest in old_screen['protected_source_hashes'].items():
        path=WORKSPACE/name;assert core.sha_file(path)==digest
        role=path.name.rsplit('.',1)[0]
        if path.name=='development.frozen.jsonl':role='DEV60'
        elif path.name=='synthetic.accepted.jsonl':role='REV90'
        elif path.name=='augmentation.accepted.jsonl':role='FT3_270'
        elif 'rubric-proposed' in path.name:role='FT2_public79'
        protected.extend({'example_id':role+':'+str(i),'concern_text':core.input_text(r),'role':role} for i,r in enumerate(core.read_records(path)))
    grouped,_,_=data.related_groups(public+protected,.85)
    blocked=[]
    for group in grouped:
        roles={r['role'] for r in group if r['role']!='public'}
        if roles:
            blocked.extend({'public_family':r['family'],'protected_roles':sorted(roles)} for r in group if r['role']=='public')
    dev=[data.grams(r['concern_text']) for r in protected if r['role']=='DEV60']
    for row in public:
        g=data.grams(row['concern_text'])
        if any(data.jaccard(g,p)>=.5 for p in dev):blocked.append({'public_family':row['family'],'protected_roles':['DEV60_0.50']})
    assert not blocked,'Expanded consolidated public family has a protected lexical match. Stop delivery and review exclusions.'
    expanded={'public_family_rows_screened':len(public),'public_family_row_counts':dict(Counter(r['example_id'].split(':')[0] for r in public)),
        'protected_records_screened':len(protected),'thresholds':old_screen['thresholds'],
        'lexical_hits':blocked,'all_semantically_consolidated_source_family_members_included':True,
        'protected_source_hashes':old_screen['protected_source_hashes'],'scope':'Lexical screening only. Semantic/origin approval remains pending.',
        'protected_text_or_case_ids_exported':False,'final_cohort_opened':False,'model_inference_performed':False}
    write(ROOT/'expanded-family-screening.json',expanded)
    # Independently parse the exported XLSX, including human-input cells, native
    # list validation, frozen panes, source text hashes and cached formula counts.
    ns={'m':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    xlsx=OUT/'CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.xlsx'
    with zipfile.ZipFile(xlsx) as archive:
        shared=[]
        if 'xl/sharedStrings.xml' in archive.namelist():
            shared=[''.join(n.text or '' for n in r.findall('.//m:t',ns)) for r in ET.fromstring(archive.read('xl/sharedStrings.xml'))]
        relationships={r.get('Id'):r.get('Target') for r in ET.fromstring(archive.read('xl/_rels/workbook.xml.rels'))}
        sheets={}
        for sheet in ET.fromstring(archive.read('xl/workbook.xml')).findall('m:sheets/m:sheet',ns):
            target=relationships[sheet.get('{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id')]
            member=target.lstrip('/') if target.startswith('/') else posixpath.normpath('xl/'+target)
            tree=ET.fromstring(archive.read(member));cells={}
            for cell in tree.findall('.//m:sheetData/m:row/m:c',ns):
                v=cell.find('m:v',ns)
                value=v.text if v is not None else ''.join(n.text or '' for n in cell.findall('.//m:t',ns))
                if cell.get('t')=='s':value=shared[int(value)]
                cells[cell.get('r')]=value or ''
            sheets[sheet.get('name')]=(cells,tree)
        assert set(sheets)=={'Start here','Review'}
        cells,tree=sheets['Review']
        for i,row in enumerate(rows,2):
            assert cells['A'+str(i)]==row['review_id']
            assert cells['B'+str(i)]==row['concern_text_original']
            assert core.text_sha(cells['B'+str(i)])==row['source_text_sha256']
            assert cells['C'+str(i)]==row['proposed_priority']
            assert all(cells.get(c+str(i),'')=='' for c in 'EFG')
            assert cells['R'+str(i)]=='Not reviewed'
        validations=tree.findall('m:dataValidations/m:dataValidation',ns)
        validation_text=[(v.get('sqref'),v.find('m:formula1',ns).text) for v in validations]
        assert any('E2:E49' in address and 'Accept' in text for address,text in validation_text)
        assert any('F2:F49' in address and 'Low' in text and 'Moderate' in text and 'High' in text and 'Urgent' not in text for address,text in validation_text)
        pane=tree.find('m:sheetViews/m:sheetView/m:pane',ns)
        assert pane is not None and pane.get('xSplit')=='2' and pane.get('ySplit')=='1'
        guide=sheets['Start here'][0]
        for cell,expected in {'B5':48,'B6':5,'B7':25,'B8':17,'B9':1,'B10':0,'B11':0,'B36':27,'B37':21,'B38':0,'B41':10,'B42':11,'B43':27,'B45':42,'B46':43}.items():assert float(guide[cell])==expected,(cell,guide[cell])
    assert 'matched 0 entries' in (ROOT/'authoring/workbook-inspection.txt').read_text(encoding='utf-8')
    validation={'exported_rows':len(rows),'exact_source_text_reconciled':True,'xlsx_jsonl_text_and_hash_agreement':True,
        'all_human_fields_blank':True,'human_field_workflow_checks':read(ROOT/'authoring/workflow-checks.json'),
        'native_data_validations_verified':validation_text,'native_freeze_panes_verified':True,
        'summary_cached_values_verified':True,'formula_error_scan_matches':0,
        'rendered_views_inspected':['Start here: rubric/counts','Start here: instructions/sources/provenance','Review: concerns/rationale/blank inputs','Review: provenance/warnings/status'],
        'native_Excel_session_tested':False,'prior_hashes_preserved':len(before)}
    write(ROOT/'verification.json',validation)
    counts=summary['proposed_label_counts']
    flagged=[r for r in rows if r['semantic_topic_state_alerts']]
    report=f'''# Targeted FT-5 public-candidate human review

Prepared 2026-11-11. **Review package only. No FT-5 training, registration or model scoring.** D3 remains the development champion. Existing models, protected corpora, earlier audits, application files and databases are unchanged.

| Proposal | Cases |
|---|---:|
| Low | {counts['Low']} |
| Moderate | {counts['Moderate']} |
| High | {counts['High']} |
| Needs Review | {counts['Needs Review']} |
| Exclude included in package | 0 |
| Total | {len(rows)} |

Sources: **10 IHEC, 11 University Students Complaints, 27 Kaggle University Student Support Ticket** representatives. Provenance: **27 explicitly synthetic, 21 unclear, 0 independently verified human-authored**. Unclear does not establish synthetic origin or verified human authorship. Original source-label semantics were not inherited as CONSULTA.AI ground truth.

There are **48 conservative review scenario-family representatives**. Source generator lineage is incomplete, so human semantic review may merge further. **42 Moderate/High proposals** directly address that boundary; **43 boundary-review cases** include the one Needs Review placement example. Five Low proposals provide stability contrasts. These usefulness counts are research judgments, not measured accuracy.

Selection prioritizes explicit missing-credit progression consequences, final required courses, graduation/clearance, thesis/dissertation/defense, mandatory exams, unresolved access problems and recovery contrasts. It does not fill the sources' missing repeated-assessment-failure/accumulated-backlog evidence by inventing text. Four IHEC thesis-clearance template variants became one representative. Cross-source exam-clash and final-exam participation-denial cases were consolidated; missing-grade, unavailable-adviser, classroom-equipment and project-group variants also received conservative public-only consolidation. No original audit, source text or source label was modified. All 118 prior public proposals have a selection-decision record.

The former Kaggle High proposal **7336** is **Needs Review** here because the text does not settle whether the clinical-placement selection is a mandatory progression step. This package-only proposal change follows the lower-adjacent/explicit-evidence rule; the prior audit remains unchanged. It is not automatically Moderate or High.

## Leakage and origin warnings

The existing normalized/exact, character-5-gram Jaccard >=0.85 and extra DEV60 >=0.50 screens were rerun against DEV60 60, REV90 90, FT3-270 270, FT2-public79 79, Stanford validation 2,933, Stanford test 2,932 and UPenn 3,496 (**9,860 records**). Final expanded screening includes **{len(public)} public family members**, including all available original families merged by the semantic consolidation decisions: {', '.join(k+' '+str(v) for k,v in expanded['public_family_row_counts'].items())}. **Zero lexical family hits or exclusions.** The selected 48 also have no exact/normalized/0.85 internal duplicate groups.

**14 representatives have broad topic/state alerts**, visibly marked in the workbook. They require human semantic/origin review and are not proven derivatives. Their Review IDs are {', '.join(r['review_id'] for r in flagged)}. Neither screen-negative text nor a human attestation proves undocumented generator lineage. All records retain origin warnings; Indonesian texts require a qualified original-language reviewer, and the University Students Complaints source needs privacy/authorship review. No protected wording or protected case identifiers appear in the package. No registered future-final cohort was available; it was not opened or screened. That check remains pending before registration.

## Review workflow

Open **Start here**, then **Review**. Yellow columns E:G contain blank **Human Decision**, **Human Final Label**, and **Human Notes** fields. Choose Accept, Revise, Exclude or Needs Review. Enter Low, Moderate or High as the final label for Accept/Revise, and explain label/origin/family decisions in notes. Do not edit source fields. Possible Urgent belongs only in human escalation notes, never the class list. Reviewers see AI proposals, so completed sign-off must be described as assisted research-team review, not blinded independent expert validation.

All source texts were reconciled against the unchanged downloaded source CSV/workbook, then SHA-256 checked against the prior audits and exported XLSX. The machine-readable copy preserves original source labels, proposed labels, source revision/URL/license, provenance qualification, scenario identifiers and blank human fields. The workbook includes the rubric, lower-adjacent tie-break, filters, frozen identifiers/headers and dropdowns. Ready for adjudication is field-completion status, not training approval.

## Files and verification

- `CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.xlsx`
- `CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.jsonl`
- `REVIEW_PACKAGE_REPORT.md`

All three are under ignored `.tmp/priority-model-v2/ft-5-public-review/outputs/20261111-targeted-review/`. Source/member selection, semantic consolidations, screening, source hashes, validation and completion evidence remain in the isolated parent review area. The workbook/JSONL are review artifacts, not registered training datasets.

Validation passed: 48 exported rows; exact source-text/hash agreement between XLSX and JSONL; all 144 human-entry cells blank; native validation lists and two-column/one-row frozen panes verified in XLSX; cached summary counts checked; zero formula-error matches; six disposable in-memory workflow checks restored to blank; four visual views inspected. Native Excel interaction was not tested. **{len(before)} earlier artifact hashes verified unchanged.** No additional sources searched, dependencies installed, synthetic replacements generated, application/database tests run, or final-test data accessed.

Commands, from the workspace root:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5-public-review/prepare_package.py
& 'C:/Users/Carl/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node.exe' 'C:/Users/Carl/.codex/plugins/cache/openai-primary-runtime/spreadsheets/26.1105.12137/skills/spreadsheets/container_tools/mark_artifact_operation_started.mjs' --operation-kind create --expected-output-count 1 --output-format xlsx
& 'C:/Users/Carl/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/bin/node.exe' tools/concern-ai/priority-model-v2/ft-5-public-review/build_workbook.mjs
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-5-public-review/verify_and_report.py
```

**Stop boundary:** human review/adjudication, origin/family approval, future-final screening and explicit experiment approval remain outstanding. No training or scoring follows automatically from completing this workbook.
'''
    with (OUT/'REVIEW_PACKAGE_REPORT.md').open('x',encoding='utf-8',newline='\n') as stream:stream.write(report)
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    paths=[p for p in OUT.iterdir() if p.is_file()]
    paths.extend(p for p in ROOT.iterdir() if p.is_file())
    paths.extend(p for p in (ROOT/'authoring').iterdir() if p.is_file())
    paths.extend(p for p in HERE.iterdir() if p.is_file())
    manifest={'completed_at_utc':datetime.now(timezone.utc).isoformat(),'candidate_count':48,'proposal_counts':counts,
        'human_decisions_supplied':0,'accepted_training_records':0,'training_or_inference_performed':False,
        'future_final_cohort_accessed':False,'earlier_hashes_preserved':len(before),
        'final_expanded_source_family_screening':expanded,
        'files':{str(p.relative_to(WORKSPACE)):core.sha_file(p) for p in sorted(paths)},
        'deliverable_hashes':{p.name:core.sha_file(p) for p in OUT.iterdir() if p.is_file() and p.suffix in ('.xlsx','.jsonl','.md')}}
    write(ROOT/'completion-manifest.json',manifest)
    print(json.dumps({'status':'complete','candidate_count':48,'proposals':counts,
        'final_public_family_rows_screened':len(public),'earlier_hashes_preserved':len(before),
        'deliverable_hashes':manifest['deliverable_hashes']},indent=2))


if __name__=='__main__':main()
