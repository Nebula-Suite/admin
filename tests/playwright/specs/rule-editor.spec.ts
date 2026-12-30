import { test, expect, type Locator, type Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import * as path from 'path';
import { adminUrl, env } from '../support/env';

/**
 * Condition value fields keep focus and caret while typing, and a cart price rule saves both of
 * its condition lists, each in its own place. A rule opened and saved without a change keeps every
 * setting of its stored conditions, which `fixtures/rule-conditions.php` writes and reads back.
 */

const FIXTURE = path.resolve(__dirname, '../fixtures/rule-conditions.php');
const ROUTES = { cart: 'sales_rule/promo_quote', catalog: 'catalog_rule/promo_catalog' } as const;

type RuleKind = keyof typeof ROUTES;
type StoredNode = { conditions?: StoredNode[]; [setting: string]: unknown };
type StoredRule = { conditions_serialized: StoredNode; actions_serialized?: StoredNode };

/**
 * Runs the fixture script.
 *
 * @param args its arguments
 * @returns {string} what it printed
 */
function runFixture(...args: string[]): string {
    return execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8' });
}

/**
 * @param kind the rule's kind
 * @param id the rule's id
 * @returns {StoredRule} the condition trees in the database
 */
function readStored(kind: RuleKind, id: number): StoredRule {
    return JSON.parse(runFixture('read', kind, String(id))) as StoredRule;
}

/**
 * Opens a new rule form through the admin menu link, which carries its secret key.
 *
 * @param page a signed-in page
 * @param route the rule grid's route
 * @returns {Promise<void>}
 */
async function openNewRule(page: Page, route: string): Promise<void> {
    await page.goto(env.adminUrl);
    const href = await page.locator(`a[href*="${route}"]`).first().getAttribute('href');
    expect(href, `no ${route} link in the admin menu`).not.toBeNull();
    await page.goto(href as string);
    await page.locator(`a[href*="${route}/new"]`).first().click();
}

/**
 * Adds a condition on an attribute with a plain text value.
 *
 * @param page a page on a rule form
 * @param attribute the attribute's code
 * @param list the condition list on the form, counted from 0
 * @returns {Promise<Locator>} the condition's value field
 */
async function addCondition(page: Page, attribute: string, list = 0): Promise<Locator> {
    const editor = page.locator('.nebula-rule-editor').nth(list);
    await editor.locator('[data-action="add-condition"]').first().click();
    await editor.locator('[data-role="attribute"]').selectOption(attribute);
    return editor.locator('input[data-role="value"]');
}

/**
 * Types, corrects, cuts and pastes in a value field with the keyboard only, so a lost focus or
 * caret shows as a wrong value. Leaves "1050" in the field.
 *
 * @param page the field's page
 * @param field an empty value field
 * @returns {Promise<void>}
 */
async function editByKeyboard(page: Page, field: Locator): Promise<void> {
    await field.click();
    await page.keyboard.type('100');
    await expect(field).toHaveValue('100');
    await expect(field).toBeFocused();

    await page.keyboard.press('ArrowLeft');
    await page.keyboard.type('57');
    await expect(field).toHaveValue('10570');
    await page.keyboard.press('Backspace');
    await expect(field).toHaveValue('1050');
    expect(await field.evaluate((el: HTMLInputElement) => el.selectionStart)).toBe(3);

    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.press('ControlOrMeta+x');
    await expect(field).toHaveValue('');
    await page.keyboard.press('ControlOrMeta+v');
    await expect(field).toHaveValue('1050');
    await expect(field).toBeFocused();
}

/**
 * Saves the open rule and loads its edit form again from the server.
 *
 * @param page a page on a rule form
 * @param route the rule grid's route
 * @returns {Promise<void>}
 */
async function saveAndReload(page: Page, route: string): Promise<void> {
    await Promise.all([
        page.waitForResponse((r) => r.request().method() === 'POST' && r.url().includes(`${route}/save`)),
        page.getByRole('button', { name: 'Save & Continue' }).click(),
    ]);
    await page.waitForURL(new RegExp(`${route}/edit`));
    await page.reload();
}

/**
 * Deletes the rule when the page is on a saved rule's edit form.
 *
 * @param page the page a test ended on
 * @param route the rule grid's route
 * @returns {Promise<void>}
 */
async function deleteOpenRule(page: Page, route: string): Promise<void> {
    if (!page.url().includes(`${route}/edit`)) return;
    await page.locator('button.nebula-btn--danger:has-text("Delete")').first().click();
    await page.locator('#nebula-confirm-dialog [data-nebula-confirm-confirm]').click();
    await page.waitForURL(new RegExp(`${route}/(index|$)`));
}

test.describe('rule condition editor', () => {
    test('a cart price rule keeps what is typed, and saves both condition lists', async ({ page }) => {
        const route = 'sales_rule/promo_quote';
        await openNewRule(page, route);
        await page.fill('#nebula-field-name', `pw-rule-typing-${Date.now()}`);
        await page.locator('input.nebula-checkbox').nth(0).check();
        await page.locator('input.nebula-checkbox').nth(1).check();
        await page.locator('#nebula-field-coupon_type').selectOption({ label: 'No Coupon' });
        await page.locator('#nebula-field-simple_action').selectOption('by_percent');
        await page.fill('#nebula-field-discount_amount', '10');

        const cartField = await addCondition(page, 'base_subtotal');
        await editByKeyboard(page, cartField);
        const itemField = await addCondition(page, 'quote_item_row_total', 1);
        await itemField.fill('3');

        try {
            // The first round saves a new rule, the second an existing one nobody touched.
            for (const rule of ['new', 'existing']) {
                await saveAndReload(page, route);
                await expect(cartField, `cart condition of the ${rule} rule`).toHaveValue('1050');
                await expect(itemField, `item condition of the ${rule} rule`).toHaveValue('3');
            }
        } finally {
            await deleteOpenRule(page, route);
        }
    });

    test('a catalog price rule keeps what is typed, also after a redraw, and saves it', async ({ page }) => {
        const route = 'catalog_rule/promo_catalog';
        await openNewRule(page, route);
        await page.fill('#nebula-field-name', `pw-rule-typing-${Date.now()}`);
        await page.getByLabel('Main Website').check();
        await page.getByLabel('General', { exact: true }).check();
        await page.locator('#nebula-field-simple_action').selectOption('by_percent');
        await page.fill('#nebula-field-discount_amount', '10');

        const editor = page.locator('.nebula-rule-editor').first();
        // A stock catalog rule has no free text attribute, and a category is one only without a list.
        await editor.evaluate((el) => {
            const { Alpine } = window as unknown as { Alpine: { $data(e: Element): { availableAttributes: { value: string; options: unknown[] }[] } } };
            Alpine.$data(el).availableAttributes.find((a) => a.value === 'category_ids')!.options = [];
        });
        const field = await addCondition(page, 'category_ids');
        await editByKeyboard(page, field);

        await editor.locator('[data-action="add-condition"]').first().click();
        await expect(editor.locator('[data-role="attribute"]')).toHaveCount(2);
        await expect(field).toHaveValue('1050');
        await editor.locator('[data-action="remove"]').last().click();

        try {
            for (const rule of ['new', 'existing']) {
                await saveAndReload(page, route);
                await expect(editor.locator('[data-role="attribute"]')).toHaveValue('category_ids');
                const saved = await editor.evaluate((el) => {
                    const { Alpine } = window as unknown as { Alpine: { $data(e: Element): { rootNode: { children: { value: string }[] } } } };
                    return Alpine.$data(el).rootNode.children.map((child) => child.value);
                });
                expect(saved, `conditions of the ${rule} rule`).toEqual(['1050']);
            }
        } finally {
            await deleteOpenRule(page, route);
        }
    });

    for (const kind of ['cart', 'catalog'] as const) {
        test(`a ${kind} price rule saved without a change keeps every condition setting`, async ({ page }) => {
            const rule = JSON.parse(runFixture('create', kind, 'full')) as { id: number; stored: StoredRule };
            try {
                await page.goto(adminUrl(`${ROUTES[kind]}/edit/id/${rule.id}`));
                await saveAndReload(page, ROUTES[kind]);
                expect(readStored(kind, rule.id)).toEqual(rule.stored);
            } finally {
                runFixture('delete', kind, String(rule.id));
            }
        });

        test(`a condition added to a saved ${kind} price rule without conditions is kept`, async ({ page }) => {
            const rule = JSON.parse(runFixture('create', kind, 'empty')) as { id: number; stored: StoredRule };
            const lists = kind === 'cart'
                ? [['conditions_serialized', 'base_subtotal'], ['actions_serialized', 'parent::quote_item_qty']] as const
                : [['conditions_serialized', 'category_ids']] as const;
            try {
                await page.goto(adminUrl(`${ROUTES[kind]}/edit/id/${rule.id}`));
                for (const [index, [column, attribute]] of lists.entries()) {
                    expect(rule.stored[column]).not.toHaveProperty('conditions');
                    const editor = page.locator('.nebula-rule-editor').nth(index);
                    await editor.locator('[data-action="add-condition"]').first().click();
                    await editor.locator('[data-role="attribute"]').selectOption(attribute);
                }
                await saveAndReload(page, ROUTES[kind]);

                const stored = readStored(kind, rule.id);
                for (const [column, attribute] of lists) {
                    const [code, scope] = attribute.split('::').reverse();
                    expect(stored[column]).toMatchObject({ aggregator: 'all', value: '1' });
                    expect(stored[column]?.conditions).toHaveLength(1);
                    expect(stored[column]?.conditions?.[0]).toMatchObject({
                        attribute: code,
                        ...(scope ? { attribute_scope: scope } : {}),
                    });
                }
            } finally {
                runFixture('delete', kind, String(rule.id));
            }
        });
    }
});
