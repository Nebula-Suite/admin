import { execFileSync } from 'node:child_process';
import { homedir } from 'node:os';
import { expect, test, type Page } from '@playwright/test';

/**
 * Whole customer journey through the change-password gate.
 *
 * Not in ci-specs.json: it needs a real shop, a test customer and the shop's database.
 * Run it by hand against a disposable install:
 *
 *   FPC_CUSTOMER_EMAIL, FPC_CUSTOMER_PASSWORD  a test customer you created (never a real one)
 *   FPC_CUSTOMER_ID                            its entity_id
 *   FPC_SHOP_ROOT                              Magento root, for env.php (DB access)
 *   FPC_CATEGORY_PATH                          a category URL path, e.g. /producten/multiplex
 *   AXE_PATH                                   axe.min.js (default: nebula-dev nft-scan)
 *
 * The customer ends where it started: flag 0, the original password.
 */

const BASE = (process.env.BASE_URL ?? '').replace(/\/$/, '');
const EMAIL = process.env.FPC_CUSTOMER_EMAIL ?? '';
const PASSWORD = process.env.FPC_CUSTOMER_PASSWORD ?? '';
const CUSTOMER_ID = Number(process.env.FPC_CUSTOMER_ID ?? 0);
const ROOT = process.env.FPC_SHOP_ROOT ?? '';
const CATEGORY = process.env.FPC_CATEGORY_PATH ?? '/';
const PHP = process.env.FPC_PHP ?? '/opt/homebrew/opt/php@8.4/bin/php';
const AXE_PATH = process.env.AXE_PATH ?? `${homedir()}/Developer/nebula-dev/nft-scan/node_modules/axe-core/axe.min.js`;
const TEMP_PASSWORD = `Fpc-${Date.now()}-Tmp!9`;
const RESET_PASSWORD = `Fpc-${Date.now()}-Rst!7`;
const RESET_TOKEN = `fpcjourney${Date.now()}`;

const WARNING = /logged out|uitgelogd|abgemeldet|déconnecté/i;
const CHANGED = /password has been changed|wachtwoord is gewijzigd|Passwort wurde geändert|mot de passe a été modifié/i;

test.use({ storageState: { cookies: [], origins: [] }, ignoreHTTPSErrors: true, bypassCSP: true });
test.describe.configure({ mode: 'serial' });
test.skip(!BASE || !EMAIL || !PASSWORD || !CUSTOMER_ID || !ROOT, 'needs FPC_* env and BASE_URL');

/** Runs SQL in the shop's database; the password stays in the child's environment. */
function sql(query: string): string {
    const db = JSON.parse(execFileSync(PHP, ['-r',
        'echo json_encode((include "app/etc/env.php")["db"]["connection"]["default"]);'], { cwd: ROOT }).toString());
    return execFileSync('mysql', ['-N', '-u', db.username, '-h', String(db.host).split(':')[0], db.dbname, '-e', query],
        { env: { ...process.env, MYSQL_PWD: db.password } }).toString().trim();
}

/** Magento stores the reset token hashed, so it is set through its own API, not through SQL. */
function setResetToken(token: string): void {
    execFileSync(PHP, ['-r', `require "app/bootstrap.php";
        $om = \\Magento\\Framework\\App\\Bootstrap::create(BP, $_SERVER)->getObjectManager();
        $om->get(\\Magento\\Framework\\App\\State::class)->setAreaCode("frontend");
        $c = $om->get(\\Magento\\Customer\\Api\\CustomerRepositoryInterface::class)->getById(${CUSTOMER_ID});
        $om->get(\\Magento\\Customer\\Api\\AccountManagementInterface::class)->changeResetPasswordLinkToken($c, "${token}");`],
        { cwd: ROOT });
}

const FLAG_ROW = `customer_entity_int WHERE entity_id = ${CUSTOMER_ID} AND attribute_id = (SELECT attribute_id FROM eav_attribute
    WHERE attribute_code = 'nebula_must_change_password' AND entity_type_id = 1)`;
const setFlag = (v: 0 | 1) => sql(`INSERT INTO customer_entity_int (attribute_id, entity_id, value)
    SELECT attribute_id, ${CUSTOMER_ID}, ${v} FROM eav_attribute WHERE attribute_code = 'nebula_must_change_password'
    AND entity_type_id = 1 ON DUPLICATE KEY UPDATE value = ${v}`);
const flag = () => sql(`SELECT value FROM ${FLAG_ROW}`);

async function logIn(page: Page, password: string): Promise<void> {
    await page.goto(`${BASE}/customer/account/login/`);
    await page.fill('[name="login[username]"]:visible', EMAIL);
    await page.fill('[name="login[password]"]:visible', password);
    await page.press('[name="login[password]"]:visible', 'Enter'); // two submit buttons on the page
    await page.waitForURL((u) => !u.pathname.includes('/customer/account/login'), { timeout: 30_000 });
}

/** The message is rendered once, so the mode matrix switches in place: OS emulation x the shop's .dark class. */
async function assertAaInEveryMode(page: Page, text: RegExp): Promise<void> {
    const message = page.getByText(text).first();
    await expect(message).toBeVisible();
    await message.evaluate((el) => el.setAttribute('data-fpc-check', ''));
    await page.addScriptTag({ path: AXE_PATH });
    for (const os of ['light', 'dark'] as const) {
        for (const shopDark of [false, true]) {
            await page.emulateMedia({ colorScheme: os });
            await page.evaluate((d) => document.documentElement.classList.toggle('dark', d), shopDark);
            const bad = await page.evaluate(async () => {
                const axe = (window as unknown as { axe: { run: Function } }).axe;
                const r = await axe.run({ include: [['[data-fpc-check]']] }, { runOnly: { type: 'rule', values: ['color-contrast'] } });
                return r.violations.flatMap((v: { nodes: { any: { message: string }[] }[] }) => v.nodes.map((n) => n.any[0]?.message));
            });
            expect(bad, `contrast, OS ${os}, shop ${shopDark ? 'dark' : 'light'}`).toEqual([]);
        }
    }
}

async function changePasswordOnForm(page: Page, from: string, to: string): Promise<void> {
    await page.check('[name="change_password"]');
    await page.fill('[name="current_password"]', from);
    await page.fill('[name="password"]', to);
    await page.fill('[name="password_confirmation"]', to);
    await Promise.all([
        page.waitForURL(/customer\/account\/login/, { timeout: 30_000 }),
        page.locator('form:has([name="change_password"]) button[type="submit"]').first().click(),
    ]);
}

async function opensFreely(page: Page, path: string): Promise<void> {
    const res = await page.goto(`${BASE}${path}`);
    expect(res?.status(), path).toBeLessThan(400);
    expect(new URL(page.url()).pathname, `${path} was not sent to the password form`).not.toMatch(/customer\/account\/edit/);
    expect(new URL(page.url()).pathname, `${path}: still logged in`).not.toMatch(/customer\/account\/login/);
}

test.afterAll(() => {
    setFlag(0);
    sql(`UPDATE customer_entity SET rp_token = NULL, rp_token_created_at = NULL WHERE entity_id = ${CUSTOMER_ID}`);
});

test('flagged customer: notice with logout warning, way out through the account form, then free', async ({ page }) => {
    setFlag(1);
    await logIn(page, PASSWORD);
    await expect(page).toHaveURL(/customer\/account\/edit\/.*changepass\/1/);
    await assertAaInEveryMode(page, WARNING);

    // Still reachable while flagged: passkey and 2FA setup, and the speculation rules subresource.
    for (const path of ['/passkey/account_passkey/', '/passkey/account_totp/']) {
        await page.goto(`${BASE}${path}`);
        expect(new URL(page.url()).pathname, path).not.toMatch(/customer\/account\/edit/);
    }
    const rules = await page.request.get(`${BASE}/nft/speculation/rules/`, {
        headers: { 'Sec-Fetch-Dest': 'speculationrules', Accept: 'application/speculationrules+json' }, maxRedirects: 0,
    });
    expect(rules.status(), 'speculation rules').toBe(200);

    // Any other page is still gated.
    await page.goto(`${BASE}${CATEGORY}`);
    await expect(page).toHaveURL(/customer\/account\/edit/);

    await changePasswordOnForm(page, PASSWORD, TEMP_PASSWORD);
    await assertAaInEveryMode(page, CHANGED);
    expect(flag(), 'flag cleared in the DB').toBe('0');

    await logIn(page, TEMP_PASSWORD);
    for (const path of [CATEGORY, '/checkout/cart/', '/customer/account/']) await opensFreely(page, path);
    expect(flag()).toBe('0');

    // Back to the original password (flag 0, so this is an ordinary change).
    await page.goto(`${BASE}/customer/account/edit/`);
    await changePasswordOnForm(page, TEMP_PASSWORD, PASSWORD);
});

test('flagged customer: the reset link also clears the flag', async ({ page }) => {
    setFlag(1);
    setResetToken(RESET_TOKEN);
    await page.goto(`${BASE}/customer/account/createPassword/?id=${CUSTOMER_ID}&token=${RESET_TOKEN}`);
    await page.fill('[name="password"]', RESET_PASSWORD);
    await page.fill('[name="password_confirmation"]', RESET_PASSWORD);
    await Promise.all([
        page.waitForURL(/customer\/account\/login/, { timeout: 30_000 }),
        page.locator('form:has([name="password_confirmation"]) button[type="submit"]').first().click(),
    ]);
    expect(flag(), 'flag cleared by the reset link').toBe('0');

    await logIn(page, RESET_PASSWORD);
    for (const path of [CATEGORY, '/checkout/cart/', '/customer/account/']) await opensFreely(page, path);

    await page.goto(`${BASE}/customer/account/edit/`);
    await changePasswordOnForm(page, RESET_PASSWORD, PASSWORD);
    await logIn(page, PASSWORD); // the original password works again
    await opensFreely(page, '/customer/account/');
});
