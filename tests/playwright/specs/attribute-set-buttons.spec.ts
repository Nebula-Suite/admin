import { test, expect, type Locator, type Page } from '@playwright/test';
import { adminUrl } from '../support/env';
import { expectMessage } from '../support/admin-messages';
import { postDelete } from '../support/cleanup';

/**
 * The attribute set screens: Add Set, then every button of the group editor, on a set this spec
 * makes and deletes itself.
 */

/**
 * The editor panel of one group, found by its name.
 *
 * @param {Page} page The admin page, on an attribute set edit screen.
 * @param {string} name The group name.
 * @returns {Locator}
 */
function group(page: Page, name: string): Locator {
    return page.locator('[data-group-id]').filter({
        has: page.getByRole('button', { name: `Toggle group ${name}`, exact: true }),
    });
}

/**
 * The attribute codes of one group, in the order shown.
 *
 * @param {Locator} panel The group panel.
 * @returns {Locator}
 */
function codes(panel: Locator): Locator {
    return panel.locator('[data-attr-id] [x-text="attr.code"]');
}

/**
 * One attribute row of a group.
 *
 * @param {Locator} panel The group panel.
 * @param {string} code The attribute code.
 * @returns {Locator}
 */
function row(panel: Locator, code: string): Locator {
    return panel.locator('[data-attr-id]').filter({ has: panel.page().getByText(code, { exact: true }) });
}

/**
 * One row of the unassigned list.
 *
 * @param {Page} page The admin page, on an attribute set edit screen.
 * @param {string} code The attribute code.
 * @returns {Locator}
 */
function unassignedRow(page: Page, code: string): Locator {
    return page.locator('div:has(> div > [x-text="attr.code"]):has([title="Assign to group"])')
        .filter({ has: page.getByText(code, { exact: true }) });
}

/**
 * The group names, in the order shown.
 *
 * @param {Page} page The admin page, on an attribute set edit screen.
 * @returns {Promise<string[]>}
 */
async function groupNames(page: Page): Promise<string[]> {
    return page.locator('[data-group-id] [x-text="group.name"]').allTextContents();
}

/**
 * Saves the set, which lands on the list of sets, and opens it again.
 *
 * @param {Page} page The admin page, on an attribute set edit screen.
 * @param {string} setId The attribute set id.
 * @returns {Promise<void>}
 */
async function saveAndReopen(page: Page, setId: string): Promise<void> {
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page).toHaveURL(/catalog\/product_set\/(index\/|$)/);
    await page.goto(adminUrl(`catalog/product_set/edit/id/${setId}/`), { waitUntil: 'domcontentloaded' });
}

test.describe('Attribute set buttons', () => {
    let setId = '';

    test.afterEach(async ({ page }) => {
        if (setId) {
            await postDelete(page, `catalog/product_set/delete/id/${setId}/`, {});
            setId = '';
        }
    });

    test('Add Set, the group editor buttons, and Delete', async ({ page }) => {
        const stamp = Date.now();
        const setName = `Pw set ${stamp}`;
        const groupName = `Pw group ${stamp}`;
        const renamed = `Pw renamed ${stamp}`;

        await page.goto(adminUrl('catalog/product_set/index'), { waitUntil: 'domcontentloaded' });
        await page.getByRole('link', { name: 'Add Attribute Set' }).click();
        await page.getByRole('textbox', { name: 'Name' }).fill(setName);
        await page.getByRole('combobox', { name: 'Based On' }).selectOption({ label: 'Default' });
        await page.getByRole('button', { name: 'Save', exact: true }).click();
        await expect(page).toHaveURL(/catalog\/product_set\/edit\/id\/\d+/);
        setId = page.url().match(/\/id\/(\d+)/)![1];
        await expect(page.locator('#attribute_set_name')).toHaveValue(setName);

        const toggles = page.getByRole('button', { name: /^Toggle group / });
        const groupCount = await toggles.count();
        await page.getByRole('button', { name: 'Collapse all' }).click();
        await expect(page.getByRole('button', { name: /^Toggle group /, expanded: false })).toHaveCount(groupCount);
        await page.getByRole('button', { name: 'Expand all' }).click();
        await expect(page.getByRole('button', { name: /^Toggle group /, expanded: true })).toHaveCount(groupCount);

        await page.getByRole('button', { name: 'Add Group' }).click();
        await page.getByRole('dialog').getByRole('textbox').fill(groupName);
        await page.getByRole('dialog').getByRole('button', { name: 'Add group' }).click();
        const added = group(page, groupName);
        await expect(added).toBeVisible();

        const source = page.locator('[data-group-id]')
            .filter({ has: page.locator('button[title="Remove from group"]:visible') })
            .first();
        const removable = source.locator('[data-attr-id]')
            .filter({ has: page.locator('button[title="Remove from group"]:visible') });
        const first = (await removable.nth(0).locator('[x-text="attr.code"]').textContent())!.trim();
        const second = (await removable.nth(1).locator('[x-text="attr.code"]').textContent())!.trim();
        const sourceId = await source.getAttribute('data-group-id');
        const from = page.locator(`[data-group-id="${sourceId}"]`);
        for (const code of [first, second]) {
            await row(from, code).getByTitle('Remove from group').click();
            await expect(codes(from).getByText(code, { exact: true })).toHaveCount(0);
        }

        await added.getByRole('button', { name: 'Add Attribute' }).click();
        await added.getByRole('textbox', { name: 'Search attributes in this group' }).fill(first);
        await added.getByRole('button')
            .filter({ has: page.getByText(first, { exact: true }) }).click();
        await expect(codes(added)).toHaveText([first]);

        await page.getByRole('textbox', { name: 'Search unassigned attributes' }).fill(second);
        const loose = unassignedRow(page, second);
        await loose.getByTitle('Assign to group').click();
        await loose.getByRole('button', { name: groupName, exact: true }).click();
        await expect(codes(added)).toHaveText([first, second]);

        await row(added, second).getByTitle('Move Up').click();
        await expect(codes(added)).toHaveText([second, first]);
        await row(added, second).getByTitle('Move Down').click();
        await expect(codes(added)).toHaveText([first, second]);
        await row(added, second).getByTitle('Move Up').click();

        const header = added.locator('div:has(> [title="Rename"])');
        await header.getByTitle('Move Up').click();
        await expect.poll(async () => (await groupNames(page)).at(-2)).toBe(groupName);
        await header.getByTitle('Move Down').click();
        await expect.poll(async () => (await groupNames(page)).at(-1)).toBe(groupName);
        await header.getByTitle('Move Up').click();

        await header.getByTitle('Rename').click();
        const nameInput = page.getByRole('textbox', { name: 'Group name' });
        await nameInput.fill(renamed);
        await nameInput.press('Enter');
        const expectedOrder = await groupNames(page);
        await saveAndReopen(page, setId);

        await expect.poll(() => groupNames(page)).toEqual(expectedOrder);
        const saved = group(page, renamed);
        await saved.getByRole('button', { name: `Toggle group ${renamed}` }).click();
        await expect(codes(saved)).toHaveText([second, first]);

        await saved.getByTitle('Delete Group').click();
        await page.getByRole('dialog').getByRole('button', { name: 'Delete group' }).click();
        await expect(saved).toHaveCount(0);
        await saveAndReopen(page, setId);

        await expect(group(page, renamed)).toHaveCount(0);
        await page.getByRole('textbox', { name: 'Search unassigned attributes' }).fill(second);
        const unassigned = unassignedRow(page, second);
        await expect(unassigned).toBeVisible();

        await page.getByRole('link', { name: 'Back', exact: true }).click();
        await expect(page).toHaveURL(/catalog\/product_set\/(index\/|$)/);
        await page.goto(adminUrl(`catalog/product_set/edit/id/${setId}/`), { waitUntil: 'domcontentloaded' });

        await page.getByRole('button', { name: 'Delete', exact: true }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Delete set' }).click();
        await expectMessage(page, 'The attribute set has been removed.');
        await expect(page).toHaveURL(/catalog\/product_set\/(index\/|$)/);

        await page.goto(adminUrl(`catalog/product_set/edit/id/${setId}/`), { waitUntil: 'domcontentloaded' });
        await expect(page.locator('#attribute_set_name')).toHaveCount(0);
        setId = '';
    });
});
