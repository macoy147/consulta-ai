import assert from 'node:assert/strict';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const root = process.env.RECOVERY_ROOT;
const phase = process.argv[2];
const base = 'http://127.0.0.1:8374';
if (!root || process.env.RECOVERY_STAGE !== 'restored' || process.env.RECOVERY_DISPOSABLE !== '1'
    || !['before-restart', 'after-restart'].includes(phase) || !root.replaceAll('\\', '/').includes('/.tmp/recovery-20260921/run-')) throw new Error('A restored disposable fixture is required.');
const fixture = JSON.parse(await readFile(path.join(root, 'fixture.json'), 'utf8'));
const output = path.join(root, 'browser');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.RECOVERY_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const contexts = [];
const checks = [];
const errors = [];
const external = [];
async function account(email, role, state = null) {
    const prefix = role === 'guidance' ? 'guidance-sao' : role;
    const context = await browser.newContext({ viewport: { width: 1440, height: 1050 }, ...(state ? { storageState: state } : {}) });
    contexts.push(context);
    await context.route('**/*', handler => {
        const url = new URL(handler.request().url());
        if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.origin); return handler.abort(); }
        return handler.continue();
    });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    if (!state) {
        await page.goto(base + '/login');
        await page.locator('[name=email]').fill(email);
        await page.locator('[name=password]').fill('password123');
        await Promise.all([page.waitForURL(base + '/' + prefix + '/dashboard'), page.locator('button[type=submit]').click()]);
    } else {
        const response = await page.goto(base + '/' + prefix + '/dashboard');
        assert.equal(response.status(), 200);
        assert.equal(page.url(), base + '/' + prefix + '/dashboard');
    }
    return page;
}
async function ownDraft(page, faculty) {
    const route = faculty ? '/faculty/teaching-load/ocr' : '/student/study-load/ocr';
    const field = faculty ? '#ocr-faculty_name' : '#ocr-student_name';
    const marker = faculty ? 'Recovery Faculty Marker' : 'Recovery Student Marker';
    assert.equal((await page.goto(base + route)).status(), 200);
    await page.waitForFunction(({ field, marker }) => document.querySelector(field)?.value === marker, { field, marker });
    assert.equal(await page.locator(field).inputValue(), marker);
    assert.equal(await page.locator('#ocr-subjects tr').count(), 1);
}
try {
    const pages = {};
    for (const role of ['student', 'faculty', 'dean', 'guidance', 'admin']) {
        const state = path.join(output, role + '-session.json');
        pages[role] = await account(role + '@consulta.ai', role, phase === 'after-restart' ? state : null);
        const response = await pages[role].goto(base + '/profile');
        assert.equal(response.status(), 200);
        if (phase === 'before-restart') await pages[role].context().storageState({ path: state });
        checks.push(role + ': ' + (phase === 'after-restart' ? 'existing session survives restored-server restart' : 'sign-in and profile navigation work after restore'));
    }
    await ownDraft(pages.student, false);
    await ownDraft(pages.faculty, true);
    checks.push('Both owners recover their private OCR drafts and subject rows.');
    for (const [role, expected, excluded] of [
        ['student', 'Recovery current-key plan marker', 'Recovery previous-key private details marker'],
        ['faculty', 'Recovery current-key task marker', 'Recovery guidance private marker'],
        ['dean', 'Recovery previous-key private details marker', 'Recovery guidance private marker'],
        ['guidance', 'Recovery guidance private marker', 'Recovery previous-key private details marker'],
    ]) {
        const prefix = role === 'guidance' ? 'guidance-sao' : role;
        assert.equal((await pages[role].goto(base + '/' + prefix + '/cases/' + fixture.case_id)).status(), 200);
        const body = await pages[role].locator('body').textContent();
        assert.ok(body.includes(expected));
        assert.ok(!body.includes(excluded));
    }
    checks.push('Current-key plans and office records and previous-key Dean records decrypt for their authorized audiences.');
    for (const [role, route] of [['student', '/faculty/teaching-load/ocr'], ['faculty', '/student/study-load/ocr'], ['admin', '/student/study-load/ocr']]) {
        assert.equal((await pages[role].goto(base + route)).status(), 403);
    }
    checks.push('Restored account roles still deny another role’s OCR workspace.');
    if (phase === 'before-restart') {
        for (const [email, role, route] of [['student2@consulta.ai', 'student', '/student/study-load/ocr'], ['faculty2@consulta.ai', 'faculty', '/faculty/teaching-load/ocr']]) {
            const page = await account(email, role);
            await page.goto(base + route + '?user_id=' + fixture.student_id + '&faculty_id=' + fixture.faculty_id);
            assert.equal(JSON.parse(await page.locator('#ocr-initial-draft').textContent()), null);
        }
        checks.push('Other users of the same role cannot select another owner’s private OCR draft.');
    }
    const anonymous = await browser.newContext();
    contexts.push(anonymous);
    for (const uri of ['/storage/ocr/study-load/' + fixture.student_id + '/draft.json',
        '/storage/app/private/ocr/study-load/' + fixture.student_id + '/draft.json',
        '/storage/ocr/teaching-load/' + fixture.faculty_id + '/draft.json']) {
        const response = await anonymous.request.get(base + uri);
        assert.ok([403, 404].includes(response.status()));
        assert.ok(!(await response.text()).includes('Recovery Student Marker'));
        assert.ok(!(await response.text()).includes('Recovery Faculty Marker'));
    }
    checks.push('Private OCR files cannot be downloaded through public storage URLs.');
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    const result = { phase, checks, errors, external, fictional_only: true };
    await writeFile(path.join(output, phase + '.json'), JSON.stringify(result, null, 2));
    console.log(JSON.stringify({ phase, checks: checks.length, errors, external }));
} finally {
    await Promise.all(contexts.map(context => context.close()));
    await browser.close();
}
