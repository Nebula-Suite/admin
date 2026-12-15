import { test, expect, Page } from '@playwright/test';
import { NebulaGridPage } from '../pages/NebulaGridPage';

/**
 * The per page and per block `nebula_enabled` toggle is gone. Nothing reads the
 * flag, so a control for it that still renders lets an editor flip a switch that does nothing.
 * Addressed through the grid's own edit link so the secret key is already in the URL.
 */
const forms = [
    { entity: 'page', grid: 'cms/page/', title: 'Page Title', edit: 'a[href*="cms/page/edit/page_id/"]' },
    { entity: 'block', grid: 'cms/block/', title: 'Block Title', edit: 'a[href*="cms/block/edit/block_id/"]' },
];

/**
 * Opens the first entity of a grid in its tabs form and returns the Nebula form locator.
 *
 * @param page The signed-in admin page.
 * @param grid Grid route.
 * @param edit Selector of an edit link in that grid.
 * @param title Label of the General tab's title field, whose visibility tells the tabs apart.
 * @returns The form element, with the Content tab selected.
 */
async function openEditForm(page: Page, grid: string, edit: string, title: string) {
    await new NebulaGridPage(page).goto(grid);
    const href = await page.locator(edit).first().getAttribute('href');
    expect(href, `${grid} lists an edit link`).toBeTruthy();
    await page.goto(href!, { waitUntil: 'domcontentloaded' });

    const form = page.locator('form[x-ref="nebulaForm"]');
    await expect(form).toBeVisible();
    await expect(form.getByLabel(title)).toBeVisible();
    await page.getByRole('navigation', { name: 'Section Tabs' }).getByRole('button', { name: 'Content' }).click();
    await expect(form.getByLabel(title)).toBeHidden();
    return form;
}

for (const { entity, grid, edit, title } of forms) {
    test(`CMS ${entity} edit form has no nebula_enabled control in Content`, async ({ page }) => {
        const form = await openEditForm(page, grid, edit, title);

        await expect(form.locator('[name*="nebula_enabled"], [id*="nebula_enabled"], [x-model*="nebula_enabled"]')).toHaveCount(0);
        await expect(form.getByText(/Enable Nebula PageBuilder/i)).toHaveCount(0);
    });
}
