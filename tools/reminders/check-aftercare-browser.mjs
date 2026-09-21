import assert from 'node:assert/strict';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

// This workflow completes a fictional task and cancels a fictional office record.
// It refuses working application ports and requires an explicitly prepared disposable fixture.
const base = process.env.AFTERCARE_E2E_BASE_URL;
const output = process.env.AFTERCARE_E2E_OUTPUT;
const fixtureFile = process.env.AFTERCARE_E2E_FIXTURE;
if (!base || !output || !fixtureFile || process.env.AFTERCARE_E2E_DISPOSABLE !== '1') {
    throw new Error('Set AFTERCARE_E2E_BASE_URL, AFTERCARE_E2E_OUTPUT, AFTERCARE_E2E_FIXTURE and AFTERCARE_E2E_DISPOSABLE=1.');
}
const target = new URL(base);
if (!['127.0.0.1', 'localhost'].includes(target.hostname) || ['8000', '8001', '8002'].includes(target.port)) {
    throw new Error('Only disposable loopback fixtures outside working ports are allowed.');
}
const fixture = JSON.parse(await readFile(fixtureFile, 'utf8'));
if (!/^CASE-AFTERCARE-[a-f0-9]+$/.test(fixture.case_number) || !Number.isInteger(fixture.case_id) || fixture.notifications.length !== 3) {
    throw new Error('Supply a prepared fictional aftercare fixture.');
}
await mkdir(output, { recursive: true });
const browser = await chromium.launch({
    executablePath: process.env.AFTERCARE_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true,
});
const pages = {};
const contexts = [];
const results = [];
const errors = [];
const external = [];
const routeRole = role => role === 'guidance' ? 'guidance-sao' : role;
const notice = role => fixture.notifications.find(item => item.role === (role === 'guidance' ? 'guidance_sao' : role));
const article = role => pages[role].locator(`[aria-labelledby="notification-title-${notice(role).id}"]`);

try {
    assert.equal(fixture.command_output[1], 'Delivered 0 in-app reminder(s).');
    results.push('The actual scheduler command delivered three aftercare notices; its repeated run delivered zero.');
    for (const role of ['student', 'faculty', 'guidance', 'admin']) {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1050 } });
        contexts.push(context);
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (['http:', 'https:'].includes(url.protocol) && !['127.0.0.1', 'localhost'].includes(url.hostname)) {
                external.push(url.origin);
                return route.abort();
            }
            return route.continue();
        });
        const page = await context.newPage();
        pages[role] = page;
        page.on('pageerror', error => errors.push(error.message));
        page.on('dialog', dialog => dialog.accept());
        await page.goto(`${base}/login`);
        await page.locator('[name=email]').fill(`${role}@consulta.ai`);
        await page.locator('[name=password]').fill('password123');
        await Promise.all([page.waitForURL(`**/${routeRole(role)}/dashboard`), page.locator('button[type=submit]').click()]);
        await page.goto(`${base}/${routeRole(role)}/notifications`);
        if (role === 'admin') {
            for (const item of fixture.notifications) assert.equal(await page.locator(`#notification-title-${item.id}`).count(), 0);
        } else {
            assert.equal(await article(role).count(), 1);
            assert.match(await article(role).getAttribute('class'), /notification-unread/);
            assert.equal((await article(role).innerText()).includes('PrivateOfficeAftercareMarker'), false);
            assert.equal((await article(role).innerText()).includes('Bring the revised study schedule'), false);
            if (role !== 'guidance') assert.equal(await page.getByRole('heading', { name: 'Office follow-up due today', exact: true }).count(), 0);
            await article(role).screenshot({ path: path.join(output, `${role}-due-reminder.png`) });
        }
    }
    results.push('Student and current Faculty receive the task notice; only assigned Guidance receives the office notice; Admin receives neither.');

    await Promise.all([pages.student.waitForURL(`**/student/cases/${fixture.case_id}`), article('student').getByRole('button', { name: 'Open: Action-plan task due today' }).click()]);
    assert.equal(await pages.student.locator(`[data-plan-id="${fixture.plan_id}"]`).count(), 1);
    assert.equal(await pages.student.locator(`[data-office-record-id="${fixture.office_id}"]`).count(), 0);
    assert.equal((await pages.student.locator('body').innerText()).includes('PrivateOfficeAftercareMarker'), false);
    await pages.student.goto(`${base}/student/notifications`);
    assert.doesNotMatch(await article('student').getAttribute('class'), /notification-unread/);
    assert.equal(await article('student').locator('.notification-timestamps dt').filter({ hasText: /^Read$/ }).count(), 1);
    results.push('Open reaches the authorized case, persists first-read state and keeps private office records absent from the student view.');

    await pages.student.setViewportSize({ width: 390, height: 844 });
    await pages.student.waitForFunction(() => document.querySelector('.sidebar').getBoundingClientRect().right <= 0);
    assert.ok(await pages.student.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await pages.student.screenshot({ path: path.join(output, 'student-reminders-mobile.png'), fullPage: true });
    results.push('The real notifications inbox fits the mobile viewport.');

    await Promise.all([pages.faculty.waitForURL(`**/faculty/cases/${fixture.case_id}`), article('faculty').getByRole('button', { name: 'Open: Action-plan task due today' }).click()]);
    const task = pages.faculty.locator(`[data-plan-task-id="${fixture.task_id}"]`);
    await task.locator('summary').filter({ hasText: 'Update task' }).click();
    await task.locator('[name=status]').selectOption('completed');
    await task.locator('[name=private_result]').fill('Fictional verification: revised schedule reviewed.');
    await Promise.all([pages.faculty.waitForURL(`**/faculty/cases/${fixture.case_id}`), task.getByRole('button', { name: 'Save task outcome', exact: true }).click()]);
    await pages.faculty.waitForLoadState('networkidle');
    assert.match(await pages.faculty.locator(`[data-plan-task-id="${fixture.task_id}"]`).innerText(), /Completed/);
    for (const role of ['student', 'faculty']) {
        await pages[role].goto(`${base}/${role}/notifications`);
        assert.equal(await article(role).count(), 0);
    }
    results.push('Completing the task through its actual Faculty form removes both stale task reminders.');

    await Promise.all([pages.guidance.waitForURL(`**/guidance-sao/cases/${fixture.case_id}`), article('guidance').getByRole('button', { name: 'Open: Office follow-up due today' }).click()]);
    const office = pages.guidance.locator(`[data-office-record-id="${fixture.office_id}"]`);
    assert.equal(await office.count(), 1);
    await office.locator('summary').filter({ hasText: 'Cancel record' }).click();
    await office.locator('[name=private_reason]').fill('Fictional verification: follow-up replaced after staff review.');
    await Promise.all([pages.guidance.waitForURL(`**/guidance-sao/cases/${fixture.case_id}`), office.getByRole('button', { name: 'Cancel record', exact: true }).click()]);
    await pages.guidance.waitForLoadState('networkidle');
    assert.equal(await pages.guidance.locator(`[data-office-record-id="${fixture.office_id}"] .status-cancelled`).count(), 1);
    await pages.guidance.goto(`${base}/guidance-sao/notifications`);
    assert.equal(await article('guidance').count(), 0);
    results.push('Cancelling the office follow-up through its actual Guidance form removes its stale notice.');

    for (const role of ['student', 'faculty', 'guidance']) {
        const csrf = await pages[role].locator('meta[name=csrf-token]').getAttribute('content');
        const response = await pages[role].request.post(`${base}/notifications/${notice(role).id}/read`, { form: { _token: csrf } });
        assert.equal(response.status(), 403);
    }
    results.push('Previously delivered reminder links are refused after their source work is completed or cancelled.');
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    await writeFile(path.join(output, 'aftercare-browser-results.json'), JSON.stringify({ results, errors, external, fixtureCase: fixture.case_number }, null, 2));
    console.log(JSON.stringify({ checks: results.length, results, output }, null, 2));
} finally {
    for (const context of contexts) await context.close();
    await browser.close();
}
