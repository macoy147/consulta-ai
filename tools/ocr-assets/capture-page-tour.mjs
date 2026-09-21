import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

// Public walkthrough images are captured only from a separate, fictional-data instance.
export const tourPages = [
    ['guest','login','Sign in','/login'], ['guest','register','Create an account','/register'],
    ['student','dashboard','Student overview','/student/dashboard'],
    ['student','study-load','Verified study load','/student/study-load'],
    ['student','study-load-ocr','Study-load OCR','/student/study-load/ocr'],
    ['student','requests','Consultation requests','/student/requests'],
    ['student','request-create','New consultation request','/student/requests/create'],
    ['student','request-show','Request details','/student/requests/1'],
    ['student','appointments','Student appointments','/student/appointments'],
    ['student','cases','Case history','/student/cases'],
    ['student','case-show','Student case details','/student/cases/1'],
    ['student','notifications','Student notifications','/student/notifications'],
    ['student','profile','Student profile','/profile'],
    ['faculty','dashboard','Faculty overview','/faculty/dashboard'],
    ['faculty','teaching-load-ocr','Teaching-load OCR','/faculty/teaching-load/ocr'],
    ['faculty','queue','Request queue','/faculty/queue'],
    ['faculty','request-show','Review a request','/faculty/requests/1'],
    ['faculty','appointments','Faculty appointments','/faculty/appointments'],
    ['faculty','cases','Faculty cases','/faculty/cases'],
    ['faculty','case-show','Faculty case workspace','/faculty/cases/1'],
    ['faculty','referrals','Faculty referrals','/faculty/referrals'],
    ['faculty','reports','Faculty reports','/faculty/reports'],
    ['faculty','notifications','Faculty notifications','/faculty/notifications'],
    ['faculty','availability','Consultation availability','/faculty/availability'],
    ['faculty','profile','Faculty profile','/profile'],
    ['dean','dashboard','Dean overview','/dean/dashboard'],
    ['dean','cases','Dean cases','/dean/cases'],
    ['dean','case-show','Dean case workspace','/dean/cases/1'],
    ['dean','referrals','Dean referrals','/dean/referrals'],
    ['dean','reports','Dean reports','/dean/reports'],
    ['dean','notifications','Dean notifications','/dean/notifications'],
    ['dean','profile','Dean profile','/profile'],
    ['guidance','dashboard','Guidance / SAO overview','/guidance-sao/dashboard'],
    ['guidance','cases','Guidance / SAO cases','/guidance-sao/cases'],
    ['guidance','case-show','Guidance / SAO case workspace','/guidance-sao/cases/1'],
    ['guidance','referrals','Guidance / SAO referrals','/guidance-sao/referrals'],
    ['guidance','reports','Guidance / SAO reports','/guidance-sao/reports'],
    ['guidance','notifications','Guidance / SAO notifications','/guidance-sao/notifications'],
    ['guidance','profile','Guidance / SAO profile','/profile'],
    ['admin','dashboard','Administrator overview','/admin/dashboard'],
    ['admin','users','Users and roles','/admin/users'],
    ['admin','academic-routing','Academic routing','/admin/academic-routing'],
    ['admin','academic-terms','Academic terms','/admin/academic-routing?tab=terms'],
    ['admin','academic-subjects','Subject catalog','/admin/academic-routing?tab=subjects'],
    ['admin','academic-enrollments','Verified enrollment','/admin/academic-routing?tab=enrollments'],
    ['admin','reports','Administrator reports','/admin/reports'],
    ['admin','audit-logs','Audit logs','/admin/audit-logs'],
    ['admin','scheduling-settings','Scheduling settings','/admin/scheduling-settings'],
    ['admin','notifications','Administrator notifications','/admin/notifications'],
    ['admin','profile','Administrator profile','/profile'],
].map(([role, screen, title, url]) => ({ role, screen, slug: `${role}-${screen}`, title, path: url, image: `images/page-tour/${role}-${screen}.jpg` }));

const appRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const evidence = process.env.PAGE_TOUR_OUTPUT;
if (!evidence) throw new Error('PAGE_TOUR_OUTPUT must identify the isolated screenshot evidence folder.');
await mkdir(evidence, { recursive: true });
await writeFile(path.join(evidence, 'manifest.json'), JSON.stringify(tourPages, null, 2));
if (process.argv.includes('--manifest')) process.exit(0);

const baseUrl = process.env.PAGE_TOUR_BASE_URL;
if (!['http://127.0.0.1:8368', 'http://127.0.0.1:8369'].includes(baseUrl) || process.env.PAGE_TOUR_ISOLATED !== 'true') {
    throw new Error('Capture requires an isolated fictional-data instance on port 8368 or 8369 and PAGE_TOUR_ISOLATED=true.');
}
const images = path.join(appRoot, 'public/images/page-tour');
await mkdir(images, { recursive: true });
const reportsOnly = process.argv.includes('--reports-only');
const officeOnly = process.argv.includes('--office-only');
const facultyOnly = process.argv.includes('--faculty-only');
if ([reportsOnly, officeOnly, facultyOnly].filter(Boolean).length > 1) throw new Error('Choose only one capture filter.');
const capturePages = facultyOnly ? tourPages.filter(item => item.role === 'faculty') : (officeOnly ? tourPages.filter(item => item.screen === 'case-show') : (reportsOnly ? tourPages.filter(item => item.screen === 'reports') : tourPages));
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const results = [];
const errors = [];
const external = [];
try {
    for (const role of [...new Set(capturePages.map(item => item.role))]) {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1, reducedMotion: 'reduce' });
        await context.route('**/*', async (route) => {
            const url = new URL(route.request().url());
            if (['http:','https:'].includes(url.protocol) && url.origin !== baseUrl) {
                external.push(url.origin);
                return route.abort();
            }
            return route.continue();
        });
        const page = await context.newPage();
        page.on('pageerror', (error) => errors.push({ role, url: page.url(), error: error.message }));
        page.on('console', (message) => { if (message.type() === 'error') errors.push({ role, url: page.url(), error: message.text() }); });
        if (role !== 'guest') {
            await page.goto(`${baseUrl}/login`);
            await page.locator('input[name="email"]').fill(`${role}@consulta.ai`);
            await page.locator('input[name="password"]').fill('password123');
            await Promise.all([page.waitForURL('**/dashboard'), page.locator('button[type="submit"]').click()]);
        }
        for (const item of capturePages.filter((candidate) => candidate.role === role)) {
            const response = await page.goto(`${baseUrl}${item.path}`, { waitUntil: 'networkidle' });
            assert.equal(response.status(), 200, `${item.slug} must load successfully`);
            const currentUrl = new URL(page.url());
            assert.equal(currentUrl.pathname + currentUrl.search, item.path, `${item.slug} must not redirect`);
            if (['study-load-ocr', 'teaching-load-ocr'].includes(item.screen)) {
                const teachingLoad = item.screen === 'teaching-load-ocr';
                await Promise.all([
                    page.waitForResponse((response) => response.url().endsWith('/ocr/parse') && response.status() === 200, { timeout: 120000 }),
                    page.locator('#ocr-sample').click(),
                ]);
                await page.locator('#ocr-review-form').waitFor({ state: 'visible', timeout: 120000 });
                const nameField = teachingLoad ? '#ocr-faculty_name' : '#ocr-student_name';
                const idField = teachingLoad ? '#ocr-faculty_id' : '#ocr-student_id';
                assert.equal(await page.locator(nameField).inputValue(), teachingLoad ? 'Jordan Example' : 'Alex Sample');
                assert.equal(await page.locator(idField).inputValue(), teachingLoad ? 'SAMPLE-FAC-01' : '20000001');
                assert.equal(await page.locator('#ocr-subjects tr').count(), 3);
                const extraction = await page.evaluate(({ nameField, idField, teachingLoad }) => ({
                    name: document.querySelector(nameField).value,
                    [teachingLoad ? 'facultyId' : 'studentId']: document.querySelector(idField).value,
                    subjects: [...document.querySelectorAll('#ocr-subjects tr')].map((row) => Object.fromEntries([...row.querySelectorAll('input')].map((input) => [input.dataset.field, input.value]))),
                    rawText: document.getElementById('ocr-raw-text').value,
                }), { nameField, idField, teachingLoad });
                await writeFile(path.join(evidence, teachingLoad ? 'actual-teaching-load-ocr-extraction.json' : 'actual-ocr-extraction.json'), JSON.stringify(extraction, null, 2));
            }
            await page.evaluate(async () => { await document.fonts.ready; window.scrollTo(0, 0); });
            await page.waitForTimeout(200);
            if (officeOnly) {
                await page.locator('#office-records').scrollIntoViewIfNeeded();
                await page.waitForTimeout(350);
            }
            const body = await page.locator('body').innerText();
            assert.ok(!/Justin Tago|Angela Flores|Mark Villanueva|Nicole Ramos|Paolo Garcia|Maria Santos|Adrian Reyes|Liza Navarro|Carlo Mendoza|Sofia Lim|Elena Cruz|Ana Reyes/.test(body), `${item.slug} contains a non-fixture identity`);
            const overflow = await page.evaluate(() => ({ viewport: innerWidth, body: document.documentElement.scrollWidth }));
            assert.ok(overflow.body <= overflow.viewport + 1, `${item.slug} overflows horizontally`);
            await page.screenshot({ path: path.join(images, `${item.slug}.jpg`), type: 'jpeg', quality: 80, fullPage: false });
            await page.setViewportSize({ width: 390, height: 844 });
            await page.evaluate(() => window.scrollTo(0, 0));
            await page.waitForTimeout(350);
            const mobile = await page.evaluate(() => ({ viewport: innerWidth, body: document.documentElement.scrollWidth }));
            if (mobile.body > mobile.viewport + 1) {
                await page.screenshot({ path: path.join(evidence, `${item.slug}-mobile-overflow.png`), fullPage: true });
            }
            results.push({ slug: item.slug, status: response.status(), title: await page.title(), overflow, mobile, image: item.image });
            await page.setViewportSize({ width: 1440, height: 1000 });
            console.log(`Captured ${item.slug}`);
        }
        await context.close();
    }
    assert.deepEqual(errors, [], 'Page captures must have no browser errors');
    assert.deepEqual(external, [], 'Page captures must use local runtime assets');
    const mobileOverflows = results.filter((item) => item.mobile.body > item.mobile.viewport + 1).map((item) => item.slug);
    await writeFile(path.join(evidence, facultyOnly ? 'faculty-capture-results.json' : (officeOnly ? 'office-capture-results.json' : (reportsOnly ? 'report-capture-results.json' : 'capture-results.json'))), JSON.stringify({ count: results.length, viewport: '1440x1000', syntheticData: true, results, errors, external, mobileOverflows }, null, 2));
    console.log(JSON.stringify({ captured: results.length, errors: errors.length, externalRequests: external.length, mobileOverflows }));
} finally {
    await browser.close();
}
