import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';


const directory = path.dirname(fileURLToPath(import.meta.url));
const app = path.resolve(directory, '../..');
const { chromium } = await import(pathToFileURL(path.join(app, 'tools/ocr-assets/node_modules/playwright/index.mjs')).href);
const fixture = path.resolve(directory, '../../../../../../.tmp/faculty-import-acceptance-20260924/browser');
const base = 'http://127.0.0.1:8380', importPath = '/admin/academic-routing/teaching-load-import';
assert.equal(process.env.FACULTY_IMPORT_E2E_DISPOSABLE, '1');
assert.equal(await realpath(process.env.FACULTY_IMPORT_E2E_FIXTURE || ''), await realpath(fixture));
assert.equal(process.env.APP_URL, base);
assert.equal(process.env.SESSION_COOKIE, 'consulta_faculty_import_fixture_8380');
const state = JSON.parse(await readFile(path.join(fixture, 'fixture-state.json'), 'utf8'));
const expected = JSON.parse(await readFile(path.join(fixture, 'expected.json'), 'utf8'));
const output = path.join(fixture, 'results'); await mkdir(output, { recursive: true });
const php = process.env.FACULTY_IMPORT_E2E_PHP || 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
const readFixture = () => JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), 'state'], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true }));
const fixtureAction = (mode, ...args) => JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), mode, ...args], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true }));
const academicSnapshot = () => {
    const snapshot = readFixture();
    snapshot.audit_logs = snapshot.audit_logs.filter(row => !row.action.startsWith('account.'));
    return snapshot;
};
const initial = academicSnapshot();
assert.equal(initial.faculty_assignments.some(row => row.verified_schedule_revision !== null), false, 'Use a fresh guarded fixture.');
const results = [], errors = [], external = [], serverFailures = [], screenshots = [], contexts = [], recognition = [], requests = [];
const browser = await chromium.launch({ executablePath: process.env.FACULTY_IMPORT_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
async function pageFor(context = null) {
    if (!context) {
        context = await browser.newContext({ viewport: { width: 1440, height: 1100 } }); contexts.push(context);
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.origin); return route.abort(); }
            return route.continue();
        });
    }
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => { if (response.status() >= 500) serverFailures.push({ status: response.status(), path: new URL(response.url()).pathname }); });
    page.on('request', request => {
        if (request.method() !== 'GET') requests.push({ path: new URL(request.url()).pathname, method: request.method(), contentType: request.headers()['content-type'] || '' });
    });
    page.on('dialog', dialog => dialog.accept());
    return page;
}
async function submit(page, button) { const [response] = await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), button.click()]); return response; }
async function login(page, email) {
    await page.goto(base + '/login'); await page.locator('#email').fill(email); await page.locator('#password').fill('password123');
    await submit(page, page.getByRole('button', { name: 'Sign in', exact: true })); assert.match(page.url(), /\/dashboard$/);
}
async function open(page, url) { const response = await page.goto(base + url); assert.equal(response.status(), 200, url); }
function unchanged(snapshot, label = 'Rejected/read-only operation') { assert.deepEqual(academicSnapshot(), snapshot, label + ' changed academic records.'); }
async function jsonPost(page, suffix, body) {
    return page.evaluate(async ({ suffix, body, importPath }) => {
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const response = await fetch(importPath + suffix, { method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) });
        const json = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
        return { status: response.status, json, redirected: response.redirected };
    }, { suffix, body, importPath });
}
async function capture(page, name, mobile = false, target = null) {
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: path.join(output, name + '.png'), fullPage: true }); screenshots.push(name + '.png');
    if (!mobile) {
        if (target) await page.locator(target).scrollIntoViewIfNeeded();
        await page.screenshot({ path: path.join(output, name + '-viewport.png'), fullPage: false }); screenshots.push(name + '-viewport.png');
    }
}
async function draft(page) {
    return page.evaluate(() => ({
        fields: Object.fromEntries(['faculty_name','faculty_id','department','semester','school_year']
            .map(key => [key, document.getElementById('ocr-' + key).value])),
        subjects: [...document.querySelectorAll('#ocr-subjects tr')].map(row => Object.fromEntries([...row.querySelectorAll('[data-field]')].map(input => [input.dataset.field, input.value]))),
        raw_text: document.querySelector('#ocr-raw-text').value,
    }));
}
async function correct(page, label) {
    const observed = await draft(page), differences = [];
    await writeFile(path.join(output, label + '-raw-observation.json'), JSON.stringify(observed, null, 2));
    let exactFields = 0, exactCells = 0;
    for (const [key, value] of Object.entries(expected.fields)) {
        if (observed.fields[key] === value) exactFields++;
        else differences.push({ scope: 'field', key, observed: observed.fields[key], corrected: value });
        await page.locator('#ocr-' + key).fill(value);
    }
    for (let index = 0; index < Math.max(observed.subjects.length, expected.subjects.length); index++) {
        const row = expected.subjects[index], original = observed.subjects[index];
        if (!row) differences.push({ scope: 'row', index, removed: original, reason: 'No corresponding row in the visible synthetic source.' });
        else for (const [key, value] of Object.entries(row)) {
            if (original?.[key] === value) exactCells++;
            else differences.push({ scope: 'cell', index, key, observed: original?.[key] ?? null, corrected: value });
        }
    }
    while (await page.locator('#ocr-subjects tr').count() > expected.subjects.length) await page.locator('#ocr-subjects tr').last().locator('.ocr-remove').click();
    while (await page.locator('#ocr-subjects tr').count() < expected.subjects.length) await page.locator('#ocr-add-subject').click();
    for (let index = 0; index < expected.subjects.length; index++) {
        for (const [key, value] of Object.entries(expected.subjects[index])) await page.locator('#ocr-subjects tr').nth(index).locator('[data-field="' + key + '"]').fill(value);
    }
    const evidence = { source: label, reader: 'actual local Standard/Tesseract', observed, exactFields, fieldTotal: 5,
        exactCells, cellTotal: 32, correctionCount: differences.length, corrections: differences, corrected: await draft(page) };
    recognition.push(evidence); await writeFile(path.join(output, label + '-recognition.json'), JSON.stringify(evidence, null, 2));
}
async function readSource(page, file, label, pdf = false) {
    await page.locator('#ocr-file').setInputFiles(path.join(fixture, 'source', file));
    await page.waitForFunction(() => document.querySelector('#study-load-ocr').getAttribute('aria-busy') === 'false' && !document.querySelector('#ocr-read').disabled);
    if (pdf) {
        assert.equal(await page.locator('#ocr-pdf-page option').count(), 2);
        await page.locator('#ocr-pdf-page').selectOption('2');
        await page.waitForFunction(() => document.querySelector('#ocr-pdf-page').value === '2' && document.querySelector('#study-load-ocr').getAttribute('aria-busy') === 'false' && !document.querySelector('#ocr-read').disabled);
        assert.match(await page.locator('#ocr-file-name').innerText(), /2/);
    }
    const before = academicSnapshot();
    await page.locator('#ocr-reader').selectOption('tesseract');
    const [response] = await Promise.all([page.waitForResponse(response => response.url().endsWith(importPath + '/parse') && response.request().method() === 'POST', { timeout: 180000 }), page.locator('#ocr-read').click()]);
    assert.equal(response.status(), 200);
    await page.waitForFunction(() => document.querySelector('#ocr-message').textContent.startsWith('Text read.') && document.querySelector('#study-load-ocr').getAttribute('aria-busy') === 'false');
    await correct(page, label); unchanged(before, 'Actual OCR and review correction');
}
async function preview(page) {
    await page.locator('#ocr-reviewed').check();
    const before = academicSnapshot();
    const [response] = await Promise.all([page.waitForResponse(response => response.url().endsWith(importPath + '/preview') && response.request().method() === 'POST'), page.locator('#ocr-save').click()]);
    const data = await response.json(); unchanged(before, 'Import preview');
    return { status: response.status(), data, input: response.request().postDataJSON() };
}
const selectedCodes=['00071','00072','00073'];
function commitInput(data,extra={}){
    return {preview_token:data.preview_token,source_reference:expected.source_reference,verified:true,
        restore_offering_ids:data.restore_required_ids || [],...extra};
}
function assertReady(result){
    assert.equal(result.status,200);assert.equal(result.data.ready,true,JSON.stringify(result.data));
    assert.equal(result.data.faculty_id,state.faculty_id);assert.equal(result.data.academic_term_id,state.term_id);
    assert.equal(result.data.rows.length,4);assert.equal(result.data.groups.length,3);assert.ok(result.data.preview_token);
    assert.deepEqual(result.data.groups.find(row=>row.edp_code==='00071').source_row_indices,[0,1]);
    assert.equal(result.data.groups.find(row=>row.edp_code==='00071').meetings.length,2);
}
async function fillVerification(page,data){
    await page.locator('#ocr-import-source').fill(expected.source_reference);
    for(const id of data.restore_required_ids || [])await page.locator('[data-ocr-restore-id="'+id+'"]').check();
    await page.locator('#ocr-import-verified').check();
}
async function commitFromUi(page){
    const url=base+importPath+'/commit';let actual=null;
    // Capture the real unchanged response before the successful UI redirect.
    await page.route(url,async route=>{
        const response=await route.fetch(),body=await response.body();
        actual={status:response.status(),data:JSON.parse(body.toString('utf8'))};await route.fulfill({response,body});
    });
    try{
        await Promise.all([page.waitForResponse(response=>response.url()===url && response.request().method()==='POST'),page.locator('#ocr-import-commit').click()]);
        assert.ok(actual);await page.waitForURL(url=>url.pathname==='/admin/academic-routing');return actual;
    }finally{await page.unroute(url);}
}
function verifyCommit(before,after){
    for(const code of selectedCodes){
        const offering=after.class_offerings.find(row=>row.id===state.offerings[code].id);
        const original=before.class_offerings.find(row=>row.id===offering.id);
        assert.equal(offering.schedule_revision,original.schedule_revision+1);
        const pairs=after.faculty_assignments.filter(row=>row.class_offering_id===offering.id && row.is_active);
        assert.equal(pairs.length,1);assert.equal(pairs[0].faculty_user_id,state.faculty_id);
        assert.equal(pairs[0].source_reference,expected.source_reference);assert.ok(pairs[0].verified_by);assert.ok(pairs[0].verified_at);
        assert.equal(pairs[0].verified_schedule_revision,offering.schedule_revision);
        if(state.offerings[code].assignment_id)assert.equal(pairs[0].id,state.offerings[code].assignment_id);
    }
    for(const code of ['00074','00075']){
        const id=state.offerings[code].id;
        assert.deepEqual(after.class_offerings.find(row=>row.id===id),before.class_offerings.find(row=>row.id===id));
        assert.deepEqual(after.faculty_assignments.filter(row=>row.class_offering_id===id),before.faculty_assignments.filter(row=>row.class_offering_id===id));
    }
    for(const table of ['academic_terms','subjects','class_offering_meetings','study_loads','study_load_items','availability_slots','appointments','consultation_requests','consultation_cases','ai_assessments','routing_decisions','case_events']){
        assert.deepEqual(after[table],before[table],table+' must survive teaching import unchanged');
    }
    assert.deepEqual(after.owner_draft_hashes,before.owner_draft_hashes);
    assert.equal(after.subjects.find(row=>row.id===state.offerings['00071'].subject_id).units,3);
}
try{
    const admin=await pageFor(),secondAdmin=await pageFor(),faculty=await pageFor(),student=await pageFor();
    await login(admin,'admin@consulta.ai');await login(secondAdmin,state.second_admin_email);
    await login(faculty,state.faculty_email);await login(student,state.student_email);
    await open(admin,'/admin/academic-routing?tab=offerings');
    await admin.getByRole('link',{name:'Import a teaching load',exact:true}).click();
    assert.equal(new URL(admin.url()).pathname,importPath);
    assert.equal(await admin.locator('#ocr-review-form').isVisible(),false);
    assert.equal((await admin.content()).includes('PRIVATE OWNER DRAFT'),false);
    await admin.locator('#ocr-import-faculty').selectOption(String(state.faculty_id));
    await readSource(admin,'teaching-load.png','image');
    let ready=await preview(admin);assertReady(ready);
    assert.deepEqual(ready.data.restore_required_ids,[state.offerings['00072'].id]);
    assert.deepEqual(ready.data.preserved_omission_ids,[state.offerings['00074'].id]);
    assert.equal(ready.data.groups.find(row=>row.edp_code==='00071').source_units,'2');
    assert.equal(ready.data.groups.find(row=>row.edp_code==='00072').source_units,'1');
    for(const code of ['00071','00072']){
        assert.ok(ready.data.groups.find(row=>row.edp_code===code).unit_catalog_difference);
        assert.match(await admin.locator('[data-edp-code="'+code+'"]').innerText(),/source review required/);
    }
    await capture(admin,'admin-teaching-import-matches',false,'#ocr-import-preview');
    results.push('Actual PNG output measured before corrections; four rows group into three offerings, including repeated EDP meetings and source-reviewed lecture2/lab1 versus catalog3.');

    let release,reached;const held=new Promise(resolve=>release=resolve),atPreview=new Promise(resolve=>reached=resolve);
    const previewUrl=base+importPath+'/preview';
    await admin.route(previewUrl,async route=>{reached();await held;await route.continue();});
    const pending=preview(admin);await atPreview;
    assert.equal(await admin.locator('#ocr-import-preview').isVisible(),false);
    assert.equal(await admin.locator('#ocr-import-commit').isDisabled(),true);
    release();ready=await pending;assertReady(ready);await admin.unroute(previewUrl);
    const prior=ready.data;
    const cancelResponse=admin.waitForResponse(response=>response.url().endsWith(importPath+'/cancel') && response.request().method()==='POST');
    await admin.locator('#ocr-subjects tr').first().locator('[data-field=room]').fill('WRONG-ROOM');
    assert.equal(await admin.locator('#ocr-import-preview').isVisible(),false);await cancelResponse;
    const beforeChanged=academicSnapshot();
    assert.equal((await jsonPost(admin,'/commit',commitInput(prior))).status,409);unchanged(beforeChanged);
    await admin.locator('#ocr-subjects tr').first().locator('[data-field=room]').fill('R-101');
    ready=await preview(admin);assertReady(ready);
    results.push('Delayed real matching disables old commit; source edits cancel the server review and invalidate the prior token before fresh matching.');

    for(const [label,change] of [
        ['unknown EDP',input=>{input.subjects[2].edp_code='09999';}],
        ['different subject within repeated EDP',input=>{input.subjects[1].subject_code='IT999';}],
        ['duplicate same meeting',input=>{input.subjects[1]={...input.subjects[0]};}],
        ['missing repeated source row',input=>{input.subjects.splice(1,1);}],
        ['wrong Faculty identifier',input=>{input.fields.faculty_id='000FAC-81';}],
        ['public sample',input=>{input.is_sample=true;}]
    ]){
        const input=structuredClone(ready.input);change(input);const before=academicSnapshot();
        const blocked=await jsonPost(admin,'/preview',input);assert.equal(blocked.status,200,label);
        assert.equal(blocked.json.ready,false,label);unchanged(before,label);
    }
    ready=await preview(admin);assertReady(ready);
    for(const extra of [{verified:false},{source_reference:''},{restore_offering_ids:[]}]){
        const before=academicSnapshot();const rejected=await jsonPost(admin,'/commit',commitInput(ready.data,extra));
        assert.equal(rejected.status,422);unchanged(before);
    }
    await open(secondAdmin,importPath);const beforeForeign=academicSnapshot();
    const foreign=await jsonPost(secondAdmin,'/commit',commitInput(ready.data));assert.ok([403,409].includes(foreign.status));unchanged(beforeForeign);
    results.push('Invalid identity, EDP, source grouping and known sample cannot match; source/units/types verification and explicit restoration are required, and tokens are Admin-session bound.');

    const cancelledToken=ready.data;
    await Promise.all([admin.waitForResponse(response=>response.url().endsWith(importPath+'/cancel')),admin.locator('#ocr-import-cancel').click()]);
    assert.equal(await admin.locator('#ocr-import-preview').isVisible(),false);
    assert.equal((await jsonPost(admin,'/commit',commitInput(cancelledToken))).status,409);
    await readSource(admin,'teaching-load-two-page.pdf','pdf-page-2',true);
    ready=await preview(admin);assertReady(ready);
    await fillVerification(admin,ready.data);
    const beforeCommit=academicSnapshot(),savedToken=ready.data;
    const saved=await commitFromUi(admin);assert.equal(saved.status,200);assert.equal(saved.data.assignment_count,3);
    const afterCommit=academicSnapshot();verifyCommit(beforeCommit,afterCommit);
    assert.match(await admin.locator('body').innerText(),new RegExp(expected.source_reference));
    await capture(admin,'admin-teaching-import-provenance');
    const replayBefore=academicSnapshot();assert.equal((await jsonPost(admin,'/commit',commitInput(savedToken))).status,409);unchanged(replayBefore);
    results.push('Actual PDF page2 read, explicit attestation and restoration commit three assignments once; stable identities, omissions, catalog totals, history, availability and private owner drafts survive.');

    for(const [day,start] of [['Monday','08:00:00'],['Wednesday','08:00:00'],['Friday','10:00:00']]){
        assert.ok(beforeCommit.faculty_slots.some(slot=>slot.day===day && slot.start_time===start));
        assert.equal(afterCommit.faculty_slots.some(slot=>slot.day===day && slot.start_time===start),false);
    }
    assert.ok(afterCommit.faculty_slots.some(slot=>slot.day==='Monday' && slot.start_time==='07:00:00'));
    await open(faculty,'/faculty/availability');assert.equal((await faculty.locator('body').innerText()).includes(expected.source_reference),false);
    await open(student,'/student/requests/create');
    await student.locator('[name=study_load_item_id]').selectOption(String(state.student_item_id));
    await student.locator('[name=concern_title]').fill('Fictional subject consultation after instructor verification');
    await student.locator('[name=concern_description]').fill('Please explain the lesson covered in my verified class.');
    await student.locator('[name=privacy_acknowledgment]').check();
    await submit(student,student.locator('#request-form button'));
    const requestNow=academicSnapshot().consultation_requests.filter(row=>!afterCommit.consultation_requests.some(old=>old.id===row.id));
    assert.equal(requestNow.length,1);assert.equal(requestNow[0].assigned_faculty_id,state.faculty_id);
    results.push('All imported meeting blocks remove conflicting Faculty candidate slots while unrelated availability remains; a new verified-subject request reaches the imported instructor.');

    await open(admin,importPath);await admin.locator('#ocr-import-faculty').selectOption(String(state.faculty_id));
    await readSource(admin,'teaching-load.png','recheck-image');ready=await preview(admin);assertReady(ready);
    const currentToken=ready.data;
    await open(secondAdmin,'/admin/academic-routing?tab=offerings&edit='+state.offerings['00073'].id);
    const instructorForm=secondAdmin.locator('form[action$="/instructor"]');
    await instructorForm.locator('[name=faculty_user_id]').selectOption(String(state.faculty_id));
    await submit(secondAdmin,instructorForm.getByRole('button',{name:'Save instructor',exact:true}));
    const beforeStale=academicSnapshot();
    assert.equal(beforeStale.faculty_assignments.find(row=>row.id===state.offerings['00073'].assignment_id).source_reference,null);
    assert.equal((await jsonPost(admin,'/commit',commitInput(currentToken))).status,409);unchanged(beforeStale);
    results.push('An actual manual instructor save clears selected provenance and invalidates an older batch token without partial import.');

    for(const [email] of [['student@consulta.ai'],['faculty2@consulta.ai'],['dean@consulta.ai'],['guidance@consulta.ai']]){
        const outsider=await pageFor();await login(outsider,email);const before=academicSnapshot();
        assert.equal((await outsider.goto(base+importPath)).status(),403);
        await open(outsider,'/profile');
        assert.equal((await jsonPost(outsider,'/preview',ready.input)).status,403);unchanged(before);
    }
    const guest=await pageFor();await guest.goto(base+importPath);assert.match(guest.url(),/\/login$/);
    await open(admin,importPath);await admin.locator('#ocr-import-faculty').selectOption(String(state.faculty_id));
    await admin.setViewportSize({width:390,height:844});
    assert.equal(await admin.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
    await admin.locator('#ocr-import-faculty').focus();assert.equal(await admin.locator('#ocr-import-faculty').evaluate(el=>document.activeElement===el),true);
    await capture(admin,'admin-teaching-import-mobile',true);
    assert.deepEqual(academicSnapshot().owner_draft_hashes,initial.owner_draft_hashes);
    results.push('Other roles and guests cannot import; owner drafts remain separate, and the mobile account/upload view fits390px with keyboard access.');
    assert.deepEqual(errors,[]);assert.deepEqual(external,[]);assert.deepEqual(serverFailures,[]);
    await writeFile(path.join(output,'final-records.json'),JSON.stringify(readFixture(),null,2));
    await writeFile(path.join(output,'browser-results.json'),JSON.stringify({passed:true,base,results,recognition,screenshots,errors,external,serverFailures,requests},null,2));
    console.log(JSON.stringify({passed:true,groups:results.length,recognition:recognition.map(row=>({source:row.source,exactFields:row.exactFields,fieldTotal:row.fieldTotal,exactCells:row.exactCells,cellTotal:row.cellTotal,corrections:row.correctionCount})),screenshots:screenshots.length}));
}catch(error){
    await writeFile(path.join(output,'browser-results.json'),JSON.stringify({passed:false,results,error:String(error),stack:error.stack,recognition,screenshots,errors,external,serverFailures},null,2));
    throw error;
}finally{for(const context of contexts)await context.close();await browser.close();}
