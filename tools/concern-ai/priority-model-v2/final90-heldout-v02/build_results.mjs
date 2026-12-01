import fs from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {Workbook,SpreadsheetFile} from '@oai/artifact-tool';

const here=path.dirname(fileURLToPath(import.meta.url));
const workspace=path.resolve(here,'../../../..');
const root=path.join(workspace,'.tmp/priority-model-v2/final90-heldout-v02');
const load=async relative=>JSON.parse(await fs.readFile(path.join(root,relative),'utf8'));
// Reporting is impossible until all predictions are sealed and scored.
const seal=await load('predictions-frozen.json');
if(seal.records!==90||!seal.sealed_before_gold_reveal)throw new Error('Predictions must be sealed before reporting.');
const m=await load('metrics.json');const source=await load('cohort-check.json');
const method=await load('frozen-final-run.json');const records=await load('results/rows.json');
if(records.length!==90||new Set(records.map(r=>r['Candidate ID'])).size!==90)throw new Error('Expected90 unique result rows.');
const dir=path.join(root,'results/outputs/final90-heldout-20261113');
const previews=path.join(root,'results/previews');
const target=path.join(dir,'CONSULTA_AI_FINAL90_QWEN_V02_RESULTS.xlsx');
try{await fs.access(target);throw new Error('Results workbook already exists; preserve it.');}catch(e){if(e.code!=='ENOENT')throw e;}
await fs.mkdir(dir,{recursive:true});await fs.mkdir(previews,{recursive:true});
const wb=Workbook.create();const summary=wb.worksheets.add('Summary');const result=wb.worksheets.add('Results');
const ink='#16243B',navy='#243B63',muted='#59697D';
const column=n=>{let s='';while(n>0){n--;s=String.fromCharCode(65+n%26)+s;n=Math.floor(n/26);}return s;};
function base(sheet,range){sheet.showGridLines=false;sheet.getRange(range).format.font={name:'Arial',size:10,color:ink};sheet.getRange(range).format.verticalAlignment='center';}
function header(sheet,range){sheet.getRange(range).format={fill:navy,font:{name:'Arial',size:10,bold:true,color:'#FFFFFF'},horizontalAlignment:'center',verticalAlignment:'center',wrapText:true,rowHeight:30};}
base(summary,'A1:H40');summary.tabColor=navy;
for(const [c,w] of Object.entries({A:30,B:26,C:20,D:27,E:20,F:34,G:19,H:5}))summary.getRange(`${c}1:${c}40`).format.columnWidth=w;
summary.getRange('A2').values=[['CONSULTA.AI Final90 frozen held-out evaluation']];summary.getRange('A2').format.font={name:'Arial',size:15,bold:true,color:ink};
summary.getRange('A4:B11').values=[['Cases evaluated',90],['Correct',m.correct],['Incorrect',m.incorrect],['Overall accuracy',m.accuracy],['Balanced accuracy',m.balanced_accuracy],['Macro precision',m.macro_precision],['Macro recall',m.macro_recall],['Macro F1',m.macro_f1]];
summary.getRange('B7:B8').setNumberFormat('0.00%');summary.getRange('B9:B11').setNumberFormat('0.000000');
summary.getRange('A13:B14').values=[['Expected benchmark',0.9],['Benchmark status',m.benchmark_status]];summary.getRange('B13').setNumberFormat('0.00%');summary.getRange('B14').format.font={name:'Arial',size:10,bold:true,color:ink};
summary.getRange('D4').values=[['Possible Urgent (Yes positive)']];summary.getRange('D4').format.font={name:'Arial',size:10,bold:true,color:navy};
const u=m.possible_urgent;
summary.getRange('D5:E12').values=[['TP',u.TP],['FP',u.FP],['FN',u.FN],['TN',u.TN],['Precision',u.precision],['Recall',u.recall],['F1',u.f1],['Accuracy',u.accuracy]];summary.getRange('E9:E12').setNumberFormat('0.00%');
summary.getRange('D14').values=[['Separate from priority accuracy']];summary.getRange('D14').format.font={name:'Arial',size:10,color:muted};
summary.getRange('A17:F17').values=[['Class','Precision','Recall','F1','Support','Predicted']];header(summary,'A17:F17');
summary.getRange('A18:F20').values=['Low','Moderate','High'].map(n=>[n,m.per_class[n].precision,m.per_class[n].recall,m.per_class[n].f1,m.per_class[n].support,m.per_class[n].predicted]);summary.getRange('B18:D20').setNumberFormat('0.000000');
summary.getRange('A23').values=[['Confusion matrix: actual rows, predicted columns']];summary.getRange('A23').format.font={name:'Arial',size:10,bold:true,color:navy};
summary.getRange('A25:D25').values=[['Actual / Predicted','Low','Moderate','High']];header(summary,'A25:D25');
summary.getRange('A26:D28').values=['Low','Moderate','High'].map((n,i)=>[n,...m.confusion_matrix[i]]);
summary.getRange('F23').values=[['Priority error directions']];summary.getRange('F23').format.font={name:'Arial',size:10,bold:true,color:navy};
summary.getRange('F25:G30').values=Object.entries(m.error_directions);
summary.getRange('A32:B38').values=[['Method','Frozen Hybrid Rubric v0.2; qwen3:4b-instruct'],['Source SHA-256',source.source_sha256],['Prompt SHA-256',method.prompt_sha256],['Schema SHA-256',method.schema_sha256],['Configuration SHA-256',method.configuration_sha256],['Decision SHA-256',method.decision_specification_sha256],['Prediction SHA-256',seal.predictions_sha256]];
summary.getRange('A32:H38').format.rowHeight=22;
summary.getRange('A40').values=[['Final90 result only. CAL90 was development/calibration. No tuning or system change follows this benchmark.']];summary.getRange('A40').format.font={name:'Arial',size:10,italic:true,color:muted};

const headers=Object.keys(records[0]);const last=column(headers.length);
base(result,`A1:${last}96`);result.getRange('A2').values=[['Final90 case results and raw evidence flags']];result.getRange('A2').format.font={name:'Arial',size:15,bold:true,color:ink};
result.getRange('C4').values=[['Human labels were joined only after90 predictions were sealed. Raw flags and effective flags are distinct; no prediction was manually repaired.']];
result.getRange('C4').format.wrapText=true;result.getRange(`A4:${last}4`).format.rowHeight=34;
for(let i=1;i<=headers.length;i++)result.getRange(`${column(i)}1:${column(i)}96`).format.columnWidth=i===1?20:i===2?22:i===3?96:24;
result.getRange(`A6:${last}6`).values=[headers];result.getRange(`A7:${last}96`).values=records.map(r=>headers.map(h=>r[h]));
result.tables.add(`A6:${last}96`,true,'Final90Results');header(result,`A6:${last}6`);result.getRange(`A6:${last}6`).format.rowHeight=86;
result.getRange(`A7:${last}96`).format.rowHeight=96;result.getRange('C7:C96').format.wrapText=true;result.getRange('C7:C96').format.verticalAlignment='top';
result.getRange(`D7:${last}96`).format.horizontalAlignment='center';
for(const name of ['Priority Correct?','Urgent Correct?']){
 const c=column(headers.indexOf(name)+1);result.getRange(`${c}7:${c}96`).conditionalFormats.add('containsText',{text:'No',format:{fill:'#FDE9E7',font:{color:'#9B1C1C',bold:true}}});
}
result.freezePanes.freezeRows(6);result.freezePanes.freezeColumns(3);
wb.recalculate();
const errors=await wb.inspect({kind:'match',searchTerm:'#REF!|#DIV/0!|#VALUE!|#NAME\\?|#N/A|#NUM!|#NULL!|#SPILL!|#CALC!',options:{useRegex:true,maxResults:25},summary:'Final90 report formula scan',maxChars:1600});await fs.writeFile(path.join(root,'results/formula-scan.ndjson'),errors.ndjson);
for(const [file,sheetName,range] of [['summary.png','Summary','A1:H40'],['results-inputs.png','Results','A1:E9'],['results-labels.png','Results','O5:T9']]){
 const image=await wb.render({sheetName,range,scale:1,format:'png'});await fs.writeFile(path.join(previews,file),new Uint8Array(await image.arrayBuffer()));
}
const file=await SpreadsheetFile.exportXlsx(wb);await file.save(target);
await fs.writeFile(path.join(root,'results/builder-verification.json'),JSON.stringify({workbook:target,rows:90,columns:headers.length,headers,rendered_sheets:['Summary','Results'],source_predictions_not_modified:true,scoring_not_reexecuted:true},null,2));
console.log(JSON.stringify({workbook:target,rows:90,columns:headers.length,reporting_only:true}));
