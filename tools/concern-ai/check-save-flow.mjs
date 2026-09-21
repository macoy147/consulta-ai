import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const base = process.env.CONCERN_E2E_BASE_URL;
const output = process.env.CONCERN_E2E_OUTPUT;
const id = process.env.CONCERN_E2E_REQUEST_ID;
if (!base || !output || !id || process.env.CONCERN_E2E_DISPOSABLE !== '1') throw new Error('Explicit disposable fixture required.');
const origin = new URL(base);
if (!['127.0.0.1', 'localhost'].includes(origin.hostname) || ['8000', '8001', '8002'].includes(origin.port) || !/^\d+$/.test(id)) throw new Error('Working databases are forbidden.');
const browser = await chromium.launch({ executablePath: process.env.CONCERN_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 1100 } });
const page = await context.newPage();
const errors = [];
const external = [];
page.on('pageerror', error => errors.push(error.message));
await context.route('**/*', route => {
    const url = new URL(route.request().url());
    if (['http:', 'https:'].includes(url.protocol) && url.origin !== origin.origin) { external.push(url.origin); return route.abort(); }
    return route.continue();
});
await mkdir(output, { recursive: true });
try {
    await page.goto(`${base}/login`);
    await page.locator('[name=email]').fill(process.env.CONCERN_E2E_FACULTY_EMAIL || 'faculty@consulta.ai');
    await page.locator('[name=password]').fill(process.env.CONCERN_E2E_PASSWORD || 'password123');
    await Promise.all([page.waitForURL('**/faculty/dashboard'), page.locator('button[type=submit]').click()]);
    const requestUrl = `${base}/faculty/requests/${id}`;
    await page.goto(requestUrl);
    const stale = await context.newPage();
    await stale.goto(requestUrl);
    const endpoint = `${requestUrl}/analyze`;
    const pending = page.waitForResponse(response => response.url() === endpoint, { timeout: 180000 });
    await page.locator('#concern-ai-analyze').click();
    const response = await pending;
    assert.equal(response.status(), 200);
    const result = await response.json();
    await page.waitForFunction(() => document.getElementById('concern-ai-review').getAttribute('aria-busy') === 'false');
    await page.locator('#concern-ai-review').screenshot({ path: path.join(output, 'faculty-concern-ai.png') });
    await page.screenshot({ path: path.join(output, 'faculty-request-show.jpg'), fullPage: true, type: 'jpeg', quality: 86 });
    const usedSuggestion = result.usable_category && !result.category.uncertain;
    if (usedSuggestion) await page.locator('#concern-ai-use').click();
    else await page.locator('#concern-review-details').evaluate(details => { details.open = true; });
    // The fictional subject concern is reviewed against its source, even if the model was uncertain.
    await page.locator('#concern-review-category').selectOption({ label: 'Subject Consultation' });
    await page.locator('#concern-review-priority').selectOption('Normal');
    await page.locator('#concern-review-notes').fill('Reviewed the original academic concern and confirmed subject consultation at normal priority.');
    await Promise.all([page.waitForNavigation(), page.locator('#concern-review-form button[type=submit], #concern-review-form button').last().click()]);
    assert.ok((await page.locator('body').innerText()).includes('Assessment review saved.'));
    assert.equal(await page.locator('#concern-ai-review').count(), 0);
    await page.reload();
    assert.ok((await page.locator('body').innerText()).includes('Faculty review recorded:'));
    await stale.locator('#concern-review-details').evaluate(details => { details.open = true; });
    await stale.locator('#concern-review-priority').selectOption('Low');
    await stale.locator('#concern-review-notes').fill('Outdated browser tab attempts to replace the saved review.');
    const staleResponse = stale.waitForResponse(item => item.url() === `${requestUrl}/review` && item.request().method() === 'POST');
    await stale.locator('#concern-review-form button').last().click();
    assert.equal((await staleResponse).status(), 409);
    await page.reload();
    assert.ok((await page.locator('body').innerText()).includes('Official priority: Normal.'));
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    await writeFile(path.join(output, 'save-flow-results.json'), JSON.stringify({ actualInference: result, usedSuggestion, checks: ['actual analysis', 'explicit reviewed correction and save', 'reload persistence', 'stale second tab rejected'], errors, external }, null, 2));
    console.log(JSON.stringify({ checks: 4, usedSuggestion, output }));
} finally { await browser.close(); }
