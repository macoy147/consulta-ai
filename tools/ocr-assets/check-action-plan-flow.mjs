import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base=process.env.PAGE_TOUR_BASE_URL, output=process.env.PAGE_TOUR_OUTPUT;
if(base!=='http://127.0.0.1:8368'||process.env.PAGE_TOUR_ISOLATED!=='true'||!output) throw new Error('Use the separate fictional action-plan fixture.');
await mkdir(output,{recursive:true});
const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
const errors=[], failures=[], external=[], checks=[];
const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
async function login(role){
    const context=await browser.newContext({viewport:{width:1440,height:1000},reducedMotion:'reduce'});
    await context.route('**/*',route=>{
        const url=new URL(route.request().url());
        if(['http:','https:'].includes(url.protocol)&&url.origin!==base){external.push(url.href);return route.abort();}
        return route.continue();
    });
    const page=await context.newPage();
    page.on('pageerror',error=>errors.push(error.message));
    page.on('response',response=>{if(response.status()>=400)failures.push([response.status(),response.url()]);});
    page.on('dialog',dialog=>dialog.accept());
    await page.goto(base+'/login');
    await page.locator('[name=email]').fill(role+'@consulta.ai');
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL('**/dashboard'),page.getByRole('button',{name:'Sign in',exact:true}).click()]);
    return page;
}
async function submit(page,button){await Promise.all([page.waitForNavigation({waitUntil:'networkidle'}),button.click()]);}
async function casePage(page,role,id=2){await page.goto(`${base}/${role}/cases/${id}`,{waitUntil:'networkidle'});}
async function shot(page,name){
    await page.screenshot({path:path.join(output,name+'-desktop.png'),fullPage:true,animations:'disabled'});
    await page.setViewportSize({width:390,height:844});
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),name+' mobile width');
    await page.screenshot({path:path.join(output,name+'-mobile.png'),fullPage:true,animations:'disabled'});
    await page.setViewportSize({width:1440,height:1000});
}
async function taskOutcome(page,planId,index,status,result){
    const task=page.locator(`[data-plan-id="${planId}"] [data-plan-task-id]`).nth(index);
    await task.locator('summary').click();
    await task.locator('[name=status]').selectOption(status);
    await task.locator('[name=private_result]').fill(result);
    await submit(page,task.getByRole('button',{name:'Save task outcome',exact:true}));
}
try{
    const faculty=await login('faculty'), student=await login('student'), dean=await login('dean'), guidance=await login('guidance'), admin=await login('admin');
    await casePage(guidance,'guidance-sao',1);
    assert.equal(await guidance.locator('#action-plans').count(),0);
    assert.ok(!(await guidance.locator('main').innerText()).includes('Project preparation'));
    checks.push('limited referral cannot view originating case plans');
    await casePage(faculty,'faculty');
    await faculty.locator('summary').filter({hasText:'New action plan'}).click();
    await faculty.locator('#action-plan-title').fill('DraftBrowserPrivatePlan');
    await faculty.locator('#new-plan-text-0').fill('Review the outline with the assigned instructor.');
    await faculty.locator('#new-plan-due_on-0').fill(today);
    await faculty.getByRole('button',{name:'Add task',exact:true}).click();
    assert.equal(await faculty.locator('#action-plan-new-tasks fieldset').count(),2);
    await faculty.locator('#new-plan-text-1').fill('Prepare a revised summary of the project scope.');
    await faculty.locator('#new-plan-due_on-1').fill(today);
    await faculty.getByRole('button',{name:'Add task',exact:true}).click();
    await faculty.locator('#action-plan-new-tasks fieldset').last().getByRole('button',{name:'Remove task',exact:true}).click();
    assert.equal(await faculty.locator('#action-plan-new-tasks fieldset').count(),2);
    await shot(faculty,'action-plan-draft-form');
    await submit(faculty,faculty.getByRole('button',{name:'Save action plan draft',exact:true}));
    const planId=await faculty.locator('.action-plan').first().getAttribute('data-plan-id');
    assert.ok((await faculty.locator('#action-plans').innerText()).includes('Staff-only draft'));
    await casePage(student,'student');
    assert.ok(!(await student.content()).includes('DraftBrowserPrivatePlan'));
    await student.goto(base+'/student/notifications');
    assert.ok(!(await student.locator('main').innerText()).includes('DraftBrowserPrivatePlan'));
    checks.push('two-task draft stays private; task add/remove works');

    await faculty.locator('#case-status').selectOption('closed');
    await faculty.locator('#case-resolution').fill('Draft plan must be addressed before case closure.');
    await submit(faculty,faculty.getByRole('button',{name:'Update case',exact:true}));
    assert.ok((await faculty.locator('body').innerText()).includes('Complete or cancel outstanding action plans'));
    checks.push('unfinished draft blocks case closure');

    await faculty.locator('summary').filter({hasText:'Edit draft'}).click();
    await faculty.locator(`#plan-title-${planId}`).fill('Outline review plan');
    await faculty.locator(`#action-plans textarea[name="items[0][text]"]`).fill('Review the revised outline with the assigned instructor.');
    await submit(faculty,faculty.getByRole('button',{name:'Save draft changes',exact:true}));
    assert.ok((await faculty.locator('#action-plans').innerText()).includes('Review the revised outline'));
    await submit(faculty,faculty.getByRole('button',{name:'Publish to student',exact:true}));
    await casePage(student,'student');
    assert.ok((await student.locator('#action-plans').innerText()).includes('Outline review plan'));
    assert.equal(await student.getByRole('button',{name:'Acknowledge plan',exact:true}).count(),1);
    assert.equal(await student.getByRole('button',{name:'Publish to student',exact:true}).count(),0);
    await shot(student,'action-plan-published-student');
    await student.goto(base+'/student/notifications');
    assert.ok((await student.locator('main').innerText()).includes('Action plan published'));
    assert.ok(!(await student.locator('main').innerText()).includes('Outline review plan'));
    await casePage(student,'student'); // Keep this acknowledgment page open while staff changes progress.
    await taskOutcome(faculty,planId,0,'completed','BrowserPrivateResultMarker: verified in a confidential staff discussion.');
    await submit(student,student.getByRole('button',{name:'Acknowledge plan',exact:true}));
    assert.ok((await student.locator('body').innerText()).includes('This action plan has changed'));
    assert.ok(!(await student.content()).includes('BrowserPrivateResultMarker'));
    await submit(student,student.getByRole('button',{name:'Acknowledge plan',exact:true}));
    assert.equal(await student.getByRole('button',{name:'Acknowledge plan',exact:true}).count(),0);
    assert.ok((await student.locator('#action-plans').innerText()).includes('Acknowledged'));
    checks.push('draft correction, publish, generic notice, stale acknowledgment rejection and refreshed acknowledgment');

    await faculty.goto(base+'/faculty/notifications');
    assert.ok((await faculty.locator('main').innerText()).includes('Action plan acknowledged'));
    await casePage(faculty,'faculty');
    await faculty.locator('#case-status').selectOption('closed');
    await faculty.locator('#case-resolution').fill('One task remains and must prevent closure.');
    await submit(faculty,faculty.getByRole('button',{name:'Update case',exact:true}));
    assert.ok((await faculty.locator('body').innerText()).includes('Complete or cancel outstanding action plans'));
    await student.goto(base+'/student/appointments');
    await student.locator('summary').filter({hasText:'Cancel appointment'}).click();
    await student.locator('[id^=cancel-reason-]').fill('Unable to attend; retain my outstanding action plan.');
    await submit(student,student.getByRole('button',{name:'Cancel appointment',exact:true}));
    await casePage(student,'student');
    assert.ok((await student.locator('.page-heading').innerText()).includes('In Progress'));
    assert.ok((await student.locator('#action-plans').innerText()).includes('Published'));
    checks.push('published plan blocks closure; appointment cancellation preserves open case and tasks');

    await casePage(faculty,'faculty');
    await taskOutcome(faculty,planId,1,'cancelled','BrowserPrivateCancelMarker: replaced following a private staff review.');
    assert.ok((await faculty.locator(`[data-plan-id="${planId}"]`).innerText()).includes('Finished'));
    await shot(faculty,'action-plan-finished-staff');
    await casePage(student,'student');
    assert.ok((await student.locator('#action-plans').innerText()).includes('Finished'));
    assert.ok((await student.locator('#action-plans').innerText()).includes('Acknowledged'));
    assert.ok(!(await student.content()).includes('BrowserPrivate'));
    checks.push('terminal tasks finish plan, preserve acknowledgment and keep staff results private');

    await casePage(dean,'dean');
    await dean.locator('summary').filter({hasText:'New action plan'}).click();
    await dean.locator('#action-plan-title').fill('Supplementary reading plan');
    await dean.locator('#new-plan-text-0').fill('Read the agreed preparation material before follow-up.');
    await dean.locator('#new-plan-due_on-0').fill(today);
    await submit(dean,dean.getByRole('button',{name:'Save action plan draft',exact:true}));
    const secondId=await dean.locator('.action-plan').first().getAttribute('data-plan-id');
    await submit(dean,dean.getByRole('button',{name:'Publish to student',exact:true}));
    await casePage(student,'student');
    await submit(student,student.getByRole('button',{name:'Acknowledge plan',exact:true}));
    await dean.goto(base+'/dean/notifications');
    assert.ok((await dean.locator('main').innerText()).includes('Action plan acknowledged'));
    await faculty.goto(base+'/faculty/notifications');
    assert.ok((await faculty.locator('main').innerText()).includes('Action plan published'));
    await casePage(dean,'dean');
    const retirement=dean.locator(`[data-plan-id="${secondId}"]`);
    await retirement.locator('summary').filter({hasText:'Cancel plan'}).click();
    await retirement.locator('[name=private_reason]').fill('BrowserPrivateRetireMarker: supplementary plan no longer needed.');
    await submit(dean,retirement.getByRole('button',{name:'Cancel plan',exact:true}));
    await casePage(student,'student');
    assert.ok((await student.locator(`[data-plan-id="${secondId}"]`).innerText()).includes('Cancelled'));
    assert.ok(!(await student.content()).includes('BrowserPrivate'));
    checks.push('Dean plan creation, acknowledgment notices to creator/current owner, cancellation retains published history');

    await casePage(faculty,'faculty');
    await faculty.locator('#case-status').selectOption('closed');
    await faculty.locator('#case-resolution').fill('Plan outcomes reviewed; no outstanding follow-up tasks.');
    await submit(faculty,faculty.getByRole('button',{name:'Update case',exact:true}));
    assert.ok((await faculty.locator('.page-heading').innerText()).includes('Closed'));
    assert.equal(await faculty.getByRole('button',{name:'Publish to student',exact:true}).count(),0);
    await casePage(student,'student');
    assert.equal(await student.locator('.action-plan').count(),2);
    await shot(student,'action-plan-closed-history');
    checks.push('case closes only after outstanding plans are finished; history retained');

    await admin.goto(base+'/admin/audit-logs?action=case.action_plan_published');
    const auditText=await admin.locator('main').innerText();
    assert.ok(!auditText.includes('BrowserPrivate')&&!auditText.includes('Outline review plan'));
    // Filter value is verified from rendered options instead of treating empty results as evidence.
    const actionValue=await admin.locator('select[name=action] option').evaluateAll(options=>options.find(option=>option.value.endsWith('action_plan_published'))?.value);
    assert.ok(actionValue);
    await admin.goto(base+'/admin/audit-logs?action='+encodeURIComponent(actionValue));
    assert.equal(await admin.locator('tbody tr').count(),3);
    checks.push('publication audits contain metadata only');
    assert.deepEqual(errors,[]);assert.deepEqual(failures,[]);assert.deepEqual(external,[]);
    const result={checks,planId,secondId,errors,failures,external};
    await writeFile(path.join(output,'action-plan-results.json'),JSON.stringify(result,null,2));
    console.log(JSON.stringify(result));
}catch(error){
    await writeFile(path.join(output,'action-plan-failure.json'),JSON.stringify({message:error.message,stack:error.stack,checks,errors,failures,external},null,2));
    throw error;
}finally{await browser.close();}
