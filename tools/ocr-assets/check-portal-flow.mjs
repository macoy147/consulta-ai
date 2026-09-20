import assert from 'node:assert/strict';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { chromium } from 'playwright';

// Use only a disposable, seeded loopback instance. Authorized real-document
// checks require external expectations and private output; they never save drafts.
const baseUrl = process.env.OCR_E2E_BASE_URL;
const output = process.env.OCR_E2E_OUTPUT;
const suppliedImage = process.env.OCR_PORTAL_IMAGE;
const expectedFile = process.env.OCR_PORTAL_EXPECTED;
if (!baseUrl || !output || !['127.0.0.1', 'localhost'].includes(new URL(baseUrl).hostname)) {
    throw new Error('Set the disposable loopback OCR_E2E_BASE_URL and OCR_E2E_OUTPUT.');
}
if (Boolean(suppliedImage) !== Boolean(expectedFile)) throw new Error('Supply both private image and expectations, or neither.');
if (suppliedImage && process.env.OCR_PORTAL_PRIVATE !== '1') throw new Error('Real-document checks require private output confirmation.');
await mkdir(output, { recursive: true });
const fieldNames = ['student_name', 'student_id', 'program', 'year_level', 'section', 'semester', 'school_year', 'enrollment_status'];
const subjectNames = ['edp_code', 'subject_code', 'type', 'units', 'days', 'time', 'room'];
const expected = expectedFile ? JSON.parse(await readFile(expectedFile, 'utf8')) : {
    fields: { student_name: 'SAMPLE, ALEX Q.', student_id: '20000099', program: 'BSIT', year_level: '4', section: 'Non-blocked', semester: '1st Semester', school_year: '2026-2027', enrollment_status: 'OFFICIALLY ENROLLED' },
    subjects: [
        ['08020', 'IT-CPSTONE40', '', '3', 'MWF', '6:01 PM - 7:01 PM', '314'],
        ['08036', 'IT-ELEC 3', '', '2', 'SAT', '4:15 PM - 6:15 PM', 'COMPUTER LAB B'],
        ['08028', 'IT-ELEC 3', 'L', '1', 'SAT', '1:00 PM - 4:00 PM', 'COMPUTER LAB B'],
        ['08012', 'IT-FREE EL 4', '', '3', 'MWF', '3:30 PM - 4:30 PM', 'B12'],
        ['08004', 'LIT 11', '', '3', 'MWF', '4:30 PM - 5:30 PM', 'C2-204'],
    ].map(values => Object.fromEntries(subjectNames.map((key, index) => [key, values[index]]))),
};
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 1080 }, acceptDownloads: true });
const page = await context.newPage();
const errors = []; const external = []; const results = [];
page.on('pageerror', error => errors.push(error.message));
await context.route('**/*', route => {
    const url = new URL(route.request().url());
    if (['http:', 'https:'].includes(url.protocol) && !['127.0.0.1', 'localhost'].includes(url.hostname)) {
        external.push(url.origin); return route.abort();
    }
    return route.continue();
});
try {
    let imagePath = suppliedImage;
    if (!imagePath) {
        await page.goto(pathToFileURL(fileURLToPath(new URL('../../tests/Fixtures/samples/portal-study-load.html', import.meta.url))).href);
        imagePath = path.join(output, 'fictional-portal-study-load.png');
        await page.locator('main').screenshot({ path: imagePath });
    }
    await page.goto(`${baseUrl}/login`);
    await page.locator('[name=email]').fill('student@consulta.ai');
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL('**/student/dashboard'), page.locator('button[type=submit]').click()]);
    await page.goto(`${baseUrl}/student/study-load/ocr`);
    await page.locator('#ocr-file').setInputFiles(imagePath);
    await page.waitForFunction(() => !document.getElementById('ocr-read').disabled);
    await Promise.all([
        page.waitForResponse(response => response.url().endsWith('/ocr/parse') && response.status() === 200, { timeout: 120000 }),
        page.locator('#ocr-read').click(),
    ]);
    await page.waitForFunction(() => document.getElementById('ocr-message').textContent.startsWith('Text read.'));
    const actual = await page.evaluate(names => ({
        fields: Object.fromEntries(names.map(key => [key, document.getElementById(`ocr-${key}`).value])),
        subjects: [...document.querySelectorAll('#ocr-subjects tr')].map(row => Object.fromEntries([...row.querySelectorAll('input')].map(input => [input.dataset.field, input.value]))),
        rawText: document.getElementById('ocr-raw-text').value,
        warnings: [...document.querySelectorAll('#ocr-warning-list li')].map(item => item.textContent),
    }), fieldNames);
    await writeFile(path.join(output, 'extraction.json'), JSON.stringify(actual, null, 2));
    // Report locations, not private field values, on failed real-image checks.
    for (const key of fieldNames) assert.ok(actual.fields[key] === expected.fields[key], `Mismatch in ${key}; inspect private evidence.`);
    assert.equal(actual.subjects.length, expected.subjects.length);
    const spacingCorrections = [];
    for (const [index, subject] of expected.subjects.entries()) {
        for (const key of subjectNames) {
            const value = actual.subjects[index][key];
            if (!suppliedImage && ['subject_code', 'time'].includes(key) && value !== subject[key]) {
                assert.ok(value.replace(/\s/g, '') === subject[key].replace(/\s/g, ''), `Character mismatch in fictional row ${index + 1}, ${key}.`);
                spacingCorrections.push({ index, key });
            } else {
                assert.ok(value === subject[key], `Mismatch in subject row ${index + 1}, ${key}; inspect private evidence.`);
            }
        }
    }
    results.push(spacingCorrections.length
        ? `All eight identity fields and all 35 subject cells recognized; ${spacingCorrections.length} fictional cells need spacing corrections.`
        : 'All eight identity fields and all 35 subject cells match the source exactly.');
    assert.equal(await page.locator('#ocr-reviewed').isChecked(), false);
    results.push('Review is required before saving.');
    await page.screenshot({ path: path.join(output, 'ocr-result.png'), fullPage: true });
    if (!suppliedImage) {
        for (const { index, key } of spacingCorrections) {
            await page.locator('#ocr-subjects tr').nth(index).locator(`[data-field=${key}]`).fill(expected.subjects[index][key]);
        }
        assert.equal(await page.locator('#ocr-reviewed').isChecked(), false);
        await page.locator('#ocr-reviewed').check();
        await Promise.all([page.waitForResponse(response => response.url().endsWith('/ocr/draft') && response.status() === 200), page.locator('#ocr-save').click()]);
        await page.waitForFunction(() => document.getElementById('ocr-save-status').textContent.startsWith('Draft saved'));
        await page.reload();
        await page.locator('#ocr-review-form').waitFor({ state: 'visible' });
        assert.equal(await page.locator('#ocr-subjects tr').count(), 5);
        assert.equal(await page.locator('#ocr-subjects [data-field=edp_code]').first().inputValue(), '08020');
        await page.locator('#ocr-reviewed').check();
        const pendingDownload = page.waitForEvent('download');
        await page.locator('#ocr-export').click();
        const download = await pendingDownload;
        const exported = JSON.parse(await readFile(await download.path(), 'utf8'));
        assert.equal(exported.verified, false);
        assert.deepEqual(exported.subjects, expected.subjects);
        results.push('Fictional five-row draft saves, reloads and exports with leading zeros intact.');
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
        results.push('The mobile page fits the viewport.');
    }
    assert.deepEqual(errors, []); assert.deepEqual(external, []);
    await writeFile(path.join(output, 'summary.json'), JSON.stringify({ results, errors, external }, null, 2));
    console.log(JSON.stringify({ results, errors, external }));
} finally { await browser.close(); }
