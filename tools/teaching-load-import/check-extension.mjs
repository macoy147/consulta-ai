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
const output = path.join(fixture, 'results/extension'); await mkdir(output, { recursive: true });
const php = process.env.FACULTY_IMPORT_E2E_PHP || 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
const readFixture = () => JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), 'state'], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true }));
const fixtureAction = (mode, ...args) => JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), mode, ...args], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true }));
const academicSnapshot = () => {
    const snapshot = readFixture();
    snapshot.audit_logs = snapshot.audit_logs.filter(row => !row.action.startsWith('account.'));
    return snapshot;
};
const initial = academicSnapshot();
assert.ok(initial.faculty_assignments.some(row => row.verified_schedule_revision !== null), 'Primary browser run must complete first.');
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
async function studentPost(page, suffix, body) {
    return page.evaluate(async ({suffix,body})=>{
        const response=await fetch('/admin/academic-routing/import'+suffix,{method:'POST',credentials:'same-origin',
            headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:JSON.stringify(body)});
        return {status:response.status,json:await response.json()};
    },{suffix,body});
}
async function settleLayout(page){
    await page.waitForFunction(()=>window.innerWidth>900 || document.querySelector('.sidebar').getBoundingClientRect().right<=0);
    await page.evaluate(()=>{document.querySelectorAll('.table-responsive,.ocr-table-wrap').forEach(el=>el.scrollLeft=0);});
}
try{
    const admin=await pageFor();await login(admin,'admin@consulta.ai');
    await open(admin,importPath);await admin.locator('#ocr-import-faculty').selectOption(String(state.faculty_id));
    await readSource(admin,'teaching-load.png','extension-image');
    let ready=await preview(admin);assertReady(ready);await fillVerification(admin,ready.data);
    await settleLayout(admin);
    await capture(admin,'admin-teaching-load-import',false,'#ocr-import-preview');
    const otherTab=await pageFor(admin.context());
    await open(otherTab,'/admin/academic-routing/import');
    const beforeSeparate=academicSnapshot();
    assert.equal((await studentPost(otherTab,'/parse',{raw_text:'Study Load\nStudent Name: Casey Example\nStudent ID: 00838001'})).status,200);
    assert.equal((await studentPost(otherTab,'/cancel',{})).status,200);unchanged(beforeSeparate);
    const beforeFacultySave=academicSnapshot();
    const saved=await commitFromUi(admin);assert.equal(saved.status,200);assert.equal(saved.data.assignment_count,3);
    verifyCommit(beforeFacultySave,academicSnapshot());
    results.push('Student-import index, parse and cancel in the same Admin session preserve an existing Faculty review; its actual UI commit succeeds.');
    await open(admin,'/admin/academic-routing?tab=offerings&edit='+state.offerings['00072'].id);
    assert.match(await admin.locator('[data-teaching-verification]').innerText(),/Verified teaching source/);
    assert.match(await admin.locator('[data-teaching-verification]').innerText(),new RegExp(expected.source_reference));
    await capture(admin,'admin-teaching-verification',false,'[data-teaching-verification]');

    // Session isolation uses an explicitly reviewed fixture payload; this is not an OCR measurement.
    const studentInput={student_user_id:state.student_id,review_confirmed:true,truncated:false,is_sample:false,
        fields:{student_name:'Casey Example',student_id:'00838001',program:'BSIT',year_level:'1',section:'A1',semester:'First Semester',school_year:'2026-2027',enrollment_status:'OFFICIALLY ENROLLED'},
        subjects:[{edp_code:'00071',subject_code:'IT501',type:'LEC',units:'3',days:'Monday Wednesday',time:'8:00 AM - 9:00 AM',room:'R-101',instructor:'Morgan Example'}]};
    const studentPreview=await studentPost(otherTab,'/preview',studentInput);
    assert.equal(studentPreview.status,200);assert.equal(studentPreview.json.ready,true,JSON.stringify(studentPreview.json));
    const beforeFacultyCancel=academicSnapshot();
    await open(admin,importPath);
    const actualRaw=recognition[0].observed.raw_text;
    assert.equal((await jsonPost(admin,'/parse',{raw_text:actualRaw})).status,200);
    assert.equal((await jsonPost(admin,'/cancel',{})).status,200);unchanged(beforeFacultyCancel);
    const savedStudent=await studentPost(otherTab,'/commit',{preview_token:studentPreview.json.preview_token,
        source_reference:'FIXTURE-8380-STATE-SEPARATION',program_name:'Fictional Computing',verified:true,restore_dropped_offering_ids:[]});
    assert.equal(savedStudent.status,200,JSON.stringify(savedStudent));
    assert.deepEqual(academicSnapshot().faculty_assignments,beforeFacultyCancel.faculty_assignments);
    results.push('Faculty-import index, actual-source parse and cancel preserve an independent Student review in the same Admin session; enrollment commits without changing teaching assignments.');

    await admin.setViewportSize({width:390,height:844});
    await open(admin,importPath);await settleLayout(admin);
    await admin.locator('#ocr-import-faculty').selectOption(String(state.faculty_id));
    await readSource(admin,'teaching-load.png','mobile-image');ready=await preview(admin);assertReady(ready);
    await fillVerification(admin,ready.data);await settleLayout(admin);
    assert.equal(await admin.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
    await admin.locator('#ocr-import-source').focus();
    await admin.keyboard.press('Tab');assert.equal(await admin.locator('#ocr-import-verified').evaluate(el=>document.activeElement===el),true);
    await admin.keyboard.press('Tab');assert.equal(await admin.locator('#ocr-import-commit').evaluate(el=>document.activeElement===el),true);
    await capture(admin,'admin-teaching-import-mobile-reviewed',true);
    const previewBox=await admin.locator('#ocr-import-preview').boundingBox();assert.ok(previewBox.x>=0 && previewBox.x+previewBox.width<=391);
    await admin.locator('#ocr-import-preview').scrollIntoViewIfNeeded();
    await admin.screenshot({path:path.join(output,'admin-teaching-import-mobile-review-viewport.png')});screenshots.push('admin-teaching-import-mobile-review-viewport.png');
    results.push('Full matched mobile390px view contains upload, editable rows, three groups and verification controls without document overflow; keyboard reaches source, attestation and commit.');

    const preservedToken=ready.data,beforeCatalog=academicSnapshot();
    await open(otherTab,'/admin/academic-routing?tab=offerings&edit='+state.offerings['00072'].id);
    const classForm=otherTab.locator('form[action$="/offerings/'+state.offerings['00072'].id+'"]');
    await classForm.locator('[name="meetings[0][room_or_link]"]').fill('LAB-2');
    await submit(otherTab,classForm.getByRole('button',{name:'Save class',exact:true}));
    const afterCatalog=academicSnapshot(),id=state.offerings['00072'].assignment_id;
    assert.deepEqual(afterCatalog.faculty_assignments.find(row=>row.id===id),beforeCatalog.faculty_assignments.find(row=>row.id===id));
    assert.equal(afterCatalog.class_offerings.find(row=>row.id===state.offerings['00072'].id).schedule_revision,beforeCatalog.class_offerings.find(row=>row.id===state.offerings['00072'].id).schedule_revision+1);
    assert.match(await otherTab.locator('[data-teaching-verification]').innerText(),/Previous teaching verification/);
    assert.match(await otherTab.locator('[data-teaching-verification]').innerText(),new RegExp(expected.source_reference));
    assert.equal((await jsonPost(admin,'/commit',commitInput(preservedToken))).status,409);unchanged(afterCatalog);
    await capture(otherTab,'admin-teaching-verification-historical',false,'[data-teaching-verification]');
    results.push('Actual class-room edit preserves provenance as previous verification and makes an older Faculty review stale without a partial import.');
    assert.deepEqual(academicSnapshot().owner_draft_hashes,initial.owner_draft_hashes);
    assert.deepEqual(errors,[]);assert.deepEqual(external,[]);assert.deepEqual(serverFailures,[]);
    await writeFile(path.join(output,'final-records.json'),JSON.stringify(readFixture(),null,2));
    await writeFile(path.join(output,'browser-results.json'),JSON.stringify({passed:true,base,results,recognition,screenshots,errors,external,serverFailures,requests},null,2));
    console.log(JSON.stringify({passed:true,groups:results.length,screenshots:screenshots.length,recognition:recognition.map(row=>({source:row.source,exactFields:row.exactFields,exactCells:row.exactCells,corrections:row.correctionCount}))}));
}catch(error){
    await writeFile(path.join(output,'browser-results.json'),JSON.stringify({passed:false,results,error:String(error),stack:error.stack,recognition,screenshots,errors,external,serverFailures},null,2));throw error;
}finally{for(const context of contexts)await context.close();await browser.close();}
