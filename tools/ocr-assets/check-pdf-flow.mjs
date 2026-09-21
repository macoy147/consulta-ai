import assert from 'node:assert/strict';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

// This helper writes fictional drafts only to the explicitly isolated fixture.
const baseUrl = process.env.OCR_E2E_BASE_URL;
const output = process.env.OCR_E2E_OUTPUT;
const extraFixtures = process.env.OCR_PDF_EXTRA_FIXTURES;
if (baseUrl !== 'http://127.0.0.1:8369' || process.env.OCR_E2E_ISOLATED !== 'true' || !output) {
    throw new Error('Set OCR_E2E_BASE_URL=http://127.0.0.1:8369, OCR_E2E_ISOLATED=true and OCR_E2E_OUTPUT for the disposable fictional fixture.');
}
const appRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const fixture = name => path.join(appRoot, 'tests/Fixtures/samples', name);
const expected = {
    fields: {
        student_name: 'Alex Sample', student_id: '20000001', program: 'BSIT', year_level: 'Third Year',
        section: '3B', semester: 'First Semester', school_year: '2026-2027', enrollment_status: 'Sample only',
    },
    subjects: [
        { edp_code: 'EDP-311-A', subject_code: 'IT311', type: 'LEC', units: '3', days: 'MWF', time: '08:00-09:00', room: 'LAB-1' },
        { edp_code: 'EDP-312-A', subject_code: 'IT312', type: 'LEC', units: '3', days: 'TTH', time: '09:00-10:30', room: 'LAB-2' },
        { edp_code: 'EDP-107-A', subject_code: 'GE107', type: 'LEC', units: '3', days: 'MWF', time: '10:00-11:00', room: 'R-301' },
    ],
};
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 1080 }, acceptDownloads: true });
const page = await context.newPage();
const errors = [];
const external = [];
const results = [];
page.on('pageerror', error => errors.push(error.message));
let acceptReplacement = true;
page.on('dialog', dialog => acceptReplacement ? dialog.accept() : dialog.dismiss());
await context.route('**/*', route => {
    const url = new URL(route.request().url());
    if (['http:', 'https:'].includes(url.protocol) && url.origin !== baseUrl) {
        external.push(url.origin);
        return route.abort();
    }
    return route.continue();
});

async function readyPdf(count, selected = '1') {
    await page.locator('#ocr-pdf-controls').waitFor({ state: 'visible', timeout: 30000 });
    await page.waitForFunction(({ count, selected }) => {
        const root = document.getElementById('study-load-ocr');
        return root.getAttribute('aria-busy') === 'false'
            && document.getElementById('ocr-pdf-page').options.length === count
            && document.getElementById('ocr-pdf-page').value === selected
            && !document.getElementById('ocr-read').disabled;
    }, { count, selected }, { timeout: 35000 });
    assert.equal(await page.locator('#ocr-pdf-page-count').textContent(), `of ${count}`);
    assert.match(await page.locator('#ocr-open-image').getAttribute('href'), /^blob:/);
}

async function extraction() {
    return page.evaluate(fieldNames => ({
        fields: Object.fromEntries(fieldNames.map(key => [key, document.getElementById(`ocr-${key}`).value])),
        subjects: [...document.querySelectorAll('#ocr-subjects tr')].map(row => Object.fromEntries([...row.querySelectorAll('input')].map(input => [input.dataset.field, input.value]))),
        rawText: document.getElementById('ocr-raw-text').value,
    }), Object.keys(expected.fields));
}

async function recognize(label) {
    await Promise.all([
        page.waitForResponse(response => response.url().endsWith('/ocr/parse') && response.status() === 200, { timeout: 120000 }),
        page.locator('#ocr-read').click(),
    ]);
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.startsWith('Text read.'), undefined, { timeout: 120000 });
    const actual = await extraction();
    await writeFile(path.join(output, `${label}-extraction.json`), JSON.stringify(actual, null, 2));
    assert.deepEqual(actual.fields, expected.fields, `${label}: all eight student fields`);
    assert.deepEqual(actual.subjects, expected.subjects, `${label}: all 21 subject cells`);
    assert.ok(actual.rawText.includes('Alex Sample'));
    results.push(`${label}: real rendered-page OCR matched all 8 fields and 21 subject cells.`);
}

async function preservedAfterRejectedUpload(file, pattern, label) {
    const previous = await extraction();
    const previousPreview = await page.locator('#ocr-preview').getAttribute('src');
    const previousPage = await page.locator('#ocr-pdf-page').inputValue();
    await page.locator('#ocr-file').setInputFiles(file);
    await page.waitForFunction(() => document.getElementById('study-load-ocr').getAttribute('aria-busy') === 'false');
    assert.match(await page.locator('#ocr-message').textContent(), pattern);
    assert.deepEqual(await extraction(), previous, `${label}: review unchanged`);
    assert.equal(await page.locator('#ocr-preview').getAttribute('src'), previousPreview, `${label}: preview unchanged`);
    assert.equal(await page.locator('#ocr-pdf-page').inputValue(), previousPage, `${label}: page unchanged`);
    assert.equal(await page.locator('#ocr-review-form').isVisible(), true);
    results.push(`${label}: rejected while preserving the current review and selected source.`);
}

try {
    await page.goto(`${baseUrl}/login`);
    await page.locator('input[name="email"]').fill('student@consulta.ai');
    await page.locator('input[name="password"]').fill('password123');
    await Promise.all([page.waitForURL('**/student/dashboard'), page.locator('button[type="submit"]').click()]);
    await page.goto(`${baseUrl}/student/study-load/ocr`);
    await page.locator('#ocr-reader').selectOption('tesseract');
    assert.match(await page.locator('#ocr-file').getAttribute('accept'), /application\/pdf/);

    await page.locator('#ocr-file').setInputFiles(fixture('study-load-two-pages.pdf'));
    await readyPdf(2);
    await page.screenshot({ path: path.join(output, 'pdf-cover-selected.png'), fullPage: true });
    await page.locator('#ocr-pdf-page').selectOption('2');
    await readyPdf(2, '2');
    await recognize('two-page-document-page-2');
    await page.screenshot({ path: path.join(output, 'pdf-page-2-review.png'), fullPage: true });

    await page.locator('#ocr-student_name').fill('Alex Sample PDF Reviewed');
    acceptReplacement = false;
    await page.locator('#ocr-pdf-page').selectOption('1');
    await readyPdf(2, '2');
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample PDF Reviewed');
    acceptReplacement = true;
    results.push('Declining page replacement preserves unsaved corrections and the selected page.');

    const beforeCancellation = await extraction();
    const beforeCancellationPreview = await page.locator('#ocr-preview').getAttribute('src');
    await page.evaluate(() => {
        const originalRender = window.ConsultaPdf.render;
        let release;
        const gate = new Promise(resolve => { release = resolve; });
        // Delay delivery of a genuinely rendered page; never inject recognized text.
        const state = { waiting: false, released: false, release, originalRender };
        window.__pdfRenderDelay = state;
        window.ConsultaPdf.render = async (...args) => {
            const canvas = await originalRender(...args);
            state.waiting = true;
            await gate;
            state.released = true;
            return canvas;
        };
    });
    try {
        await page.locator('#ocr-pdf-page').selectOption('1');
        await page.waitForFunction(() => window.__pdfRenderDelay.waiting, undefined, { timeout: 30000 });
        await page.locator('#ocr-cancel').click();
        await readyPdf(2, '2');
        assert.match(await page.locator('#ocr-message').textContent(), /cancelled/i);
        await page.evaluate(() => window.__pdfRenderDelay.release());
        await page.waitForFunction(() => window.__pdfRenderDelay.released);
        // Allow the abandoned render's toBlob continuation to settle before checking state.
        await page.waitForTimeout(350);
        await readyPdf(2, '2');
        assert.deepEqual(await extraction(), beforeCancellation);
        assert.equal(await page.locator('#ocr-preview').getAttribute('src'), beforeCancellationPreview);
        assert.equal(await page.locator('#ocr-review-form').isVisible(), true);
        assert.match(await page.locator('#ocr-message').textContent(), /cancelled/i);
        results.push('Cancellation ignores a late page-render result and preserves the prior page, preview and unsaved review (render delivery delay only).');
    } finally {
        await page.evaluate(() => {
            window.ConsultaPdf.render = window.__pdfRenderDelay.originalRender;
            window.__pdfRenderDelay.release();
            delete window.__pdfRenderDelay;
        });
    }

    await page.locator('#ocr-reviewed').check();
    await Promise.all([
        page.waitForResponse(response => response.url().endsWith('/ocr/draft') && response.status() === 200),
        page.locator('#ocr-save').click(),
    ]);
    await page.waitForFunction(() => document.getElementById('ocr-save-status').textContent.startsWith('Draft saved'));
    await page.reload();
    await page.locator('#ocr-review-form').waitFor({ state: 'visible' });
    assert.equal(await page.locator('#ocr-student_name').inputValue(), 'Alex Sample PDF Reviewed');
    assert.deepEqual((await extraction()).subjects, expected.subjects);
    await page.locator('#ocr-reviewed').check();
    const downloadPromise = page.waitForEvent('download');
    await page.locator('#ocr-export').click();
    const downloaded = await downloadPromise;
    const draft = JSON.parse(await readFile(await downloaded.path(), 'utf8'));
    assert.equal(draft.verified, false);
    assert.equal(draft.reader, 'tesseract');
    assert.equal(draft.fields.student_name, 'Alex Sample PDF Reviewed');
    assert.deepEqual(draft.subjects, expected.subjects);
    results.push('Reviewed PDF results save, reopen and export as an explicitly unverified draft.');

    await page.locator('#ocr-file').setInputFiles(fixture('study-load-image-only.pdf'));
    await readyPdf(1);
    await recognize('image-only-document');
    await preservedAfterRejectedUpload({ name: 'broken.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.7\ninvalid fictional test bytes\n%%EOF') }, /PDF|opened|invalid/i, 'Malformed PDF');
    await preservedAfterRejectedUpload({ name: 'too-large.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(8 * 1024 * 1024 + 1) }, /larger than 8 MB/i, 'Oversized PDF');

    if (extraFixtures) {
        await preservedAfterRejectedUpload(path.join(extraFixtures, 'study-load-password.pdf'), /password/i, 'Password-protected PDF');
        await preservedAfterRejectedUpload(path.join(extraFixtures, 'study-load-21-pages.pdf'), /20.*page|page.*20/i, 'PDF above 20-page limit');
    } else {
        results.push('Password-protected and page-limit checks skipped: OCR_PDF_EXTRA_FIXTURES was not supplied.');
    }

    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: path.join(output, 'pdf-mobile.png'), fullPage: true });
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    results.push('PDF page controls and review fit the mobile viewport.');

    await page.locator('#ocr-file').setInputFiles(path.join(appRoot, 'public/samples/study-load-sample.png'));
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.startsWith('Image ready.'));
    assert.equal(await page.locator('#ocr-pdf-controls').isVisible(), false);
    await recognize('pdf-to-png-switch');
    assert.equal(await page.locator('#ocr-pdf-controls').isVisible(), false);
    results.push('Switching from PDF to PNG removes page controls and retains normal image recognition.');
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    await writeFile(path.join(output, 'pdf-workflow-results.json'), JSON.stringify({ passed: true, results, errors, external }, null, 2));
    console.log(JSON.stringify({ passed: true, results, errors, external }, null, 2));
} catch (error) {
    await page.screenshot({ path: path.join(output, 'pdf-failure.png'), fullPage: true });
    await writeFile(path.join(output, 'pdf-workflow-results.json'), JSON.stringify({ passed: false, results, error: error.message, errors, external }, null, 2));
    throw error;
} finally {
    await browser.close();
}
