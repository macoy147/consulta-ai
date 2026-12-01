import fs from 'node:fs/promises';
import path from 'node:path';
import {createRequire} from 'node:module';
import {pathToFileURL} from 'node:url';

const workspace=process.cwd();
const root=path.join(workspace,'.tmp/priority-model-v2/ft-5-public-review');
const out=path.join(root,'outputs/20261111-targeted-review');
const require=createRequire(path.join(root,'authoring/package.json'));
const {Workbook,SpreadsheetFile}=await import(pathToFileURL(require.resolve('@oai/artifact-tool')).href);
const filename=path.join(out,'CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.xlsx');
try {await fs.access(filename);throw new Error('Preserve existing workbook.');}
catch(error){if(error.code!=='ENOENT')throw error;}
const records=(await fs.readFile(path.join(out,'CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.jsonl'),'utf8')).trim().split('\n').map(JSON.parse);
const summary=JSON.parse(await fs.readFile(path.join(root,'package-summary.json'),'utf8'));
const wb=Workbook.create();
const guide=wb.worksheets.add('Start here');
const review=wb.worksheets.add('Review');
const n=records.length+1;
const sourceNames={IHEC:'IHEC Campus Complaints',USC:'University Students Complaints',KAG:'University Student Support Tickets'};
const headers=['Review ID','Original concern text','Proposed label','Rubric rationale','Human Decision','Human Final Label','Human Notes',
 'Source dataset','Source record ID','Original source label','Scenario-family ID','Source text SHA-256','Provenance','Leakage / origin warning',
 'Language','Review focus','Source reference','Review status'];
const values=records.map(r=>[r.review_id,r.concern_text_original,r.proposed_priority,r.rationale,null,null,null,
 sourceNames[r.source_key],r.source_record_id,r.original_source_label,r.scenario_family_id,r.source_text_sha256,r.provenance,
 r.leakage_origin_warning,r.source_language,r.boundary_useful?'Moderate / High boundary':'Low stability contrast',
 r.source_url+'\n'+r.source_revision,null]);
if(records.some(r=>r.concern_text_original.startsWith('=')))throw new Error('Literal source formula needs an explicit preservation strategy.');
review.getRange(`A1:R${n}`).values=[headers,...values];
review.showGridLines=false;
review.tabColor='#24496B';
review.getRange(`A1:R${n}`).format.font={name:'Arial',size:11,color:'#172B3A'};
review.getRange(`A2:R${n}`).format.verticalAlignment='top';
review.getRange(`A2:R${n}`).format.wrapText=true;
review.getRange('A1:R1').format={fill:'#24496B',font:{name:'Arial',size:11,bold:true,color:'#FFFFFF'},
 horizontalAlignment:'center',verticalAlignment:'center',wrapText:true,rowHeightPx:44,
 borders:{insideVertical:{style:'thin',color:'#FFFFFF'}}};
const widths=[110,620,120,260,135,140,260,220,125,130,160,490,130,425,190,200,480,200];
widths.forEach((w,i)=>review.getRangeByIndexes(0,i,n,1).format.columnWidthPx=w);
review.getRange(`E2:G${n}`).format.fill='#FFF2CC';
review.getRange(`E2:E${n}`).dataValidation={rule:{type:'list',values:['Accept','Revise','Exclude','Needs Review']}};
review.getRange(`F2:F${n}`).dataValidation={rule:{type:'list',values:['Low','Moderate','High']}};
review.freezePanes.freezeRows(1);
review.freezePanes.freezeColumns(2);
const table=review.tables.add(`A1:R${n}`,true,'PublicCandidateReview');
table.showFilterButton=true;
table.showBandedColumns=false;
for(let i=0;i<records.length;i++){
 const row=i+2;
 const maxLines=Math.max(...[1,3,13,16].map(col=>{
  const text=String(values[i][col]??'');
  return text.split('\n').reduce((s,line)=>s+Math.max(1,Math.ceil(line.length/Math.floor(widths[col]/7.2))),0);
 }));
 review.getRange(`A${row}:R${row}`).format.rowHeightPx=Math.max(100,maxLines*18+22);
 review.getRange(`R${row}`).formulas=[[`=IF(E${row}="","Not reviewed",IF(E${row}="Exclude","Excluded",IF(E${row}="Needs Review","Needs review",IF(OR(E${row}="Accept",E${row}="Revise"),IF(F${row}="","Enter final label",IF(G${row}="","Add review/origin notes","Ready for adjudication")),"Check decision"))))`]];
}
review.getRange(`C2:C${n}`).conditionalFormats.add('containsText',{text:'High',format:{fill:'#FBE8E6',font:{color:'#8C3028'}}});
review.getRange(`C2:C${n}`).conditionalFormats.add('containsText',{text:'Moderate',format:{fill:'#E8F0F8',font:{color:'#24496B'}}});
review.getRange(`C2:C${n}`).conditionalFormats.add('containsText',{text:'Needs Review',format:{fill:'#F5E3EB',font:{color:'#713D5A'}}});
review.getRange(`R2:R${n}`).conditionalFormats.add('containsText',{text:'Enter final label',format:{fill:'#FBE8E6',font:{color:'#8C3028'}}});
review.getRange(`R2:R${n}`).conditionalFormats.add('containsText',{text:'Add review/origin notes',format:{fill:'#FBE8E6',font:{color:'#8C3028'}}});

guide.showGridLines=false;
guide.tabColor='#607D95';
guide.getRange('A1:C49').format.font={name:'Arial',size:11,color:'#172B3A'};
guide.getRange('A1:A49').format.columnWidthPx=230;
guide.getRange('B1:B49').format.columnWidthPx=95;
guide.getRange('C1:C49').format.columnWidthPx=800;
guide.getRange('A1:C49').format.verticalAlignment='center';
guide.getRange('A1:C49').format.rowHeightPx=27;
guide.getRange('C2').values=[['CONSULTA.AI public concern review']];
guide.getRange('C2').format.font={name:'Arial',size:16,bold:true,color:'#24496B'};
guide.getRange('A3:C3').format.borders={bottom:{style:'thin',color:'#A9B9C6'}};
guide.getRange('A4:C4').values=[['AI proposals','Cases','Human decisions are blank. Proposals are not accepted training labels.']];
guide.getRange('A4:C4').format={fill:'#E8EEF3',font:{name:'Arial',size:11,bold:true,color:'#172B3A'},rowHeightPx:34};
const notes={
 5:['Total candidates','One unchanged public-source concern per conservative review family. Human review may merge more families.'],
 6:['Low','Small stability group. Routine information or resolved/minor issues.'],
 7:['Moderate','Current academic problem with no explicit substantial accumulated consequence.'],
 8:['High','Explicit substantial, unresolved, critical or progression/completion-threatening impact.'],
 9:['Needs Review','One clinical-placement case needs mandatory academic scope clarified. Do not assume High.'],
 10:['Exclude','No excluded candidate is included as a proposed training label.'],
 11:['Ready for adjudication','Requires a human decision, final label and review/origin notes. This is not training acceptance.'],
 14:['Low','Routine clarification, planning or a minor issue with no meaningful current academic impact.'],
 15:['Moderate','A real current academic problem exists, but no explicit substantial accumulation, serious consequence, repeated unresolved failure or major time-critical blocker is stated.'],
 16:['High','Substantial, repeated, accumulated, unresolved, serious time-sensitive, progression-threatening or completion-threatening academic impact.'],
 17:['Tie-break','Use the lower adjacent level unless the concern explicitly supports the higher level. Do not invent missing deadlines, failures or consequences.'],
 18:['Possible Urgent','A separate human-reviewed escalation field. It is never a fourth priority-classifier label. Record any escalation concern in Human Notes.'],
 21:['Read the original','Read the exact concern text and its academic consequences. Indonesian records require a reviewer who can understand the original language. No translated replacement is supplied.'],
 22:['Use yellow columns E:G','Enter Human Decision, Human Final Label and Human Notes on the Review sheet. AI proposals and source severity are suggestions/context, not ground truth.'],
 23:['Make a decision','Accept: agree with the proposal. Revise: choose a different final label. Exclude: not suitable. Needs Review: unresolved meaning, origin, privacy or family issue. Enter a final label for Accept or Revise.'],
 24:['Explain the decision','For Accept or Revise, add notes explaining academic impact and how source/origin/family warnings were resolved. Do not claim independently verified generation lineage when it is unavailable.'],
 25:['Resolve warnings','Topic overlap is not proof of copying, and no lexical match is not proof of independence. Flag suspected paraphrases, common scenario families, unverifiable authorship or privacy issues for research-team review.'],
 26:['Preserve the source','Do not edit concern text, IDs, source labels, hashes or scenario IDs. If two rows express one underlying scenario, note the other Review ID and recommend retaining only one.'],
 27:['Review status','Ready for adjudication means fields are completed. Research-team adjudication, origin approval, final-cohort screening and explicit experiment approval are still required before training.'],
 28:['Review qualification','Reviewers see AI-assisted proposals. Describe completed review truthfully as assisted research-team review, not blinded independent expert validation.'],
 31:['IHEC Campus Complaints','https://huggingface.co/datasets/YogaSWD/indonesian-campus-complaints\nCC BY 4.0. Revision eed02db701635035947744931aad417ce2e87535.'],
 32:['University Students Complaints','https://huggingface.co/datasets/alaminxpro/university-students-complaints\nCC BY 4.0. Revision ce141f85e964728a0ff7b35ab366146f28f4d45a.'],
 33:['University Support Tickets','https://www.kaggle.com/datasets/liamyyc/university-student-support-ticket-dataset\nCC BY 4.0. Version 1, updated March 21, 2026. GPT/Gemini-generated fictional text.'],
 36:['Synthetic','Public support-ticket source explicitly discloses model-generated text. No new synthetic concern was generated for this workbook.'],
 37:['Unclear','Human authorship and complete generation/paraphrase lineage are not established for the selected IHEC and University Students Complaints records.'],
 38:['Verified human-authored','No selected record is represented as independently verified human-authored text.'],
 41:['IHEC','Original Indonesian concerns.'],42:['University Students Complaints','English academic and directly academic-affecting concerns.'],43:['Kaggle support tickets','English generated concerns. Source labels require separate human rubric judgment.'],
 45:['Moderate / High proposals','Directly useful for reviewing the Moderate-versus-High boundary. Usefulness is a research judgment, not an accuracy measurement.'],
 46:['All boundary-review cases','Includes the unresolved clinical-placement case. Five Low contrasts form the remaining stability group.'],
 48:['Unfinished origin checks','Origin and semantic approval remain pending. Fourteen rows have broad protected-topic/state alerts. No registered future final cohort was available for screening. No model was trained or scored.'],
};
for(const [row,[label,note]] of Object.entries(notes)){
 guide.getRange(`A${row}`).values=[[label]];
 guide.getRange(`C${row}`).values=[[note]];
 guide.getRange(`C${row}`).format.wrapText=true;
 guide.getRange(`A${row}`).format.wrapText=true;
 guide.getRange(`A${row}:C${row}`).format.rowHeightPx=Math.max(36,(Math.ceil(note.length/107)+note.split('\n').length-1)*18+16);
}
for(const [row,title] of [[13,'Rubric v2.1'],[20,'Review instructions'],[30,'Public sources'],[35,'Provenance'],[40,'Source counts'],[44,'Boundary coverage']]){
 guide.getRange(`A${row}:C${row}`).format.fill='#E8EEF3';
 guide.getRange(`A${row}`).values=[[title]];
 guide.getRange(`A${row}`).format.font={name:'Arial',size:11,bold:true,color:'#24496B'};
}
guide.getRange('B5').formulas=[[`=COUNTA(Review!A2:A${n})`]];
for(const [row,label] of [[6,'Low'],[7,'Moderate'],[8,'High'],[9,'Needs Review'],[10,'Exclude']])guide.getRange(`B${row}`).formulas=[[`=COUNTIFS(Review!C2:C${n},"${label}")`]];
guide.getRange('B11').formulas=[[`=COUNTIFS(Review!R2:R${n},"Ready for adjudication")`]];
guide.getRange('B36').formulas=[[`=COUNTIFS(Review!M2:M${n},"Synthetic")`]];
guide.getRange('B37').formulas=[[`=COUNTIFS(Review!M2:M${n},"Unclear")`]];
guide.getRange('B38').formulas=[[`=COUNTIFS(Review!M2:M${n},"Human-authored")`]];
for(const [row,key] of [[41,'IHEC'],[42,'USC'],[43,'KAG']])guide.getRange(`B${row}`).formulas=[[`=COUNTIFS(Review!H2:H${n},"${sourceNames[key]}")`]];
guide.getRange('B45').formulas=[['=SUM(B7:B8)']];
guide.getRange('B46').formulas=[['=SUM(B9,B45)']];
guide.getRange('B5:B46').setNumberFormat('0');

// Test human-input dependencies in memory, then restore every human field.
const qa=[];
function checkStatus(expected){
 wb.recalculate();
 const actual=review.getRange('R2').values[0][0];
 if(actual!==expected)throw new Error(`Review status: expected ${expected}, received ${actual}`);
 qa.push({expected,actual});
}
checkStatus('Not reviewed');
review.getRange('E2').values=[['Accept']];checkStatus('Enter final label');
review.getRange('F2').values=[['High']];checkStatus('Add review/origin notes');
review.getRange('G2').values=[['Disposable authoring check only']];checkStatus('Ready for adjudication');
review.getRange('E2').values=[['Needs Review']];checkStatus('Needs review');
review.getRange('E2').values=[['Exclude']];checkStatus('Excluded');
review.getRange('E2:G2').values=[[null,null,null]];
wb.recalculate();
if(review.getRange(`E2:G${n}`).values.flat().some(v=>v!==null&&v!==''))throw new Error('Human fields must all remain blank.');
if(guide.getRange('B5').values[0][0]!==records.length)throw new Error('Guide candidate count mismatch.');
for(const [row,label] of [[6,'Low'],[7,'Moderate'],[8,'High'],[9,'Needs Review'],[10,'Exclude']]){
 if(guide.getRange(`B${row}`).values[0][0]!==summary.proposed_label_counts[label])throw new Error('Guide label count mismatch.');
}
const inspection=await wb.inspect({kind:'table',range:'Start here!A4:C11',include:'values,formulas',tableMaxRows:8,tableMaxCols:3,maxChars:3300});
const errors=await wb.inspect({kind:'match',searchTerm:'#REF!|#DIV/0!|#VALUE!|#NAME\\?|#N/A|#NUM!|#NULL!|#SPILL!|#CALC!',options:{useRegex:true,maxResults:50},summary:'final formula error scan',maxChars:2000});
await fs.writeFile(path.join(root,'authoring/workbook-inspection.txt'),inspection.ndjson+'\n'+errors.ndjson);
await fs.writeFile(path.join(root,'authoring/workflow-checks.json'),JSON.stringify({checks:qa,all_human_fields_restored_blank:true},null,2));
for(const [name,sheetName,range] of [['guide-top','Start here','A1:C18'],['guide-instructions','Start here','A20:C48'],['review-first','Review','A1:G4'],['review-warnings','Review','M1:R4']]){
 const preview=await wb.render({sheetName,range,scale:1,format:'png'});
 await fs.writeFile(path.join(root,`authoring/${name}.png`),new Uint8Array(await preview.arrayBuffer()));
}
const xlsx=await SpreadsheetFile.exportXlsx(wb);
await xlsx.save(filename);
console.log(JSON.stringify({workbook:filename,records:records.length,proposals:summary.proposed_label_counts,human_fields_blank:true,previews:4,workflow_checks:qa.length}));
