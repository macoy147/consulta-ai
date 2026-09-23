import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const directory=path.dirname(fileURLToPath(import.meta.url)), app=path.resolve(directory,'../..');
const fixture=path.resolve(directory,'../../../../../../.tmp/clarification-20260924/browser');
const base='http://127.0.0.1:8379', php=process.env.CLARIFICATION_E2E_PHP || 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
assert.equal(process.env.CLARIFICATION_E2E_DISPOSABLE,'1');
assert.equal(await realpath(process.env.CLARIFICATION_E2E_FIXTURE || ''),await realpath(fixture));
assert.equal(process.env.APP_URL,base);assert.equal(process.env.SESSION_COOKIE,'consulta_clarification_fixture_8379');
const state=JSON.parse(await readFile(path.join(fixture,'fixture-state.json'),'utf8'));
assert.equal(state.fixture_only,true);assert.equal(state.port,8379);
const output=path.join(fixture,'results');await mkdir(output,{recursive:true});
const snapshot=()=>JSON.parse(execFileSync(php,[path.join(directory,'prepare-browser.php'),'state'],{cwd:app,env:process.env,encoding:'utf8',windowsHide:true}));
const initial=snapshot();assert.equal(initial.request_clarifications.length,0,'Start with the fresh, empty-round fixture.');
const {primary,cancel,separate}=state.requests;
const errors=[],external=[],serverFailures=[],checks=[],screenshots=[],contexts=[];
const browser=await chromium.launch({executablePath:process.env.CLARIFICATION_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
async function pageFor(context=null){
    if(!context){
        context=await browser.newContext({viewport:{width:1440,height:1100}});contexts.push(context);
        await context.route('**/*',route=>{
            const url=new URL(route.request().url());
            if(['http:','https:'].includes(url.protocol) && url.origin!==base){external.push(url.origin);return route.abort();}
            return route.continue();
        });
    }
    const page=await context.newPage();
    page.on('pageerror',error=>errors.push(error.message));
    page.on('response',response=>{if(response.status()>=500)serverFailures.push({status:response.status(),path:new URL(response.url()).pathname});});
    page.on('dialog',dialog=>dialog.accept());
    return page;
}
async function login(email,role){
    const page=await pageFor();await page.goto(base+'/login');
    await page.locator('[name=email]').fill(email);await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL(base+'/'+role+'/dashboard'),page.locator('button[type=submit]').click()]);
    return page;
}
async function api(page,uri,data={},method='POST'){
    if(method!=='POST'){data={...data,_method:method};method='POST';}
    return page.evaluate(async({base,uri,data,method})=>{
        const token=document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('[name=_token]')?.value;
        const response=await fetch(base+uri,{method,credentials:'same-origin',redirect:'follow',
            headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':token || ''},body:JSON.stringify(data)});
        const raw=await response.text();let body;try{body=JSON.parse(raw);}catch{body=raw;}
        return {status:response.status,body,url:response.url};
    },{base,uri,data,method});
}
const requestPath=(role,record)=>'/'+role+'/requests/'+record.id;
const rounds=(record,snap=snapshot())=>snap.decoded_rounds.filter(round=>round.request_id===record.id);
const head=record=>rounds(record).at(-1);
const parentTables=['consultation_requests','consultation_cases','appointments','ai_assessments'];
function unchanged(before,after,tables=parentTables){
    for(const table of tables)assert.deepEqual(after[table],before[table],'Unexpected write in '+table);
}
async function open(page,role,record){
    assert.equal((await page.goto(base+requestPath(role,record))).status(),200);
    return page.locator('#request-clarifications');
}
async function ask(page,record,text){
    await open(page,'faculty',record);const before=snapshot();
    await page.locator('#clarification-question').fill(text);
    await Promise.all([page.waitForNavigation(),page.locator('#clarification-ask-form button').click()]);
    const round=head(record);assert.equal(round.question,text);assert.equal(round.status,'awaiting_response');assert.equal(round.revision,1);
    unchanged(before,snapshot());return round;
}
async function capture(page,name){
    await page.evaluate(()=>window.scrollTo(0,0));
    await page.screenshot({path:path.join(output,name+'.png'),fullPage:true});screenshots.push(name+'.png');
    await page.screenshot({path:path.join(output,name+'-viewport.png'),fullPage:false});screenshots.push(name+'-viewport.png');
}
async function openNotice(page,role,record,title){
    await page.goto(base+'/'+role+'/notifications');
    const item=page.locator('.notification-item').filter({has:page.getByRole('heading',{name:title,exact:true})}).first();
    assert.equal(await item.count(),1);
    await Promise.all([page.waitForNavigation(),item.getByRole('button',{name:'Open: '+title,exact:true}).click()]);
    assert.equal(new URL(page.url()).pathname,requestPath(role,record));assert.equal(new URL(page.url()).hash,'#request-clarifications');
}
function privateBodiesStayScoped(snap,texts){
    for(const table of ['case_events','audit_logs','system_notifications','request_clarifications']){
        const raw=JSON.stringify(snap[table]);for(const text of texts)assert.equal(raw.includes(text),false,'Private body leaked into '+table);
    }
}
try{
    const faculty=await login('faculty@consulta.ai','faculty'),student=await login('student@consulta.ai','student');
    await open(faculty,'faculty',primary);
    const oldReview=await faculty.locator('form[action$="/accept"]').evaluate(form=>Object.fromEntries(new FormData(form)));
    const question='Which part of the project needs clarification: the scope, diagrams, or presentation?';
    const answer='I need help confirming the scope and the diagrams required for our presentation.';
    const first=await ask(faculty,primary,question);
    assert.equal(await faculty.locator('#concern-ai-review').count(),0);
    assert.equal(await faculty.getByRole('button',{name:'Accept automated suggestion',exact:true}).count(),0);
    const beforePending=snapshot(),tokens={clarification_id:first.id,clarification_revision:1};
    const currentRequest=beforePending.consultation_requests.find(row=>row.id===primary.id);
    for(const [action,payload] of [
        ['accept',tokens],
        ['review',{...tokens,concern_category_id:currentRequest.concern_category_id,priority:'Normal',review_notes:'Fictional pending review.'}],
        ['reject',{...tokens,reason:'Fictional pending rejection.'}],
        ['propose',{candidate_key:'unavailable',appointment_revision:0,current_appointment_id:0}]
    ]){
        const result=await api(faculty,requestPath('faculty',primary)+'/'+action,payload);
        assert.equal(result.status,200,action);assert.match(result.body,/Wait for the student response or cancel the pending clarification first/,action);
    }
    const ai=await api(faculty,requestPath('faculty',primary)+'/analyze');
    assert.equal(ai.status,409);assert.equal(Object.hasOwn(ai.body,'sentiment'),false);
    for(const status of ['in_progress','resolved','rejected']){
        const result=await api(faculty,'/workflow/cases/'+primary.case_id,{case_status:status,resolution_summary:'Fictional closure reason.',appointment_revision:0,current_appointment_id:0},'PATCH');
        assert.equal(result.status,200);assert.match(result.body,/Wait for the student response or cancel the pending clarification first/);
    }
    unchanged(beforePending,snapshot(),Object.keys(beforePending));
    for(const [page,uri] of [[student,'/student/requests'],[faculty,'/faculty/queue']]){
        assert.equal((await page.goto(base+uri)).status(),200);
        assert.match(await page.locator('body').innerText(),/Awaiting response/i);
        assert.equal((await page.locator('body').innerText()).includes(question),false);
    }
    checks.push('Faculty question preserves parents; pending question blocks review, rejection, AI preview, scheduling and case-status changes');

    await openNotice(student,'student',primary,'Clarification requested');
    assert.equal(await student.locator('#clarification-response').inputValue(),'');
    await student.locator('#clarification-response').fill(answer);
    await capture(student,'student-clarification-reply');
    const beforeReply=snapshot();
    await Promise.all([student.waitForNavigation(),student.locator('#clarification-reply-form button').click()]);
    assert.equal(head(primary).status,'answered');assert.equal(head(primary).revision,2);assert.equal(head(primary).response,answer);
    unchanged(beforeReply,snapshot());
    await openNotice(faculty,'faculty',primary,'Clarification received');
    assert.match(await faculty.locator('#request-clarifications').innerText(),new RegExp('scope and the diagrams'));
    await capture(faculty,'faculty-clarification-response');
    privateBodiesStayScoped(snapshot(),[question,answer]);
    checks.push('Student inbox opens the exact question; real reply form returns a private response and Faculty notice');

    const beforeStale=snapshot();
    const staleReview=await api(faculty,requestPath('faculty',primary)+'/accept',{clarification_id:oldReview.clarification_id,clarification_revision:oldReview.clarification_revision});
    assert.equal(staleReview.status,200);assert.match(staleReview.body,/This clarification changed/);
    const duplicateReply=await api(student,requestPath('student',primary)+'/clarifications/'+first.id+'/reply',{text:'A repeated response must not replace the original.',revision:1});
    assert.equal(duplicateReply.status,200);assert.match(duplicateReply.body,/This clarification changed/);
    unchanged(beforeStale,snapshot(),Object.keys(beforeStale));
    await open(faculty,'faculty',primary);
    await faculty.locator('#concern-review-details summary').click();
    await faculty.locator('#concern-review-category').selectOption(String(state.policy_category_id));
    await faculty.locator('#concern-review-priority').selectOption('Normal');
    await faculty.locator('#concern-review-notes').fill('The clarification identifies a policy exception within this existing academic consultation.');
    await Promise.all([faculty.waitForNavigation(),faculty.locator('#concern-review-form button').click()]);
    const reviewed=snapshot().consultation_requests.find(row=>row.id===primary.id);
    assert.ok(reviewed.reviewed_at);assert.equal(reviewed.concern_category_id,state.policy_category_id);
    assert.equal(reviewed.request_type,'subject');assert.equal(reviewed.assigned_faculty_id,state.users['faculty@consulta.ai'].id);
    assert.equal(head(primary).response,answer);
    for(const [page,role] of [[faculty,'faculty'],[student,'student']]){
        await open(page,role,primary);
        assert.ok((await page.locator('#request-clarifications').innerText()).includes(answer));
        assert.equal(await page.locator('#clarification-ask-form, #clarification-reply-form').count(),0);
    }
    const afterReview=snapshot();
    const lateAsk=await api(faculty,requestPath('faculty',primary)+'/clarifications',{text:'Another question after review must be rejected.',expected_clarification_id:first.id,revision:2});
    assert.equal(lateAsk.status,403);
    unchanged(afterReview,snapshot(),Object.keys(afterReview));
    checks.push('Completed exchange invalidates stale review/reply input; manual policy-category review preserves participant history without allowing new clarification');

    const cancelledQuestion='Do you need help with the presentation length or the required file format?';
    const round=await ask(faculty,cancel,cancelledQuestion);
    await open(student,'student',cancel);
    const staleStudent=await pageFor(student.context());await open(staleStudent,'student',cancel);
    await open(faculty,'faculty',cancel);await faculty.locator('details').filter({has:faculty.locator('#clarification-cancel-form')}).locator('summary').click();
    const reason='The original concern already explains the presentation requirement.';
    await faculty.locator('#clarification-cancel-reason').fill(reason);
    const beforeCancel=snapshot();
    await Promise.all([faculty.waitForNavigation(),faculty.locator('#clarification-cancel-form button').click()]);
    assert.equal(head(cancel).status,'cancelled');assert.equal(head(cancel).cancellation_reason,reason);unchanged(beforeCancel,snapshot());
    const priorNotice=snapshot().system_notifications.find(row=>String(row.delivery_key).startsWith('clarification:'+round.id+':requested:'));
    assert.ok(priorNotice.invalidated_at);
    const staleAskBefore=snapshot();
    const staleAsk=await api(faculty,requestPath('faculty',cancel)+'/clarifications',{text:'A stale question cannot create another round.',expected_clarification_id:0,revision:0});
    assert.equal(staleAsk.status,200);assert.match(staleAsk.body,/This clarification changed/);
    unchanged(staleAskBefore,snapshot(),Object.keys(staleAskBefore));
    const newQuestion='<script>window.clarificationUnsafe=true</script> Which presentation example would help?';
    const next=await ask(faculty,cancel,newQuestion);
    const oldAnswer='OLD_RESPONSE_MUST_NOT_MOVE_TO_ANOTHER_QUESTION';
    await staleStudent.locator('#clarification-response').fill(oldAnswer);
    await Promise.all([staleStudent.waitForNavigation(),staleStudent.locator('#clarification-reply-form button').click()]);
    assert.equal(await staleStudent.locator('#clarification-response').inputValue(),'');
    assert.equal((await staleStudent.locator('body').innerText()).includes(oldAnswer),false);
    assert.equal(await staleStudent.evaluate(()=>window.clarificationUnsafe),undefined);
    assert.equal(head(cancel).id,next.id);assert.equal(head(cancel).response,null);
    await open(student,'student',separate);
    const crossBefore=snapshot();
    const cross=await api(student,requestPath('student',separate)+'/clarifications/'+next.id+'/reply',{text:'A response for the wrong parent must fail.',revision:1});
    assert.equal(cross.status,403);unchanged(crossBefore,snapshot(),Object.keys(crossBefore));
    privateBodiesStayScoped(snapshot(),[cancelledQuestion,reason,newQuestion]);
    checks.push('Reasoned cancellation retains history; next round rejects old forms and cross-request IDs without moving response text; markup is escaped');

    const outsiders=[];
    for(const [email,role] of [['admin@consulta.ai','admin'],['dean@consulta.ai','dean'],['guidance@consulta.ai','guidance-sao'],['faculty2@consulta.ai','faculty']]){
        outsiders.push(await login(email,role));
    }
    const otherStudent=await login('student2@consulta.ai','student');
    // Successful login has its own legitimate audit entry; capture after login.
    const deniedBefore=snapshot();
    for(const outsider of outsiders){
        const response=await outsider.goto(base+requestPath('faculty',cancel));assert.equal(response.status(),403);
        assert.equal((await outsider.locator('body').innerText()).includes(newQuestion),false);
        await outsider.goto(base+'/profile');
        const denied=await api(outsider,requestPath('faculty',cancel)+'/clarifications',{text:'An unrelated person cannot ask a private question.',expected_clarification_id:next.id,revision:1});
        assert.equal(denied.status,403);
    }
    assert.equal((await otherStudent.goto(base+requestPath('student',cancel))).status(),403);
    await otherStudent.goto(base+'/profile');
    const wrongReply=await api(otherStudent,requestPath('student',cancel)+'/clarifications/'+next.id+'/reply',{text:'Another student cannot answer this question.',revision:1});
    assert.equal(wrongReply.status,403);
    const guest=await pageFor();await guest.goto(base+requestPath('student',cancel));assert.match(guest.url(),/\/login$/);
    unchanged(deniedBefore,snapshot(),Object.keys(deniedBefore));
    checks.push('Guest, unrelated Student/Faculty, Administrator, Dean and Guidance accounts cannot read or mutate private clarification');

    await open(faculty,'faculty',separate);const invalidBefore=snapshot();
    const malformed=await api(faculty,requestPath('faculty',separate)+'/clarifications',{text:{unexpected:'object'},expected_clarification_id:0,revision:0});
    assert.equal(malformed.status,200);assert.match(malformed.body,/must be a string/);
    const oversize=await api(faculty,requestPath('faculty',separate)+'/clarifications',{text:'X'.repeat(3001),expected_clarification_id:0,revision:0});
    assert.equal(oversize.status,200);assert.match(oversize.body,/greater than 2000/);
    const injected=await api(faculty,requestPath('faculty',separate)+'/clarifications',{text:'A forged recipient field must not be accepted.',expected_clarification_id:0,revision:0,student_id:state.users['student2@consulta.ai'].id});
    assert.equal(injected.status,200);assert.match(injected.body,/only the displayed clarification fields/);
    unchanged(invalidBefore,snapshot(),Object.keys(invalidBefore));
    checks.push('Malformed, oversized and extra-field payloads fail safely without partial records');

    await student.setViewportSize({width:390,height:844});await open(student,'student',cancel);
    await student.locator('#clarification-response').focus();assert.equal(await student.locator('#clarification-response').evaluate(el=>document.activeElement===el),true);
    await student.keyboard.press('Tab');assert.equal(await student.locator('#clarification-reply-form button').evaluate(el=>document.activeElement===el),true);
    assert.equal(await student.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
    await student.screenshot({path:path.join(output,'student-clarification-mobile.png'),fullPage:true});screenshots.push('student-clarification-mobile.png');
    await faculty.setViewportSize({width:390,height:844});await open(faculty,'faculty',cancel);
    assert.equal(await faculty.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
    await faculty.screenshot({path:path.join(output,'faculty-clarification-mobile.png'),fullPage:true});screenshots.push('faculty-clarification-mobile.png');
    checks.push('Student reply keyboard flow and both participant pages fit a390px mobile viewport');
    const final=snapshot();privateBodiesStayScoped(final,[question,answer,cancelledQuestion,reason,newQuestion]);
    assert.equal(final.request_clarifications.length,3);
    assert.deepEqual(errors,[]);assert.deepEqual(external,[]);assert.deepEqual(serverFailures,[]);
    await writeFile(path.join(output,'final-records.json'),JSON.stringify(final,null,2));
    await writeFile(path.join(output,'browser-results.json'),JSON.stringify({passed:true,base,checks,screenshots,errors,external,serverFailures,fictional_only:true},null,2));
    console.log(JSON.stringify({passed:true,groups:checks.length,screenshots:screenshots.length,errors:0,external:0,serverFailures:0}));
}catch(error){
    await writeFile(path.join(output,'browser-results.json'),JSON.stringify({passed:false,checks,screenshots,error:String(error),stack:error.stack,errors,external,serverFailures},null,2));
    throw error;
}finally{
    for(const context of contexts)await context.close();await browser.close();
}
