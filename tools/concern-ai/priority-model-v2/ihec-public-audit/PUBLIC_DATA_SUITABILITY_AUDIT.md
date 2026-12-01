# IHEC public-data suitability audit

Audit date: November 11, 2026 (Asia/Manila). **Suitability: PARTIAL, with relabeling and research-team review.** This is a source/data audit, not an FT-5 protocol, training registration, new model run or evaluation score.

The corpus can contribute a small training-only academic-administration/access review pool. It does not establish broad Moderate-versus-High learning-difficulty coverage or transfer accuracy for Cebuano-English/Taglish. No improvement to CONSULTA.AI has been measured.

## Exact source, license and downloaded files

Primary: [YogaSWD/indonesian-campus-complaints](https://huggingface.co/datasets/YogaSWD/indonesian-campus-complaints), IHEC-44.5K, pinned Hugging Face commit `eed02db701635035947744931aad417ce2e87535`. The API records last modification2026-10-27. Public repository: [YogUNI/indonesian-campus-complaints](https://github.com/YogUNI/indonesian-campus-complaints/tree/db83d23a081eab81657812a5669c3ef1c44f6d13), commit `db83d23a081eab81657812a5669c3ef1c44f6d13`. No separate release/tag was established; commit IDs are the version references.

The dataset-card front matter, card license section and downloaded GitHub `dataset-metadata.json` state CC BY4.0. Reuse is proposed with author/title/source/license attribution and disclosure of derived labels/grouping. No independent provenance, author-rights, privacy-compliance or human-annotation certification is inferred from the license declaration. A standalone LICENSE file was not in the pinned public tree.

Attribution: Yoga Gusti Rachmadi, Haikal and Lukman (2026), Indonesian Campus Complaints & Aspirations Corpus (IHEC-44.5K), KARMA Research Team / Universitas Mercu Buana; public Hugging Face/GitHub release; CC BY4.0.

All27 downloaded files, their exact pinned URLs, SHA-256, byte sizes, CSV row counts and GitHub git-blob cross-checks are recorded in ignored `source-inventory.json` and `source-inventory.csv`. Public files were downloaded only; no downloaded code was executed.

| Core CSV | Rows | SHA-256 |
| --- | ---: | --- |
| `huggingface\data\dataset_bak_keuangan.csv` | 4050 | `55cc2eae782b166cbec3e63d31fad11bfe64da086db9e224d4a9fdff8d8b8f38` |
| `huggingface\data\dataset_bap_akademik.csv` | 4050 | `460c69e746d05a23109157dd99ea72ea97e888fde6fa2f2494ec14bcba11a8e9` |
| `huggingface\data\dataset_bima_kemahasiswaan.csv` | 4050 | `72ef29b8ca450b86d47d50da2b16774f05d74dfca2846b4395d5532c5d0e6dcc` |
| `huggingface\data\dataset_bkp_evaluasi.csv` | 4050 | `0b183882ae57d784f5d619d84e9f69ccbb351a76afcbd2b1f9c6f76d312106db` |
| `huggingface\data\dataset_bpm_mutudosen.csv` | 4050 | `1a051698e5725f57594b1a4a2e5accc533869d36874841d343885e1c99e25672` |
| `huggingface\data\dataset_bsp_sarpras.csv` | 4050 | `0a1d030c3080533cb36b346f1778fbb281a8f48fa24824f6a02d2b83884af8ee` |
| `huggingface\data\dataset_bti_teknologi.csv` | 4050 | `24f381b2af1295d6c70ecba647a0197ed27329f4d56f9286c25504a3d793d7d0` |
| `huggingface\data\dataset_humas_informasi.csv` | 4050 | `5a13611b06294ee26413916b9ba4df50b8be70edda18700a7aa8006479499c93` |
| `huggingface\data\dataset_perpustakaan_riset.csv` | 4050 | `e2227e1aab57509f66eec57ea0ecdf3e9e195dca84505839fcd7dec4a219c42f` |
| `huggingface\data\dataset_ppks_satgas.csv` | 4050 | `ec69d851b7f034497e213fa395471803adc1aa481a1f73dda42afce007aa2f4e` |
| `huggingface\data\dataset_ult_layanan.csv` | 4050 | `f3a55d06d1a8dad710b428aee0b6ad27e77f36bbe407a012acf2e22e12995ea1` |
| `huggingface\indonesian_campus_complaints_44k.csv` | 44550 | `becac353a5c38ceb75b4965aab33f9538705b06299b413dab2daa387dc47fe86` |
| `huggingface\splits\train.csv` | 35640 | `dc6c09f6f68c2a6f2dd34279a16d5dfef550e30b0e67d9d47e62b0e88915b421` |
| `huggingface\splits\val.csv` | 8910 | `a2f15f3402d36df7a75340eecae156be850a7324a7139f695c2f84ba2285260f` |
| `huggingface\train.csv` | 35640 | `dc6c09f6f68c2a6f2dd34279a16d5dfef550e30b0e67d9d47e62b0e88915b421` |
| `huggingface\val.csv` | 8910 | `a2f15f3402d36df7a75340eecae156be850a7324a7139f695c2f84ba2285260f` |

Master44550 =11 bureau exports ×4050 each. Released train35640 / validation8910 are row/ID-disjoint exact subsets whose union equals the master. `splits/train.csv` and `splits/val.csv` are byte-identical aliases of the root split files, not extra observations. Do not concatenate master, bureau exports and split aliases into an enlarged corpus.

Strict UTF-8-sig CSV parsing succeeded, including embedded newlines; all source IDs are unique, all44550 masked texts are nonblank and all priorities are valid. All entities_json fields parsed. Raw and masked text differ on353 rows; use only original text_masked for any later review. The source claims sanitation, which this audit does not certify.

## Original priority and topic distributions

| Original priority | English gloss | Records | Percent |
| --- | --- | ---: | ---: |
| Rendah | Low | 5356 | 12.022447% |
| Sedang | Medium | 22791 | 51.158249% |
| Tinggi | High | 16403 | 36.819304% |

The English gloss is a translation of the original label name, not a mapping to CONSULTA.AI. Possible Urgent remains a separate escalation field, never a fourth class.

| Published category code | Meaning | Rows |
| --- | --- | ---: |
| KEU | Financial | 4050 |
| AKD | Academic | 4050 |
| KMH | Student affairs | 4050 |
| LNN | Other | 8100 |
| DSN | Lecturer | 4050 |
| FAS | Facilities | 4050 |
| ADM | IT/administration | 12150 |
| KSJ | Safety | 4050 |

Each of BAK/BAP/BIMA/BKP/BPM/BSP/BTI/HUMAS/PERPUS/PPKS/ULT has4050 records. The files use BIMA; portions of the card instead use DITMAWA. These are observed schema/documentation differences, not additional classes.

The next counts are overlapping lexical topic mentions, not exclusive classes, verified severities or counts of independent scenarios. Text counts use only text_masked; canonical-subject counts show what the metadata says. Metadata must never supply facts absent from the actual model input. Complete regex definitions are in `audit.py`.

| Requested academic topic | Text mentions | Canonical-subject mentions |
| --- | ---: | ---: |
| academic performance | 4260 | 3433 |
| examinations | 2465 | 1594 |
| assignments projects | 972 | 6230 |
| attendance | 1063 | 1115 |
| enrollment registration | 3400 | 3026 |
| grading | 1947 | 2656 |
| thesis capstone | 2580 | 3349 |
| graduation clearance | 5129 | 2303 |
| internship placement | 1511 | 1108 |
| academic access system blockers | 923 | 2484 |

Excluded/separate domain indicators (overlapping): {'safety_health_or_counseling_outside_academic_priority': 5203, 'privacy_anxiety_or_retaliation_fear_requires_separate_evidence': 1227, 'facilities_comfort_infrastructure': 4050, 'public_relations_information': 4050}.

## Priority definitions and Rubric v2.1 compatibility

The public schema describes an operational triage priority, with Tinggi glossed as High/Emergency, Sedang as Medium and Rendah as Low. The card illustrates High with facilities/service disruption. No reproducible detailed boundary rubric, annotator instructions, individual human sign-offs, independent double-labeling or agreement statistics were located in either pinned repository. The gold-standard wording alone does not establish how human annotations were obtained.

Every one of the298 bureau+issue keys has a single original priority across its rows/styles. Seven coarser linked families span different priorities. This suggests priority is closely tied to issue taxonomy; it does not prove a particular generation process or that every row was human labeled. Repeated wrapper text and metadata/text discordance are visible; no public generator code or origin lineage was available to resolve their cause.

| CONSULTA.AI target | Required meaning | IHEC compatibility |
| --- | --- | --- |
| Low | Routine/planning/information/optional/minor issue without meaningful current academic impact | Some requests fit, but a label of Rendah does not override explicit impact in the actual text. |
| Moderate | Real current academic/participation effect, reasonably recoverable, without substantial accumulated/severe consequence | Academic access, record and administration problems can fit even when IHEC calls them Tinggi. |
| High | Substantial/repeated/escalating/unresolved impact, multiple major requirements, explicit failure/progression/completion risk or critical major academic blocker | Require this evidence from the concern itself; outage, anxiety, urgency wording or a bureau label alone is insufficient. |

No direct Rendah/Sedang/Tinggi -> Low/Moderate/High mapping is accepted. In the72 proposed records,28 differ from the corresponding name-based mapping. This is an AI-assisted rubric-change observation, not a verified IHEC mislabeling rate. Proposed original-to-target counts:

| Original -> proposed | Records |
| --- | ---: |
| Sedang -> Moderate | 31 |
| Tinggi -> Moderate | 21 |
| Rendah -> Low | 6 |
| Sedang -> Low | 4 |
| Tinggi -> High | 7 |
| Tinggi -> Low | 1 |
| Rendah -> Moderate | 1 |
| Sedang -> High | 1 |

Illustrative public-source decisions: BTI-0076 describes learning-platform access failure without explicit major assessment/cutoff consequences, proposed Moderate despite original Tinggi. BPM-0248 is an application for a make-up assessment without an explicitly missed/failed assessment in the text, proposed Low despite original Tinggi. PERPUS-2192 explicitly combines repository failure, an already-submitted required clearance process and approaching defense registration closure, proposed High despite original Sedang. All require bilingual human confirmation; no protected concern is reproduced.

## Duplicates, style variants and source-family granularity

| Text definition | Unique | Duplicate groups | Rows in duplicate groups | Extra copies |
| --- | ---: | ---: | ---: | ---: |
| exact_raw | 44474 | 76 | 152 | 76 |
| exact_masked | 44473 | 77 | 154 | 77 |
| normalized | 44473 | 77 | 154 | 77 |

Near duplicates: NFKC/casefold/whitespace normalization, character5-gram Jaccard>=0.85, lossless prefix filtering over the entire corpus. There are **5050** verified pair edges between distinct normalized texts, **1504** multi-record connected components containing **4927** rows; total components including singletons **41127**. Normalized copies are grouped before pair search. Transitive components are a protection mechanism, not proof every pair in a component is mutually0.85 similar.

Six styles: {'campur_kode': 7380, 'sarkasme': 7561, 'typo_singkatan': 7510, 'slang_jakarta': 7508, 'curhat_panjang': 7338, 'formal_santun': 7253}. They are Indonesian registers, including Indonesian-English code-switching. They do not supply Cebuano-English or Taglish coverage. Lexical near-duplicate detection misses substantial style paraphrases; unique surface strings are not independent scenarios.

Observed granularity:297 issue codes,298 bureau+issue keys,1593 canonical subjects,6664 source-reference IDs. Joining shared references OR canonical subjects yields280 components. A conservative operational family definition joins whole bureau+issue groups whenever they share any source-reference ID, yielding278 coarse families. The557 references shared across issue keys reveal20 cross-bureau issue-key pairings; some are alternative renderings of the same service concern.

**The exact number of genuinely independent real-world concerns is not established by the available provenance.** Neither44550 surface rows nor6664 reference IDs is defensible as that count. The278 coarse families are a deliberately conservative grouping proxy, not278 verified independent student events. Use at most one candidate per proxy family and require further human semantic grouping. Do not claim six styles create six independent scenarios.

## Released split overlap and high benchmark claims

| Grouping criterion | Shared train/validation groups | Validation rows sharing training group |
| --- | ---: | ---: |
| exact_masked | 21 | 21 |
| normalized_masked | 21 | 21 |
| canonical_subject | 1052 | 8880 |
| reference_id | 4778 | 8841 |
| bureau_issue | 298 | 8910 |
| conservative_issue_family | 278 | 8910 |
| near_0_85 | 578 | 884 |

Thus released files are ID-disjoint but not exact-text, lexical-neighbor or source-family disjoint.8880/8910 validation rows share a canonical subject;8841/8910 share a source reference; all8910 share a coarse issue family. These are direct file measurements, not an allegation about undisclosed training code.

The card reports IndoBERT100% accuracy/Macro-F1 and TF-IDF/SVM99.99%, referring to6682 held-out samples and an experiments/results/benchmark_3way_summary.json file. The pinned public trees contain no such result file, training/split-generation script or6682-row validation artifact; both released validation paths contain8910 rows. The card also shows inconsistent70/15 versus80/20 descriptions.

The benchmark appears in a multi-task/11-bureau context; a reproducible binding of those headline scores specifically to the three-class priority target was not supplied. No local benchmark was rerun. Family/template overlap and formulaic bureau wording could make a released row-level task easier, but this audit cannot identify the cause of the claimed100% or reproduce the claimed benchmark cohort. Do not treat these scores as CONSULTA.AI priority accuracy or proof of unseen-scenario generalization.

If any IHEC family enters training, its style variants/related templates cannot serve as independent future evaluation. Native validation is not an untouched family-held-out test for these candidates. No IHEC or existing CONSULTA.AI evaluation artifact was moved into training here.

## Candidate review pool, exclusions and boundary coverage

Record-level AI-assisted review inspected90 public records from90 coarse families, using the original masked text rather than inheriting its priority. Only records belonging to the published training partition were considered. Public metadata is retained for provenance/coherence review, not added to future model input. No text was rewritten, translated or augmented.

| Curated disposition | Records |
| --- | ---: | ---: |
| Proposed Low | 11 |
| Proposed Moderate | 53 |
| Proposed High | 8 |
| Needs Review / ambiguous | 16 |
| Exclude | 2 |
| Total inspected | 90 |

**72 proposed review candidates in72 distinct coarse source families;0 human-approved/registration-ready training records.** No conflicting proposed labels or redundant selected records were found within the0.85 near-duplicate components. This does not certify semantic independence.

Master-wide disposition reconciles exactly:72 proposed +28276 Needs Review/unmapped +16202 excluded =44550. Of the28276 Needs Review/unmapped rows,16 were individually assessed as ambiguous and28260 were not assigned a record-level target; many are style variants or outside the selected scope. The16202 exclusions comprise facilities/PR/safety/finance bureau rows for this narrow academic pool plus two individually excluded records. This is an audit-scope decision, not a universal claim that financial or facilities problems never affect academic participation.

Safety/clinical/counseling, privacy fear, facilities comfort, generic surveys/service satisfaction and emotionally intense but academically unspecified issues are excluded from this review pool or explicitly left unmapped. Informal phrasing, sarcasm and boilerplate require Indonesian-language review. Some rows combine a neutral core request with severe unrelated wrapper text; do not label a whole family from its original taxonomy or transfer a label across styles.

| Desired Moderate-vs-High boundary | Evidence in review pool | Limitation |
| --- | --- | --- |
| Recoverable academic access/record difficulty vs consequential completion blocker | Present: ordinary portal/grade/approval problems vs required thesis/clearance/graduate-form obstruction | Strongest potential use; eight High proposals and repeated wrappers limit independent diversity. |
| Single failed assessment with recovery vs repeated major failures | Weak or absent as a clear paired record set | Grade administration and similarity-check failure must not be counted as repeated failed academic exams. No fabricated counterpart. |
| One missed task vs multiple major missing requirements | No defensible diverse paired subset established | Assignment mentions often come from course names/core metadata or lecturer complaints, not student missing-work histories. |
| Ordinary admin delay vs progression/graduation/mandatory-assessment blockage | Present as proposed text-level contrasts | Needs bilingual human confirmation of actual consequence, recoverability and institutional terminology. |

**Recommended initial maximum:50 reviewed and semantically deduplicated families, at most one unchanged text each, selected only after sign-off.** This is a cap, not an accepted50-record training artifact. Do not force equal classes, expand styles or claim the72 proposals solve the repeated-academic-failure gap. Counts may fall after review/screening. No final50, splits, FT-5 config, registry or training run was created.

## Protection of existing material

Leakage screening loaded the following sources only as protected comparison material; no model was loaded and no predictions, scores, evaluations or threshold choices were made:

| Protected comparison role | Records |
| --- | ---: | ---: |
| DEV60 | 60 |
| REV90 | 90 |
| FT3_270 | 270 |
| FT2_public79 | 79 |
| stanford.test | 2932 |
| stanford.validation | 2933 |
| upenn.external-evaluation | 3496 |

All **15207** IHEC rows belonging to the90 reviewed source families were screened, not just the72 chosen style texts. Exact/normalized/transitive character5-gram Jaccard>=0.85 grouping and the existing extra DEV60>=0.50 threshold found0 protected lexical matches and0 blocked public families. Protected inputs were byte-hashed before/after; no protected text, IDs or derived text was exported into the public review package.

A separate bilingual/multilingual lexical topic+state signature screen flagged14 proposals with broad similarities to protected-domain material. These are alerts for origin review, not proof of paraphrase or leakage. No embeddings, external translation or semantic model was used. These methods cannot certify cross-language semantic independence; all72 candidates retain an explicit human semantic/origin-review gate. Do not describe them as fully leakage-cleared.

No registered future local final-test cohort was found in the existing priority workflow or matching CONSULTA final filenames in Downloads. Its absence is an unresolved protection prerequisite, not a clean comparison result. When supplied, it must be checked only for leakage before any registration, with no model scoring or protected-text transformation. No future final source was opened or changed.

## Human-review gate and conclusion

Verdict: **PARTIAL / USE WITH RELABELING AND HUMAN REVIEW**. The reported CC BY4.0 release supports research reuse with attribution, subject to ordinary source/provenance review. A small academic-administration/access subset is plausible training-only material. Original priority labels and headline benchmark results do not establish compatibility or likely performance improvement.

Before any registration, the research team must verify Indonesian meaning and source-text coherence, approve each proposed Rubric v2.1 label, distinguish serious actual consequences from generic fear/boilerplate, adjudicate the16 ambiguous inspected records if desired, confirm semantic/source-family independence and origin against protected material, and complete any available final-cohort protection. Proposed labels remain explicitly AI-assisted rather than human ground truth. Possible Urgent is not inferred from IHEC Tinggi and never becomes a fourth training class.

Preservation: all 325 historical input/source hashes match their existing snapshots, and all27 downloaded source hashes match. No Laravel, MySQL/SQLite, production config/logic, existing worker, model_spec, Cardiff model, v1, prior checkpoints/reports/protocols or local-validation files were changed. No trained model was loaded. No DEV60/Stanford-test/UPenn/future-final scoring, dataset regeneration or training occurred. Existing protected inputs were read only for leakage screening/hashes.

## Artifacts, commands and limitations

New tracked-source area only: `tools/concern-ai/priority-model-v2/ihec-public-audit/` contains `fetch_sources.py`, `audit.py`, `prepare_review.py`, `report.py` and this report. Raw public files, source snapshots, review proposals, source-family catalog/memberships, near-pair/group files, all-record dispositions, candidate review-only JSONL, lexical/topic screening evidence, inventories and completion manifest remain under ignored `.tmp/priority-model-v2/ihec-public-audit/`. No source CSV/JSONL or model weights were added to repository source paths.

Exact principal commands, PowerShell from repository root:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ihec-public-audit/fetch_sources.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ihec-public-audit/audit.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ihec-public-audit/prepare_review.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ihec-public-audit/report.py
```

The download command used approved network escalation after sandbox connections were refused; it fetched only public pinned source data/docs. A read-only exploratory print encountered Windows console Unicode errors; UTF-8 output fixed the inspection. One inefficient read-only exploratory diagnostic was interrupted and replaced by cached-set comparison. None was a CSV/data-integrity failure. No training or classifier evaluation command was run.

Validation: strict parsing, ID/row/split reconciliation, exact alias hashes, full-corpus lossless near-duplicate search, source-family grouping, proposed-label/class arithmetic, original-text hashes and protected-source preservation all passed. Cross-language semantic/origin independence, true independent-event count, human annotation provenance, the unpublished benchmark cohort and future-final protection remain unverified.

Stop after this audit. No FT-5 training authorization is inferred.
