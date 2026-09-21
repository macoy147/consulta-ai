import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath } from 'node:fs/promises';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const directory = path.dirname(fileURLToPath(import.meta.url));
const app = path.resolve(directory, '../..');
const fixture = path.resolve(directory, '../../../../../../.tmp/class-meetings-20260921/browser');
const base = 'http://127.0.0.1:8376';
if (process.env.CLASS_MEETINGS_E2E_DISPOSABLE !== '1' || await realpath(process.env.CLASS_MEETINGS_E2E_FIXTURE || '') !== await realpath(fixture)
    || process.env.APP_URL !== base || process.env.SESSION_COOKIE !== 'consulta_class_meetings_fixture_8376') throw new Error('Exact disposable class-meetings8376 fixture required.');
const state = JSON.parse(await readFile(path.join(fixture, 'fixture-state.json'), 'utf8'));
const output = path.join(fixture, 'results'); await mkdir(output, { recursive: true });
const php = process.env.CLASS_MEETINGS_E2E_PHP || 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe';
function readFixture(mode = 'state') {
    return JSON.parse(execFileSync(php, [path.join(directory, 'prepare-browser.php'), mode], { cwd: app, env: process.env, encoding: 'utf8', windowsHide: true }));
}
const initial = readFixture();
assert.ok(!initial.class_offerings.some(row => row.edp_code === state.edp_code), 'Start with a fresh fictional fixture.');
const results = [], errors = [], external = [], serverFailures = [], contexts = [], screenshots = [];
const browser = await chromium.launch({ executablePath: process.env.CLASS_MEETINGS_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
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
    page.on('dialog', dialog => dialog.accept()); return page;
}
async function submit(page, button) { const [response] = await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), button.click()]); return response; }
async function login(page, email) {
    await page.goto(base + '/login'); await page.locator('#email').fill(email); await page.locator('#password').fill('password123');
    await submit(page, page.getByRole('button', { name: 'Sign in', exact: true })); assert.match(page.url(), /\/dashboard$/);
}
async function open(page, url) { const response = await page.goto(base + url); assert.equal(response.status(), 200, url); }
async function capture(page, name, mobile = false, viewportTarget = null) {
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: path.join(output, name + '.png'), fullPage: true }); screenshots.push(name + '.png');
    if (!mobile) {
        if (viewportTarget) await page.locator(viewportTarget).scrollIntoViewIfNeeded();
        await page.screenshot({ path: path.join(output, name + '-viewport.png'), fullPage: false }); screenshots.push(name + '-viewport.png');
    }
}
function offering(snapshot) { return snapshot.class_offerings.find(row => row.edp_code === state.edp_code); }
function meetings(snapshot) { const id = offering(snapshot)?.id; return snapshot.class_offering_meetings.filter(row => row.class_offering_id === id).sort((a, b) => a.position - b.position); }
async function fillMeeting(page, index, data) {
    const row = page.locator('#class-meetings [data-class-meeting]').nth(index);
    for (const field of ['day_of_week', 'delivery_mode']) await row.locator(`[data-meeting-field="${field}"]`).selectOption(data[field]);
    for (const field of ['start_time', 'end_time', 'room_or_link']) await row.locator(`[data-meeting-field="${field}"]`).fill(data[field]);
}
function assertUnchanged(before) { assert.deepEqual(readFixture(), before, 'Rejected operation changed the fixture database.'); }
async function rejectedCandidate(page, request, key) {
    const before = readFixture();
    const result = await page.evaluate(async ({ requestId, key }) => {
        const token = document.querySelector('input[name="_token"]').value;
        const response = await fetch(`/faculty/requests/${requestId}/propose`, { method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ _token: token, candidate_key: key, appointment_revision: '0', current_appointment_id: '0', faculty_note: 'Review the available consultation schedule.' }) });
        return { status: response.status, text: await response.text() };
    }, { requestId: request.id, key });
    // These web routes deliberately render HTML errors, including when Accept requests JSON.
    assert.equal(result.status, 422); assertUnchanged(before);
}
try {
    const admin = await pageFor(), student = await pageFor(), faculty = await pageFor(), otherFaculty = await pageFor();
    await login(admin, state.admin_email); await login(student, state.student_email); await login(faculty, state.faculty_email);
    await login(otherFaculty, state.requests.student.faculty_email);
    await open(admin, '/admin/academic-routing?tab=offerings');
    await admin.locator('#offering-term').selectOption(String(state.term_id)); await admin.locator('#offering-subject').selectOption(String(state.subject_id));
    await admin.locator('#edp-code').fill(state.edp_code); await admin.locator('#program-code').fill('BSIT'); await admin.locator('#section-code').fill('3M');
    await admin.getByRole('button', { name: 'Add meeting', exact: true }).click(); await admin.getByRole('button', { name: 'Add meeting', exact: true }).click();
    await admin.getByRole('button', { name: 'Add meeting', exact: true }).click();
    await admin.locator('#class-meetings [data-class-meeting]').nth(1).locator('[data-remove-meeting]').click();
    assert.equal(await admin.locator('#class-meetings [data-class-meeting]').count(), 3);
    assert.equal(await admin.locator('#class-meetings [data-meeting-field]').evaluateAll(fields => new Set(fields.map(field => field.id)).size === fields.length && fields.every(field => field.labels?.length === 1)), true);
    for (let index = 0; index < state.meetings.length; index++) await fillMeeting(admin, index, state.meetings[index]);
    await submit(admin, admin.getByRole('button', { name: 'Save class', exact: true }));
    const created = readFixture(), createdOffering = offering(created); assert.ok(createdOffering); assert.equal(createdOffering.schedule_revision, 1);
    assert.deepEqual(meetings(created).map(row => [row.position, row.day_of_week, row.start_time.slice(0, 5), row.end_time.slice(0, 5), row.room_or_link, row.delivery_mode]),
        state.meetings.map((row, index) => [index + 1, row.day_of_week, row.start_time, row.end_time, row.room_or_link, row.delivery_mode]));
    assert.equal(createdOffering.day_of_week, 'Monday'); assert.equal(createdOffering.start_time.slice(0, 5), '09:00');
    const editUrl = '/admin/academic-routing?tab=offerings&edit=' + createdOffering.id;
    await open(admin, editUrl); assert.equal(await admin.locator('#class-meetings [data-class-meeting]').count(), 3);
    results.push('Admin creates, reloads and orders three distinct Monday/Wednesday/Friday blocks; add/remove controls retain valid field names and the first-block projection.');

    for (const instructorId of [state.faculty_two_id, state.faculty_three_id]) {
        const before = readFixture(); await admin.locator('#class-instructor').selectOption(String(instructorId));
        await submit(admin, admin.getByRole('button', { name: 'Save instructor', exact: true }));
        assert.match(await admin.locator('body').innerText(), /another class during a meeting block/i); assertUnchanged(before);
        await open(admin, editUrl);
    }
    await admin.locator('#class-instructor').selectOption(String(state.faculty_id));
    await submit(admin, admin.getByRole('button', { name: 'Save instructor', exact: true }));
    assert.equal(offering(readFixture()).schedule_revision, 2);
    results.push('Instructor assignments are rejected for overlaps found only in the second or third block; a conflict-free instructor is assigned and advances the revision.');

    const staleClass = await pageFor(admin.context()), staleInstructor = await pageFor(admin.context());
    await open(staleClass, editUrl); await open(staleInstructor, editUrl); await open(admin, editUrl);
    await admin.locator('#class-meetings [data-class-meeting]').nth(2).locator('[data-meeting-field="room_or_link"]').fill('Room 306');
    await submit(admin, admin.getByRole('button', { name: 'Save class', exact: true }));
    const revised = readFixture(); assert.equal(offering(revised).schedule_revision, 3); assert.equal(meetings(revised)[2].room_or_link, 'Room 306');
    await staleClass.locator('#section-code').fill('OLD'); await submit(staleClass, staleClass.getByRole('button', { name: 'Save class', exact: true }));
    assert.match(await staleClass.locator('body').innerText(), /class has changed/i); assertUnchanged(revised);
    await staleInstructor.locator('#class-instructor').selectOption(''); await submit(staleInstructor, staleInstructor.getByRole('button', { name: 'Save instructor', exact: true }));
    assert.match(await staleInstructor.locator('body').innerText(), /class has changed/i); assertUnchanged(revised);
    results.push('Editing a later meeting advances revision; stale class and instructor tabs cannot overwrite the saved schedule or assignment.');

    await open(admin, editUrl); await admin.getByRole('button', { name: 'Add meeting', exact: true }).click();
    await fillMeeting(admin, 3, { ...state.meetings[1], start_time: '10:30', end_time: '11:30' });
    const beforeOverlap = readFixture(); await submit(admin, admin.getByRole('button', { name: 'Save class', exact: true }));
    assert.match(await admin.locator('body').innerText(), /must not overlap/i); assertUnchanged(beforeOverlap);
    assert.equal(await admin.locator('#class-meetings [data-class-meeting]').count(), 4, 'Validation retains entered blocks.');
    await open(admin, editUrl + '&search=' + encodeURIComponent(state.edp_code)); await capture(admin, 'admin-class-meetings');
    results.push('Overlapping blocks fail without partial writes, and validation preserves all entered meeting rows for correction.');

    for (const malformed of ['scalar', 'row-scalar', 'nested-day']) {
        await open(admin, editUrl); await admin.locator('#program-code').fill('BSIT-KEPT');
        await admin.evaluate(({ offeringId, malformed }) => {
            const form = document.querySelector(`form[action$="/admin/academic-routing/offerings/${offeringId}"]`);
            form.querySelectorAll('[name^="meetings"]').forEach(field => field.remove());
            const fields = malformed === 'scalar' ? { meetings: 'invalid' }
                : malformed === 'row-scalar' ? { 'meetings[0]': 'invalid' }
                : { 'meetings[0][day_of_week][nested]': 'Monday', 'meetings[0][start_time]': '09:00',
                    'meetings[0][end_time]': '10:00', 'meetings[0][room_or_link]': 'Room 301', 'meetings[0][delivery_mode]': 'Face-to-face' };
            for (const [name, value] of Object.entries(fields)) {
                const field = document.createElement('input'); field.type = 'hidden'; field.name = name; field.value = value; form.append(field);
            }
        }, { offeringId: createdOffering.id, malformed });
        const beforeMalformed = readFixture();
        const response = await submit(admin, admin.getByRole('button', { name: 'Save class', exact: true }));
        assert.equal(response.status(), 200, 'Malformed meeting data must return a working correction form.');
        assert.equal(await admin.locator('#program-code').inputValue(), 'BSIT-KEPT');
        assert.ok(await admin.locator('#class-meetings [data-class-meeting]').count() >= 1);
        assertUnchanged(beforeMalformed);
    }
    results.push('Malformed scalar collections, scalar rows and nested day values return200 correction forms, preserve other entered fields and make no database changes.');

    const enrollmentUrl = '/admin/academic-routing?tab=enrollments&edit=' + state.study_load_id;
    await open(admin, enrollmentUrl);
    const choice = admin.locator('label[for="enrollment-class-' + createdOffering.id + '"]');
    assert.equal(await choice.locator('[data-class-meeting-display]').count(), 3);
    for (const day of ['Monday', 'Wednesday', 'Friday']) assert.match(await choice.innerText(), new RegExp(day));
    await admin.locator('#enrollment-class-' + createdOffering.id).check();
    await admin.locator('#enrollment-source').fill('Fictional multi-day study load for browser verification'); await admin.locator('#enrollment-verified').check();
    await submit(admin, admin.getByRole('button', { name: 'Save verified enrollment', exact: true }));
    const enrolled = readFixture(); assert.equal(enrolled.study_load_items.filter(row => row.study_load_id === state.study_load_id && row.class_offering_id === createdOffering.id).length, 1);
    await open(admin, enrollmentUrl); await capture(admin, 'admin-multiday-enrollment', false, 'label[for="enrollment-class-' + createdOffering.id + '"]');
    await open(student, '/student/study-load');
    const studentRow = student.locator('[data-offering-id="' + createdOffering.id + '"]');
    assert.equal(await studentRow.locator('[data-class-meeting-display]').count(), 3);
    for (const text of ['Monday', 'Wednesday', 'Friday', 'Room 306', 'Computer Laboratory 2']) assert.ok((await studentRow.innerText()).includes(text));
    await capture(student, 'student-multiday-study-load');
    results.push('Verified enrollment and the student study load show all three meeting blocks, including the edited room, under one stable offering and enrollment item.');

    for (const [day, start, end, rejected] of [['Wednesday', '10:00', '10:30', true], ['Friday', '11:30', '12:00', true], ['Wednesday', '11:00', '11:30', false], ['Tuesday', '09:00', '10:00', false]]) {
        await open(faculty, '/faculty/availability');
        const form = faculty.locator('form[action$="/faculty/availability"]');
        await form.locator('[name=day_of_week]').selectOption(day); await form.locator('[name=start_time]').fill(start); await form.locator('[name=end_time]').fill(end);
        await form.locator('[name=location_or_link]').fill('Faculty consultation room');
        const before = readFixture(); await submit(faculty, form.getByRole('button', { name: 'Generate slots', exact: true }));
        if (rejected) { assert.match(await faculty.locator('body').innerText(), /conflicts with your verified teaching schedule/i); assertUnchanged(before); }
        else { assert.equal(readFixture().availability_slots.length, before.availability_slots.length + 1); }
    }
    await open(faculty, '/faculty/availability'); await capture(faculty, 'faculty-multiday-availability');
    results.push('Availability creation blocks Wednesday/Friday teaching conflicts while allowing an adjacent Wednesday slot and the same time on another weekday.');

    const candidates = readFixture('candidates');
    for (const role of ['student', 'provider']) {
        for (const [day, start] of [['Wednesday', '10:00'], ['Wednesday', '10:30'], ['Friday', '11:00'], ['Friday', '11:30']]) {
            assert.ok(!candidates[role].some(slot => slot.day === day && slot.start === start), `${role} conflict leaked: ${day} ${start}`);
        }
        assert.ok(candidates[role].some(slot => slot.day === 'Wednesday' && slot.start === '09:30'), 'Adjacent slot before class must remain available.');
        assert.ok(candidates[role].some(slot => slot.day === 'Friday' && slot.start === '12:00'), 'Adjacent slot after class must remain available.');
        const personPage = role === 'student' ? otherFaculty : faculty, request = state.requests[role];
        await open(personPage, '/faculty/requests/' + request.id);
        for (const [day, clock] of [['Wednesday', '1000'], ['Friday', '1130']]) {
            const key = 'ph1|' + state.windows[request.faculty_id][day] + '|' + state.dates[day].replaceAll('-', '') + clock;
            await rejectedCandidate(personPage, request, key);
        }
    }
    results.push('Student-only and provider-only schedules exclude second/third-block conflicts; four forged candidate submissions return422 without appointment, case, event, notice or audit changes. Adjacent slots remain available.');

    const proposal = otherFaculty.locator('form').filter({ has: otherFaculty.locator('input[name=candidate_key]') });
    const selectedKey = await proposal.locator('input[name=candidate_key]').first().inputValue();
    const selectedSlot = candidates.student.find(slot => slot.key === selectedKey); assert.ok(selectedSlot);
    await proposal.locator('input[name=candidate_key]').first().check(); await proposal.locator('[name=faculty_note]').fill('A conflict-free consultation time is available.');
    await submit(otherFaculty, proposal.getByRole('button', { name: 'Accept request & propose selected schedule', exact: true }));
    const proposed = readFixture(); assert.equal(proposed.appointments.length, 1); assert.equal(proposed.appointments[0].consultation_case_id, state.requests.student.case_id);
    results.push('A remaining conflict-free candidate can still be proposed through the ordinary faculty request form.');

    await open(admin, editUrl);
    await fillMeeting(admin, 1, { ...state.meetings[1], day_of_week: selectedSlot.day, start_time: selectedSlot.start, end_time: selectedSlot.end });
    const beforeBookingConflict = readFixture(); await submit(admin, admin.getByRole('button', { name: 'Save class', exact: true }));
    assert.match(await admin.locator('body').innerText(), /consultation|appointment/i); assertUnchanged(beforeBookingConflict);
    results.push('Admin cannot move a class block onto an enrolled student’s already reserved consultation; the class revision, meeting rows and appointment remain unchanged.');

    for (const page of [student, faculty]) assert.equal((await page.goto(base + '/admin/academic-routing')).status(), 403);
    results.push('Student and Faculty accounts cannot access Admin academic editing.');
    for (const [page, url, name] of [[admin, editUrl, 'admin-class-meetings-mobile'], [student, '/student/study-load', 'student-multiday-study-load-mobile'], [faculty, '/faculty/availability', 'faculty-multiday-availability-mobile']]) {
        await page.setViewportSize({ width: 390, height: 844 }); await open(page, url);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)); await capture(page, name, true);
        await page.setViewportSize({ width: 1440, height: 1100 });
    }
    results.push('Admin meeting controls, student study-load rows and faculty availability render on390px mobile without page overflow.');
    assert.deepEqual(errors, []); assert.deepEqual(external, []); assert.deepEqual(serverFailures, []);
    await writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ passed: true, checks: results, screenshots, pageErrors: errors, externalRequests: external, serverFailures,
        fixturePreparation: 'Two reviewed fictional requests and existing availability windows were seeded. The new multi-day class, instructor, edits, enrollment and subsequent proposals were exercised through the browser.' }, null, 2));
    await writeFile(path.join(output, 'final-records.json'), JSON.stringify(readFixture(), null, 2));
    console.log(JSON.stringify({ passed: true, checks: results.length, screenshots: screenshots.length, pageErrors: errors.length, externalRequests: external.length, serverFailures: serverFailures.length }));
} catch (error) {
    await writeFile(path.join(output, 'browser-failure.json'), JSON.stringify({ completed: results, error: error.message, pageErrors: errors, externalRequests: external, serverFailures }, null, 2));
    throw error;
} finally { for (const context of contexts) await context.close(); await browser.close(); }
