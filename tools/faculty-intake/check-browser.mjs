import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const directory=path.dirname(fileURLToPath(import.meta.url)),fixture=path.resolve(directory,'../../../../../../.tmp/faculty-intake-20260924/browser/fixture');
const app=path.resolve(directory,'../..');
const base='http://127.0.0.1:8381',php='C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
assert.equal(process.env.FACULTY_INTAKE_E2E_DISPOSABLE,'1');
assert.equal(await realpath(process.env.FACULTY_INTAKE_E2E_FIXTURE || ''),await realpath(fixture));
assert.equal(process.env.APP_URL,base);assert.equal(process.env.SESSION_COOKIE,'consulta_faculty_intake_fixture_8381');
const state=JSON.parse(await readFile(path.join(fixture,'fixture-state.json'),'utf8'));
assert.equal(state.fixture_only,true);assert.equal(state.port,8381);
const output=path.join(fixture,'results');await mkdir(output,{recursive:true});
const snapshot=()=>JSON.parse(execFileSync(php,[path.join(directory,'prepare-browser.php'),'state'],{cwd:app,env:process.env,encoding:'utf8',windowsHide:true}));
const initial=snapshot(),sourceCorrection=process.argv.includes('--source-correction');
if(!sourceCorrection)assert.equal(initial.consultation_requests.filter(row=>row.initiation_source!==null).length,0,'Use the fresh fictional090 fixture.');
else assert.equal(JSON.parse(await readFile(path.join(output,'result.json'),'utf8')).passed,true,'A complete initial acceptance result is required.');
const errors=[],external=[],serverFailures=[],checks=[],screenshots=[],contexts=[],rateLimitRetries=[];
const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
async function pageFor(){
    const context=await browser.newContext({viewport:{width:1440,height:1100}});contexts.push(context);
    await context.route('**/*',route=>{
        const url=new URL(route.request().url());
        if(['http:','https:'].includes(url.protocol) && url.origin!==base){external.push(url.origin);return route.abort();}
        return route.continue();
    });
    const page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));
    page.on('response',response=>{if(response.status()>=500)serverFailures.push({status:response.status(),path:new URL(response.url()).pathname});});
    page.on('dialog',dialog=>dialog.accept());return page;
}
async function login(email,role){
    const page=await pageFor();await page.goto(base+'/login');await page.locator('[name=email]').fill(email);
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL(base+'/'+role+'/dashboard'),page.locator('button[type=submit]').click()]);return page;
}
async function api(page,uri,data){
    return page.evaluate(async({uri,data})=>{
        const response=await fetch(uri,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json',
            'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]')?.content || ''},body:JSON.stringify(data)});
        const raw=await response.text();let body;try{body=JSON.parse(raw);}catch{body=raw;}
        return {status:response.status,body,url:response.url};
    },{uri:base+uri,data});
}
async function capture(page,name){
    await page.evaluate(()=>window.scrollTo(0,0));await page.screenshot({path:path.join(output,name+'.png'),fullPage:true});screenshots.push(name+'.png');
}
async function navigation(page,button){const [response]=await Promise.all([page.waitForNavigation(),button.click()]);return response;}
const record=id=>snapshot().consultation_requests.find(row=>row.id===id);
const newId=page=>Number(new URL(page.url()).pathname.match(/\/requests\/(\d+)$/)?.[1]);
const itemUrl='/faculty/requests/selection?'+new URLSearchParams({student_id:state.student_id,context:'class',study_load_item_id:state.item_id});
const unchanged=(before,after)=>assert.deepEqual(after,before,'Unexpected consultation/history/notice/audit writes');
async function select(page,context='class'){
    const response=await page.goto(base+'/faculty/requests/create');assert.equal(response.status(),200);
    assert.match(response.headers()['cache-control'],/no-store/);
    await page.locator('[name=context]').selectOption(context);
    if(context==='class')await page.locator('[name=class_offering_id]').selectOption(String(state.class_id));
    await page.locator('[name=search]').fill(state.student_name);
    await navigation(page,page.getByRole('button',{name:'Find eligible students',exact:true}));
    const row=page.locator('tbody tr').filter({hasText:state.student_name});assert.equal(await row.count(),1);
    const selectedResponse=await navigation(page,row.getByRole('link',{name:'Select '+state.student_name,exact:true}));
    assert.match(selectedResponse.headers()['cache-control'],/no-store/);
    assert.equal(await page.locator('#faculty-intake-form').count(),1);
    assert.equal(await page.locator('[name=student_id]').inputValue(),String(state.student_id));
}
async function initiate(page,title,description){
    await page.locator('[name=concern_title]').fill(title);await page.locator('[name=concern_description]').fill(description);
    await page.locator('[name=student_visibility_acknowledgment]').check();
    await navigation(page,page.locator('#faculty-intake-form button'));const id=newId(page);assert.ok(id);return id;
}
try{
    if(sourceCorrection){
        const faculty=await login('faculty@consulta.ai','faculty'),adviser=await login('faculty2@consulta.ai','faculty'),student=await login('student@consulta.ai','student');
        const ids=[];
        for(const [page,context] of [[faculty,'class'],[adviser,'advising']]){
            await select(page,context);
            const id=await initiate(page,'Capstone requirement discussion','Please review the project requirement and database diagrams for the current course.');ids.push(id);
            const created=record(id),assessment=snapshot().ai_assessments.find(row=>row.consultation_request_id===id);
            assert.equal(created.request_type,context==='class'?'subject':'advising');
            assert.match(assessment.explanation,/Category and priority were suggested from the Faculty concern/);
            assert.match(assessment.explanation,/Request type follows the selected academic context/);
            assert.match(assessment.explanation,/Matched terms: project, requirement/);
            assert.equal(assessment.explanation.includes('Request type and category were generated'),false);
            await student.goto(base+`/student/requests/${id}`);
            assert.match(await student.locator('body').innerText(),/Category and priority were suggested from the Faculty concern/);
            if(context==='class')await capture(student,'student-faculty-origin-request-final');
        }
        const id=ids[0];await faculty.goto(base+`/faculty/requests/${id}`);const before=snapshot();
        const responsePromise=faculty.waitForResponse(response=>response.url()===base+`/faculty/requests/${id}/analyze`,{timeout:240000});
        await faculty.locator('#concern-ai-analyze').click();const response=await responsePromise;assert.equal(response.status(),200);
        const actual=await response.json();assert.equal(actual.input_source,'faculty');assert.equal(actual.sentiment,null);
        assert.equal(actual.priority.factors.some(factor=>/sentiment/i.test(factor)),false);
        await faculty.waitForFunction(()=>document.getElementById('concern-ai-review').getAttribute('aria-busy')==='false');
        assert.equal(await faculty.locator('#concern-ai-sentiment-field').isVisible(),false);unchanged(before,snapshot());
        await capture(faculty,'faculty-origin-model-review-final');
        await writeFile(path.join(output,'actual-faculty-inference-final.json'),JSON.stringify(actual,null,2));
        const final=snapshot();
        for(const table of ['consultation_requests','consultation_cases','appointments','ai_assessments','request_clarifications','case_events']){
            const oldIds=new Set(initial[table].map(row=>row.id));assert.deepEqual(final[table].filter(row=>oldIds.has(row.id)),initial[table],'Existing '+table+' changed.');
        }
        assert.deepEqual(errors,[]);assert.deepEqual(external,[]);assert.deepEqual(serverFailures,[]);
        const result={passed:true,groups:2,checks:['Current class and adviser explanations match actual source/context while retaining matched terms','Actual local Faculty model preview remains sentiment-free; existing accepted workflow records preserved'],screenshots,requests:ids,no_store_identity_pages:true,actual_local_model_preview:true,browser_errors:0,external_requests:0,server_failures:0};
        await writeFile(path.join(output,'source-correction-result.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result));
    }else{
    const faculty=await login('faculty@consulta.ai','faculty'),adviser=await login('faculty2@consulta.ai','faculty');
    const student=await login('student@consulta.ai','student'),otherStudent=await login('student2@consulta.ai','student');
    const admin=await login('admin@consulta.ai','admin');
    const beforeDirectory=snapshot();
    await faculty.goto(base+'/faculty/queue');await navigation(faculty,faculty.getByRole('link',{name:'Initiate consultation',exact:true}));
    assert.equal(await faculty.locator('tbody tr').count(),0,'Initial page must not list a global directory.');
    await faculty.locator('[name=class_offering_id]').selectOption(String(state.class_id));
    await faculty.locator('[name=search]').fill(state.outsider_name);
    await navigation(faculty,faculty.getByRole('button',{name:'Find eligible students',exact:true}));
    assert.match(await faculty.locator('tbody').innerText(),/No eligible students found/);
    assert.equal(await faculty.locator('tbody a').count(),0);
    assert.equal((await adviser.goto(base+itemUrl)).status(),403);
    assert.equal((await otherStudent.goto(base+'/faculty/requests/create')).status(),403);
    assert.equal((await admin.goto(base+'/faculty/requests/create')).status(),403);
    unchanged(beforeDirectory,snapshot());checks.push('Current class directory is scoped before identity display; unrelated Faculty and other roles cannot access intake');

    await select(faculty);await capture(faculty,'faculty-initiate-selected-student');
    const invalid=await faculty.locator('#faculty-intake-form').evaluate(form=>Object.fromEntries(new FormData(form)));
    invalid.concern_title='Fictional form recovery';invalid.concern_description='Please review the fictional course learning objectives together.';
    const beforeInvalid=snapshot();
    delete invalid._token;
    const missingAck=await api(faculty,'/faculty/requests',invalid);assert.equal(missingAck.status,200);assert.match(missingAck.body,/student visibility acknowledgment/i);
    const forged=await api(faculty,'/faculty/requests',{...invalid,student_visibility_acknowledgment:1,initiation_source:'student',initiated_by:state.student_id});
    assert.equal(forged.status,200);assert.match(forged.body,/Submit only the displayed consultation fields/);
    const stale=await api(faculty,'/faculty/requests',{...invalid,student_visibility_acknowledgment:1,context_version:'0'.repeat(64)});
    assert.equal(stale.status,200);assert.match(stale.body,/academic assignment changed/i);
    unchanged(beforeInvalid,snapshot());checks.push('Visibility attestation, server-owned origin and stale context are enforced without partial writes');

    await select(faculty);
    const title='Capstone database design consultation',description='Please discuss the database design requirements and project diagrams for your capstone course.';
    const classId=await initiate(faculty,title,description);const created=record(classId);
    assert.equal(created.initiation_source,'faculty');assert.equal(created.initiated_by,state.faculty_id);assert.equal(created.student_id,state.student_id);
    assert.equal(created.assigned_faculty_id,state.faculty_id);assert.equal(created.request_type,'subject');assert.equal(created.request_status,'submitted');assert.equal(created.reviewed_at,null);
    assert.match(await faculty.locator('body').innerText(),/Initiated by Faculty/);assert.match(await faculty.locator('body').innerText(),/Faculty concern/);
    assert.equal(await faculty.locator('form[action$="/propose"]').count(),0);
    const beforeProposal=snapshot();const early=await api(faculty,`/faculty/requests/${classId}/propose`,{candidate_key:'unreviewed',appointment_revision:0,current_appointment_id:0});
    assert.equal(early.status,422);unchanged(beforeProposal,snapshot());
    await student.goto(base+`/student/requests/${classId}`);assert.ok((await student.locator('body').innerText()).includes(description));
    assert.match(await student.locator('body').innerText(),/Initiated by Faculty/);assert.ok((await student.locator('body').innerText()).includes(state.faculty_name));
    assert.equal(await student.locator('form[action$="/accept"]').count(),0);await capture(student,'student-faculty-origin-request');
    assert.equal((await otherStudent.goto(base+`/student/requests/${classId}`)).status(),403);
    assert.equal((await adviser.goto(base+`/faculty/requests/${classId}`)).status(),403);
    checks.push('Actual Faculty submission records the author and is visible only to its Student/assigned Faculty, remaining unreviewed before proposal');

    await faculty.goto(base+`/faculty/requests/${classId}`);
    await faculty.locator('#clarification-question').fill('Which database diagram would you like us to review first?');
    await navigation(faculty,faculty.locator('#clarification-ask-form button'));
    const pending=snapshot().decoded_rounds.find(row=>row.request_id===classId);assert.equal(pending.status,'awaiting_response');
    assert.equal(await faculty.locator('#concern-ai-review').count(),0);const beforePending=snapshot();
    const blockedAI=await api(faculty,`/faculty/requests/${classId}/analyze`,{});assert.equal(blockedAI.status,409);
    const blockedReview=await api(faculty,`/faculty/requests/${classId}/accept`,{clarification_id:pending.id,clarification_revision:1});
    assert.ok([200,422].includes(blockedReview.status));assert.match(JSON.stringify(blockedReview.body),/Wait for the student response or cancel the pending clarification first/);
    unchanged(beforePending,snapshot());
    await student.goto(base+`/student/requests/${classId}`);await student.locator('#clarification-response').fill('I would like to start with the entity relationship diagram.');
    await navigation(student,student.locator('#clarification-reply-form button'));assert.equal(snapshot().decoded_rounds.find(row=>row.id===pending.id).status,'answered');
    checks.push('Faculty-origin request supports the actual private clarification exchange and preserves pending review/AI gates');

    await faculty.goto(base+`/faculty/requests/${classId}`);const beforeAI=snapshot();
    let actual;
    for(let attempt=0;attempt<3;attempt++){
        const analysis=faculty.waitForResponse(response=>response.url()===base+`/faculty/requests/${classId}/analyze`,{timeout:240000});
        await faculty.locator('#concern-ai-analyze').click();const response=await analysis;
        const raw=await response.text();let body;try{body=JSON.parse(raw);}catch{body={message:'Non-JSON HTTP '+response.status()};}
        if(response.status()===429 && attempt<2){
            const seconds=Number(response.headers()['retry-after'] || 60);assert.ok(seconds>=0 && seconds<=60);
            rateLimitRetries.push({status:429,retry_after:seconds,message:body.message});
            console.log(JSON.stringify({phase:'AI cooldown',retry_after:seconds,message:body.message}));
            await faculty.waitForTimeout((seconds+1)*1000);continue;
        }
        assert.equal(response.status(),200,JSON.stringify(body));actual=body;break;
    }
    assert.equal(actual.input_source,'faculty');assert.equal(actual.sentiment,null);
    assert.equal(actual.review_required,true);assert.equal(typeof actual.models.classification.id,'string');assert.equal(typeof actual.models.classification.revision,'string');
    assert.equal(actual.priority.factors.some(factor=>/sentiment/i.test(factor)),false);
    await faculty.waitForFunction(()=>document.getElementById('concern-ai-review').getAttribute('aria-busy')==='false');
    assert.equal(await faculty.locator('#concern-ai-sentiment-field').isVisible(),false);assert.equal(await faculty.locator('#concern-ai-source').textContent(),'Faculty-authored concern');
    unchanged(beforeAI,snapshot());await writeFile(path.join(output,'actual-faculty-inference.json'),JSON.stringify(actual,null,2));
    await capture(faculty,'faculty-origin-model-review');checks.push('Real local concern models produce a review-only Faculty-source preview with no Student sentiment or sentiment priority factor');

    await navigation(faculty,faculty.getByRole('button',{name:'Accept automated suggestion',exact:true}));
    assert.ok(record(classId).reviewed_at);assert.equal(record(classId).request_status,'faculty_review');
    const proposal=faculty.locator('form[action$="/propose"]');assert.ok(await proposal.locator('[name=candidate_key]').count());
    await navigation(faculty,proposal.locator('button'));
    const caseRow=snapshot().consultation_cases.find(row=>row.consultation_request_id===classId);
    let appointment=snapshot().appointments.find(row=>row.consultation_case_id===caseRow.id);assert.equal(appointment.status,'pending_student_confirmation');
    assert.equal(appointment.student_confirmed_at,null);
    await student.goto(base+'/student/appointments');const confirm=student.locator(`form[action$="/appointments/${appointment.id}/confirm"]`);
    assert.equal(await confirm.count(),1);await navigation(student,confirm.locator('button'));
    appointment=snapshot().appointments.find(row=>row.id===appointment.id);assert.equal(appointment.status,'confirmed');assert.ok(appointment.student_confirmed_at);
    checks.push('Actual Faculty review and conflict-free proposal still require the Student confirmation form');

    await select(adviser,'advising');const adviserId=await initiate(adviser,'Academic progress discussion','Please discuss your academic goals and the study plan for the current semester.');
    const advising=record(adviserId);assert.equal(advising.request_type,'advising');assert.equal(advising.assigned_faculty_id,state.adviser_id);
    assert.equal(advising.initiated_by,state.adviser_id);assert.equal(advising.study_load_item_id,null);assert.equal(advising.reviewed_at,null);
    await student.goto(base+`/student/requests/${adviserId}`);assert.match(await student.locator('body').innerText(),/Initiated by Faculty/);assert.ok((await student.locator('body').innerText()).includes(state.adviser_name));
    checks.push('Explicit current adviser can initiate a distinct self-owned advising request without gaining access to the other Faculty case');

    await student.goto(base+'/student/requests/create');await student.locator('[name=study_load_item_id]').selectOption(String(state.item_id));
    await student.locator('[name=concern_title]').fill('Student course diagram question');await student.locator('[name=concern_description]').fill('I need help understanding the data flow diagram required for the course project.');
    await student.locator('[name=privacy_acknowledgment]').check();await navigation(student,student.locator('#request-form button'));
    const studentId=newId(student);assert.ok(studentId);assert.equal(record(studentId).initiation_source,'student');assert.equal(record(studentId).initiated_by,state.student_id);
    assert.match(await student.locator('body').innerText(),/Submitted by Student/);checks.push('Existing Student form retains its own source and author semantics');

    await faculty.setViewportSize({width:390,height:844});await select(faculty);
    assert.ok(await faculty.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+3));await capture(faculty,'faculty-intake-mobile');
    await faculty.goto(base+'/faculty/requests/create');assert.ok(await faculty.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+3));
    checks.push('Faculty create and selected-student form remain usable without horizontal overflow on mobile');

    const final=snapshot();assert.equal(final.consultation_requests.length,initial.consultation_requests.length+3);
    for(const id of [classId,adviserId,studentId]){
        const item=final.consultation_requests.find(row=>row.id===id),audit=final.audit_logs.find(row=>row.action==='request.created' && Number(row.subject_id)===id);
        assert.ok(audit);assert.equal(audit.actor_user_id,item.initiated_by);
    }
    assert.deepEqual(errors,[]);assert.deepEqual(external,[]);assert.deepEqual(serverFailures,[]);
    const result={passed:true,groups:checks.length,checks,screenshots,faculty_requests:[classId,adviserId],student_request:studentId,actual_local_model_preview:true,
        private_fixture_only:true,no_store_identity_pages:true,rate_limit_retries:rateLimitRetries,browser_errors:0,external_requests:0,server_failures:0};
    await writeFile(path.join(output,'result.json'),JSON.stringify(result,null,2));console.log(JSON.stringify(result));
    }
}finally{for(const context of contexts)await context.close();await browser.close();}
