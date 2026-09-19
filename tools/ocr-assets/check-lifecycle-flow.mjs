import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.PAGE_TOUR_BASE_URL;
const output = process.env.PAGE_TOUR_OUTPUT;
if (base !== 'http://127.0.0.1:8368' || process.env.PAGE_TOUR_ISOLATED !== 'true' || !output) {
    throw new Error('Lifecycle writes require the isolated fictional fixture on port 8368.');
}
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const errors = [], failures = [], external = [];
async function signedIn(email) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.href); return route.abort(); }
        return route.continue();
    });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => { if (response.status() >= 400) failures.push([response.status(), response.url()]); });
    page.on('dialog', dialog => dialog.accept());
    await page.goto(`${base}/login`);
    await page.locator('[name=email]').fill(email);
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Sign in', exact: true }).click()]);
    return page;
}
async function submit(page, button) {
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), button.click()]);
}
try {
    const faculty = await signedIn('faculty@consulta.ai');
    await faculty.goto(`${base}/faculty/cases/3`);
    await faculty.locator('#attendance-outcome').selectOption('completed');
    await faculty.locator('#attendance-reason').fill('StaffPrivateAttendanceFixture: the fictional consultation ended.');
    await submit(faculty, faculty.getByRole('button', { name: 'Save attendance' }));
    assert.ok((await faculty.locator('body').innerText()).includes('Attendance recorded.'));
    assert.equal(await faculty.getByRole('button', { name: 'Save attendance' }).count(), 0);
    await faculty.locator('#case-status').selectOption('closed');
    await faculty.locator('#case-resolution').fill('StaffPrivateResolutionFixture: academic follow-up is complete.');
    await submit(faculty, faculty.getByRole('button', { name: 'Update case' }));
    assert.equal(await faculty.getByRole('button', { name: 'Reopen case' }).count(), 1);
    await faculty.screenshot({ path: path.join(output, 'closed-case.png'), fullPage: true });
    await faculty.locator('#reopen-reason').fill('StaffPrivateReopenFixture: additional follow-up is required.');
    await submit(faculty, faculty.getByRole('button', { name: 'Reopen case' }));
    assert.ok((await faculty.locator('body').innerText()).includes('Case reopened for follow-up.'));
    assert.ok((await faculty.locator('.case-activity').innerText()).includes('Case closed'));
    assert.ok((await faculty.locator('.case-activity').innerText()).includes('Consultation completed'));
    assert.equal(await faculty.getByRole('button', { name: 'Save attendance' }).count(), 0);
    await faculty.screenshot({ path: path.join(output, 'reopened-case.png'), fullPage: true });

    const student = await signedIn('student@consulta.ai');
    await student.goto(`${base}/student/cases/3`);
    const studentCase = await student.locator('body').innerText();
    assert.ok(studentCase.includes('Consultation completed'));
    assert.ok(!/StaffPrivateAttendanceFixture|StaffPrivateResolutionFixture|StaffPrivateReopenFixture/.test(studentCase));
    assert.equal(await student.getByRole('button', { name: 'Update case' }).count(), 0);
    await student.setViewportSize({ width: 390, height: 844 });
    assert.ok(await student.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await student.screenshot({ path: path.join(output, 'student-activity-mobile.png'), fullPage: true, animations: 'disabled' });

    await faculty.goto(`${base}/faculty/cases/4`);
    await faculty.locator('#attendance-outcome').selectOption('no_show');
    await faculty.locator('#attendance-reason').fill('The fictional student did not attend the confirmed meeting.');
    await submit(faculty, faculty.getByRole('button', { name: 'Save attendance' }));
    assert.ok((await faculty.locator('body').innerText()).includes('Student marked absent'));
    await faculty.setViewportSize({ width: 390, height: 844 });
    assert.ok(await faculty.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await faculty.screenshot({ path: path.join(output, 'no-show-case-mobile.png'), fullPage: true, animations: 'disabled' });

    await student.goto(`${base}/student/appointments`);
    let row = student.locator('tbody tr').filter({ hasText: 'CR-DEMO-002' });
    await submit(student, row.getByRole('button', { name: 'Confirm', exact: true }));
    row = student.locator('tbody tr').filter({ hasText: 'CR-DEMO-002' });
    await row.locator('summary').filter({ hasText: 'Cancel appointment' }).click();
    await row.locator('[name=reason]').last().fill('The fictional appointment is no longer needed.');
    await submit(student, row.getByRole('button', { name: 'Cancel appointment', exact: true }));
    row = student.locator('tbody tr').filter({ hasText: 'CR-DEMO-002' });
    assert.ok((await row.innerText()).includes('Cancelled'));
    assert.equal(await row.getByRole('button').count(), 0);
    await faculty.goto(`${base}/faculty/cases/2`);
    await faculty.locator('#reopen-reason').fill('Continue the fictional case with a documented follow-up.');
    await submit(faculty, faculty.getByRole('button', { name: 'Reopen case' }));
    assert.ok((await faculty.locator('body').innerText()).includes('Cancelled'));
    assert.ok((await faculty.locator('.case-activity').innerText()).includes('Appointment cancelled'));
    assert.deepEqual(errors, []);
    assert.deepEqual(failures, []);
    assert.deepEqual(external, []);
    const result = { attendanceCompleted: true, noShow: true, closure: true, reopeningRetainsAttendance: true,
        studentConfirmationAndCancellation: true, cancellationHistoryRetained: true, privateReasonsHiddenFromStudent: true,
        mobile: true, errors, failures, external };
    await writeFile(path.join(output, 'lifecycle-results.json'), JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally { await browser.close(); }
