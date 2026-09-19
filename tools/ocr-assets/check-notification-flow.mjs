import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base = process.env.PAGE_TOUR_BASE_URL;
const output = process.env.PAGE_TOUR_OUTPUT;
if (base !== 'http://127.0.0.1:8368' || process.env.PAGE_TOUR_ISOLATED !== 'true' || !output) {
    throw new Error('Notification writes require the isolated fictional fixture on port 8368.');
}
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const errors = [], failures = [], external = [], checked = [];
const pages = {};
async function submit(page, button) {
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), button.click()]);
}
try {
    for (const role of ['student', 'faculty', 'dean', 'guidance', 'admin']) {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' });
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.href); return route.abort(); }
            return route.continue();
        });
        const page = await context.newPage();
        pages[role] = page;
        page.on('pageerror', e => errors.push(e.message));
        page.on('response', response => { if (response.status() >= 400) failures.push([response.status(), response.url()]); });
        page.on('dialog', dialog => dialog.accept());
        await page.goto(base+'/login');
        await page.locator('[name=email]').fill(role+'@consulta.ai');
        await page.locator('[name=password]').fill('password123');
        await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Sign in', exact: true }).click()]);
        const inbox = base+'/'+(role === 'guidance' ? 'guidance-sao' : role)+'/notifications';
        await page.goto(inbox);
        assert.ok(await page.locator('.notification-item').count() > 0);
        assert.equal(await page.getByText('Coming soon', { exact: true }).count(), 0);
        assert.ok(!(await page.locator('.notification-list').innerText()).includes('Project scope consultation'));
        if (role === 'student' || role === 'faculty') assert.equal(await page.getByRole('heading', { name: 'Upcoming appointment', exact: true }).count(), 1);
        if (role === 'guidance' || role === 'dean') assert.equal(await page.getByRole('heading', { name: 'New referral', exact: true }).count(), 1);
        if (role === 'admin') assert.equal(await page.locator('.notification-item').count(), 1);
        await page.setViewportSize({ width: 390, height: 844 });
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth+1));
        await page.screenshot({ path: path.join(output, role+'-unread-mobile.png'), fullPage: true, animations: 'disabled' });
        await submit(page, page.getByRole('button', { name: 'Open: Profile updated', exact: true }));
        assert.ok(page.url().endsWith('/profile'));
        await page.goto(inbox);
        const readRow = page.locator('.notification-item').filter({ has: page.getByRole('heading', { name: 'Profile updated', exact: true }) });
        const firstRead = await readRow.locator('time').last().getAttribute('datetime');
        assert.equal(await readRow.locator('time').count(), 2);
        await submit(page, readRow.getByRole('button', { name: 'Open: Profile updated', exact: true }));
        await page.goto(inbox);
        assert.equal(await readRow.locator('time').last().getAttribute('datetime'), firstRead);
        if (await page.getByRole('button', { name: 'Mark all as read', exact: true }).count()) {
            await submit(page, page.getByRole('button', { name: 'Mark all as read', exact: true }));
        }
        await page.getByRole('link', { name: /^Unread / }).click();
        assert.equal(await page.getByText('No unread notifications', { exact: true }).count(), 1);
        await page.reload();
        assert.equal(await page.locator('.notification-unread').count(), 0);
        checked.push(role);
    }
    const student = pages.student;
    await student.goto(base+'/student/appointments');
    const row = student.locator('tbody tr').filter({ hasText: 'CR-DEMO-002' });
    await row.locator('summary').filter({ hasText: 'Cancel appointment' }).click();
    await row.locator('[name=reason]').last().fill('The fictional session is no longer needed.');
    await submit(student, row.getByRole('button', { name: 'Cancel appointment', exact: true }));
    await student.goto(base+'/student/notifications');
    assert.equal(await student.getByRole('heading', { name: 'Upcoming appointment', exact: true }).count(), 0);
    const faculty = pages.faculty;
    await faculty.goto(base+'/faculty/notifications?unread=1');
    assert.equal(await faculty.getByRole('heading', { name: 'Appointment cancelled', exact: true }).count(), 1);
    assert.ok(!(await faculty.locator('.notification-list').innerText()).includes('The fictional session is no longer needed.'));
    await faculty.screenshot({ path: path.join(output, 'faculty-cancellation-mobile.png'), fullPage: true, animations: 'disabled' });
    await submit(faculty, faculty.getByRole('button', { name: 'Open: Appointment cancelled', exact: true }));
    assert.ok(faculty.url().endsWith('/faculty/cases/2'));
    assert.ok((await faculty.locator('main').innerText()).includes('Cancelled'));
    assert.deepEqual(errors, []); assert.deepEqual(failures, []); assert.deepEqual(external, []);
    const result = { roles: checked, deliveredReminders: true, referralInbox: true, readPersists: true,
        firstReadPreserved: true, markAll: true, unreadFilter: true, mobile: true,
        cancellationDelivery: true, cancelledReminderHidden: true, privateReasonsAbsent: true, errors, failures, external };
    await writeFile(path.join(output, 'notification-results.json'), JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally { await browser.close(); }
