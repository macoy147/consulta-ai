import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.PAGE_TOUR_BASE_URL, output = process.env.PAGE_TOUR_OUTPUT;
if (base !== 'http://127.0.0.1:8368' || process.env.PAGE_TOUR_ISOLATED !== 'true' || !output) {
    throw new Error('Use the disposable fictional fixture on port 8368 after the time/audit browser flow.');
}
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const errors = [], failures = [], external = [];
const watch = page => {
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => { if (response.status() >= 400) failures.push([response.status(), response.url()]); });
    page.on('dialog', dialog => dialog.accept());
};
async function login(role) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' });
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.href); return route.abort(); }
        return route.continue();
    });
    const page = await context.newPage(); watch(page);
    await page.goto(base+'/login');
    await page.locator('[name=email]').fill(role+'@consulta.ai');
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Sign in', exact: true }).click()]);
    return page;
}
async function submit(page, button) {
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), button.click()]);
}
const appointmentRow = page => page.locator('tbody tr').filter({ hasText: 'CR-DEMO-001' });
async function askForAnotherTime(student) {
    await student.goto(base+'/student/appointments');
    const row = appointmentRow(student);
    await row.locator('summary').filter({ hasText: 'Request another schedule' }).click();
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
    await row.locator('[name=requested_date]').fill(today);
    await row.locator('form:has([name=requested_date]) [name=reason]').fill('A different fictional meeting time is needed.');
    await submit(student, row.getByRole('button', { name: 'Send request', exact: true }));
    assert.ok((await appointmentRow(student).innerText()).includes('Waiting for staff response'));
}
async function replaceProposal(faculty) {
    await faculty.goto(base+'/faculty/requests/1');
    const options = faculty.locator('select[name=candidate_key] option[value]').filter({ hasText: /AM|PM/ });
    assert.ok(await options.count() > 0);
    await faculty.locator('select[name=candidate_key]').selectOption(await options.first().getAttribute('value'));
    await submit(faculty, faculty.getByRole('button', { name: 'Accept reschedule & propose replacement', exact: true }));
    assert.ok((await faculty.locator('main').innerText()).includes('Pending Student Confirmation'));
}
try {
    const student = await login('student'), faculty = await login('faculty');
    await askForAnotherTime(student);
    await replaceProposal(faculty);
    const staleConfirm = await student.context().newPage(); watch(staleConfirm);
    const staleCancel = await student.context().newPage(); watch(staleCancel);
    await staleConfirm.goto(base+'/student/appointments');
    await staleCancel.goto(base+'/student/appointments');
    const oldRevision = await appointmentRow(staleConfirm).locator('[name=appointment_revision]').first().inputValue();
    await askForAnotherTime(student);
    await replaceProposal(faculty);
    await student.goto(base+'/student/appointments');
    const currentRevision = await appointmentRow(student).locator('[name=appointment_revision]').first().inputValue();
    assert.ok(Number(currentRevision) > Number(oldRevision));
    await submit(staleConfirm, appointmentRow(staleConfirm).getByRole('button', { name: 'Confirm', exact: true }));
    const warning = 'This appointment has changed. Refresh the page and try again.';
    assert.ok((await staleConfirm.locator('main').innerText()).includes(warning));
    assert.ok((await appointmentRow(staleConfirm).innerText()).includes('Pending Student Confirmation'));
    const oldCancel = appointmentRow(staleCancel);
    await oldCancel.locator('summary').filter({ hasText: 'Cancel appointment' }).click();
    const cancelForm = oldCancel.locator('form').filter({ has: staleCancel.getByRole('button', { name: 'Cancel appointment', exact: true }) });
    await cancelForm.locator('[name=reason]').fill('This old tab must not cancel the new schedule.');
    await submit(staleCancel, cancelForm.getByRole('button', { name: 'Cancel appointment', exact: true }));
    assert.ok((await staleCancel.locator('main').innerText()).includes(warning));
    assert.ok((await appointmentRow(staleCancel).innerText()).includes('Pending Student Confirmation'));
    await staleCancel.setViewportSize({ width: 390, height: 844 });
    assert.ok(await staleCancel.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
    await staleCancel.screenshot({ path: path.join(output, 'stale-appointment-mobile.png'), fullPage: true, animations: 'disabled' });
    await student.reload();
    await submit(student, appointmentRow(student).getByRole('button', { name: 'Confirm', exact: true }));
    assert.ok((await appointmentRow(student).innerText()).includes('Confirmed'));
    assert.equal(await appointmentRow(student).getByRole('button', { name: 'Confirm', exact: true }).count(), 0);
    assert.deepEqual(errors, []); assert.deepEqual(failures, []); assert.deepEqual(external, []);
    const result = { oldRevision, currentRevision, actualReplacement: true, staleConfirmationRejected: true,
        staleCancellationRejected: true, refreshThenConfirmation: true, mobile: true, errors, failures, external };
    await writeFile(path.join(output, 'proposal-version-results.json'), JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally { await browser.close(); }
