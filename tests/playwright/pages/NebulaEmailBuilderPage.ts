import { expect, type FrameLocator, type Locator, type Page } from '@playwright/test';
import { adminUrl, emailBuilderEditRoute } from '../support/env';

/**
 * Page object for the Nebula email BLOCK BUILDER (`Nebula_EmailTemplateEditor`,
 * route `nebulaemail/builder/index`).
 *
 * ── DOM CONTRACT ──────────────────────────────────────────────────────────
 * This mirrors NebulaEmailEditorPage's role for the classic source editor:
 * the spec for the builder's runtime markup, produced by
 * `builder.phtml` + the vanilla-TS shell (`ts/pages/email-builder.ts`, no
 * Alpine). Stable `data-testid`s / element ids only — never utility classes
 * (an `.eb-*` class is styling and can be renamed without notice; the
 * shell's own header comment makes the same promise the other way: renaming
 * an id/testid here without updating the shell is a silent breakage).
 *
 *   [data-testid="nebula-email-builder"]      root (`.nebula-eb`); shell sets
 *                                              [data-nebula-eb-ready="1"] once booted
 *   script[data-nebula-eb-config]              JSON config blob (templateId/document/
 *                                              variables/saveUrl/previewUrl/formKey)
 *   #ebStack                                   the block stack (renders from the doc)
 *   [data-testid="eb-block"]                   one per block; carries
 *                                              data-block-id / data-el (type) / data-kind
 *                                              (system|editable)
 *   [data-testid="eb-insert"]                  insert zone (before/after every block);
 *                                              `.plus` opens the palette at that index
 *   #ebGrid button[data-el="…"]                palette item, `data-testid="eb-palette-item"`
 *   [data-testid="eb-palette-group"]           palette category header (Content / Layout)
 *   .eb-paper [data-region="<prop>"]           a layout element's inline-editable copy cell,
 *                                              emitted by the element's own render() —
 *                                              imagetext: html · columns: left/right ·
 *                                              hero: heading/html (LAYOUT_COPY_PROPS);
 *                                              click enters the shared inline-edit flow
 *   [data-testid="eb-tool-edit|dup|del|grip|info"]  per-block toolbar buttons
 *   #ebInspector / #ebInspBody / #ebInspDone   field inspector (button/image/divider/spacer)
 *   [data-testid="eb-field"][data-field-name]  an inspector field control
 *   [data-testid="eb-field-var"][data-field-name]  a field's "insert variable" trigger
 *   #ebEditbar / #ebEditDone / #ebEditCancel   inline rich-text edit bar (text/heading)
 *   [data-testid="eb-var-btn"]                 inline-edit's "insert variable" trigger
 *   #ebVarPicker / [data-testid="nebula-eb-varitem"][data-code]  the variable picker
 *   #ebDirty (`.on` when dirty) / #ebDirtyText [data-testid="email-dirty"]
 *   #ebSave [data-testid="email-save"]         save button
 *   [data-testid="email-save-error"]           save error text (shown on failure)
 *   #ebUndo [data-testid="email-undo"] / #ebRedo [data-testid="email-redo"]
 *                                              undo/redo (disabled at load; also
 *                                              Ctrl/Cmd+Z · Ctrl/Cmd+Shift+Z / +Y)
 *   #ebSubject [data-testid="email-subject"]   Subject field — edits
 *                                              `email_template.template_subject`
 *                                              directly (raw, may carry `{{ }}`)
 *   #ebSendTestEmail [data-testid="email-sendtest-email"]  Send-test recipient
 *   #ebSendTestBtn   [data-testid="email-sendtest-btn"]    Send-test button
 *   #ebSendTestStatus [data-testid="email-sendtest-status"] Send-test result (aria-live)
 *   #ebStartersBtn   [data-testid="email-starters-btn"]    open the starter gallery
 *   #ebStarters      [data-testid="email-starters"]        gallery overlay
 *   #ebStartersGrid  [data-testid="email-starters-grid"]   card container
 *   card             [data-testid="email-starters-card"][data-code]  one per starter
 *   #ebStartersConfirm [data-testid="email-starters-confirm"]  inline replace guard
 *   #ebStartersConfirmApply [data-testid="email-starters-confirm-apply"]  confirm replace
 *   [data-testid="email-preview-width"]        Desktop/Mobile segmented control
 *   [data-testid="email-preview-width-desktop"] / [data-testid="email-preview-width-mobile"]
 *                                              its two buttons (aria-pressed)
 *   [data-testid="email-preview-viewport"]     the viewport they constrain
 *   #ebCanvasEmailCss                          the injected, scoped email CSS (in <head>)
 *   .eb-emailish                               the ONLY canvas surfaces that CSS may style
 *                                              (content papers + conditional branch copy) —
 *                                              a real contract, not decoration
 *   [data-testid="eb-tool-editsource"]         "Edit HTML" — on EVERY locked raw block
 *   #ebSourceModal [data-testid="email-source-modal"]   the source-editor overlay
 *   #ebSource      [data-testid="email-source"]         its monospace textarea
 *   #ebSourceDone  [data-testid="email-source-done"]    apply the edit
 *   #ebSourceCancel                            (id only) dismiss without applying
 *   #ebChecksBtn   [data-testid="email-checks-btn"]     open the pre-send Checks panel
 *   #ebChecksCount [data-testid="email-checks-count"]   its warning-count badge
 *                                              (hidden at zero warnings)
 *   #ebChecks      [data-testid="email-checks"]         the panel overlay
 *   #ebChecksList  [data-testid="email-checks-list"]    its row container
 *   row            [data-testid="email-check-row"][data-level="warn|ok"][data-check-id]
 *                                              one per rule outcome; `data-check-id` is
 *                                              the rule id (`image-alt`, `variables`,
 *                                              `variable:<code>`, `subject`, `size`, `links`)
 *   #ebAssignBtn   [data-testid="email-assign-btn"]   open the "Used for" panel
 *                                              (hidden until the shell confirms
 *                                              endpoints + canAssign + a SAVED template)
 *   #ebAssignCount [data-testid="email-assign-count"] "used in N places" badge
 *   #ebAssign      [data-testid="email-assign"]       the panel overlay
 *   #ebAssignScope [data-testid="email-assign-scope"] Default (all stores) / store views
 *   #ebAssignUsage [data-testid="email-assign-usage"] where it is used today
 *                                              (chips: [data-testid="email-assign-usage-chip"])
 *   #ebAssignSuggested [data-testid="email-assign-suggested"] the pinned natural slot
 *   #ebAssignFilter [data-testid="email-assign-filter"] filters both lists
 *   #ebAssignList  [data-testid="email-assign-list"]  grouped slot rows
 *   row            [data-testid="email-assign-row"][data-path][data-state="this|other|pinned|default"]
 *                  with [data-testid="email-assign-state"] and
 *                  [data-testid="email-assign-action"] inside
 *   #ebAssignWarn  [data-testid="email-assign-warning"] the guard's confirm strip
 *   #ebAssignForce [data-testid="email-assign-force"]   re-send with force:true
 *   #ebAssignStatus [data-testid="email-assign-status"] aria-live result line
 * ──────────────────────────────────────────────────────────────────────────
 */
export class NebulaEmailBuilderPage {
    readonly root: Locator = this.page.locator('.nebula-eb[data-testid="nebula-email-builder"]').first();
    readonly configScript: Locator = this.root.locator('[data-nebula-eb-config]');
    readonly stack: Locator = this.root.locator('#ebStack');

    readonly palette: Locator = this.root.locator('#ebPalette');
    readonly paletteGrid: Locator = this.root.locator('#ebGrid');

    readonly inspector: Locator = this.root.locator('#ebInspector');
    readonly inspectorBody: Locator = this.root.locator('#ebInspBody');
    readonly inspectorDone: Locator = this.root.locator('#ebInspDone');

    readonly editbar: Locator = this.root.locator('#ebEditbar');
    readonly editDone: Locator = this.root.locator('#ebEditDone');
    readonly editCancel: Locator = this.root.locator('#ebEditCancel');
    readonly inlineVarButton: Locator = this.root.locator('[data-testid="eb-var-btn"]');

    readonly varPicker: Locator = this.root.locator('#ebVarPicker');
    readonly varSearch: Locator = this.root.locator('[data-testid="nebula-eb-varsearch"]');

    readonly dirtyIndicator: Locator = this.root.locator('[data-testid="email-dirty"]');
    readonly saveButton: Locator = this.root.locator('[data-testid="email-save"]');
    readonly saveError: Locator = this.root.locator('[data-testid="email-save-error"]');

    // Undo / redo: snapshot history of the edit-time document + subject. Both
    // start `disabled`; the shell (updateHistoryButtons() in email-builder.ts)
    // enables each from history depth, and also binds Ctrl/Cmd+Z ·
    // Ctrl/Cmd+Shift+Z / Ctrl/Cmd+Y.
    readonly undoButton: Locator = this.root.locator('[data-testid="email-undo"]');
    readonly redoButton: Locator = this.root.locator('[data-testid="email-redo"]');

    // Subject field: edits `email_template.template_subject` directly (the
    // RAW stored value — may itself carry `{{ }}` directives, stored/edited
    // verbatim — see Builder.php::getRawTemplateSubject() and
    // DocumentSaver::persist()).
    readonly subjectInput: Locator = this.root.locator('[data-testid="email-subject"]');

    // "Templates" starter gallery: a persistent topbar button opens a modal grid
    // of the shipped block-native starters (from config.starters); picking one
    // replaces the canvas document as ONE undoable step. A non-empty canvas is
    // guarded by the inline replace-confirm strip first. See buildStarterGallery()
    // / applyStarter() in email-builder.ts.
    readonly startersButton: Locator = this.root.locator('[data-testid="email-starters-btn"]');
    readonly startersModal: Locator = this.root.locator('[data-testid="email-starters"]');
    readonly startersGrid: Locator = this.root.locator('[data-testid="email-starters-grid"]');
    readonly startersConfirm: Locator = this.root.locator('[data-testid="email-starters-confirm"]');
    readonly startersConfirmApply: Locator = this.root.locator('[data-testid="email-starters-confirm-apply"]');

    // "Edit HTML": the source editor for a LOCKED `raw` block — the only way to
    // change a {{layout}} section, a {{block}} include, a custom table, or a
    // standalone full-HTML import (where Break is deliberately hidden). Done
    // writes the textarea back into `props.html` verbatim as ONE undoable step;
    // Cancel / the × / the backdrop / Escape apply nothing. See
    // openSourceEditor()/commitSourceEdit() in email-builder.ts.
    readonly sourceModal: Locator = this.root.locator('[data-testid="email-source-modal"]');
    readonly sourceTextarea: Locator = this.root.locator('[data-testid="email-source"]');
    readonly sourceDone: Locator = this.root.locator('[data-testid="email-source-done"]');
    readonly sourceCancel: Locator = this.root.locator('#ebSourceCancel');

    // "Checks": the pre-send lint panel — a topbar button carrying the current
    // warning count and a modal listing every rule's outcome (a warn row per
    // finding, an ok row per clean rule). ADVISORY ONLY: it never blocks Save.
    // The shell (refreshChecks()/openChecks() in email-builder.ts) recomputes it
    // inside the existing preview debounce and again on open.
    readonly checksButton: Locator = this.root.locator('[data-testid="email-checks-btn"]');
    readonly checksCount: Locator = this.root.locator('[data-testid="email-checks-count"]');
    readonly checksModal: Locator = this.root.locator('[data-testid="email-checks"]');
    readonly checksList: Locator = this.root.locator('[data-testid="email-checks-list"]');

    // Per-template header/footer include toggle: a strip below the editor note.
    // The shell (refreshChromeToggle() in email-builder.ts) hides it for a
    // full-document single-raw import (chrome baked in) or a doc with no
    // header/footer capability; otherwise each checkbox reflects whether the doc
    // currently holds that block, and toggling adds/removes it as one undoable edit.
    readonly chromeToggle: Locator = this.root.locator('[data-testid="email-chrome-toggle"]');
    readonly includeHeader: Locator = this.root.locator('[data-testid="email-include-header"]');
    readonly includeFooter: Locator = this.root.locator('[data-testid="email-include-footer"]');

    // Right-hand live preview pane: the store-view <select>, the optional
    // record-id input (revealed only for entity templates), a status line, and
    // the sandboxed iframe that shows the compiled email rendered per store.
    readonly preview: Locator = this.root.locator('[data-testid="email-preview"]');
    readonly previewStore: Locator = this.root.locator('[data-testid="email-preview-store"]');
    readonly previewRecord: Locator = this.root.locator('[data-testid="email-preview-record"]');
    readonly previewStatus: Locator = this.root.locator('[data-testid="email-preview-status"]');
    readonly previewFrame: Locator = this.root.locator('[data-testid="email-preview-frame"]');

    // Preview width (Desktop / Mobile): a segmented control in the preview bar
    // that pins the preview viewport to a 375px phone width and back. Pure
    // presentation, session-only (never persisted) — see setPreviewWidth() in
    // email-builder.ts.
    readonly previewWidth: Locator = this.root.locator('[data-testid="email-preview-width"]');
    readonly previewWidthDesktop: Locator = this.root.locator('[data-testid="email-preview-width-desktop"]');
    readonly previewWidthMobile: Locator = this.root.locator('[data-testid="email-preview-width-mobile"]');
    readonly previewViewport: Locator = this.root.locator('[data-testid="email-preview-viewport"]');

    // The store's REAL generated email CSS, fetched through the preview endpoint
    // and injected SCOPED to `.nebula-eb .eb-emailish` so the canvas reads like
    // the sent email while it is edited (applyCanvasEmailCss() in
    // email-builder.ts). It lives in `document.head`, NOT under `.nebula-eb`,
    // hence `page` and not `root`. Absent entirely when the fetch yields no css.
    readonly canvasEmailCss: Locator = this.page.locator('#ebCanvasEmailCss');

    // Preview "Test data" panel: a toggle in the bar and a collapsible panel the
    // shell fills with one row per settable var (checkbox for boolean-looking
    // vars, text input otherwise). Setting a value sends `overrideVars` on the
    // preview POST so a {{if}}/{{var}} resolves against the author's chosen value.
    readonly previewVarsToggle: Locator = this.root.locator('[data-testid="email-preview-vars-toggle"]');
    readonly previewVars: Locator = this.root.locator('[data-testid="email-preview-vars"]');

    // "Send test" control: emails the current draft (sample data + Test-data
    // overrides ONLY, never a real record — see Preview\SendTest) to a typed
    // address. The status line is aria-live and dedicated (not the preview status).
    readonly sendTestEmail: Locator = this.root.locator('[data-testid="email-sendtest-email"]');
    readonly sendTestBtn: Locator = this.root.locator('[data-testid="email-sendtest-btn"]');
    readonly sendTestStatus: Locator = this.root.locator('[data-testid="email-sendtest-status"]');

    // "Brand & chrome" panel: a topbar button opens a modal that edits the
    // store-global email header/footer (logo, brand colours, footer text) for a
    // chosen store view, with a live preview that never persists and a
    // reset-to-theme-default. See wireChrome() in email-builder.ts + the
    // Controller/Adminhtml/Chrome/* endpoints. The full DOM contract is in
    // builder.phtml's docblock.
    readonly chromeButton: Locator = this.root.locator('[data-testid="email-chrome-btn"]');
    readonly chromeModal: Locator = this.root.locator('[data-testid="email-chrome"]');
    readonly chromeStore: Locator = this.root.locator('[data-testid="email-chrome-store"]');
    readonly chromeLogo: Locator = this.root.locator('[data-testid="email-chrome-logo"]');
    readonly chromeLogoAlt: Locator = this.root.locator('[data-testid="email-chrome-logo-alt"]');
    readonly chromeLogoWidth: Locator = this.root.locator('[data-testid="email-chrome-logo-width"]');
    readonly chromeLogoHeight: Locator = this.root.locator('[data-testid="email-chrome-logo-height"]');
    readonly chromeFooter: Locator = this.root.locator('[data-testid="email-chrome-footer"]');
    readonly chromeAccent: Locator = this.root.locator('[data-testid="email-chrome-accent"]');
    readonly chromeBackground: Locator = this.root.locator('[data-testid="email-chrome-background"]');
    readonly chromeWarning: Locator = this.root.locator('[data-testid="email-chrome-warning"]');
    readonly chromeForce: Locator = this.root.locator('[data-testid="email-chrome-force"]');
    readonly chromeReset: Locator = this.root.locator('[data-testid="email-chrome-reset"]');
    readonly chromeSave: Locator = this.root.locator('[data-testid="email-chrome-save"]');
    readonly chromeStatus: Locator = this.root.locator('[data-testid="email-chrome-status"]');

    // "Used for" assignment panel: shows where this template is assigned and
    // assigns/unassigns it to an email configuration slot at Default (all
    // stores) or one store view. WRITES core_config_data — every spec that
    // touches it must restore what it wrote. See wireAssign() in
    // email-builder.ts + Controller/Adminhtml/Assignment/*.
    readonly assignButton: Locator = this.root.locator('[data-testid="email-assign-btn"]');
    readonly assignCount: Locator = this.root.locator('[data-testid="email-assign-count"]');
    readonly assignModal: Locator = this.root.locator('[data-testid="email-assign"]');
    readonly assignScope: Locator = this.root.locator('[data-testid="email-assign-scope"]');
    readonly assignUsage: Locator = this.root.locator('[data-testid="email-assign-usage"]');
    readonly assignSuggested: Locator = this.root.locator('[data-testid="email-assign-suggested"]');
    readonly assignFilter: Locator = this.root.locator('[data-testid="email-assign-filter"]');
    readonly assignList: Locator = this.root.locator('[data-testid="email-assign-list"]');
    readonly assignWarning: Locator = this.root.locator('[data-testid="email-assign-warning"]');
    readonly assignForce: Locator = this.root.locator('[data-testid="email-assign-force"]');
    readonly assignStatus: Locator = this.root.locator('[data-testid="email-assign-status"]');

    constructor(private readonly page: Page) {}

    /** Opens the "Used for" panel and waits for its first load to land. */
    async openAssign(): Promise<void> {
        await Promise.all([
            this.page.waitForResponse(
                (r) => r.url().includes('/assignment/load') && r.request().method() === 'POST',
            ),
            this.assignButton.click(),
        ]);
        await expect(this.assignModal).toBeVisible();
    }

    /** A slot row anywhere in the panel (the pinned suggestion or the grouped list), by config path. */
    assignRow(path: string): Locator {
        return this.assignModal.locator(`[data-testid="email-assign-row"][data-path="${path}"]`);
    }

    /** The pinned "Suggested for this template" row(s). */
    suggestedRows(): Locator {
        return this.assignSuggested.locator('[data-testid="email-assign-row"]');
    }

    /**
     * Click a row's Assign/Unassign and wait for the save RESPONSE, so a
     * read-back runs strictly after the write + config-cache clean completed
     * server-side (the same discipline email-chrome.spec.ts uses).
     */
    async assignAction(path: string): Promise<{ ok?: boolean; warnings?: string[]; changed?: boolean }> {
        const [response] = await Promise.all([
            this.page.waitForResponse(
                (r) => r.url().includes('/assignment/save') && r.request().method() === 'POST',
            ),
            this.assignRow(path).locator('[data-testid="email-assign-action"]').click(),
        ]);
        return (await response.json()) as { ok?: boolean; warnings?: string[]; changed?: boolean };
    }

    /** The rendered would-be chrome inside the Brand & chrome panel's preview iframe. */
    chromePreviewBody(): FrameLocator {
        return this.page.frameLocator('[data-testid="email-chrome-preview-frame"]');
    }

    /** Opens the Brand & chrome modal via its topbar button and waits for it to be visible. */
    async openChrome(): Promise<void> {
        await this.chromeButton.click();
        await expect(this.chromeModal).toBeVisible();
    }

    /** Fills the Send-test recipient and clicks Send. Does not wait for the result. */
    async sendTestTo(email: string): Promise<void> {
        await this.sendTestEmail.fill(email);
        await this.sendTestBtn.click();
    }

    /**
     * A settable var's input in the Test-data panel, addressed by its var `code`.
     * Mirrors the shell's `safeCode()` (non-`[A-Za-z0-9_-]` → `-`) so a dotted
     * code like `order_data.is_not_virtual` maps to
     * `data-testid="email-testvar-order_data-is_not_virtual"`.
     */
    testVarInput(code: string): Locator {
        const safe = code.replace(/[^A-Za-z0-9_-]/g, '-');
        return this.root.locator(`[data-testid="email-testvar-${safe}"]`);
    }

    /** Opens (or closes) the Test-data panel via its bar toggle. */
    async toggleTestDataPanel(): Promise<void> {
        await this.previewVarsToggle.click();
    }

    /** The rendered-email document inside the preview iframe, for asserting real rendered content. */
    previewBody(): FrameLocator {
        return this.page.frameLocator('[data-testid="email-preview-frame"]');
    }

    // ── Navigation & presence ────────────────────────────────────────────────

    /** Opens the builder for `templateId` (its persisted document, or the default starter document if none was saved yet), or a brand-new session when omitted. */
    async goto(templateId?: number | string): Promise<void> {
        await this.page.goto(adminUrl(emailBuilderEditRoute(templateId)), { waitUntil: 'domcontentloaded' });
        if (await this.isInstalled()) {
            // The shell stamps this attribute at the very end of boot() — after
            // the first render and clearDirty() — so it is the "app is
            // interactive" signal, not just "the phtml chrome is in the DOM".
            await expect(this.root).toHaveAttribute('data-nebula-eb-ready', '1', { timeout: 15_000 });
        }
    }

    /** True once the module is installed and the builder root rendered (module not installed → phtml never emits `.nebula-eb`). */
    async isInstalled(): Promise<boolean> {
        return (await this.root.count()) > 0;
    }

    /** The config blob the page emits — endpoint URLs, the session form key, and the loaded document/variable catalog. */
    async readConfig(): Promise<{
        templateId: number | null;
        document: { version: number; blocks: Array<{ id: string; type: string; props: Record<string, unknown> }> };
        subject: string;
        variables: Array<{ code: string; label: string; group: string }>;
        stores: Array<{ id: number; label: string }>;
        defaultStoreId: number;
        saveUrl: string;
        previewUrl: string;
        formKey: string;
        entityType: string | null;
        starters: Array<{ code: string; label: string; document: { version: number; blocks: Array<{ id: string; type: string }> } }>;
        chromeUrls?: { load: string; preview: string; save: string; reset: string };
        assignmentUrls?: { load: string; save: string };
        canAssign?: boolean;
    }> {
        const raw = (await this.configScript.textContent()) ?? '{}';
        return JSON.parse(raw);
    }

    // ── Blocks / stack ───────────────────────────────────────────────────────

    blocks(): Locator {
        return this.root.locator('[data-testid="eb-block"]');
    }

    block(index: number): Locator {
        return this.blocks().nth(index);
    }

    /** All blocks of a given registry element id (e.g. `'button'`, `'header'`), in stack order. */
    blocksByType(type: string): Locator {
        return this.root.locator(`[data-testid="eb-block"][data-el="${type}"]`);
    }

    /** The rendered content area of the nth block (system blocks hold a `.eb-syslock` placeholder, never the raw directive). */
    blockPaper(index: number): Locator {
        return this.block(index).locator('.eb-paper');
    }

    /**
     * The nth block's EMAIL-content surface: the `.eb-emailish` paper the
     * injected email CSS is scoped to. Only content-bearing blocks have one —
     * a system placeholder card, the conditional card's chrome and a locked raw
     * card deliberately do not, which is what keeps email CSS off admin chrome.
     */
    emailishPaper(index = 0): Locator {
        return this.block(index).locator('.eb-emailish');
    }

    async blockHtml(index: number): Promise<string> {
        return (await this.blockPaper(index).innerHTML()) ?? '';
    }

    insertZones(): Locator {
        return this.root.locator('[data-testid="eb-insert"]');
    }

    /**
     * A DOM-derived approximation of the in-memory `EmailDocument`:
     * `[{id, type, kind}, …]` in stack order, read from each block's
     * `data-block-id` / `data-el` / `data-kind` (see `makeBlock()` in
     * email-builder.ts). The shell keeps its real document in a closured
     * module variable, not on `window`, so this — plus `blockHtml()` for a
     * block's rendered content and the inspector fields for a field's raw
     * value — is the DOM-contract-safe way to assert structure/order without
     * reaching into shell internals.
     */
    async stackDocument(): Promise<Array<{ id: string; type: string; kind: string }>> {
        return this.blocks().evaluateAll((els) =>
            els.map((el) => ({
                id: el.getAttribute('data-block-id') ?? '',
                type: el.getAttribute('data-el') ?? '',
                kind: el.getAttribute('data-kind') ?? '',
            })),
        );
    }

    // ── Insert ───────────────────────────────────────────────────────────────

    /**
     * Inserts a palette element (by its stable registry id — `text`, `heading`,
     * `button`, `image`, `divider`, `spacer` — NOT its i18n label; see the
     * task-14 DOM-contract report) at an insert zone. Defaults to the LAST
     * zone (append to the end of the stack). For an inline element (text/
     * heading) this leaves inline editing open (the shell auto-opens it); for
     * a fields element (button/image/divider/spacer) this leaves the
     * inspector open — both per `insertAt()` in the shell.
     */
    async insert(elementId: string, opts?: { zone?: 'start' | 'end' | number }): Promise<void> {
        const zones = this.insertZones();
        const count = await zones.count();
        const zone =
            opts?.zone === 'start' || count === 0
                ? zones.first()
                : typeof opts?.zone === 'number'
                    ? zones.nth(opts.zone)
                    : zones.last();

        await zone.locator('.plus').click();
        await expect(this.palette).toBeVisible();
        await this.paletteGrid.locator(`button[data-el="${elementId}"]`).click();
    }

    // ── Inline (rich-text) editing — text / heading ─────────────────────────

    /** The currently-editing block's contenteditable region (only meaningful while an inline edit session is open). */
    activeEditRegion(): Locator {
        return this.root.locator('.eb-block.editing .eb-editing-region');
    }

    /** Opens inline editing on the nth block via its toolbar edit button (works for both inline text/heading and fields elements — the RESULT differs, see `editbar`/`inspector`). */
    async openEdit(index: number): Promise<void> {
        await this.block(index).locator('[data-testid="eb-tool-edit"]').click();
    }

    /** Opens inline rich-text editing on the nth block and asserts the editbar actually opened (not the inspector — i.e. this block is an inline element). */
    async openTextEdit(index: number): Promise<void> {
        await this.openEdit(index);
        await expect(this.editbar).toBeVisible();
    }

    /**
     * `openTextEdit` addressed by Locator instead of stack index, and routed
     * through the shared hover-gate-safe toolbar click (see `clickBlockTool`) —
     * for callers that already hold the card they mean and must not flake on the
     * `.eb-tools` reveal transition.
     */
    async openTextEditOn(block: Locator): Promise<void> {
        await this.clickBlockTool(block, 'eb-tool-edit');
        await expect(this.editbar).toBeVisible();
    }

    async commitTextEdit(): Promise<void> {
        await this.editDone.click();
    }

    async cancelTextEdit(): Promise<void> {
        await this.editCancel.click();
    }

    /**
     * Convenience wrapper: open inline edit on the nth block, run `fn` against
     * the editable region (type/select/etc.), then commit. For a lower-level
     * flow (e.g. inserting a variable mid-edit via `insertVariableInText`),
     * use `openTextEdit` / `commitTextEdit` directly instead.
     */
    async editText(index: number, fn: (region: Locator) => Promise<void>): Promise<void> {
        await this.openTextEdit(index);
        await fn(this.activeEditRegion());
        await this.commitTextEdit();
    }

    /**
     * Fills the currently-open inline edit session's contenteditable region
     * with `text` (Playwright's `fill()` supports `[contenteditable]`
     * elements directly). For a block a caller just inserted via `insert()`
     * — which auto-opens inline editing for text/heading, per `insertAt()`
     * in the shell — this is the direct "set its content" step; does NOT
     * commit (call `commitTextEdit()` after).
     */
    async fillActiveEditRegion(text: string): Promise<void> {
        await this.activeEditRegion().fill(text);
    }

    /** Inserts `{{var <code>}}` at the current caret inside the open inline-edit region, via the variable picker (`#ebVarBtn` → picker item). Requires an inline edit session to already be open. */
    async insertVariableInText(code: string): Promise<void> {
        await this.inlineVarButton.click();
        await expect(this.varPicker).toBeVisible();
        await this.varItem(code).click();
    }

    // ── Inspector (field-based elements) — button / image / divider / spacer ─

    /** Opens the field inspector on the nth block and asserts it actually opened (not the editbar — i.e. this block is a fields element). */
    async openFieldInspector(index: number): Promise<void> {
        await this.openEdit(index);
        await expect(this.inspector).toBeVisible();
    }

    /**
     * Opens the field inspector on a block by KEYBOARD — focus its edit tool,
     * press Enter.
     *
     * Not a convenience: it is the only path that works on a card with no
     * geometry of its own. An `image` block whose `src` is still empty renders
     * a zero-height `<img>`, so the card has an empty bounding box — every
     * pointer strategy (plain `click()`, and `clickBlockTool`'s hover gate
     * alike) fails its visibility/hover check on it. `focus()` needs no box, and
     * the hover toolbars stay tab-focusable on purpose (`.eb-tools` hides with
     * opacity, not `display`), so this is a real keyboard user's path — the same
     * one `openSourceEditorWithKeyboard` takes.
     */
    async openFieldInspectorWithKeyboard(block: Locator): Promise<void> {
        await block.locator('[data-testid="eb-tool-edit"]').focus();
        await this.page.keyboard.press('Enter');
        await expect(this.inspector).toBeVisible();
    }

    async closeInspector(): Promise<void> {
        await this.inspectorDone.click();
    }

    inspectorField(name: string): Locator {
        return this.root.locator(`[data-testid="eb-field"][data-field-name="${name}"]`);
    }

    inspectorFieldVarButton(name: string): Locator {
        return this.root.locator(`[data-testid="eb-field-var"][data-field-name="${name}"]`);
    }

    /** Sets an inspector field's raw value directly (text/url input, or a `select`/checkbox `toggle`). Requires the inspector to already be open on the block owning this field. */
    async setField(name: string, value: string): Promise<void> {
        const field = this.inspectorField(name);
        const tag = await field.evaluate((el) => el.tagName.toLowerCase());
        if (tag === 'select') {
            await field.selectOption(value);
        } else {
            await field.fill(value);
        }
    }

    /** Alias of `setField`, named for the common case in the acceptance spec (setting a Button's `href`/`label`). */
    async setButtonField(name: string, value: string): Promise<void> {
        await this.setField(name, value);
    }

    async setFieldToggle(name: string, checked: boolean): Promise<void> {
        const field = this.inspectorField(name);
        if (checked) {
            await field.check();
        } else {
            await field.uncheck();
        }
    }

    /** Inserts `{{var <code>}}` into a field's value via that field's own variable picker trigger (`[data-testid="eb-field-var"]`). Requires the inspector to already be open on the block owning this field. */
    async setFieldViaVariablePicker(name: string, code: string): Promise<void> {
        await this.inspectorFieldVarButton(name).click();
        await expect(this.varPicker).toBeVisible();
        await this.varItem(code).click();
    }

    // ── Variable picker ──────────────────────────────────────────────────────

    varItem(code: string): Locator {
        return this.root.locator(`[data-testid="nebula-eb-varitem"][data-code="${code}"]`);
    }

    // ── Structural ops ───────────────────────────────────────────────────────

    /**
     * Best-effort drag-to-reorder via the block's grip handle
     * (`[data-testid="eb-tool-grip"]`), indices into `blocks()` order. NOT
     * exercised by the acceptance spec below: the shell wires native HTML5
     * `dragstart`/`dragover`/`drop` (armed by a `mousedown` on the grip that
     * flips `draggable=true`), and Playwright/CDP's mouse-only drag emulation
     * is flaky against native browser DnD — a reorder test would mostly be
     * testing Playwright's DnD emulation, not the shell. Kept on the page
     * object because the grip + drop-line behaviour IS part of the DOM
     * contract, for a future spec that wants it.
     */
    async reorder(from: number, to: number): Promise<void> {
        const source = this.block(from).locator('[data-testid="eb-tool-grip"]');
        const target = this.block(to);
        await source.hover();
        await this.page.mouse.down();
        const box = await target.boundingBox();
        if (box) {
            await this.page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps: 5 });
        }
        await this.page.mouse.up();
    }

    async duplicateBlock(index: number): Promise<void> {
        await this.block(index).locator('[data-testid="eb-tool-dup"]').click();
    }

    // ── Conditional blocks (removable `{{if}}/{{else}}` / `{{depend}}` / `{{for}}` cards) ──

    /**
     * All `conditional` blocks in the stack, in stack order. Deliberately
     * scoped to `[data-testid="eb-block"]` (same shape as `blocksByType()`),
     * NOT a bare `[data-el="conditional"]`: the insert palette's own "add a
     * conditional" button (`#ebGrid button[data-el="conditional"]`, always
     * present — `conditional` is a `category: 'layout'` element, so
     * `listPalette()` lists it) carries that same attribute, and a bare
     * selector would double-match it alongside every real block in the stack.
     */
    conditionalBlocks(): Locator {
        return this.blocksByType('conditional');
    }

    /** The branches (`[data-testid="eb-branch"]`) inside a single conditional block's Locator. */
    branchesOf(cond: Locator): Locator {
        return cond.locator('[data-testid="eb-branch"]');
    }

    /** The editable condition input inside the ith conditional block's bar. */
    conditionInput(index: number): Locator {
        return this.conditionalBlocks().nth(index).locator('[data-testid="eb-cond-input"]');
    }

    /**
     * Sets the ith conditional block's condition and blurs it so the change
     * commits (the input persists on `change`/`blur`, never on every keystroke,
     * and never re-renders the stack — see `wireConditionalBar()` in the shell).
     */
    async setCondition(index: number, value: string): Promise<void> {
        const input = this.conditionInput(index);
        await input.fill(value);
        await input.blur();
    }

    /** The region selector (`If / Else` · `Only when set` · `Repeat for each`) inside the ith conditional block. */
    regionSelect(index: number): Locator {
        return this.conditionalBlocks().nth(index).locator('[data-testid="eb-cond-region"]');
    }

    /** Switches the ith conditional block's region — a full re-render follows (icon/label/branches all change). */
    async switchRegion(index: number, region: 'if' | 'depend' | 'for'): Promise<void> {
        await this.regionSelect(index).selectOption(region);
    }

    /** Adds an "Otherwise" branch to the ith conditional block (region `if`, currently a single branch). */
    async addElse(index: number): Promise<void> {
        await this.conditionalBlocks().nth(index).locator('[data-testid="eb-cond-add-else"]').click();
    }

    /** Removes the "Otherwise" branch from the ith conditional block. */
    async removeElse(index: number): Promise<void> {
        await this.conditionalBlocks().nth(index).locator('[data-testid="eb-branch-remove-else"]').click();
    }

    /**
     * Removes the ith conditional block via its bar's × (`[data-testid="eb-cond-remove"]`).
     * That click synchronously raises a native `window.confirm()` (see
     * `wireConditionalBar()` in email-builder.ts) — the caller must arm
     * `page.once('dialog', d => d.accept())` immediately before calling this,
     * exactly like `deleteBlock(index, 'system')` does for a system block's
     * own confirm.
     */
    async removeConditional(index: number): Promise<void> {
        await this.conditionalBlocks().nth(index).locator('[data-testid="eb-cond-remove"]').click();
    }

    /**
     * Opens inline editing on the nth conditional block's ith branch by
     * clicking its `.eb-branch__copy` region (wired to `startBranchEdit()` in
     * email-builder.ts, the same shared editbar/`#ebEditDone` flow as
     * `openTextEdit`/`commitTextEdit` — the region becomes contenteditable and
     * the editbar opens). Returns the now-editable region so the caller can
     * select-all + type new wording before committing.
     */
    async openBranchEdit(condIndex: number, branchIndex: number): Promise<Locator> {
        const region = this.branchesOf(this.conditionalBlocks().nth(condIndex))
            .nth(branchIndex)
            .locator('.eb-branch__copy');
        await region.click();
        await expect(this.editbar).toBeVisible();
        return region;
    }

    // ── Layout elements (imagetext / columns / hero — flat-prop column presets) ──

    /**
     * A layout block's inline-editable copy cell, addressed by its prop name
     * (`html` for imagetext, `left`/`right` for columns, `heading`/`html` for
     * hero). The `data-region="<prop>"` attribute is emitted by the element's
     * own render() (LAYOUT_COPY_PROPS in ts/email/builder/document.ts) and
     * wired to `startRegionEdit()` in the shell — the conditional-branch
     * pattern generalised to flat props, so it also ships (inert) in the
     * compiled email.
     */
    layoutRegion(block: Locator, prop: string): Locator {
        // Top-level cells only (`:not([data-region] [data-region])`): pasted
        // copy can legitimately CONTAIN a node carrying another cell's
        // data-region (the sanitizer keeps data-*), and such a ghost is inert
        // COPY, not an edit surface — the shell resolves regions with the same
        // no-[data-region]-ancestor rule (resolveLayoutRegion in
        // email-builder.ts), so this locator must stay strict-mode-unique and
        // point at the REAL cell even when a ghost exists.
        return block.locator(`.eb-paper [data-region="${prop}"]:not([data-region] [data-region])`);
    }

    /**
     * Opens inline editing on one layout copy region by clicking it (wired to
     * `startRegionEdit()` in email-builder.ts — the same shared
     * editbar/`#ebEditDone` flow as `openBranchEdit`). Returns the now-editable
     * region so the caller can fill/type before committing.
     */
    async openLayoutRegionEdit(block: Locator, prop: string): Promise<Locator> {
        const region = this.layoutRegion(block, prop);
        // The same two gates clickBlockTool documents, in cell form: center the
        // card first (the sticky topbar can cover a just-scrolled-to cell), then
        // click the cell's BOTTOM-LEFT corner — the hover toolbar materialises
        // over the card's top-right (.eb-tools: top 6px / right 8px) the moment
        // the pointer arrives, so a cell whose CENTER lies under it would never
        // receive a default center-point click.
        await region.evaluate((el) => el.scrollIntoView({ block: 'center' }));
        const box = await region.boundingBox();
        if (box) {
            await region.click({
                position: {
                    x: Math.min(12, box.width / 2),
                    y: box.height - Math.min(8, box.height / 2),
                },
            });
        } else {
            await region.click();
        }
        await expect(this.editbar).toBeVisible();
        return region;
    }

    /** Deletes the nth block. A SYSTEM block raises a native `confirm()` the shell requires accepting; editable blocks delete immediately. */
    async deleteBlock(index: number, kind: 'system' | 'editable' = 'editable'): Promise<void> {
        if (kind === 'system') {
            this.page.once('dialog', (dialog) => void dialog.accept());
        }
        await this.block(index).locator('[data-testid="eb-tool-del"]').click();
    }

    /**
     * Clicks one button in a block's HOVER TOOLBAR — the single strategy every
     * caller here uses, because every one of them fights the same two gates.
     *
     * `.eb-tools` is `pointer-events: none` until `.eb-block:hover` reveals it,
     * and the reveal is a ~120ms opacity+transform transition. Plain
     * `locator.click()` therefore reports "not stable", and each of its retries
     * re-runs its own scroll, which drags the card out from under the stationary
     * mouse, drops `:hover`, and re-arms `pointer-events: none` — the loop never
     * converges (it ends up hit-testing the sticky `.eb-topbar`, or the
     * `.eb-syslock` card underneath). So: centre the button, hover the card to
     * open the gate, wait until the button really is the topmost element at its
     * own centre, and click exactly those coordinates.
     *
     * This is a real user-path click, not a synthetic bypass: the pointer opens
     * the hover gate for real, `elementFromPoint` honours `pointer-events` (so a
     * genuinely unreachable button still fails the poll), and `mouse.click()` is
     * the same trusted-input primitive `locator.click()` ends in. The pointer
     * only ever travels between two points inside the same card, so the hover it
     * depends on cannot drop in between.
     */
    async clickBlockTool(block: Locator, testid: string): Promise<void> {
        const tool = block.locator(`[data-testid="${testid}"]`);
        await tool.evaluate((el) => el.scrollIntoView({ block: 'center' }));
        await block.hover();

        const point = { x: 0, y: 0 };
        await expect(async () => {
            const hit = await tool.evaluate((el) => {
                const rect = el.getBoundingClientRect();
                const x = rect.left + rect.width / 2;
                const y = rect.top + rect.height / 2;
                return { x, y, onTop: el.contains(document.elementFromPoint(x, y)) };
            });
            expect(hit.onTop).toBe(true);
            point.x = hit.x;
            point.y = hit.y;
        }).toPass({ timeout: 5_000 });

        await this.page.mouse.click(point.x, point.y);
    }

    /**
     * Removes a locked `raw` fragment via its hover toolbar × (`eb-tool-remove`).
     * No confirm — a locked fragment "retypes nothing" and the drop is undoable
     * (see removeFragment() in email-builder.ts).
     */
    async removeLockedFragment(fragment: Locator): Promise<void> {
        await this.clickBlockTool(fragment, 'eb-tool-remove');
    }

    // ── "Edit HTML" (locked raw block source editor) ─────────────────────────

    /** A locked raw block's "Edit HTML" tool (`eb-tool-editsource`), for presence assertions. */
    editSourceTool(block: Locator): Locator {
        return block.locator('[data-testid="eb-tool-editsource"]');
    }

    /** Opens the source editor on a locked raw block by POINTER, and waits for the textarea. */
    async openSourceEditor(block: Locator): Promise<void> {
        await this.clickBlockTool(block, 'eb-tool-editsource');
        await expect(this.sourceModal).toBeVisible();
        await expect(this.sourceTextarea).toBeVisible();
    }

    /**
     * Opens the source editor by KEYBOARD — focus the tool, press Enter.
     *
     * Not a convenience: it is a materially different path. The hover toolbars
     * stay tab-focusable (`.eb-tools` hides with opacity, not `display`), so a
     * keyboard user reaches this button with NO mousedown — which means
     * `wireGlobalDismiss`'s mousedown auto-commit never fires and only
     * `openSourceEditor()`'s own `if (editState) commitInlineEdit()` guard can
     * save an in-progress inline edit from the Done re-render.
     */
    async openSourceEditorWithKeyboard(block: Locator): Promise<void> {
        await this.editSourceTool(block).focus();
        await this.page.keyboard.press('Enter');
        await expect(this.sourceModal).toBeVisible();
        await expect(this.sourceTextarea).toBeVisible();
    }

    /** The source currently shown in the editor (only meaningful while it is open). */
    async sourceValue(): Promise<string> {
        return this.sourceTextarea.inputValue();
    }

    /** Replaces the whole source with `value`. Does NOT apply it — call `applySourceEdit()`. */
    async setSource(value: string): Promise<void> {
        await this.sourceTextarea.fill(value);
    }

    /** Applies the edit (Done) and waits for the overlay to close. */
    async applySourceEdit(): Promise<void> {
        await this.sourceDone.click();
        await expect(this.sourceModal).toBeHidden();
    }

    /**
     * Applies the edit by KEYBOARD (focus Done, press Enter).
     *
     * Same reason `openSourceEditorWithKeyboard` exists, and it has to pair with
     * it: clicking Done with the mouse fires a mousedown, which
     * `wireGlobalDismiss` turns into a commit of any live inline edit — so a
     * mouse Done would paper over exactly the stranding this path is meant to
     * expose. Keyboard-open + keyboard-Done is the only flow with no mousedown
     * anywhere, where the shell's own commit-first guard is load-bearing.
     */
    async applySourceEditWithKeyboard(): Promise<void> {
        await this.sourceDone.focus();
        await this.page.keyboard.press('Enter');
        await expect(this.sourceModal).toBeHidden();
    }

    /** Dismisses the editor without applying anything (Cancel). */
    async cancelSourceEdit(): Promise<void> {
        await this.sourceCancel.click();
        await expect(this.sourceModal).toBeHidden();
    }

    // ── "Checks" (pre-send lint panel) ───────────────────────────────────────

    /** Every row currently painted in the panel, in rule order. */
    checkRows(): Locator {
        return this.root.locator('[data-testid="email-check-row"]');
    }

    /**
     * One row addressed by its STABLE rule id — `image-alt`, `variables`,
     * `variable:<code>` (one per unknown variable), `subject`, `size`, `links`.
     * Its `data-level` is the verdict; asserting on that rather than on any
     * `.eb-*` class is the whole reason the shell stamps it.
     */
    checkRow(id: string): Locator {
        return this.root.locator(`[data-testid="email-check-row"][data-check-id="${id}"]`);
    }

    /** Opens the Checks panel via its topbar button and waits for it. */
    async openChecks(): Promise<void> {
        await this.checksButton.click();
        await expect(this.checksModal).toBeVisible();
    }

    /** Dismisses the panel via its × and waits for it to go. */
    async closeChecks(): Promise<void> {
        await this.checksModal.locator('[data-eb-checks-close].eb-checks__x').click();
        await expect(this.checksModal).toBeHidden();
    }

    // ── Subject ──────────────────────────────────────────────────────────────

    /** Sets the Subject field's value (fires a real `input` event, marking the doc dirty — see `wireSubjectField()` in email-builder.ts). Does not save. */
    async setSubject(value: string): Promise<void> {
        await this.subjectInput.fill(value);
    }

    // ── Save / dirty ─────────────────────────────────────────────────────────

    async save(): Promise<void> {
        await this.saveButton.click();
    }

    /** Clicks Save and waits for the dirty indicator to clear (the shell's only success signal — see `showSaveError` for the failure path). */
    async saveAndWaitClean(): Promise<void> {
        await this.save();
        // Thirty seconds, not ten. This waits for a SAVE ROUND TRIP to complete and the
        // document to go clean, and under parallel workers on one PHP-FPM an email template
        // save exceeds ten seconds often enough that three tests failed here on the first
        // loaded run — always at this line, never at the round-trip assertions after it.
        // Waiting longer for a condition does not weaken the oracle: it is still "the save
        // finished", with a bound that reflects what the install actually does.
        await expect(this.dirtyIndicator).toBeHidden({ timeout: 30_000 });
    }

    async isDirty(): Promise<boolean> {
        return await this.dirtyIndicator.isVisible();
    }

    // ── Undo / redo ────────────────────────────────────────────────────────────

    /** Undo via the toolbar button. */
    async undo(): Promise<void> {
        await this.undoButton.click();
    }

    /** Redo via the toolbar button. */
    async redo(): Promise<void> {
        await this.redoButton.click();
    }

    /** Undo via the keyboard (Ctrl+Z). Suppressed by the shell inside a field / open inline edit. */
    async undoWithKeyboard(): Promise<void> {
        await this.page.keyboard.press('Control+z');
    }

    /** Redo via the keyboard (Ctrl+Shift+Z). */
    async redoWithKeyboard(): Promise<void> {
        await this.page.keyboard.press('Control+Shift+z');
    }

    // ── "Templates" starter gallery ─────────────────────────────────────────

    /** All starter cards in the gallery grid, in emitted order. */
    starterCards(): Locator {
        return this.startersGrid.locator('[data-testid="email-starters-card"]');
    }

    /** A single starter card addressed by its `code` (the starter's `data-code`). */
    starterCard(code: string): Locator {
        return this.startersGrid.locator(`[data-testid="email-starters-card"][data-code="${code}"]`);
    }

    /** Opens the gallery via the topbar button and waits for the overlay to be visible. */
    async openStarters(): Promise<void> {
        await this.startersButton.click();
        await expect(this.startersModal).toBeVisible();
    }

    /**
     * Applies a starter by `code`. On a non-empty canvas the shell shows the
     * inline replace-confirm strip first; pass `confirm: true` (the default) to
     * click through it. On an empty canvas the apply is immediate and the confirm
     * never appears, so the confirm click is skipped when it isn't shown.
     */
    async applyStarter(code: string, opts: { confirm?: boolean } = {}): Promise<void> {
        const confirm = opts.confirm ?? true;
        await this.starterCard(code).click();
        if (confirm && (await this.startersConfirm.isVisible())) {
            await this.startersConfirmApply.click();
        }
        // Applying closes the gallery (see performStarterApply() in the shell).
        await expect(this.startersModal).toBeHidden();
    }

    // ── Universality (Luma-independence) ────────────────────────────────────

    /**
     * Whether the module's own stylesheet (`email-builder.css`, declared as a
     * MODULE asset — `<css src="Nebula_EmailTemplateEditor::css/email-builder.css"/>`
     * in the layout XML, never a `<Theme>::…` override) is actually loaded and
     * parsed, by scanning the live CSSOM (`document.styleSheets`) for a rule
     * whose selector mentions `.nebula-eb` — the namespace every rule in that
     * file lives under (see the stylesheet's own header comment).
     *
     * Deliberately NOT a `<link href*="…">` substring check: this install has
     * `dev/css/merge_css_files` enabled, so every `<css src>` the layout
     * declares (this one included) is bundled into one hashed
     * `_cache/merged/<hash>.css` file with no standalone
     * `email-builder.css` link at all — a path-based check would be a false
     * negative here even though the module CSS is correctly loaded and
     * applied (confirmed empirically: this is exactly what broke the first
     * version of this check). Reading the parsed CSSOM instead is agnostic to
     * whether Magento served it merged or standalone.
     */
    async moduleCssLoaded(): Promise<boolean> {
        return this.page.evaluate(() => {
            for (const sheet of Array.from(document.styleSheets)) {
                let rules: CSSRuleList;
                try {
                    rules = sheet.cssRules;
                } catch {
                    continue; // a cross-origin sheet we can't introspect — not this one
                }
                for (const rule of Array.from(rules)) {
                    if (rule instanceof CSSStyleRule && rule.selectorText?.includes('.nebula-eb')) {
                        return true;
                    }
                }
            }
            return false;
        });
    }

    /** The root's computed background — a token defined only on `.nebula-eb` (see email-builder.css), so a non-default value proves the module's own CSS is in effect regardless of the active admin theme. */
    async computedBackground(): Promise<string> {
        return this.root.evaluate((el) => getComputedStyle(el).backgroundColor);
    }

    /**
     * Whether the sticky toolbar's `top` resolves to the module's own `--eb-pagebar-h`.
     *
     * A signal that the module's OWN stylesheet applied, and one no admin theme can supply:
     * `.eb-toolbar { top: var(--eb-pagebar-h) }`, and `--eb-pagebar-h` is declared by
     * email-builder.css and by nothing else in the estate. This replaced an assertion on
     * the builder's canvas colour, which stopped being module-owned on 2026-08-25 when the
     * chrome moved onto Nebula's tokens.
     *
     * It compares the two values rather than asserting a number. A hardcoded `62px` is the
     * same brittleness as the hardcoded colour it replaced — and it was already wrong: the
     * used value measured 75px, because the declared 62px is a floor the bar's real content
     * height exceeds. What matters is that the variable reached the property, not what it
     * happens to compute to on one install.
     */
    async stickyOffsetMatchesModuleVar(): Promise<{ top: string; declared: string; matches: boolean }> {
        return this.page.locator('.nebula-eb .eb-toolbar').evaluate((el) => {
            const top = getComputedStyle(el).top;
            const declared = getComputedStyle(el).getPropertyValue('--eb-pagebar-h').trim();
            return { top, declared, matches: top !== 'auto' && parseFloat(top) >= parseFloat(declared) };
        });
    }

    /** The admin page background the builder's canvas is supposed to match. */
    async adminPageBackground(): Promise<string> {
        return this.page.evaluate(() => {
            const main = document.querySelector('.nebula-main') ?? document.body;
            return getComputedStyle(main).backgroundColor;
        });
    }
}
