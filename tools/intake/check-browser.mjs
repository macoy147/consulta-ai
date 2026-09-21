import assert from 'node:assert/strict';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const base = process.env.INTAKE_E2E_BASE_URL;
const output = process.env.INTAKE_E2E_OUTPUT;
if (!base || !output || !process.env.INTAKE_E2E_FIXTURE || process.env.INTAKE_E2E_DISPOSABLE !== '1') {
    throw new Error('A disposable fictional intake fixture is required.');
}
const origin = new URL(base);
if (!['127.0.0.1', 'localhost'].includes(origin.hostname) || ['8000', '8001', '8002'].includes(origin.port)) {
    throw new Error('Working application ports are forbidden.');
}
const fixture = JSON.parse(await readFile(process.env.INTAKE_E2E_FIXTURE, 'utf8'));
const browser = await chromium.launch({ executablePath: process.env.INTAKE_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const contexts = [];
const errors = [];
const external = [];
const checks = [];
const requests = {};
await mkdir(output, { recursive: true });

async function login(email, route) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1050 } });
    contexts.push(context);
    await context.route('**/*', handler => {
        const url = new URL(handler.request().url());
        if (['http:', 'https:'].includes(url.protocol) && !['127.0.0.1', 'localhost'].includes(url.hostname)) {
            external.push(url.origin);
            return handler.abort();
        }
        return handler.continue();
    });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(`${base}/login`);
    await page.locator('[name=email]').fill(email);
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL(`${base}/${route}/dashboard`), page.locator('button[type=submit]').click()]);
    return page;
}

async function submitConcern(page, title, subjectId = '') {
    await page.goto(`${base}/student/requests/create`);
    await page.locator('[name=study_load_item_id]').selectOption(String(subjectId));
    await page.locator('[name=concern_title]').fill(title);
    await page.locator('[name=concern_description]').fill(subjectId
        ? 'Please help me understand the lesson for my verified class.'
        : 'I would like to arrange a general consultation with an adviser.');
    await page.locator('[name=privacy_acknowledgment]').check();
    await Promise.all([page.waitForNavigation(), page.locator('#request-form button[type=submit], #request-form button:not([type])').click()]);
}

try {
    const admin = await login('admin@consulta.ai', 'admin');
    await admin.goto(`${base}/admin/academic-routing`);
    await admin.getByRole('link', { name: 'Intake recipients', exact: true }).click();
    const selector = `form[action="${base}/admin/academic-routing/intake/${fixture.slot_id}"]`;
    const initial = admin.locator(selector);
    if (await initial.locator('[name=mode]').inputValue() !== 'single_eligible') {
        await initial.locator('[name=mode]').selectOption('single_eligible');
        await Promise.all([admin.waitForNavigation(), initial.getByRole('button', { name: 'Save assignment' }).click()]);
    }
    const initialRevision = Number(await admin.locator(selector).locator('[name=revision]').inputValue());
    assert.match(await admin.locator('body').textContent(), /Assignment required/);
    const student = await login('student@consulta.ai', 'student');
    await submitConcern(student, 'Fictional ambiguous intake request');
    assert.match(student.url(), /\/student\/requests\/create$/);
    assert.match(await student.locator('body').textContent(), /intake recipient has not been uniquely assigned/);
    checks.push('Two eligible advisers block intake without selecting an arbitrary account.');

    const stale = await admin.context().newPage();
    await stale.goto(`${base}/admin/academic-routing/intake`);
    const form = admin.locator(selector);
    await form.locator('[name=mode]').selectOption('assigned');
    await form.locator('[name=recipient_user_id]').selectOption(String(fixture.designated_id));
    await Promise.all([admin.waitForNavigation(), form.getByRole('button', { name: 'Save assignment' }).click()]);
    assert.match(await admin.locator('body').textContent(), /Intake assignment updated/);
    const saved = admin.locator(selector);
    assert.equal(Number(await saved.locator('[name=revision]').inputValue()), initialRevision + 1);
    assert.equal(await saved.locator('[name=recipient_user_id]').inputValue(), String(fixture.designated_id));
    checks.push('Administrator explicitly designates the intended adviser among multiple eligible accounts.');
    const staleForm = stale.locator(selector);
    await staleForm.locator('[name=mode]').selectOption('disabled');
    await Promise.all([stale.waitForNavigation(), staleForm.getByRole('button', { name: 'Save assignment' }).click()]);
    assert.match(await stale.locator('body').textContent(), /assignment changed/);
    await stale.close();
    checks.push('A stale administration form cannot overwrite the new assignment.');

    const generalTitle = 'Fictional designated adviser request';
    await submitConcern(student, generalTitle);
    assert.match(student.url(), /\/student\/requests\/\d+$/);
    requests.general = Number(student.url().split('/').at(-1));
    assert.match(await student.locator('body').textContent(), /Directed to the designated Faculty Adviser account/);
    checks.push('A new general request reaches the explicitly designated adviser.');

    const originalFaculty = await login('faculty@consulta.ai', 'faculty');
    const denied = await originalFaculty.goto(`${base}/faculty/requests/${requests.general}`);
    assert.equal(denied.status(), 403);
    const designated = await login('faculty2@consulta.ai', 'faculty');
    const allowed = await designated.goto(`${base}/faculty/requests/${requests.general}`);
    assert.equal(allowed.status(), 200);
    assert.match(await designated.locator('body').textContent(), /Fictional designated adviser request/);
    checks.push('Only the assigned adviser can open the newly routed academic request.');

    await submitConcern(student, 'Fictional verified subject request', fixture.subject_item_id);
    assert.match(student.url(), /\/student\/requests\/\d+$/);
    requests.subject = Number(student.url().split('/').at(-1));
    assert.match(await student.locator('body').textContent(), /Matched through the current verified study load/);
    assert.equal((await originalFaculty.goto(`${base}/faculty/requests/${requests.subject}`)).status(), 200);
    assert.equal((await designated.goto(`${base}/faculty/requests/${requests.subject}`)).status(), 403);
    checks.push('A verified subject request retains its exact class instructor.');

    const deniedConfiguration = await student.goto(`${base}/admin/academic-routing/intake`);
    assert.equal(deniedConfiguration.status(), 403);
    await admin.goto(`${base}/admin/academic-routing/intake`);
    assert.doesNotMatch(await admin.locator('body').textContent(), /Fictional designated adviser request|Fictional verified subject request/);
    checks.push('Student accounts cannot read intake configuration, and the administration page contains no concern content.');
    await admin.screenshot({ path: path.join(output, 'admin-intake-desktop.png'), fullPage: true });
    await admin.setViewportSize({ width: 390, height: 844 });
    await admin.waitForFunction(() => document.querySelector('.sidebar').getBoundingClientRect().right <= 1);
    const dimensions = await admin.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth }));
    assert.ok(dimensions.scroll <= dimensions.width + 1);
    await admin.screenshot({ path: path.join(output, 'admin-intake-mobile.png'), fullPage: true });
    checks.push('Intake controls fit desktop and mobile layouts.');
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    await writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ checks, requests, errors, external }, null, 2));
    console.log(JSON.stringify({ checks: checks.length, requests, errors, external }, null, 2));
} finally {
    await Promise.all(contexts.map(context => context.close()));
    await browser.close();
}
