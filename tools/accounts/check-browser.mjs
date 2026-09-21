import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const base = process.env.INTAKE_E2E_BASE_URL;
const output = process.env.ACCOUNT_E2E_OUTPUT;
if (!base || !output || process.env.INTAKE_E2E_DISPOSABLE !== '1') throw new Error('A disposable fictional account fixture is required.');
const origin = new URL(base);
if (!['127.0.0.1', 'localhost'].includes(origin.hostname) || ['8000', '8001', '8002'].includes(origin.port)) throw new Error('Working application ports are forbidden.');
const browser = await chromium.launch({ executablePath: process.env.INTAKE_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const contexts = [];
const errors = [];
const external = [];
const checks = [];
const suffix = Date.now().toString();
const password = 'FictionalAccount123';
await mkdir(output, { recursive: true });

async function login(email, secret, role) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1050 } });
    contexts.push(context);
    await context.route('**/*', handler => {
        const url = new URL(handler.request().url());
        if (['http:', 'https:'].includes(url.protocol) && !['127.0.0.1', 'localhost'].includes(url.hostname)) {
            external.push(url.origin);
            return handler.abort();
        }
        return handler.continue();
    });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(base + '/login');
    await page.locator('[name=email]').fill(email);
    await page.locator('[name=password]').fill(secret);
    await Promise.all([page.waitForURL(base + '/' + role + '/dashboard'), page.locator('button[type=submit]').click()]);
    return page;
}
async function navigation(page, button) {
    await Promise.all([page.waitForNavigation(), button.click()]);
    assert.equal(await page.locator('.alert-danger').count(), 0);
}
async function create(page, role, name) {
    await page.goto(base + '/admin/users');
    const form = page.locator('#create-account');
    await form.getByLabel('Account role', { exact: true }).selectOption(role);
    await form.getByLabel('Full name').fill(name);
    await form.getByLabel('Employee / institutional ID').fill(role.toUpperCase() + '-' + suffix);
    await form.getByLabel('Email address').fill(role + '-' + suffix + '@example.test');
    await form.getByLabel('Department', { exact: true }).fill('Computing Studies');
    await form.getByLabel('Office location').fill('Office 201');
    await form.getByLabel('Password', { exact: true }).fill(password);
    await form.getByLabel('Confirm password').fill(password);
    await navigation(page, form.getByRole('button', { name: 'Create account', exact: true }));
    const row = page.getByRole('row').filter({ hasText: role + '-' + suffix + '@example.test' });
    const edit = await row.getByRole('link', { name: 'Edit', exact: true }).getAttribute('href');
    return { id: Number(edit.split('/').at(-2)), edit };
}
async function accountRow(page, role) {
    await page.goto(base + '/admin/users?search=' + encodeURIComponent(role + '-' + suffix));
    return page.getByRole('row').filter({ hasText: role + '-' + suffix + '@example.test' });
}

try {
    const admin = await login('admin@consulta.ai', 'password123', 'admin');
    const dean = await create(admin, 'dean', 'Elena Reyes');
    const guidance = await create(admin, 'guidance_sao', 'Mara Santos');
    checks.push('Administrator creates Dean and Guidance / SAO accounts with role-specific fields.');

    await admin.goto(dean.edit);
    const stale = await admin.context().newPage();
    await stale.goto(dean.edit);
    assert.equal(await admin.locator('[name=role], [name=department_name]').count(), 0);
    await admin.getByLabel('Full name').fill('Elena R. Reyes');
    await admin.getByLabel('Office location').fill('Office 302');
    await navigation(admin, admin.getByRole('button', { name: 'Save changes', exact: true }));
    assert.equal(await admin.getByLabel('Office location').inputValue(), 'Office 302');
    checks.push('Staff details save while role and department remain read-only.');
    await stale.getByLabel('Full name').fill('Stale name');
    await Promise.all([stale.waitForNavigation(), stale.getByRole('button', { name: 'Save changes', exact: true }).click()]);
    assert.match(await stale.locator('.alert-danger').textContent(), /account changed/);
    await stale.close();
    checks.push('Stale account edits cannot overwrite a newer change.');
    await admin.screenshot({ path: path.join(output, 'admin-account-edit-desktop.png'), fullPage: true });

    await admin.goto(base + '/admin/academic-routing/intake');
    const slot = admin.locator('form').filter({ has: admin.locator('[name=recipient_user_id] option[value="' + dean.id + '"]') });
    assert.equal(await slot.count(), 1);
    assert.match(await slot.textContent(), /Assignment required/);
    await slot.locator('[name=mode]').selectOption('assigned');
    await slot.locator('[name=recipient_user_id]').selectOption(String(dean.id));
    await navigation(admin, slot.getByRole('button', { name: 'Save assignment', exact: true }));
    checks.push('Multiple active Deans require a deliberate intake assignment.');

    let row = await accountRow(admin, 'dean');
    admin.once('dialog', dialog => dialog.accept());
    await Promise.all([admin.waitForNavigation(), row.getByRole('button', { name: 'Delete', exact: true }).click()]);
    assert.match(await admin.locator('.alert-danger').textContent(), /Resolve active assignments/);
    checks.push('A designated intake recipient cannot be deleted while assigned.');
    row = await accountRow(admin, 'dean');
    await navigation(admin, row.getByRole('button', { name: 'Deactivate', exact: true }));
    await admin.goto(base + '/admin/academic-routing/intake');
    const unavailable = admin.locator('form').filter({ has: admin.locator('[name=recipient_user_id] option[value="' + dean.id + '"]') });
    assert.match(await unavailable.textContent(), /Assignment required/);
    row = await accountRow(admin, 'dean');
    await navigation(admin, row.getByRole('button', { name: 'Activate', exact: true }));
    checks.push('Deactivation blocks designated intake without selecting another staff account; reactivation restores eligibility.');

    const deanPage = await login('dean-' + suffix + '@example.test', password, 'dean');
    assert.equal((await deanPage.goto(base + '/admin/users')).status(), 403);
    checks.push('A newly provisioned Dean can sign in but cannot administer accounts.');

    await admin.goto(base + '/admin/users?role=dean');
    await admin.screenshot({ path: path.join(output, 'admin-accounts-desktop.png'), fullPage: true });
    await admin.goto(guidance.edit);
    await admin.setViewportSize({ width: 390, height: 844 });
    await admin.waitForFunction(() => document.querySelector('.sidebar').getBoundingClientRect().right <= 1);
    assert.ok(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await admin.screenshot({ path: path.join(output, 'admin-account-edit-mobile.png'), fullPage: true });
    await admin.goto(base + '/admin/users?role=guidance_sao');
    assert.ok(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    await admin.screenshot({ path: path.join(output, 'admin-accounts-mobile.png'), fullPage: true });
    checks.push('Account forms and list fit desktop and mobile layouts.');
    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    await writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ checks, errors, external }, null, 2));
    console.log(JSON.stringify({ checks: checks.length, errors, external }));
} finally {
    await Promise.all(contexts.map(context => context.close()));
    await browser.close();
}
