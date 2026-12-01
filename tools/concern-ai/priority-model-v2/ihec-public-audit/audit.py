"""Public IHEC structural/duplicate/family audit only. No models or databases."""
from collections import Counter,defaultdict
import csv
import hashlib
import json
from pathlib import Path
import re
import sys
import unicodedata

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data


def load(path):
    with path.open(encoding='utf-8-sig',newline='') as stream:return list(csv.DictReader(stream,strict=True))


def write(path,value):core.write_json(path,value,exclusive=True)


def duplicates(rows,key):
    counts=Counter(key(r) for r in rows)
    return {'unique':len(counts),'duplicate_groups':sum(n>1 for n in counts.values()),
        'records_in_duplicate_groups':sum(n for n in counts.values() if n>1),
        'extra_duplicate_records':sum(n-1 for n in counts.values())}


TOPICS={
 'academic_performance':r'\b(?:ipk|ip semester|indeks prestasi|nilai|khs|belajar|pemahaman|remedial|mengulang|lulus|gagal)\b',
 'examinations':r'\b(?:ujian|uts|uas|kuis|quiz|exam|susulan)\b',
 'assignments_projects':r'\b(?:tugas|proyek|project|laporan|makalah|assignment)\b',
 'attendance':r'\b(?:absen|absensi|presensi|hadir|kehadiran|terlambat|telat|bolos|kelas kosong)\b',
 'enrollment_registration':r'\b(?:krs|registrasi|pendaftaran|daftar ulang|enrollment|kuota kelas)\b',
 'grading':r'\b(?:nilai|khs|ipk|grade|grading|penilaian)\b',
 'thesis_capstone':r'\b(?:skripsi|tesis|thesis|tugas akhir|sidang|disertasi|capstone)\b',
 'graduation_clearance':r'\b(?:wisuda|yudisium|kelulusan|ijazah|bebas pustaka|graduation|clearance|skp)\b',
 'internship_placement':r'\b(?:magang|internship|mbkm|kerja praktik|kerja praktek|placement)\b',
 'academic_access_system_blockers':r'\b(?:sia|sso|krs|khs|fastlearning|e.?learning|repositori|repository|turnitin|portal akademik)\b.{0,85}(?:gagal|eror|error|terkunci|blokir|tidak bisa|tidak dapat|gabisa|gak bisa|down)|(?:gagal|eror|error|terkunci|blokir|tidak bisa|tidak dapat|gabisa|gak bisa).{0,85}\b(?:sia|sso|krs|khs|fastlearning|e.?learning|repositori|repository|turnitin|portal akademik)\b'}


def main():
    out=ROOT/'structural'
    if out.exists():raise RuntimeError('Structural audit exists; do not overwrite.')
    downloads=core.json_read(ROOT/'download-manifest.json')
    for item in downloads['files']:assert core.sha_file(ROOT/item['path'])==item['sha256']
    old=WORKSPACE/'.tmp/priority-model-v2/ft-4r'
    before=core.json_read(old/'preservation-before.json')
    completed=core.json_read(old/'completion-manifest.json')
    before[str((old/'completion-manifest.json').relative_to(WORKSPACE))]=core.sha_file(old/'completion-manifest.json')
    for name,sha in completed['files'].items():before[str((old/name).relative_to(WORKSPACE))]=sha
    for name,sha in completed['source_hashes'].items():before[str((HERE.parent/'ft-4r'/name).relative_to(WORKSPACE))]=sha
    for name,sha in before.items():assert core.sha_file(WORKSPACE/name)==sha,name
    out.mkdir()
    write(out/'preservation-before.json',before)
    base=ROOT/'huggingface';rows=load(base/'indonesian_campus_complaints_44k.csv')
    by_id={r['id']:r for r in rows};assert len(by_id)==len(rows)==44550
    entities={r['id']:json.loads(r['entities_json']) for r in rows}
    issues=defaultdict(list)
    for r in rows:issues[(r['target_biro'],entities[r['id']]['jenis_isu'])].append(r)
    group_index={key:i for i,key in enumerate(sorted(issues))}
    union=data.Groups(len(group_index));refs=defaultdict(set)
    for r in rows:refs[entities[r['id']]['referensi_lukman_id']].add((r['target_biro'],entities[r['id']]['jenis_isu']))
    for keys in refs.values():
        keys=sorted(keys)
        for key in keys[1:]:union.join(group_index[keys[0]],group_index[key])
    families={r['id']:'IHEC-F'+str(union.find(group_index[(r['target_biro'],entities[r['id']]['jenis_isu'])])).zfill(3) for r in rows}
    family_rows=defaultdict(list)
    for r in rows:family_rows[families[r['id']]].append(r)
    write(out/'family-membership.public.json',families)
    split_rows={name:load(base/name) for name in ('train.csv','val.csv')}
    ids={name:{r['id'] for r in rs} for name,rs in split_rows.items()}
    assert not ids['train.csv'] & ids['val.csv']
    assert ids['train.csv']|ids['val.csv']==set(by_id)
    for rs in split_rows.values():assert all(r==by_id[r['id']] for r in rs)
    keys={'exact_masked':lambda r:r['text_masked'],
          'normalized_masked':lambda r:core.normalized(r['text_masked']),
          'canonical_subject':lambda r:core.normalized(r['core_subject']),
          'reference_id':lambda r:entities[r['id']]['referensi_lukman_id'],
          'bureau_issue':lambda r:(r['target_biro'],entities[r['id']]['jenis_isu']),
          'conservative_issue_family':lambda r:families[r['id']]}
    overlap={}
    for key,fn in keys.items():
        a={fn(r) for r in split_rows['train.csv']};b={fn(r) for r in split_rows['val.csv']};shared=a&b
        overlap[key]={'shared_groups':len(shared),'train_groups':len(a),'validation_groups':len(b),
            'train_rows_in_shared_groups':sum(fn(r) in shared for r in split_rows['train.csv']),
            'validation_rows_in_shared_groups':sum(fn(r) in shared for r in split_rows['val.csv'])}
    subject_union=data.Groups(len(rows));seen_ref={};seen_core={}
    for i,r in enumerate(rows):
        for value,index in ((entities[r['id']]['referensi_lukman_id'],seen_ref),(core.normalized(r['core_subject']),seen_core)):
            if value in index:subject_union.join(i,index[value])
            else:index[value]=i
    provenance_components=len({subject_union.find(i) for i in range(len(rows))})
    topic_stats={name:{'text_mentions':sum(bool(re.search(pattern,core.normalized(r['text_masked']))) for r in rows),
        'canonical_subject_mentions':sum(bool(re.search(pattern,core.normalized(r['core_subject']))) for r in rows)} for name,pattern in TOPICS.items()}
    catalog=[]
    for family,rs in sorted(family_rows.items()):
        eligible=[r for r in rs if r['id'] in ids['train.csv']]
        # Rank public candidates by explicit academic content, not original priority.
        def score(r):
            t=core.normalized(r['text_masked'])
            return (r['linguistic_style']=='curhat_panjang',
                sum(s in t for s in ('terancam','tidak bisa','tidak dapat','skripsi','sidang','ujian','krs','khs','kuliah','belum')),
                len(t),r['id'])
        chosen=max(eligible,key=score)
        catalog.append({'family_id':family,'rows':len(rs),'bureau_issue_keys':sorted({(r['target_biro'],entities[r['id']]['jenis_isu']) for r in rs}),
            'original_priority_counts':dict(Counter(r['priority'] for r in rs)),
            'distinct_core_subjects':len({r['core_subject'] for r in rs}),
            'representative':chosen,'alternative_formal':next((r for r in sorted(eligible,key=lambda r:r['id']) if r['linguistic_style']=='formal_santun'),None)})
    write(out/'public-family-catalog.json',catalog)
    write(out/'public-families.initial.json',{'records':len(rows),'issue_keys':len(issues),'families':len(family_rows),
        'reference_ids':len(refs),'ref_plus_core_components':provenance_components,'splits':overlap,'topic_mentions':topic_stats})
    print(json.dumps({'phase':'structural_passed','records':len(rows),'families':len(family_rows),
        'ref_core_components':provenance_components,'near_duplicate_scan':'character-5gram Jaccard >=0.85; lossless prefix filtering'},ensure_ascii=False),flush=True)
    near_records=[{'example_id':r['id'],'concern_text':r['text_masked']} for r in rows]
    groups,pairs,_=data.related_groups(near_records,threshold=.85)
    write(out/'near-pairs.public.json',pairs)
    write(out/'near-groups.public.json',[[r['example_id'] for r in group] for group in groups if len(group)>1])
    near_map={r['example_id']:i for i,group in enumerate(groups) for r in group}
    train_near={near_map[r['id']] for r in split_rows['train.csv']};val_near={near_map[r['id']] for r in split_rows['val.csv']}
    overlap['near_0_85']={'shared_groups':len(train_near&val_near),
        'validation_rows_in_shared_groups':sum(near_map[r['id']] in train_near for r in split_rows['val.csv'])}
    counts={'master_rows':len(rows),'missing_masked':sum(not r['text_masked'].strip() for r in rows),
        'invalid_priority':sum(r['priority'] not in ('Rendah','Sedang','Tinggi') for r in rows),
        'raw_differs_from_masked':sum(r['text_raw']!=r['text_masked'] for r in rows),
        'priority':dict(Counter(r['priority'] for r in rows)),
        'topics':dict(Counter(r['topic_category'] for r in rows)),
        'bureaus':dict(Counter(r['target_biro'] for r in rows)),
        'styles':dict(Counter(r['linguistic_style'] for r in rows)),
        'topic_mentions':topic_stats,'split_rows':{k:len(v) for k,v in split_rows.items()},'split_overlap':overlap,
        'duplicates':{k:duplicates(rows,fn) for k,fn in {'exact_raw':lambda r:r['text_raw'],
            'exact_masked':lambda r:r['text_masked'],'normalized':lambda r:core.normalized(r['text_masked'])}.items()},
        'near':{'threshold':.85,'metric':'character5gram Jaccard after NFKC/casefold/whitespace normalization',
            'distinct_normalized_pair_edges':len(pairs),'components':len(groups),
            'multi_record_components':sum(len(g)>1 for g in groups),
            'records_in_multi_components':sum(len(g) for g in groups if len(g)>1),
            'extra_records_relative_to_components':len(rows)-len(groups)},
        'family_proxies':{'distinct_issue_codes':len({v['jenis_isu'] for v in entities.values()}),
            'bureau_issue_keys':len(issues),'canonical_subjects':len({r['core_subject'] for r in rows}),
            'reference_ids':len(refs),'references_shared_across_issue_keys':sum(len(v)>1 for v in refs.values()),
            'ref_or_core_components':provenance_components,'conservative_issue_families':len(family_rows),
            'definition':'Union bureau+issue-type groups when any source reference ID is shared; use at most one candidate per coarse family.',
            'independent_real_world_concern_count':'NOT ESTABLISHED by public provenance; proxies are not counts of independent human events.'},
        'issue_keys_with_multiple_priorities':sum(len({r['priority'] for r in rs})>1 for rs in issues.values()),
        'coarse_families_with_multiple_priorities':sum(len({r['priority'] for r in rs})>1 for rs in family_rows.values()),
        'all_splits_exact_subsets_of_master':True,'duplicate_split_alias_files_identical':
            all(core.sha_file(base/n)==core.sha_file(base/'splits'/n) for n in ('train.csv','val.csv')),
        'source_hashes_verified':len(downloads['files']),'protected_sources_preserved':len(before)}
    for name,sha in before.items():assert core.sha_file(WORKSPACE/name)==sha,name
    write(out/'audit.json',counts)
    print(json.dumps(counts,ensure_ascii=False,indent=2),flush=True)


if __name__=='__main__':main()
