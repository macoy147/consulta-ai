import assert from 'node:assert/strict';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const base = process.env.OCR_E2E_BASE_URL;
const output = process.env.OCR_E2E_OUTPUT;
if (!['http://127.0.0.1:8368', 'http://127.0.0.1:8369'].includes(base)
    || process.env.OCR_E2E_ISOLATED !== 'true' || !output) {
    throw new Error('Use an explicitly isolated seeded fixture on 8368/8369 and an OCR_E2E_OUTPUT evidence folder.');
}
const app = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const expectedFields = {
    faculty_name: 'Jordan Example', faculty_id: 'SAMPLE-FAC-01', department: 'Sample Computing Department',
    semester: 'First Semester', school_year: '2026-2027',
};
const expectedSubjects = [
    { edp_code: 'EDP-401-A', subject_code: 'IT401', type: 'LEC', units: '3', section: '4A', days: 'MWF', time: '08:00-09:00', room: 'R-401' },
    { edp_code: 'EDP-402-B', subject_code: 'IT402', type: 'LAB', units: '1', section: '4B', days: 'TTH', time: '09:00-10:30', room: 'LAB-2' },
    { edp_code: 'EDP-403-C', subject_code: 'GE403', type: 'LEC', units: '3', section: '4C', days: 'FRI', time: '13:00-14:00', room: 'R-303' },
];
const compare = (actual, expected) => Object.entries(expected).filter(([key, value]) => actual?.[key] !== value)
    .map(([key, expected]) => ({ key, actual: actual?.[key] ?? null, expected }));
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const context = await browser.newContext({ viewport: { width: 1600, height: 1100 }, acceptDownloads: true, reducedMotion: 'reduce' });
const errors = [], external = [], checks = [], accuracy = {};
await context.route('**/*', (route) => {
    const url = new URL(route.request().url());
    if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.href); return route.abort(); }
    return route.continue();
});
const page = await context.newPage();
page.on('pageerror', error => errors.push(error.message));
page.on('dialog', dialog => dialog.accept());
const idle = () => page.waitForFunction(() => document.getElementById('study-load-ocr').getAttribute('aria-busy') === 'false');
const review = () => page.evaluate(() => ({
    fields: Object.fromEntries([...document.querySelectorAll('.ocr-field-grid input')].map(input => [input.name, input.value])),
    subjects: [...document.querySelectorAll('#ocr-subjects tr')].map(row => Object.fromEntries([...row.querySelectorAll('input')].map(input => [input.dataset.field, input.value]))),
    raw_text: document.getElementById('ocr-raw-text').value,
}));
try {
    await page.goto(base + '/login');
    await page.locator('[name=email]').fill('faculty@consulta.ai');
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL('**/faculty/dashboard'), page.getByRole('button', { name: 'Sign in', exact: true }).click()]);
    await page.getByRole('link', { name: 'Teaching-load OCR', exact: true }).click();
    assert.equal(await page.locator('#ocr-reader').inputValue(), 'tesseract');
    assert.equal(await page.locator('#ocr-reader option[value=trocr]').isDisabled(), false);
    for (const engine of (process.env.OCR_E2E_ENGINE ? [process.env.OCR_E2E_ENGINE] : ['tesseract', 'trocr'])) {
        await page.locator('#ocr-reader').selectOption(engine);
        const endpoint = engine === 'trocr' ? '/recognize' : '/parse';
        const pending = page.waitForResponse(response => response.url().endsWith('/faculty/teaching-load/ocr' + endpoint), { timeout: 240000 });
        const started = Date.now();
        await page.locator('#ocr-sample').click();
        const response = await pending;
        const result = await response.json();
        await writeFile(path.join(output, engine + '-response.json'), JSON.stringify({ status: response.status(), elapsedMs: Date.now() - started, result }, null, 2));
        assert.equal(response.status(), 200, 'Actual reader must succeed; no mocked extraction.');
        await idle();
        const actual = await review();
        accuracy[engine] = { fieldDifferences: compare(actual.fields, expectedFields), subjectDifferences: expectedSubjects.flatMap((row, index) => compare(actual.subjects[index], row).map(item => ({ row: index + 1, ...item }))), rowCount: actual.subjects.length };
        await writeFile(path.join(output, engine + '-review.json'), JSON.stringify(actual, null, 2));
        await writeFile(path.join(output, 'accuracy.json'), JSON.stringify(accuracy, null, 2));
        console.log(JSON.stringify({ engine, elapsedMs: Date.now() - started, ...accuracy[engine] }));
        assert.equal(actual.subjects.length, 3);
        if (engine === 'tesseract') {
            assert.deepEqual(actual.fields, expectedFields);
            for (const [index, expected] of expectedSubjects.entries()) {
                const { subject_code, ...otherCells } = actual.subjects[index];
                const { subject_code: expectedCode, ...expectedOtherCells } = expected;
                assert.deepEqual(otherCells, expectedOtherCells);
                assert.ok([expectedCode, expectedCode.replace(/^I/, '1')].includes(subject_code));
            }
            checks.push('Standard recognized all five fields and three rows; exact cell differences recorded before correction.');
            // Exercise file selection separately from the built-in sample shortcut.
            await page.locator('#ocr-file').setInputFiles(path.join(app, 'public/samples/teaching-load-sample.png'));
            await idle();
            const uploaded = page.waitForResponse(response => response.url().endsWith('/faculty/teaching-load/ocr/parse'));
            await page.locator('#ocr-read').click();
            assert.equal((await uploaded).status(), 200);
            await idle();
            assert.deepEqual((await review()).subjects, actual.subjects);
            checks.push('Actual file upload and sample shortcut both read the fictional teaching load.');
        }
        // Human corrections are a separate step after raw accuracy evidence is saved.
        for (const [key, value] of Object.entries(expectedFields)) await page.locator('#ocr-' + key).fill(value);
        for (const [index, row] of expectedSubjects.entries()) {
            for (const [key, value] of Object.entries(row)) await page.locator('#ocr-subjects tr').nth(index).locator(`[data-field="${key}"]`).fill(value);
        }
        if (engine === 'trocr') {
            await page.route('**/faculty/teaching-load/ocr/recognize', route => route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ message: 'TrOCR is currently unavailable.' }) }));
            const beforeFailure = await review();
            await page.locator('#ocr-read').click();
            await page.waitForFunction(() => document.getElementById('ocr-message').textContent.includes('unavailable'));
            await idle();
            assert.deepEqual(await review(), beforeFailure);
            await page.unroute('**/faculty/teaching-load/ocr/recognize');
            checks.push('Simulated unavailable reader preserved the corrected review.');
        }
        assert.equal(await page.locator('#ocr-reviewed').isChecked(), false);
        await page.locator('#ocr-reviewed').check();
        const saved = page.waitForResponse(response => response.url().endsWith('/faculty/teaching-load/ocr/draft'));
        await page.locator('#ocr-save').click();
        const savedResponse = await saved;
        assert.equal(savedResponse.status(), 200);
        const draft = (await savedResponse.json()).draft;
        assert.equal(draft.verified, false);
        assert.equal(draft.document_type, 'teaching_load');
        assert.equal(draft.reader, engine);
        assert.deepEqual(draft.fields, expectedFields);
        assert.deepEqual(draft.subjects, expectedSubjects);
        await idle();
        await page.reload();
        await page.locator('#ocr-review-form').waitFor({ state: 'visible' });
        assert.deepEqual((await review()).subjects, expectedSubjects);
        assert.deepEqual((await review()).fields, expectedFields);
        assert.equal(await page.locator('#ocr-reviewed').isChecked(), false);
        await page.locator('#ocr-reviewed').check();
        const downloadPromise = page.waitForEvent('download');
        await page.locator('#ocr-export').click();
        const download = await downloadPromise;
        assert.equal(download.suggestedFilename(), 'teaching-load-review-draft.json');
        const exportPath = path.join(output, engine + '-export.json');
        await download.saveAs(exportPath);
        const exported = JSON.parse(await readFile(exportPath, 'utf8'));
        assert.equal(exported.document_type, 'teaching_load');
        assert.equal(exported.verified, false);
        assert.deepEqual(exported.subjects, expectedSubjects);
        checks.push(engine + ': review, correction, private save/reload and unverified export passed.');
        await page.screenshot({ path: path.join(output, engine + '-desktop.png'), fullPage: true });
    }
    await page.setViewportSize({ width: 390, height: 844 });
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await page.screenshot({ path: path.join(output, 'faculty-mobile.png'), fullPage: true });
    checks.push('Mobile document has no page-level horizontal overflow.');
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    await writeFile(path.join(output, 'results.json'), JSON.stringify({ checks, accuracy, errors, external }, null, 2));
    console.log(JSON.stringify({ passed: true, checks, accuracy }));
} catch (error) {
    await writeFile(path.join(output, 'failure.json'), JSON.stringify({ message: error.message, checks, accuracy, errors, external }, null, 2));
    await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true });
    throw error;
} finally { await browser.close(); }
