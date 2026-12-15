import { expect, type FrameLocator, type Locator, type Page } from '@playwright/test';
import { adminUrl, env } from '../support/env';

/**
 * Page object for the Email Header & Footer design page (Nebula_EmailTemplateEditor).
 *
 * DOM contract exposed by design.phtml / driven by ts/pages/email-design.ts:
 *   [data-testid="nebula-email-design"]  root component
 *   [data-testid="design-store"]         store-view <select> (navigates on change)
 *   [data-testid="design-header"]        header code-editor container (.cm-content)
 *   [data-testid="design-footer"]        footer code-editor container
 *   iframe[data-testid="design-preview"] live composed email preview
 *   [data-testid="design-save"]          save
 *   [data-testid="design-dirty"]         unsaved-changes indicator
 *   [data-testid="design-reset-header|footer"]  reset a partial to the default
 */
export class NebulaEmailDesignPage {
    readonly root: Locator = this.page.locator('[data-testid="nebula-email-design"]').first();
    readonly storeSelect: Locator = this.root.locator('[data-testid="design-store"]');
    readonly headerContainer: Locator = this.root.locator('[data-testid="design-header"]');
    readonly footerContainer: Locator = this.root.locator('[data-testid="design-footer"]');
    readonly previewFrameEl: Locator = this.root.locator('[data-testid="design-preview"]');
    readonly saveButton: Locator = this.root.locator('[data-testid="design-save"]');
    readonly dirtyIndicator: Locator = this.root.locator('[data-testid="design-dirty"]');

    constructor(private readonly page: Page) {}

    async goto(): Promise<void> {
        await this.page.goto(adminUrl(env.emailDesignRoute), { waitUntil: 'domcontentloaded' });
    }

    /** True once the module is installed and the design page rendered. */
    async isInstalled(): Promise<boolean> {
        return (await this.root.count()) > 0;
    }

    async expectLoaded(): Promise<void> {
        await expect(this.root).toBeVisible();
        await expect(this.previewFrameEl).toBeVisible();
    }

    previewFrame(): FrameLocator {
        return this.page.frameLocator('[data-testid="design-preview"]');
    }

    previewBody(): Locator {
        return this.previewFrame().locator('body');
    }

    headerEditor(): Locator {
        return this.headerContainer.locator('.cm-content');
    }

    footerEditor(): Locator {
        return this.footerContainer.locator('.cm-content');
    }

    /** Append HTML at the end of the header source (a real user edit). */
    async appendToHeader(text: string): Promise<void> {
        await this.headerEditor().click();
        await this.page.keyboard.press('ControlOrMeta+End');
        await this.page.keyboard.type(text);
    }
}
