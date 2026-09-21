import assert from 'node:assert/strict';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

// Run only against a disposable, seeded test instance, never the working database.
const baseUrl = process.env.OCR_E2E_BASE_URL;
const output = process.env.OCR_E2E_OUTPUT;
if (!baseUrl || !output || !['127.0.0.1', 'localhost'].includes(new URL(baseUrl).hostname)) {
    throw new Error('Set OCR_E2E_BASE_URL to a disposable loopback test instance and OCR_E2E_OUTPUT to its output folder.');
}
await mkdir(output, { recursive: true });
const browser = await chromium.launch({
    executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    headless: true,
});
const context = await browser.newContext({ viewport: { width: 1440, height: 1080 }, acceptDownloads: true });
const page = await context.newPage();
const errors = [];
const external = [];
const results = [];
page.on('pageerror', (error) => errors.push(error.message));
await context.route('**/*', async (route) => {
    const url = new URL(route.request().url());
    if (['http:', 'https:'].includes(url.protocol) && !['127.0.0.1', 'localhost'].includes(url.hostname)) {
        external.push(url.origin);
        return route.abort();
    }
    return route.continue();
});

try {
    await page.goto(`${baseUrl}/login`);
    await page.locator('input[name="email"]').fill('student@consulta.ai');
    await page.locator('input[name="password"]').fill('password123');
    await Promise.all([page.waitForURL('**/student/dashboard'), page.locator('button[type="submit"]').click()]);
    await page.getByRole('link', { name: 'Study-load OCR', exact: true }).click();
    await Promise.all([page.waitForResponse((response) => response.url().endsWith('/ocr/parse') && response.status() === 200, { timeout: 120000 }), page.locator('#ocr-sample').click()]);
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.startsWith('Text read.'));
    await page.locator('#ocr-review-form').waitFor({ state: 'visible', timeout: 120000 });
    const initial = await page.evaluate(() => ({
        name: document.getElementById('ocr-student_name').value,
        id: document.getElementById('ocr-student_id').value,
        program: document.getElementById('ocr-program').value,
        year: document.getElementById('ocr-year_level').value,
        section: document.getElementById('ocr-section').value,
        semester: document.getElementById('ocr-semester').value,
        schoolYear: document.getElementById('ocr-school_year').value,
        enrollmentStatus: document.getElementById('ocr-enrollment_status').value,
        subjects: [...document.querySelectorAll('#ocr-subjects tr')].map((row) => Object.fromEntries([...row.querySelectorAll('input')].map((input) => [input.dataset.field, input.value]))),
        rawText: document.getElementById('ocr-raw-text').value,
    }));
    await writeFile(path.join(output, 'actual-sample-extraction.json'), JSON.stringify(initial, null, 2));
    assert.equal(initial.name, 'Alex Sample');
    assert.equal(initial.id, '20000001');
    assert.equal(initial.program, 'BSIT');
    assert.equal(initial.year, 'Third Year');
    assert.equal(initial.section, '3B');
    assert.equal(initial.semester, 'First Semester');
    assert.equal(initial.schoolYear, '2026-2027');
    assert.equal(initial.enrollmentStatus, 'Sample only');
    assert.deepEqual(initial.subjects, [
        { edp_code: 'EDP-311-A', subject_code: 'IT311', type: 'LEC', units: '3', days: 'MWF', time: '08:00-09:00', room: 'LAB-1' },
        { edp_code: 'EDP-312-A', subject_code: 'IT312', type: 'LEC', units: '3', days: 'TTH', time: '09:00-10:30', room: 'LAB-2' },
        { edp_code: 'EDP-107-A', subject_code: 'GE107', type: 'LEC', units: '3', days: 'MWF', time: '10:00-11:00', room: 'R-301' },
    ]);
    results.push('Real OCR recognized all eight student fields and all 21 subject cells from the fictional PNG.');
    await page.screenshot({ path: path.join(output, 'ocr-desktop.png'), fullPage: true });

    await page.locator('#ocr-student_name').fill('Alex Sample Reviewed');
    page.once('dialog', (dialog) => dialog.dismiss());
    await page.locator('#ocr-read').click();
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample Reviewed');
    results.push('Reread confirmation protects unsaved corrections.');

    await page.locator('#ocr-reviewed').check();
    await Promise.all([page.waitForResponse((response) => response.url().endsWith('/ocr/draft') && response.status() === 200), page.locator('#ocr-save').click()]);
    await page.waitForFunction(() => document.getElementById('ocr-save-status').textContent.startsWith('Draft saved'));
    await page.reload();
    await page.locator('#ocr-review-form').waitFor({ state: 'visible' });
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample Reviewed');
    assert.equal(await page.locator('#ocr-subjects tr').count(), 3);
    results.push('Reviewed corrections survive save and reload.');

    await page.locator('#ocr-reviewed').check();
    const downloadPromise = page.waitForEvent('download');
    await page.locator('#ocr-export').click();
    const download = await downloadPromise;
    const exported = JSON.parse(await readFile(await download.path(), 'utf8'));
    assert.equal(exported.verified, false);
    assert.equal(exported.is_sample, true);
    assert.equal(exported.fields.student_name, 'Alex Sample Reviewed');
    results.push('Export is explicitly unverified and contains reviewed values.');

    await page.locator('#ocr-section').fill('Non-blocked');
    assert.equal(await page.locator('#ocr-reviewed').isChecked(), false);
    await page.locator('#ocr-reviewed').check();
    await Promise.all([page.waitForResponse((response) => response.url().endsWith('/ocr/draft') && response.status() === 200), page.locator('#ocr-save').click()]);
    await page.waitForFunction(() => document.getElementById('ocr-save-status').textContent.startsWith('Draft saved'));
    results.push('Editing after confirmation requires a new review.');

    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.waitForTimeout(300);
    const overflow = await page.evaluate(() => [...document.querySelectorAll('body *')].map((element) => ({ tag: element.tagName, cls: element.className, right: element.getBoundingClientRect().right, width: element.getBoundingClientRect().width, overflow: getComputedStyle(element).overflowX })).filter((item) => item.right > window.innerWidth + 1).slice(0, 25));
    await writeFile(path.join(output, 'mobile-layout-diagnostics.json'), JSON.stringify(overflow, null, 2));
    await page.screenshot({ path: path.join(output, 'ocr-mobile.png'), fullPage: true });
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
    results.push('Mobile page fits viewport; subject table scrolls within its card.');

    await page.setViewportSize({ width: 1440, height: 1080 });
    let releaseSample;
    let sampleRequested;
    const requested = new Promise((resolve) => { sampleRequested = resolve; });
    const release = new Promise((resolve) => { releaseSample = resolve; });
    const delaySample = async (route) => { sampleRequested(); await release; await route.continue(); };
    await page.route('**/samples/study-load-sample.png', delaySample);
    await page.locator('#ocr-sample').click();
    await requested;
    await page.locator('#ocr-cancel').click();
    releaseSample();
    await page.waitForResponse((response) => response.url().endsWith('/samples/study-load-sample.png'));
    await page.unroute('**/samples/study-load-sample.png', delaySample);
    await page.waitForTimeout(500);
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample Reviewed');
    assert.equal(await page.locator('#ocr-review-form').isVisible(), true);
    assert.equal(await page.locator('#study-load-ocr').getAttribute('aria-busy'), 'false');
    results.push('Cancelling a pending sample fetch keeps the restored draft intact.');

    await page.locator('#ocr-file').setInputFiles({ name: 'unsupported.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image or PDF') });
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.includes('Choose a PDF, JPG'));
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample Reviewed');
    results.push('Unsupported file is rejected without losing the draft.');

    await page.locator('#ocr-file').setInputFiles(path.resolve('..', '..', 'public', 'samples', 'study-load-sample.png'));
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.startsWith('Image ready.'));
    assert.match(await page.locator('#ocr-open-image').getAttribute('href'), /^blob:/);
    await Promise.all([page.waitForResponse((response) => response.url().endsWith('/ocr/parse') && response.status() === 200, { timeout: 120000 }), page.locator('#ocr-read').click()]);
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.startsWith('Text read.'));
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample');
    assert.equal(await page.locator('#ocr-subjects tr').count(), 3);
    results.push('Normal file-picker upload also runs real OCR and offers a full-size local preview.');

    page.once('dialog', (dialog) => dialog.accept());
    await page.locator('#ocr-file').setInputFiles({ name: 'oversized.png', mimeType: 'image/png', buffer: Buffer.alloc(8 * 1024 * 1024 + 1) });
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.includes('larger than 8 MB'));
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample');
    assert.equal(await page.locator('#ocr-subjects tr').count(), 3);
    results.push('Oversized upload is rejected while the extracted result remains available.');

    const blankImage = await page.evaluate(() => {
        const canvas = document.createElement('canvas');
        canvas.width = 800;
        canvas.height = 1000;
        const context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        return canvas.toDataURL('image/png').split(',')[1];
    });
    page.once('dialog', (dialog) => dialog.accept());
    await page.locator('#ocr-file').setInputFiles({ name: 'blank-page.png', mimeType: 'image/png', buffer: Buffer.from(blankImage, 'base64') });
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.startsWith('Image ready.'));
    await page.locator('#ocr-read').click();
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.includes('No readable text'), undefined, { timeout: 120000 });
    await page.waitForFunction(() => document.getElementById('study-load-ocr').getAttribute('aria-busy') === 'false');
    assert.equal(await page.locator('#ocr-review-form').isVisible(), false);
    assert.equal(await page.locator('#study-load-ocr').getAttribute('aria-busy'), 'false');
    await page.reload();
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample Reviewed');
    results.push('Blank image produces a no-readable-text error; the previously saved draft survives reload.');

    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    results.push('No browser errors and no external runtime requests.');
    await writeFile(path.join(output, 'workflow-results.json'), JSON.stringify({ passed: true, results, errors, external }, null, 2));
    console.log(JSON.stringify({ passed: true, results, output }, null, 2));
} catch (error) {
    await page.screenshot({ path: path.join(output, 'ocr-failure.png'), fullPage: true });
    await writeFile(path.join(output, 'workflow-results.json'), JSON.stringify({ passed: false, results, error: error.message, errors, external }, null, 2));
    throw error;
} finally {
    await browser.close();
}
