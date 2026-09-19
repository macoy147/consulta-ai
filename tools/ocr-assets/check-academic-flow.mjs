import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.PAGE_TOUR_BASE_URL;
const output = process.env.PAGE_TOUR_OUTPUT;
if (base !== 'http://127.0.0.1:8368' || process.env.PAGE_TOUR_ISOLATED !== 'true' || !output) {
    throw new Error('Academic browser writes require the isolated fictional fixture on port 8368.');
}
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const errors = [];
const failures = [];
const external = [];
async function pageFor(email) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.href); return route.abort(); }
        return route.continue();
    });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => { if (response.status() >= 400) failures.push([response.status(), response.url()]); });
    if (email) {
        await page.goto(`${base}/login`);
        await page.locator('[name=email]').fill(email);
        await page.locator('[name=password]').fill('password123');
        await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Sign in', exact: true }).click()]);
    }
    return page;
}
try {
    const student = await pageFor();
    await student.goto(`${base}/register`);
    await student.locator('#name').fill('New Enrollment Sample');
    await student.locator('#school_id_number').fill('29990001');
    await student.locator('#email').fill('enrollment-sample@example.test');
    await student.locator('#password').fill('password123');
    await student.locator('#password_confirmation').fill('password123');
    await Promise.all([student.waitForURL('**/student/dashboard'), student.getByRole('button', { name: 'Create student account' }).click()]);
    await student.goto(`${base}/student/study-load`);
    assert.ok((await student.locator('body').innerText()).includes('No verified study load'));

    const admin = await pageFor('admin@consulta.ai');
    await admin.goto(`${base}/admin/academic-routing?tab=enrollments`);
    await admin.locator('#enrollment-student').selectOption({ label: 'New Enrollment Sample · 29990001' });
    await admin.locator('#enrollment-program').fill('BSIT');
    await admin.locator('#enrollment-program-name').fill('Bachelor of Science in Information Technology');
    await admin.locator('#enrollment-year').fill('Third Year');
    await admin.locator('#enrollment-section').fill('3B');
    await admin.getByRole('checkbox', { name: /EDP-311-A/ }).check();
    await admin.locator('#enrollment-source').fill('FICTIONAL browser enrollment fixture; not an official school record');
    assert.equal(await admin.locator('#enrollment-verified').evaluate(el => el.checkValidity()), false);
    await admin.locator('#enrollment-verified').check();
    await Promise.all([admin.waitForURL(url => url.searchParams.has('edit')), admin.getByRole('button', { name: 'Save verified enrollment' }).click()]);
    assert.ok((await admin.locator('body').innerText()).includes('Verified enrollment saved.'));
    assert.equal(await admin.locator('#enrollment-verified').isChecked(), false, 'Every save needs renewed verification');
    await admin.setViewportSize({ width: 390, height: 844 });
    assert.ok(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await admin.screenshot({ path: path.join(output, 'enrollment-edit-mobile.png'), fullPage: true });

    await student.goto(`${base}/student/study-load`);
    assert.equal(await student.locator('tbody tr').count(), 1);
    assert.ok((await student.locator('tbody').innerText()).includes('EDP-311-A'));
    await student.goto(`${base}/student/requests/create`);
    assert.equal(await student.locator('#study_load_item_id option').count(), 2);
    await student.locator('#study_load_item_id').selectOption({ index: 1 });
    await student.locator('[name=concern_title]').fill('Fictional enrollment workflow check');
    await student.locator('[name=concern_description]').fill('Please help me review the outline for my class project.');
    await student.locator('#privacy_acknowledgment').check();
    await Promise.all([student.waitForURL(/\/student\/requests\/\d+$/), student.getByRole('button', { name: 'Submit and route request' }).click()]);
    const requestId = new URL(student.url()).pathname.split('/').at(-1);

    const faculty = await pageFor('faculty@consulta.ai');
    const response = await faculty.goto(`${base}/faculty/requests/${requestId}`);
    assert.equal(response.status(), 200);
    assert.ok((await faculty.locator('body').innerText()).includes('New Enrollment Sample'));
    assert.ok((await faculty.locator('body').innerText()).includes('EDP-311-A'));
    await faculty.screenshot({ path: path.join(output, 'routed-new-student.png'), fullPage: true });
    assert.deepEqual(errors, []);
    assert.deepEqual(failures, []);
    assert.deepEqual(external, []);
    const result = { registration: true, initiallyUnverified: true, adminVerification: true, renewedVerificationRequired: true,
        currentStudyLoad: true, exactSubjectChoices: true, correctInstructorReceivesRequest: true, mobile: true, errors, failures, external };
    await writeFile(path.join(output, 'academic-flow-results.json'), JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
}
