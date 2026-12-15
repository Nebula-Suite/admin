import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import * as fs from 'fs';
import * as os from 'os';
import * as path from 'path';
import { adminUrl } from '../support/env';

/**
 * The merchandiser's Rules panel (Pro).
 *
 * A rule promotes or demotes every product that matches all its conditions, and saving applies it
 * to the category's real positions. That makes this suite destructive by nature: putting the rules
 * back to what they were does not put the products back. So the category is snapshotted before
 * anything runs (`fixtures/merchandiser-snapshot.php`: every position plus the raw rule rows) and
 * restored afterwards, and the last test asserts the restore landed.
 *
 * Skips when the panel is absent, which is every Free install.
 *
 * `MERCH_CATEGORY_ID` picks the category, default 8, the same one `merchandiser.spec.ts` uses.
 */

const CATEGORY_ID = Number(process.env.MERCH_CATEGORY_ID || 8);
const FIXTURE = path.resolve(__dirname, '../fixtures/merchandiser-snapshot.php');

interface Row {
    id: number;
    price: number | null;
}

interface Snapshot {
    positions: Record<string, number>;
    rules: unknown[] | null;
}

interface Alpine {
    $data(el: Element): Record<string, unknown>;
}

/**
 * Run the snapshot fixture and return what it printed.
 *
 * @param args the fixture's arguments after the script path
 * @returns its last stdout line
 */
function fixture(args: string[]): string {
    try {
        const out = execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });

        return out.trim().split('\n').pop() ?? '';
    } catch (error) {
        const { stdout = '', stderr = '' } = error as { stdout?: string; stderr?: string };
        throw new Error(`fixtures/merchandiser-snapshot.php ${args[0]} failed.\n${stdout}${stderr}`);
    }
}

/**
 * @param snapshot the category's state as the fixture printed it
 * @returns the product ids, best position first
 */
function orderOf(snapshot: Snapshot): string[] {
    return Object.entries(snapshot.positions)
        .sort(([a, pa], [b, pb]) => pa - pb || Number(a) - Number(b))
        .map(([id]) => id);
}

function rulesPanel(page: Page) {
    return page.locator('[data-merch-rules]');
}

/**
 * Open the merchandiser and wait for both the grid and the rules panel to have booted.
 *
 * @returns false when the page has no rules panel (Free)
 */
async function openMerchandiser(page: Page): Promise<boolean> {
    await page.goto(adminUrl(`nebula/merchandiser/index/id/${CATEGORY_ID}`));
    await expect(page.locator('[data-testid="merchandiser"]')).toBeVisible();
    await expect(page.locator('[data-merch-id]').first()).toBeVisible();
    if (await rulesPanel(page).count() === 0) {
        return false;
    }
    await expect(rulesPanel(page).locator('[data-merch-rules-status]')).not.toBeEmpty();

    return true;
}

/** @returns the grid's rows on screen, in order */
async function gridRows(page: Page): Promise<Row[]> {
    return await page.evaluate(() => {
        const alpine = (window as unknown as { Alpine: Alpine }).Alpine;
        const root = document.querySelector('[x-data^="nebulaMerchandiser("]');
        const items = root ? alpine.$data(root)['items'] as Row[] : [];

        return items.map((item) => ({ id: Number(item.id), price: item.price === null ? null : Number(item.price) }));
    });
}

/** @returns the pinned product ids, in pin order; empty when the pins panel is absent */
async function pinnedIds(page: Page): Promise<string[]> {
    return await page.evaluate(() => {
        const alpine = (window as unknown as { Alpine: Alpine }).Alpine;
        const root = document.querySelector('[x-data^="nebulaMerchandiserPins("]');
        const pins = root ? alpine.$data(root)['pins'] as { id: number }[] : [];

        return pins.map((pin) => String(pin.id));
    });
}

async function cardIds(page: Page): Promise<string[]> {
    return await page.locator('[data-merch-id]').evaluateAll((nodes) =>
        nodes.map((n) => (n as HTMLElement).dataset['merchId'] ?? ''));
}

/**
 * Serial: every test drives the same category, and the restore at the end must run after all of
 * them.
 */
test.describe.serial('Merchandiser rules', () => {
    let snapshotFile = '';
    let original: Snapshot;

    test.beforeAll(() => {
        original = JSON.parse(fixture(['snapshot', String(CATEGORY_ID)])) as Snapshot;
        snapshotFile = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'merch-rules-')), 'snapshot.json');
        fs.writeFileSync(snapshotFile, JSON.stringify(original));
    });

    test.afterAll(() => {
        if (snapshotFile !== '') {
            fixture(['restore', String(CATEGORY_ID), snapshotFile]);
        }
    });

    test('the panel renders with nothing to save', async ({ page }) => {
        test.skip(!await openMerchandiser(page), 'No rules panel: nebula-merchandiser-pro is not installed');

        const panel = rulesPanel(page);
        await expect(panel.getByRole('heading', { name: 'Rules' })).toBeVisible();
        await expect(panel.getByRole('button', { name: 'Save rules' })).toBeDisabled();
        await expect(panel.getByRole('button', { name: 'Discard' })).toBeDisabled();
        await expect(panel.getByRole('button', { name: 'Add rule' })).toBeEnabled();
    });

    test('an invalid rule is refused with its number and nothing is applied', async ({ page }) => {
        test.skip(!await openMerchandiser(page), 'No rules panel: nebula-merchandiser-pro is not installed');

        const panel = rulesPanel(page);
        const before = await panel.locator('[data-merch-rule]').count();
        await panel.getByRole('button', { name: 'Add rule' }).click();

        const rule = panel.locator('[data-merch-rule]').last();
        const condition = rule.locator('[data-merch-condition]').first();
        await condition.getByLabel('Operator').selectOption('in');
        await condition.getByRole('textbox', { name: 'Value' }).fill('');

        await panel.getByRole('button', { name: 'Save rules' }).click();
        await expect(panel.locator('.nebula-alert--error')).toContainText(`Rule ${before + 1}`);

        // A refused save must not have touched the category.
        const after = JSON.parse(fixture(['snapshot', String(CATEGORY_ID)])) as Snapshot;
        expect(orderOf(after)).toEqual(orderOf(original));

        await panel.getByRole('button', { name: 'Discard' }).click();
        await expect(panel.locator('[data-merch-rule]')).toHaveCount(before);
        await expect(panel.locator('.nebula-alert--error')).toHaveCount(0);
        await expect(panel.getByRole('button', { name: 'Save rules' })).toBeDisabled();
    });

    test('a promote rule reorders the grid below the pins', async ({ page }) => {
        test.skip(!await openMerchandiser(page), 'No rules panel: nebula-merchandiser-pro is not installed');

        const pins = await pinnedIds(page);
        const rows = (await gridRows(page)).filter((row) => !pins.includes(String(row.id)) && row.price !== null);
        test.skip(rows.length < 2, 'The category needs two unpinned products with a price');

        // The most expensive unpinned product on screen, promoted by a price threshold only it (or a
        // dearer product on a later page) clears. When it already leads, the cheapest one instead.
        const prices = rows.map((row) => row.price as number);
        const max = Math.max(...prices);
        const min = Math.min(...prices);
        test.skip(max === min, 'Every unpinned product on screen has the same price');
        const leadsAlready = rows[0].price === max;
        const operator = leadsAlready ? 'lte' : 'gte';
        const threshold = leadsAlready ? min : max;

        const panel = rulesPanel(page);
        await panel.getByRole('button', { name: 'Add rule' }).click();
        const rule = panel.locator('[data-merch-rule]').last();
        await rule.getByLabel('Action').selectOption('promote');
        const condition = rule.locator('[data-merch-condition]').first();
        await condition.getByLabel('Field').selectOption('price');
        await condition.getByLabel('Operator').selectOption(operator);
        await condition.getByRole('textbox', { name: 'Value' }).fill(String(threshold));

        // Rules that were already on the category stay ahead of ours, so ours is moved to the top.
        for (let index = await panel.locator('[data-merch-rule]').count() - 1; index > 0; index--) {
            await panel.locator('[data-merch-rule]').nth(index).getByRole('button', { name: 'Move rule up' }).click();
        }

        // Success reloads the page; waiting on the reload is waiting on the server's `success`.
        await Promise.all([
            page.waitForEvent('load'),
            panel.getByRole('button', { name: 'Save rules' }).click(),
        ]);
        await expect(page.locator('[data-merch-id]').first()).toBeVisible();

        const ids = await cardIds(page);
        expect(ids.slice(0, pins.length), 'Pinned products stay on top').toEqual(pins);

        const lead = (await gridRows(page))[pins.length];
        expect(lead, 'A product follows the pins').toBeDefined();
        if (operator === 'gte') {
            expect(lead.price).toBeGreaterThanOrEqual(threshold);
        } else {
            expect(lead.price).toBeLessThanOrEqual(threshold);
        }

        await expect(rulesPanel(page).locator('[data-merch-rules-status]')).toContainText('Last applied');
        await expect(rulesPanel(page).getByRole('button', { name: 'Save rules' })).toBeDisabled();
    });

    test('the restore puts the order and the rules back', async ({ page }) => {
        fixture(['restore', String(CATEGORY_ID), snapshotFile]);
        const restored = JSON.parse(fixture(['snapshot', String(CATEGORY_ID)])) as Snapshot;
        expect(orderOf(restored)).toEqual(orderOf(original));
        expect(restored.rules).toEqual(original.rules);

        test.skip(!await openMerchandiser(page), 'No rules panel: nebula-merchandiser-pro is not installed');
        await expect(rulesPanel(page).locator('[data-merch-rule]')).toHaveCount(original.rules?.length ?? 0);
    });
});
