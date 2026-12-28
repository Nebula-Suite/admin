import { expect, type FrameLocator, type Locator, type Page } from '@playwright/test';
import { adminUrl, emailEditorEditRoute, env } from '../support/env';

/**
 * Page object for the Nebula email editor (Qoliber_NebulaEmail).
 *
 * ── DOM CONTRACT ──────────────────────────────────────────────────────────
 * This page object is also the *specification* of the editor page's markup:
 * the `.phtml` built for `Qoliber_NebulaEmail` MUST expose these hooks, and
 * the Alpine shell (ts/pages/email-editor.ts) already reads the `x-ref`s
 * `emailConfig` / `source` / `styles` / `preview`. Stable `data-testid`s are
 * used for the toolbar (never utility classes — those are styling, and a test
 * that anchors on them asserts the wrong thing, as NebulaGridPage learned).
 *
 *   [x-data^="nebulaEmailEditor"]        root component
 *   [data-testid="nebula-email-editor"]  root container
 *   script[x-ref="emailConfig"]          JSON config blob (previewUrl/saveUrl/formKey/…)
 *   [data-testid="email-source"]         source editor container (holds [x-ref="source"] + CM host)
 *   [data-testid="email-styles"]         template-styles editor container ([x-ref="styles"])
 *   [data-testid="email-custom-css"]     custom base-CSS editor (shown when css mode ≠ theme)
 *   iframe[data-testid="email-preview"]  sandboxed preview iframe ([x-ref="preview"])
 *   [data-testid="email-subject"]        subject input
 *   [data-testid="email-store"]          store-view <select> on the preview toolbar
 *   [data-testid="email-theme"]          theme badge label (the theme the preview renders with)
 *   [data-testid="email-force-theme"]    force-theme override <select>, revealed by "Change"
 *   [data-testid="email-css-mode"]       base-CSS radio group (theme|both)
 *   [data-testid="email-vars-mode"]      preview data radio group (sample|record)
 *   [data-testid="email-record-pick"]    "load from record" chip, opens the record picker
 *   [data-testid="email-record-option"]  one picker row's pick button
 *   [data-testid="email-insert-variable|widget|image"]  insert helpers
 *   [data-testid="email-tab-code|styles|css|visual"]    left-pane tabs
 *   [data-testid="email-visual"]         Visual (Quill) pane
 *   [data-testid="email-visual-host"]    Quill mount point (holds .ql-editor once opened)
 *   [data-testid="email-visual-warning"] "editing reformats the table layout" strip
 *   [data-testid="email-nav-template|header|footer"]    sidebar mode nav
 *   [data-testid="email-reset-default"]  reset header/footer to the theme default
 *   [data-testid="email-save"]           save button
 *   [data-testid="email-dirty"]          unsaved-changes indicator (present only while dirty)
 *   [data-testid="email-warnings"]       non-fatal preview warnings strip
 * ──────────────────────────────────────────────────────────────────────────
 */
export class NebulaEmailEditorPage {
    readonly root: Locator = this.page.locator('[data-testid="nebula-email-editor"]').first();
    readonly shell: Locator = this.page.locator('[x-data^="nebulaEmailEditor"]').first();

    readonly configScript: Locator = this.root.locator('[x-ref="emailConfig"]');
    readonly sourceContainer: Locator = this.root.locator('[data-testid="email-source"]');
    readonly sourceTextarea: Locator = this.root.locator('[x-ref="source"]');
    /** The rendered source text (CodeMirror's content element), for persistence assertions. */
    readonly sourceContent: Locator = this.root.locator('[data-testid="email-source"] .cm-content');
    readonly stylesTextarea: Locator = this.root.locator('[x-ref="styles"]');
    readonly customCss: Locator = this.root.locator('[data-testid="email-custom-css"]');
    readonly customCssInput: Locator = this.root.locator('#nebula-email-custom-css');
    /** The visible custom CSS editor (CodeMirror hides the textarea once it mounts). */
    readonly customCssContent: Locator = this.root.locator('[data-testid="email-custom-css"] .cm-content');
    /** The rendered per-template styles editor content (for persistence assertions). */
    readonly stylesContent: Locator = this.root.locator('[data-testid="email-styles"] .cm-content');
    readonly previewFrameEl: Locator = this.root.locator('[data-testid="email-preview"]');

    readonly nameField: Locator = this.root.locator('[data-testid="email-name"]');
    readonly subject: Locator = this.root.locator('[data-testid="email-subject"]');
    readonly deleteButton: Locator = this.root.locator('[data-testid="email-delete"]');
    readonly storeSelect: Locator = this.root.locator('[data-testid="email-store"]');
    readonly themeLabel: Locator = this.root.locator('[data-testid="email-theme"]');
    readonly forceThemeSelect: Locator = this.root.locator('[data-testid="email-force-theme"]');
    readonly cssModeSelect: Locator = this.root.locator('[data-testid="email-css-mode"]');
    readonly varsModeSelect: Locator = this.root.locator('[data-testid="email-vars-mode"]');
    readonly recordPick: Locator = this.root.locator('[data-testid="email-record-pick"]');

    readonly insertVariable: Locator = this.root.locator('[data-testid="email-insert-variable"]');
    readonly insertImage: Locator = this.root.locator('[data-testid="email-insert-image"]');

    readonly saveButton: Locator = this.root.locator('[data-testid="email-save"]');
    readonly sendTestEmail: Locator = this.root.locator('[data-testid="email-sendtest-email"]');
    readonly sendTestButton: Locator = this.root.locator('[data-testid="email-sendtest-btn"]');
    readonly sendTestStatus: Locator = this.root.locator('[data-testid="email-sendtest-status"]');
    readonly sendTestSampleHint: Locator = this.root.locator('[data-testid="email-sendtest-sample-hint"]');
    readonly dirtyIndicator: Locator = this.root.locator('[data-testid="email-dirty"]');
    readonly warnings: Locator = this.root.locator('[data-testid="email-warnings"]');

    // ── Visual (Quill) tab ────────────────────────────────────────────────────
    readonly visualTab: Locator = this.root.locator('[data-testid="email-tab-visual"]');
    readonly visualPane: Locator = this.root.locator('[data-testid="email-visual"]');
    readonly visualHost: Locator = this.root.locator('[data-testid="email-visual-host"]');
    readonly visualWarning: Locator = this.root.locator('[data-testid="email-visual-warning"]');

    constructor(private readonly page: Page) {}

    // ── Navigation & presence ────────────────────────────────────────────────

    async goto(templateId?: number | string): Promise<void> {
        await this.page.goto(adminUrl(emailEditorEditRoute(templateId)), {
            waitUntil: 'domcontentloaded',
        });
    }

    /** True once the module is installed and the editor shell rendered. */
    async isInstalled(): Promise<boolean> {
        return (await this.shell.count()) > 0;
    }

    async expectLoaded(): Promise<void> {
        await expect(this.shell).toBeVisible();
        await expect(this.previewFrameEl).toBeVisible();
    }

    /** The config the page emits — the endpoint URLs and form key the editor drives. */
    async readConfig(): Promise<{ previewUrl: string; saveUrl: string; formKey: string }> {
        const raw = (await this.configScript.textContent()) ?? '{}';
        return JSON.parse(raw) as { previewUrl: string; saveUrl: string; formKey: string };
    }

    // ── Editing ──────────────────────────────────────────────────────────────

    /**
     * Replace the source body. Robust across the two editor implementations:
     * CodeMirror (a `.cm-content` contenteditable) or the plain `<textarea>`
     * fallback — the same acceptance test then covers both phases of the build.
     */
    async setSource(value: string): Promise<void> {
        const cm = this.sourceContainer.locator('.cm-content');
        if ((await cm.count()) > 0) {
            await cm.click();
            await this.page.keyboard.press('ControlOrMeta+A');
            await this.page.keyboard.press('Delete');
            await this.page.keyboard.type(value);
        } else {
            await this.sourceTextarea.fill(value);
        }
    }

    /** Types into the custom CSS editor, whether CodeMirror or the plain textarea fallback. */
    async setCustomCss(value: string): Promise<void> {
        if ((await this.customCssContent.count()) > 0) {
            await this.customCssContent.click();
            await this.page.keyboard.press('ControlOrMeta+A');
            await this.page.keyboard.press('Delete');
            await this.page.keyboard.type(value);
        } else {
            await this.customCssInput.fill(value);
        }
    }

    async setStyles(value: string): Promise<void> {
        await this.stylesTextarea.fill(value);
    }

    async setName(value: string): Promise<void> {
        await this.nameField.fill(value);
    }

    async setSubject(value: string): Promise<void> {
        await this.subject.fill(value);
    }

    /** Click Delete and confirm in the Nebula confirm dialog. */
    async delete(): Promise<void> {
        await this.deleteButton.click();
        await this.page.locator('#nebula-confirm-dialog [data-nebula-confirm-confirm]').click();
    }

    // ── Preview ────────────────────────────────────────────────────────────────

    /** The rendered preview document (the iframe writes its HTML via `srcdoc`). */
    previewBody(): Locator {
        return this.previewFrame().locator('body');
    }

    previewFrame(): FrameLocator {
        return this.page.frameLocator('[data-testid="email-preview"]');
    }

    // ── Toolbar ──────────────────────────────────────────────────────────────

    async selectStore(label: string): Promise<void> {
        await this.storeSelect.selectOption({ label });
    }

    async resolvedTheme(): Promise<string> {
        return (await this.themeLabel.textContent())?.trim() ?? '';
    }

    /** Base CSS is a radio group styled as segments; the radio itself is visually hidden. */
    async setCssMode(mode: 'theme' | 'both'): Promise<void> {
        await this.cssModeSelect.locator(`input[value="${mode}"]`).check({ force: true });
    }

    /** Open a top editor tab (Source / Styles / Custom CSS / Visual) by its testid. */
    async openTab(tab: 'code' | 'styles' | 'css' | 'visual'): Promise<void> {
        await this.root.locator(`[data-testid="email-tab-${tab}"]`).click();
    }

    /** Preview data is a radio group styled as segments; the radio itself is visually hidden. */
    async setVarsMode(mode: 'sample' | 'record'): Promise<void> {
        await this.varsModeSelect.locator(`input[value="${mode}"]`).check({ force: true });
    }

    /** Reveal the force-theme select behind the theme badge's "Change" and pick a theme. */
    async forceTheme(label: string): Promise<void> {
        if (!(await this.forceThemeSelect.isVisible())) {
            await this.root.getByRole('button', { name: 'Change', exact: true }).click();
        }
        await this.forceThemeSelect.selectOption({ label });
    }

    // ── Sidebar mode nav (template / header / footer) ────────────────────────

    async openMode(mode: 'template' | 'header' | 'footer'): Promise<void> {
        // The Template/Header/Footer left-nav was removed when header/footer moved
        // to their own design page; the editor still renders each partial when
        // reached by its `mode` route param, which is what this drives.
        const route =
            mode === 'template'
                ? env.emailEditorNewRoute
                : `${env.emailEditorRoute.replace(/\/$/, '')}/index/mode/${mode}/`;
        await this.page.goto(adminUrl(route), { waitUntil: 'domcontentloaded' });
        await this.expectLoaded();
    }

    // ── Visual (Quill) tab ────────────────────────────────────────────────────

    /** The Quill editable surface, present only after the Visual tab is opened. */
    quillEditor(): Locator {
        return this.visualHost.locator('.ql-editor');
    }

    /** Switch to the Visual tab and wait for Quill to mount. */
    async openVisual(): Promise<void> {
        await this.visualTab.click();
        await expect(this.quillEditor()).toBeVisible({ timeout: 10_000 });
    }

    /** The Quill editor's current HTML — for asserting what content it holds. */
    async visualHtml(): Promise<string> {
        return (await this.quillEditor().innerHTML()) ?? '';
    }

    /** Append text at the end of the Quill document (a real user edit). */
    async typeInVisual(text: string): Promise<void> {
        await this.quillEditor().click();
        await this.page.keyboard.press('ControlOrMeta+End');
        await this.page.keyboard.type(text);
    }

    // ── Token editor (the tokenized Visual surface) ───────────────────────────
    readonly transPopup: Locator = this.root.locator('[data-testid="email-trans-popup"]');
    readonly transPopupText: Locator = this.root.locator('[data-testid="email-trans-text"]');
    readonly transPopupSave: Locator = this.root.locator('[data-testid="email-trans-save"]');

    /** All rendered token boxes/chips of a given `data-token` type inside the editor. */
    visualToken(type: string): Locator {
        return this.quillEditor().locator(`[data-token="${type}"]`);
    }

    /** True if any raw `{{…}}` directive text is still visible in the editor (it should not be). */
    async visualHasRawDirectives(): Promise<boolean> {
        return /\{\{/.test((await this.quillEditor().textContent()) ?? '');
    }

    /** Double-click the nth trans box, replace its text via the popup, and save. */
    async editTransBox(text: string, index = 0): Promise<void> {
        await this.visualToken('trans').nth(index).dblclick();
        await expect(this.transPopup).toBeVisible();
        await this.transPopupText.fill(text);
        await this.transPopupSave.click();
    }

    // ── Save ─────────────────────────────────────────────────────────────────

    async save(): Promise<void> {
        await this.saveButton.click();
    }

    async isDirty(): Promise<boolean> {
        return (await this.dirtyIndicator.count()) > 0;
    }
}
