import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const directory = path.dirname(fileURLToPath(import.meta.url));
const app = path.resolve(directory, '../..');
const fixture = path.resolve(directory, '../../../../../../.tmp/ocr-import-20260921/browser');
const base = 'http://127.0.0.1:8377', importPath = '/admin/academic-routing/import';
assert.equal(process.env.OCR_IMPORT_E2E_DISPOSABLE, '1');
assert.equal(await realpath(process.env.OCR_IMPORT_E2E_FIXTURE || ''), await realpath(fixture));
assert.equal(process.env.APP_URL, base);
assert.equal(process.env.SESSION_COOKIE, 'consulta_ocr_import_fixture_8377');
const state = JSON.parse(await readFile(path.join(fixture, 'fixture-state.json'), 'utf8'));
const expected = JSON.parse(await readFile(path.join(fixture, 'expected.json'), 'utf8'));
const output = path.join(fixture, 'results'); await mkdir(output, { recursive: true });
const php = process.env.OCR_IMPORT_E2E_PHP || 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
const readFixture = () => JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), 'state'], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true }));
const fixtureAction = (mode, ...args) => JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), mode, ...args], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true }));
const academicSnapshot = () => {
    const snapshot = readFixture();
    snapshot.audit_logs = snapshot.audit_logs.filter(row => !row.action.startsWith('account.'));
    return snapshot;
};
const initial = academicSnapshot();
assert.equal(initial.study_loads.find(row => row.id === state.study_load_id).enrollment_revision, 1, 'Use a fresh guarded fixture.');
const results = [], errors = [], external = [], serverFailures = [], screenshots = [], contexts = [], recognition = [], requests = [];
const browser = await chromium.launch({ executablePath: process.env.OCR_IMPORT_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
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
        fields: Object.fromEntries(['student_name','student_id','program','year_level','section','semester','school_year','enrollment_status']
            .map(key => [key, document.getElementById('ocr-' + key).value])),
        subjects: [...document.querySelectorAll('#ocr-subjects tr')].map(row => Object.fromEntries([...row.querySelectorAll('[data-field]')].map(input => [input.dataset.field, input.value]))),
        raw_text: document.querySelector('#ocr-raw-text').value,
    }));
}
async function correct(page, label) {
    const observed = await draft(page), differences = [];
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
    const evidence = { source: label, reader: 'actual local Standard/Tesseract', observed, exactFields, fieldTotal: 8,
        exactCells, cellTotal: 21, correctionCount: differences.length, corrections: differences, corrected: await draft(page) };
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
function commitInput(previewData, extra = {}) {
    return { preview_token: previewData.preview_token, source_reference: expected.source_reference,
        program_name: expected.program_name, verified: true,
        restore_dropped_offering_ids: previewData.restore_required_ids || [], ...extra };
}
function assertReady(result) {
    assert.equal(result.status, 200); assert.equal(result.data.ready, true, JSON.stringify(result.data));
    assert.equal(result.data.student_id, state.student_id); assert.equal(result.data.academic_term_id, state.term_id);
    assert.equal(result.data.rows.length, 3); assert.ok(result.data.preview_token);
}
async function fillVerification(page, previewData, suffix = '') {
    await page.locator('#ocr-import-source').fill(expected.source_reference + suffix);
    await page.locator('#ocr-import-program-name').fill(expected.program_name);
    for (const id of previewData.restore_required_ids || []) await page.locator('[data-ocr-restore-id="' + id + '"]').check();
    await page.locator('#ocr-import-verified').check();
}
async function commitFromUi(page) {
    const url = base + importPath + '/commit';
    let actual = null;
    // Preserve the real response bytes before the application immediately navigates.
    // The server receives one unchanged request; no response fields are fabricated.
    await page.route(url, async route => {
        const response = await route.fetch();
        const body = await response.body();
        actual = { status: response.status(), data: JSON.parse(body.toString('utf8')) };
        await route.fulfill({ response, body });
    });
    try {
        await Promise.all([page.waitForResponse(response => response.url() === url && response.request().method() === 'POST'), page.locator('#ocr-import-commit').click()]);
        assert.ok(actual); return actual;
    } finally { await page.unroute(url); }
}
function loadFrom(snapshot) { return snapshot.study_loads.find(row => row.id === state.study_load_id); }
function selectedItems(snapshot) { return snapshot.study_load_items.filter(row => row.study_load_id === state.study_load_id); }
function assertPreserved(original, current) {
    for (const [edp, reference] of Object.entries(state.offerings)) {
        const item = selectedItems(current).find(row => row.class_offering_id === reference.id);
        assert.ok(item, edp); assert.equal(item.enrollment_status, 'enrolled', edp);
        if (reference.initial_item_id) assert.equal(item.id, reference.initial_item_id, edp + ' item identity');
    }
    assert.equal(selectedItems(current).length, 4);
    for (const table of ['academic_terms','subjects','class_offerings','class_offering_meetings','faculty_assignments','availability_slots','appointments']) {
        assert.deepEqual(current[table], original[table], table + ' must not be changed by enrollment import.');
    }
    assert.deepEqual(current.owner_draft_hashes, initial.owner_draft_hashes);
    assert.equal(current.subjects.find(row => row.id === state.offerings['09102'].subject_id).units, 3);
}
try {
    const admin = await pageFor(), student = await pageFor(), faculty = await pageFor(), secondAdmin = await pageFor();
    await login(admin, state.admin_email); await login(student, state.student_email); await login(faculty, 'faculty2@consulta.ai'); await login(secondAdmin, state.second_admin_email);
    await open(admin, importPath); await admin.locator('#ocr-import-student').selectOption(String(state.student_id));
    await readSource(admin, 'study-load.png', 'image');
    let ready = await preview(admin); assertReady(ready);
    assert.deepEqual(ready.data.restore_required_ids, [state.offerings['09103'].id]);
    assert.deepEqual(ready.data.preserved_omission_ids, [state.offerings['09104'].id]);
    assert.equal(await admin.locator('[data-ocr-import-row]').count(), 3);
    for (const day of ['Monday','Wednesday','Friday','Tuesday','Thursday','Saturday']) assert.match(await admin.locator('#ocr-import-preview').innerText(), new RegExp(day));
    await capture(admin, 'admin-ocr-import-matches', false, '#ocr-import-preview');
    results.push('Actual PNG recognition is measured separately from explicit corrections; exact identity, three source rows, all meeting days and assigned instructors are previewed without academic writes.');

    let releasePreview, previewReached;
    const holdPreview = new Promise(resolve => { releasePreview = resolve; });
    const atPreview = new Promise(resolve => { previewReached = resolve; });
    const previewUrl = base + importPath + '/preview';
    await admin.route(previewUrl, async route => { previewReached(); await holdPreview; await route.continue(); });
    const pendingPreview = preview(admin);
    await atPreview;
    assert.equal(await admin.locator('#ocr-import-preview').isVisible(), false);
    assert.equal(await admin.locator('#ocr-import-commit').isDisabled(), true);
    releasePreview(); ready = await pendingPreview; assertReady(ready); await admin.unroute(previewUrl);
    const beforeCancelledRead = academicSnapshot();
    await admin.locator('#ocr-read').click();
    await admin.waitForFunction(() => document.querySelector('#study-load-ocr').getAttribute('aria-busy') === 'true');
    assert.equal(await admin.locator('#ocr-import-preview').isVisible(), false);
    assert.equal(await admin.locator('#ocr-import-commit').isDisabled(), true);
    await admin.locator('#ocr-cancel').click();
    await admin.waitForFunction(() => document.querySelector('#study-load-ocr').getAttribute('aria-busy') === 'false');
    unchanged(beforeCancelledRead); ready = await preview(admin); assertReady(ready);
    results.push('A delayed real matching request and a newly started/cancelled read hide the old preview and disable its commit control while work is pending.');

    for (const [label, change] of [
        ['unknown EDP', draft => { draft.subjects[1].edp_code = '09999'; }],
        ['duplicate EDP', draft => { draft.subjects[1] = { ...draft.subjects[0] }; }],
        ['wrong subject', draft => { draft.subjects[1].subject_code = 'IT999'; }],
        ['missing Wednesday', draft => { draft.subjects[0].days = 'MF'; }],
        ['wrong full time', draft => { draft.subjects[2].time = '10:00 AM - 12:00 PM'; }],
        ['wrong identity', draft => { draft.fields.student_id = '00183771'; }],
    ]) {
        const input = structuredClone(ready.input); change(input); const before = academicSnapshot();
        const result = await jsonPost(admin, '/preview', input); assert.equal(result.status, 200, label);
        assert.equal(result.json.ready, false, label); assert.equal(result.json.rows.length, 3, label); unchanged(before, label);
    }
    ready = await preview(admin); assertReady(ready);
    results.push('Unknown or duplicate EDP, wrong subject, missing meeting day, wrong full time and mismatched identity remain unresolved; no partial import occurs.');

    for (const extra of [{ verified: false }, { source_reference: '' }, { restore_dropped_offering_ids: [] }]) {
        const before = academicSnapshot(), result = await jsonPost(admin, '/commit', commitInput(ready.data, extra));
        assert.equal(result.status, 422, JSON.stringify(result)); unchanged(before);
    }
    await open(secondAdmin, importPath);
    const beforeForeign = academicSnapshot();
    const foreign = await jsonPost(secondAdmin, '/commit', commitInput(ready.data)); assert.ok([403, 409].includes(foreign.status)); unchanged(beforeForeign);
    results.push('Institutional verification, source reference and explicit dropped-lab restoration are required; a different Admin session cannot use the token.');

    ready = await preview(admin); assertReady(ready); const superseded = ready.data;
    ready = await preview(admin); assertReady(ready);
    const beforeSuperseded = academicSnapshot();
    const staleToken = await jsonPost(admin, '/commit', commitInput(superseded)); assert.equal(staleToken.status, 409); unchanged(beforeSuperseded);
    await admin.locator('#ocr-import-cancel').click();
    const cancelled = await jsonPost(admin, '/commit', commitInput(ready.data)); assert.equal(cancelled.status, 409); unchanged(beforeSuperseded);
    ready = await preview(admin); assertReady(ready);
    await admin.locator('#ocr-section').fill('Changed section');
    assert.equal(await admin.locator('#ocr-import-preview').isVisible() && await admin.locator('#ocr-import-commit').isEnabled(), false, 'Edited input cannot retain commit-ready UI.');
    await admin.locator('#ocr-section').fill(expected.fields.section);
    ready = await preview(admin); assertReady(ready);
    results.push('New preview, cancellation and corrections invalidate the earlier commit-ready state; old preview tokens cannot be replayed.');

    await fillVerification(admin, ready.data, '-IMAGE'); const beforeCommit = academicSnapshot();
    const committed = await commitFromUi(admin);
    assert.equal(committed.status, 200); const committedData = committed.data; assert.equal(committedData.enrollment_id, state.study_load_id);
    await admin.waitForURL(new URL(committedData.redirect_url, base).href);
    const afterImage = academicSnapshot(); assertPreserved(beforeCommit, afterImage);
    assert.equal(loadFrom(afterImage).enrollment_revision, 2);
    assert.equal(afterImage.audit_logs.length, beforeCommit.audit_logs.length + 1);
    assert.deepEqual(afterImage.consultation_requests, beforeCommit.consultation_requests);
    const replay = await jsonPost(admin, '/commit', commitInput(ready.data)); assert.equal(replay.status, 409); unchanged(afterImage);
    results.push('Explicit image import adds the TTh lecture and restores its separate lab while preserving original item IDs, the omitted course, catalog units, prior requests and private owner drafts; duplicate commit is rejected.');

    await open(student, '/student/study-load');
    for (const [edp, reference] of Object.entries(state.offerings)) {
        const row = student.locator('tr[data-offering-id="' + reference.id + '"]'); assert.equal(await row.count(), 1, edp);
        const details = expected.offerings.find(offering => offering.edp_code === edp);
        for (const day of details.days) assert.match(await row.innerText(), new RegExp(day));
    }
    await capture(student, 'student-ocr-import-verified-load');
    await open(student, '/student/requests/create');
    const targetItem = selectedItems(afterImage).find(item => item.class_offering_id === state.offerings[expected.request_subject].id);
    await student.locator('#study_load_item_id').selectOption(String(targetItem.id));
    await student.locator('[name="concern_title"]').fill('Review the network laboratory preparation');
    await student.locator('[name="concern_description"]').fill('I would like to clarify the practical activity and prepare the next laboratory exercise.');
    await student.locator('#privacy_acknowledgment').check();
    await submit(student, student.getByRole('button', { name: 'Submit and route request', exact: true }));
    const afterRequest = academicSnapshot(), createdRequest = afterRequest.consultation_requests.find(row => !afterImage.consultation_requests.some(old => old.id === row.id));
    assert.ok(createdRequest); assert.equal(createdRequest.student_id, state.student_id);
    assert.equal(createdRequest.study_load_item_id, targetItem.id);
    assert.equal(createdRequest.assigned_faculty_id, state.offerings[expected.request_subject].instructor_id);
    await open(faculty, '/faculty/requests/' + createdRequest.id);
    assert.match(await faculty.locator('body').innerText(), /Review the network laboratory preparation/);
    results.push('The student sees every verified meeting block and routes a real new subject request to the exact assigned instructor.');

    await open(admin, importPath); await admin.locator('#ocr-import-student').selectOption(String(state.student_id));
    await readSource(admin, 'study-load-two-page.pdf', 'pdf-page-2', true);
    ready = await preview(admin); assertReady(ready);
    assert.deepEqual(ready.data.restore_required_ids, []); assert.deepEqual(ready.data.preserved_omission_ids, [state.offerings['09104'].id]);
    await fillVerification(admin, ready.data, '-PDF-PAGE-2');
    await capture(admin, 'admin-ocr-import-pdf', false, '#ocr-import-preview');
    const beforePdf = academicSnapshot();
    const pdfCommit = await commitFromUi(admin);
    assert.equal(pdfCommit.status, 200); await admin.waitForURL(url => url.pathname === '/admin/academic-routing');
    const afterPdf = academicSnapshot(); assertPreserved(beforePdf, afterPdf);
    assert.equal(loadFrom(afterPdf).enrollment_revision, 3);
    assert.deepEqual(afterPdf.study_load_items.map(row => [row.id, row.class_offering_id, row.enrollment_status]), beforePdf.study_load_items.map(row => [row.id, row.class_offering_id, row.enrollment_status]));
    assert.deepEqual(afterPdf.consultation_requests, beforePdf.consultation_requests);
    results.push('Actual PDF page 2 recognition is measured independently; selected-page verification preserves all existing courses, item identities and new request history.');

    await open(admin, importPath);
    const toExpire = await jsonPost(admin, '/preview', ready.input); assertReady({ status: toExpire.status, data: toExpire.json });
    const beforeExpiry = academicSnapshot();
    assert.equal(fixtureAction('expire-preview', createHash('sha256').update(toExpire.json.preview_token).digest('hex')).fixture_preview_expired, true);
    const expired = await jsonPost(admin, '/commit', commitInput(toExpire.json)); assert.equal(expired.status, 409); unchanged(beforeExpiry);
    await open(secondAdmin, importPath);
    const toRevoke = await jsonPost(secondAdmin, '/preview', ready.input); assertReady({ status: toRevoke.status, data: toRevoke.json });
    const beforeRevoke = academicSnapshot(); assert.equal(fixtureAction('revoke-second-admin').fixture_admin_deactivated, true);
    const revoked = await jsonPost(secondAdmin, '/commit', commitInput(toRevoke.json)); assert.ok([403, 200].includes(revoked.status));
    assert.ok(revoked.status === 403 || revoked.redirected, 'Revoked Admin must be denied or redirected to sign in.'); unchanged(beforeRevoke);
    results.push('Exact-fixture-only state controls expire one encrypted preview and deactivate the synthetic second Admin; both previously valid commits are denied without academic writes.');

    const referencePreview = await jsonPost(admin, '/preview', ready.input); assertReady({ status: referencePreview.status, data: referencePreview.json });
    const editor = await pageFor(admin.context());
    await open(editor, '/admin/academic-routing?tab=offerings&edit=' + state.offerings['09102'].id);
    await editor.locator('#class-instructor').selectOption(String(state.offerings['09104'].instructor_id));
    await submit(editor, editor.getByRole('button', { name: 'Save instructor', exact: true }));
    const afterReferenceEdit = academicSnapshot();
    assert.equal(afterReferenceEdit.class_offerings.find(row => row.id === state.offerings['09102'].id).schedule_revision, 2);
    const changedReference = await jsonPost(admin, '/commit', commitInput(referencePreview.json)); assert.equal(changedReference.status, 409); unchanged(afterReferenceEdit);
    assert.equal(afterReferenceEdit.consultation_requests.find(row => row.id === createdRequest.id).assigned_faculty_id, state.offerings[expected.request_subject].instructor_id);
    results.push('An ordinary authorized instructor reassignment invalidates the earlier import preview and preserves the already-routed request’s historical faculty.');

    for (const [page, email] of [[student, null], [faculty, null], [await pageFor(), 'dean@consulta.ai'], [await pageFor(), 'guidance@consulta.ai']]) {
        if (email) await login(page, email);
        const before = academicSnapshot(); const response = await page.goto(base + importPath); assert.equal(response.status(), 403);
        // Dashboard supplies the normal CSRF token for a wrong-role POST.
        await open(page, email === 'dean@consulta.ai' ? '/dean/dashboard' : email === 'guidance@consulta.ai' ? '/guidance-sao/dashboard' : page === student ? '/student/dashboard' : '/faculty/dashboard');
        const denied = await jsonPost(page, '/preview', ready.input); assert.equal(denied.status, 403); unchanged(before);
    }
    results.push('Student, Faculty, Dean and Guidance cannot open the import screen or submit a preview.');

    await open(admin, importPath); await admin.locator('#ocr-import-student').selectOption(String(state.student_id));
    const [sampleParse] = await Promise.all([admin.waitForResponse(response => response.url().endsWith(importPath + '/parse'), { timeout: 180000 }), admin.locator('#ocr-sample').click()]);
    assert.equal(sampleParse.status(), 200);
    await admin.waitForFunction(() => document.querySelector('#study-load-ocr').getAttribute('aria-busy') === 'false');
    await correct(admin, 'public-sample-corrected-for-rejection');
    const samplePreview = await preview(admin); assert.ok(samplePreview.status === 422 || samplePreview.data.ready === false);
    assert.deepEqual(academicSnapshot().owner_draft_hashes, initial.owner_draft_hashes);
    results.push('The public sample remains blocked from verification even after its editable fields match the test catalog; both owner draft files remain unchanged.');

    await open(admin, importPath); await admin.setViewportSize({ width: 390, height: 844 });
    await admin.locator('#ocr-import-student').selectOption(String(state.student_id));
    await readSource(admin, 'study-load.png', 'image-mobile');
    ready = await preview(admin); assertReady(ready);
    assert.equal(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
    await capture(admin, 'admin-ocr-import-mobile', true);
    await open(student, '/student/study-load'); await student.setViewportSize({ width: 390, height: 844 });
    assert.equal(await student.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
    await capture(student, 'student-ocr-import-load-mobile', true);
    results.push('Admin review and student verified load remain usable at 390px without page overflow.');
    assert.ok(!requests.some(request => request.path.endsWith('/recognize') || request.contentType.includes('multipart/form-data')), 'Standard recognition must not upload source files.');
    assert.deepEqual(errors, []); assert.deepEqual(external, []); assert.deepEqual(serverFailures, []);
    await writeFile(path.join(output, 'final-records.json'), JSON.stringify(readFixture(), null, 2));
} catch (error) {
    await writeFile(path.join(output, 'failure.json'), JSON.stringify({ error: error.message, stack: error.stack, results, errors, external, serverFailures }, null, 2));
    throw error;
} finally {
    await writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ passed: results, checks: results.length, errors, external, serverFailures, screenshots,
        recognition: recognition.map(({ observed, corrected, corrections, ...summary }) => summary), requests }, null, 2));
    await Promise.all(contexts.map(context => context.close())); await browser.close();
}
console.log(JSON.stringify({ checks: results.length, screenshots: screenshots.length, errors: errors.length, external: external.length, output }));
