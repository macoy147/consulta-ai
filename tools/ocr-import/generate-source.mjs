import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath, stat } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const directory = path.dirname(fileURLToPath(import.meta.url));
const fixture = path.resolve(directory, '../../../../../../.tmp/ocr-import-20260921/browser');
assert.equal(process.env.OCR_IMPORT_E2E_DISPOSABLE, '1', 'Require explicit disposable fixture environment.');
assert.equal(await realpath(process.env.OCR_IMPORT_E2E_FIXTURE || ''), await realpath(fixture));
const php = process.env.OCR_IMPORT_E2E_PHP || 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
const templates = JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), 'templates'], {
    cwd: path.resolve(directory, '../..'), env: process.env, encoding: 'utf8', windowsHide: true,
}));
const expected = JSON.parse(await readFile(path.join(fixture, 'expected.json'), 'utf8'));
assert.equal(expected.fixture_only, true); assert.equal(expected.port, 8377);
const output = path.join(fixture, 'source'); await mkdir(output, { recursive: true });
const imageHtml = await readFile(path.join(output, 'study-load.html'), 'utf8');
const pdfHtml = await readFile(path.join(output, 'study-load-two-page.html'), 'utf8');
assert.match(imageHtml, /FICTIONAL ACCEPTANCE RECORD/); assert.match(pdfHtml, /FICTIONAL ACCEPTANCE RECORD/);
async function exists(file) {
    try { assert.equal((await stat(file)).isFile(), true, 'Existing generated input must be a file.'); return true; }
    catch (error) { if (error.code === 'ENOENT') return false; throw error; }
}
const imagePath = path.join(output, 'study-load.png'), pdfPath = path.join(output, 'study-load-two-page.pdf');
const missingImage = !await exists(imagePath), missingPdf = !await exists(pdfPath);
if (!missingImage && !missingPdf) {
    console.log(JSON.stringify({ generated: false, preserved: ['study-load.png', 'study-load-two-page.pdf'], templates, source: output }));
    process.exit(0);
}
const browser = await chromium.launch({
    executablePath: process.env.OCR_IMPORT_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true,
});
try {
    const page = await browser.newPage({ viewport: { width: 1132, height: 800 }, deviceScaleFactor: 1 });
    await page.route('**/*', route => route.abort());
    if (missingImage) {
        await page.setContent(imageHtml, { waitUntil: 'load' });
        const bytes = await page.locator('.document').screenshot();
        await writeFile(imagePath, bytes, { flag: 'wx' });
    }
    if (missingPdf) {
        await page.setContent(pdfHtml, { waitUntil: 'load' });
        const bytes = await page.pdf({ width: '1132px', height: '800px', printBackground: true, preferCSSPageSize: true });
        await writeFile(pdfPath, bytes, { flag: 'wx' });
    }
    if (!await exists(path.join(output, 'source-manifest.json'))) await writeFile(path.join(output, 'source-manifest.json'), JSON.stringify({
        fictional: true, image: 'study-load.png', pdf: 'study-load-two-page.pdf', pdf_pages_expected: 2,
        selected_page: 2, identity: 'invented', note: 'Source generation only; no OCR or import assertion has run.',
    }, null, 2), { flag: 'wx' });
    console.log(JSON.stringify({ generated: true, fictional: true, source: output, expected_pages: 2 }));
} finally { await browser.close(); }
