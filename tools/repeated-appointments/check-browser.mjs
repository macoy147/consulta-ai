import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const directory = path.dirname(fileURLToPath(import.meta.url));
const app = path.resolve(directory, '../..');
const fixture = path.resolve(directory, '../../../../../../.tmp/repeated-browser-20260921');
const base = 'http://127.0.0.1:8375';
if (process.env.REPEATED_E2E_DISPOSABLE !== '1' || await realpath(process.env.REPEATED_E2E_FIXTURE || '') !== await realpath(fixture)
    || process.env.APP_URL !== base || process.env.SESSION_COOKIE !== 'consulta_repeated_fixture_8375') throw new Error('Exact disposable repeated8375 fixture required.');
const state = JSON.parse(await readFile(path.join(fixture, 'fixture-state.json'), 'utf8'));
const output = path.join(fixture, 'results');
await mkdir(output, { recursive: true });
const php = process.env.REPEATED_E2E_PHP || 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
function snapshot() { return JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), 'state'], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true })); }
const before = snapshot();
assert.equal(before.records.appointments.length, 1, 'Start from the fresh fictional browser fixture.');
assert.equal(before.records.appointments[0].status, 'confirmed');
const results = [], errors = [], external = [], serverFailures = [], contexts = [];
const viewportCaptures = new Set([
    'faculty-follow-up-proposal', 'faculty-case-meeting-history', 'student-case-meeting-history',
    'faculty-repeated-appointments', 'student-repeated-appointments',
]);
const screenshots = [];
const browser = await chromium.launch({ executablePath: process.env.REPEATED_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
async function pageFor(context = null) {
    if (!context) {
        context = await browser.newContext({ viewport: { width: 1440, height: 1100 } }); contexts.push(context);
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.origin); return route.abort(); }
            return route.continue();
        });
    }
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => { if (response.status() >= 500) serverFailures.push({ status: response.status(), path: new URL(response.url()).pathname }); });
    page.on('dialog', dialog => dialog.accept());
    return page;
}
async function submit(page, button) { await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), button.click()]); }
async function login(page, email) {
    await page.goto(base + '/login'); await page.locator('#email').fill(email); await page.locator('#password').fill('password123');
    await submit(page, page.getByRole('button', { name: 'Sign in', exact: true }));
    assert.match(page.url(), /\/dashboard$/);
}
async function open(page, pathname) { const response = await page.goto(base + pathname); assert.equal(response.status(), 200, pathname); }
async function capture(page, name) {
    await page.screenshot({ path: path.join(output, name + '.png'), fullPage: true });
    screenshots.push(name + '.png');
    if (viewportCaptures.has(name)) {
        assert.deepEqual(page.viewportSize(), { width: 1440, height: 1100 });
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: path.join(output, name + '-viewport.png'), fullPage: false });
        screenshots.push(name + '-viewport.png');
    }
}
async function mobile(page, pathname, name) {
    await page.setViewportSize({ width: 390, height: 844 }); await open(page, pathname);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Page overflows the mobile viewport.');
    await capture(page, name); await page.setViewportSize({ width: 1440, height: 1100 });
}
function firstOf(value) { return value.records.appointments.find(row => row.id === state.first_appointment_id); }
function preservedFirst(value, expected) { assert.deepEqual(firstOf(value), expected, 'A later meeting changed the first appointment.'); }
function preservedNotes(value) { assert.deepEqual(value.records.case_notes, before.records.case_notes, 'Meeting changes altered existing notes.'); }
try {
    const faculty = await pageFor(); const student = await pageFor(); const limited = await pageFor(); const unrelated = await pageFor();
    await login(faculty, state.faculty_email); await login(student, state.student_email);
    await open(faculty, '/faculty/cases/' + state.case_id);
    assert.equal(await faculty.locator('#meeting-history [data-meeting-id]').count(), 1);
    await faculty.locator('#attendance-outcome').selectOption('completed');
    await faculty.locator('#attendance-reason').fill('Reviewed the initial project outline together.');
    await submit(faculty, faculty.getByRole('button', { name: 'Save attendance', exact: true }));
    const completed = snapshot(); const firstCompleted = firstOf(completed);
    assert.equal(firstCompleted.status, 'completed'); assert.equal(firstCompleted.revision, 2);
    assert.equal(completed.case.case_status, 'in_progress'); preservedNotes(completed);
    assert.equal(await faculty.locator('#follow-up').count(), 1);
    await capture(faculty, 'faculty-follow-up-proposal');
    results.push('Faculty records attendance through the browser; meeting1 completes and an open case offers follow-up scheduling.');

    const stale = await pageFor(faculty.context()); await open(stale, '/faculty/cases/' + state.case_id);
    assert.equal(await stale.locator('form[action$="/workflow/cases/' + state.case_id + '"] input[name=current_appointment_id]').inputValue(), String(state.first_appointment_id));
    const choice = await faculty.locator('#follow-up-slot option').evaluateAll(options => options.find(option => option.value)?.value);
    assert.ok(choice); await faculty.locator('#follow-up-slot').selectOption(choice);
    await faculty.locator('#follow-up-reason').fill('Review the revised outline and discuss the remaining questions.');
    await submit(faculty, faculty.getByRole('button', { name: 'Propose follow-up', exact: true }));
    const proposed = snapshot(); const second = proposed.records.appointments.find(row => row.meeting_number === 2);
    assert.ok(second); assert.equal(second.status, 'pending_student_confirmation'); assert.equal(second.revision, 1);
    assert.equal(proposed.case.current_appointment_id, second.id); preservedFirst(proposed, firstCompleted); preservedNotes(proposed);
    assert.deepEqual(proposed.records.case_action_plan_items, before.records.case_action_plan_items);
    assert.equal(proposed.request.faculty_note, before.request.faculty_note);
    results.push('Follow-up creates a distinct second meeting and preserves the completed first meeting, reviewed request, notes and task.');

    const beforeStale = snapshot();
    await stale.locator('#case-status').selectOption('closed'); await stale.locator('#case-resolution').fill('Attempt from an older case page.');
    await submit(stale, stale.getByRole('button', { name: 'Update case', exact: true }));
    assert.match(await stale.locator('body').innerText(), /appointment has changed/i);
    assert.deepEqual(snapshot(), beforeStale);
    results.push('A stale case form with meeting1 identity cannot close or alter the newly proposed second meeting.');

    await open(student, '/student/appointments');
    const oldRow = student.locator('[data-appointment-id="' + state.first_appointment_id + '"]');
    const secondRow = student.locator('[data-appointment-id="' + second.id + '"]');
    assert.equal(await oldRow.locator('form').count(), 0);
    await submit(student, secondRow.getByRole('button', { name: 'Confirm', exact: true }));
    assert.equal(snapshot().records.appointments.find(row => row.id === second.id).status, 'confirmed');
    await open(student, '/student/cases/' + state.case_id);
    assert.equal(await student.locator('#meeting-history [data-meeting-id]').count(), 2);
    assert.equal(await student.getByText('Preparation for follow-up', { exact: true }).count(), 1);
    assert.equal(await student.getByText('Faculty working note', { exact: true }).count(), 0);
    results.push('Student confirms only meeting2 and sees both meetings plus shared notes, while faculty-only documentation stays private.');

    await open(student, '/student/appointments');
    await secondRow.getByText('Request another schedule', { exact: true }).click();
    await student.locator('#reschedule-date-' + second.id).fill(state.available_date);
    await student.locator('#reschedule-time-' + second.id).fill('15:00');
    await student.locator('#reschedule-reason-' + second.id).fill('A later afternoon time fits my class commitments.');
    await submit(student, secondRow.getByRole('button', { name: 'Send request', exact: true }));
    assert.equal(snapshot().records.appointments.find(row => row.id === second.id).status, 'reschedule_requested');
    await open(faculty, '/faculty/requests/' + state.request_id);
    const replacement = faculty.locator('form').filter({ has: faculty.getByRole('button', { name: 'Accept reschedule & propose replacement', exact: true }) });
    const replacementChoice = await replacement.locator('select[name=candidate_key] option').evaluateAll(options => options.find(option => option.value)?.value);
    assert.ok(replacementChoice); await replacement.locator('select[name=candidate_key]').selectOption(replacementChoice);
    await replacement.locator('textarea[name=faculty_note]').fill('Confirmed an available later consultation time.');
    await submit(faculty, replacement.getByRole('button', { name: 'Accept reschedule & propose replacement', exact: true }));
    const replaced = snapshot(); const revised = replaced.records.appointments.find(row => row.id === second.id);
    assert.equal(replaced.records.appointments.length, 2); assert.equal(revised.meeting_number, 2); assert.equal(revised.revision, 4);
    assert.equal(revised.status, 'pending_student_confirmation'); assert.notEqual(revised.scheduled_start, second.scheduled_start);
    preservedFirst(replaced, firstCompleted); preservedNotes(replaced);
    await open(student, '/student/appointments');
    await submit(student, secondRow.getByRole('button', { name: 'Confirm', exact: true }));
    const reconfirmed = snapshot(); assert.equal(reconfirmed.records.appointments.find(row => row.id === second.id).revision, 5);
    preservedFirst(reconfirmed, firstCompleted);
    results.push('Student reschedules meeting2; faculty replaces only its slot and student reconfirms the same meeting ID. Meeting1 remains byte-for-byte unchanged.');

    await login(unrelated, state.unrelated_email);
    assert.equal((await unrelated.goto(base + '/faculty/cases/' + state.case_id)).status(), 403);
    await login(limited, state.guidance_email); await open(limited, '/guidance-sao/cases/' + state.case_id);
    assert.equal(await limited.locator('#meeting-history').count(), 0); assert.equal(await limited.locator('#follow-up').count(), 0);
    assert.equal(await limited.getByText('Faculty working note', { exact: true }).count(), 0);
    assert.equal(await limited.getByText('Preparation for follow-up', { exact: true }).count(), 0);
    assert.equal(await limited.locator('#action-plans').count(), 0);
    results.push('Unrelated faculty receives403; a limited Guidance referral retains its permitted context without meeting history, academic notes or action plans.');

    await open(faculty, '/faculty/cases/' + state.case_id); await capture(faculty, 'faculty-case-meeting-history');
    await open(student, '/student/cases/' + state.case_id); await capture(student, 'student-case-meeting-history');
    await open(student, '/student/appointments'); await capture(student, 'student-repeated-appointments');
    await open(faculty, '/faculty/appointments'); await capture(faculty, 'faculty-repeated-appointments');
    await mobile(student, '/student/cases/' + state.case_id, 'student-case-meeting-history-mobile');
    await mobile(faculty, '/faculty/appointments', 'faculty-repeated-appointments-mobile');
    results.push('Faculty/student history and appointment pages render on desktop and390px mobile with no page overflow.');

    await open(faculty, '/faculty/cases/' + state.case_id);
    await faculty.locator('#case-status').selectOption('closed'); await faculty.locator('#case-resolution').fill('The planned consultation work is finished.');
    const beforeBlockedClose = snapshot();
    await submit(faculty, faculty.getByRole('button', { name: 'Update case', exact: true }));
    assert.match(await faculty.locator('body').innerText(), /action plan|unfinished|task/i);
    assert.deepEqual(snapshot(), beforeBlockedClose);
    results.push('Existing unfinished task blocks case closure without altering either appointment.');

    const task = faculty.locator('[data-plan-task-id="' + state.task_id + '"]');
    await task.getByText('Update task', { exact: true }).click();
    await faculty.locator('#task-status-' + state.task_id).selectOption('completed');
    await faculty.locator('#task-result-' + state.task_id).fill('The revised outline was received and reviewed.');
    await submit(faculty, task.getByRole('button', { name: 'Save task outcome', exact: true }));
    const taskDone = snapshot(); assert.equal(taskDone.records.case_action_plan_items[0].id, state.task_id);
    assert.equal(taskDone.records.case_action_plan_items[0].status, 'completed'); assert.equal(taskDone.records.case_action_plans[0].status, 'completed');
    await faculty.locator('#case-status').selectOption('closed'); await faculty.locator('#case-resolution').fill('The outline is complete and the remaining follow-up is no longer needed.');
    await submit(faculty, faculty.getByRole('button', { name: 'Update case', exact: true }));
    const final = snapshot(); assert.equal(final.case.case_status, 'closed');
    assert.equal(final.records.appointments.find(row => row.id === second.id).status, 'cancelled');
    assert.equal(final.records.appointments.length, 2); preservedFirst(final, firstCompleted); preservedNotes(final);
    assert.equal(final.records.case_action_plan_items[0].text, before.records.case_action_plan_items[0].text);
    await capture(faculty, 'faculty-closed-case-history');
    await open(student, '/student/appointments'); assert.equal(await student.locator('[data-appointment-id] form').count(), 0);
    await open(student, '/student/cases/' + state.case_id); assert.equal(await student.locator('#meeting-history [data-meeting-id]').count(), 2);
    results.push('Faculty completes the existing task and closes the case, cancelling only the future second meeting while retaining first attendance, notes and task history.');

    assert.deepEqual(errors, []); assert.deepEqual(external, []); assert.deepEqual(serverFailures, []);
    await writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ passed: true, checks: results, pageErrors: errors, externalRequests: external, serverFailures, screenshots,
        fixturePreparation: 'A fictional past confirmed first meeting was seeded before browser actions. No clock override or later schedule manipulation was used.',
        caseId: state.case_id, firstMeetingId: state.first_appointment_id, secondMeetingId: second.id }, null, 2));
    await writeFile(path.join(output, 'final-records.json'), JSON.stringify(final, null, 2));
    console.log(JSON.stringify({ passed: true, checks: results.length, screenshots: screenshots.length, pageErrors: errors.length, externalRequests: external.length, serverFailures: serverFailures.length }));
} catch (error) {
    await writeFile(path.join(output, 'browser-failure.json'), JSON.stringify({ completed: results, error: error.message, pageErrors: errors, externalRequests: external, serverFailures }, null, 2));
    throw error;
} finally { for (const context of contexts) await context.close(); await browser.close(); }
