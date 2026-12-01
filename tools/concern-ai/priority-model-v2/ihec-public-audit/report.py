"""Finalize reproducible public-source audit, candidate counts and preservation."""
from collections import Counter
import csv
import hashlib
import json
from pathlib import Path
import sys

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
from audit import load,write


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Audit completed; preserve it.')
    a=core.json_read(ROOT/'structural/audit.json');v=core.json_read(ROOT/'review/review-summary.json')
    sources=core.json_read(ROOT/'download-manifest.json');screen=core.json_read(ROOT/'review/lexical-screening.json')
    concepts=core.json_read(ROOT/'review/cross-language-topic-screening.json')
    before=core.json_read(ROOT/'structural/preservation-before.json')
    tree=core.json_read(ROOT/'metadata/github-tree.json')['tree'];gitnodes={x['path']:x for x in tree if x['type']=='blob'}
    inventory=[]
    for item in sources['files']:
        path=ROOT/item['path'];assert core.sha_file(path)==item['sha256']
        r={**item,'row_count':len(load(path)) if path.suffix.lower()=='.csv' else None,
           'github_git_blob_matches_hf':None}
        if path.is_relative_to(ROOT/'huggingface'):
            name=path.relative_to(ROOT/'huggingface').as_posix()
            if name in gitnodes:
                blob=path.read_bytes();gitsha=hashlib.sha1(b'blob '+str(len(blob)).encode()+b'\0'+blob).hexdigest()
                r['github_git_blob_matches_hf']=gitsha==gitnodes[name]['sha']
        inventory.append(r)
    write(ROOT/'source-inventory.json',inventory)
    with (ROOT/'source-inventory.csv').open('x',encoding='utf-8',newline='') as stream:
        cols=['path','bytes','sha256','row_count','url','github_git_blob_matches_hf']
        writer=csv.DictWriter(stream,fieldnames=cols);writer.writeheader();writer.writerows(inventory)
    rows=load(ROOT/'huggingface/indonesian_campus_complaints_44k.csv')
    decisions=core.json_read(ROOT/'review/record-review-decisions.json')
    candidates=core.read_records(ROOT/'review/proposed-candidates.review-only.jsonl')
    assert len(candidates)==72 and Counter(r['final_audit_proposal'] for r in candidates)==Counter(v['proposed_classes'])
    assert len({r['family_id'] for r in candidates})==72
    for r in candidates:
        assert r['human_verified'] is False and r['human_priority']=='' and r['semantic_origin_review_required']
        assert core.text_sha(r['concern_text_original'])==r['text_sha256']
    assert sum(a['priority'].values())==sum(a['topics'].values())==sum(a['styles'].values())==44550
    assert sum(v['all_master_record_dispositions'].values())==44550
    # Supplementary domain-screen inventory: topic membership is not a rubric label.
    subgroup=Counter()
    for r in rows:
        issue=json.loads(r['entities_json'])['jenis_isu']
        if r['target_biro']=='BSP':subgroup['facilities_comfort_infrastructure']+=1
        if r['target_biro']=='HUMAS':subgroup['public_relations_information']+=1
        if r['target_biro']=='PPKS' or any(x in issue for x in ('ppks','klinik','konseling_mahasiswa')):subgroup['safety_health_or_counseling_outside_academic_priority']+=1
        if any(x in issue for x in ('anonimitas','keamanan_data_survei','takut_isi','takut_pembalasan')):subgroup['privacy_anxiety_or_retaliation_fear_requires_separate_evidence']+=1
    write(ROOT/'excluded-domain-indicators.json',dict(subgroup))
    report=HERE/'PUBLIC_DATA_SUITABILITY_AUDIT.md'
    hfurl='https://huggingface.co/datasets/YogaSWD/indonesian-campus-complaints'
    ghurl='https://github.com/YogUNI/indonesian-campus-complaints/tree/'+sources['github']['commit']
    lines=['# IHEC public-data suitability audit','',
        'Audit date: November 11, 2026 (Asia/Manila). **Suitability: PARTIAL, with relabeling and research-team review.** This is a source/data audit, not an FT-5 protocol, training registration, new model run or evaluation score.','',
        'The corpus can contribute a small training-only academic-administration/access review pool. It does not establish broad Moderate-versus-High learning-difficulty coverage or transfer accuracy for Cebuano-English/Taglish. No improvement to CONSULTA.AI has been measured.','',
        '## Exact source, license and downloaded files','',
        f'Primary: [YogaSWD/indonesian-campus-complaints]({hfurl}), IHEC-44.5K, pinned Hugging Face commit `{sources["huggingface_revision"]}`. The API records last modification2026-10-27. Public repository: [YogUNI/indonesian-campus-complaints]({ghurl}), commit `{sources["github"]["commit"]}`. No separate release/tag was established; commit IDs are the version references.','',
        'The dataset-card front matter, card license section and downloaded GitHub `dataset-metadata.json` state CC BY4.0. Reuse is proposed with author/title/source/license attribution and disclosure of derived labels/grouping. No independent provenance, author-rights, privacy-compliance or human-annotation certification is inferred from the license declaration. A standalone LICENSE file was not in the pinned public tree.','',
        'Attribution: Yoga Gusti Rachmadi, Haikal and Lukman (2026), Indonesian Campus Complaints & Aspirations Corpus (IHEC-44.5K), KARMA Research Team / Universitas Mercu Buana; public Hugging Face/GitHub release; CC BY4.0.','',
        'All27 downloaded files, their exact pinned URLs, SHA-256, byte sizes, CSV row counts and GitHub git-blob cross-checks are recorded in ignored `source-inventory.json` and `source-inventory.csv`. Public files were downloaded only; no downloaded code was executed.','',
        '| Core CSV | Rows | SHA-256 |','| --- | ---: | --- |']
    for item in inventory:
        p=Path(item['path'])
        if p.suffix.lower()=='.csv' and ('dictionaries' not in p.parts):
            lines.append(f"| `{item['path']}` | {item['row_count']} | `{item['sha256']}` |")
    lines += ['',
        'Master44550 =11 bureau exports ×4050 each. Released train35640 / validation8910 are row/ID-disjoint exact subsets whose union equals the master. `splits/train.csv` and `splits/val.csv` are byte-identical aliases of the root split files, not extra observations. Do not concatenate master, bureau exports and split aliases into an enlarged corpus.','',
        'Strict UTF-8-sig CSV parsing succeeded, including embedded newlines; all source IDs are unique, all44550 masked texts are nonblank and all priorities are valid. All entities_json fields parsed. Raw and masked text differ on353 rows; use only original text_masked for any later review. The source claims sanitation, which this audit does not certify.','',
        '## Original priority and topic distributions','',
        '| Original priority | English gloss | Records | Percent |','| --- | --- | ---: | ---: |']
    for label,gloss in (('Rendah','Low'),('Sedang','Medium'),('Tinggi','High')):
        n=a['priority'][label];lines.append(f'| {label} | {gloss} | {n} | {n/44550*100:.6f}% |')
    lines += ['', 'The English gloss is a translation of the original label name, not a mapping to CONSULTA.AI. Possible Urgent remains a separate escalation field, never a fourth class.','',
        '| Published category code | Meaning | Rows |','| --- | --- | ---: |']
    meanings={'AKD':'Academic','DSN':'Lecturer','ADM':'IT/administration','KEU':'Financial','FAS':'Facilities',
              'KMH':'Student affairs','KSJ':'Safety','LNN':'Other'}
    for k,n in a['topics'].items():lines.append(f'| {k} | {meanings[k]} | {n} |')
    lines += ['',
        'Each of BAK/BAP/BIMA/BKP/BPM/BSP/BTI/HUMAS/PERPUS/PPKS/ULT has4050 records. The files use BIMA; portions of the card instead use DITMAWA. These are observed schema/documentation differences, not additional classes.','',
        'The next counts are overlapping lexical topic mentions, not exclusive classes, verified severities or counts of independent scenarios. Text counts use only text_masked; canonical-subject counts show what the metadata says. Metadata must never supply facts absent from the actual model input. Complete regex definitions are in `audit.py`.','',
        '| Requested academic topic | Text mentions | Canonical-subject mentions |','| --- | ---: | ---: |']
    for topic,values in a['topic_mentions'].items():
        lines.append(f"| {topic.replace('_',' ')} | {values['text_mentions']} | {values['canonical_subject_mentions']} |")
    lines += ['', 'Excluded/separate domain indicators (overlapping): '+str(dict(subgroup))+'.','',
        '## Priority definitions and Rubric v2.1 compatibility','',
        'The public schema describes an operational triage priority, with Tinggi glossed as High/Emergency, Sedang as Medium and Rendah as Low. The card illustrates High with facilities/service disruption. No reproducible detailed boundary rubric, annotator instructions, individual human sign-offs, independent double-labeling or agreement statistics were located in either pinned repository. The gold-standard wording alone does not establish how human annotations were obtained.','',
        'Every one of the298 bureau+issue keys has a single original priority across its rows/styles. Seven coarser linked families span different priorities. This suggests priority is closely tied to issue taxonomy; it does not prove a particular generation process or that every row was human labeled. Repeated wrapper text and metadata/text discordance are visible; no public generator code or origin lineage was available to resolve their cause.','',
        '| CONSULTA.AI target | Required meaning | IHEC compatibility |','| --- | --- | --- |',
        '| Low | Routine/planning/information/optional/minor issue without meaningful current academic impact | Some requests fit, but a label of Rendah does not override explicit impact in the actual text. |',
        '| Moderate | Real current academic/participation effect, reasonably recoverable, without substantial accumulated/severe consequence | Academic access, record and administration problems can fit even when IHEC calls them Tinggi. |',
        '| High | Substantial/repeated/escalating/unresolved impact, multiple major requirements, explicit failure/progression/completion risk or critical major academic blocker | Require this evidence from the concern itself; outage, anxiety, urgency wording or a bureau label alone is insufficient. |','',
        'No direct Rendah/Sedang/Tinggi -> Low/Moderate/High mapping is accepted. In the72 proposed records,28 differ from the corresponding name-based mapping. This is an AI-assisted rubric-change observation, not a verified IHEC mislabeling rate. Proposed original-to-target counts:','',
        '| Original -> proposed | Records |','| --- | ---: |']
    for k,n in v['original_to_proposed'].items():lines.append(f'| {k} | {n} |')
    lines += ['',
        'Illustrative public-source decisions: BTI-0076 describes learning-platform access failure without explicit major assessment/cutoff consequences, proposed Moderate despite original Tinggi. BPM-0248 is an application for a make-up assessment without an explicitly missed/failed assessment in the text, proposed Low despite original Tinggi. PERPUS-2192 explicitly combines repository failure, an already-submitted required clearance process and approaching defense registration closure, proposed High despite original Sedang. All require bilingual human confirmation; no protected concern is reproduced.','',
        '## Duplicates, style variants and source-family granularity','',
        '| Text definition | Unique | Duplicate groups | Rows in duplicate groups | Extra copies |','| --- | ---: | ---: | ---: | ---: |']
    for name,d in a['duplicates'].items():
        lines.append(f"| {name} | {d['unique']} | {d['duplicate_groups']} | {d['records_in_duplicate_groups']} | {d['extra_duplicate_records']} |")
    n=a['near']
    lines += ['',
        f"Near duplicates: NFKC/casefold/whitespace normalization, character5-gram Jaccard>=0.85, lossless prefix filtering over the entire corpus. There are **{n['distinct_normalized_pair_edges']}** verified pair edges between distinct normalized texts, **{n['multi_record_components']}** multi-record connected components containing **{n['records_in_multi_components']}** rows; total components including singletons **{n['components']}**. Normalized copies are grouped before pair search. Transitive components are a protection mechanism, not proof every pair in a component is mutually0.85 similar.",'',
        'Six styles: '+str(a['styles'])+'. They are Indonesian registers, including Indonesian-English code-switching. They do not supply Cebuano-English or Taglish coverage. Lexical near-duplicate detection misses substantial style paraphrases; unique surface strings are not independent scenarios.','',
        'Observed granularity:297 issue codes,298 bureau+issue keys,1593 canonical subjects,6664 source-reference IDs. Joining shared references OR canonical subjects yields280 components. A conservative operational family definition joins whole bureau+issue groups whenever they share any source-reference ID, yielding278 coarse families. The557 references shared across issue keys reveal20 cross-bureau issue-key pairings; some are alternative renderings of the same service concern.','',
        '**The exact number of genuinely independent real-world concerns is not established by the available provenance.** Neither44550 surface rows nor6664 reference IDs is defensible as that count. The278 coarse families are a deliberately conservative grouping proxy, not278 verified independent student events. Use at most one candidate per proxy family and require further human semantic grouping. Do not claim six styles create six independent scenarios.','',
        '## Released split overlap and high benchmark claims','',
        '| Grouping criterion | Shared train/validation groups | Validation rows sharing training group |','| --- | ---: | ---: |']
    for name,d in a['split_overlap'].items():
        lines.append(f"| {name} | {d['shared_groups']} | {d['validation_rows_in_shared_groups']} |")
    lines += ['',
        'Thus released files are ID-disjoint but not exact-text, lexical-neighbor or source-family disjoint.8880/8910 validation rows share a canonical subject;8841/8910 share a source reference; all8910 share a coarse issue family. These are direct file measurements, not an allegation about undisclosed training code.','',
        'The card reports IndoBERT100% accuracy/Macro-F1 and TF-IDF/SVM99.99%, referring to6682 held-out samples and an experiments/results/benchmark_3way_summary.json file. The pinned public trees contain no such result file, training/split-generation script or6682-row validation artifact; both released validation paths contain8910 rows. The card also shows inconsistent70/15 versus80/20 descriptions.','',
        'The benchmark appears in a multi-task/11-bureau context; a reproducible binding of those headline scores specifically to the three-class priority target was not supplied. No local benchmark was rerun. Family/template overlap and formulaic bureau wording could make a released row-level task easier, but this audit cannot identify the cause of the claimed100% or reproduce the claimed benchmark cohort. Do not treat these scores as CONSULTA.AI priority accuracy or proof of unseen-scenario generalization.','',
        'If any IHEC family enters training, its style variants/related templates cannot serve as independent future evaluation. Native validation is not an untouched family-held-out test for these candidates. No IHEC or existing CONSULTA.AI evaluation artifact was moved into training here.','',
        '## Candidate review pool, exclusions and boundary coverage','',
        'Record-level AI-assisted review inspected90 public records from90 coarse families, using the original masked text rather than inheriting its priority. Only records belonging to the published training partition were considered. Public metadata is retained for provenance/coherence review, not added to future model input. No text was rewritten, translated or augmented.','',
        '| Curated disposition | Records |','| --- | ---: | ---: |',
        '| Proposed Low | 11 |','| Proposed Moderate | 53 |','| Proposed High | 8 |',
        '| Needs Review / ambiguous | 16 |','| Exclude | 2 |','| Total inspected | 90 |','',
        '**72 proposed review candidates in72 distinct coarse source families;0 human-approved/registration-ready training records.** No conflicting proposed labels or redundant selected records were found within the0.85 near-duplicate components. This does not certify semantic independence.','',
        'Master-wide disposition reconciles exactly:72 proposed +28276 Needs Review/unmapped +16202 excluded =44550. Of the28276 Needs Review/unmapped rows,16 were individually assessed as ambiguous and28260 were not assigned a record-level target; many are style variants or outside the selected scope. The16202 exclusions comprise facilities/PR/safety/finance bureau rows for this narrow academic pool plus two individually excluded records. This is an audit-scope decision, not a universal claim that financial or facilities problems never affect academic participation.','',
        'Safety/clinical/counseling, privacy fear, facilities comfort, generic surveys/service satisfaction and emotionally intense but academically unspecified issues are excluded from this review pool or explicitly left unmapped. Informal phrasing, sarcasm and boilerplate require Indonesian-language review. Some rows combine a neutral core request with severe unrelated wrapper text; do not label a whole family from its original taxonomy or transfer a label across styles.','',
        '| Desired Moderate-vs-High boundary | Evidence in review pool | Limitation |','| --- | --- | --- |',
        '| Recoverable academic access/record difficulty vs consequential completion blocker | Present: ordinary portal/grade/approval problems vs required thesis/clearance/graduate-form obstruction | Strongest potential use; eight High proposals and repeated wrappers limit independent diversity. |',
        '| Single failed assessment with recovery vs repeated major failures | Weak or absent as a clear paired record set | Grade administration and similarity-check failure must not be counted as repeated failed academic exams. No fabricated counterpart. |',
        '| One missed task vs multiple major missing requirements | No defensible diverse paired subset established | Assignment mentions often come from course names/core metadata or lecturer complaints, not student missing-work histories. |',
        '| Ordinary admin delay vs progression/graduation/mandatory-assessment blockage | Present as proposed text-level contrasts | Needs bilingual human confirmation of actual consequence, recoverability and institutional terminology. |','',
        '**Recommended initial maximum:50 reviewed and semantically deduplicated families, at most one unchanged text each, selected only after sign-off.** This is a cap, not an accepted50-record training artifact. Do not force equal classes, expand styles or claim the72 proposals solve the repeated-academic-failure gap. Counts may fall after review/screening. No final50, splits, FT-5 config, registry or training run was created.','',
        '## Protection of existing material','',
        'Leakage screening loaded the following sources only as protected comparison material; no model was loaded and no predictions, scores, evaluations or threshold choices were made:','',
        '| Protected comparison role | Records |','| --- | ---: | ---: |']
    for name,count in screen['source_roles'].items():lines.append(f'| {name} | {count} |')
    lines += ['',
        f"All **{screen['public_family_members_screened']}** IHEC rows belonging to the90 reviewed source families were screened, not just the72 chosen style texts. Exact/normalized/transitive character5-gram Jaccard>=0.85 grouping and the existing extra DEV60>=0.50 threshold found0 protected lexical matches and0 blocked public families. Protected inputs were byte-hashed before/after; no protected text, IDs or derived text was exported into the public review package.",'',
        'A separate bilingual/multilingual lexical topic+state signature screen flagged14 proposals with broad similarities to protected-domain material. These are alerts for origin review, not proof of paraphrase or leakage. No embeddings, external translation or semantic model was used. These methods cannot certify cross-language semantic independence; all72 candidates retain an explicit human semantic/origin-review gate. Do not describe them as fully leakage-cleared.','',
        'No registered future local final-test cohort was found in the existing priority workflow or matching CONSULTA final filenames in Downloads. Its absence is an unresolved protection prerequisite, not a clean comparison result. When supplied, it must be checked only for leakage before any registration, with no model scoring or protected-text transformation. No future final source was opened or changed.','',
        '## Human-review gate and conclusion','',
        'Verdict: **PARTIAL / USE WITH RELABELING AND HUMAN REVIEW**. The reported CC BY4.0 release supports research reuse with attribution, subject to ordinary source/provenance review. A small academic-administration/access subset is plausible training-only material. Original priority labels and headline benchmark results do not establish compatibility or likely performance improvement.','',
        'Before any registration, the research team must verify Indonesian meaning and source-text coherence, approve each proposed Rubric v2.1 label, distinguish serious actual consequences from generic fear/boilerplate, adjudicate the16 ambiguous inspected records if desired, confirm semantic/source-family independence and origin against protected material, and complete any available final-cohort protection. Proposed labels remain explicitly AI-assisted rather than human ground truth. Possible Urgent is not inferred from IHEC Tinggi and never becomes a fourth training class.','',
        f'Preservation: all {len(before)} historical input/source hashes match their existing snapshots, and all27 downloaded source hashes match. No Laravel, MySQL/SQLite, production config/logic, existing worker, model_spec, Cardiff model, v1, prior checkpoints/reports/protocols or local-validation files were changed. No trained model was loaded. No DEV60/Stanford-test/UPenn/future-final scoring, dataset regeneration or training occurred. Existing protected inputs were read only for leakage screening/hashes.','',
        '## Artifacts, commands and limitations','',
        'New tracked-source area only: `tools/concern-ai/priority-model-v2/ihec-public-audit/` contains `fetch_sources.py`, `audit.py`, `prepare_review.py`, `report.py` and this report. Raw public files, source snapshots, review proposals, source-family catalog/memberships, near-pair/group files, all-record dispositions, candidate review-only JSONL, lexical/topic screening evidence, inventories and completion manifest remain under ignored `.tmp/priority-model-v2/ihec-public-audit/`. No source CSV/JSONL or model weights were added to repository source paths.','',
        'Exact principal commands, PowerShell from repository root:','', '```powershell']
    for script in ('fetch_sources.py','audit.py','prepare_review.py','report.py'):
        lines.append("& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ihec-public-audit/"+script)
    lines += ['```','',
        'The download command used approved network escalation after sandbox connections were refused; it fetched only public pinned source data/docs. A read-only exploratory print encountered Windows console Unicode errors; UTF-8 output fixed the inspection. One inefficient read-only exploratory diagnostic was interrupted and replaced by cached-set comparison. None was a CSV/data-integrity failure. No training or classifier evaluation command was run.','',
        'Validation: strict parsing, ID/row/split reconciliation, exact alias hashes, full-corpus lossless near-duplicate search, source-family grouping, proposed-label/class arithmetic, original-text hashes and protected-source preservation all passed. Cross-language semantic/origin independence, true independent-event count, human annotation provenance, the unpublished benchmark cohort and future-final protection remain unverified.','',
        'Stop after this audit. No FT-5 training authorization is inferred.','']
    with report.open('x',encoding='utf-8',newline='\n') as stream:stream.write('\n'.join(lines))
    for name,sha in before.items():assert core.sha_file(WORKSPACE/name)==sha,name
    for name,sha in screen['protected_source_hashes'].items():assert core.sha_file(WORKSPACE/name)==sha,name
    output_hashes={}
    for p in ROOT.rglob('*'):
        if p.is_file():output_hashes[str(p.relative_to(ROOT))]=core.sha_file(p)
    write(ROOT/'completion-manifest.json',{'completed_at_utc':core.now(),'suitability':'PARTIAL',
        'proposed_candidates':72,'proposed_classes':v['proposed_classes'],'registration_ready_records':0,
        'maximum_recommended_after_human_review':50,'files':output_hashes,
        'source_hashes':{p.name:core.sha_file(p) for p in HERE.iterdir() if p.is_file()},
        'historical_inputs_preserved':len(before),'human_review_required':True,
        'cross_language_semantic_gate_passed':False,'future_final_screen_completed':False,
        'training_or_inference_performed':False,'application_changed':False})
    print(json.dumps({'report':str(report),'verdict':'PARTIAL','proposed_candidates':72,
        'classes':v['proposed_classes'],'reviewed_ambiguous':16,'reviewed_excluded':2,
        'source_family_proxy_count':278,'candidate_proxy_families':72,'ready_for_training':0,
        'maximum_after_review':50,'protected_inputs_unchanged':len(before),
        'sources_downloaded':len(inventory)},indent=2))


if __name__=='__main__':main()
