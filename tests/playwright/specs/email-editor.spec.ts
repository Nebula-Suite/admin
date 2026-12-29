import { test as base, expect } from '@playwright/test';
import type { Page } from '@playwright/test';
import { NebulaEmailEditorPage } from '../pages/NebulaEmailEditorPage';
import { adminUrl } from '../support/env';

/**
 * End-to-end acceptance suite for the Nebula email editor (Qoliber_NebulaEmail).
 *
 * WRITTEN TEST-FIRST. The editor page/route/endpoints are built after this
 * suite, so it doubles as the executable acceptance spec and the DOM contract
 * (see NebulaEmailEditorPage). Until the module is installed, `beforeEach`
 * skips every test — so the file is green-skipped today and goes live, one
 * behaviour at a time, as the module lands. Nothing here is a placeholder: each
 * test asserts a real behaviour the finished editor must exhibit.
 */
const test = base.extend<{ editor: NebulaEmailEditorPage }>({
    editor: async ({ page }, use) => {
        await use(new NebulaEmailEditorPage(page));
    },
});

/** Create an email template via the save API (reads config from the current editor page). Returns its id. */
async function createTemplate(
    editor: NebulaEmailEditorPage,
    page: Page,
    fields: { code: string; subject: string; text: string; origTemplateCode?: string; styles?: string },
): Promise<number> {
    const config = await editor.readConfig();
    const response = await page.request.post(
        `${config.saveUrl}?form_key=${encodeURIComponent(config.formKey)}`,
        {
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            data: {
                mode: 'template',
                templateId: null,
                code: fields.code,
                subject: fields.subject,
                text: fields.text,
                styles: fields.styles ?? '',
                origTemplateCode: fields.origTemplateCode ?? null,
                form_key: config.formKey,
            },
        },
    );
    const json = (await response.json()) as { success: boolean; templateId: number };
    expect(json.success).toBe(true);
    return json.templateId;
}

/**
 * Open the record picker and pick the first order. Skips the test (after deleting the
 * template it created) only when the search answers ok with no items. A failed search
 * fails the test instead of reading as "no orders".
 *
 * @param editor The editor page object, with a template already open in record mode.
 * @param page The Playwright page.
 */
async function pickFirstOrder(editor: NebulaEmailEditorPage, page: Page): Promise<void> {
    const searched = page.waitForResponse(
        (response) => response.url().includes('entityType=') && response.request().method() === 'GET',
    );
    await editor.recordPick.click();
    const response = await searched;
    expect(response.ok(), `record search returned ${response.status()}`).toBe(true);

    const { items } = (await response.json()) as { items?: unknown[] };
    if (!items || items.length === 0) {
        await page.keyboard.press('Escape');
        await editor.delete();
        test.skip(true, 'The shop has no orders to load in record mode.');
    }
    await page.locator('[data-testid="email-record-option"]').first().click();
}

test.describe('Nebula email editor', () => {
    test.beforeEach(async ({ editor }) => {
        await editor.goto();
        test.skip(
            !(await editor.isInstalled()),
            'Qoliber_NebulaEmail editor not installed yet — acceptance spec pending module build.',
        );
    });

    test.describe('layout', () => {
        test('renders the editor shell, code pane, preview and save action', async ({ editor }) => {
            await editor.expectLoaded();
            await expect(editor.sourceContainer).toBeVisible();
            await expect(editor.previewFrameEl).toBeVisible();
            await expect(editor.saveButton).toBeVisible();
        });

        test('preview iframe is sandboxed and does not allow scripts', async ({ editor }) => {
            // Email HTML is untrusted-ish authored content rendered with core's
            // directive filter; it must never execute script in the admin origin.
            const sandbox = await editor.previewFrameEl.getAttribute('sandbox');
            expect(sandbox, 'preview iframe must carry a sandbox attribute').not.toBeNull();
            expect(sandbox ?? '').not.toContain('allow-scripts');
        });

        test('toolbar controls expose accessible names (a11y gate)', async ({ page }) => {
            // Role+name queries fail when a control has no accessible name, so
            // these assertions are the "no unlabelled form control" gate.
            await expect(page.getByRole('combobox', { name: /store view/i })).toBeVisible();
            await expect(page.getByRole('radiogroup', { name: /base css/i })).toBeVisible();
            await expect(page.getByRole('radiogroup', { name: /preview data|variables/i })).toBeVisible();
            await expect(page.getByRole('button', { name: /save/i }).first()).toBeVisible();
        });

        test('editor panes are a tablist with arrow key navigation', async ({ page }) => {
            const tablist = page.getByRole('tablist', { name: /editor panes/i });
            await expect(tablist).toBeVisible();
            const source = tablist.getByRole('tab', { name: 'Source' });
            const styles = tablist.getByRole('tab', { name: 'Styles' });
            await expect(tablist.getByRole('tab')).toHaveCount(4);
            await expect(source).toHaveAttribute('aria-selected', 'true');
            await expect(source).toHaveAttribute('tabindex', '0');
            await expect(styles).toHaveAttribute('tabindex', '-1');
            await expect(page.getByRole('tabpanel', { name: 'Source' })).toBeVisible();

            await source.focus();
            await page.keyboard.press('ArrowRight');
            await expect(styles).toBeFocused();
            await expect(styles).toHaveAttribute('aria-selected', 'true');
            await expect(source).toHaveAttribute('aria-selected', 'false');
            await expect(page.getByRole('tabpanel', { name: 'Styles' })).toBeVisible();

            await page.keyboard.press('End');
            await expect(tablist.getByRole('tab', { name: 'Visual' })).toBeFocused();
            await page.keyboard.press('ArrowRight');
            await expect(source).toBeFocused();
            await page.keyboard.press('ArrowLeft');
            await expect(tablist.getByRole('tab', { name: 'Visual' })).toHaveAttribute('aria-selected', 'true');
            await page.keyboard.press('Home');
            await expect(source).toHaveAttribute('aria-selected', 'true');
        });

        test('editor pane arrow keys ignore modifier chords and Tab leaves the tablist', async ({ page }) => {
            const tablist = page.getByRole('tablist', { name: /editor panes/i });
            const source = tablist.getByRole('tab', { name: 'Source' });
            await source.focus();

            const alt = await page.evaluate(() => {
                const event = new KeyboardEvent('keydown', { key: 'ArrowRight', altKey: true, bubbles: true, cancelable: true });
                document.activeElement?.dispatchEvent(event);
                return event.defaultPrevented;
            });
            expect(alt, 'Alt+Arrow belongs to the browser and must not be swallowed').toBe(false);
            await expect(source).toHaveAttribute('aria-selected', 'true');
            await expect(source).toBeFocused();

            await page.keyboard.press('Tab');
            await expect(page.locator('[role="tablist"][aria-label]:has(:focus)')).toHaveCount(0);
            await expect(page.getByRole('button', { name: /insert variable/i })).toBeFocused();
        });

        test('desktop and mobile toggles expose a pressed state', async ({ page }) => {
            const desktop = page.getByRole('button', { name: /desktop preview width/i });
            const mobile = page.getByRole('button', { name: /mobile preview width/i });
            await expect(desktop).toHaveAttribute('aria-pressed', 'true');
            await expect(mobile).toHaveAttribute('aria-pressed', 'false');
            await mobile.click();
            await expect(mobile).toHaveAttribute('aria-pressed', 'true');
            await expect(desktop).toHaveAttribute('aria-pressed', 'false');
        });
    });

    test.describe('send test email', () => {
        test('posts the draft to the send-test endpoint and shows the result', async ({ editor, page }) => {
            await editor.expectLoaded();
            const { sendTestUrl } = (await editor.readConfig()) as { sendTestUrl?: string };
            expect(sendTestUrl, 'the page config carries the send-test URL').toBeTruthy();

            // Stubbed: nothing is mailed, the spec only proves the button's wiring.
            let sent: Record<string, unknown> | null = null;
            await page.route('**/nebulaemail/preview/sendtest**', async (route) => {
                sent = route.request().postDataJSON() as Record<string, unknown>;
                await route.fulfill({ json: { ok: true, message: 'Test email sent to you@example.test' } });
            });

            await editor.sendTestEmail.fill('you@example.test');
            await editor.sendTestButton.click();

            await expect(editor.sendTestStatus).toContainText('Test email sent to you@example.test');
            expect(sent).toMatchObject({ toEmail: 'you@example.test' });
            expect(sent).toHaveProperty('text');
            expect(sent).toHaveProperty('form_key');
        });

        test('refuses an address that is not one without calling the server', async ({ editor, page }) => {
            await editor.expectLoaded();
            let called = false;
            await page.route('**/nebulaemail/preview/sendtest**', async (route) => {
                called = true;
                await route.abort();
            });

            await editor.sendTestEmail.fill('not-an-address');
            await editor.sendTestButton.click();

            await expect(editor.sendTestStatus).toContainText('valid email');
            expect(called).toBe(false);
        });
    });

    test('names the preview choices and says that a test email ignores the real record', async ({ editor }) => {
        const choice = editor.varsModeSelect.locator('..');
        await expect(choice).toContainText('Preview data');
        await expect(editor.varsModeSelect.getByRole('radio', { name: 'Sample', exact: true })).toBeChecked();
        await expect(editor.sendTestSampleHint).toBeHidden();

        await editor.setVarsMode('record');
        await expect(editor.varsModeSelect.getByRole('radio', { name: 'Real record', exact: true })).toBeChecked();
        await expect(editor.sendTestSampleHint).toBeVisible();

        await editor.setVarsMode('sample');
        await expect(editor.sendTestSampleHint).toBeHidden();
    });

    test.describe('live preview', () => {
        test('renders body edits into the preview iframe', async ({ editor }) => {
            const marker = `PW-preview-${Date.now()}`;
            await editor.setSource(`<p>${marker}</p>`);
            // expect() auto-retries past the editor's ~400ms preview debounce.
            await expect(editor.previewBody()).toContainText(marker);
        });

        test('re-renders after an edit without ever blanking the preview', async ({ editor }) => {
            await editor.setSource('<p>first body</p>');
            await expect(editor.previewBody()).toContainText('first body');

            await editor.setSource('<p>second body</p>');
            await expect(editor.previewBody()).toContainText('second body');
            await expect(editor.previewBody()).not.toContainText('first body');
        });
    });

    test.describe('store view & theme', () => {
        test('offers store views and shows the resolved theme', async ({ editor }) => {
            const optionCount = await editor.storeSelect.locator('option').count();
            expect(optionCount).toBeGreaterThan(0);
            expect(await editor.resolvedTheme()).not.toBe('');
        });

        test('switching store view keeps a rendered preview', async ({ editor, page }) => {
            const options = editor.storeSelect.locator('option');
            test.skip((await options.count()) < 2, 'needs at least two store views');

            await editor.setSource('<p>store-scoped preview</p>');
            await expect(editor.previewBody()).toContainText('store-scoped preview');

            const secondLabel = (await options.nth(1).textContent())?.trim() ?? '';
            await editor.selectStore(secondLabel);

            // Preview must re-render for the new store (not blank, not stale error).
            await expect(editor.previewBody()).toContainText('store-scoped preview');
            await expect(page.locator('body')).toBeVisible();
        });
    });

    test.describe('theme badge', () => {
        test('"Change" reveals the force-theme select and the badge follows it', async ({ editor, page }) => {
            await expect(editor.forceThemeSelect).toBeHidden();
            await page.getByRole('button', { name: 'Change', exact: true }).click();
            await expect(editor.forceThemeSelect).toBeVisible();

            const options = editor.forceThemeSelect.locator('option');
            test.skip((await options.count()) < 2, 'needs a theme to force');
            const label = (await options.nth(1).textContent())?.trim() ?? '';
            await editor.forceTheme(label);
            await expect(editor.themeLabel).toHaveText(label);
        });
    });

    test.describe('CSS override', () => {
        test('the custom-CSS editor lives in its own Custom CSS tab', async ({ editor }) => {
            // The panel is scoped to its tab (not bled across tabs by the base-CSS mode).
            await expect(editor.customCss).toBeHidden();
            await editor.openTab('css');
            await expect(editor.customCss).toBeVisible();
            await editor.openTab('code');
            await expect(editor.customCss).toBeHidden();
        });

        test('a custom-CSS override is folded into the template styles on save (persists)', async ({
            editor,
            page,
        }) => {
            const marker = `pwcss${Date.now()}`;
            await editor.setName(`pw-cssfold-${Date.now()}`);
            await editor.setSubject('CSS fold');
            await editor.setSource('<p>body</p>');
            await editor.openTab('css');
            await editor.setCustomCss(`.${marker}{color:red}`);
            await editor.setCssMode('both');
            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();
            await expect(page).toHaveURL(/[?&]id=\d+/);
            const savedUrl = page.url();

            // Reopen from the DB: the override now lives in the template's own styles.
            await page.goto(savedUrl, { waitUntil: 'domcontentloaded' });
            await editor.openTab('styles');
            await expect(editor.stylesContent).toContainText(marker);

            await editor.delete();
        });
    });

    test.describe('preview data', () => {
        test('sample mode fills the preview with data (never blank)', async ({ editor }) => {
            await editor.setVarsMode('sample');
            await editor.setSource('<p>Order: {{var order.increment_id}}</p>');
            // Sample data resolves the directive to a value, so the raw directive
            // must NOT survive into the rendered output.
            await expect(editor.previewBody()).not.toContainText('{{var');
        });

        test('record mode loads a real order into the preview', async ({ editor, page }) => {
            // Record preview only applies to entity-backed templates, so create one
            // whose orig_template_code maps to the "order" var-builder, then drive it.
            const created = await createTemplate(editor, page, {
                code: `pw-order-${Date.now()}`,
                subject: 'Order {{var order.increment_id}}',
                text: '<p>Order number: {{var order.increment_id}}</p>',
                origTemplateCode: 'sales_email_order_template',
            });

            await editor.goto(created);
            await editor.setVarsMode('record');
            // The picker searches real orders; pick the first result.
            await pickFirstOrder(editor, page);

            // The order's data resolved the directive — no raw {{var}} remains.
            await expect(editor.previewBody()).not.toContainText('{{var');

            await editor.delete();
        });

        test('record mode asks for a record first, then previews a getter template with the real order', async ({
            editor,
            page,
        }) => {
            // Switching to "Real record" fires a preview before any pick. Sample order vars are
            // arrays, so a getter like order.getCustomerName() (as in the sample shop's new order
            // template) must not reach the renderer until a real order is chosen.
            const created = await createTemplate(editor, page, {
                code: `pw-ordergetter-${Date.now()}`,
                subject: 'Order {{var order.increment_id}}',
                text: '<p>Dear {{var order.getCustomerName()}}, order {{var order.increment_id}}</p>',
                origTemplateCode: 'sales_email_order_template',
            });

            await editor.goto(created);
            await editor.setVarsMode('record');
            const body = editor.previewBody();
            await expect(body).toContainText('Choose a record');
            await expect(body).not.toContainText('could not be rendered');

            await pickFirstOrder(editor, page);
            await expect(body).toContainText('Dear ');
            await expect(body).not.toContainText(/could not be rendered|Choose a record|\{\{var/);

            await editor.delete();
        });

        test('the picker finds an order by email and the chip shows its number, not its id', async ({
            editor,
            page,
        }) => {
            const created = await createTemplate(editor, page, {
                code: `pw-orderpick-${Date.now()}`,
                subject: 'Order {{var order.increment_id}}',
                text: '<p>Order number: {{var order.increment_id}}</p>',
                origTemplateCode: 'sales_email_order_template',
            });
            await editor.goto(created);
            await editor.setVarsMode('record');

            const first = page.waitForResponse((r) => r.url().includes('entityType=order'));
            await editor.recordPick.click();
            const { items } = (await (await first).json()) as {
                items?: { id: string; number: string; email: string }[];
            };
            if (!items || items.length === 0) {
                await page.keyboard.press('Escape');
                await editor.delete();
                test.skip(true, 'The shop has no orders to load in record mode.');
                return;
            }
            const order = items[0];
            const dialog = page.locator('dialog[data-record-dialog][open]');
            await expect(dialog.locator('th')).toHaveText([/order/i, /customer/i, /date/i, /store view/i, /status/i, /total/i]);

            const byEmail = page.waitForResponse((r) => r.url().includes('q=' + encodeURIComponent(order.email)));
            await dialog.locator('[data-record-query]').fill(order.email);
            await byEmail;
            const option = dialog.locator('[data-testid="email-record-option"]', { hasText: order.number });
            await expect(option.first()).toBeVisible();
            await option.first().click();

            await expect(editor.recordPick).toContainText(order.number);
            if (order.number !== order.id) {
                await expect(editor.recordPick).not.toHaveText(new RegExp(`(^|\\s|·)${order.id}$`));
            }
            await expect(editor.previewBody()).toContainText(order.number);

            await editor.delete();
        });

        test('the picker suggests edge case orders and a suggestion loads like a row', async ({ editor, page }) => {
            const created = await createTemplate(editor, page, {
                code: `pw-suggest-${Date.now()}`,
                subject: 'Order {{var order.increment_id}}',
                text: '<p>Order number: {{var order.increment_id}}</p>',
                origTemplateCode: 'sales_email_order_template',
            });
            await editor.goto(created);
            await editor.setVarsMode('record');

            const first = page.waitForResponse((r) => r.url().includes('entityType=order'));
            await editor.recordPick.click();
            const { suggestions } = (await (await first).json()) as {
                suggestions?: { key: string; label: string; row: { number: string } }[];
            };
            const dialog = page.locator('dialog[data-record-dialog][open]');
            if (!suggestions || suggestions.length === 0) {
                await expect(dialog.locator('[data-record-suggestions]')).toBeHidden();
                await page.keyboard.press('Escape');
                await editor.delete();
                test.skip(true, 'The shop has no guest, discounted or multi item orders to suggest.');
                return;
            }

            const chips = dialog.locator('[data-testid="email-record-suggestion"]');
            await expect(chips).toHaveCount(suggestions.length);
            await expect(chips.first()).toContainText(suggestions[0].label);

            const byQuery = page.waitForResponse((r) => r.url().includes('q=a'));
            await dialog.locator('[data-record-query]').fill('a');
            await byQuery;
            await expect(dialog.locator('[data-record-suggestions]')).toBeHidden();
            await dialog.locator('[data-record-query]').fill('');
            await expect(chips.first()).toBeVisible();

            await chips.first().click();
            await expect(editor.recordPick).toContainText(suggestions[0].row.number);
            await expect(editor.previewBody()).toContainText(suggestions[0].row.number);

            await editor.delete();
        });

        test('renders a full order template (addresses, {{layout}}) without a PHP error in record mode', async ({
            editor,
            page,
        }) => {
            // A complete order email exercises formattedBillingAddress, payment_html and
            // the sales_email_order_items {{layout}} block — none of which synthesized
            // data can satisfy. Full-fidelity preview is the EXPLICIT, authorized "Real
            // record" mode; sample mode never loads a real record (that would silently
            // disclose production customer/order data).
            const created = await createTemplate(editor, page, {
                code: `pw-fullorder-${Date.now()}`,
                subject: 'Your {{var store.frontend_name}} order',
                text:
                    '<p>{{trans "Dear %name," name=$order_data.customer_name}}</p>' +
                    '<h3>{{trans "Billing Info"}}</h3><p>{{var formattedBillingAddress|raw}}</p>' +
                    '<h3>{{trans "Payment Method"}}</h3>{{var payment_html|raw}}' +
                    '{{layout handle="sales_email_order_items" order_id=$order_id}}',
                origTemplateCode: 'sales_email_order_template',
            });

            await editor.goto(created);
            await editor.setVarsMode('record');
            await pickFirstOrder(editor, page);

            const body = editor.previewBody();
            const errorText = /getFormattedAddress|Call to a member function|theme_dir|Fatal error/;
            await expect(body).not.toContainText(errorText);
            // A real record rendered: no unresolved directive leaked through.
            await expect(body).not.toContainText('{{var');
            await expect(body).not.toContainText('{{layout');

            await editor.delete();
        });
    });

    test.describe('insert helpers', () => {
        test('the insert-variable button opens the Nebula variable picker', async ({ editor, page }) => {
            await editor.insertVariable.click();
            // The picker is a native <dialog> opened via showModal(); the x-data
            // wrapper itself is a zero-size singleton, so assert on the dialog.
            await expect(page.locator('[x-ref="nebulaVariablePickerModal"]')).toBeVisible();
        });

        test('there is no insert-widget button, the email filter cannot render widgets', async ({ page }) => {
            await expect(page.locator('[data-testid="email-insert-widget"]')).toHaveCount(0);
        });
    });

    test.describe('save & dirty state', () => {
        test('editing marks the document dirty', async ({ editor }) => {
            await expect(editor.dirtyIndicator).toBeHidden();
            await editor.setSource('<p>an unsaved change</p>');
            await expect(editor.dirtyIndicator).toBeVisible();
        });

        test('editing the subject also marks the document dirty', async ({ editor }) => {
            // The subject/name are owned by the shell, not the preview core, so they
            // must dirty the document too (they previously did not).
            await expect(editor.dirtyIndicator).toBeHidden();
            await editor.setSubject('a changed subject');
            await expect(editor.dirtyIndicator).toBeVisible();
        });

        test('a saved template persists across a reload', async ({ editor, page }) => {
            // Self-contained: create, save, reopen from the DB, assert the body
            // persisted (on the editor itself, not the preview), then clean up.
            const name = `pw-persist-${Date.now()}`;
            const marker = `PERSIST-${Date.now()}`;

            await editor.setName(name);
            await editor.setSubject('Persist subject');
            await editor.setSource(`<p>${marker}</p>`);
            await editor.save();

            await expect(page.getByText('Email template saved.')).toBeVisible();
            await expect(page).toHaveURL(/[?&]id=\d+/);
            const savedUrl = page.url();

            await page.goto(savedUrl, { waitUntil: 'domcontentloaded' });
            await expect(editor.sourceContent).toContainText(marker);

            // Clean up the template this test created.
            await editor.delete();
            await expect(page).toHaveURL(/email_template/);
        });
    });

    test.describe('default texts', () => {
        const picker = '[data-testid="email-default"]';

        /** Picks a default text and presses Load. */
        async function load(page: Page, code: string): Promise<void> {
            await page.locator(picker).selectOption(code);
            await page.locator('[data-testid="email-default-load"]').click();
        }

        test('a new template loads a default text and saves it with its name', async ({ editor, page }) => {
            const name = `pw-default-${Date.now()}`;
            await editor.setName(name);
            await load(page, 'sales_email_order_template');
            await expect(page).toHaveURL(/[?&]default=sales_email_order_template/);
            await expect(editor.nameField).toHaveValue(name);
            await expect(editor.subject).toHaveValue(/order/i);
            await expect(editor.sourceContent).toContainText('{{');
            const subject = await editor.subject.inputValue();

            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();
            await expect(page).toHaveURL(/[?&]id=\d+/);
            await page.reload({ waitUntil: 'domcontentloaded' });
            await expect(editor.subject).toHaveValue(subject);
            await expect(page.locator(picker)).toBeHidden();

            await editor.delete();
            await expect(page).toHaveURL(/email_template/);
        });

        test('previews a loaded order default against a real record before the first save', async ({
            editor,
            page,
        }) => {
            await load(page, 'sales_email_order_template');
            await expect(page).toHaveURL(/[?&]default=/);
            await editor.setVarsMode('record');
            await expect(editor.previewBody()).toContainText('Choose a record');
        });

        test('warns before leaving a loaded default that is not saved', async ({ editor, page }) => {
            await load(page, 'sales_email_order_template');
            await expect(page).toHaveURL(/[?&]default=/);
            await expect(editor.sourceContent).toContainText('{{');

            // The click only returns once the dialog is answered, so answer from a listener.
            const dialogs: string[] = [];
            page.once('dialog', (dialog) => {
                dialogs.push(dialog.type());
                void dialog.dismiss();
            });
            await page.locator('[data-testid="email-footer-link"]').click({ noWaitAfter: true });
            await expect.poll(() => dialogs).toEqual(['beforeunload']);
        });

        test('asks before it replaces typed text', async ({ editor, page }) => {
            const dialog = page.locator('#nebula-confirm-dialog');
            await editor.setSubject('Typed by hand');

            await load(page, 'sales_email_order_template');
            await expect(dialog).toBeVisible();
            await dialog.locator('[data-nebula-confirm-cancel]').click();
            await expect(editor.subject).toHaveValue('Typed by hand');
            await expect(page.locator(picker)).toHaveValue('');

            await load(page, 'sales_email_order_template');
            await dialog.locator('[data-nebula-confirm-confirm]').click();
            await expect(page).toHaveURL(/[?&]default=sales_email_order_template/);
            await expect(editor.subject).not.toHaveValue('Typed by hand');
        });

        test('a plain text default is saved as a text template', async ({ editor, page }) => {
            const name = `pw-default-text-${Date.now()}`;
            await editor.setName(name);
            await load(page, 'catalog_productalert_cron_error_email_template');
            await expect(page).toHaveURL(/[?&]default=/);
            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();
            await expect(page).toHaveURL(/[?&]id=\d+/);
            const savedUrl = page.url();

            await page.goto(adminUrl(`admin/email_template/index/?filters[template_code]=${name}&filters[template_type]=1`));
            await expect(page.getByRole('row').filter({ hasText: name })).toHaveCount(1);

            await page.goto(savedUrl, { waitUntil: 'domcontentloaded' });
            await editor.delete();
            await expect(page).toHaveURL(/email_template/);
        });

        test('a copy of the default header can still be deleted', async ({ editor, page }) => {
            await editor.setName(`pw-default-header-${Date.now()}`);
            await load(page, 'design_email_header_template');
            await expect(page).toHaveURL(/[?&]default=/);
            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();
            await expect(page).toHaveURL(/[?&]id=\d+/);

            await editor.delete();
            await expect(page).toHaveURL(/email_template/);
        });

        test('links to the footer editor', async ({ editor, page }) => {
            const link = page.locator('[data-testid="email-footer-link"]');
            await link.focus();
            await page.keyboard.press('Enter');
            await expect(page).toHaveURL(/mode\/footer/);
            await expect(editor.root.locator('[data-testid="email-reset-default"]')).toBeVisible();
        });
    });

    test.describe('header & footer partials', () => {
        for (const partial of ['header', 'footer'] as const) {
            test(`opens the ${partial} partial for editing with a reset-to-default control`, async ({
                editor,
            }) => {
                await editor.openMode(partial);
                await expect(editor.sourceContainer).toBeVisible();
                await expect(editor.saveButton).toBeVisible();
                // Header/footer are editable partials, and must be revertible to
                // the theme/file default.
                await expect(editor.root.locator('[data-testid="email-reset-default"]')).toBeVisible();
            });
        }
    });

    test.describe('security', () => {
        test('the preview endpoint rejects a request without the form key', async ({ editor, page }) => {
            const config = await editor.readConfig();
            const response = await page.request.post(config.previewUrl, {
                maxRedirects: 0,
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                data: {
                    // Deliberately omit form_key — Magento rejects the POST before the
                    // controller runs, so this must never be a 2xx success (it is a
                    // 3xx admin-CSRF redirect, or a 4xx).
                    text: '<p>x</p>',
                    styles: '',
                    storeId: 1,
                    cssMode: 'theme',
                    varsMode: 'sample',
                },
            });
            expect(response.status(), 'a preview POST without form_key must be rejected').toBeGreaterThanOrEqual(300);
        });
    });

    test.describe('CRUD round-trip', () => {
        test('creates, edits, then deletes a template', async ({ editor, page }) => {
            // beforeEach already opened a fresh (new) editor.
            const name = `pw-crud-${Date.now()}`;

            // CREATE
            await editor.setName(name);
            await editor.setSubject('Playwright CRUD subject');
            await editor.setSource('<p>created body</p>');
            await editor.save();

            await expect(page.getByText('Email template saved.')).toBeVisible();
            // Create → edit mode: the new id lands in the URL and Delete appears.
            await expect(page).toHaveURL(/[?&]id=\d+/);
            await expect(editor.deleteButton).toBeVisible();
            const createdUrl = page.url();

            // EDIT
            await editor.setSource('<p>edited body</p>');
            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();

            // LIST: the type is a name, and its filter finds the template.
            for (const [type, rows] of [['2', 1], ['1', 0]] as const) {
                await page.goto(adminUrl(`admin/email_template/index/?filters[template_code]=${name}&filters[template_type]=${type}`));
                const row = page.getByRole('row').filter({ hasText: name });
                await expect(row).toHaveCount(rows);
                if (rows) {
                    await expect(row).toContainText('HTML');
                }
            }
            await page.goto(createdUrl);

            // DELETE — accept the confirm; the editor returns to the grid.
            await editor.delete();
            await expect(page).toHaveURL(/email_template/);

            // Gone for good: reopening the deleted id yields an empty editor.
            await page.goto(createdUrl, { waitUntil: 'domcontentloaded' });
            await expect(editor.nameField).toHaveValue('');
        });
    });

    test.describe('Visual (WYSIWYG) tab', () => {
        // The header/footer includes that wrap a transactional body. The Visual
        // editor must carve these off (edit only the middle) and splice them back.
        const HEADER = '{{template config_path="design/email/header_template"}}';
        const FOOTER = '{{template config_path="design/email/footer_template"}}';

        test('mounts Quill with only the middle content — the header/footer includes are excluded', async ({
            editor,
            page,
        }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-visual-scope-${Date.now()}`,
                subject: 'Visual scope',
                text: `${HEADER}\n<p>VISUAL-BODY-MARKER</p>\n${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            const html = await editor.visualHtml();
            expect(html).toContain('VISUAL-BODY-MARKER');
            // The include directives are edited in their own modes and must never
            // reach Quill (which would flatten/reformat them).
            expect(html).not.toContain('design/email/header_template');
            expect(html).not.toContain('design/email/footer_template');

            await editor.delete();
        });

        test('a template Visual cannot rebuild exactly opens read only and keeps its source', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-visual-table-${Date.now()}`,
                subject: 'Table',
                text: `${HEADER}<table><tr><td>hi {{var name}}</td></tr></table>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();
            await expect(editor.visualWarning).toBeVisible();
            await expect(editor.quillEditor()).toHaveAttribute('contenteditable', 'false');
            await expect(editor.visualPane.locator('.ql-toolbar')).toBeHidden();

            await editor.typeInVisual('X');
            await expect(editor.dirtyIndicator).toBeHidden();
            await editor.openTab('code');
            await expect(editor.sourceContent).toContainText('<table><tr><td>hi {{var name}}</td></tr></table>');
            await editor.delete();
        });

        test('one edit leaves the link directive and the list alone', async ({ editor, page }) => {
            const link = '<a href="{{var this.getUrl($store,\'customer/account/\',[_nosid:1])}}">account</a>';
            const id = await createTemplate(editor, page, {
                code: `pw-visual-exact-${Date.now()}`,
                subject: 'Exact',
                text: `${HEADER}<p>Your ${link}</p><ul><li>one</li></ul><p>end</p>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();
            await expect(editor.visualWarning).toBeHidden();
            await editor.quillEditor().getByText('end', { exact: true }).click();
            await page.keyboard.press('End');
            await page.keyboard.type('X');
            await expect(editor.dirtyIndicator).toBeVisible();
            await editor.openTab('code');
            await expect(editor.sourceContent).toContainText(
                `${HEADER}<p>Your ${link}</p><ul><li>one</li></ul><p>endX</p>${FOOTER}`,
            );
            await editor.delete();
        });

        test('what is typed and inserted in Visual can be edited again after a save', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-visual-reopen-${Date.now()}`,
                subject: 'Reopen',
                text: '<p>1 &lt; 2 &amp;amp; end</p>',
            });
            await editor.goto(id);
            await expect(editor.sourceContent).toContainText('<p>1 &lt; 2 &amp;amp; end</p>');

            await editor.openVisual();
            await expect(editor.visualWarning).toBeHidden();
            await editor.quillEditor().getByText('end').click();
            await page.keyboard.press('End');
            await page.keyboard.press('Enter');
            await page.keyboard.type('Dear  ');
            await page.evaluate(() => {
                const pickers = window as unknown as {
                    NebulaDirective: { openVariable: () => Promise<string> };
                    NebulaMedia: { open: () => Promise<{ src: string }> };
                };
                pickers.NebulaDirective.openVariable = () => Promise.resolve('{{var customer.name}}');
                pickers.NebulaMedia.open = () => Promise.resolve({ src: '/media/a.png?a=1&b=2' });
            });
            await editor.insertVariable.click();
            await expect(editor.visualToken('var')).toBeVisible();
            await editor.insertImage.click();
            await expect(editor.quillEditor().locator('img')).toHaveCount(1);
            await page.keyboard.press('Enter');

            const written = '<p>1 &lt; 2 &amp;amp; end</p><p>Dear &nbsp;{{var customer.name}}'
                + '<img src="/media/a.png?a=1&amp;b=2" alt=""></p><p><br></p>';
            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();
            await editor.goto(id);
            await expect(editor.sourceContent).toContainText(written);
            await editor.openVisual();
            await expect(editor.visualWarning).toBeHidden();
            await expect(editor.dirtyIndicator).toBeHidden();
            await editor.delete();
        });

        test('does not warn for simple (non-table) content', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-visual-simple-${Date.now()}`,
                subject: 'Simple',
                text: '<p>just a paragraph, no tables</p>',
            });
            await editor.goto(id);
            await editor.openVisual();
            await expect(editor.visualWarning).toBeHidden();
            await editor.delete();
        });

        test('opening the Visual tab without editing never rewrites the source (the guard)', async ({
            editor,
            page,
        }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-visual-guard-${Date.now()}`,
                subject: 'Guard',
                text: `${HEADER}<p>untouched body</p>${FOOTER}`,
            });
            await editor.goto(id);
            await expect(editor.dirtyIndicator).toBeHidden();

            await editor.openVisual();
            // Quill normalises HTML on load, but its onChange fires only on a REAL
            // edit — so merely opening Visual must not dirty the document.
            await page.waitForTimeout(700);
            await expect(editor.dirtyIndicator).toBeHidden();

            await editor.delete();
        });

        test('a visual edit dirties the document and flows into the live preview', async ({
            editor,
            page,
        }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-visual-edit-${Date.now()}`,
                subject: 'Visual edit',
                text: `${HEADER}<p>original</p>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            const marker = `VISUAL-EDIT-${Date.now()}`;
            await editor.typeInVisual(marker);

            // A real edit marks dirty…
            await expect(editor.dirtyIndicator).toBeVisible();
            // …and propagates through the source into the (now hidden) preview.
            await expect(editor.previewBody()).toContainText(marker);

            await editor.delete();
        });

        test('Visual mode keeps the live preview beside the editor and styles the content', async ({
            editor,
            page,
        }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-visual-split-${Date.now()}`,
                subject: 'Visual split',
                text: `${HEADER}<p>{{trans "Thanks for your order"}}</p>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            // Edit-left / preview-right: the full rendered email preview stays visible in
            // Visual mode (the inline header/footer chrome is gone), and the token editor
            // shows its content.
            await expect(editor.previewFrameEl).toBeVisible();
            await expect(editor.visualToken('trans').first()).toBeVisible();

            // The store's real email CSS is injected, scoped to the editor canvas, so the
            // content reads like the email rather than a bare approximation.
            // Thirty seconds, not eight. This waits for the store's email CSS to be FETCHED and
            // injected — a server round trip, not a render — and under parallel workers on one
            // PHP-FPM eight seconds is not enough. It went red on a loaded run while passing
            // alone, which is the signature of a bound rather than a defect. The assertion is
            // unchanged: the scoped stylesheet must appear.
            await expect
                .poll(() => page.locator('#nebula-email-scoped-styles').count(), { timeout: 30_000 })
                .toBeGreaterThan(0);

            await editor.delete();
        });
    });

    test.describe('Token editor (typed boxes + round-trip)', () => {
        const HEADER = '{{template config_path="design/email/header_template"}}';
        const FOOTER = '{{template config_path="design/email/footer_template"}}';

        test('renders each directive as its own typed token, never raw {{…}}', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-tok-render-${Date.now()}`,
                subject: 'Token render',
                text:
                    `${HEADER}<p>{{trans "Hi %name," name=$customer.name}} {{var store.email}}</p>` +
                    `{{depend order.note}}<p>{{var order.note}}</p>{{/depend}}` +
                    `{{layout handle="sales_email_order_items" order_id=$order_id}}${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            // No raw directive text leaks into the editor…
            expect(await editor.visualHasRawDirectives()).toBe(false);
            // …and each family renders as its own distinct token.
            await expect(editor.visualToken('trans').first()).toBeVisible();
            await expect(editor.visualToken('var').first()).toBeVisible();
            await expect(editor.visualToken('region-open')).toBeVisible();
            await expect(editor.visualToken('region-close')).toBeVisible();
            await expect(editor.visualToken('block')).toBeVisible();
            // The collapse bug: every token must NOT render as the same "end" chip.
            const labels = await editor.quillEditor().locator('[data-token]').allInnerTexts();
            expect(labels.filter((t) => t.trim() === 'end').length).toBeLessThan(labels.length);

            await editor.delete();
        });

        test('a trans box shows its text with a locked %placeholder marker', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-tok-trans-${Date.now()}`,
                subject: 'Trans render',
                text: `${HEADER}<p>{{trans "Hi %name," name=$customer.name}}</p>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            const box = editor.visualToken('trans').first();
            await expect(box).toContainText('Hi');
            await expect(box.locator('[data-token="ph"]')).toContainText('%name');

            await editor.delete();
        });

        test('a {{layout}} renders a labelled, read-only block card', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-tok-block-${Date.now()}`,
                subject: 'Block card',
                text: `${HEADER}<p>x</p>{{layout handle="sales_email_order_items" order_id=$order_id}}${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            const card = editor.visualToken('block');
            await expect(card).toBeVisible();
            await expect(card).toHaveAttribute('data-label', 'sales_email_order_items');

            await editor.delete();
        });

        test('double-clicking a variable chip opens the picker', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-tok-varpick-${Date.now()}`,
                subject: 'Var pick',
                text: `${HEADER}<p>{{var store.email}}</p>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            await editor.visualToken('var').first().dblclick();
            await expect(page.locator('[x-ref="nebulaVariablePickerModal"]')).toBeVisible();

            // Close the picker before cleanup, else its modal intercepts the delete click.
            await page.keyboard.press('Escape');
            await expect(page.locator('[x-ref="nebulaVariablePickerModal"]')).toBeHidden();
            await editor.delete();
        });

        test('editing a trans box round-trips the new text back to the saved source', async ({ editor, page }) => {
            const marker = `ROUNDTRIP-${Date.now()}`;
            const id = await createTemplate(editor, page, {
                code: `pw-tok-rt-${Date.now()}`,
                subject: 'Round trip',
                text: `${HEADER}<p>{{trans "Original copy"}}</p>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            await editor.editTransBox(marker);
            await expect(editor.dirtyIndicator).toBeVisible();
            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();

            // Reopen from the DB and confirm the edit + the header/footer includes survived.
            await editor.goto(id);
            await expect(editor.sourceContent).toContainText(`{{trans "${marker}"}}`);
            await expect(editor.sourceContent).toContainText('design/email/header_template');
            await expect(editor.sourceContent).toContainText('design/email/footer_template');

            await editor.delete();
        });

        test('opening Visual on a saved template never dirties it (guard holds with tokens + block)', async ({
            editor,
            page,
        }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-tok-guard-${Date.now()}`,
                subject: 'Guard',
                text:
                    `${HEADER}<p>{{trans "Hi %name," name=$customer.name}} {{var store.email}}</p>` +
                    `{{layout handle="sales_email_order_items" order_id=$order_id}}${FOOTER}`,
            });
            await editor.goto(id);
            await expect(editor.dirtyIndicator).toBeHidden();

            await editor.openVisual();
            // Tokenising, chrome and block-card painting must not rewrite the source.
            await page.waitForTimeout(1200);
            await expect(editor.dirtyIndicator).toBeHidden();

            await editor.delete();
        });

        test('an {{if}}/{{else}} region survives a round-trip edit', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-tok-if-${Date.now()}`,
                subject: 'If region',
                text: `${HEADER}<p>{{if customer.name}}hi{{else}}hello{{/if}} there</p>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            // The region renders as open/else/close markers, interior editable.
            await expect(editor.visualToken('region-open')).toBeVisible();
            await expect(editor.visualToken('region-else')).toBeVisible();

            // A real edit, then save/reopen: the control-flow directives must be intact.
            await editor.typeInVisual('edited');
            await expect(editor.dirtyIndicator).toBeVisible();
            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();

            await editor.goto(id);
            await expect(editor.sourceContent).toContainText('{{if customer.name}}');
            await expect(editor.sourceContent).toContainText('{{else}}');
            await expect(editor.sourceContent).toContainText('{{/if}}');

            await editor.delete();
        });

        test('a trans edit containing braces cannot break out of the directive', async ({ editor, page }) => {
            const id = await createTemplate(editor, page, {
                code: `pw-tok-brace-${Date.now()}`,
                subject: 'Brace safety',
                text: `${HEADER}<p>{{trans "Safe copy"}}</p>${FOOTER}`,
            });
            await editor.goto(id);
            await editor.openVisual();

            // Typing directive braces into the popup must not split into a broken
            // {{trans + var chip + "}} — the braces are stripped to keep one directive.
            await editor.editTransBox('Use {{coupon}} now');
            await editor.save();
            await expect(page.getByText('Email template saved.')).toBeVisible();

            await editor.goto(id);
            await expect(editor.sourceContent).toContainText('{{trans "Use coupon now"}}');

            await editor.delete();
        });
    });
});
