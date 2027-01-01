import { readFileSync } from 'node:fs';
import { test, expect, type Locator, type Page, type Route } from '@playwright/test';
import { adminUrl } from '../support/env';

/**
 * The Cmd-K palette shows each source's records as that source answers. Every search here is
 * answered by the spec, so which source is slow and which fails does not depend on the shop.
 */

// Evaluated rather than added as a script tag, which the admin's CSP refuses.
const AXE = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

const TERM = 'zzqx';

type Gate = { open: () => void; closed: Promise<void> };
type Sources = { slow: string; fast: string; broken: string; brokenLabel: string };

/** A promise the test resolves itself, to hold one answer back. */
function gate(): Gate {
    let open = () => {};
    const closed = new Promise<void>((resolve) => { open = () => resolve(); });

    return { open, closed };
}

/**
 * @param alias the source the rows belong to
 * @param count how many rows
 * @returns a search response whose rows open a fragment of the current page
 */
function answer(alias: string, count: number) {
    return {
        items: Array.from({ length: count }, (_, i) => ({
            id: i + 1,
            label: `${TERM} ${alias} ${i + 1}`,
            url: `#${alias}-${i + 1}`,
        })),
    };
}

/** The first two searched sources play the slow and the fast one, the third fails. */
async function pickSources(page: Page): Promise<Sources> {
    const sources = await page.evaluate(() => {
        const el = document.querySelector('[x-data*="nebulaCommandPalette"]');
        // @ts-expect-error Alpine is a page global
        return el ? (Alpine.$data(el).sources as { alias: string; label: string }[]) : [];
    });
    expect(sources.length, 'The palette needs three record sources.').toBeGreaterThanOrEqual(3);

    return { slow: sources[0].alias, fast: sources[1].alias, broken: sources[2].alias, brokenLabel: sources[2].label };
}

/** Answers the jump and every search, each through `respond`. */
async function answerSearches(page: Page, respond: (route: Route, alias: string, term: string) => Promise<void>) {
    await page.route(
        (url) => /\/selection\/(search|jump)\b/.test(url.pathname),
        async (route) => {
            const params = new URL(route.request().url()).searchParams;
            await respond(route, params.get('source') ?? '', params.get('q') ?? '');
        },
    );
}

async function openAndType(page: Page, term: string) {
    await page.keyboard.press('ControlOrMeta+k');
    const dialog = page.locator('dialog.nebula-palette');
    await expect(dialog).toBeVisible();
    await dialog.getByRole('combobox', { name: 'Search commands' }).fill(term);

    return dialog;
}

test.describe('the Cmd-K palette shows records as sources answer', () => {
    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        await page.locator('dialog.nebula-palette').waitFor({ state: 'attached' });
    });

    test('a slow and a failing source do not hold back or move the rows shown', async ({ page }) => {
        const { slow, fast, broken, brokenLabel } = await pickSources(page);
        const held = gate();
        await answerSearches(page, async (route, alias) => {
            if (alias === broken) return route.fulfill({ status: 500, body: '' });
            if (alias === slow) await held.closed;

            return route.fulfill({ json: alias === slow || alias === fast ? answer(alias, 2) : { items: [] } });
        });

        const dialog = await openAndType(page, TERM);
        const titles = dialog.locator('[x-text="item.label"]');
        const active = dialog.locator('.nebula-palette__item.is-active');
        const status = dialog.getByRole('status');

        await expect(titles).toHaveText([`${TERM} ${fast} 1`, `${TERM} ${fast} 2`]);
        await expect(dialog.getByText('searching records…')).toBeVisible();
        await expect(dialog.getByText('could not search:')).toContainText(brokenLabel);
        await expect(status).toHaveText('');

        await dialog.getByRole('combobox', { name: 'Search commands' }).press('ArrowDown');
        await expect(active).toContainText(`${fast} 2`);
        const before = await active.boundingBox();

        held.open();

        await expect(titles).toHaveText([
            `${TERM} ${fast} 1`, `${TERM} ${fast} 2`, `${TERM} ${slow} 1`, `${TERM} ${slow} 2`,
        ]);
        await expect(dialog.getByText('searching records…')).toBeHidden();
        await expect(status).toContainText('Results: 4');
        await expect(status).toContainText(brokenLabel);
        await expect(active).toContainText(`${fast} 2`);
        expect(await active.boundingBox()).toEqual(before);

        await dialog.getByRole('combobox', { name: 'Search commands' }).press('Enter');
        await expect(page).toHaveURL(new RegExp(`#${fast}-2$`));
    });

    test('a slow URL jump does not hold back the records, and its hit goes below them', async ({ page }) => {
        const { slow, fast } = await pickSources(page);
        const held = gate();
        await answerSearches(page, async (route, alias) => {
            if (alias !== '') return route.fulfill({ json: alias === fast ? answer(fast, 2) : { items: [] } });
            await held.closed;

            return route.fulfill({ json: { items: [{ source: slow, item: answer(slow, 1).items[0] }] } });
        });

        const dialog = await openAndType(page, TERM);
        const titles = dialog.locator('[x-text="item.label"]');
        const active = dialog.locator('.nebula-palette__item.is-active');

        await expect(titles).toHaveText([`${TERM} ${fast} 1`, `${TERM} ${fast} 2`]);
        await expect(dialog.getByText('searching records…')).toBeVisible();

        held.open();

        await expect(titles).toHaveText([`${TERM} ${fast} 1`, `${TERM} ${fast} 2`, `${TERM} ${slow} 1`]);
        await expect(active).toContainText(`${fast} 1`);
    });

    test('"nothing matches" waits for the last answer', async ({ page }) => {
        const { slow } = await pickSources(page);
        const held = gate();
        await answerSearches(page, async (route, alias) => {
            if (alias === slow) await held.closed;

            return route.fulfill({ json: { items: [] } });
        });

        const asked = page.waitForRequest((request) => request.url().includes(`source=${slow}&`));
        const dialog = await openAndType(page, TERM);
        const empty = dialog.locator('.nebula-picker-empty', { hasText: 'Nothing matches that.' });
        await asked;

        await expect(dialog.getByText('searching records…')).toBeVisible();
        await expect(empty).toBeHidden();

        held.open();

        await expect(empty).toBeVisible();
    });

    test('a new term drops the late answer to the old one', async ({ page }) => {
        const { slow, fast } = await pickSources(page);
        const held = gate();
        await answerSearches(page, async (route, alias, term) => {
            if (alias === slow && term === TERM) {
                await held.closed;
                // The palette has aborted this request by now.
                return route.fulfill({ json: answer(slow, 1) }).catch(() => {});
            }

            return route.fulfill({ json: alias === fast && term !== TERM ? answer(fast, 1) : { items: [] } });
        });

        const asked = page.waitForRequest((request) => request.url().includes(`source=${slow}&`));
        const dialog = await openAndType(page, TERM);
        await asked;

        await dialog.getByRole('combobox', { name: 'Search commands' }).fill(`${TERM}y`);
        held.open();

        await expect(dialog.getByRole('status')).toContainText('Results: 1');
        await expect(dialog.locator('[x-text="item.label"]')).toHaveText([`${TERM} ${fast} 1`]);
    });
});

/** The input's active descendant is the one selected option, and it is in the document. */
async function expectPointsAt(dialog: Locator, label: string) {
    const selected = dialog.getByRole('option', { selected: true });
    await expect(selected).toHaveCount(1);
    await expect(selected).toContainText(label);
    await expect(dialog.getByRole('combobox')).toHaveAttribute(
        'aria-activedescendant',
        (await selected.getAttribute('id')) ?? 'an id',
    );
}

/** @returns the ids of the rules the open palette breaks */
async function axeViolations(page: Page): Promise<string[]> {
    await page.evaluate(AXE);

    return page.evaluate(async () => {
        // @ts-expect-error axe is added above
        const report = await axe.run('dialog.nebula-palette');

        return (report.violations as { id: string; nodes: { html: string }[] }[])
            .map((violation) => `${violation.id}: ${violation.nodes[0].html}`);
    });
}

test.describe('the Cmd-K palette is a combobox with a listbox', () => {
    test.beforeEach(async ({ page }) => {
        await page.goto(adminUrl('admin/dashboard/'), { waitUntil: 'domcontentloaded' });
        await page.locator('dialog.nebula-palette').waitFor({ state: 'attached' });
    });

    test('the active descendant follows the highlighted row while late rows arrive', async ({ page }) => {
        const { slow, fast } = await pickSources(page);
        const first = gate();
        const late = gate();
        await answerSearches(page, async (route, alias, term) => {
            if (alias === fast) await first.closed;
            if (alias === slow) await late.closed;
            const rows = (alias === fast || alias === slow) && term === TERM;

            return route.fulfill({ json: rows ? answer(alias, 2) : { items: [] } }).catch(() => {});
        });
        // Catches an id that is missing for a moment, which a retrying assertion would not see.
        await page.evaluate(() => {
            const dialog = document.querySelector('dialog.nebula-palette')!;
            new MutationObserver(() => {
                const id = dialog.querySelector('[role="combobox"]')?.getAttribute('aria-activedescendant');
                if (id && !document.getElementById(id)) document.body.dataset.dangling = id;
            }).observe(dialog, { subtree: true, childList: true, attributes: true });
        });

        const dialog = await openAndType(page, TERM);
        const input = dialog.getByRole('combobox', { name: 'Search commands' });
        const list = dialog.getByRole('listbox');

        await expect(input).toHaveAttribute('aria-controls', (await list.getAttribute('id')) ?? 'an id');
        await expect(input).toHaveAttribute('aria-expanded', 'false');
        await expect(input).toHaveAttribute('aria-activedescendant', '');

        first.open();
        await expect(list.getByRole('option')).toHaveCount(2);
        await expect(input).toHaveAttribute('aria-expanded', 'true');
        await expectPointsAt(dialog, `${fast} 1`);

        await input.press('ArrowDown');
        await expectPointsAt(dialog, `${fast} 2`);

        late.open();
        await expect(list.getByRole('option')).toHaveCount(4);
        await expectPointsAt(dialog, `${fast} 2`);

        await input.press('ArrowDown');
        await expectPointsAt(dialog, `${slow} 1`);
        await input.press('ArrowUp');
        await input.press('ArrowUp');
        await input.press('ArrowUp');
        await expectPointsAt(dialog, `${slow} 2`);

        await input.press('Alt+KeyP');
        await expect(dialog.getByRole('option', { selected: true })).toHaveAccessibleName(/Pinned$/);
        await expect(input).toHaveAccessibleDescription(/Alt\+P/);

        await input.fill(`${TERM}y`);
        await expect(list.getByRole('option')).toHaveCount(0);
        await expect(input).toHaveAttribute('aria-activedescendant', '');
        await expect(page.locator('body')).not.toHaveAttribute('data-dangling');
    });

    test('the highlighted row scrolls fully into view, also when it wraps', async ({ page }) => {
        const { fast } = await pickSources(page);
        const count = 20;
        await answerSearches(page, (route, alias, term) =>
            route.fulfill({ json: alias === fast && term === TERM ? answer(alias, count) : { items: [] } }));

        const dialog = await openAndType(page, TERM);
        const input = dialog.getByRole('combobox');
        const selected = dialog.getByRole('option', { selected: true });
        await expect(dialog.getByRole('option')).toHaveCount(count);
        await expect(dialog.getByRole('option').last()).not.toBeInViewport();

        /** Presses the key and expects the row it lands on to be wholly visible. */
        const step = async (key: 'ArrowDown' | 'ArrowUp', row: number) => {
            await input.press(key);
            await expectPointsAt(dialog, `${fast} ${row}`);
            await expect(selected).toBeInViewport({ ratio: 0.99 });
        };

        for (let row = 2; row <= count; row++) await step('ArrowDown', row);
        await step('ArrowDown', 1);
        await step('ArrowUp', count);
        for (let row = count - 1; row >= 1; row--) await step('ArrowUp', row);
    });

    test('axe finds nothing in the open palette, with rows and without', async ({ page }) => {
        const { fast } = await pickSources(page);
        await answerSearches(page, (route, alias, term) =>
            route.fulfill({ json: alias === fast && term === TERM ? answer(alias, 2) : { items: [] } }));

        const dialog = await openAndType(page, TERM);
        await expect(dialog.getByRole('option')).toHaveCount(2);
        expect(await axeViolations(page)).toEqual([]);

        await dialog.getByRole('combobox').fill(`${TERM} none`);
        await expect(dialog.getByRole('status')).toContainText('Nothing matches');
        expect(await axeViolations(page)).toEqual([]);
    });
});
