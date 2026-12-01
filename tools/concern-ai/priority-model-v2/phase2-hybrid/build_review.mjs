import fs from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {Workbook, SpreadsheetFile} from '@oai/artifact-tool';

const here=path.dirname(fileURLToPath(import.meta.url));
const workspace=path.resolve(here,'../../../..');
const root=path.join(workspace,'.tmp/priority-model-v2/phase2-hybrid');
const output=path.join(root,'outputs/phase2-calibration-20261112');
const previews=path.join(root,'review-previews');
const target=path.join(output,'CONSULTA_AI_PHASE2_CAL90_HUMAN_REVIEW.xlsx');
try {await fs.access(target);throw new Error('Workbook already exists; preserve it.');}
catch(error){if(error.code!=='ENOENT')throw error;}
const records=(await fs.readFile(path.join(root,'candidates.jsonl'),'utf8')).trim().split('\n').map(JSON.parse);
if(records.length!==90)throw new Error('Expected 90 draft cases.');
let state=20261112;
const random=()=>{state=(Math.imul(1664525,state)+1013904223)>>>0;return state/4294967296;};
const reviewOrder=[...records];
for(let i=reviewOrder.length-1;i>0;i--){const j=Math.floor(random()*(i+1));[reviewOrder[i],reviewOrder[j]]=[reviewOrder[j],reviewOrder[i]];}
await fs.mkdir(output,{recursive:true});await fs.mkdir(previews,{recursive:true});
await fs.writeFile(path.join(root,'review-row-order.json'),JSON.stringify({seed:20261112,method:'LCG1664525/1013904223 with Fisher-Yates; review presentation only, not a model setting',example_ids:reviewOrder.map(r=>r.example_id)},null,2));

const wb=Workbook.create();
const review=wb.worksheets.add('Human review');
const rubric=wb.worksheets.add('Rubric');
const proposals=wb.worksheets.add('AI proposals');
const navy='#243B63',ink='#17243A',amber='#FFF1CC',muted='#64748B',light='#F1F5F9';
function base(sheet,range){sheet.showGridLines=false;sheet.getRange(range).format.font={name:'Arial',size:10,color:ink};sheet.getRange(range).format.verticalAlignment='center';}
function header(sheet,range){sheet.getRange(range).format={fill:navy,font:{name:'Arial',size:10,bold:true,color:'#FFFFFF'},horizontalAlignment:'center',verticalAlignment:'center',wrapText:true,rowHeight:34};}
function title(sheet,text){sheet.getRange('A2').values=[[text]];sheet.getRange('A2').format.font={name:'Arial',size:15,bold:true,color:ink};sheet.getRange('A2:M2').format.rowHeight=26;}
base(review,'A1:M101');review.tabColor=navy;title(review,'CONSULTA.AI calibration human review');
const widths={A:14,B:22,C:88,D:19,E:21,F:20,G:20,H:19,I:55,J:22,K:48,L:22,M:18};
for(const [col,width] of Object.entries(widths))review.getRange(`${col}1:${col}101`).format.columnWidth=width;
review.getRange('A4').values=[['Cases']];review.getRange('B4').formulas=[['=COUNTA(A12:A101)']];
review.getRange('D4').values=[['Fields complete']];review.getRange('E4').formulas=[['=COUNTIFS(L12:L101,"Complete")']];
review.getRange('G4').values=[['Pending / incomplete']];review.getRange('H4').formulas=[['=B4-E4']];
review.getRange('B4').setNumberFormat('0');review.getRange('E4').setNumberFormat('0');review.getRange('H4').setNumberFormat('0');
review.getRange('A6').values=[['Review']];review.getRange('C6').values=[['Fill amber cells independently from the text and rubric. Leave no final label or approval implicit.']];
review.getRange('A7').values=[['Source']];review.getRange('C7').values=[['Keep original concern, ID and language unchanged. Request revisions in Notes and mark Needs revision.']];
review.getRange('A8').values=[['Proposals']];review.getRange('C8').values=[['AI proposals are separate and are not ground truth. Consult them only after your own judgment.']];
review.getRange('A9').values=[['Gate']];review.getRange('C9').values=[['Completeness is a worksheet aid. The review gate also validates dates and unchanged source text. No inference before approval.']];
review.getRange('C6:C9').format.wrapText=true;review.getRange('A6:M9').format.rowHeight=32;
review.getRange('C6:C9').format.font={name:'Arial',size:10,color:muted};
const headers=['Case ID','Language style','Concern text','Human final priority','Human Possible Urgent','Review status','Reviewer alias','Review date','Human rationale','Novelty confirmed','Notes / revision request','Review completeness','Source group'];
review.getRange('A11:M11').values=[headers];
review.getRange('A12:M101').values=reviewOrder.map(r=>[r.example_id,r.language_style,r.concern_text,null,null,'Pending',null,null,null,null,null,null,r.source_group_id]);
review.tables.add('A11:M101',true,'HumanReviewCases');header(review,'A11:M11');
review.getRange('A12:M101').format.rowHeight=84;
review.getRange('C12:C101').format.wrapText=true;review.getRange('C12:C101').format.verticalAlignment='top';
review.getRange('I12:K101').format.wrapText=true;review.getRange('I12:K101').format.verticalAlignment='top';
review.getRange('D12:K101').format.fill=amber;review.getRange('L12:M101').format.fill=light;
review.getRange('H12:H101').setNumberFormat('yyyy-mm-dd');
review.getRange('D12:D101').dataValidation={rule:{type:'list',values:['Low','Moderate','High']}};
review.getRange('E12:E101').dataValidation={rule:{type:'list',values:['No','Possible Urgent']}};
review.getRange('F12:F101').dataValidation={rule:{type:'list',values:['Pending','Approved','Needs revision','Excluded']}};
review.getRange('J12:J101').dataValidation={rule:{type:'list',values:['Confirmed','Needs review','Reject derivative']}};
review.getRange('L12').formulas=[['=IF(AND(OR(D12="Low",D12="Moderate",D12="High"),OR(E12="No",E12="Possible Urgent"),F12="Approved",G12<>"",H12<>"",I12<>"",J12="Confirmed"),"Complete","Pending")']];
review.getRange('L12:L101').fillDown();
review.getRange('L12:L101').conditionalFormats.add('containsText',{text:'Pending',format:{font:{color:'#9A3412'}}});
review.freezePanes.freezeRows(11);review.freezePanes.freezeColumns(3);

base(rubric,'A1:B39');rubric.getRange('A1:A39').format.columnWidth=29;rubric.getRange('B1:B39').format.columnWidth=132;
title(rubric,'Rubric v2.1 and review requirements');
const guide=[
 ['Human review first','Choose your own final label before consulting AI proposals. No case has human approval in this draft.'],
 ['Low','Routine clarification, planning, information or a minor isolated/resolved issue without meaningful current academic impact. No explicit current impact means Low.'],
 ['Moderate','A real current academic or participation problem, still reasonably recoverable without substantial accumulated/severe consequences.'],
 ['High','Meaningful current academic impact plus explicit substantial accumulation, multiple major requirements, failure/progression risk, unresolved serious difficulty after help, repeated major assessment problems, or a critical required process blocked near a consequential deadline.'],
 ['Lower-level tie break','Choose the lower adjacent priority unless explicit evidence satisfies the higher rule. Do not infer unstated consequences or deadlines.'],
 ['Possible Urgent','Separate metadata, never a fourth priority. Yes only when both an important consequence is same-day/next-day imminent AND the student is actively blocked from a critical required action.'],
 ['Required human fields','Human final priority, Human Possible Urgent, Approved review status, reviewer alias, review date, human rationale and Confirmed novelty. Partial rows remain pending. Enter a real date displayed as yyyy-mm-dd.'],
 ['Novelty confirmation','Confirm a genuinely new scenario family, not a paraphrase/translation/derivative of DEV60, Stanford, UPenn, FT/public records or protected final cases. Do not copy protected text into this workbook.'],
 ['When uncertain','Use Needs revision, Excluded or Needs review. Record the actual ambiguity in Notes. Do not approve a draft merely to preserve balance or agree with the AI proposal.'],
 ['Preserve original text','Do not overwrite source concerns. Request wording corrections in Notes so revisions can be explicitly reviewed and versioned.'],
 ['Draft balance','30 per proposed priority, 30 per language, 10 per priority/language cell. Human labels may change this distribution. Keep human judgments, then report the actual approved balance.'],
 ['Authoring origin','New fictional Phase 2 writing; no old corpus was opened to create it. The authoring assistant has prior project/DEV60 context. Novel wording and unique family IDs do not prove independent generation lineage. Human origin/exclusion review is mandatory.'],
 ['Internal screening only','No internal exact or normalized text duplicates. Semantic family independence and separation from all prior protected material are unverified; no protected-source comparison has been claimed.'],
 ['Language review','English, Cebuano-English and Taglish are intended styles, not expert-validated language labels. Check naturalness and intended meaning. Flag mistranslation or ambiguous wording.'],
 ['Later model role','After approval only, local qwen3:4b-instruct extracts the eleven evidence booleans. It must not directly choose Low, Moderate or High. Every true field needs an explicit concern excerpt.'],
 ['Later decision layer','High = current impact AND any of the six High indicators. Otherwise Moderate = current impact. Otherwise Low. Possible Urgent = both required escalation conditions, independent of priority.'],
 ['Stop boundary','No inference or calibration scoring in this package. No DEV60 tuning, old-data reuse, final testing, model training or application/database integration.'],
 ['Evidence fields','meaningful_current_academic_impact; routine_clarification_or_planning_only; minor_isolated_or_resolved_issue'],
 ['High evidence fields','substantial_accumulated_academic_impact; multiple_major_requirements_affected; explicit_risk_of_failing_or_serious_progression_delay'],
 ['Further High evidence','unresolved_serious_difficulty_after_prior_help; repeated_major_assessment_problem; critical_required_process_blocked_near_consequential_deadline'],
 ['Escalation evidence','imminent_same_day_or_next_day_consequence; actively_blocked_from_critical_required_action'],
 ['Research limitation','Artificially balanced, AI-authored fictional calibration data are development material. Approval is research-team review, not automatically independent expert or institutional validation.'],
];
rubric.getRange('A5:B26').values=guide;
rubric.getRange('A5:A26').format.font={name:'Arial',size:10,bold:true,color:navy};
rubric.getRange('A5:B26').format.wrapText=true;rubric.getRange('A5:B26').format.verticalAlignment='top';
rubric.getRange('A5:B26').format.rowHeight=54;

base(proposals,'A1:G96');title(proposals,'AI proposals for human review');
const proposalWidths={A:14,B:22,C:25,D:90,E:42,F:20,G:74};
for(const [col,width] of Object.entries(proposalWidths))proposals.getRange(`${col}1:${col}96`).format.columnWidth=width;
proposals.getRange('D4').values=[['Proposed labels and rationales are not final or human-approved. Preserve your own independent judgment.']];
proposals.getRange('D4').format.wrapText=true;proposals.getRange('A4:G4').format.rowHeight=32;
proposals.getRange('A6:G6').values=[['Case ID','AI proposed priority','AI proposed escalation','AI proposed rationale','Draft scenario family','Source group','Original text SHA-256']];
proposals.getRange('A7:G96').values=records.map(r=>[r.example_id,r.proposed_priority,r.proposed_possible_urgent,r.proposed_rationale,r.scenario_family,r.source_group_id,r.text_sha256]);
proposals.tables.add('A6:G96',true,'AIProposalDrafts');header(proposals,'A6:G6');
proposals.getRange('A7:G96').format.rowHeight=42;proposals.getRange('D7:E96').format.wrapText=true;
proposals.getRange('D7:E96').format.verticalAlignment='top';proposals.freezePanes.freezeRows(6);

// In-memory prerequisite check. Restore source fields before final calculation.
const first=reviewOrder[0];
review.getRange('D12:J12').values=[['Low','No','Approved','Fixture reviewer',46338,'Fixture only','Confirmed']];
wb.recalculate();
if(review.getRange('L12').values[0][0]!=='Complete')throw new Error('Completeness did not react to all inputs.');
review.getRange('D12').values=[[null]];wb.recalculate();
if(review.getRange('L12').values[0][0]!=='Pending')throw new Error('Missing human label did not remain pending.');
review.getRange('D12:J12').values=[[null,null,'Pending',null,null,null,null]];
wb.recalculate();
if(review.getRange('B4').values[0][0]!==90||review.getRange('E4').values[0][0]!==0||review.getRange('H4').values[0][0]!==90)throw new Error('Initial human-review counts differ.');
if(review.getRange('C12').values[0][0]!==first.concern_text)throw new Error('Source concern changed.');
const snapshot=await wb.inspect({kind:'table',range:"'Human review'!A4:H4",include:'values,formulas',tableMaxRows:1,tableMaxCols:8,maxChars:1600});
console.log(snapshot.ndjson);
const errorScan=await wb.inspect({kind:'match',searchTerm:'#REF!|#DIV/0!|#VALUE!|#NAME\\?|#N/A|#NUM!|#NULL!|#SPILL!|#CALC!',options:{useRegex:true,maxResults:30},summary:'final formula error scan',maxChars:1600});
await fs.writeFile(path.join(root,'formula-scan.ndjson'),errorScan.ndjson);
for(const [file,sheetName,range] of [
 ['human-opening.png','Human review','A1:F14'],
 ['human-middle.png','Human review','A52:F54'],
 ['human-end.png','Human review','A99:F101'],
 ['rubric.png','Rubric','A1:B26'],
 ['proposals.png','AI proposals','A1:E10'],
]){
 const preview=await wb.render({sheetName,range,scale:1,format:'png'});
 await fs.writeFile(path.join(previews,file),new Uint8Array(await preview.arrayBuffer()));
}
const xlsx=await SpreadsheetFile.exportXlsx(wb);await xlsx.save(target);
await fs.writeFile(path.join(root,'workbook-verification.json'),JSON.stringify({cases:90,approved_complete:0,pending:90,missing_human_label_remains_pending:true,source_restored_after_in_memory_fixture:true,rendered_sheets:['Human review','Rubric','AI proposals'],review_row_seed:20261112},null,2));
console.log(JSON.stringify({workbook:target,cases:90,approved:0,pending:90}));
