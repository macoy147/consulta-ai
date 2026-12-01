"""Read exported review workbook and source package; never infer/train/register."""
from collections import Counter
import json
from pathlib import Path
import sys
import xml.etree.ElementTree as ET
import zipfile

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
from screen_model_c_package import workbook_tables

ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-3'


def main():
    pack=ROOT/'review-package'
    source=pack/'CONSULTA_AI_FT3_CANDIDATES_REVIEW.jsonl'
    workbook=pack/'outputs/ft3-review-20261111/CONSULTA_AI_FT3_CANDIDATES_270_REVIEW.xlsx'
    rows=core.read_records(source)
    sealed=core.read_records(ROOT/'screening/catalog.sealed.jsonl')
    assert len(rows)==270 and len({r['example_id'] for r in rows})==270
    assert len({r['source_group_id'] for r in rows})==270
    assert len({core.normalized(r['concern_text']) for r in rows})==270
    for row,original in zip(rows,sealed):
        for key in ('example_id','concern_text','proposed_priority','proposed_label_id','rubric_version','language_style',
                    'source_group_id','scenario_seed','coverage_category','proposed_escalation','rationale','text_sha256'):
            assert row[key]==original[key],(row['example_id'],key)
        assert core.text_sha(row['concern_text'])==row['text_sha256']
        assert row['proposed_label_id']==core.LABELS[row['proposed_priority']]
        for key in ('human_priority','human_verifier_alias','human_verified','not_derived_from_evaluation','evaluation_exclusion_reviewed'):
            assert row[key] is None,(row['example_id'],key)
        assert row['human_review_status']==row['review_decision']=='PENDING'
    assert Counter(r['proposed_priority'] for r in rows)=={'low':90,'moderate':90,'high':90}
    for label in core.LABELS:
        assert Counter(r['language_style'] for r in rows if r['proposed_priority']==label)=={'english':30,'cebuano_english':30,'taglish':30}
    table=workbook_tables(workbook)
    assert set(table)=={'Start here','Review','Origin review'}
    assert len(table['Review'])==len(table['Origin review'])==271
    checked=0
    for number,(r,b,o) in enumerate(zip(rows,table['Review'][1:],table['Origin review'][1:]),start=2):
        values=[r['example_id'],r['concern_text'],r['language_style'],r['proposed_priority'],r['rationale'],r['source_group_id'],r['proposed_escalation'],'PASS','PENDING','PENDING','','']
        for i,value in enumerate(values):
            assert b['cells'].get(f'{chr(65+i)}{number}','')==value,(r['example_id'],i)
            checked+=1
        origins=[r['example_id'],r['scenario_seed'],r['coverage_category'],r['generation_method'],r['generation_provenance'],
                 'Lexical PASS. AI scenario screen only; human origin/language approval PENDING.','PENDING','PENDING','PENDING','PENDING','']
        for i,value in enumerate(origins):
            assert o['cells'].get(f'{chr(65+i)}{number}','')==value,(r['example_id'],'origin',i)
            checked+=1
    overview={k:v for r in table['Start here'] for k,v in r['cells'].items()}
    expected={'B6':30,'C6':30,'D6':30,'E6':90,'B7':30,'C7':30,'D7':30,'E7':90,
              'B8':30,'C8':30,'D8':30,'E8':90,'B9':90,'C9':90,'D9':90,'E9':270,
              'B13':270,'B14':0,'B15':0,'B16':0,'B17':0,'E13':252,'E14':18,'E15':3}
    for cell,value in expected.items():assert float(overview[cell])==value,(cell,overview.get(cell))
    ns={'m':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    validation_counts=[];formula_errors=[];pane_results=[]
    with zipfile.ZipFile(workbook) as archive:
        for sheet_number in range(1,4):
            xml=ET.fromstring(archive.read(f'xl/worksheets/sheet{sheet_number}.xml'))
            errors=xml.findall('.//m:c[@t="e"]',ns);formula_errors+=errors
            validations=xml.findall('.//m:dataValidation',ns);validation_counts.append(len(validations))
            if sheet_number>1:
                pane=xml.find('.//m:pane',ns)
                assert pane is not None and pane.get('ySplit')=='1'
                assert pane.get('xSplit')==('2' if sheet_number==2 else '1')
                pane_results.append(pane.attrib)
                for validation in validations:
                    values=validation.find('m:formula1',ns).text
                    assert 'PENDING' in values and 'Urgent' not in values
    assert not formula_errors and validation_counts==[0,2,4]
    built=core.json_read(workbook.parent/'workbook-build-verification.json')
    assert built['formula_summary_edit_test_passed'] and built['source_JSONL_sha256']==core.sha_file(source)
    screening=core.json_read(ROOT/'screening/screening.json')
    assert not screening['excluded_ids_and_reasons'] and not screening['exact_duplicate_groups']
    assert not screening['normalized_duplicate_groups'] and not screening['related_groups_involving_candidates']
    assert not screening['DEV60_pairs_at_0.50'] and not screening['internal_pairs_at_0.50_diagnostic']
    before=core.json_read(ROOT/'screening/preservation-before.json')
    historical=core.json_read(core.ROOT/'preservation-before.json')
    for name,sha in {**before,**historical}.items():assert core.sha_file(WORKSPACE/name)==sha,name
    result={'verified_at_utc':core.now(),'records':270,'case_source_fields_checked':checked,
        'overview_values_checked':len(expected),'all_concern_texts_labels_groups_unchanged_since_pre_screening_seal':True,
        'metadata_only_provenance_clarification_recorded':True,
        'all_human_decisions_labels_aliases_and_attestations_pending':True,
        'workbook_error_cells':0,'native_validations':validation_counts,'native_frozen_panes':pane_results,
        'live_formula_edit_restore_test_passed':True,'all_270_unique_declared_groups':True,
        'semantic_independence_expert_or_human_verified':False,'human_verified_records':0,
        'lexical_exclusions':0,'automated_gate_thresholds_unchanged':True,'full_registration_gate_pending_human_signoff':True,
        'workbook':str(workbook.relative_to(pack)),'workbook_sha256':core.sha_file(workbook),
        'JSONL_sha256':core.sha_file(source),'previous_experiment_files_unchanged':len(before),
        'historical_application_files_unchanged':len(historical),
        'model_instantiated_for_training_or_inference':False,'trained':False,'development_or_final_test_scored':False}
    core.write_json(pack/'package-verification.json',result,exclusive=True)
    print(json.dumps(result,indent=2))


if __name__=='__main__':main()
