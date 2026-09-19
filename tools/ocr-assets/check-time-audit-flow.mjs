import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.PAGE_TOUR_BASE_URL, output = process.env.PAGE_TOUR_OUTPUT;
if (base !== 'http://127.0.0.1:8368' || process.env.PAGE_TOUR_ISOLATED !== 'true' || !output) {
    throw new Error('Workflow writes require the isolated fictional fixture on port 8368.');
}
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const errors = [], failures = [], external = [];
async function submit(page, button) {
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), button.click()]);
}
async function login(role) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' });
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.href); return route.abort(); }
        return route.continue();
    });
    const page = await context.newPage();
    page.on('pageerror', e => errors.push(e.message));
    page.on('response', r => { if (r.status() >= 400) failures.push([r.status(), r.url()]); });
    page.on('dialog', d => d.accept());
    await page.goto(base+'/login');
    await page.locator('[name=email]').fill(role+'@consulta.ai');
    await page.locator('[name=password]').fill('password123');
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Sign in', exact: true }).click()]);
    return page;
}
try {
    const faculty = await login('faculty');
    await faculty.goto(base+'/faculty/requests/1');
    await submit(faculty, faculty.getByRole('button', { name: 'Accept automated suggestion', exact: true }));
    const choice = faculty.locator('[name=candidate_key]').first();
    await choice.check();
    const key = await choice.inputValue();
    assert.ok(key.startsWith('ph1|'));
    const digits = key.split('|').at(-1);
    const instant = new Date(`${digits.slice(0,4)}-${digits.slice(4,6)}-${digits.slice(6,8)}T${digits.slice(8,10)}:${digits.slice(10,12)}:00+08:00`);
    const localDate = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', month: 'short', day: '2-digit', year: 'numeric' }).format(instant);
    const localTime = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit', hour12: true }).format(instant);
    const privateNote = 'Fictional appointment note excluded from administrator audit.';
    await faculty.locator('[name=faculty_note]').fill(privateNote);
    await submit(faculty, faculty.getByRole('button', { name: 'Accept request & propose selected schedule', exact: true }));
    assert.ok((await faculty.locator('main').innerText()).includes(localDate));
    assert.ok((await faculty.locator('main').innerText()).includes(localTime));

    const student = await login('student');
    await student.goto(base+'/student/appointments');
    const appointment = student.locator('tbody tr').filter({ hasText: 'CR-DEMO-001' });
    assert.ok((await appointment.innerText()).includes(localDate));
    assert.ok((await appointment.innerText()).includes(localTime));
    await submit(student, appointment.getByRole('button', { name: 'Confirm', exact: true }));
    assert.ok((await appointment.innerText()).includes('Confirmed'));
    await student.setViewportSize({ width: 390, height: 844 });
    assert.ok(await student.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
    await student.screenshot({ path: path.join(output, 'confirmed-local-time-mobile.png'), fullPage: true, animations: 'disabled' });
    await student.goto(base+'/student/cases/1');
    assert.ok((await student.locator('main').innerText()).includes('Philippine time (UTC+8)'));

    const admin = await login('admin');
    await admin.goto(base+'/admin/audit-logs');
    const body = await admin.locator('main').innerText();
    assert.ok(body.includes('Case Appointment Proposed'));
    assert.ok(body.includes('Case Appointment Confirmed'));
    assert.ok(!body.includes(privateNote));
    assert.equal(await admin.locator('main form[method="POST"]').count(), 0);
    const proposed = admin.locator('tbody tr').filter({ hasText: 'Case Appointment Proposed' });
    const actor = (await proposed.locator('td').nth(1).innerText()).match(/#(\d+)/)[1];
    const today = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
    await admin.locator('[name=action]').selectOption('case.appointment_proposed');
    await admin.locator('[name=actor_id]').fill(actor);
    await admin.locator('[name=from]').fill(today);
    await admin.locator('[name=to]').fill(today);
    await submit(admin, admin.getByRole('button', { name: 'Filter', exact: true }));
    assert.equal(await admin.locator('tbody tr').count(), 1);
    assert.ok((await admin.locator('tbody').innerText()).includes('Case Appointment Proposed'));
    assert.ok(!(await admin.locator('tbody').innerText()).includes('Case Appointment Confirmed'));
    await admin.screenshot({ path: path.join(output, 'audit-filtered-desktop.png'), fullPage: true, animations: 'disabled' });
    await admin.setViewportSize({ width: 390, height: 844 });
    assert.ok(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
    await admin.screenshot({ path: path.join(output, 'audit-filtered-mobile.png'), fullPage: true, animations: 'disabled' });
    await admin.getByRole('link', { name: 'Clear', exact: true }).click();
    assert.ok(await admin.locator('tbody tr').count() > 1);
    assert.deepEqual(errors, []); assert.deepEqual(failures, []); assert.deepEqual(external, []);
    const result = { localDate, localTime, expectedUtc: instant.toISOString(), proposalAndConfirmation: true,
        auditActions: true, accountAndDateFilters: true, auditReadOnly: true, privateNoteAbsent: true,
        mobile: true, errors, failures, external };
    await writeFile(path.join(output, 'time-audit-results.json'), JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally { await browser.close(); }
