import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

// The actual inference check is separate from intercepted UI boundary cases.
// Run only against a fictional, disposable fixture. This helper never saves a review.
const base = process.env.CONCERN_E2E_BASE_URL;
const output = process.env.CONCERN_E2E_OUTPUT;
const requestId = process.env.CONCERN_E2E_REQUEST_ID;
if (!base || !output || !requestId || process.env.CONCERN_E2E_DISPOSABLE !== '1') {
    throw new Error('Set CONCERN_E2E_BASE_URL, CONCERN_E2E_OUTPUT, CONCERN_E2E_REQUEST_ID and CONCERN_E2E_DISPOSABLE=1.');
}
const url = new URL(base);
if (!['127.0.0.1', 'localhost'].includes(url.hostname) || ['8000', '8001', '8002'].includes(url.port) || !/^\d+$/.test(requestId)) {
    throw new Error('Use a disposable loopback fixture outside working application ports.');
}
const email = process.env.CONCERN_E2E_FACULTY_EMAIL || 'faculty@consulta.ai';
const password = process.env.CONCERN_E2E_PASSWORD || 'password123';
const browser = await chromium.launch({
    executablePath: process.env.CONCERN_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    headless: true,
});
const context = await browser.newContext({ viewport: { width: 1440, height: 1050 } });
const page = await context.newPage();
const results = [];
const errors = [];
const external = [];
const writes = [];
const endpoint = `${base}/faculty/requests/${requestId}/analyze`;
const requestPage = `${base}/faculty/requests/${requestId}`;
page.on('pageerror', error => errors.push(error.message));
page.on('request', request => {
    if (request.method() === 'POST' && !['/login', '/analyze'].some(suffix => request.url().endsWith(suffix))) writes.push(request.url());
});
await context.route('**/*', route => {
    const remote = new URL(route.request().url());
    if (['https:', 'http:'].includes(remote.protocol) && !['127.0.0.1', 'localhost'].includes(remote.hostname)) {
        external.push(remote.origin);
        return route.abort();
    }
    return route.continue();
});
await mkdir(output, { recursive: true });

async function analyzeWithResponse(status, data) {
    await page.route(endpoint, route => route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(data) }), { times: 1 });
    await Promise.all([page.waitForResponse(response => response.url() === endpoint), page.locator('#concern-ai-analyze').click()]);
    await page.waitForFunction(() => document.getElementById('concern-ai-review').getAttribute('aria-busy') === 'false');
}
async function snapshotForm() {
    return page.locator('#concern-review-form').evaluate(form => ({
        category: form.elements.namedItem('concern_category_id').value,
        priority: form.elements.namedItem('priority').value,
        notes: form.elements.namedItem('review_notes').value,
    }));
}

try {
    await page.goto(`${base}/login`);
    await page.locator('[name=email]').fill(email);
    await page.locator('[name=password]').fill(password);
    await Promise.all([page.waitForURL('**/faculty/dashboard'), page.locator('button[type=submit]').click()]);
    await page.goto(requestPage);
    assert.equal(await page.locator('#concern-ai-review').count(), 1);
    const original = await snapshotForm();

    // Real backend and pinned models. No interception exists for this request.
    const actualResponse = page.waitForResponse(response => response.url() === endpoint, { timeout: 240000 });
    await page.locator('#concern-ai-analyze').click();
    const response = await actualResponse;
    assert.equal(response.status(), 200, 'Actual inference must be available on the disposable fixture.');
    const actual = await response.json();
    assert.equal(actual.review_required, true);
    assert.equal(typeof actual.models?.classification?.id, 'string');
    assert.equal(typeof actual.models?.classification?.revision, 'string');
    assert.equal(typeof actual.models?.sentiment?.id, 'string');
    assert.equal(typeof actual.models?.sentiment?.revision, 'string');
    await page.waitForFunction(() => !document.getElementById('concern-ai-result').hidden);
    await page.waitForFunction(() => document.getElementById('concern-ai-review').getAttribute('aria-busy') === 'false');
    assert.equal(await page.locator('#concern-ai-category').textContent(), actual.category.uncertain ? 'Uncertain' : actual.category.name);
    assert.equal(await page.locator('#concern-ai-sentiment').textContent(), actual.sentiment.uncertain ? 'Uncertain' : actual.sentiment.label);
    assert.equal(await page.locator('#concern-ai-priority').textContent(), actual.priority.label);
    assert.deepEqual(await snapshotForm(), original);
    assert.equal(await page.locator('#concern-ai-use').isDisabled(), !actual.usable_category || actual.category.uncertain || actual.truncated);
    await writeFile(path.join(output, 'actual-inference.json'), JSON.stringify(actual, null, 2));
    await page.locator('#concern-ai-review').screenshot({ path: path.join(output, 'actual-inference.png') });
    results.push('Actual local model inference renders review-only category, sentiment and rule priority without changing the form.');

    // Explicitly synthetic response for deterministic UI safety checks.
    const category = await page.locator('#concern-review-category option').first().evaluate(option => ({ id: Number(option.value), name: option.textContent }));
    const suggested = {
        category: { ...category, code: 'fictional_category', score: 0.91, uncertain: false },
        sentiment: { label: 'Negative', score: 0.88 },
        priority: { label: 'High', score: 55, factors: ['Fictional review factor: +20.'] },
        review_required: true, usable_category: true, truncated: false,
        models: { classification: { id: 'synthetic-ui-check', revision: 'fixture' }, sentiment: { id: 'synthetic-ui-check', revision: 'fixture' } },
    };
    await analyzeWithResponse(200, suggested);
    assert.deepEqual(await snapshotForm(), original);
    await page.locator('#concern-ai-use').click();
    const applied = await snapshotForm();
    assert.equal(applied.category, String(category.id));
    assert.equal(applied.priority, 'High');
    assert.equal(applied.notes, '');
    assert.equal(await page.locator('#concern-review-details').getAttribute('open') !== null, true);
    assert.equal(await page.locator('#concern-review-notes').evaluate(element => element === document.activeElement), true);
    assert.match(await page.locator('#concern-ai-status').textContent(), /Not saved\. Review and save below\./);
    assert.equal(await page.locator('#concern-review-form').evaluate(form => form.checkValidity()), false);
    results.push('Synthetic usable suggestion copies only category and priority; a written reason and explicit save remain required.');

    await page.reload();
    await page.locator('#concern-review-details summary').click();
    await page.locator('#concern-review-notes').fill('A fictional faculty review in progress.');
    const manual = await snapshotForm();
    await analyzeWithResponse(200, suggested);
    assert.deepEqual(await snapshotForm(), manual);
    assert.equal(await page.locator('#concern-ai-use').isDisabled(), true);
    assert.match(await page.locator('#concern-ai-warning').textContent(), /unsaved review is unchanged/);
    await analyzeWithResponse(503, { message: 'Private implementation information must not render.' });
    assert.deepEqual(await snapshotForm(), manual);
    assert.match(await page.locator('#concern-ai-status').textContent(), /AI analysis unavailable/);
    assert.equal(await page.locator('#concern-ai-result').isVisible(), false);
    assert.equal((await page.locator('body').innerText()).includes('Private implementation information'), false);
    results.push('Unsaved manual edits survive synthetic success and service errors; response internals remain hidden.');

    await page.reload();
    await analyzeWithResponse(200, { ...suggested, category: { ...suggested.category, uncertain: true, score: 0.4 }, usable_category: false, truncated: true });
    assert.equal(await page.locator('#concern-ai-category').textContent(), 'Uncertain');
    assert.equal(await page.locator('#concern-ai-use').isDisabled(), true);
    assert.match(await page.locator('#concern-ai-warning').textContent(), /Only part of this concern/);
    await analyzeWithResponse(200, { ...suggested, truncated: true });
    assert.equal(await page.locator('#concern-ai-use').isDisabled(), true);
    assert.match(await page.locator('#concern-ai-warning').textContent(), /Only part of this concern/);
    results.push('Uncertain or truncated analysis requires manual review and cannot populate the review form.');
    await analyzeWithResponse(200, { ...suggested, sentiment: { label: 'positive', score: 0.35, uncertain: true } });
    assert.equal(await page.locator('#concern-ai-sentiment').textContent(), 'Uncertain');
    assert.match(await page.locator('#concern-ai-warning').textContent(), /Sentiment needs manual review/);
    assert.equal(await page.locator('#concern-ai-use').isEnabled(), true);
    results.push('Ambiguous sentiment is labeled uncertain without blocking an eligible category review.');

    await analyzeWithResponse(429, { message: 'busy' });
    assert.match(await page.locator('#concern-ai-status').textContent(), /busy/);
    assert.equal(await page.locator('#concern-ai-analyze').isEnabled(), true);
    await analyzeWithResponse(409, { message: 'stale' });
    assert.match(await page.locator('#concern-ai-status').textContent(), /request changed/);
    await analyzeWithResponse(200, { ...suggested, category: { ...suggested.category, score: '0.9' } });
    assert.match(await page.locator('#concern-ai-status').textContent(), /could not be read/);
    assert.equal(await page.locator('#concern-ai-result').isVisible(), false);
    for (const score of [-1, 101]) {
        await analyzeWithResponse(200, { ...suggested, priority: { ...suggested.priority, score } });
        assert.match(await page.locator('#concern-ai-status').textContent(), /could not be read/);
        assert.equal(await page.locator('#concern-ai-result').isVisible(), false);
    }
    results.push('Busy, stale and malformed responses release controls without presenting a usable result.');

    // Ignore AbortSignal intentionally so a late response really reaches the client promise.
    await page.evaluate(data => {
        const originalFetch = window.fetch;
        window.fetch = async (input, options) => {
            if (String(input).endsWith('/analyze')) {
                return new Promise(resolve => { window.__releaseConcernResult = () => resolve(new Response(JSON.stringify(data), { status: 200 })); });
            }
            return originalFetch(input, options);
        };
    }, suggested);
    await page.locator('#concern-ai-analyze').click();
    assert.equal(await page.locator('#concern-ai-analyze').isDisabled(), true);
    await page.locator('#concern-ai-cancel').click();
    await page.evaluate(() => window.__releaseConcernResult());
    assert.match(await page.locator('#concern-ai-status').textContent(), /cancelled/);
    assert.equal(await page.locator('#concern-ai-result').isVisible(), false);
    assert.deepEqual(await snapshotForm(), original);
    results.push('A late response after cancellation is discarded even when the transport ignores abort.');

    await page.reload();
    await analyzeWithResponse(200, { ...suggested, priority: { ...suggested.priority, factors: ['<img src=x onerror="window.injected=1">'] } });
    assert.equal(await page.locator('#concern-ai-factors img').count(), 0);
    assert.equal(await page.evaluate(() => window.injected), undefined);
    await page.setViewportSize({ width: 390, height: 844 });
    const width = await page.evaluate(() => ({ viewport: innerWidth, page: document.documentElement.scrollWidth }));
    assert.ok(width.page <= width.viewport + 1, 'No mobile horizontal overflow.');
    results.push('Result text is escaped and the review card fits the mobile viewport.');

    if (process.env.CONCERN_E2E_STUDENT_EMAIL) {
        const student = await browser.newContext();
        try {
            const studentPage = await student.newPage();
            await studentPage.goto(`${base}/login`);
            await studentPage.locator('[name=email]').fill(process.env.CONCERN_E2E_STUDENT_EMAIL);
            await studentPage.locator('[name=password]').fill(password);
            await Promise.all([studentPage.waitForURL('**/student/dashboard'), studentPage.locator('button[type=submit]').click()]);
            const studentResponse = await studentPage.goto(`${base}/student/requests/${requestId}`);
            assert.equal(studentResponse.status(), 200);
            assert.equal(await studentPage.locator('#concern-ai-review').count(), 0);
            results.push('The owner student cannot see the faculty AI review panel.');
        } finally { await student.close(); }
    }
    assert.deepEqual(writes, [], 'Analysis and preview must never submit a record change.');
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    await writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ results, errors, external, writes }, null, 2));
    console.log(JSON.stringify({ checks: results.length, output, results }, null, 2));
} finally {
    await context.close();
    await browser.close();
}
