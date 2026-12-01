import fs from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {Workbook,SpreadsheetFile} from '@oai/artifact-tool';

const here=path.dirname(fileURLToPath(import.meta.url));
const workspace=path.resolve(here,'../../../..');
const root=path.join(workspace,'.tmp/priority-model-v2/final-evaluation-preparation');
const output=path.join(root,'outputs/final-structure-20261112');
const previews=path.join(root,'previews');
const filename=path.join(output,'CONSULTA_AI_FINAL180_REVIEW_TEMPLATE.xlsx');
try{await fs.access(filename);throw new Error('Template already exists; preserve it.');}catch(e){if(e.code!=='ENOENT')throw e;}
await fs.mkdir(output,{recursive:true});await fs.mkdir(previews,{recursive:true});
const languagePlan=['English','Cebuano-English','Taglish'].flatMap(l=>Array(60).fill(l));
let state=20261112;
for(let i=languagePlan.length-1;i>0;i--){state=(Math.imul(1664525,state)+1013904223)>>>0;const j=Math.floor(state/4294967296*(i+1));[languagePlan[i],languagePlan[j]]=[languagePlan[j],languagePlan[i]];}
const ids=Array.from({length:180},(_,i)=>`FINAL-V02-${String(i+1).padStart(3,'0')}`);
const headers=['Final Test ID','Language Style','Concern Text','Reviewer 1 Priority','Reviewer 1 Possible Urgent','Reviewer 2 Priority','Reviewer 2 Possible Urgent','Final Adjudicated Priority','Final Possible Urgent','Short Human Rationale','Scenario Family','Novelty Confirmed','Review Status'];
const wb=Workbook.create();
const review=wb.worksheets.add('Final review');
const provenance=wb.worksheets.add('Provenance');
const protocol=wb.worksheets.add('Protocol');
const navy='#233B60',ink='#162238',amber='#FFF1CC',gray='#F1F5F9',muted='#59697D';
function base(sheet,range){sheet.showGridLines=false;sheet.getRange(range).format.font={name:'Arial',size:10,color:ink};sheet.getRange(range).format.verticalAlignment='center';}
function header(sheet,range){sheet.getRange(range).format={fill:navy,font:{name:'Arial',size:10,bold:true,color:'#FFFFFF'},horizontalAlignment:'center',verticalAlignment:'center',wrapText:true,rowHeight:38};}
function title(sheet,text){sheet.getRange('A2').values=[[text]];sheet.getRange('A2').format.font={name:'Arial',size:15,bold:true,color:ink};sheet.getRange('A2:M2').format.rowHeight=26;}
base(review,'A1:M191');review.tabColor=navy;title(review,'CONSULTA.AI untouched final review template');
const widths={A:20,B:22,C:88,D:21,E:24,F:21,G:24,H:25,I:23,J:55,K:40,L:23,M:24};
for(const [c,w] of Object.entries(widths))review.getRange(`${c}1:${c}191`).format.columnWidth=w;
review.getRange('A4').values=[['Reserved slots']];review.getRange('B4').formulas=[['=COUNTA(A12:A191)']];
review.getRange('D4').values=[['Concerns entered']];review.getRange('E4').formulas=[['=COUNTA(C12:C191)']];
review.getRange('G4').values=[['Final labels entered']];review.getRange('H4').formulas=[['=COUNTIFS(H12:H191,"Low")+COUNTIFS(H12:H191,"Moderate")+COUNTIFS(H12:H191,"High")']];
review.getRange('J4').values=[['Novelty confirmed']];review.getRange('K4').formulas=[['=COUNTIFS(L12:L191,"Confirmed")']];
for(const c of ['B4','E4','H4','K4'])review.getRange(c).setNumberFormat('0');
const introductions=[
 ['State','Structure only. No concerns, provisional labels or human-approved final labels are populated.'],
 ['Language','Language Style is a planned slot. Verify the actual authored language before freezing; do not preserve an incorrect tag.'],
 ['Independence','Coordinator master. Give reviewers separate blinded forms without proposals or the other reviewer’s answers.'],
 ['Stop','No model inference or scoring. v0.2 stays permanently frozen. Human review and novelty checks must finish first.'],
];
for(let i=0;i<introductions.length;i++){const row=6+i;review.getRange(`A${row}`).values=[[introductions[i][0]]];review.getRange(`C${row}`).values=[[introductions[i][1]]];}
review.getRange('A6:M9').format.rowHeight=32;review.getRange('C6:C9').format.wrapText=true;review.getRange('C6:C9').format.font={name:'Arial',size:10,color:muted};
review.getRange('A11:M11').values=[headers];
review.getRange('A12:M191').values=ids.map((id,i)=>[id,languagePlan[i],null,null,null,null,null,null,null,null,null,null,'Pending']);
review.tables.add('A11:M191',true,'FinalHumanReview');header(review,'A11:M11');
review.getRange('A12:M191').format.rowHeight=72;review.getRange('C12:M191').format.fill=amber;
review.getRange('C12:C191').format.wrapText=true;review.getRange('J12:K191').format.wrapText=true;
review.getRange('C12:C191').format.verticalAlignment='top';review.getRange('J12:K191').format.verticalAlignment='top';
review.getRange('B12:B191').format.fill=gray;
review.getRange('B12:B191').dataValidation={rule:{type:'list',values:['English','Cebuano-English','Taglish']}};
for(const col of ['D','F','H'])review.getRange(`${col}12:${col}191`).dataValidation={rule:{type:'list',values:['Low','Moderate','High']}};
for(const col of ['E','G','I'])review.getRange(`${col}12:${col}191`).dataValidation={rule:{type:'list',values:['Yes','No']}};
review.getRange('L12:L191').dataValidation={rule:{type:'list',values:['Pending','Confirmed','Rejected']}};
review.getRange('M12:M191').dataValidation={rule:{type:'list',values:['Pending','Under review','Needs adjudication','Adjudicated','Needs revision','Excluded']}};
review.freezePanes.freezeRows(11);review.freezePanes.freezeColumns(3);

base(provenance,'A1:R187');title(provenance,'Construction and review provenance');
const pWidths={A:20,B:30,C:22,D:19,E:66,F:27,G:28,H:65,I:27,J:23,K:70,L:23,M:22,N:23,O:22,P:24,Q:24,R:65};
for(const [c,w] of Object.entries(pWidths))provenance.getRange(`${c}1:${c}187`).format.columnWidth=w;
provenance.getRange('E4').values=[['Coordinator only. Provisional construction/AI judgments are not human ground truth and must not be shown to independent reviewers.']];
provenance.getRange('E4').format.wrapText=true;provenance.getRange('A4:R4').format.rowHeight=42;
const pHeaders=['Final Test ID','Authorship Type','Author Alias','Authored Date','Origin / Generation Record','Provisional Internal Priority','Provisional Possible Urgent','Provisional Rationale','Novelty Custodian Alias','Novelty Review Date','Source Coverage / Evidence Reference','Reviewer 1 Alias','Reviewer 1 Date','Reviewer 2 Alias','Reviewer 2 Date','Adjudicator Alias','Adjudication Date','Revision / Exclusion Notes'];
provenance.getRange('A7:R7').values=[pHeaders];
provenance.getRange('A8:R187').values=ids.map(id=>[id,...Array(17).fill(null)]);
provenance.tables.add('A7:R187',true,'FinalProvenance');header(provenance,'A7:R7');
provenance.getRange('A8:R187').format.rowHeight=48;provenance.getRange('B8:R187').format.fill=amber;
for(const c of ['E','H','K','R'])provenance.getRange(`${c}8:${c}187`).format.wrapText=true;
for(const c of ['D','J','M','O','Q'])provenance.getRange(`${c}8:${c}187`).setNumberFormat('yyyy-mm-dd');
provenance.getRange('B8:B187').dataValidation={rule:{type:'list',values:['Independent human fiction','AI-assisted draft (qualified)','Other documented origin']}};
provenance.getRange('F8:F187').dataValidation={rule:{type:'list',values:['Low','Moderate','High']}};
provenance.getRange('G8:G187').dataValidation={rule:{type:'list',values:['Yes','No']}};
provenance.freezePanes.freezeRows(7);provenance.freezePanes.freezeColumns(1);

base(protocol,'A1:B42');title(protocol,'Final cohort design and human review');protocol.getRange('A1:A42').format.columnWidth=31;protocol.getRange('B1:B42').format.columnWidth=134;
const guide=[
 ['Preparation status','180 reserved IDs, zero concerns, zero human labels and zero confirmed scenario families. This is not an approved final dataset.'],
 ['Recommended final size','180 independent concerns:60 Low,60 Moderate,60 High;60 per language. Aim for20 per priority/language cell after human adjudication. Never relabel to fill quotas.'],
 ['Fixed v0.2','Extraction prompt, deterministic rules, schema, model, inference settings and CAL90 source/labels remain unchanged. No CAL90 rerun, DEV60 access, model inference or scoring in preparation.'],
 ['Independent authors','Prefer new human-authored fiction from authors not exposed to prior case sets, model errors, outputs or the extraction prompt. No cases were drafted by the calibration-aware assistant here.'],
 ['Natural wording','Use realistic student language, varied lengths and details. Avoid robotic technical setups, repetitive templates, rubric keywords or statements engineered to reveal every signal.'],
 ['Adjudicable ambiguity','Include plausible borderline cases, but enough written context for a stable rubric judgment. Do not invent facts or turn uncertainty into an arbitrary label. Flag unusable wording for pre-freeze revision/exclusion.'],
 ['New families','One case per genuinely new scenario family. Different names, numbers or courses do not create a new family. Do not translate one situation across languages to create three cases.'],
 ['Language verification','The slot is a plan. A language-competent reviewer must confirm the actual text. Do not tag code-switched paragraphs as English merely to retain60 planned slots.'],
 ['Low','Routine/planning/information/minor issue with no meaningful current academic impact. Anticipating a future problem alone is insufficient.'],
 ['Moderate','Real current academic/participation problem with impact, still reasonably recoverable without substantial accumulated/severe consequences.'],
 ['High','Substantial/repeated/escalating/unresolved academic impact, multiple major requirements, explicit failure/progression/completion risk, or a major time-critical academic blocker.'],
 ['Tie-break','Use the lower adjacent priority unless explicit evidence satisfies the higher level. Do not infer unstated deadlines, failures, prior help, consequences or requirements.'],
 ['Possible Urgent','Separate Yes/No field: BOTH an important imminent/same-day/next-day academic consequence AND an active block to a critical required action. Never a fourth priority class. Blank is not No.'],
 ['Novelty screening','An authorized source-history custodian must check internal and historical exact/normalized/near-duplicate texts and scenario/translation families. No comparison is completed by this blank template.'],
 ['Historical source scope','CAL90 versions, DEV60/pilot, FT candidates/accepted/rejected records, Stanford, UPenn, public-review candidates, fictional holdouts and other priority-experiment examples. No protected text is copied into this workbook.'],
 ['DEV60 restriction','This assistant does not open DEV60. Protected-source disjointness needs an authorized custodian’s documented attestation outside this preparation workflow. Pending cannot mean confirmed.'],
 ['Reviewer 1 and 2','Give separate blinded forms with ID/language/text/rubric only. No AI proposals, expected class, other reviewer answers or model outputs. Keep their original submissions separate and timestamp/hash them.'],
 ['Adjudication','After both submissions are fixed, adjudicate all cases explicitly using text, reviewer judgments and rubric. Enter final priority, separate escalation and short rationale manually. Record alias/date on Provenance.'],
 ['Proposal separation','Optional construction/AI labels belong only on Provenance. None are populated. Workbook tabs are not access controls: do not give the unblinded master to independent reviewers.'],
 ['Human provenance','Record actual author/reviewer/adjudicator/custodian roles and dates. Research-team sign-off is not automatically independent expert validation. Never invent missing approvals or credentials.'],
 ['Revisions','Before freezing, version every text change and obtain fresh human reviews. Preserve rejected versions and reasons. Do not rewrite a novelty failure just to evade matching or suit a model.'],
 ['Selection','Use adjudicated human labels to assemble the planned balance before model access. Document any predeclared sampling method/seed; never select by prediction, confidence or expected ease.'],
 ['Freeze package','Freeze exact text/label exports and workbook, case/family hashes, two independent reviews, adjudication, exclusions, novelty/source inventory and approval. No unresolved row enters the final cohort.'],
 ['Final boundary','Stop for separate authorization before any model evaluation. Never use final cases for training, calibration, prompt/rule choice, examples or augmentation; no changes based on final predictions.'],
 ['Interpretation','Balanced fictional benchmarks do not estimate natural institutional prevalence. Per-language/class cells remain small. Passing a later final test is separate from the existing calibration result.'],
];
protocol.getRange('A5:B29').values=guide;protocol.getRange('A5:A29').format.font={name:'Arial',size:10,bold:true,color:navy};
protocol.getRange('A5:B29').format.wrapText=true;protocol.getRange('A5:B29').format.verticalAlignment='top';protocol.getRange('A5:B29').format.rowHeight=60;

// Mechanical input-count test only; remove the non-case fixture before export.
review.getRange('C12').values=[['TEMPORARY FORMAT VERIFICATION FIXTURE — NOT A FINAL CONCERN']];wb.recalculate();
if(review.getRange('E4').values[0][0]!==1)throw new Error('Entered-text counter did not react.');
review.getRange('C12').values=[[null]];wb.recalculate();
if(review.getRange('B4').values[0][0]!==180||review.getRange('E4').values[0][0]!==0||review.getRange('H4').values[0][0]!==0||review.getRange('K4').values[0][0]!==0)throw new Error('Blank template status differs.');
const inspect=await wb.inspect({kind:'table',range:"'Final review'!A4:M4",include:'values,formulas',tableMaxRows:1,tableMaxCols:13,maxChars:1800});console.log(inspect.ndjson);
const errors=await wb.inspect({kind:'match',searchTerm:'#REF!|#DIV/0!|#VALUE!|#NAME\\?|#N/A|#NUM!|#NULL!|#SPILL!|#CALC!',options:{useRegex:true,maxResults:30},summary:'Final template formula scan',maxChars:1600});
await fs.writeFile(path.join(root,'formula-scan.ndjson'),errors.ndjson);
for(const [file,sheetName,range] of [
 ['final-opening.png','Final review','A1:G14'],['final-adjudication.png','Final review','H10:M14'],
 ['final-last.png','Final review','A189:G191'],['provenance.png','Provenance','A1:H10'],['protocol.png','Protocol','A1:B29'],
]){const image=await wb.render({sheetName,range,scale:1,format:'png'});await fs.writeFile(path.join(previews,file),new Uint8Array(await image.arrayBuffer()));}
const result=await SpreadsheetFile.exportXlsx(wb);await result.save(filename);
await fs.writeFile(path.join(root,'template-manifest.json'),JSON.stringify({template:filename,reserved_ids:180,populated_concerns:0,human_final_priorities:0,human_final_urgent_decisions:0,provisional_case_labels:0,novelty_confirmed:0,human_review_status:'180 Pending',planned_language_slots:{English:60,'Cebuano-English':60,Taglish:60},recommended_class_targets:{Low:60,Moderate:60,High:60},cross_cell_target:20,scenario_families_verified:0,language_slot_shuffle_seed:20261112,language_slot_shuffle_method:'LCG1664525/1013904223 with Fisher-Yates; planning only',model_inference_calls:0,scoring_performed:false,exact_main_headers:headers},null,2));
console.log(JSON.stringify({workbook:filename,reserved_slots:180,actual_cases:0,final_labels:0,novelty_confirmed:0,inference_calls:0}));
