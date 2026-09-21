import assert from 'node:assert/strict';
import { readFile, writeFile, mkdir, realpath } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '../ocr-assets/node_modules/playwright/index.mjs';

const base = 'http://127.0.0.1:8373';
const workspace = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../../../..');
const fixture = path.join(workspace, '.tmp/auth-20260921');
if (process.env.AUTH_E2E_DISPOSABLE !== '1' || await realpath(process.env.AUTH_E2E_FIXTURE || '') !== await realpath(fixture)) {
    throw new Error('Explicit disposable auth8373 fixture required.');
}
const output = path.join(fixture, 'results');
const state = JSON.parse(await readFile(path.join(fixture, 'fixture-state.json'), 'utf8'));
await writeFile(path.join(fixture, 'settings.json'), JSON.stringify({ email_enabled: true, require_verified_email: false }));
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.AUTH_E2E_BROWSER || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
const results = [], errors = [], external = [], serverFailures = [];
const contexts = [];
async function newPage() {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    contexts.push(context);
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (['http:', 'https:'].includes(url.protocol) && url.origin !== base) { external.push(url.origin); return route.abort(); }
        return route.continue();
    });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => { if (response.status() >= 500) serverFailures.push(response.status()); });
    page.on('dialog', dialog => dialog.accept());
    return page;
}
async function submit(page, name) {
    await Promise.all([page.waitForNavigation(), page.getByRole('button', { name, exact: true }).click()]);
}
async function signIn(page, email, password = 'password123') {
    await page.goto(base + '/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(password);
    await submit(page, 'Sign in');
}
async function captured(kind, email) {
    const rows = (await readFile(path.join(fixture, 'captured-notifications.jsonl'), 'utf8')).trim().split('\n').filter(Boolean).map(line => JSON.parse(line));
    const result = rows.filter(row => row.kind === kind && row.email === email).at(-1);
    assert.ok(result, 'Expected a locally captured fictional notification.');
    assert.equal(new URL(result.url).origin, base);
    return result.url;
}
async function screenshot(page, name) {
    await page.screenshot({ path: path.join(output, name + '.png'), fullPage: true });
}
try {
    const oldSession = await newPage();
    await signIn(oldSession, state.email);
    assert.match(oldSession.url(), /\/student\/dashboard$/);
    await oldSession.goto(base + '/profile');

    const otherUser = await newPage();
    await signIn(otherUser, state.other_email);
    assert.match(otherUser.url(), /\/student\/dashboard$/);

    const account = await newPage();
    await account.goto(base + '/login');
    await account.getByRole('link', { name: 'Forgot password?', exact: true }).click();
    await account.locator('#email').fill(state.email);
    await submit(account, 'Send reset link');
    const status = await account.locator('[role=status]').innerText();
    assert.match(status, /If an active account matches/);
    const resetUrl = await captured('AccountPasswordReset', state.email);
    await account.locator('#email').fill('missing.auth@example.test');
    await submit(account, 'Send reset link');
    assert.equal(await account.locator('[role=status]').innerText(), status);
    await screenshot(account, 'forgot-password-generic');
    results.push('Forgot-password navigation and existing/missing-account responses match; actual broker link is captured locally.');

    await account.goto(resetUrl);
    await account.locator('#password').fill('RecoveryPassword9');
    await account.locator('#password_confirmation').fill('RecoveryPassword9');
    await submit(account, 'Save new password');
    assert.match(account.url(), /\/login$/);
    assert.match(await account.locator('[role=status]').innerText(), /Password reset/);
    await account.locator('#email').fill(state.email);
    await account.locator('#password').fill('password123');
    await submit(account, 'Sign in');
    assert.match(account.url(), /\/login$/);
    assert.match(await account.locator('.alert-danger').innerText(), /Invalid email or password/);
    await signIn(account, state.email, 'RecoveryPassword9');
    assert.match(account.url(), /\/student\/dashboard$/);
    await oldSession.goto(base + '/profile');
    assert.match(oldSession.url(), /\/login$/);
    results.push('Captured reset link changes the password; old password and previously authenticated browser session are rejected.');

    await account.goto(base + '/profile');
    await account.getByRole('link', { name: 'Email verification', exact: true }).click();
    await submit(account, 'Send verification email');
    const verificationUrl = await captured('AccountVerifyEmail', state.email);
    const wrongUserResponse = await otherUser.goto(verificationUrl);
    assert.equal(wrongUserResponse.status(), 403);
    const expiredResponse = await account.goto(state.expired_verification_url);
    assert.equal(expiredResponse.status(), 403);
    await account.goto(verificationUrl);
    assert.match(account.url(), /\/verify-email$/);
    assert.match(await account.locator('[role=status]').innerText(), /Your email is verified/);
    await screenshot(account, 'email-verified');
    results.push('Signed verification accepts the matching account and rejects expired and wrong-user links.');

    const previousPasswordSession = await newPage();
    await signIn(previousPasswordSession, state.email, 'RecoveryPassword9');
    await previousPasswordSession.goto(base + '/profile');
    await account.goto(base + '/profile');
    await account.locator('#current_password').fill('RecoveryPassword9');
    await account.locator('#password').fill('ProfilePassword9');
    await account.locator('#password_confirmation').fill('ProfilePassword9');
    await submit(account, 'Change password');
    assert.match(account.url(), /\/profile$/);
    assert.match(await account.locator('body').innerText(), /Password changed successfully/);
    await account.reload();
    assert.match(account.url(), /\/profile$/);
    await previousPasswordSession.goto(base + '/profile');
    assert.match(previousPasswordSession.url(), /\/login$/);
    await screenshot(account, 'profile-password-changed');
    results.push('Profile password change keeps its current browser session and rejects a separate session using the old fingerprint.');

    const countBefore = (await readFile(path.join(fixture, 'captured-notifications.jsonl'), 'utf8')).split('\n').filter(Boolean).length;
    await writeFile(path.join(fixture, 'settings.json'), JSON.stringify({ email_enabled: false, require_verified_email: true }));
    await otherUser.goto(base + '/student/dashboard');
    assert.match(otherUser.url(), /\/verify-email$/);
    assert.match(await otherUser.locator('body').innerText(), /Email verification is currently unavailable/);
    assert.equal(await otherUser.getByRole('button', { name: 'Send verification email', exact: true }).isDisabled(), true);
    await otherUser.getByRole('link', { name: 'Profile', exact: true }).click();
    assert.match(otherUser.url(), /\/profile$/);
    await account.goto(base + '/student/dashboard');
    assert.match(account.url(), /\/student\/dashboard$/);
    results.push('Explicit verification policy stays enforced during unavailable mail; profile remains accessible and verified users retain workflow access.');

    const unavailable = await newPage();
    await unavailable.goto(base + '/forgot-password');
    assert.match(await unavailable.locator('body').innerText(), /Password recovery is currently unavailable/);
    assert.equal(await unavailable.getByRole('button', { name: 'Send reset link', exact: true }).isDisabled(), true);
    await unavailable.setViewportSize({ width: 390, height: 844 });
    assert.equal(await unavailable.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
    await screenshot(unavailable, 'forgot-password-unavailable-mobile');
    await otherUser.goto(base + '/verify-email');
    await otherUser.setViewportSize({ width: 390, height: 844 });
    assert.equal(await otherUser.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
    await screenshot(otherUser, 'verification-unavailable-mobile');
    await submit(otherUser, 'Sign out');
    assert.equal(new URL(otherUser.url()).pathname, '/');
    const countAfter = (await readFile(path.join(fixture, 'captured-notifications.jsonl'), 'utf8')).split('\n').filter(Boolean).length;
    assert.equal(countAfter, countBefore);
    results.push('Unavailable recovery/verification controls, mobile layouts and unverified sign-out work without generating notifications.');

    assert.deepEqual(errors, []);
    assert.deepEqual(external, []);
    assert.deepEqual(serverFailures, []);
    await writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ passed: results.length, results, pageErrors: errors, externalRequests: external, serverFailures, transport: 'fixture notification capture only; no email delivery' }, null, 2));
    console.log(JSON.stringify({ passed: results.length, pageErrors: errors.length, externalRequests: external.length, serverFailures: serverFailures.length }));
} finally {
    await browser.close();
}
