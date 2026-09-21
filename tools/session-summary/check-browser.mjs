import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const base = process.env.SUMMARY_E2E_BASE_URL;
const output = process.env.SUMMARY_E2E_OUTPUT;
const id = process.env.SUMMARY_E2E_CASE_ID;
if (!base || !output || !/^\d+$/.test(id || '') || process.env.SUMMARY_E2E_DISPOSABLE !== '1') throw new Error('Explicit fictional disposable fixture required.');
const origin = new URL(base);
if (!['127.0.0.1', 'localhost'].includes(origin.hostname) || ['8000', '8001', '8002'].includes(origin.port)) throw new Error('Working application ports forbidden.');
const browser = await chromium.launch({headless: true, executablePath: process.env.SUMMARY_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
const context = await browser.newContext({viewport: {width: 1440, height: 1050}});
const page = await context.newPage();
const errors = [], external = [], checks = [], mutations = [];
page.on('pageerror', error => errors.push(error.message));
page.on('request', request => { if (request.method() === 'POST' && !request.url().endsWith('/login') && !request.url().endsWith('/summary-preview')) mutations.push(request.url()); });
await context.route('**/*', route => {
    const url = new URL(route.request().url());
    if (['http:', 'https:'].includes(url.protocol) && url.origin !== origin.origin) { external.push(url.origin); return route.abort(); }
    return route.continue();
});
const notes = 'The student asked about the project rubric.\nFaculty reviewed the rubric with the student.\nThe student agreed to revise the project outline.\nA follow-up review is planned for Friday.';
const endpoint = `${base}/workflow/cases/${id}/summary-preview`;
const fields = {concern: [notes.split('\n')[0]], discussion: [notes.split('\n')[1]], actions: [notes.split('\n')[2]], follow_up: [notes.split('\n')[3]]};
const labels = {concern: 'Concern', discussion: 'Discussion', actions: 'Actions discussed', follow_up: 'Follow-up notes'};
const synthetic = {sections: fields, content: Object.entries(labels).map(([key, label]) => `${label}\n${fields[key].join('\n')}`).join('\n\n'), review_required: true};
await mkdir(output, {recursive: true});
const busyDone = () => page.waitForFunction(() => !document.getElementById('session-summary').hasAttribute('aria-busy'));
async function syntheticResponse(status, response, delay = 0) {
    await page.route(endpoint, async route => {
        if (delay) await new Promise(resolve => setTimeout(resolve, delay));
        await route.fulfill({status, contentType: 'application/json', body: JSON.stringify(response)}).catch(() => {});
    }, {times: 1});
}
try {
    await page.goto(`${base}/login`);
    await page.locator('[name=email]').fill(process.env.SUMMARY_E2E_FACULTY_EMAIL || 'faculty@consulta.ai');
    await page.locator('[name=password]').fill(process.env.SUMMARY_E2E_PASSWORD || 'password123');
    await Promise.all([page.waitForURL('**/faculty/dashboard'), page.locator('button[type=submit]').click()]);
    await page.goto(`${base}/faculty/cases/${id}`);
    await page.locator('#note-content').fill(notes);
    const actualResponse = page.waitForResponse(response => response.url() === endpoint, {timeout: 180000});
    await page.locator('#summary-generate').click();
    const response = await actualResponse;
    assert.equal(response.status(), 200, 'Real local summary inference must succeed.');
    const actual = await response.json();
    assert.equal(actual.review_required, true); assert.ok(actual.selected_count > 0);
    for (const values of Object.values(actual.sections)) for (const value of values) assert.ok(notes.includes(value));
    await busyDone();
    assert.equal(await page.locator('#note-content').inputValue(), notes);
    assert.equal(await page.locator('#summary-use').isDisabled(), true);
    await page.locator('#session-summary').screenshot({path: path.join(output, 'faculty-summary-draft.png')});
    await writeFile(path.join(output, 'actual-summary.json'), JSON.stringify(actual, null, 2));
    checks.push('Actual offline model returns source passages; preview does not change or save documentation.');

    await page.locator('#summary-reviewed').check(); await page.locator('#summary-use').click();
    assert.equal(await page.locator('#note-content').inputValue(), actual.content);
    await page.locator('#summary-undo').click();
    assert.equal(await page.locator('#note-content').inputValue(), notes);
    checks.push('Explicit source comparison enables applying a draft; restore recovers original notes.');

    await syntheticResponse(200, synthetic, 700);
    await page.locator('#summary-generate').click(); await page.locator('#summary-cancel').click();
    await page.waitForTimeout(1000);
    assert.equal(await page.locator('#summary-preview').isHidden(), true);
    assert.equal(await page.locator('#note-content').inputValue(), notes);
    checks.push('Cancelled late response cannot replace notes or reopen the draft.');

    await syntheticResponse(200, synthetic, 700); await page.locator('#summary-generate').click();
    await page.locator('#note-content').fill(`${notes}\nStaff added another observation.`);
    await page.waitForTimeout(1000);
    assert.equal(await page.locator('#summary-preview').isHidden(), true);
    assert.ok((await page.locator('#note-content').inputValue()).endsWith('observation.'));
    checks.push('Editing during inference discards an outdated draft.');

    await page.locator('#note-content').fill(notes);
    await syntheticResponse(503, {message: 'Summary drafting is unavailable.'});
    await page.locator('#summary-generate').click(); await busyDone();
    assert.equal(await page.locator('#note-content').inputValue(), notes);
    assert.equal(await page.locator('#summary-preview').isHidden(), true);
    await syntheticResponse(200, {...synthetic, content: 'Invented follow-up next Tuesday.'});
    await page.locator('#summary-generate').click(); await busyDone();
    assert.equal(await page.locator('#summary-preview').isHidden(), true);
    checks.push('Unavailable and unverifiable results preserve the manual notes.');

    await syntheticResponse(200, synthetic); await page.locator('#summary-generate').click(); await busyDone();
    await page.setViewportSize({width: 390, height: 844});
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
    await page.locator('#session-summary').screenshot({path: path.join(output, 'faculty-summary-mobile.png')});
    await page.setViewportSize({width: 1440, height: 1050});
    checks.push('Draft review and controls fit a mobile viewport.');
    assert.deepEqual(mutations, []);

    // Save the actual-model result through the normal documentation form, after deliberate review.
    await page.locator('#note-content').fill(actual.content);
    await page.locator('#note-title').fill('Reviewed fictional consultation summary');
    await page.locator('#note-visibility').selectOption('restricted');
    const saved = page.waitForResponse(item => item.url().endsWith(`/workflow/cases/${id}/notes`) && item.request().method() === 'POST');
    await page.getByRole('button', {name: 'Save documentation', exact: true}).click();
    assert.equal((await saved).status(), 302);
    await page.waitForLoadState(); await page.reload();
    assert.ok((await page.locator('body').innerText()).includes('Reviewed fictional consultation summary'));
    assert.equal(mutations.length, 1);
    checks.push('Reviewed actual draft persists only through explicit restricted documentation save.');

    const student = await browser.newContext();
    await student.route('**/*', route => new URL(route.request().url()).origin === origin.origin ? route.continue() : route.abort());
    const studentPage = await student.newPage();
    await studentPage.goto(`${base}/login`); await studentPage.locator('[name=email]').fill('student@consulta.ai');
    await studentPage.locator('[name=password]').fill(process.env.SUMMARY_E2E_PASSWORD || 'password123');
    await Promise.all([studentPage.waitForURL('**/student/dashboard'), studentPage.locator('button[type=submit]').click()]);
    await studentPage.goto(`${base}/student/cases/${id}`);
    assert.ok(!(await studentPage.locator('body').innerText()).includes('Reviewed fictional consultation summary'));
    assert.equal(await studentPage.locator('#session-summary').count(), 0);
    await student.close();
    checks.push('Student cannot see the private note or summary controls.');
    assert.deepEqual(errors, []); assert.deepEqual(external, []);
    await writeFile(path.join(output, 'browser-results.json'), JSON.stringify({checks, actualInference: true, syntheticBoundaryChecks: true, errors, external, mutations: mutations.length}, null, 2));
    console.log(JSON.stringify({passed: checks.length, output}));
} finally { await browser.close(); }
