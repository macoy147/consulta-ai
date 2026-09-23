import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const directory = path.dirname(fileURLToPath(import.meta.url));
const app = path.resolve(directory, '../..');
const fixture = path.resolve(directory, '../../../../../../.tmp/adviser-20260924/browser');
const base = 'http://127.0.0.1:8378';
assert.equal(process.env.ADVISER_E2E_DISPOSABLE, '1');
assert.equal(await realpath(process.env.ADVISER_E2E_FIXTURE || ''), await realpath(fixture));
assert.equal(process.env.APP_URL, base);
assert.equal(process.env.SESSION_COOKIE, 'consulta_adviser_fixture_8378');
const state = JSON.parse(await readFile(path.join(fixture, 'fixture-state.json'), 'utf8'));
assert.equal(state.fixture_only, true); assert.equal(state.port, 8378);
const output = path.join(fixture, 'results'); await mkdir(output, { recursive: true });
const php = process.env.ADVISER_E2E_PHP || 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
const snapshot = () => JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), 'state'], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true }));
const initial = snapshot();
assert.equal(initial.student_adviser_assignments.length, 1, 'Start with the fresh historical-only fixture.');
const user = email => state.users[email];
const alex = user('student@consulta.ai'), jordan = user('student2@consulta.ai');
const avery = user('faculty@consulta.ai'), riley = user('faculty2@consulta.ai'), quinn = user('faculty3@consulta.ai');
const dean = user('dean@consulta.ai'), guidance = user('guidance@consulta.ai');
const globalId = state.intake_routes.find(row => row.route_code === 'faculty_adviser').id;
const errors = [], external = [], serverFailures = [], checks = [], screenshots = [], contexts = [];
const browser = await chromium.launch({ executablePath: process.env.ADVISER_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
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
    return page;
}
async function login(email, role = 'admin') {
    const page = await pageFor(); await page.goto(base + '/login');
    await page.locator('[name=email]').fill(email); await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL(base + '/' + role + '/dashboard'), page.locator('button[type=submit]').click()]);
    return page;
}
async function api(page, uri, data = {}, method = 'POST') {
    // Web forms use POST plus method override. A fetch PUT followed by a 302
    // retains PUT and loops back into validation, unlike the actual form flow.
    if (method !== 'POST') { data = { ...data, _method: method }; method = 'POST'; }
    return page.evaluate(async ({ base, uri, data, method }) => {
        const token = document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('[name=_token]')?.value;
        const response = await fetch(base + uri, { method, credentials: 'same-origin', redirect: 'follow',
            headers: { 'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN': token || '' }, body: JSON.stringify(data) });
        const raw = await response.text(); let body; try { body = JSON.parse(raw); } catch { body = raw; }
        return { status: response.status, body, url: response.url };
    }, { base, uri, data, method });
}
const assignment = (student, snap = snapshot(), term = state.term_id) => snap.student_adviser_assignments.find(row => row.student_user_id === student.id && row.academic_term_id === term);
async function openEditor(page, student = alex, term = state.term_id) {
    const response = await page.goto(`${base}/admin/student-advisers?student_id=${student.id}&term_id=${term}`);
    assert.equal(response.status(), 200); return page.locator('#student-adviser-form');
}
async function saveAdviser(page, student, mode, faculty = null) {
    const form = await openEditor(page, student); const old = assignment(student);
    assert.equal(Number(await form.locator('[name=revision]').inputValue()), old?.revision ?? 0);
    await form.locator('[name=mode]').selectOption(mode);
    if (faculty) await form.locator('[name=faculty_user_id]').selectOption(String(faculty.id));
    await Promise.all([page.waitForNavigation(), form.locator('[data-adviser-save]').click()]);
    const saved = assignment(student);
    assert.equal(saved.mode, mode); assert.equal(saved.faculty_user_id, mode === 'assigned' ? faculty.id : null);
    assert.equal(saved.revision, (old?.revision ?? 0) + 1); return saved;
}
async function globalMode(page, mode, faculty = null) {
    await page.goto(base + '/admin/academic-routing/intake');
    const form = page.locator(`form[action$="/intake/${globalId}"]`);
    await form.locator('[name=mode]').selectOption(mode);
    if (faculty) await form.locator('[name=recipient_user_id]').selectOption(String(faculty.id));
    await Promise.all([page.waitForNavigation(), form.locator('button[type=submit]').click()]);
    const row = snapshot().intake_routes.find(row => row.id === globalId);
    assert.equal(row.mode, mode); if (faculty) assert.equal(row.recipient_user_id, faculty.id);
}
async function submit(page, label, expectedRecipient, { subject = '', description = 'I would like to arrange a general consultation for academic support.' } = {}) {
    const before = snapshot(); await page.goto(base + '/student/requests/create');
    await page.locator('[name=study_load_item_id]').selectOption(String(subject));
    await page.locator('[name=concern_title]').fill('Fixture ' + label);
    await page.locator('[name=concern_description]').fill(description); await page.locator('[name=privacy_acknowledgment]').check();
    await Promise.all([page.waitForNavigation(), page.locator('#request-form button').click()]);
    const after = snapshot(); const created = after.consultation_requests.filter(row => !before.consultation_requests.some(old => old.id === row.id));
    if (expectedRecipient) {
        assert.equal(created.length, 1, 'Expected a request: ' + label);
        assert.equal(created[0].assigned_faculty_id, expectedRecipient.id, label);
        const cases = after.consultation_cases.filter(row => row.consultation_request_id === created[0].id);
        assert.equal(cases.length, 1); assert.equal(cases[0].assigned_user_id, expectedRecipient.id);
        assert.match(page.url(), /\/student\/requests\/\d+$/);
        return { request: created[0], consultationCase: cases[0] };
    }
    assert.equal(created.length, 0, 'Rejected request wrote records: ' + label);
    for (const table of ['consultation_requests','consultation_cases','routing_decisions','ai_assessments','case_events','system_notifications']) {
        assert.deepEqual(after[table], before[table], 'Rejected submission changed ' + table);
    }
    assert.ok(await page.locator('.alert-danger, .invalid-feedback, [role=alert]').count(), 'Expected a visible validation error.');
    return null;
}
async function toggleAccount(page, faculty) {
    await page.goto(`${base}/admin/users/${faculty.id}/edit`);
    const revision = await page.locator('[name=account_revision]').first().inputValue();
    const result = await api(page, `/admin/users/${faculty.id}/toggle`, { account_revision: revision });
    assert.equal(result.status, 200); return snapshot().users.find(row => row.id === faculty.id);
}
async function capture(page, name, mobile = false) {
    await page.evaluate(() => window.scrollTo(0,0)); await page.screenshot({ path:path.join(output,name+'.png'),fullPage:true }); screenshots.push(name+'.png');
    if (!mobile) { await page.screenshot({ path:path.join(output,name+'-viewport.png'),fullPage:false }); screenshots.push(name+'-viewport.png'); }
}
function oldHistoryPreserved(before, after) {
    for (const table of ['consultation_requests','consultation_cases','appointments','case_events','routing_decisions','ai_assessments']) {
        for (const record of before[table]) assert.deepEqual(after[table].find(row=>row.id===record.id),record,'Historical '+table+' row changed.');
    }
}
try {
    const admin = await login('admin@consulta.ai'); const otherAdmin = await login(state.second_admin.email);
    const student = await login(alex.email, 'student'); const student2 = await login(jordan.email, 'student');
    const faculty = await login(riley.email, 'faculty'); const alternateFaculty = await login(quinn.email, 'faculty');
    await admin.goto(base + '/admin/academic-routing');
    await admin.getByRole('link',{name:'Student advisers',exact:true}).first().click();
    assert.match(admin.url(), /\/admin\/student-advisers/);
    await submit(student,'no row uses global',avery);
    checks.push('Admin navigation and unchanged global fallback without a current individual row');

    await saveAdviser(admin,alex,'assigned',riley); await saveAdviser(admin,jordan,'assigned',quinn);
    const historicalRequest = await submit(student,'assigned general adviser',riley);
    await submit(student2,'second student adviser',quinn,{description:'I need academic advising about my study load and graduation plan.'});
    await submit(student,'verified class teacher',avery,{subject:state.subject_item_id,description:'Please help me understand the lesson for my verified class.'});
    await submit(student,'restricted support route',guidance,{subject:state.subject_item_id,description:'I need personal support concerning a family problem and anxiety.'});
    await submit(student,'policy route',dean,{description:'I need a policy exception and formal dean approval for my appeal.'});
    await openEditor(admin,alex); await capture(admin,'admin-student-advisers');
    checks.push('Two independent advisers; exact subject instructor and Guidance/Dean precedence');

    const staleForm = await openEditor(otherAdmin,alex); const staleRevision = Number(await staleForm.locator('[name=revision]').inputValue());
    const historicalBefore = snapshot(); await saveAdviser(admin,alex,'assigned',quinn);
    oldHistoryPreserved(historicalBefore,snapshot());
    const staleBefore = snapshot(); const stale = await api(otherAdmin,`/admin/student-advisers/${alex.id}/${state.term_id}`,{mode:'assigned',faculty_user_id:riley.id,revision:staleRevision});
    assert.equal(stale.status,200); assert.match(stale.body,/This adviser assignment changed/); assert.deepEqual(snapshot().student_adviser_assignments,staleBefore.student_adviser_assignments);
    assert.equal(snapshot().audit_logs.length,staleBefore.audit_logs.length);
    await submit(student,'new request new adviser',quinn);
    assert.equal((await alternateFaculty.goto(`${base}/faculty/requests/${historicalRequest.request.id}`)).status(),403);
    assert.equal((await alternateFaculty.goto(`${base}/faculty/cases/${historicalRequest.consultationCase.id}`)).status(),403);
    assert.equal((await faculty.goto(`${base}/faculty/requests/${historicalRequest.request.id}`)).status(),200);
    checks.push('Stale revision rejected; reassignment affects new requests without transferring old case access');

    await globalMode(admin,'disabled'); await submit(student,'disabled channel blocks override',null);
    await submit(student,'disabled channel preserves class',avery,{subject:state.subject_item_id,description:'Please help me understand this verified subject lesson.'});
    await submit(student,'disabled Faculty channel preserves office',guidance,{description:'I would like personal support for a family problem.'});
    await globalMode(admin,'assigned',avery);
    assert.equal((await toggleAccount(admin,quinn)).account_status,'inactive');
    await submit(student,'unavailable adviser blocks fallback',null);
    await saveAdviser(admin,alex,'global_default'); await submit(student,'explicit use global',avery);
    assert.equal((await toggleAccount(admin,quinn)).account_status,'active');
    await saveAdviser(admin,alex,'assigned',riley);
    checks.push('Global disable gates overrides; explicit unavailable assignment fails closed; deliberate global fallback restores intake');

    await globalMode(admin,'assigned',avery); assert.equal((await toggleAccount(admin,avery)).account_status,'inactive');
    await submit(student,'override resolves unavailable global recipient',riley);
    assert.equal((await toggleAccount(admin,avery)).account_status,'active');
    await globalMode(admin,'single_eligible');
    await admin.goto(`${base}/admin/users/${quinn.id}/edit`);
    await admin.locator('[name=position_title]').fill('Faculty Adviser');
    await Promise.all([admin.waitForNavigation(),admin.getByRole('button',{name:'Save changes',exact:true}).click()]);
    assert.equal(snapshot().users.find(row=>row.id===quinn.id).position_title,'Faculty Adviser');
    await submit(student,'override resolves global ambiguity',riley);
    await saveAdviser(admin,alex,'global_default'); await submit(student,'ambiguous default rejected',null);
    await globalMode(admin,'assigned',avery); await submit(student,'designated default restored',avery);
    await saveAdviser(admin,alex,'assigned',riley);
    checks.push('Individual override can resolve enabled unavailable/ambiguous global recipient; default ambiguity remains blocked');

    await openEditor(admin,alex,state.historical_term_id);
    assert.equal(await admin.locator('#student-adviser-form [data-adviser-save]:enabled').count(),0);
    const historyBefore=snapshot(); const historyAttempt=await api(admin,`/admin/student-advisers/${alex.id}/${state.historical_term_id}`,{mode:'global_default',revision:1});
    assert.equal(historyAttempt.status,200); assert.match(historyAttempt.body,/current active academic term/); assert.deepEqual(snapshot().student_adviser_assignments,historyBefore.student_adviser_assignments);
    await openEditor(admin,alex); const malformed=await api(admin,`/admin/student-advisers/${alex.id}/${state.term_id}`,{mode:'assigned',faculty_user_id:{bad:1},revision:assignment(alex).revision});
    assert.equal(malformed.status,200); assert.match(malformed.body,/integer/); assert.equal((await admin.reload()).status(),200);
    checks.push('Historical term is read-only; forged malformed adviser input fails safely');

    const office = await login(dean.email,'dean'); const support=await login(guidance.email,'guidance-sao');
    const deniedBefore=snapshot();
    for(const page of [student,faculty,office,support]) {
        const response=await page.goto(base+'/admin/student-advisers'); assert.equal(response.status(),403);
        await page.goto(base+'/profile');
        const denied=await api(page,`/admin/student-advisers/${alex.id}/${state.term_id}`,{mode:'global_default',revision:assignment(alex).revision});assert.equal(denied.status,403);
    }
    assert.deepEqual(snapshot().student_adviser_assignments,deniedBefore.student_adviser_assignments);
    const guest=await pageFor(); const guestResponse=await guest.goto(base+'/admin/student-advisers');assert.equal(guestResponse.status(),200);assert.match(guest.url(),/\/login$/);
    await faculty.goto(base+'/profile'); assert.equal(await faculty.locator('[name=position_title]').count(),0);
    const profileBefore=snapshot(); const forgedTitle=await api(faculty,'/profile',{name:riley.name,display_name:riley.name,position_title:'Faculty Adviser',notification_email_enabled:false},'PUT');
    assert.equal(forgedTitle.status,200);assert.match(forgedTitle.body,/prohibited/);assert.deepEqual(snapshot().users,profileBefore.users);assert.deepEqual(snapshot().intake_routes,profileBefore.intake_routes);
    await faculty.reload(); await capture(faculty,'faculty-profile-adviser');
    checks.push('Guest/four non-Admin roles cannot access roster; Faculty cannot self-designate intake eligibility');

    await openEditor(admin,alex); await capture(admin,'admin-student-advisers-final');
    await admin.setViewportSize({width:390,height:844}); await admin.reload();
    assert.ok(await admin.locator('[data-adviser-save]').isVisible());
    assert.equal(await admin.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true,'Mobile page overflow.');
    await capture(admin,'admin-student-advisers-mobile',true);
    await admin.setViewportSize({width:1440,height:1100});
    const final=snapshot();oldHistoryPreserved(initial,final);
    for(const table of ['academic_terms','subjects','class_offerings','class_offering_meetings','faculty_assignments','study_loads','study_load_items','availability_slots'])assert.deepEqual(final[table],initial[table],table+' changed unexpectedly.');
    assert.deepEqual(final.student_adviser_assignments.find(row=>row.id===state.historical_assignment_id),initial.student_adviser_assignments[0]);
    assert.deepEqual(errors,[]);assert.deepEqual(serverFailures,[]);assert.deepEqual(external,[]);
    checks.push('Desktop/mobile navigation, unchanged academic records and seeded historical transactions, no browser/server/external errors');
    await writeFile(path.join(output,'final-records.json'),JSON.stringify(final,null,2));
    await writeFile(path.join(output,'browser-results.json'),JSON.stringify({passed:true,checks,screenshots,errors,serverFailures,external,fictionalOnly:true},null,2));
    console.log(JSON.stringify({passed:true,checks:checks.length,screenshots:screenshots.length,errors:0,serverFailures:0,external:0}));
} catch(error) {
    await writeFile(path.join(output,'browser-results.json'),JSON.stringify({passed:false,checks,screenshots,errors,serverFailures,external,error:error.stack},null,2));
    throw error;
} finally { await browser.close(); }
