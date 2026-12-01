"""Assemble the pending human-review bundle; no model or registration interface."""
from collections import Counter
from pathlib import Path
import sys
import zipfile

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core

ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-3'


def main():
    pack=ROOT/'review-package'
    verification=core.json_read(pack/'package-verification.json')
    candidate=pack/'CONSULTA_AI_FT3_CANDIDATES_REVIEW.jsonl'
    workbook=pack/verification['workbook']
    assert core.sha_file(candidate)==verification['JSONL_sha256']
    assert core.sha_file(workbook)==verification['workbook_sha256']
    assert verification['all_human_decisions_labels_aliases_and_attestations_pending']
    assert verification['human_verified_records']==0
    rows=core.read_records(candidate)
    screening=core.json_read(ROOT/'screening/screening.json')
    assert len(rows)==270 and not screening['excluded_ids_and_reasons']
    before=core.json_read(ROOT/'screening/preservation-before.json')
    historical=core.json_read(core.ROOT/'preservation-before.json')
    for name,sha in {**before,**historical}.items():assert core.sha_file(WORKSPACE/name)==sha,name
    summary={'comparison_counts':screening['comparison_counts'],'generated':270,'retained':270,'automated_exclusions':0,
        'candidate_exact_duplicates':0,'candidate_normalized_duplicates':0,'candidate_near_groups_at_0_85':0,
        'candidate_DEV60_pairs_at_0_50':0,'candidate_internal_pairs_at_0_50':0,
        'thresholds':screening['thresholds_unchanged'],'human_semantic_origin_and_language_review':'PENDING',
        'independent_semantic_origin_proven':False,'generator_had_prior_protected_context':True,
        'human_verified_records':0,'full_training_registration_gate':'BLOCKED_PENDING_EXPLICIT_HUMAN_SIGNOFF',
        'future_final_scope_limitation':screening['future_final_inventory_scope'],
        'protected_original_texts_or_labels_included_in_review_bundle':False}
    core.write_json(pack/'SCREENING_SUMMARY.json',summary,exclusive=True)
    manifest={'package_status':'CANDIDATE_REVIEW_ONLY_NOT_APPROVED_FOR_TRAINING','created_at_utc':core.now(),
        'records':270,'priority_counts':dict(Counter(r['proposed_priority'] for r in rows)),
        'class_language_counts':{label:dict(Counter(r['language_style'] for r in rows if r['proposed_priority']==label)) for label in core.LABELS},
        'language_totals':dict(Counter(r['language_style'] for r in rows)),
        'escalation_counts':dict(Counter(r['proposed_escalation'] for r in rows)),
        'unique_example_ids':270,'unique_declared_source_group_ids':270,'human_verified_records':0,
        'human_decisions_and_labels':'PENDING','human_aliases':'BLANK','human_origin_attestations':'PENDING',
        'research_team_review_not_independent_expert_validation':True,
        'generation_was_blinded':False,'semantic_independence_requires_human_review':True,
        'new_case_texts_not_rewritten_after_screening':True,'metadata_clarification':str((ROOT/'screening/provenance-clarification.json').relative_to(ROOT)),
        'files_relative_to_review_package':{str(p.relative_to(pack)):core.sha_file(p) for p in
            (candidate,workbook,pack/'REVIEW_GUIDE.md',pack/'SCREENING_SUMMARY.json',pack/'package-verification.json')},
        'source_code_hashes':{p.name:core.sha_file(p) for p in HERE.iterdir() if p.is_file()},
        'review_workbook_builder_sha256':core.sha_file(ROOT/'workbook-build/build_review.mjs'),
        'all_prior_FT1_FT2_files_unchanged':len(before),'historical_application_files_unchanged':len(historical),
        'model_instantiated_for_training_or_inference':False,'training_started':False,'registered_for_training':False,
        'DEV60_Stanford_test_UPenn_or_future_final_scored':False,'application_or_database_access':False,
        'future_starting_adapter_sha256':'f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8'}
    final_manifest=pack/'FT3_REVIEW_PACKAGE_MANIFEST.json'
    core.write_json(final_manifest,manifest,exclusive=True)
    archive=ROOT/'CONSULTA_AI_FT3_CANDIDATE_REVIEW_PACKAGE.zip'
    files=[(workbook,workbook.name),(candidate,candidate.name),(pack/'REVIEW_GUIDE.md','REVIEW_GUIDE.md'),
           (pack/'SCREENING_SUMMARY.json','SCREENING_SUMMARY.json'),(pack/'package-verification.json','package-verification.json'),
           (final_manifest,final_manifest.name)]
    with zipfile.ZipFile(archive,'x',compression=zipfile.ZIP_DEFLATED) as z:
        for source,name in files:z.write(source,name)
    with zipfile.ZipFile(archive) as z:
        assert z.testzip() is None and len(z.namelist())==6
        import hashlib
        for source,name in files:assert hashlib.sha256(z.read(name)).hexdigest()==core.sha_file(source)
    core.write_json(ROOT/'completion-manifest.json',{'status':'STOPPED_FOR_HUMAN_REVIEW','records':270,
        'workbook':str(workbook.relative_to(WORKSPACE)),'workbook_sha256':core.sha_file(workbook),
        'JSONL':str(candidate.relative_to(WORKSPACE)),'JSONL_sha256':core.sha_file(candidate),
        'package_manifest':str(final_manifest.relative_to(WORKSPACE)),'package_manifest_sha256':core.sha_file(final_manifest),
        'review_bundle':str(archive.relative_to(WORKSPACE)),'review_bundle_sha256':core.sha_file(archive),
        'human_approved_records':0,'training_or_scoring':False,'prior_artifacts_preserved':True},exclusive=True)
    print(core.json_read(ROOT/'completion-manifest.json'))


if __name__=='__main__':main()
