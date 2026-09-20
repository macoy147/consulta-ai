import assert from 'node:assert/strict';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const configuredBase = process.env.OCR_E2E_BASE_URL;
const output = process.env.OCR_E2E_OUTPUT;
const target = configuredBase ? new URL(configuredBase) : null;
if (!target || !['127.0.0.1', 'localhost'].includes(target.hostname)
    || target.protocol !== 'http:' || target.username || target.password
    || process.env.OCR_E2E_ISOLATED !== 'true' || !output) {
    throw new Error('Use an explicitly isolated loopback fixture with OCR_E2E_BASE_URL, OCR_E2E_ISOLATED=true and OCR_E2E_OUTPUT.');
}
const base = target.origin;
await mkdir(output, { recursive: true });
const browser = await chromium.launch({
    executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    headless: true,
});
const context = await browser.newContext({
    viewport: { width: 1440, height: 1080 }, acceptDownloads: true, reducedMotion: 'reduce',
});
const errors = [], external = [], failures = [], checks = [], requests = [], expectedFailures = [];
let phase = 'actual-inference';
await context.route('**/*', (route) => {
    const url = new URL(route.request().url());
    if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) {
        external.push(url.href);
        return route.abort();
    }
    return route.continue();
});
const page = await context.newPage();
page.on('pageerror', (error) => errors.push(error.message));
page.on('request', (request) => {
    if (/\/ocr\/(recognize|parse|draft)$/.test(new URL(request.url()).pathname)) {
        requests.push({ phase, method: request.method(), url: request.url() });
    }
});
page.on('response', (response) => {
    if (response.status() >= 400) {
        const failure = { phase, status: response.status(), url: response.url() };
        if (phase === 'mock-unavailable' && response.status() === 503 && response.url().endsWith('/ocr/recognize')) expectedFailures.push(failure);
        else failures.push(failure);
    }
});
page.on('dialog', (dialog) => dialog.accept());

const waitForIdle = () => page.waitForFunction(() => document.getElementById('study-load-ocr').getAttribute('aria-busy') === 'false');
const currentReview = () => page.evaluate(() => ({
    fields: Object.fromEntries([...document.querySelectorAll('.ocr-field-grid input')].map((input) => [input.name, input.value])),
    subjects: [...document.querySelectorAll('#ocr-subjects tr')].map((row) => Object.fromEntries(
        [...row.querySelectorAll('input')].map((input) => [input.dataset.field, input.value]),
    )),
    rawText: document.getElementById('ocr-raw-text').value,
    reader: document.getElementById('ocr-result-reader').textContent,
    reviewed: document.getElementById('ocr-reviewed').checked,
}));
const expectedSubjects = [
    { edp_code: 'EDP-311-A', subject_code: 'IT311', type: 'LEC', units: '3', days: 'MWF', time: '08:00-09:00', room: 'LAB-1' },
    { edp_code: 'EDP-312-A', subject_code: 'IT312', type: 'LEC', units: '3', days: 'TTH', time: '09:00-10:30', room: 'LAB-2' },
    { edp_code: 'EDP-107-A', subject_code: 'GE107', type: 'LEC', units: '3', days: 'MWF', time: '10:00-11:00', room: 'R-301' },
];
const normalizeSubjects = (subjects) => subjects.map((subject) => Object.fromEntries(
    Object.entries(subject).map(([key, value]) => [key, String(value).trim().toUpperCase()]),
));
let actual;
try {
    await page.goto(base + '/login');
    await page.locator('[name=email]').fill('student@consulta.ai');
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL('**/student/dashboard'), page.getByRole('button', { name: 'Sign in', exact: true }).click()]);
    await page.getByRole('link', { name: 'Study-load OCR', exact: true }).click();
    assert.equal(await page.locator('#ocr-reader').inputValue(), 'tesseract');
    assert.equal(await page.locator('#ocr-reader option[value=trocr]').isDisabled(), false);
    await page.locator('#ocr-reader').selectOption('trocr');
    const started = Date.now();
    const recognitionPromise = page.waitForResponse((response) => response.url().endsWith('/ocr/recognize'), { timeout: 230000 });
    await page.locator('#ocr-sample').click();
    const recognition = await recognitionPromise;
    actual = await recognition.json();
    await writeFile(path.join(output, 'actual-trocr-response.json'), JSON.stringify({
        status: recognition.status(), elapsedMs: Date.now() - started, response: actual,
    }, null, 2));
    assert.equal(recognition.status(), 200, 'Actual TrOCR request must succeed; a mock does not satisfy this check.');
    assert.equal(actual.engine, 'trocr');
    assert.equal(actual.model, 'microsoft/trocr-small-printed');
    assert.equal(actual.revision, '04e994ab854b0089d4929f48c2b4dbe2ce78a340');
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.startsWith('Text read with TrOCR.'), undefined, { timeout: 5000 });
    await waitForIdle();
    const extracted = await currentReview();
    await writeFile(path.join(output, 'actual-trocr-review.json'), JSON.stringify(extracted, null, 2));
    assert.equal(extracted.rawText, actual.text.trim());
    assert.equal(extracted.reader, 'Read with TrOCR');
    assert.deepEqual(normalizeSubjects(extracted.subjects), expectedSubjects);
    assert.equal(extracted.reviewed, false);
    assert.equal(requests.filter((request) => request.url.endsWith('/ocr/parse')).length, 0);
    checks.push('Actual pinned TrOCR inference returned three subject rows and all 21 subject cells; original fields and raw text recorded before correction.');
    await page.screenshot({ path: path.join(output, 'trocr-raw-review-desktop.png'), fullPage: true, animations: 'disabled' });

    const draftRequestsBefore = requests.filter((request) => request.url.endsWith('/ocr/draft')).length;
    await page.locator('#ocr-save').click();
    await page.waitForTimeout(150);
    assert.equal(requests.filter((request) => request.url.endsWith('/ocr/draft')).length, draftRequestsBefore);
    await page.locator('#ocr-student_name').fill('Alex Sample');
    await page.locator('#ocr-reviewed').check();
    await page.locator('#ocr-student_id').fill('20000001');
    assert.equal(await page.locator('#ocr-reviewed').isChecked(), false);
    await page.locator('#ocr-reviewed').check();
    const savePromise = page.waitForResponse((response) => response.url().endsWith('/ocr/draft'));
    await page.locator('#ocr-save').click();
    const saveResponse = await savePromise;
    assert.equal(saveResponse.status(), 200);
    const saved = (await saveResponse.json()).draft;
    assert.equal(saved.reader, 'trocr');
    assert.equal(saved.verified, false);
    assert.equal(saved.raw_text, actual.text.trim());
    assert.equal(saved.fields.student_name, 'Alex Sample');
    assert.equal(saved.fields.student_id, '20000001');
    await waitForIdle();
    await page.waitForFunction(() => document.getElementById('ocr-save-status').textContent.startsWith('Draft saved'));
    const preserved = await currentReview();
    checks.push('Human corrections and required review save an unverified TrOCR draft without changing original extracted text.');

    await page.locator('#ocr-reader').selectOption('tesseract');
    assert.deepEqual(await currentReview(), preserved);
    await page.locator('#ocr-reader').selectOption('trocr');
    checks.push('Changing the next reader does not relabel or change the existing TrOCR review.');

    phase = 'mock-unavailable';
    const unavailableRoute = (route) => route.fulfill({
        status: 503, contentType: 'application/json',
        body: JSON.stringify({ message: 'TrOCR is currently unavailable.' }),
    });
    await page.route('**/ocr/recognize', unavailableRoute);
    const failurePromise = page.waitForResponse((response) => response.url().endsWith('/ocr/recognize') && response.status() === 503);
    await page.locator('#ocr-read').click();
    await failurePromise;
    await waitForIdle();
    assert.equal(await page.locator('#ocr-message').textContent(), 'TrOCR is currently unavailable.');
    assert.deepEqual(await currentReview(), preserved);
    await page.unroute('**/ocr/recognize', unavailableRoute);
    checks.push('Mocked unavailable error preserves the existing review and never silently falls back to Standard.');

    phase = 'mock-cancel';
    let releaseModel, modelRequested, modelFinished;
    const modelPending = new Promise((resolve) => { modelRequested = resolve; });
    const releaseModelResponse = new Promise((resolve) => { releaseModel = resolve; });
    const modelRouteFinished = new Promise((resolve) => { modelFinished = resolve; });
    const delayedModelRoute = async (route) => {
        modelRequested();
        await releaseModelResponse;
        try {
            await route.fulfill({
                status: 200, contentType: 'application/json',
                body: JSON.stringify({ ...actual, text: 'Cancelled response must not replace the original.',
                    fields: { ...actual.fields, student_name: 'Cancelled Response Marker' } }),
            });
        } catch (error) {
            // A cancelled browser fetch can make a delayed fixture response undeliverable.
            expectedFailures.push({ phase: 'mock-cancel', event: 'delayed response discarded', message: error.message });
        } finally { modelFinished(); }
    };
    await page.route('**/ocr/recognize', delayedModelRoute);
    await page.locator('#ocr-read').click();
    await modelPending;
    assert.equal(await page.locator('#ocr-reader').isDisabled(), true);
    assert.equal(await page.locator('#ocr-save').isDisabled(), true);
    await page.locator('#ocr-cancel').click();
    await waitForIdle();
    releaseModel();
    await modelRouteFinished;
    await page.waitForTimeout(350);
    assert.equal(await page.locator('#ocr-message').textContent(), 'Reading cancelled.');
    assert.deepEqual(await currentReview(), preserved);
    await page.unroute('**/ocr/recognize', delayedModelRoute);
    assert.equal(requests.filter((request) => request.url.endsWith('/ocr/parse')).length, 0);
    checks.push('Mocked delayed model response cannot overwrite a cancelled review; controls unlock and no fallback runs.');

    phase = 'restore-export';
    await page.reload();
    await page.locator('#ocr-review-form').waitFor({ state: 'visible' });
    assert.equal(await page.locator('#ocr-reader').inputValue(), 'tesseract');
    const restored = await currentReview();
    assert.equal(restored.reader, 'Read with TrOCR');
    assert.equal(restored.fields.student_name, 'Alex Sample');
    assert.equal(restored.fields.student_id, '20000001');
    assert.equal(restored.rawText, actual.text.trim());
    assert.equal(restored.reviewed, false);
    await page.locator('#ocr-reviewed').check();
    const downloadPromise = page.waitForEvent('download');
    await page.locator('#ocr-export').click();
    const download = await downloadPromise;
    const exported = JSON.parse(await readFile(await download.path(), 'utf8'));
    await writeFile(path.join(output, 'exported-reviewed-draft.json'), JSON.stringify(exported, null, 2));
    assert.equal(exported.reader, 'trocr');
    assert.equal(exported.verified, false);
    assert.equal(exported.status, 'unverified_review_draft');
    assert.equal(exported.fields.student_name, 'Alex Sample');
    assert.equal(exported.fields.student_id, '20000001');
    assert.equal(exported.raw_text, actual.text.trim());
    checks.push('Reload and JSON export retain corrected values, TrOCR metadata and the unverified status.');

    phase = 'mock-input-cancel';
    let releaseSample, sampleRequested, sampleFinished;
    const samplePending = new Promise((resolve) => { sampleRequested = resolve; });
    const releaseSampleResponse = new Promise((resolve) => { releaseSample = resolve; });
    const sampleRouteFinished = new Promise((resolve) => { sampleFinished = resolve; });
    const delayedSampleRoute = async (route) => {
        sampleRequested();
        await releaseSampleResponse;
        try { await route.continue(); } finally { sampleFinished(); }
    };
    const inputPreserved = await currentReview();
    const readsBeforeInputCancel = requests.filter((request) => request.url.endsWith('/ocr/recognize') || request.url.endsWith('/ocr/parse')).length;
    await page.route('**/samples/study-load-sample.png', delayedSampleRoute);
    await page.locator('#ocr-sample').click();
    await samplePending;
    await page.locator('#ocr-cancel').click();
    const sampleResponsePromise = page.waitForResponse((response) => response.url().endsWith('/samples/study-load-sample.png'));
    releaseSample();
    await sampleRouteFinished;
    await sampleResponsePromise;
    await page.waitForTimeout(350);
    await waitForIdle();
    assert.deepEqual(await currentReview(), inputPreserved);
    assert.equal(requests.filter((request) => request.url.endsWith('/ocr/recognize') || request.url.endsWith('/ocr/parse')).length, readsBeforeInputCancel);
    await page.unroute('**/samples/study-load-sample.png', delayedSampleRoute);
    checks.push('Cancelling a delayed sample fetch leaves the restored draft intact and starts no reader.');

    phase = 'mobile';
    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.waitForTimeout(350);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
    await page.screenshot({ path: path.join(output, 'trocr-reviewed-mobile.png'), fullPage: true, animations: 'disabled' });
    checks.push('The reader selector and review fit a 390-pixel viewport; the subjects table remains internally scrollable.');

    assert.equal(requests.filter((request) => request.phase === 'actual-inference' && request.url.endsWith('/ocr/recognize')).length, 1);
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    assert.deepEqual(failures, []);
    checks.push('No browser errors, external runtime requests or unexpected failed responses.');
    const evidence = { passed: true, checks, errors, external, failures, expectedFailures, requests };
    await writeFile(path.join(output, 'trocr-workflow-results.json'), JSON.stringify(evidence, null, 2));
    console.log(JSON.stringify({ passed: true, checks, output }, null, 2));
} catch (error) {
    await page.screenshot({ path: path.join(output, 'trocr-failure.png'), fullPage: true }).catch(() => {});
    await writeFile(path.join(output, 'trocr-workflow-results.json'), JSON.stringify({
        passed: false, checks, error: error.message, errors, external, failures, expectedFailures, requests,
    }, null, 2));
    throw error;
} finally {
    await browser.close();
}
