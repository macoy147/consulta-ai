import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.PAGE_TOUR_BASE_URL;
const output = process.env.PAGE_TOUR_OUTPUT;
if (!['http://127.0.0.1:8368', 'http://127.0.0.1:8369', 'http://127.0.0.1:8371', 'http://127.0.0.1:8372', 'http://127.0.0.1:8373', 'http://127.0.0.1:8374', 'http://127.0.0.1:8375', 'http://127.0.0.1:8376', 'http://127.0.0.1:8377', 'http://127.0.0.1:8378', 'http://127.0.0.1:8379', 'http://127.0.0.1:8380', 'http://127.0.0.1:8381', 'http://127.0.0.1:8382', 'http://127.0.0.1:8383', 'http://127.0.0.1:8384', 'http://127.0.0.1:8387'].includes(base) || process.env.PAGE_TOUR_ISOLATED !== 'true' || !output) throw new Error('Use an explicitly isolated fictional fixture, set PAGE_TOUR_ISOLATED=true and PAGE_TOUR_OUTPUT.');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const errors = [];
const failedResponses = [];
const external = [];
const screenshotsChecked = [];
try {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' });
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) {
            external.push(url.href);
            return route.abort();
        }
        return route.continue();
    });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
    page.on('response', response => { if (response.status() >= 400) failedResponses.push({ url: response.url(), status: response.status() }); });
    const response = await page.goto(base, { waitUntil: 'networkidle' });
    assert.equal(response.status(), 200);
    await page.locator('.tour-role-picker').waitFor({ state: 'visible' });
    assert.equal(await page.locator('[data-tour-page]').count(), 66);
    await page.screenshot({ path: path.join(output, 'landing-desktop.png'), fullPage: true });
    for (const role of ['student', 'faculty', 'dean', 'guidance', 'admin', 'guest']) {
        await page.locator(`[data-tour-role-button="${role}"]`).click();
        const group = page.locator(`[data-tour-group="${role}"]`);
        assert.equal(await page.locator('.tour-group:visible').count(), 1);
        const buttons = group.locator('[data-tour-page-button]');
        for (let index = 0; index < await buttons.count(); index++) {
            await buttons.nth(index).click();
            const figure = group.locator('figure:visible');
            assert.equal(await figure.count(), 1);
            await figure.locator('img').evaluate(async image => { await image.decode(); });
            const dimensions = await figure.locator('img').evaluate(image => [image.naturalWidth, image.naturalHeight]);
            assert.equal(dimensions[0], 1440);
            assert.ok(dimensions[1] >= 1000 && dimensions[1] <= 2000, 'Full desktop screenshot dimensions');
            const declaredHeight = Number(await figure.locator('img').getAttribute('height'));
            assert.equal(dimensions[1], declaredHeight, 'Screenshot height matches its walkthrough metadata');
            assert.equal(await buttons.nth(index).getAttribute('aria-pressed'), 'true');
            screenshotsChecked.push(await figure.getAttribute('data-tour-page'));
        }
        assert.equal(await group.locator('[data-tour-next]').isDisabled(), true);
        await group.locator('[data-tour-prev]').click();
        assert.equal(await group.locator('[data-tour-next]').isEnabled(), true);
        await group.locator('[data-tour-next]').click();
    }
    await page.locator('[data-tour-shortcut="faculty-teaching-load-ocr"]').click();
    assert.equal(await page.locator('#tour-page-faculty-teaching-load-ocr').isVisible(), true);
    await page.locator('[data-tour-shortcut="student-study-load-ocr"]').click();
    const ocrFigure = page.locator('#tour-page-student-study-load-ocr');
    assert.equal(await ocrFigure.isVisible(), true);
    await page.locator('#walkthrough').screenshot({ path: path.join(output, 'landing-tour-desktop.png') });
    const zoomLink = ocrFigure.locator('[data-tour-zoom]');
    await zoomLink.focus();
    await page.keyboard.press('Enter');
    assert.equal(await page.locator('#tour-lightbox').isVisible(), true);
    assert.equal(await page.locator('#tour-lightbox-title').textContent(), 'Study-load OCR');
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('#tour-lightbox').isVisible(), false);
    assert.equal(await zoomLink.evaluate(link => link === document.activeElement), true);
    assert.equal(await page.locator('body').evaluate(body => body.classList.contains('tour-modal-open')), false);

    // Save the default student-overview walkthrough, then check mobile role/page navigation.
    await page.locator('[data-tour-page-button="student-dashboard"]').click();
    await page.locator('#walkthrough').screenshot({ path: path.join(output, 'landing-tour-overview.png') });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: path.join(output, 'landing-mobile.png'), fullPage: true });
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Landing page must fit the mobile viewport');
    await page.locator('[data-tour-role-button="admin"]').click();
    await page.locator('[data-tour-page-button="admin-scheduling-settings"]').click();
    assert.equal(await page.locator('#tour-page-admin-scheduling-settings').isVisible(), true);
    await page.locator('#walkthrough').screenshot({ path: path.join(output, 'landing-tour-mobile.png') });
    await page.locator('#tour-page-admin-scheduling-settings [data-tour-zoom]').click();
    await page.locator('#tour-lightbox img').evaluate(async image => { await image.decode(); });
    await page.screenshot({ path: path.join(output, 'landing-lightbox-mobile.png') });
    await page.getByRole('button', { name: 'Close screenshot' }).click();
    assert.equal(await page.locator('#tour-lightbox').isVisible(), false);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));

    // The screenshot guide remains accessible when scripts are unavailable.
    const noScript = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 1440, height: 1000 } });
    const fallback = await noScript.newPage();
    await fallback.goto(base);
    assert.equal(await fallback.locator('.tour-group:visible').count(), 6);
    assert.equal(await fallback.locator('.tour-page:visible').count(), 66);
    assert.equal(await fallback.locator('[data-tour-zoom][href$=".jpg"], [data-tour-zoom][href$=".png"]').count(), 66);
    await noScript.close();
    assert.deepEqual(errors, []);
    assert.deepEqual(failedResponses, []);
    assert.deepEqual(external, []);
    const result = { screenshotsChecked: screenshotsChecked.length, pageNavigation: true, previousNext: true, keyboardZoomAndEscape: true, focusRestored: true, mobile: true, noScriptFallback: true, errors, failedResponses, external };
    await writeFile(path.join(output, 'landing-results.json'), JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
