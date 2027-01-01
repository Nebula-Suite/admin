import { test as base, expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';
import { NebulaEmailBuilderPage } from '../pages/NebulaEmailBuilderPage';
import { adminUrl } from '../support/env';

/**
 * End-to-end acceptance suite for the Nebula email BLOCK BUILDER
 * (`Nebula_EmailTemplateEditor`, route `nebulaemail/builder/index`).
 *
 * Proves the full round-trip the builder exists for: build blocks in the
 * shell -> insert a variable via the picker -> Save -> the change is both
 * (a) reflected back in the shell on reload (the JSON document persisted in
 * `nebula_email_document`) and (b) compiled into the LIVE
 * `email_template.template_text` row the stock Magento send path reads
 * (DocumentSaver compiles before it persists anything — see
 * Model/Document/DocumentSaver.php), plus a Luma-universality check
 * (module-scoped assets, not a theme path).
 *
 * `beforeEach` skips every test until the module/route exists, mirroring
 * email-editor.spec.ts's install-gated `beforeEach`. Run single-worker on
 * the shared dev box: `npx playwright test email-builder.spec.ts --workers=1`.
 */
const test = base.extend<{ builder: NebulaEmailBuilderPage }>({
    builder: async ({ page }, use) => {
        await use(new NebulaEmailBuilderPage(page));
    },
});

/**
 * Creates a real `email_template` row via the classic editor's save endpoint
 * (`nebulaemail/template/save`, mode=template — the SAME endpoint
 * email-editor.spec.ts's own `createTemplate` helper posts to; the builder
 * has no "create a template" flow of its own, it only edits an existing
 * row's document/text — see Block/Adminhtml/Builder.php's doc comment).
 * Needed because DocumentSaver::persist() throws unless `templateId`
 * resolves to a real row (see DocumentSaver.php). Returns the new id.
 */
async function createEmailTemplate(
    page: Page,
    formKey: string,
    fields: { code: string; subject: string; text: string; origTemplateCode?: string },
): Promise<number> {
    const response = await page.request.post(
        `${adminUrl('nebulaemail/template/save')}?form_key=${encodeURIComponent(formKey)}`,
        {
            // FIXTURE, so it gets a generous bound. `use.actionTimeout` is 15s and governs
            // `page.request.*` as well as UI actions, which is right for an assertion and wrong
            // here: this call creates the record the test is about, and under five workers on one
            // PHP-FPM a template save exceeds 15s often enough to have failed three tests on the
            // first loaded run after the timeout was introduced. A slow save is not a defect this
            // suite is chasing; a fixture that gives up is just a red with nothing behind it.
            // Same reasoning the teardown helpers in admin-real-submit already use.
            timeout: 60_000,
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            data: {
                mode: 'template',
                templateId: null,
                code: fields.code,
                subject: fields.subject,
                text: fields.text,
                styles: '',
                // The Template/Save controller whitelists `origTemplateCode`
                // (Controller/Adminhtml/Template/Save.php::applyWhitelistedFields),
                // so a fixture can stamp the orig code the builder resolves an
                // entity type from — used by the @vars-driven variables test to
                // create a real `order` template without a starter re-patch.
                ...(fields.origTemplateCode !== undefined
                    ? { origTemplateCode: fields.origTemplateCode }
                    : {}),
                form_key: formKey,
            },
        },
    );
    const json = (await response.json()) as { success: boolean; templateId: number; message?: string };
    expect(json.success, json.message ?? 'creating the pw-* fixture template failed').toBe(true);
    return json.templateId;
}

/** Cleans up a template created by `createEmailTemplate` (mirrors email-editor.spec.ts's `editor.delete()` cleanup). */
async function deleteEmailTemplate(page: Page, formKey: string, templateId: number): Promise<void> {
    await page.request.post(`${adminUrl('nebulaemail/template/delete')}?form_key=${encodeURIComponent(formKey)}`, {
        // Teardown. Generous for the same reason as the create above, and more so: a cleanup that
        // times out leaves a row in the install, which is the one thing this suite forbids.
        timeout: 60_000,
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        data: { templateId, form_key: formKey },
    });
}

/*
 * The overlays' open state is asserted by VISIBILITY now, not by a class.
 *
 * There used to be `const ON = /(^|\s)on(\s|$)/` here and 33 assertions against it. The
 * palette, edit bar, link editor and variable picker became `popover="manual"` and the
 * inspector became a <dialog> on 2026-08-25, so none of them carries an `.on` class any
 * more — a closed one is `display: none` from the UA rule and an open one is in the top
 * layer. Every one of those 33 assertions failed, and the features they cover all worked:
 * the suite was testing the mechanism rather than the behaviour.
 *
 * `toBeVisible()` is the better assertion regardless of mechanism. It is what the tests
 * meant, it survives the next change of primitive, and it is the check that would catch an
 * overlay which is open but not actually on screen — the failure mode a class name cannot
 * see at all.
 */

/**
 * The shared "add a Button with a variable href + a Text block with an
 * inline variable" sequence both the round-trip and compiled-output tests
 * exercise, against whichever template id `builder` is currently open on.
 * Factored out because DB fixture setup (create/delete a pw-* template) must
 * stay per-test for isolation, so the two tests can't just share one save.
 */
async function insertButtonAndVariableText(builder: NebulaEmailBuilderPage): Promise<void> {
    // Button is a fields element (no `inline`): insertAt() auto-opens the inspector.
    await builder.insert('button');
    await expect(builder.inspector).toBeVisible();
    await builder.setFieldViaVariablePicker('href', 'customer.email');
    await expect(builder.inspectorField('href')).toHaveValue('{{var customer.email}}');
    await builder.closeInspector();

    // Text is an inline element: insertAt() auto-opens inline rich-text edit.
    await builder.insert('text');
    await expect(builder.editbar).toBeVisible();
    await builder.insertVariableInText('customer.name');
    await builder.commitTextEdit();
}

/**
 * How many REAL store views this install has, admin excluded.
 *
 * Read from the builder's own store-view control rather than from the database, because a test
 * can only skip on what the page offers it. `email-design.spec.ts:50` counts the same way.
 */
async function storeViewCount(page: Page): Promise<number> {
    const select = page.getByRole('combobox', { name: /store view/i }).first();
    if ((await select.count()) === 0) return 1;
    return select.locator('option').count();
}

// A test can end while a routed request is still in flight, which would fail it.
test.afterEach(async ({ page }) => {
    await page.unrouteAll({ behavior: 'ignoreErrors' });
});

test.describe('Nebula email block builder', () => {
    test.beforeEach(async ({ builder }) => {
        await builder.goto();
        test.skip(
            !(await builder.isInstalled()),
            'Nebula_EmailTemplateEditor builder not installed yet — acceptance spec pending module build.',
        );
    });

    test.describe('shell', () => {
        test('loads the default document: ready; content renders, but header/footer are hidden on the canvas (kept in the document)', async ({
            builder,
        }) => {
            await expect(builder.root).toHaveAttribute('data-nebula-eb-ready', '1');

            // The canvas renders the editable CONTENT blocks (the starter
            // document has two text blocks between the header and footer).
            expect(await builder.blocks().count()).toBeGreaterThanOrEqual(1);

            // header/footer are NO LONGER canvas blocks: the real header/footer
            // render in the RIGHT preview pane, so the left editing canvas skips
            // them (renderStack() in email-builder.ts). Neither appears in the
            // stack…
            await expect(builder.blocksByType('header')).toHaveCount(0);
            await expect(builder.blocksByType('footer')).toHaveCount(0);

            // …but they are NOT deleted — they stay in the in-memory document
            // (and so still compile their
            // {{template config_path="design/email/*_template"}} includes into
            // the sent email, proven end-to-end by the "header/footer kept in
            // the compiled email" regression test below). Hidden, not removed.
            const docBlocks = (await builder.readConfig()).document.blocks;
            expect(docBlocks.some((b) => b.type === 'header')).toBe(true);
            expect(docBlocks.some((b) => b.type === 'footer')).toBe(true);
        });
    });

    test.describe('subject field', () => {
        test('shows the current subject, edits mark the doc dirty, and Save persists it to email_template.template_subject', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const originalSubject = `PW subject original ${Date.now()}`;
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-subject-${Date.now()}`,
                subject: originalSubject,
                text: '<p>seed</p>',
            });

            await builder.goto(templateId);

            // The field seeds from the template's current (RAW) stored subject —
            // see Builder.php::getRawTemplateSubject() / config.subject.
            await expect(builder.subjectInput).toHaveValue(originalSubject);
            expect(await builder.isDirty()).toBe(false);

            // Editing it marks the document dirty exactly like a block edit does
            // (wireSubjectField() in email-builder.ts) — the Save button lights up.
            const editedSubject = 'Edited subject {{var customer.name}}';
            await builder.setSubject(editedSubject);
            expect(await builder.isDirty()).toBe(true);
            await expect(builder.saveButton).toHaveClass(/is-dirty/);

            await builder.saveAndWaitClean();

            // Reload the shell from the DB: the persisted document round-trips
            // the new subject (a real round-trip, not just an in-memory check).
            await builder.goto(templateId);
            await expect(builder.subjectInput).toHaveValue(editedSubject);
            expect(await builder.isDirty()).toBe(false);

            // The classic admin edit page reads the SAME live `email_template`
            // row DocumentSaver::persist() writes `template_subject` onto (the
            // stock `Magento\Email\Model\ResourceModel\Template::save()` path —
            // see DocumentSaver.php) — proof the subject compiled into the real
            // row, not just the builder's own JSON document. Its raw directive
            // (`{{var customer.name}}`) is stored verbatim, never processed —
            // see Builder.php::getRawTemplateSubject()'s own rationale. Read via
            // the auto-retrying toHaveValue() matcher, not a one-shot
            // inputValue() — Nebula's Alpine field wrapper hydrates its
            // x-model value from x-data after load, not guaranteed done at
            // domcontentloaded (mirrors the `#nebula-field-template_text`
            // convention already used throughout this file's other tests).
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateSubject = page.locator('#nebula-field-template_subject');
            await expect(templateSubject).toHaveValue(editedSubject);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('inline format toolbar', () => {
        test('the format toolbar sits above the text being edited, never covering it', async ({ builder }) => {
            // Insert a text block: `insert()` auto-opens inline rich-text editing
            // on the new block (the same startInlineEdit path a hover-Edit uses,
            // but without the flaky hover-target the eb-insert zone intercepts),
            // showing the floating B / I / link toolbar (#ebEditbar).
            await builder.insert('text');
            await expect(builder.editbar).toBeVisible();

            const bar = await builder.editbar.boundingBox();
            const region = await builder.activeEditRegion().boundingBox();
            expect(bar, 'editbar has a box while editing').not.toBeNull();
            expect(region, 'editing region has a box').not.toBeNull();

            // The bar must sit fully ABOVE the editable text — its bottom edge at
            // or above the region's top. A freshly appended block has room above
            // it, so the "no room, flip below" fallback must not fire. Regression
            // guard for the display:none / offsetHeight=0 bug that measured a
            // 0-height bar and dropped it right onto the text.
            expect(bar!.y + bar!.height).toBeLessThanOrEqual(region!.y + 1);
        });
    });

    test.describe('round-trip (build -> save -> reload persists)', () => {
        test('a Button with a variable href and a Text block with an inline variable survive a reload', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-roundtrip-${Date.now()}`,
                subject: 'PW block builder round-trip',
                text: '<p>seed</p>',
            });

            // Freshly created template has no nebula_email_document row yet, so
            // Builder.php falls back to the default starter document (4 blocks:
            // header/text/text/footer) — see Block/Adminhtml/Builder::loadDocument().
            await builder.goto(templateId);
            const before = await builder.stackDocument();

            await insertButtonAndVariableText(builder);

            expect(await builder.isDirty()).toBe(true);
            await builder.saveAndWaitClean();

            // Reload from the DB — a fresh page load re-fetches the persisted
            // document (not just an in-memory check), so this is a REAL round-trip.
            await builder.goto(templateId);
            const after = await builder.stackDocument();

            expect(after.length).toBe(before.length + 2);
            expect(after.some((b) => b.type === 'button')).toBe(true);
            expect(after.filter((b) => b.type === 'text').length).toBeGreaterThan(
                before.filter((b) => b.type === 'text').length,
            );

            const buttonIndex = after.findIndex((b) => b.type === 'button');
            await expect(builder.blockPaper(buttonIndex).locator('a')).toHaveAttribute('href', '{{var customer.email}}');

            const lastTextIndex = after.map((b) => b.type).lastIndexOf('text');
            await expect(builder.blockPaper(lastTextIndex)).toContainText('{{var customer.name}}');

            // A fresh reload with nothing edited must not be dirty.
            expect(await builder.isDirty()).toBe(false);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('compiled output (the real send path)', () => {
        test('the saved directives land in the live email_template.template_text row', async ({ builder, page }) => {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-compiled-${Date.now()}`,
                subject: 'PW block builder compiled output',
                text: '<p>seed</p>',
            });

            await builder.goto(templateId);
            await insertButtonAndVariableText(builder);
            await builder.saveAndWaitClean();

            // DocumentSaver compiles the document into `email_template.template_text`
            // BEFORE persisting anything (compile-first — see DocumentSaver.php's
            // own doc comment), so the stock send path — which reads template_text,
            // never the JSON document — sees these directives. Verified here via the
            // STOCK admin edit page rather than a DB driver: route
            // `admin/email_template/edit/id/<n>/` (Magento_Email's own Edit
            // controller — routed under the core `adminhtml` route, whose
            // `frontName` is literally "admin", hence the doubled `admin/admin/`
            // segment on top of this install's own `/admin` base path). Its
            // `template_text` field is a plain 'textarea' field type, not the
            // WYSIWYG 'editor' type (confirmed by reading
            // Magento\Email\Block\Adminhtml\Template\Edit\Form::_prepareForm()),
            // so its value is never mangled by TinyMCE — BUT the Nebula admin
            // theme reskins every backend form field through its own Alpine
            // wrapper (Nebula_Form), which renders the real `<textarea>`
            // as `#nebula-field-template_text`, not the stock `#template_text`
            // (confirmed by inspecting the live page's HTML — the stock name
            // becomes the Nebula field's key, not its DOM id). That textarea
            // carries no server-rendered value of its own — Alpine's `x-model`
            // hydration populates it from the `x-data` config blob after the
            // page loads, which is not guaranteed done at `domcontentloaded` —
            // so this reads it through the auto-retrying `toHaveValue()`
            // matcher (matching the convention already used at
            // email-editor.spec.ts:344 and at this file's own
            // `toHaveAttribute()` checks above), never a one-shot
            // `inputValue()` + non-retrying assertion, which would be a latent
            // race under slower/CI timing.
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{var customer\.email\}\}/);
            await expect(templateText).toHaveValue(/\{\{var customer\.name\}\}/);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('auto-import (core template -> locked raw block on first open)', () => {
        test('auto-import: opening a core template shows it as a locked Original-template block and round-trips', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const coreMarker = 'pw-core-marker';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-autoimport-${Date.now()}`,
                subject: 'PW block builder auto-import',
                text: `<div class="${coreMarker}">Hello {{var customer.name}}</div>`,
            });

            // First open: no nebula_email_document row exists yet for this
            // template, so Block\Adminhtml\Builder's DocumentBootstrapper
            // auto-imports the live template_text as a single locked `raw`
            // block (see Model/Document/DocumentBootstrapper.php) — the real
            // email, ready to add Nebula blocks around.
            await builder.goto(templateId);

            await expect(builder.blocks()).toHaveCount(1);
            const rawBlock = builder.block(0);
            await expect(rawBlock).toHaveAttribute('data-el', 'raw');
            await expect(rawBlock).toHaveAttribute('data-kind', 'system');
            // The raw block's chrome must show the locked "Original
            // template" placeholder card (systemPlaceholder() in
            // email-builder.ts) — never the raw `{{ }}` directive HTML
            // dumped as text.
            await expect(builder.blockPaper(0)).not.toContainText('{{');

            // Add an editable block AFTER the locked core, with
            // recognizable content, then Save. `insert()` with no zone
            // targets the last insert zone — with a single existing block
            // that is the zone right after it — and auto-opens inline
            // rich-text edit for a `text` element (see `insertAt()` in the
            // shell).
            const addedMarker = 'pw-added-block-content';
            await builder.insert('text');
            await expect(builder.editbar).toBeVisible();
            await builder.fillActiveEditRegion(addedMarker);
            await builder.commitTextEdit();

            expect(await builder.isDirty()).toBe(true);
            await builder.saveAndWaitClean();

            // Reload from the DB: the persisted document now holds the raw
            // block PLUS the added one, raw still first.
            await builder.goto(templateId);
            const after = await builder.stackDocument();
            expect(after.length).toBe(2);
            expect(after[0].type).toBe('raw');
            expect(after[0].kind).toBe('system');
            expect(after[1].type).toBe('text');

            // The compiled `email_template.template_text` (the real send
            // path — see the "compiled output" test above for the
            // field/route rationale) must still contain the ORIGINAL core
            // markup byte-for-byte AND the added block's content: the
            // transactional core survived the round-trip untouched, and the
            // new block was appended around it rather than rewriting it.
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(new RegExp(coreMarker));
            await expect(templateText).toHaveValue(/\{\{var customer\.name\}\}/);
            await expect(templateText).toHaveValue(new RegExp(addedMarker));

            // Cleanup: the `email_template` row. The `nebula_email_document`
            // row this test's Save left behind has no delete endpoint yet
            // (cascade-delete on template delete is explicitly out of scope
            // — see the core-import design doc's "Out of scope" section); it
            // is a harmless orphan row, same as every other test in this
            // file that Saves.
            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('compiled-HTML view (the Visual / HTML switch)', () => {
        test('switching to HTML reveals the compiled {{ }} template; switching back restores the canvas', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const marker = 'pw-vh-marker';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-viewhtml-${Date.now()}`,
                subject: 'PW block builder view-html',
                text: `<div class="${marker}">Hi {{var customer.name}}</div>`,
            });

            // First open auto-imports the live template_text as one locked `raw`
            // block, which compiles verbatim — so the compiled output is exactly
            // this markup, a deterministic fixture to assert the view against.
            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1);

            const codeView = page.getByTestId('email-html-view');
            const code = page.getByTestId('email-html-code');

            // Default is Visual mode: block canvas visible, HTML view hidden.
            await expect(codeView).toBeHidden();
            await expect(builder.stack).toBeVisible();

            // Flip the switch to HTML: the canvas gives way to the compiled view.
            await page.getByTestId('email-mode-html').click();
            await expect(codeView).toBeVisible();
            await expect(builder.stack).toBeHidden();

            // It shows the COMPILED {{ }} form the blocks produce — the same thing
            // DocumentCompiler writes into email_template.template_text (see the
            // "compiled output" test above) — so a merchant can see the template
            // "insides". The raw block reproduces its source byte-for-byte, so both
            // the original markup and the directive appear intact.
            await expect(code).toContainText(marker);
            await expect(code).toContainText('{{var customer.name}}');

            // Read-only: rendered as literal text inside <pre><code>, not an input,
            // so directives are shown, never executed as HTML.
            expect(await code.evaluate((el) => el.tagName.toLowerCase())).toBe('code');

            // Flip back to Visual: the canvas returns, the HTML view hides, and
            // merely viewing never marked the doc dirty.
            await page.getByTestId('email-mode-visual').click();
            await expect(codeView).toBeHidden();
            await expect(builder.stack).toBeVisible();
            expect(await builder.isDirty()).toBe(false);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('image element (Nebula media editor integration)', () => {
        test('the image inspector offers Choose / Edit media controls, not just a URL field', async ({ builder, page }) => {
            // Image is a fields element, so insert() auto-opens the inspector.
            await builder.insert('image');
            await expect(builder.inspector).toBeVisible();

            // The src field is wired to the existing Nebula media tooling: a
            // "Choose" button (opens the media browser, window.NebulaMedia) and an
            // "Edit" button (opens the image editor, window.NebulaImageEditor) sit
            // beside the URL input — so images come from the media library/editor,
            // not a hand-typed URL.
            await expect(builder.inspector.locator('[data-testid="eb-field-media-choose"]')).toBeVisible();
            await expect(builder.inspector.locator('[data-testid="eb-field-media-edit"]')).toBeVisible();

            // ...and the media browser is genuinely reachable on the builder page
            // (the Nebula media picker modal is injected admin-wide via
            // Nebula_Media's default.xml), so Choose is a real integration,
            // not a dead button. Polled because the picker registers the global
            // when its Alpine component initialises.
            await expect
                .poll(
                    () =>
                        page.evaluate(
                            () =>
                                typeof (window as unknown as { NebulaMedia?: { open?: unknown } }).NebulaMedia
                                    ?.open === 'function',
                        ),
                    { message: 'window.NebulaMedia should be available on the builder page' },
                )
                .toBe(true);
        });
    });

    test.describe('grid integration (Open in builder)', () => {
        test('the Email Templates grid links each template into the builder in one click', async ({ builder, page }) => {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-gridopen-${Date.now()}`,
                subject: 'PW grid open-in-builder',
                text: '<p>seed</p>',
            });

            // The stock Email Templates grid (admin/email_template) is rendered as
            // a NebulaGrid; the Nebula email module adds an "Open in builder" row
            // action beside "Edit" (view/adminhtml/grid/email_template_listing.json).
            // The grid sorts by template_id desc, so this just-created row is on
            // page 1.
            await page.goto(adminUrl('admin/email_template'), { waitUntil: 'domcontentloaded' });

            // Match on the id-bearing href (trailing slash pins the exact id, so
            // template 12's link can't match template 123). NebulaGrid renders BOTH
            // a table and a responsive cards view, so the action exists twice in the
            // DOM — :visible selects the one shown at this viewport (the table).
            const openLink = page.locator(`a[href*="nebulaemail/builder/index/id/${templateId}/"]:visible`);
            await expect(openLink).toBeVisible();
            await expect(openLink).toHaveText(/open in builder/i);

            // Following it opens the builder ON THIS template (auto-importing its
            // text) — a real one-click path from the list into the builder, the
            // "pick a template to open" entry point that was missing.
            await openLink.click();
            await expect(builder.root).toHaveAttribute('data-nebula-eb-ready', '1');
            expect((await builder.readConfig()).templateId).toBe(templateId);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('universality (Luma-independence)', () => {
        test('the builder ships its own module-scoped CSS, not a theme stylesheet', async ({ builder, page }) => {
            // No colour-scheme pinning any more. This used to call
            // emulateMedia({ colorScheme: 'light' }) because the module defined its own
            // light/dark token sets and switched them on `prefers-color-scheme`. It no
            // longer does either: the chrome reads Nebula's tokens and follows the admin's
            // own `.dark` switch, so the OS preference is not what decides this.

            // Proof #1: the layout XML declares
            // `<css src="Nebula_EmailTemplateEditor::css/email-builder.css"/>` — a
            // MODULE asset, not `<Theme>::...` (see
            // view/adminhtml/layout/nebulaemail_builder_index.xml). The naive
            // check would be "the resolved <link href> contains the module
            // name" — but THIS install has `dev/css/merge_css_files` enabled,
            // so every `<css src>` the layout declares (this one included) is
            // bundled into one hashed `_cache/merged/<hash>.css` file with no
            // standalone `email-builder.css` link at all (confirmed by curling
            // the live page). A path-based check is therefore a false negative
            // here even on a correctly-working install, so this reads the
            // parsed CSSOM instead (`moduleCssLoaded()`), which proves the
            // module's own `.nebula-eb`-namespaced rules loaded and parsed
            // regardless of whether Magento served them merged or standalone —
            // true on ANY admin theme (stock Luma/backend or Nebula alike),
            // since the module ships and registers this CSS itself.
            expect(await builder.moduleCssLoaded()).toBe(true);

            // Proof #2, independent signal: a property the module's stylesheet OWNS is
            // actually applied, not merely present somewhere in the cascade.
            //
            // This used to assert the canvas colour — `rgb(236, 238, 246)`, the module's
            // private `--canvas: #eceef6`. That value is gone on purpose: the builder's
            // surfaces are Nebula's tokens now, so asserting a hard colour here would be
            // asserting the very thing that was deliberately removed, and it would break
            // again the moment a merchant re-skins the admin.
            //
            // The sticky offset is the honest replacement. `.eb-toolbar { top:
            // var(--eb-pagebar-h) }`, and `--eb-pagebar-h` is declared by
            // email-builder.css and by nothing else in the estate, so the variable
            // reaching the property proves the module's own rules loaded and took effect
            // on ANY admin theme. Deliberately NOT a hardcoded px — that is the same
            // brittleness as the colour it replaces, and the used value is 75px against a
            // declared 62px floor anyway.
            const sticky = await builder.stickyOffsetMatchesModuleVar();
            expect(sticky.declared).not.toBe('');
            expect(sticky.matches).toBe(true);

            // Proof #3: and the chrome genuinely follows the admin rather than fighting
            // it. The canvas is the admin's page background — the same colour, not a
            // near-miss navy. This is the assertion the colour check above should have
            // been all along, and it holds under any skin.
            expect(await builder.computedBackground()).toBe(await builder.adminPageBackground());

            // And the builder is fully functional under this proof, not just
            // present: the palette (module JS + module CSS working together)
            // still opens and offers its elements.
            await builder.insert('divider');
            await expect(builder.blocksByType('divider')).toHaveCount(1);
        });
    });

    test.describe('decompose (Break into editable blocks)', () => {
        test('opening a native email offers Break; clicking it splits into blocks; Revert restores one raw block', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const HEADER = '{{template config_path="design/email/header_template"}}';
            const FOOTER = '{{template config_path="design/email/footer_template"}}';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-decompose-${Date.now()}`,
                subject: 'PW decompose',
                text: `${HEADER}\n<table><tr class="i"><td><p>{{trans "Hi %n" n=$c}}</p></td></tr><tr class="s"><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });
            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1); // auto-import: one raw block

            // An un-broken import offers NO insert zones — a block added around it
            // would render outside <body> and silently vanish — and the locked card
            // is the "Break to edit" call-to-action.
            await expect(page.getByTestId('eb-insert')).toHaveCount(0);
            await expect(page.getByTestId('nebula-eb-stack')).toContainText('Break into editable blocks');

            await page.getByTestId('email-decompose').click();
            // Once broken, the normal insert flow returns (zones around the blocks).
            expect(await page.getByTestId('eb-insert').count()).toBeGreaterThan(0);
            // Decompose yields header + text(copy) + raw(layout) + footer, but
            // the header/footer are HIDDEN from the canvas (kept in the document)
            // — so only the two editable blocks (text + raw) render.
            await expect(builder.blocks()).toHaveCount(2);
            await expect(builder.blocksByType('header')).toHaveCount(0);
            await expect(builder.blocksByType('footer')).toHaveCount(0);
            expect(await builder.stackDocument()).toEqual(
                expect.arrayContaining([expect.objectContaining({ type: 'text' })]),
            );

            await page.getByTestId('email-revert').click();
            await expect(builder.blocks()).toHaveCount(1);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });

        test('decomposed copy renders directive chips, never raw {{trans in the block chrome', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const HEADER = '{{template config_path="design/email/header_template"}}';
            const FOOTER = '{{template config_path="design/email/footer_template"}}';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-chips-${Date.now()}`,
                subject: 'PW chips',
                text: `${HEADER}\n<p>{{trans "Thank you %store" store=$s.frontend_name}}</p>\n${FOOTER}`,
            });
            await builder.goto(templateId);
            await page.getByTestId('email-decompose').click();

            // The decomposed copy block's `props.html` is `tokenizeEmailBody(...)`
            // output: the trans directive becomes a `.nebula-etok-trans` chip
            // (EMAIL_TOKEN_CLASS.trans in emailTokenModel.ts), never raw `{{trans`
            // text in the block chrome.
            const copy = builder.blocksByType('text').first();
            await expect(copy).toContainText('Thank you');
            await expect(copy).not.toContainText('{{trans');

            const chip = copy.locator('.nebula-etok-trans').first();
            await expect(chip).toBeVisible();
            // `.nebula-etok-trans` chip presence alone doesn't prove it's actually
            // STYLED — an unstyled `<span>` is just as ".toBeVisible()" as a
            // properly chipped one. Read the computed background back: the CSS
            // this task adds tints it with `--accent-soft`; a bare span has none.
            const bg = await chip.evaluate((el) => getComputedStyle(el).backgroundColor);
            expect(bg, 'trans chip should carry an accent-tinted background from email-builder.css').not.toBe(
                'rgba(0, 0, 0, 0)',
            );

            await deleteEmailTemplate(page, config.formKey, templateId);
        });

        test('reopen: a saved decomposed copy block re-tokenizes into chips on load, not raw {{trans text', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const HEADER = '{{template config_path="design/email/header_template"}}';
            const FOOTER = '{{template config_path="design/email/footer_template"}}';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-reopen-${Date.now()}`,
                subject: 'PW reopen chips',
                text: `${HEADER}\n<table><tr class="i"><td><p>{{trans "Thank you %store" store=$s.frontend_name}}</p></td></tr><tr class="s"><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await page.getByTestId('email-decompose').click();
            await builder.saveAndWaitClean();

            // RE-OPEN: a fresh page load re-fetches the persisted document. Save's
            // bake step (bakeUntouchedChipBlocks()/commitInlineEdit() in
            // email-builder.ts) compiled the copy block's chip markup back to raw
            // `{{ }}` source before it was ever persisted — so what's in the DB
            // right now is `{{trans ...}}` text, not chips. This proves the reopen
            // path re-tokenizes it, not that decompose merely left chips in memory.
            await builder.goto(templateId);

            const copy = builder.blocksByType('text').first();
            await expect(copy).toContainText('Thank you');
            // Re-tokenized on load (retokenizeCopyBlocksOnLoad() in
            // email-builder.ts's boot()): the chip is back, never literal
            // `{{trans` text leaking into the block chrome.
            await expect(copy).not.toContainText('{{trans');
            await expect(copy.locator('.nebula-etok-trans').first()).toBeVisible();

            // The sibling locked block (the {{layout}} row, untouched by this
            // change) round-tripped too — still shown as its locked placeholder,
            // never raw directive text.
            await expect(builder.blocksByType('raw').first()).not.toContainText('{{layout');

            await deleteEmailTemplate(page, config.formKey, templateId);
        });

        test('a locked block is a placeholder in the canvas; its real content renders in the preview pane', async ({ builder, page }) => {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-lockedprev-${Date.now()}`, subject: 'PW locked preview',
                text: '<table><tr><td>{{trans "Order total:"}} {{var order.increment_id}} {{var formattedBillingAddress|raw}}</td></tr></table>',
            });
            await builder.goto(templateId);
            // No Break here: this chrome-less body is one atomic locked table, so
            // decompose would hand back the identical single raw block — Break is
            // (correctly) not offered for it any more (see isBreakable in
            // email-builder.ts; clicking used to be a dirty no-op). The auto-
            // imported block IS the locked card this test is about.
            await expect(page.getByTestId('email-decompose')).toBeHidden();

            // Canvas: the locked `raw` block is a compact placeholder card — it
            // never dumps the raw `{{ }}` directive text (which would leak
            // directive syntax), and never the code editor's "Preview data"
            // real-record guidance wording (the builder has no such selector).
            const locked = builder.blocksByType('raw').first();
            await expect(locked.locator('.eb-syslock')).toBeVisible();
            await expect(locked).not.toContainText('{{');
            await expect(locked).not.toContainText('Preview data');

            // Right pane: the compiled email renders the PROCESSED content — the
            // trans directive resolved to its string, and no raw `{{ }}` directive
            // survives. (This fixture is a non-entity template, so `{{var
            // order.increment_id}}` has no sample value and resolves empty — the
            // point here is that processing happened, not any specific value.)
            const body = builder.previewBody().locator('body');
            await expect(body).toContainText('Order total:', { timeout: 15_000 });
            await expect(body).not.toContainText('{{var');
            await expect(body).not.toContainText('{{trans');

            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    // ── Break is offered only when it would actually unlock something ────────
    // `isBreakable()` (email-builder.ts) runs decomposeTemplate, which walks the
    // markup through the DOM — so a lone locked fragment can come back as the
    // SAME single raw block merely RE-SERIALIZED (browser-inserted `<tbody>`,
    // dropped inter-tag whitespace, normalized attribute quoting). Break must
    // stay hidden for those: clicking it reformatted the template, dirtied the
    // document and clobbered the Revert snapshot without unlocking anything.
    // The predicate is therefore "decompose yields >1 block, or its single block
    // changed TYPE" — so the lone PURE-COPY import (raw → editable text) must
    // still offer Break. Both halves are pinned here.
    //
    // Fixtures are torn down in afterEach (not only at the end of a passing
    // body) so a failed run never orphans a pw-* template into the grid.
    test.describe('Break gating: a decompose that only re-serializes is never offered', () => {
        const fixtures: Array<{ id: number; formKey: string }> = [];

        test.afterEach(async ({ page }) => {
            while (fixtures.length > 0) {
                const fixture = fixtures.pop()!;
                await deleteEmailTemplate(page, fixture.formKey, fixture.id);
            }
        });

        /** Creates a tracked pw-* template with `text` as its whole body and opens it in the builder. */
        async function openBody(
            page: Page,
            builder: NebulaEmailBuilderPage,
            code: string,
            text: string,
        ): Promise<void> {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `${code}-${Date.now()}`,
                subject: 'PW break gating',
                text,
            });
            fixtures.push({ id: templateId, formKey: config.formKey });
            await builder.goto(templateId);
        }

        test('a lone {{layout}} table import offers no Break and never advertises one on its card', async ({
            builder,
            page,
        }) => {
            // Decompose expands the lone wrapping <table> into one section per
            // row and re-wraps that row — handing back a single raw block with
            // the same content. Nothing to unlock, so: no Break.
            await openBody(
                page,
                builder,
                'pw-eb-nobreak-layout',
                '<table><tr><td>{{layout handle="sales_email_order_items"}}</td></tr></table>',
            );

            await expect(builder.blocks()).toHaveCount(1); // auto-import: one raw block
            await expect(page.getByTestId('email-decompose')).toBeHidden();

            // The card must never advertise a button that is not there (the
            // locked card's copy follows the same isBreakable predicate).
            await expect(page.getByTestId('nebula-eb-stack')).not.toContainText('Break into editable blocks');
            await expect(builder.blocksByType('raw').first().locator('.eb-syslock')).toBeVisible();
        });

        test('the same lone table with inter-tag whitespace — decompose reformats it — still offers no Break', async ({
            builder,
            page,
        }) => {
            // THE regression this pins: newlines between <table>/<tr>/</table>
            // live on the TABLE, not on the row decompose re-wraps, so the
            // re-serialized block differs from the source byte-for-byte while
            // being the same single locked raw block. Break used to be offered
            // here and clicking it only reformatted + dirtied the document.
            await openBody(
                page,
                builder,
                'pw-eb-nobreak-ws',
                '<table>\n<tr>\n<td>{{layout handle="sales_email_order_items"}}</td>\n</tr>\n</table>',
            );

            await expect(builder.blocks()).toHaveCount(1);
            await expect(page.getByTestId('email-decompose')).toBeHidden();
            await expect(page.getByTestId('nebula-eb-stack')).not.toContainText('Break into editable blocks');
        });

        test('a lone PURE-COPY fragment still offers Break, and taking it unlocks an editable text block', async ({
            builder,
            page,
        }) => {
            // The other half of the predicate: decompose turns this single raw
            // block into a single `text` block — a real TYPE change — so Break
            // stays on offer and actually unlocks the copy for editing.
            await openBody(page, builder, 'pw-eb-break-copy', '<div><p>{{trans "Hello there"}}</p></div>');

            await expect(builder.blocks()).toHaveCount(1);
            await expect(builder.blocksByType('raw')).toHaveCount(1);
            await expect(page.getByTestId('email-decompose')).toBeVisible();

            await page.getByTestId('email-decompose').click();

            await expect(builder.blocksByType('raw')).toHaveCount(0);
            const copy = builder.blocksByType('text').first();
            await expect(copy).toBeVisible();
            await expect(copy).toContainText('Hello there');
            await expect(copy).not.toContainText('{{trans');
        });

        test('a standalone HTML document offers no Break and says it sends unchanged', async ({ builder, page }) => {
            // decomposeTemplate bails on a chrome-less full document (its
            // doctype/<head>/<style> cannot survive the div-hosted DOM walk) and
            // hands back the identical raw block — so Break is hidden and the
            // locked card shows the keep-as-is message instead of the CTA.
            await openBody(
                page,
                builder,
                'pw-eb-nobreak-doc',
                '<!doctype html><html><body><table><tr><td><p>Complete document</p></td></tr></table></body></html>',
            );

            await expect(builder.blocks()).toHaveCount(1);
            await expect(page.getByTestId('email-decompose')).toBeHidden();

            const stack = page.getByTestId('nebula-eb-stack');
            await expect(stack).not.toContainText('Break into editable blocks');
            await expect(stack).toContainText('It renders and sends unchanged');
            // …and, since Break is hidden here, the card points at the one
            // affordance that CAN change it: the block's own Edit HTML tool.
            await expect(stack).toContainText('use Edit HTML to change it as source');
        });
    });

    test.describe('header/footer hidden on the canvas but kept in the compiled email', () => {
        test('decomposing a header+footer template hides them from the canvas, yet Save still compiles both includes', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const HEADER = '{{template config_path="design/email/header_template"}}';
            const FOOTER = '{{template config_path="design/email/footer_template"}}';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-hf-hidden-${Date.now()}`,
                subject: 'PW header/footer hidden-not-deleted',
                text: `${HEADER}\n<p>{{trans "Hello there"}}</p>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1); // auto-import: one raw block
            await page.getByTestId('email-decompose').click();

            // Decompose splits into header + copy + footer, but the header and
            // footer are HIDDEN from the editing canvas (renderStack() in
            // email-builder.ts skips them) — only the editable copy renders.
            await expect(builder.blocksByType('header')).toHaveCount(0);
            await expect(builder.blocksByType('footer')).toHaveCount(0);
            await expect(builder.blocksByType('text').first()).toBeVisible();

            // CRITICAL INVARIANT: they were only hidden from the CANVAS, never
            // removed from the document — so Save still compiles their
            // {{template config_path="design/email/*_template"}} includes into the
            // live email_template.template_text the stock send path reads
            // (DocumentSaver compiles the whole document, hidden blocks and all).
            await builder.saveAndWaitClean();

            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{template config_path="design\/email\/header_template"\}\}/);
            await expect(templateText).toHaveValue(/\{\{template config_path="design\/email\/footer_template"\}\}/);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('directive-safe editing of decomposed copy', () => {
        test('editing decomposed copy keeps directives intact and saves the new wording', async ({ builder, page }) => {
            const config = await builder.readConfig();
            const HEADER = '{{template config_path="design/email/header_template"}}';
            const FOOTER = '{{template config_path="design/email/footer_template"}}';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-editcopy-${Date.now()}`, subject: 'PW edit copy',
                text: `${HEADER}\n<table><tr><td><p>{{trans "Thank you for your order"}}</p></td></tr><tr><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });
            await builder.goto(templateId);
            await page.getByTestId('email-decompose').click();

            const copy = builder.blocksByType('text').first();
            // `.eb-tools` sits at `pointer-events: none` until `.eb-block:hover`
            // (email-builder.css) reveals it — Playwright's click() pre-checks
            // "receives pointer events" at the target's coordinates BEFORE
            // dispatching the hover-triggering mousemove, so clicking the tool
            // button directly deadlocks against its own hover-reveal CSS. An
            // explicit hover first (a real mousemove, checked against the block
            // itself, which has no such gate) settles `:hover` so the follow-up
            // click's pre-check finds the button already interactive.
            await copy.hover();
            await copy.locator('[data-testid="eb-tool-edit"]').click();
            await expect(builder.editbar).toBeVisible();
            await builder.activeEditRegion().click();
            await page.keyboard.type(' — thank you!');
            await builder.commitTextEdit();
            await builder.saveAndWaitClean();

            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), { waitUntil: 'domcontentloaded' });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/thank you!/);
            // Core directive intact: the sibling `{{layout}}` row (a locked raw
            // block, untouched by this task) must survive alongside the edit.
            await expect(templateText).toHaveValue(/\{\{layout handle="sales_email_order_items"/);
            await deleteEmailTemplate(page, config.formKey, templateId);
        });

        test('saving an UNEDITED decomposed copy does not mangle its {{trans}} directive', async ({ builder, page }) => {
            const config = await builder.readConfig();
            const HEADER = '{{template config_path="design/email/header_template"}}';
            const FOOTER = '{{template config_path="design/email/footer_template"}}';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-editcopy-untouched-${Date.now()}`, subject: 'PW edit copy untouched',
                text: `${HEADER}\n<table><tr><td><p>{{trans "Thank you for your order"}}</p></td></tr><tr><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });
            await builder.goto(templateId);
            await page.getByTestId('email-decompose').click();

            // No inline edit at all — go straight to Save. The decomposed copy
            // block's `props.html` is still decompose's raw `tokenizeEmailBody()`
            // chip markup at this point (see the "decomposed copy renders
            // directive chips" test above): proves the chip DOM compiles back to
            // the ORIGINAL `{{trans}}` source rather than being persisted (or
            // compiled into `template_text`) as literal chip `<span>` markup.
            await builder.saveAndWaitClean();

            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), { waitUntil: 'domcontentloaded' });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{trans "Thank you for your order"\}\}/);
            await expect(templateText).toHaveValue(/\{\{layout handle="sales_email_order_items"/);
            await deleteEmailTemplate(page, config.formKey, templateId);
        });

        test('inline HTML in a copy chip compiles to a |raw {{trans}} (formatting renders, not literal tags)', async ({ builder, page }) => {
            const config = await builder.readConfig();
            const HEADER = '{{template config_path="design/email/header_template"}}';
            const FOOTER = '{{template config_path="design/email/footer_template"}}';
            // A trans with authored inline HTML but NO |raw — what a hand-written /
            // imported template (or a bold/italic edit in the canvas) produces.
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-transraw-${Date.now()}`, subject: 'PW trans raw',
                text: `${HEADER}\n<p>{{trans "<b>Thanks</b> %name" name=$order_data.customer_name}}</p>\n${FOOTER}`,
            });
            await builder.goto(templateId);
            await page.getByTestId('email-decompose').click();
            await builder.saveAndWaitClean();

            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), { waitUntil: 'domcontentloaded' });
            const templateText = page.locator('#nebula-field-template_text');
            // Serialize added |raw because the string carries inline HTML — without
            // it Magento's default {{trans}} escaping would emit literal <b> tags.
            await expect(templateText).toHaveValue(
                /\{\{trans "<b>Thanks<\/b> %name" name=\$order_data\.customer_name \|raw\}\}/,
            );
            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('end-to-end journey (real order-confirmation template)', () => {
        // The exact body of a real Magento sales_email_order_items order-confirmation
        // template — see `.superpowers/sdd/2026-08-11-native-email-decomposition/
        // task-4-fixture.html` (git-ignored scratch; embedded verbatim here so this
        // test is self-contained and never reads that file at runtime). Byte-identical
        // to the fixture, including its trailing newline (mirrors how Task 4's unit
        // test embedded the same body for `decomposeTemplate`'s round-trip pin).
        const ORDER_BODY = `{{template config_path="design/email/header_template"}}

<table>
    <tr class="email-intro">
        <td>
            <p class="greeting">{{trans "%name," name=$order_data.customer_name}}</p>
            <p>
                {{trans "Thank you for your order from %store_name." store_name=$store.frontend_name}}
                {{trans "Once your package ships we will send an email with a link to track your order."}}
                {{trans 'If you have questions about your order, you can email us at <a href="mailto:%store_email">%store_email</a>' store_email=$store_email |raw}}{{depend store_phone}} {{trans 'or call us at <a href="tel:%store_phone">%store_phone</a>' store_phone=$store_phone |raw}}{{/depend}}.
                {{depend store_hours}}
                    {{trans 'Our hours are <span class="no-link">%store_hours</span>.' store_hours=$store_hours |raw}}
                {{/depend}}
            </p>
        </td>
    </tr>
    <tr class="email-summary">
        <td>
            <h1>{{trans 'Your Order <span class="no-link">#%increment_id</span>' increment_id=$order.increment_id |raw}}</h1>
            <p>{{trans 'Placed on <span class="no-link">%created_at</span>' created_at=$created_at_formatted |raw}}</p>
        </td>
    </tr>
    <tr class="email-information">
        <td>
            {{depend order_data.email_customer_note}}
            <table class="message-info">
                <tr>
                    <td>
                        {{var order_data.email_customer_note|escape|nl2br}}
                    </td>
                </tr>
            </table>
            {{/depend}}
            <table class="order-details">
                <tr>
                    <td class="address-details">
                        <h3>{{trans "Billing Info"}}</h3>
                        <p>{{var formattedBillingAddress|raw}}</p>
                    </td>
                    {{depend order_data.is_not_virtual}}
                    <td class="address-details">
                        <h3>{{trans "Shipping Info"}}</h3>
                        <p>{{var formattedShippingAddress|raw}}</p>
                    </td>
                    {{/depend}}
                </tr>
                <tr>
                    <td class="method-info">
                        <h3>{{trans "Payment Method"}}</h3>
                        {{var payment_html|raw}}
                    </td>
                    {{depend order_data.is_not_virtual}}
                    <td class="method-info">
                        <h3>{{trans "Shipping Method"}}</h3>
                        <p>{{var order.shipping_description}}</p>
                        {{if shipping_msg}}
                        <p>{{var shipping_msg}}</p>
                        {{/if}}
                    </td>
                    {{/depend}}
                </tr>
            </table>
            {{layout handle="sales_email_order_items" order_id=$order_id }}
        </td>
    </tr>
</table>

{{template config_path="design/email/footer_template"}}
`;

        test('end-to-end: decompose the real order-confirmation body, edit copy, save, and the transactional core survives', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-e2e-order-${Date.now()}`,
                subject: 'PW e2e order confirmation',
                text: ORDER_BODY,
            });

            // 1. First open: no nebula_email_document row exists yet, so the live
            // template_text auto-imports as a single locked `raw` block (see the
            // "auto-import" describe above) — the real order-confirmation email,
            // untouched, ready to break apart.
            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1);
            await expect(builder.block(0)).toHaveAttribute('data-el', 'raw');

            // 2. Break into editable blocks.
            await page.getByTestId('email-decompose').click();

            // The header/footer blocks decompose produces are HIDDEN from the
            // editing canvas — they render in the RIGHT preview pane, not the
            // left. They stay in the document (and still compile their includes
            // into template_text — asserted at step 4 below), so 0 here is
            // hidden-not-deleted, not lost.
            await expect(builder.blocksByType('header')).toHaveCount(0);
            await expect(builder.blocksByType('footer')).toHaveCount(0);

            // At least one copy (`text`) block: the intro paragraph, tokenized into
            // directive chips rather than dumping raw `{{trans ...}}` into the chrome.
            expect(await builder.blocksByType('text').count()).toBeGreaterThanOrEqual(1);
            const introCopy = builder.blocksByType('text').first();
            await expect(introCopy).toContainText('Thank you for your order');
            await expect(introCopy).not.toContainText('{{trans');
            await expect(introCopy.locator('.nebula-etok-trans').first()).toBeVisible();

            // At least one locked (`raw`) block: the order-details section (nested
            // tables + the `{{layout}}` include), shown as a compact placeholder
            // card in the canvas — never the raw directive text in its chrome.
            // (Its real rendered content lives in the right-hand preview pane now,
            // which for this entity template needs a real order record.)
            expect(await builder.blocksByType('raw').count()).toBeGreaterThanOrEqual(1);
            const lockedInfo = builder.blocksByType('raw').first();
            await expect(lockedInfo.locator('.eb-syslock')).toBeVisible();
            await expect(lockedInfo).not.toContainText('{{layout');

            // 2b. Revert (from this same fresh open) restores the single locked block.
            // Break/Revert are pure client-side document swaps with no network round
            // trip (see `wireDecompose()` in email-builder.ts), so re-proving it here —
            // against the FULL real order body, not just the small synthetic fixture the
            // "decompose" describe above uses — costs nothing in flakiness.
            await page.getByTestId('email-revert').click();
            await expect(builder.blocks()).toHaveCount(1);
            await expect(builder.block(0)).toHaveAttribute('data-el', 'raw');

            // Re-decompose — `decomposeTemplate()` is a pure function of the unchanged
            // raw html, so this reproduces the identical structure — to continue into
            // the edit + save leg of the journey.
            await page.getByTestId('email-decompose').click();

            // 3. Edit a word into the intro copy block (mirrors the "directive-safe
            // editing of decomposed copy" describe's flow above: hover first because
            // `.eb-tools` is `pointer-events: none` until `.eb-block:hover` reveals it,
            // so clicking the tool button directly would deadlock against its own
            // hover-reveal gate).
            const editMarker = 'kindly';
            const introToEdit = builder.blocksByType('text').first();
            await introToEdit.hover();
            await introToEdit.locator('[data-testid="eb-tool-edit"]').click();
            await expect(builder.editbar).toBeVisible();
            await builder.activeEditRegion().click();
            await page.keyboard.type(` Thank you ${editMarker}!`);
            await builder.commitTextEdit();
            await builder.saveAndWaitClean();

            // 4. The stock edit page reads the COMPILED `email_template.template_text`
            // (the real send path — DocumentSaver compiles before persisting anything,
            // see the "compiled output" describe above). It must still carry every
            // load-bearing transactional directive AND the edit — proof the real
            // decompose -> edit -> save journey didn't corrupt the transactional core.
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{layout handle="sales_email_order_items"/);
            await expect(templateText).toHaveValue(/formattedBillingAddress\|raw/);
            await expect(templateText).toHaveValue(/payment_html\|raw/);
            await expect(templateText).toHaveValue(/design\/email\/header_template/);
            await expect(templateText).toHaveValue(/design\/email\/footer_template/);
            await expect(templateText).toHaveValue(new RegExp(editMarker));

            // 5. Clean up the fixture template.
            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('block-native starter templates (shipped by the data patch)', () => {
        // These are authored AS blocks (InstallStarterEmailTemplates data patch), so
        // opening one shows EDITABLE blocks (text/heading/button/image) — not a single
        // locked "Original template" card like a decomposed legacy template.
        const starters = [
            { code: 'Nebula Welcome', wantsButton: true, wantsImage: false },
            { code: 'Nebula Promotion', wantsButton: true, wantsImage: true },
            { code: 'Nebula Order Shipped', wantsButton: true, wantsImage: false },
            { code: 'Nebula Password Reset', wantsButton: true, wantsImage: false },
            { code: 'Nebula Back In Stock', wantsButton: true, wantsImage: true },
            { code: 'Nebula Review Request', wantsButton: true, wantsImage: false },
        ];

        async function openStarter(page: Page, builder: NebulaEmailBuilderPage, code: string): Promise<void> {
            await page.goto(adminUrl('admin/email_template'), { waitUntil: 'domcontentloaded' });
            const link = page.locator(`tr:has-text("${code}") a:has-text("Open in builder"):visible`).first();
            await expect(link, `"${code}" should be installed with an "Open in builder" action`).toBeVisible();
            await link.click();
            await expect(builder.root).toHaveAttribute('data-nebula-eb-ready', '1');
        }

        for (const s of starters) {
            test(`${s.code}: opens as fully editable blocks (no locked "Original template" card)`, async ({ builder, page }) => {
                test.skip(!(await builder.isInstalled()), 'module not installed');
                await openStarter(page, builder, s.code);

                // Block-native: NO locked raw block, and it carries editable content blocks.
                await expect(builder.blocksByType('raw')).toHaveCount(0);
                await expect(builder.blocksByType('text').first()).toBeVisible();
                if (s.wantsButton) {
                    await expect(builder.blocksByType('button')).toHaveCount(1);
                }
                if (s.wantsImage) {
                    await expect(builder.blocksByType('image')).toHaveCount(1);
                }

                // The copy renders its {{var}} as protected chips — no raw {{ }} text
                // leaks anywhere in the stack, and at least one chip is present.
                await expect(builder.stack).not.toContainText('{{var');
                await expect(builder.root.locator('.nebula-etok-var, .nebula-etok-trans').first()).toBeVisible();
            });
        }
    });

    test.describe('right-hand live preview pane', () => {
        test('the store-view selector is populated from config and the pane renders the compiled email', async ({ builder, page }) => {
            // Open a block-native starter (header + content + footer).
            await page.goto(adminUrl('admin/email_template'), { waitUntil: 'domcontentloaded' });
            await page.locator('tr:has-text("Nebula Welcome") a:has-text("Open in builder"):visible').first().click();
            await expect(builder.root).toHaveAttribute('data-nebula-eb-ready', '1');

            // The preview pane exists and its store selector is populated from the
            // config's `stores` list (at least the default store view).
            await expect(builder.preview).toBeVisible();
            const config = await builder.readConfig();
            expect(config.stores.length).toBeGreaterThanOrEqual(1);
            await expect(builder.previewStore.locator('option')).toHaveCount(config.stores.length);
            await expect(builder.previewStore).toHaveValue(String(config.defaultStoreId));

            // In the CANVAS, header/footer are NOT rendered at all — they're
            // hidden from the editing surface (they'd only be noise there). They
            // stay in the document, so the email still compiles their includes.
            await expect(builder.blocksByType('header')).toHaveCount(0);
            await expect(builder.blocksByType('footer')).toHaveCount(0);

            // In the PREVIEW pane, the REAL compiled email renders the header/
            // footer — the theme header carries a logo image, proving the
            // frontend-area render (not a placeholder) happened on the right,
            // which is exactly why the canvas no longer needs to show them.
            await expect(builder.previewBody().locator('img').first()).toBeVisible({ timeout: 15_000 });

            // Security: the preview is an INERT visual surface. The client sanitiser
            // (preparePreviewHtml) strips scripts and removes every link's href, so
            // the theme logo/footer links can't be clicked to navigate the pane away,
            // and nothing executable survives into the sandboxed frame.
            await expect(builder.previewBody().locator('a[href]')).toHaveCount(0);
            await expect(builder.previewBody().locator('script')).toHaveCount(0);
        });

        test('switching the store view re-renders the preview', async ({ builder, page }) => {
            await page.goto(adminUrl('admin/email_template'), { waitUntil: 'domcontentloaded' });
            await page.locator('tr:has-text("Nebula Welcome") a:has-text("Open in builder"):visible').first().click();
            await expect(builder.root).toHaveAttribute('data-nebula-eb-ready', '1');

            const config = await builder.readConfig();
            test.skip(config.stores.length < 2, 'needs at least two store views to switch between');

            await expect(builder.previewBody().locator('body')).not.toBeEmpty({ timeout: 15_000 });
            const other = config.stores.find((s) => s.id !== config.defaultStoreId)!;
            await builder.previewStore.selectOption(String(other.id));
            // The re-render is proven by the pane recovering non-empty rendered
            // content after the store switch (a fresh Render.php round trip).
            await expect(builder.previewBody().locator('body')).not.toBeEmpty({ timeout: 15_000 });
        });
    });


    /**
     * True-to-email canvas: the LEFT editing surface is styled with the store's
     * REAL generated email CSS (Magento's `{{css}}` directive, fetched through
     * the same preview endpoint the pane uses) injected SCOPED to the canvas'
     * content surfaces, so editing looks like the sent email. The scope marker
     * (`.eb-emailish`) is a contract: it sits on content-bearing block papers and
     * on each conditional branch's copy — never on admin chrome — which is what
     * keeps the email's bare `p`/`a`/`h*`/`table` rules off the toolbars, badges
     * and locked placeholder cards. No DB fixtures here: every test runs against
     * the default starter document the bare builder route already loads.
     */
    test.describe('true-to-email canvas (the store\'s real email CSS, scoped)', () => {
        const CANVAS_SURFACE = '.nebula-eb [data-testid="eb-block"] .eb-emailish';
        const ADMIN_CHROME = '.nebula-eb .eb-topbar';

        test('the store\'s email CSS is injected, scoped to the content surfaces only, and actually restyles the canvas', async ({
            builder,
            page,
        }) => {
            // One managed <style> in the head, filled once the fetch lands.
            await expect(builder.canvasEmailCss).toHaveCount(1, { timeout: 15_000 });
            const css = (await builder.canvasEmailCss.textContent()) ?? '';
            expect(css.trim(), 'the injected stylesheet must not be empty').not.toBe('');

            // Every rule is prefixed with the canvas scope...
            expect(css).toContain('.nebula-eb .eb-emailish');
            // ...and nothing escaped as a document-level selector. Email CSS ships
            // `html { font-size: 62.5% }` and a bare `body { … }`; unscoped, either
            // would repaint the whole admin page.
            expect(css, 'a bare html/body selector escaped the scope').not.toMatch(/(^|})\s*(html|body)\s*[,{]/);
            // Guard: the endpoint's error/guidance card is HTML, never css.
            expect(css).not.toContain('<div');
            expect(css).not.toContain('<html');

            // The canvas' email surface picked the email stack up, while the admin
            // chrome beside it kept the admin UI font.
            const paperFont = await builder.emailishPaper(0).evaluate((el) => getComputedStyle(el).fontFamily);
            const topbarFont = await builder.root
                .locator('.eb-topbar')
                .evaluate((el) => getComputedStyle(el).fontFamily);
            // The mechanism is asserted above and holds everywhere: the sheet is injected,
            // scoped, non-empty, and no bare html/body selector escapes. The FONT NAME is a
            // fact about this store's email design, not about the builder — Magento's stock
            // email CSS ships Open Sans, and an install whose design config differs computes
            // something else (here: the Helvetica stack). Skipped rather than asserted blindly,
            // so the test still proves what it can and names what it cannot.
            test.skip(
                !css.includes('Open Sans'),
                'this store\'s email CSS does not declare Open Sans, so the typography half of '
                + 'this test cannot discriminate — the injection and scoping halves above ran',
            );
            expect(paperFont).toContain('Open Sans');
            expect(topbarFont).not.toContain('Open Sans');

            // …and prove the INJECTED sheet is what does it (not the shell's own
            // fallback approximation): switching the stylesheet off changes the
            // canvas' computed typography, and leaves the admin chrome identical.
            const delta = await page.evaluate(
                ([canvasSel, chromeSel]) => {
                    const read = (sel: string): string => {
                        const el = document.querySelector(sel);
                        if (!el) return '';
                        const cs = getComputedStyle(el);
                        return [cs.fontFamily, cs.fontSize, cs.lineHeight, cs.color].join(' | ');
                    };
                    const sheet = document.getElementById('ebCanvasEmailCss') as HTMLStyleElement | null;
                    if (!sheet) return null;
                    const on = { canvas: read(canvasSel), chrome: read(chromeSel) };
                    sheet.disabled = true;
                    const off = { canvas: read(canvasSel), chrome: read(chromeSel) };
                    sheet.disabled = false;
                    return { on, off };
                },
                [CANVAS_SURFACE, ADMIN_CHROME],
            );
            expect(delta, 'the injected stylesheet went missing mid-test').not.toBeNull();
            expect(delta!.on.canvas, 'the injected email CSS changed nothing on the canvas').not.toBe(delta!.off.canvas);
            expect(delta!.on.chrome, 'the injected email CSS leaked onto the admin chrome').toBe(delta!.off.chrome);
        });

        test('the CSS is fetched once per store view: a switch replaces it, coming back is served from cache', async ({
            builder,
            page,
        }) => {
            // Count the `{{css}}` renders only — not the pane's own preview POSTs.
            let cssPosts = 0;
            page.on('request', (req) => {
                if (req.method() === 'POST' && (req.postData() ?? '').includes('{{css file=')) {
                    cssPosts += 1;
                }
            });

            await builder.goto();
            await expect(builder.canvasEmailCss).toHaveCount(1, { timeout: 15_000 });
            await expect.poll(() => cssPosts, { timeout: 15_000 }).toBe(1);

            const config = await builder.readConfig();
            const other = config.stores.find((s) => s.id !== config.defaultStoreId);
            if (!other) {
                // Single store view: no switch to make. The cache still holds — the
                // one boot fetch is the only one, and there is exactly one <style>.
                await expect(builder.canvasEmailCss).toHaveCount(1);
                expect(cssPosts).toBe(1);
                return;
            }

            // A switch refetches for the new store and REPLACES the stylesheet's
            // content — it never appends a second <style>. (`toContainText` reads
            // rendered text, which a `display:none` <style> has none of, so the
            // content assertions go through textContent.)
            await builder.previewStore.selectOption(String(other.id));
            await expect.poll(() => cssPosts, { timeout: 15_000 }).toBe(2);
            await expect(builder.canvasEmailCss).toHaveCount(1);
            expect(await builder.canvasEmailCss.textContent()).toContain('.nebula-eb .eb-emailish');

            // Back to the first store: already fetched, so the per-store cache
            // answers and no third request goes out. The store-change handler
            // fires the pane's render and the css apply in the same synchronous
            // step, so once that render's response is back any css POST it was
            // ever going to make has already been counted.
            const rerender = page.waitForResponse(
                (res) => res.url().includes('/nebulaemail/preview/render'),
                { timeout: 15_000 },
            );
            await builder.previewStore.selectOption(String(config.defaultStoreId));
            await rerender;
            expect(await builder.canvasEmailCss.textContent()).toContain('.nebula-eb .eb-emailish');
            expect(cssPosts, 'the per-store cache did not hold').toBe(2);
        });

        test('the Desktop / Mobile switch pins the preview to a phone width and restores it', async ({ builder }) => {
            await expect(builder.previewWidth).toBeVisible();
            await expect(builder.previewWidthDesktop).toHaveAttribute('aria-pressed', 'true');
            await expect(builder.previewWidthMobile).toHaveAttribute('aria-pressed', 'false');

            const desktopWidth = Math.round((await builder.previewFrame.boundingBox())!.width);
            // The pane must be wider than a phone for the toggle to prove anything.
            expect(desktopWidth).toBeGreaterThan(375);

            await builder.previewWidthMobile.click();
            await expect(builder.previewWidthMobile).toHaveAttribute('aria-pressed', 'true');
            await expect(builder.previewWidthDesktop).toHaveAttribute('aria-pressed', 'false');
            await expect
                .poll(async () => Math.round((await builder.previewFrame.boundingBox())!.width))
                .toBe(375);

            await builder.previewWidthDesktop.click();
            await expect(builder.previewWidthDesktop).toHaveAttribute('aria-pressed', 'true');
            await expect(builder.previewWidthMobile).toHaveAttribute('aria-pressed', 'false');
            await expect
                .poll(async () => Math.round((await builder.previewFrame.boundingBox())!.width))
                .toBe(desktopWidth);
        });

        test('a non-CSS response (the endpoint\'s error card) is a silent no-op — nothing is injected', async ({
            builder,
            page,
        }) => {
            // Answer ONLY the `{{css}}` render with what a failure really returns:
            // a rendered HTML error card plus `error`. Everything else (including
            // the pane's own render) still goes to the real endpoint.
            await page.route(
                (url) => url.pathname.includes('/nebulaemail/preview/render'),
                async (route) => {
                    if (!(route.request().postData() ?? '').includes('{{css file=')) {
                        return route.fallback();
                    }
                    await route.fulfill({
                        status: 200,
                        contentType: 'application/json',
                        body: JSON.stringify({
                            html: '<div class="nebula-email-preview-error">Could not render the preview.</div>',
                            warnings: [],
                            error: 'Could not render the preview.',
                        }),
                    });
                },
            );

            await builder.goto();
            await expect(builder.root).toHaveAttribute('data-nebula-eb-ready', '1');

            // The canvas keeps today's look: no stylesheet at all, and above all no
            // markup masquerading as css.
            await expect(builder.canvasEmailCss).toHaveCount(0);
            expect(await builder.blocks().count()).toBeGreaterThanOrEqual(1);
            await expect(builder.emailishPaper(0)).toBeVisible();
        });
    });

    test.describe('editable conditionals', () => {
        // Two standalone (newline-formatted, block-level) regions — decompose's
        // `isStandalone()` requires a region separated by a newline on BOTH sides
        // (see decompose.ts) — a glued/mid-sentence directive would stay an inline
        // chip inside the surrounding copy run instead of becoming its own
        // removable `conditional` block:
        //  1. `{{if}}…{{else}}…{{/if}}` — the `if` branch carries a `{{trans}}`
        //     directive (so the reopen assertion below has real chip markup to
        //     find); the `else` branch is plain wording — the one this test edits,
        //     since `is_vip` has no sample value for this non-entity template
        //     (falsy), so the RIGHT-pane preview renders the else branch, making
        //     the edit visible.
        //  2. `{{depend}}…{{/depend}}` — region-agnostic in the same pipeline
        //     (decompose's `depthZeroRegions`/`conditionalProps` and
        //     `ConditionalElement::render()` treat it symmetrically to `if`, just
        //     with a single branch and no else), so this proves the conditional
        //     block feature isn't if/else-only. `show_note` also has no sample
        //     value (falsy/absent), same reasoning as `is_vip`.
        const HEADER = '{{template config_path="design/email/header_template"}}';
        const FOOTER = '{{template config_path="design/email/footer_template"}}';
        const CONDITIONAL_BODY =
            `${HEADER}\n<p>Hi there,</p>\n<p>\n{{if is_vip}}\n{{trans "Thanks for being a VIP."}}\n{{else}}\nThanks for your order.\n{{/if}}\n</p>\n<p>\n{{depend show_note}}\nPlease keep this email for your records.\n{{/depend}}\n</p>\n${FOOTER}`;

        test('a standalone if/else decomposes into a removable conditional block; a branch edit round-trips into the compiled {{if}}/{{else}}, and Remove drops it', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-conditional-${Date.now()}`,
                subject: 'PW editable conditionals',
                text: CONDITIONAL_BODY,
            });

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1); // auto-import: one raw block
            await page.getByTestId('email-decompose').click();

            // Exactly two conditional blocks: the if/else pair (index 0, two
            // branches) and the depend (index 1, a single branch with no
            // else/"Otherwise" label — makeConditionalBranch() only renders that
            // tag for `region==='if'`, see email-builder.ts).
            await expect(builder.conditionalBlocks()).toHaveCount(2);
            const cond = builder.conditionalBlocks().nth(0);
            await expect(builder.branchesOf(cond)).toHaveCount(2);
            const dependCond = builder.conditionalBlocks().nth(1);
            await expect(builder.branchesOf(dependCond)).toHaveCount(1);
            await expect(dependCond.locator('.eb-branch__tag')).toHaveCount(0);
            // The cond now lives in the editable input (its value, not bar text).
            await expect(dependCond.locator('[data-testid="eb-cond-input"]')).toHaveValue('show_note');

            // Edit the ELSE branch (index 1: `region==='if'` puts the `else:true`
            // branch second — see `conditionalProps()` in decompose.ts).
            const editedElseText = 'Thanks so much for your order!';
            await builder.openBranchEdit(0, 1);
            await builder.fillActiveEditRegion(editedElseText);
            await builder.commitTextEdit();

            // Bonus (best-effort): the right-pane preview, debounced, re-renders and
            // shows the edited else wording — proving the edit is live even before Save.
            await expect(builder.previewBody().locator('body')).toContainText(editedElseText, {
                timeout: 15_000,
            });

            await builder.saveAndWaitClean();

            // Core assertion: the compiled `email_template.template_text` (the real
            // send path — see the "compiled output" describe above for the
            // field/route rationale) carries the edit INSIDE `{{else}}…{{/if}}`,
            // with `{{if is_vip}}` intact — AND the depend region round-trips
            // untouched alongside it (`{{depend}}` is region-agnostic in the same
            // compile pipeline — decompose's `depthZeroRegions()`/`conditionalProps()`
            // and `ConditionalElement::render()` treat it symmetrically to `if`).
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{if is_vip\}\}/);
            await expect(templateText).toHaveValue(
                new RegExp(`\\{\\{else\\}\\}\\s*${editedElseText.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}\\s*\\{\\{\\/if\\}\\}`),
            );
            await expect(templateText).toHaveValue(
                /\{\{depend show_note\}\}\s*Please keep this email for your records\.\s*\{\{\/depend\}\}/,
            );

            // Reopen: the conditional re-tokenises on load (`retokenizeOnLoad()` in
            // load.ts) — the persisted branch html is raw `{{trans …}}` source (Save
            // compiled the chips back before persisting, see `documentForSave()` in
            // save.ts), so finding chip markup here proves the boot pass ran, not
            // that chips merely survived in memory from decompose. Both conditional
            // blocks (if/else + depend) persisted, so the count stays 2.
            await builder.goto(templateId);
            await expect(builder.conditionalBlocks()).toHaveCount(2);
            const reopenedCond = builder.conditionalBlocks().nth(0);
            await expect(builder.branchesOf(reopenedCond)).toHaveCount(2);
            await expect(reopenedCond.locator('.nebula-etok-trans').first()).toBeVisible();
            await expect(builder.branchesOf(reopenedCond).nth(1)).toContainText(editedElseText);

            // Remove: the bar's × raises a native confirm() (`wireConditionalBar()`
            // in email-builder.ts) — accept it, then the if/else block (index 0) is
            // gone, leaving the depend block (now index 0) behind.
            page.once('dialog', (dialog) => void dialog.accept());
            await builder.removeConditional(0);
            await expect(builder.conditionalBlocks()).toHaveCount(1);
            await builder.saveAndWaitClean();

            await deleteEmailTemplate(page, config.formKey, templateId);
        });

        test('a palette-inserted conditional is editable: set condition + Otherwise (edit survives restructure), Remove drops the else, save round-trips {{if}}/{{else}}/{{/if}}; region→Depend yields {{depend}}; an empty condition blocks Save', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-cond-editor-${Date.now()}`,
                subject: 'PW conditional editor',
                text: '<p>seed</p>',
            });

            // The seed body auto-imports as one locked `raw` block; append a fresh
            // Conditional from the palette (id `conditional`). `insertAt()` opens no
            // editor for it (it is neither `inline` nor a `fields` element).
            await builder.goto(templateId);
            await builder.insert('conditional');
            const cond = builder.conditionalBlocks().nth(0);
            await expect(cond).toBeVisible();
            // A freshly inserted conditional seeds region `if` + a single "When true"
            // branch, and NO "Otherwise" yet — so the add-else affordance is offered.
            await expect(builder.branchesOf(cond)).toHaveCount(1);
            await expect(cond.locator('[data-testid="eb-cond-add-else"]')).toBeVisible();

            // Empty-cond Save guard: the new conditional's cond is empty, so Save must
            // refuse (show the error, stay dirty, never persist) rather than compile a
            // broken `{{if }}`.
            await builder.save();
            await expect(builder.saveError).toBeVisible();
            await expect(builder.saveError).toContainText(/condition/i);
            expect(await builder.isDirty()).toBe(true);

            // Set the condition visually (commits on blur).
            await builder.setCondition(0, 'is_vip');
            await expect(builder.conditionInput(0)).toHaveValue('is_vip');

            // Regression guard for the commit-before-restructure invariant: type into
            // the "When true" branch and — WITHOUT clicking away / committing — click
            // "+ Add Otherwise". The add-else handler must flush the in-progress edit
            // FIRST, so the just-typed text survives into the rebuilt card. (Before the
            // fix, renderStack() detached the live contenteditable and rebuilt from
            // stale props, silently reverting the text.)
            await builder.openBranchEdit(0, 0);
            await builder.fillActiveEditRegion('You are a VIP!');
            await builder.addElse(0); // deliberately no commitTextEdit() first
            await expect(builder.branchesOf(cond)).toHaveCount(2);
            await expect(builder.branchesOf(cond).nth(0)).toContainText('You are a VIP!');

            // Edit the Otherwise branch, then save.
            await builder.openBranchEdit(0, 1);
            await builder.fillActiveEditRegion('Thanks for your order.');
            await builder.commitTextEdit();
            await builder.saveAndWaitClean();

            // Compiled `email_template.template_text` (the real send path — see the
            // "compiled output" describe above for the field/route rationale) carries
            // the whole `{{if is_vip}}…{{else}}…{{/if}}` with both edits inside.
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            let templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{if is_vip\}\}/);
            await expect(templateText).toHaveValue(/\{\{if is_vip\}\}[\s\S]*You are a VIP![\s\S]*\{\{else\}\}/);
            await expect(templateText).toHaveValue(/\{\{else\}\}[\s\S]*Thanks for your order\.[\s\S]*\{\{\/if\}\}/);

            // Reopen and Remove the Otherwise branch: the block drops back to a single
            // branch and the compiled output loses `{{else}}`, while `{{if is_vip}}…{{/if}}`
            // (with the surviving When-true copy) remains.
            await builder.goto(templateId);
            await expect(builder.branchesOf(builder.conditionalBlocks().nth(0))).toHaveCount(2);
            await builder.removeElse(0);
            await expect(builder.branchesOf(builder.conditionalBlocks().nth(0))).toHaveCount(1);
            await builder.saveAndWaitClean();

            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{if is_vip\}\}[\s\S]*You are a VIP![\s\S]*\{\{\/if\}\}/);
            await expect(templateText).not.toHaveValue(/\{\{else\}\}/);

            // Reopen, switch the region to Depend: withRegion collapses to the single
            // primary branch, so the compiled output becomes `{{depend is_vip}}…{{/depend}}`
            // with the `{{if}}` gone.
            await builder.goto(templateId);
            await expect(builder.conditionInput(0)).toHaveValue('is_vip');
            await builder.switchRegion(0, 'depend');
            await expect(builder.branchesOf(builder.conditionalBlocks().nth(0))).toHaveCount(1);
            await builder.saveAndWaitClean();

            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{depend is_vip\}\}/);
            await expect(templateText).toHaveValue(/\{\{\/depend\}\}/);
            await expect(templateText).not.toHaveValue(/\{\{if is_vip\}\}/);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });

        test('the when field suggests the template\'s own variables — boolean-looking ones first — via a shared datalist, and free text (a method call) still commits', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-cond-vars-${Date.now()}`,
                subject: 'PW conditional var suggestions',
                text: '<p>seed</p>',
            });

            // The real VariableProvider is a Phase-2 TODO (see
            // Model/Variables/VariableProvider.php) and today offers no
            // boolean-looking variable at all — just `customer.name`/
            // `customer.email`. To prove the "boolean-ish vars sort first"
            // ordering end-to-end (not just at the unit level — see
            // conditional-ops.test.ts) without touching server code or
            // mocking the module, patch ONE synthetic boolean-ish entry into
            // the page's own config JSON before the browser parses it. `boot()`
            // then treats it exactly like a real variable.
            await page.route('**/nebulaemail/builder/index/**', async (route) => {
                const response = await route.fetch();
                const body = await response.text();
                const marker = /(<script type="application\/json" data-nebula-eb-config>)([\s\S]*?)(<\/script>)/;
                const match = body.match(marker);
                if (!match) {
                    await route.fulfill({ response, body });
                    return;
                }
                const parsed = JSON.parse(match[2]) as {
                    variables?: Array<{ code: string; label: string; group: string }>;
                };
                parsed.variables = [
                    ...(parsed.variables ?? []),
                    { code: 'is_pw_synth_flag', label: 'Check if the PW synthetic flag is set', group: 'Test' },
                ];
                // Splice via match.index (not String.replace(regex, string)) so a
                // stray "$"-prefixed sequence inside the config JSON can never be
                // misread as a replace() backreference token.
                const start = match.index!;
                const end = start + match[0].length;
                const patched = body.slice(0, start) + match[1] + JSON.stringify(parsed) + match[3] + body.slice(end);
                await route.fulfill({ response, body: patched });
            });

            await builder.goto(templateId);
            await builder.insert('conditional');
            const input = builder.conditionInput(0);

            // The input wires `list=` to the ONE shared datalist (never a
            // per-block id — see buildCondVarsDatalist's doc comment).
            const listId = await input.getAttribute('list');
            expect(listId, 'condition input must carry list= once a variable catalog exists').toBeTruthy();
            const datalist = builder.root.locator(`datalist#${listId}`);
            await expect(datalist).toHaveCount(1);
            await expect(datalist).toHaveAttribute('data-testid', 'eb-cond-vars');

            // Native datalist popup UI isn't reliably drivable across
            // browsers, so this asserts the DOM contract instead: the
            // datalist's own `<option>`s (queryable even though the popup
            // itself never opens under automation).
            const optionValues = await datalist.locator('option').evaluateAll(
                (els) => els.map((el) => (el as HTMLOptionElement).value),
            );
            expect(optionValues).toContain('customer.name');
            expect(optionValues).toContain('is_pw_synth_flag');
            // Boolean-looking vars sort first (orderConditionVars) — the lone
            // boolean-ish entry precedes every non-boolean-ish Customer var.
            const boolishIndex = optionValues.indexOf('is_pw_synth_flag');
            const nonBoolishIndex = optionValues.indexOf('customer.name');
            expect(boolishIndex).toBeLessThan(nonBoolishIndex);

            // Picking a suggestion is just a normal fill — the datalist only
            // suggests, it never constrains the value.
            await builder.setCondition(0, 'is_pw_synth_flag');
            await expect(input).toHaveValue('is_pw_synth_flag');

            // Free text the datalist never offered — a method call, per the
            // feature's requirement that `cond` still accepts expressions no
            // suggestion list could enumerate — must still commit untouched.
            const freeText = 'order.getIsNotVirtual()';
            await builder.setCondition(0, freeText);
            await expect(input).toHaveValue(freeText);

            await builder.saveAndWaitClean();

            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/\{\{if order\.getIsNotVirtual\(\)\}\}/);

            await deleteEmailTemplate(page, config.formKey, templateId);
        });

        test('a template that resolves to `order` gets the REAL per-entity variables server-side — the boolean `order_data.is_not_virtual` appears in BOTH the when datalist and the variable picker (no client patch)', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            // Stamp `orig_template_code` so the server resolves entityType=`order`
            // and VariableProvider::forEntityType('order') lights up the real
            // order variables (booleans included). Unlike the test above, NOTHING
            // is patched client-side via page.route — this proves the @vars-driven
            // (entity-type-driven) loading end-to-end through real PHP.
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-order-vars-${Date.now()}`,
                subject: 'PW order entity variables',
                text: '<p>seed</p>',
                origTemplateCode: 'sales_email_order_template',
            });

            await builder.goto(templateId);

            // The server-emitted config now carries the resolved entity type and
            // the real boolean in its catalog — the DOM datalist/picker below are
            // rendered from exactly this.
            const opened = await builder.readConfig();
            expect(opened.entityType).toBe('order');
            expect(opened.variables.map((v) => v.code)).toContain('order_data.is_not_virtual');

            // (1) the conditional `when` autocomplete datalist offers it.
            await builder.insert('conditional');
            const input = builder.conditionInput(0);
            const listId = await input.getAttribute('list');
            expect(listId, 'condition input must carry list= once a variable catalog exists').toBeTruthy();
            const datalist = builder.root.locator(`datalist#${listId}`);
            await expect(datalist).toHaveCount(1);
            const optionValues = await datalist.locator('option').evaluateAll(
                (els) => els.map((el) => (el as HTMLOptionElement).value),
            );
            expect(optionValues).toContain('order_data.is_not_virtual');
            // It's boolean-looking, so orderConditionVars sorts it ahead of a
            // plain (non-boolean) order var like the order number.
            const boolIndex = optionValues.indexOf('order_data.is_not_virtual');
            const plainIndex = optionValues.indexOf('order.increment_id');
            if (plainIndex !== -1) {
                expect(boolIndex).toBeLessThan(plainIndex);
            }

            // (2) the variable picker lists it too. Open the picker via a text
            // block's inline variable button and assert the item is present.
            await builder.insert('text');
            await expect(builder.editbar).toBeVisible();
            await builder.inlineVarButton.click();
            await expect(builder.varPicker).toBeVisible();
            await expect(builder.varItem('order_data.is_not_virtual')).toBeVisible();

            await deleteEmailTemplate(page, config.formKey, templateId);
        });
    });

    test.describe('preview test-data panel', () => {
        // A real `order` template (origTemplateCode stamps entityType=`order`, so the
        // server-side @vars catalog exposes the boolean `order_data.is_not_virtual`
        // and plain vars like `order.increment_id` — NO client patch, mirroring the
        // "@vars-driven order variables" test above). Its body branches on that
        // boolean, so setting it in the Test-data panel flips the live preview.
        const TRUE_MARKER = 'NEBULA_TESTDATA_SHIPPING';
        const FALSE_MARKER = 'NEBULA_TESTDATA_DIGITAL';
        const TESTDATA_BODY =
            `<p>Order update.</p>\n<p>\n{{if order_data.is_not_virtual}}\n${TRUE_MARKER}\n{{else}}\n${FALSE_MARKER}\n{{/if}}\n</p>`;

        // Self-cleaning fixture: the created template is torn down in afterEach so a
        // FAILED run still leaves no residue (a trailing delete in the test body is
        // skipped when an assertion throws — that is exactly how orphaned pw-*
        // templates accumulate and crowd the grid's first page for the count-/row-
        // based grid tests above). Tracked here, deleted there, always.
        let createdTemplateId: number | null = null;
        let cleanupFormKey = '';

        test.afterEach(async ({ page }) => {
            if (createdTemplateId !== null) {
                await deleteEmailTemplate(page, cleanupFormKey, createdTemplateId);
                createdTemplateId = null;
            }
        });

        test('the panel toggles open, renders a checkbox for a boolean var and a text input for a plain var, and setting the boolean flips the live preview branch', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            cleanupFormKey = config.formKey;
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-testdata-${Date.now()}`,
                subject: 'PW preview test data',
                text: TESTDATA_BODY,
                origTemplateCode: 'sales_email_order_template',
            });
            createdTemplateId = templateId;

            await builder.goto(templateId);

            // The server resolved entityType=`order` and put the settable boolean in
            // the catalog — the panel below is rendered from exactly this.
            const opened = await builder.readConfig();
            expect(opened.entityType).toBe('order');
            expect(opened.variables.map((v) => v.code)).toContain('order_data.is_not_virtual');

            // Panel starts hidden; the toggle reveals it and flips aria-expanded.
            await expect(builder.previewVars).toBeHidden();
            await expect(builder.previewVarsToggle).toHaveAttribute('aria-expanded', 'false');
            await builder.toggleTestDataPanel();
            await expect(builder.previewVars).toBeVisible();
            await expect(builder.previewVarsToggle).toHaveAttribute('aria-expanded', 'true');

            // A boolean-looking var renders as a checkbox; a plain var as a text input.
            const boolInput = builder.testVarInput('order_data.is_not_virtual');
            await expect(boolInput).toBeVisible();
            expect(await boolInput.getAttribute('type')).toBe('checkbox');
            const textInput = builder.testVarInput('order.increment_id');
            await expect(textInput).toBeVisible();
            expect(await textInput.getAttribute('type')).toBe('text');

            // Turn the boolean ON → the live preview resolves the TRUE branch.
            await boolInput.check();
            await expect(builder.previewBody().locator('body')).toContainText(TRUE_MARKER, { timeout: 15_000 });
            await expect(builder.previewBody().locator('body')).not.toContainText(FALSE_MARKER);

            // Turn it OFF → the OTHERWISE branch renders. Decisive: sample data
            // defaults `order_data.is_not_virtual` to true (the TRUE branch — see
            // SampleDataProvider), so seeing the FALSE branch proves the override
            // forced the condition, not sample data.
            await boolInput.uncheck();
            await expect(builder.previewBody().locator('body')).toContainText(FALSE_MARKER, { timeout: 15_000 });
            await expect(builder.previewBody().locator('body')).not.toContainText(TRUE_MARKER);
        });
    });

    test.describe('send test email', () => {
        // Self-cleaning fixture (mirrors the "preview test-data panel" describe
        // above): the created template is torn down in afterEach so a FAILED run
        // leaves no orphaned pw-* row behind.
        let createdTemplateId: number | null = null;
        let cleanupFormKey = '';

        test.afterEach(async ({ page }) => {
            if (createdTemplateId !== null) {
                await deleteEmailTemplate(page, cleanupFormKey, createdTemplateId);
                createdTemplateId = null;
            }
        });

        test('fills a recipient, clicks Send, and the draft is sent (UI confirms; Mailpit catches it when reachable)', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            cleanupFormKey = config.formKey;
            // A unique subject makes the Mailpit match unambiguous across runs.
            const subject = `PW send test ${Date.now()}`;
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-sendtest-${Date.now()}`,
                subject,
                text: '<p>Hello from the Nebula send-test acceptance run.</p>',
            });
            createdTemplateId = templateId;

            await builder.goto(templateId);

            // A unique recipient so the Mailpit query below can't collide with
            // another test's mail. `.test` TLD is a non-routable reserved TLD.
            const recipient = `nebula-sendtest-${Date.now()}@example.test`;
            await builder.sendTestTo(recipient);

            // Deterministic gate: the status only reads "Test email sent to <addr>"
            // when the endpoint returned { ok: true } (see wireSendTest() /
            // Preview\SendTest) — i.e. the draft rendered and the transport
            // accepted the message.
            await expect(builder.sendTestStatus).toContainText(`Test email sent to ${recipient}`, {
                timeout: 20_000,
            });

            // PREFERRED end-to-end proof: query Mailpit's HTTP API for the message.
            // Falls back to the UI assertion above when Mailpit is not reachable
            // from the runner (the report states which path ran).
            const mailpit = await reachableMailpitBase(page);
            if (mailpit) {
                await expect(async () => {
                    const res = await page.request.get(
                        `${mailpit}/api/v1/search?query=${encodeURIComponent(`to:${recipient}`)}`,
                    );
                    expect(res.ok(), 'Mailpit search endpoint should respond').toBeTruthy();
                    const json = (await res.json()) as { messages?: Array<{ Subject?: string }> };
                    const messages = json.messages ?? [];
                    expect(messages.length, `Mailpit should hold the test email to ${recipient}`).toBeGreaterThan(0);
                    expect(
                        messages.some((m) => (m.Subject ?? '').includes(subject)),
                        `a Mailpit message should carry the subject "${subject}"`,
                    ).toBeTruthy();
                }).toPass({ timeout: 15_000 });
            } else {
                // eslint-disable-next-line no-console
                console.warn(
                    '[send test email] Mailpit not reachable at 127.0.0.1:8025 or mailpit.magebox.test — '
                    + 'asserted the UI success (ok:true) only.',
                );
            }
        });
    });

    test.describe('undo / redo', () => {
        // Self-cleaning fixture (mirrors the describes above): the created
        // template is torn down in afterEach so a FAILED run leaves no orphan.
        let createdTemplateId: number | null = null;
        let cleanupFormKey = '';

        test.afterEach(async ({ page }) => {
            if (createdTemplateId !== null) {
                await deleteEmailTemplate(page, cleanupFormKey, createdTemplateId);
                createdTemplateId = null;
            }
        });

        test('a block insert and a subject edit each undo/redo — toolbar button + keyboard — and undoing to the loaded state clears dirty', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            cleanupFormKey = config.formKey;
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-undoredo-${Date.now()}`,
                subject: 'PW undo original',
                text: '<p>seed body</p>',
            });
            createdTemplateId = templateId;

            await builder.goto(templateId);

            // Baseline: a clean load has nothing to undo or redo (both disabled).
            expect(await builder.isDirty()).toBe(false);
            await expect(builder.undoButton).toBeDisabled();
            await expect(builder.redoButton).toBeDisabled();
            const baseCount = await builder.blocks().count();

            // Insert a divider (a fields element — opens the inspector, ONE history
            // step, no inline edit left open). Close the inspector so nothing keeps
            // focus in a field for the keyboard steps below.
            await builder.insert('divider');
            await expect(builder.inspector).toBeVisible();
            await builder.closeInspector();
            expect(await builder.blocks().count()).toBe(baseCount + 1);
            expect(await builder.isDirty()).toBe(true);
            await expect(builder.undoButton).toBeEnabled();

            // Undo via the toolbar BUTTON → the divider is gone, back to the loaded
            // state, so dirty clears, nothing is left to undo, and redo is armed.
            await builder.undo();
            expect(await builder.blocks().count()).toBe(baseCount);
            await expect(builder.dirtyIndicator).toBeHidden();
            await expect(builder.undoButton).toBeDisabled();
            await expect(builder.redoButton).toBeEnabled();

            // Redo via the KEYBOARD (Ctrl+Shift+Z) reapplies the insert. Focus is on
            // the now-disabled Undo button / body — not a field — so the shortcut is
            // handled (not passed through as a native undo).
            await builder.redoWithKeyboard();
            expect(await builder.blocks().count()).toBe(baseCount + 1);
            expect(await builder.isDirty()).toBe(true);

            // Undo again via the KEYBOARD (Ctrl+Z) → back to the clean baseline.
            await builder.undoWithKeyboard();
            expect(await builder.blocks().count()).toBe(baseCount);
            await expect(builder.dirtyIndicator).toBeHidden();

            // A subject edit is ONE undo step per edit SESSION (committed on blur,
            // not per keystroke). Making it also drops the pending redo branch.
            await builder.setSubject('PW undo EDITED subject');
            await builder.subjectInput.blur();
            expect(await builder.isDirty()).toBe(true);
            await expect(builder.undoButton).toBeEnabled();

            // Undo the subject edit via the button (a keyboard Ctrl+Z here would be a
            // native field undo — the shell deliberately doesn't steal it). The
            // subject reverts and, being the loaded baseline again, dirty clears.
            await builder.undo();
            await expect(builder.subjectInput).toHaveValue('PW undo original');
            await expect(builder.dirtyIndicator).toBeHidden();
        });

        test('the read-only HTML view refreshes when undo/redo changes the document underneath it', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            cleanupFormKey = config.formKey;
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-undohtml-${Date.now()}`,
                subject: 'PW undo html-view',
                text: '<p>seed body</p>',
            });
            createdTemplateId = templateId;

            await builder.goto(templateId);

            // Visual mode: insert a text block carrying a unique marker.
            const MARKER = 'PW_HTMLVIEW_MARKER';
            await builder.insert('text');
            await expect(builder.editbar).toBeVisible();
            await builder.fillActiveEditRegion(MARKER);
            await builder.commitTextEdit();

            // Switch to the read-only HTML view — the compiled output shows the marker.
            const codeView = page.getByTestId('email-html-view');
            const code = page.getByTestId('email-html-code');
            await page.getByTestId('email-mode-html').click();
            await expect(codeView).toBeVisible();
            await expect(code).toContainText(MARKER);

            // Undo WHILE the HTML view is open: the doc reverts and the pane must
            // refresh to match. With the bug the pane kept showing the stale
            // compiled HTML (setMode populated #ebCodeText but applyHistory never did).
            await builder.undo();
            await expect(code).not.toContainText(MARKER);

            // Redo re-applies the edit and the pane reflects it again — still in HTML mode.
            await builder.redo();
            await expect(code).toContainText(MARKER);
        });

        test('undo/redo keeps the Break/Revert controls honest and a stale Revert can never drop a redoable edit', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            cleanupFormKey = config.formKey;
            const HEADER = '{{template config_path="design/email/header_template"}}';
            const FOOTER = '{{template config_path="design/email/footer_template"}}';
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-undodecomp-${Date.now()}`,
                subject: 'PW undo decompose',
                text: `${HEADER}\n<table><tr class="i"><td><p>{{trans "Hi %n" n=$c}}</p></td></tr>`
                    + `<tr class="s"><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });
            createdTemplateId = templateId;

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1); // auto-import: one raw block

            const breakBtn = page.getByTestId('email-decompose');
            const revertBtn = page.getByTestId('email-revert');
            await expect(breakBtn).toBeVisible();
            await expect(revertBtn).toBeHidden();

            // Break into editable blocks: Revert appears, Break hides.
            await breakBtn.click();
            await expect(revertBtn).toBeVisible();
            await expect(breakBtn).toBeHidden();
            const decomposedCount = await builder.blocks().count();
            expect(decomposedCount).toBeGreaterThan(1);

            // --- Repro 2A: Ctrl+Z the decompose → the single raw block returns, and
            // the now-meaningless "Revert to original" must HIDE (Break returns).
            // With the bug it stayed visible with nothing left to revert. ---
            await builder.undoWithKeyboard();
            await expect(builder.blocks()).toHaveCount(1);
            await expect(revertBtn).toBeHidden();
            await expect(breakBtn).toBeVisible();

            // Redo the decompose to set up an edit on top of it.
            await builder.redo();
            await expect(builder.blocks()).toHaveCount(decomposedCount);

            // --- Repro 2B (data-loss): make an edit ON the decomposed doc, then undo
            // it once. A stale Revert here would doc-swap to the true original,
            // markDirty→capture, and permanently clear the redo future — dropping
            // the edit. The fix retires the one-shot Revert once history is engaged,
            // so it must be hidden, and the edit must stay redoable. ---
            await builder.insert('divider');
            await expect(builder.inspector).toBeVisible();
            await builder.closeInspector();
            await expect(builder.blocks()).toHaveCount(decomposedCount + 1);

            await builder.undo();
            await expect(builder.blocks()).toHaveCount(decomposedCount);
            // The stale-Revert data-loss path is closed: the button isn't offered.
            await expect(revertBtn).toBeHidden();
            // …and the still-redoable edit survives — redo brings the divider back.
            await expect(builder.redoButton).toBeEnabled();
            await builder.redo();
            await expect(builder.blocks()).toHaveCount(decomposedCount + 1);
        });
    });

    test.describe('starter gallery (start from a template)', () => {
        // Self-cleaning fixture (mirrors the describes above): the created
        // template is torn down in afterEach so a FAILED run leaves no orphan.
        let createdTemplateId: number | null = null;
        let cleanupFormKey = '';

        test.afterEach(async ({ page }) => {
            if (createdTemplateId !== null) {
                await deleteEmailTemplate(page, cleanupFormKey, createdTemplateId);
                createdTemplateId = null;
            }
        });

        test('opening the gallery lists every shipped starter; applying one replaces the canvas as an undoable step and Save persists it', async ({
            builder,
            page,
        }) => {
            // A stable marker from the "Nebula Promotion" starter's heading block —
            // plain text (no {{trans}}), so it's visible in the canvas verbatim.
            const MARKER = 'Our seasonal sale is here';

            const config = await builder.readConfig();
            cleanupFormKey = config.formKey;

            // The module ships >= 7 block-native starters, emitted inline.
            expect(config.starters.length).toBeGreaterThanOrEqual(7);
            expect(config.starters.some((s) => s.code === 'Nebula Promotion')).toBe(true);

            // A seeded template auto-imports to a single (locked) raw block — a
            // NON-empty canvas, so applying a starter must confirm the replace.
            const templateId = await createEmailTemplate(page, config.formKey, {
                code: `pw-eb-starter-${Date.now()}`,
                subject: 'PW starter gallery',
                text: '<p>seed body</p>',
            });
            createdTemplateId = templateId;

            await builder.goto(templateId);
            await expect(builder.startersButton).toBeVisible();
            const baseCount = await builder.blocks().count();
            expect(baseCount).toBe(1);
            await expect(builder.stack).not.toContainText(MARKER);

            // Open the gallery: one card per emitted starter.
            await builder.openStarters();
            await expect(builder.starterCards()).toHaveCount(config.starters.length);
            await expect(builder.starterCard('Nebula Promotion')).toBeVisible();

            // Clicking a card over a non-empty canvas shows the inline replace
            // guard FIRST (a guard, not the only safety net — the apply is undoable).
            await builder.starterCard('Nebula Promotion').click();
            await expect(builder.startersConfirm).toBeVisible();
            await builder.startersConfirmApply.click();
            await expect(builder.startersModal).toBeHidden();

            // The canvas now holds the Promotion starter's content, and the apply
            // is ONE undoable step (Undo armed, dirty set).
            await expect(builder.stack).toContainText(MARKER);
            expect(await builder.blocks().count()).toBeGreaterThan(baseCount);
            expect(await builder.isDirty()).toBe(true);
            await expect(builder.undoButton).toBeEnabled();

            // Undo → the whole replace reverts in one step: back to the seeded raw
            // block, the starter content gone. Redo → it comes back.
            await builder.undo();
            await expect(builder.blocks()).toHaveCount(baseCount);
            await expect(builder.stack).not.toContainText(MARKER);
            await builder.redo();
            await expect(builder.stack).toContainText(MARKER);

            // Save persists the applied starter, and it round-trips on reload (a
            // real DB round-trip, not just the in-memory canvas).
            await builder.saveAndWaitClean();
            await builder.goto(templateId);
            await expect(builder.stack).toContainText(MARKER);
            expect(await builder.isDirty()).toBe(false);
        });
    });

    // ── Task 8: labelled + removable locked fragments · header/footer toggle ──
    // Fixtures here are torn down in afterEach (not only at the end of a passing
    // body): a test that failed before cleanup would orphan a pw-* template, and
    // orphans paginate the admin grid and cascade into OTHER tests' failures.
    test.describe('locked-fragment labels + header/footer include toggle', () => {
        const HEADER = '{{template config_path="design/email/header_template"}}';
        const FOOTER = '{{template config_path="design/email/footer_template"}}';
        const fixtures: Array<{ id: number; formKey: string }> = [];

        async function makeTemplate(
            page: Page,
            formKey: string,
            fields: { code: string; subject: string; text: string },
        ): Promise<number> {
            const id = await createEmailTemplate(page, formKey, fields);
            fixtures.push({ id, formKey });
            return id;
        }

        test.afterEach(async ({ page }) => {
            while (fixtures.length > 0) {
                const fixture = fixtures.pop()!;
                await deleteEmailTemplate(page, fixture.formKey, fixture.id);
            }
        });

        test('a decomposed {{layout}} fragment shows a "Dynamic section — Order items" card, removable via × and undoable', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-lockedlabel-${Date.now()}`,
                subject: 'PW locked fragment label',
                text: `${HEADER}\n<table><tr class="i"><td><p>{{trans "Hi %n" n=$c}}</p></td></tr><tr class="s"><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1); // auto-import: one raw block
            await page.getByTestId('email-decompose').click();

            // Decompose yields header(hidden) + copy(text) + raw({{layout}} row) +
            // footer(hidden); the one visible locked `raw` block IS the layout row.
            const locked = builder.blocksByType('raw').first();
            await expect(locked.locator('.eb-syslock')).toBeVisible();

            // It is now LABELLED by what it actually is — "Dynamic section — Order
            // items" (describeRawFragment maps the sales_email_order_items handle to
            // a friendly name) — not the generic "Original template" card, and never
            // the raw {{layout}} directive text.
            await expect(locked).toContainText('Dynamic section');
            await expect(locked).toContainText('Order items');
            await expect(locked).not.toContainText('{{layout');

            await expect(builder.blocksByType('raw')).toHaveCount(1);

            // A MULTI-block fragment carries the quick no-confirm × (eb-tool-remove),
            // not the confirmed trash delete — removing it drops a section, not the
            // whole email.
            await expect(locked.locator('[data-testid="eb-tool-remove"]')).toHaveCount(1);
            await expect(locked.locator('[data-testid="eb-tool-del"]')).toHaveCount(0);

            // Remove it via that × — no confirm; a locked fragment retypes nothing
            // and the drop is undoable.
            await builder.removeLockedFragment(locked);
            await expect(builder.blocksByType('raw')).toHaveCount(0);

            // Undo restores the exact fragment, still labelled "Order items".
            await builder.undo();
            await expect(builder.blocksByType('raw')).toHaveCount(1);
            await expect(builder.blocksByType('raw').first()).toContainText('Order items');
        });

        test('a LONE single-block import has no quick × — only a confirmed delete — so it can never be one-click-wiped', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-loneimport-${Date.now()}`,
                subject: 'PW lone import',
                text: '<div class="pw-lone-marker">Hello {{var customer.name}}</div>',
            });

            await builder.goto(templateId);
            // Auto-import: the whole template is ONE locked raw block (a plain fragment).
            await expect(builder.blocks()).toHaveCount(1);
            const lone = builder.block(0);
            await expect(lone).toHaveAttribute('data-el', 'raw');

            // It IS the entire imported template, so it must NOT carry the quick
            // no-confirm × (that would one-click-wipe 100% of it). It keeps the
            // CONFIRMED trash delete (eb-tool-del) instead.
            await expect(lone.locator('[data-testid="eb-tool-remove"]')).toHaveCount(0);
            await expect(lone.locator('[data-testid="eb-tool-del"]')).toHaveCount(1);
        });

        test('the header/footer toggle is hidden for an un-broken import, then drives per-template includes in the compiled email', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-chrometoggle-${Date.now()}`,
                subject: 'PW chrome toggle',
                text: `${HEADER}\n<p>{{trans "Hello there"}}</p>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1); // auto-import: one full-document raw block

            // A full-document single-raw import bakes the header/footer INSIDE the
            // raw block — nothing separable to toggle — so the strip is HIDDEN.
            await expect(builder.chromeToggle).toBeHidden();

            // Break into blocks: the strip appears with both includes ON (the doc
            // now holds a header + footer block, hidden on the canvas but present).
            await page.getByTestId('email-decompose').click();
            await expect(builder.chromeToggle).toBeVisible();
            await expect(builder.includeHeader).toBeChecked();
            await expect(builder.includeFooter).toBeChecked();

            // Drop the footer from THIS template, then save.
            await builder.includeFooter.uncheck();
            expect(await builder.isDirty()).toBe(true);
            await builder.saveAndWaitClean();

            // The compiled email_template.template_text (the real send path — see
            // the "compiled output" describe for the field/route rationale) now
            // OMITS the footer include but KEEPS the header include. Assert the
            // header (positive) FIRST: it proves the Alpine x-model hydration
            // finished, so the negative footer check runs against the real value,
            // not the pre-hydration empty string.
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const droppedText = page.locator('#nebula-field-template_text');
            await expect(droppedText).toHaveValue(/design\/email\/header_template/);
            await expect(droppedText).not.toHaveValue(/design\/email\/footer_template/);

            // Re-open the builder on the persisted doc: the strip is still visible
            // (a block-native doc), header still ON, footer now OFF — then re-add it.
            await builder.goto(templateId);
            await expect(builder.chromeToggle).toBeVisible();
            await expect(builder.includeHeader).toBeChecked();
            await expect(builder.includeFooter).not.toBeChecked();

            await builder.includeFooter.check();
            expect(await builder.isDirty()).toBe(true);
            await builder.saveAndWaitClean();

            // The footer include is back in the compiled output, header intact.
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const restoredText = page.locator('#nebula-field-template_text');
            await expect(restoredText).toHaveValue(/design\/email\/header_template/);
            await expect(restoredText).toHaveValue(/design\/email\/footer_template/);
        });

        test('toggling BOTH header and footer off keeps the strip visible so they can be re-added', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-chromeboth-${Date.now()}`,
                subject: 'PW chrome both off',
                text: `${HEADER}\n<table><tr><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await page.getByTestId('email-decompose').click();

            // Remove the only content block (the locked {{layout}} fragment),
            // leaving a doc of ONLY header+footer (both hidden on the canvas).
            // As the doc's only VISIBLE card it carries the CONFIRMED trash
            // delete (isLockedRawFragment counts visible blocks), not the
            // quick × — accept the confirm dialog and delete through it.
            const locked = builder.blocksByType('raw').first();
            page.once('dialog', (dialog) => void dialog.accept());
            await locked.hover();
            await locked.locator('[data-testid="eb-tool-del"]').click();
            await expect(builder.blocksByType('raw')).toHaveCount(0);
            await expect(builder.chromeToggle).toBeVisible();
            await expect(builder.includeHeader).toBeChecked();
            await expect(builder.includeFooter).toBeChecked();

            // Toggle BOTH off — this empties the document — yet the strip must STAY
            // visible (regression: an empty doc used to report "no chrome capability"
            // and hide the strip, stranding the author with no way to re-add chrome).
            await builder.includeHeader.uncheck();
            await builder.includeFooter.uncheck();
            await expect(builder.chromeToggle).toBeVisible();
            await expect(builder.includeHeader).not.toBeChecked();
            await expect(builder.includeFooter).not.toBeChecked();

            // Re-adding works from the still-visible strip.
            await builder.includeHeader.check();
            await expect(builder.includeHeader).toBeChecked();
            await expect(builder.chromeToggle).toBeVisible();
        });
    });

    test.describe('review fixes — partial chrome, link-pop Escape, lone-card delete', () => {
        const HEADER = '{{template config_path="design/email/header_template"}}';
        const FOOTER = '{{template config_path="design/email/footer_template"}}';
        const fixtures: Array<{ id: number; formKey: string }> = [];

        async function makeTemplate(
            page: Page,
            formKey: string,
            fields: { code: string; subject: string; text: string },
        ): Promise<number> {
            const id = await createEmailTemplate(page, formKey, fields);
            fixtures.push({ id, formKey });
            return id;
        }

        test.afterEach(async ({ page }) => {
            while (fixtures.length > 0) {
                const fixture = fixtures.pop()!;
                await deleteEmailTemplate(page, fixture.formKey, fixture.id);
            }
        });

        test('footer-only import: Break + Save keeps the footer include in template_text (confirmed data-loss repro)', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-footeronly-${Date.now()}`,
                subject: 'PW footer-only',
                text: `<table><tr><td><p>PW footer-only body</p></td></tr></table>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1); // auto-import: one raw block

            // Break must be offered: decompose now peels the footer-only chrome
            // into [text, footer]. (It used to collapse EVERYTHING into one text
            // block — the include and the table were destroyed on Break+Save.)
            const breakBtn = page.getByTestId('email-decompose');
            await expect(breakBtn).toBeVisible();
            await breakBtn.click();

            // Canvas: just the copy block — the footer block is hidden but held.
            await expect(builder.blocks()).toHaveCount(1);
            await expect(builder.block(0)).toHaveAttribute('data-el', 'text');

            await builder.saveAndWaitClean();

            // The REAL send path (email_template.template_text — see the
            // "compiled output" describe for the field/route rationale) still
            // carries the footer include. The pure-copy row re-renders as
            // builder text markup (the designed editing model), so assert the
            // include plus the wording, not table byte-equality.
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(
                /\{\{template config_path="design\/email\/footer_template"\}\}/,
            );
            await expect(templateText).toHaveValue(/PW footer-only body/);
        });

        test('link editor: Escape closes the pop but KEEPS the uncommitted typing session (confirmed session-wipe repro)', async ({
            builder,
            page,
        }) => {
            // Runs against a fresh builder session — nothing is saved.
            await builder.insert('text');
            await expect(builder.editbar).toBeVisible();

            const marker = 'PWLINKESC';
            await builder.activeEditRegion().click();
            await page.keyboard.type(marker);

            // Open the link editor from the inline toolbar…
            await page.locator('#ebLinkBtn').click();
            const linkPop = page.locator('#ebLinkPop');
            await expect(linkPop).toBeVisible();

            // …and Escape inside its (auto-focused) input. Only the pop may
            // close: the keydown must not bubble on to the global Escape
            // ladder, which would fall through to cancelInlineEdit() and
            // discard the whole uncommitted typing session (unrecoverable —
            // the confirmed data-loss path this pins shut).
            await page.keyboard.press('Escape');
            await expect(linkPop).not.toBeVisible();
            await expect(builder.editbar).toBeVisible();
            await expect(builder.activeEditRegion()).toContainText(marker);

            // Commit and verify the typed content survived into the block.
            await builder.commitTextEdit();
            await expect(builder.blocks().last()).toContainText(marker);
        });

        test('a plain-fragment single-raw import KEEPS its insert zones (only full documents suppress them)', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-plainfrag-${Date.now()}`,
                subject: 'PW plain fragment',
                text: '<div class="pw-frag">{{layout handle="sales_email_order_items"}}</div>',
            });

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1);
            await expect(builder.block(0)).toHaveAttribute('data-el', 'raw');

            // A plain fragment (no doctype/<html>/<body>, no chrome include) is
            // safe to add blocks around — the zones stay. This pins
            // isFullDocumentRaw inside renderStack's suppression guard.
            expect(await builder.insertZones().count()).toBeGreaterThan(0);

            // And Break is NOT offered: decomposing this atomic fragment hands
            // back the identical single raw block — clicking used to be a dirty
            // no-op that clobbered the pre-decompose snapshot (killing Revert).
            await expect(page.getByTestId('email-decompose')).toBeHidden();
        });

        test('the ONLY visible card of a [header, raw, footer] doc keeps the confirmed delete, never the quick ×', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-lonevisible-${Date.now()}`,
                subject: 'PW lone visible card',
                text: `${HEADER}\n<table><tr><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await page.getByTestId('email-decompose').click();

            // Decompose → [header(hidden), raw, footer(hidden)]: ONE visible card.
            await expect(builder.blocks()).toHaveCount(1);
            const card = builder.block(0);
            await expect(card).toHaveAttribute('data-el', 'raw');

            // Removing it would wipe everything the author can SEE, so it must
            // carry the CONFIRMED trash delete — the quick no-confirm × is only
            // for a fragment sitting alongside other visible blocks.
            await expect(card.locator('[data-testid="eb-tool-del"]')).toHaveCount(1);
            await expect(card.locator('[data-testid="eb-tool-remove"]')).toHaveCount(0);
        });
    });

    test.describe('Edit HTML (source editor for locked raw blocks)', () => {
        const HEADER = '{{template config_path="design/email/header_template"}}';
        const FOOTER = '{{template config_path="design/email/footer_template"}}';
        const STANDALONE =
            '<!doctype html><html><body><table><tr><td><p>PW standalone body</p></td></tr></table></body></html>';
        const fixtures: Array<{ id: number; formKey: string }> = [];

        async function makeTemplate(
            page: Page,
            formKey: string,
            fields: { code: string; subject: string; text: string },
        ): Promise<number> {
            const id = await createEmailTemplate(page, formKey, fields);
            fixtures.push({ id, formKey });
            return id;
        }

        test.afterEach(async ({ page }) => {
            while (fixtures.length > 0) {
                const fixture = fixtures.pop()!;
                await deleteEmailTemplate(page, fixture.formKey, fixture.id);
            }
        });

        test('a decomposed {{layout}} fragment is source-editable: the edit round-trips through undo/redo and lands in template_text with the directive intact', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-editsource-${Date.now()}`,
                subject: 'PW edit source',
                text: `${HEADER}\n<table><tr class="i"><td><p>{{trans "Hi %n" n=$c}}</p></td></tr>`
                    + `<tr class="s"><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1); // auto-import: one raw block
            await page.getByTestId('email-decompose').click();

            // The one visible locked card is the {{layout}} row (header/footer are
            // hidden, the copy row became an editable text block).
            const locked = builder.blocksByType('raw').first();
            await expect(locked).toContainText('Dynamic section');

            // Its source — never shown on the card itself — opens verbatim.
            await builder.openSourceEditor(locked);
            const original = await builder.sourceValue();
            expect(original).toContain('{{layout');

            const marker = '<!-- PWSRC -->';
            const edited = `${original}${marker}`;
            await builder.setSource(edited);
            await builder.applySourceEdit();

            // Still a locked, labelled card (the edit changed its source, not what
            // it IS) — and the document went dirty.
            await expect(builder.blocksByType('raw')).toHaveCount(1);
            await expect(builder.blocksByType('raw').first()).toContainText('Dynamic section');
            expect(await builder.isDirty()).toBe(true);

            // ONE undoable step: undo restores the prior source verbatim…
            await builder.undo();
            await builder.openSourceEditor(builder.blocksByType('raw').first());
            expect(await builder.sourceValue()).toBe(original);
            await builder.cancelSourceEdit();

            // …and redo reapplies exactly what was typed.
            await builder.redo();
            await builder.openSourceEditor(builder.blocksByType('raw').first());
            expect(await builder.sourceValue()).toBe(edited);
            await builder.cancelSourceEdit();

            await builder.saveAndWaitClean();

            // The REAL send path (email_template.template_text) carries the marker
            // AND the untouched {{layout}} directive: `raw` compiles as a
            // passthrough, so a source edit is the only thing that changed.
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(/<!-- PWSRC -->/);
            await expect(templateText).toHaveValue(/\{\{layout handle="sales_email_order_items"\}\}/);
        });

        test('a standalone HTML document offers Edit HTML — the one way in, since Break is hidden — and Cancel applies nothing', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-editsource-doc-${Date.now()}`,
                subject: 'PW standalone doc',
                text: STANDALONE,
            });

            await builder.goto(templateId);
            await expect(builder.blocks()).toHaveCount(1);
            const lone = builder.block(0);
            await expect(lone).toHaveAttribute('data-el', 'raw');

            // decomposeTemplate bails on a chrome-less full document, so Break is
            // hidden — which used to leave this card a dead end.
            await expect(page.getByTestId('email-decompose')).toBeHidden();
            await expect(builder.editSourceTool(lone)).toHaveCount(1);

            // The whole document, verbatim — doctype and all.
            await builder.openSourceEditor(lone);
            expect(await builder.sourceValue()).toBe(STANDALONE);

            // Cancel applies nothing, even after typing.
            await builder.setSource('<p>PW discarded</p>');
            await builder.cancelSourceEdit();
            expect(await builder.isDirty()).toBe(false);

            await builder.openSourceEditor(builder.block(0));
            expect(await builder.sourceValue()).toBe(STANDALONE);
            await builder.cancelSourceEdit();
        });

        /**
         * A decomposed [header, copy(text), raw({{layout}}), footer] document —
         * an EDITABLE copy block sitting beside a LOCKED fragment, which is what
         * both tests below need to exercise "an inline edit elsewhere on the
         * canvas". Returns the two visible cards.
         */
        async function decomposedCopyAndLockedFragment(
            builder: NebulaEmailBuilderPage,
            page: Page,
            code: string,
        ): Promise<{ templateId: number; copy: Locator; locked: Locator }> {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `${code}-${Date.now()}`,
                subject: 'PW edit-source inline guard',
                text: `${HEADER}\n<table><tr class="i"><td><p>PW copy row</p></td></tr>`
                    + `<tr class="s"><td>{{layout handle="sales_email_order_items"}}</td></tr></table>\n${FOOTER}`,
            });

            await builder.goto(templateId);
            await page.getByTestId('email-decompose').click();

            const copy = builder.blocksByType('text').first();
            const locked = builder.blocksByType('raw').first();
            await expect(copy).toContainText('PW copy row');
            await expect(locked).toContainText('Dynamic section');
            return { templateId, copy, locked };
        }

        test('Escape closes ONLY the source modal — from inside the textarea and from its Done button — and never touches an inline edit elsewhere', async ({
            builder,
            page,
        }) => {
            const { copy, locked } = await decomposedCopyAndLockedFragment(builder, page, 'pw-eb-editsource-esc');

            // Start a real inline edit on the copy block and type a marker.
            const marker = 'PWESCMARKER';
            await builder.openTextEditOn(copy);
            await builder.activeEditRegion().click();
            await page.keyboard.type(marker);

            // Open the source editor from the OTHER (locked) card by KEYBOARD —
            // no mousedown, so wireGlobalDismiss's auto-commit never runs and the
            // shell's own `if (editState) commitInlineEdit()` guard is the only
            // thing that can save the session (see openSourceEditor).
            await builder.openSourceEditorWithKeyboard(locked);

            // That guard fired: the typing is COMMITTED into the document (the
            // inline session is closed and the marker is on the canvas), not left
            // dangling on a contenteditable a later re-render would detach.
            await expect(builder.editbar).not.toBeVisible();
            await expect(builder.blocksByType('text').first()).toContainText(marker);
            const original = await builder.sourceValue();

            // Escape typed INSIDE the textarea. The handler stopPropagation()s, so
            // it never reaches the global ladder — whose terminal branch is
            // cancelInlineEdit() (the link-editor bug's exact shape).
            await builder.setSource('<div>PW discarded by Escape</div>');
            await builder.sourceTextarea.press('Escape');
            await expect(builder.sourceModal).toBeHidden();

            // Only the modal went: the committed marker is still on the canvas and
            // the locked block still holds its original source.
            await expect(builder.blocksByType('text').first()).toContainText(marker);
            await builder.openSourceEditor(builder.blocksByType('raw').first());
            expect(await builder.sourceValue()).toBe(original);

            // Escape from the Done button DOES bubble — and the ladder's FIRST
            // branch is this modal, so it closes that and nothing else.
            await builder.sourceDone.focus();
            await page.keyboard.press('Escape');
            await expect(builder.sourceModal).toBeHidden();
            await expect(builder.blocksByType('text').first()).toContainText(marker);
            await expect(builder.blocksByType('raw').first()).toContainText('Dynamic section');
        });

        test('a keyboard-opened source edit cannot strand a live inline edit — Done re-renders and the typed text is still there', async ({
            builder,
            page,
        }) => {
            const { templateId, copy, locked } =
                await decomposedCopyAndLockedFragment(builder, page, 'pw-eb-editsource-guard');

            const marker = 'PWGUARDMARKER';
            await builder.openTextEditOn(copy);
            await builder.activeEditRegion().click();
            await page.keyboard.type(marker);

            // Keyboard activation again — the path with NO mousedown to commit for us.
            await builder.openSourceEditorWithKeyboard(locked);

            // Now actually apply a source edit — by KEYBOARD again. Clicking Done
            // would fire a mousedown, which wireGlobalDismiss turns into a commit
            // of the live inline edit, papering over the very thing under test.
            // Done's renderStack() rebuilds the whole canvas: with no guard, this
            // is the moment the typed marker disappears (and a LATER
            // commitInlineEdit resurrects the detached region, clobbering
            // whatever came after).
            await builder.setSource(`${await builder.sourceValue()}<!-- PWGUARD -->`);
            await builder.applySourceEditWithKeyboard();

            await expect(builder.blocksByType('text').first()).toContainText(marker);

            // Both edits are in the document, so both reach the real send path.
            await builder.saveAndWaitClean();
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            const templateText = page.locator('#nebula-field-template_text');
            await expect(templateText).toHaveValue(new RegExp(marker));
            await expect(templateText).toHaveValue(/<!-- PWGUARD -->/);
        });
    });

    test.describe('Checks (pre-send lint panel)', () => {
        // A ONE-character typo of a REAL catalog code. The whole point of the
        // unknown-variable rule is that the catalog is the template's own
        // (`origTemplateCode` stamps entityType=`order`, so the server-side
        // VariableProvider lights up `order.increment_id`), which is what makes
        // the "did you mean" suggestion a real one rather than a guess.
        const TYPO = 'order.increment_idd';
        const fixtures: Array<{ id: number; formKey: string }> = [];

        async function makeTemplate(
            page: Page,
            formKey: string,
            fields: { code: string; subject: string; text: string; origTemplateCode?: string },
        ): Promise<number> {
            const id = await createEmailTemplate(page, formKey, fields);
            fixtures.push({ id, formKey });
            return id;
        }

        // Torn down in afterEach (not at the end of a passing body) so a failed
        // run never orphans a pw-* template into the grid.
        test.afterEach(async ({ page }) => {
            while (fixtures.length > 0) {
                const fixture = fixtures.pop()!;
                await deleteEmailTemplate(page, fixture.formKey, fixture.id);
            }
        });

        test('badges the real findings, lists them with a did-you-mean, never blocks Save, and clears each as it is fixed', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-checks-${Date.now()}`,
                subject: 'PW checks',
                text: `<p>Hello {{var ${TYPO}}}</p>`,
                origTemplateCode: 'sales_email_order_template',
            });

            await builder.goto(templateId);
            // The catalog the rule validates against is the REAL server-side one.
            const opened = await builder.readConfig();
            expect(opened.variables.map((v) => v.code)).toContain('order.increment_id');

            // The badge is already honest at `data-nebula-eb-ready` — boot seeds it
            // rather than leaving it a debounce tick behind. One finding so far:
            // the typo (the subject is set and there are no images or links yet).
            await expect(builder.checksCount).toHaveText('1');

            // An image block is created with no alt text — finding two.
            await builder.insert('image');
            await expect(builder.inspector).toBeVisible();
            await builder.closeInspector();
            await expect(builder.blocks()).toHaveCount(2); // the raw fragment + the image
            await expect(builder.checksCount).toHaveText('2');

            // Save is not gated on any of this — the panel is advice, and a
            // merchant with findings on screen must still be able to save.
            await builder.saveAndWaitClean();

            // An empty subject is finding three.
            await builder.setSubject('');
            await expect(builder.checksCount).toHaveText('3');

            await builder.openChecks();
            await expect(builder.checkRow('image-alt')).toHaveAttribute('data-level', 'warn');
            await expect(builder.checkRow('subject')).toHaveAttribute('data-level', 'warn');
            const varRow = builder.checkRow(`variable:${TYPO}`);
            await expect(varRow).toHaveAttribute('data-level', 'warn');
            await expect(varRow).toContainText('did you mean order.increment_id?');
            // The rules that came back clean still get their ✓ line — the panel is
            // a checklist, not an error list.
            await expect(builder.checkRow('size')).toHaveAttribute('data-level', 'ok');
            await expect(builder.checkRow('links')).toHaveAttribute('data-level', 'ok');
            await expect(builder.checkRows()).toHaveCount(5);
            await builder.closeChecks();

            // Fix the subject and the alt text: both findings go, live.
            await builder.setSubject('Your order');
            await builder.openFieldInspectorWithKeyboard(builder.blocksByType('image').first());
            await builder.setField('alt', 'Our logo');
            await builder.closeInspector();
            await expect(builder.checksCount).toHaveText('1');

            // Fix the typo through the locked fragment's only editing path.
            await builder.openSourceEditor(builder.blocksByType('raw').first());
            await builder.setSource('<p>Hello {{var order.increment_id}}</p>');
            await builder.applySourceEdit();

            // Nothing left to flag: the badge hides itself at zero.
            await expect(builder.checksCount).toBeHidden();
            await builder.openChecks();
            await expect(builder.checkRows()).toHaveCount(5);
            await expect(builder.checkRow('variables')).toHaveAttribute('data-level', 'ok');
            expect(await builder.checkRows().evaluateAll(
                (els) => els.map((el) => el.getAttribute('data-level')),
            )).toEqual(['ok', 'ok', 'ok', 'ok', 'ok']);
        });

        test('takes the front of the Escape ladder and pins the undo shortcut behind its backdrop', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-checks-esc-${Date.now()}`,
                subject: 'PW checks escape',
                text: '<p>PW checks escape body</p>',
            });

            await builder.goto(templateId);

            // One real undoable edit, so a stray Ctrl+Z would have something to eat.
            await builder.insert('image');
            await expect(builder.inspector).toBeVisible();
            await builder.closeInspector();
            await expect(builder.blocks()).toHaveCount(2);

            await builder.openChecks();

            // The panel registers in anyOverlayOpen(): focus sits on its × (not an
            // input), so nothing else would stop a reflex Ctrl+Z from undoing a doc
            // edit behind the backdrop.
            await page.keyboard.press('Control+z');
            await expect(builder.blocks()).toHaveCount(2);

            // Escape closes the panel and NOTHING else — the ladder's terminal
            // branch is cancelInlineEdit(), which must never be reached from here.
            await page.keyboard.press('Escape');
            await expect(builder.checksModal).toBeHidden();
            await expect(builder.blocks()).toHaveCount(2);

            // With the backdrop gone the shortcut works again.
            await page.keyboard.press('Control+z');
            await expect(builder.blocks()).toHaveCount(1);
        });
    });

    // ── Task 15: the "Used for" assignment panel ─────────────────────────────
    // These tests write REAL store configuration: the row they create decides
    // which template a live transactional email is built from. Every one of them
    // is restored in afterEach — with force, and BEFORE the fixture templates are
    // deleted — so a failure can never leave this dev store sending a pw-*
    // template, and never leaves a config row pointing at a deleted id. A
    // NON-DEFAULT store view is used wherever the install has one.
    test.describe('Used for (assignment panel)', () => {
        const ORDER_SLOT = 'sales_email/order/template';
        const fixtures: Array<{ id: number; formKey: string }> = [];
        const writtenConfig: Array<{ path: string; scope: string; scopeId: number; formKey: string }> = [];

        async function makeTemplate(
            page: Page,
            formKey: string,
            fields: { code: string; subject: string; text: string; origTemplateCode?: string },
        ): Promise<number> {
            const id = await createEmailTemplate(page, formKey, fields);
            fixtures.push({ id, formKey });
            return id;
        }

        /** POST the assignment endpoints directly — setup and teardown never go through the UI. */
        async function postAssignment(
            page: Page,
            url: string,
            formKey: string,
            body: Record<string, unknown>,
        ): Promise<Record<string, unknown>> {
            const res = await page.request.post(`${url}?form_key=${encodeURIComponent(formKey)}`, {
                timeout: 60_000,
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                data: { ...body, form_key: formKey },
            });
            return (await res.json()) as Record<string, unknown>;
        }

        interface AssignSlotState {
            path: string;
            state: string;
            exactRow: boolean;
            suggested: boolean;
            otherId: number | null;
        }

        /** The SERVER's view of one slot at one scope — the read-back every write is checked against. */
        async function readSlot(
            page: Page,
            loadUrl: string,
            formKey: string,
            args: { templateId: number; path: string; scope: string; scopeId: number },
        ): Promise<AssignSlotState> {
            const json = await postAssignment(page, loadUrl, formKey, {
                templateId: args.templateId,
                scope: args.scope,
                scopeId: args.scopeId,
            });
            const slots = (json.slots ?? []) as AssignSlotState[];
            const slot = slots.find((s) => s.path === args.path);
            expect(slot, `slot ${args.path} should be enumerated`).toBeTruthy();
            return slot!;
        }

        /** Track a (path, scope) this test wrote so afterEach can always put it back. */
        function trackConfig(path: string, scope: string, scopeId: number, formKey: string): void {
            writtenConfig.push({ path, scope, scopeId, formKey });
        }

        /** Switch the panel's scope selector and wait for ITS load to land. */
        async function selectScope(
            page: Page,
            builder: NebulaEmailBuilderPage,
            value: string,
        ): Promise<void> {
            await Promise.all([
                page.waitForResponse(
                    (r) => r.url().includes('/assignment/load') && r.request().method() === 'POST',
                ),
                builder.assignScope.selectOption(value),
            ]);
        }

        // Config FIRST (force, so a half-written state still clears), templates
        // second — the reverse order would leave a live config row pointing at a
        // deleted template id. Both loops are try/finally'd so a THROWING restore
        // can never skip the rest: a config POST that fails must still let every
        // other row be restored and every pw-* fixture be deleted, or one bad
        // response orphans templates that then cascade into other specs. The
        // first error is re-thrown at the end so the failure is still reported.
        test.afterEach(async ({ page }) => {
            const saveUrl = adminUrl('nebulaemail/assignment/save');
            let firstError: unknown = null;
            const attempt = async (fn: () => Promise<unknown>): Promise<void> => {
                try {
                    await fn();
                } catch (err) {
                    firstError ??= err;
                }
            };

            try {
                while (writtenConfig.length > 0) {
                    const entry = writtenConfig.pop()!;
                    await attempt(() => postAssignment(page, saveUrl, entry.formKey, {
                        action: 'unassign',
                        path: entry.path,
                        scope: entry.scope,
                        scopeId: entry.scopeId,
                        force: true,
                    }));
                }
            } finally {
                while (fixtures.length > 0) {
                    const fixture = fixtures.pop()!;
                    await attempt(() => deleteEmailTemplate(page, fixture.formKey, fixture.id));
                }
            }

            if (firstError !== null) {
                throw firstError;
            }
        });

        test('suggests the template’s natural slot, assigns it at a store view, and unassigns cleanly', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            test.skip(!config.assignmentUrls, 'assignmentUrls not emitted — bundle predates the Used for panel.');
            // NEEDS TWO STORE VIEWS, and says so rather than failing on an install with one.
            // Assignment is a per-store-view setting: this asserts a template assigned at one
            // view while another keeps its own, which cannot be expressed with a single view.
            // `email-design.spec.ts:50` already guards the same way — these two did not, so on a
            // single-view install they read as defects in the assignment panel and are not.
            // Seed a second store view and they run.
            test.skip(
                (await storeViewCount(page)) < 2,
                'needs at least two store views — assignment is per store view',
            );
            const urls = config.assignmentUrls!;

            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-assign-${Date.now()}`,
                subject: 'PW assignment',
                text: '<p>PW assignment body</p>',
                // Stamps the orig code the suggestion is derived from: the slot
                // whose config.xml default equals it is the natural one.
                origTemplateCode: 'sales_email_order_template',
            });

            // A NON-DEFAULT store view when the install has one, so the default
            // store's live order emails are never in play at all.
            const storeId = config.stores.find((s) => s.id !== config.defaultStoreId)?.id ?? config.defaultStoreId;
            trackConfig(ORDER_SLOT, 'stores', storeId, config.formKey);

            await builder.goto(templateId);

            // A brand-new template is used nowhere, and the badge says so.
            await expect(builder.assignButton).toBeVisible();
            await expect(builder.assignCount).toBeHidden();

            await builder.openAssign();
            await expect(builder.assignUsage).toContainText('Not used by any email setting');

            // The suggestion is pinned, and it is the order slot — not the guest one.
            await expect(builder.suggestedRows()).toHaveCount(1);
            await expect(builder.assignSuggested.locator('[data-testid="email-assign-row"]'))
                .toHaveAttribute('data-path', ORDER_SLOT);

            await selectScope(page, builder, `stores:${storeId}`);
            await expect(builder.assignRow(ORDER_SLOT)).toHaveAttribute('data-state', 'default');

            const result = await builder.assignAction(ORDER_SLOT);
            expect(result.ok, JSON.stringify(result)).toBe(true);

            // The panel re-read from the server rather than patching the row.
            await expect(builder.assignRow(ORDER_SLOT)).toHaveAttribute('data-state', 'this');
            await expect(builder.assignRow(ORDER_SLOT).locator('[data-testid="email-assign-state"]'))
                .toHaveText('This template');
            await expect(builder.assignRow(ORDER_SLOT).locator('[data-testid="email-assign-action"]'))
                .toHaveText('Unassign');
            await expect(builder.assignUsage).toContainText('Used in 1 place');
            await expect(builder.assignCount).toHaveText('1');

            // Server truth, independent of what the panel painted.
            const written = await readSlot(page, urls.load, config.formKey, {
                templateId, path: ORDER_SLOT, scope: 'stores', scopeId: storeId,
            });
            expect(written.state).toBe('this');
            expect(written.exactRow).toBe(true);
            expect(written.suggested).toBe(true);

            // …and the DEFAULT scope was never touched: a store-view assignment
            // must not become a global one.
            const atDefault = await readSlot(page, urls.load, config.formKey, {
                templateId, path: ORDER_SLOT, scope: 'default', scopeId: 0,
            });
            expect(atDefault.exactRow).toBe(false);

            // Unassign puts the store view back exactly where it started.
            const removed = await builder.assignAction(ORDER_SLOT);
            expect(removed.ok, JSON.stringify(removed)).toBe(true);

            await expect(builder.assignRow(ORDER_SLOT)).toHaveAttribute('data-state', 'default');
            await expect(builder.assignCount).toBeHidden();

            const afterRemove = await readSlot(page, urls.load, config.formKey, {
                templateId, path: ORDER_SLOT, scope: 'stores', scopeId: storeId,
            });
            expect(afterRemove.exactRow, 'the store-view config row must be gone').toBe(false);
        });

        test('refuses to replace another template’s assignment until the confirm is used', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            test.skip(!config.assignmentUrls, 'assignmentUrls not emitted — bundle predates the Used for panel.');
            // NEEDS TWO STORE VIEWS, and says so rather than failing on an install with one.
            // Assignment is a per-store-view setting: this asserts a template assigned at one
            // view while another keeps its own, which cannot be expressed with a single view.
            // `email-design.spec.ts:50` already guards the same way — these two did not, so on a
            // single-view install they read as defects in the assignment panel and are not.
            // Seed a second store view and they run.
            test.skip(
                (await storeViewCount(page)) < 2,
                'needs at least two store views — assignment is per store view',
            );
            const urls = config.assignmentUrls!;

            const stamp = Date.now();
            const incumbentId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-assign-incumbent-${stamp}`,
                subject: 'PW incumbent',
                text: '<p>PW incumbent body</p>',
                origTemplateCode: 'sales_email_order_template',
            });
            const challengerId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-assign-challenger-${stamp}`,
                subject: 'PW challenger',
                text: '<p>PW challenger body</p>',
                origTemplateCode: 'sales_email_order_template',
            });

            const storeId = config.stores.find((s) => s.id !== config.defaultStoreId)?.id ?? config.defaultStoreId;
            trackConfig(ORDER_SLOT, 'stores', storeId, config.formKey);

            // Pre-write the slot with the OTHER template, through the real endpoint.
            const seeded = await postAssignment(page, urls.save, config.formKey, {
                templateId: incumbentId, path: ORDER_SLOT, scope: 'stores', scopeId: storeId,
            });
            expect(seeded.ok, JSON.stringify(seeded)).toBe(true);

            await builder.goto(challengerId);
            await builder.openAssign();
            await selectScope(page, builder, `stores:${storeId}`);

            // The row names the incumbent rather than pretending the slot is free.
            await expect(builder.assignRow(ORDER_SLOT)).toHaveAttribute('data-state', 'other');
            await expect(builder.assignRow(ORDER_SLOT).locator('[data-testid="email-assign-state"]'))
                .toContainText(`pw-eb-assign-incumbent-${stamp}`);

            // A plain Assign is BLOCKED and writes nothing.
            const blocked = await builder.assignAction(ORDER_SLOT);
            expect(blocked.ok).toBe(false);
            expect(blocked.changed).toBe(false);
            await expect(builder.assignWarning).toBeVisible();
            await expect(builder.assignStatus).toHaveText('Confirm needed');

            const stillIncumbent = await readSlot(page, urls.load, config.formKey, {
                templateId: challengerId, path: ORDER_SLOT, scope: 'stores', scopeId: storeId,
            });
            expect(stillIncumbent.state).toBe('other');
            expect(stillIncumbent.otherId).toBe(incumbentId);

            // The confirm re-sends the same action with force.
            const [forced] = await Promise.all([
                page.waitForResponse(
                    (r) => r.url().includes('/assignment/save') && r.request().method() === 'POST',
                ),
                builder.assignForce.click(),
            ]);
            expect(((await forced.json()) as { ok?: boolean }).ok, 'the forced assign should succeed').toBe(true);

            await expect(builder.assignRow(ORDER_SLOT)).toHaveAttribute('data-state', 'this');
            await expect(builder.assignWarning).toBeHidden();

            const replaced = await readSlot(page, urls.load, config.formKey, {
                templateId: challengerId, path: ORDER_SLOT, scope: 'stores', scopeId: storeId,
            });
            expect(replaced.state).toBe('this');
        });

        test('the button is offered only for a saved template, and the panel takes the front of the Escape ladder', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            test.skip(!config.assignmentUrls, 'assignmentUrls not emitted — bundle predates the Used for panel.');
            // NEEDS TWO STORE VIEWS, and says so rather than failing on an install with one.
            // A brand-new session has no template id to assign, so the shell hides
            // the button rather than offering an action that could only fail.
            expect(config.templateId).toBeNull();
            expect(config.canAssign, 'the suite runs as a full-ACL admin').toBe(true);
            await expect(builder.assignButton).toBeHidden();

            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-assign-esc-${Date.now()}`,
                subject: 'PW assignment escape',
                text: '<p>PW assignment escape body</p>',
            });
            await builder.goto(templateId);
            await expect(builder.assignButton).toBeVisible();

            // One real undoable edit, so a stray Ctrl+Z behind the backdrop would
            // have something to eat.
            await builder.insert('image');
            await expect(builder.inspector).toBeVisible();
            await builder.closeInspector();
            await expect(builder.blocks()).toHaveCount(2);

            await builder.openAssign();

            // The panel registers in anyOverlayOpen(): focus sits on its × (not an
            // input), so nothing else would stop a reflex Ctrl+Z.
            await page.keyboard.press('Control+z');
            await expect(builder.blocks()).toHaveCount(2);

            // Escape closes the panel and NOTHING else — the ladder's terminal
            // branch is cancelInlineEdit(), which must never be reached from here.
            await page.keyboard.press('Escape');
            await expect(builder.assignModal).toBeHidden();
            await expect(builder.blocks()).toHaveCount(2);

            await page.keyboard.press('Control+z');
            await expect(builder.blocks()).toHaveCount(1);
        });

        test('filters the slot list without touching the server', async ({ builder, page }) => {
            const config = await builder.readConfig();
            test.skip(!config.assignmentUrls, 'assignmentUrls not emitted — bundle predates the Used for panel.');
            // NEEDS TWO STORE VIEWS, and says so rather than failing on an install with one.
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-assign-filter-${Date.now()}`,
                subject: 'PW assignment filter',
                text: '<p>PW assignment filter body</p>',
            });

            await builder.goto(templateId);
            await builder.openAssign();

            // openAssign() waits for the load RESPONSE; the repaint lands a tick
            // later, so poll rather than counting a DOM that has not been filled yet.
            const rows = builder.assignModal.locator('[data-testid="email-assign-row"]');
            await expect.poll(() => rows.count(), {
                message: 'the install should enumerate real email settings',
            }).toBeGreaterThan(10);
            const all = await rows.count();

            let loads = 0;
            page.on('response', (r) => {
                if (r.url().includes('/assignment/load')) loads += 1;
            });

            await builder.assignFilter.fill('reset password');
            await expect(rows).toHaveCount(1);
            await expect(rows).toHaveAttribute('data-path', 'customer/password/reset_password_template');

            await builder.assignFilter.fill('');
            await expect(rows).toHaveCount(all);
            expect(loads, 'filtering is local to the loaded rows').toBe(0);
        });
    });

    test.describe('layout elements (imagetext / columns / hero — flat-prop column presets)', () => {
        // Self-cleaning fixture (mirrors the Checks describe): every template
        // created here is torn down in afterEach so a FAILED run leaves no
        // pw-* orphan in the grid.
        const fixtures: Array<{ id: number; formKey: string }> = [];

        async function makeTemplate(
            page: Page,
            formKey: string,
            fields: { code: string; subject: string; text: string },
        ): Promise<number> {
            const id = await createEmailTemplate(page, formKey, fields);
            fixtures.push({ id, formKey });
            return id;
        }

        test.afterEach(async ({ page }) => {
            while (fixtures.length > 0) {
                const fixture = fixtures.pop()!;
                await deleteEmailTemplate(page, fixture.formKey, fixture.id);
            }
        });

        const esc = (s: string): string => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

        /** The stock admin edit page's template_text textarea (see the "compiled output" describe for the field/route rationale). */
        async function compiledTemplateText(page: Page, templateId: number): Promise<Locator> {
            await page.goto(adminUrl(`admin/email_template/edit/id/${templateId}/`), {
                waitUntil: 'domcontentloaded',
            });
            return page.locator('#nebula-field-template_text');
        }

        test('imagetext: Layout palette group → copy edit with a variable → side/split swap in canvas + preview → Save compiles the table → reload re-tokenizes chips', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-layout-imagetext-${Date.now()}`,
                subject: 'PW layout imagetext',
                text: '<p>seed</p>',
            });
            await builder.goto(templateId);

            // The palette is grouped: Content first, then Layout — and the three
            // new presets sit under Layout beside the conditional.
            await builder.insertZones().last().locator('.plus').click();
            await expect(builder.palette).toBeVisible();
            await expect(builder.palette.locator('[data-testid="eb-palette-group"]')).toHaveText(['Content', 'Layout']);
            for (const id of ['conditional', 'imagetext', 'columns', 'hero']) {
                await expect(builder.paletteGrid.locator(`button[data-el="${id}"]`)).toBeVisible();
            }
            await builder.paletteGrid.locator('button[data-el="imagetext"]').click();

            // A fields element: insertAt() auto-opens the inspector.
            await expect(builder.inspector).toBeVisible();
            await builder.setField('src', 'https://example.com/pic.png');
            await builder.setField('alt', 'Pic');
            await builder.setField('href', 'https://example.com');
            await builder.closeInspector();

            const card = builder.blocksByType('imagetext').first();
            // Default side/split: the 33% image cell first, the copy cell second.
            const cells = card.locator('.eb-paper td');
            await expect(cells).toHaveCount(2);
            await expect(cells.first()).toHaveAttribute('width', '33%');
            await expect(cells.nth(1)).toHaveAttribute('data-region', 'html');
            await expect(cells.nth(1)).toHaveAttribute('width', '67%');

            // Inline copy edit through the region cell — the shared editbar flow.
            const region = await builder.openLayoutRegionEdit(card, 'html');
            await region.fill('Ships free ');
            await builder.insertVariableInText('customer.name');
            await builder.commitTextEdit();
            await expect(builder.layoutRegion(card, 'html')).toContainText('Ships free {{var customer.name}}');

            // side/split via the inspector: the canvas card swaps live...
            await builder.openFieldInspectorWithKeyboard(card);
            await builder.setField('side', 'right');
            await builder.setField('split', '50-50');
            await builder.closeInspector();
            const swapped = card.locator('.eb-paper td');
            await expect(swapped.first()).toHaveAttribute('data-region', 'html');
            await expect(swapped.first()).toHaveAttribute('width', '50%');
            await expect(swapped.nth(1)).toHaveAttribute('width', '50%');
            // ...and the compiled preview follows. Asserted STRUCTURALLY (cell
            // order + width), not via data-region: the preview pipeline's
            // MaliciousCode::filter() ends in an HTMLPurifier pass on Mage-OS,
            // which strips non-standard attributes from the PREVIEW html only —
            // template_text (asserted below) keeps them.
            const previewRow = builder.previewBody().locator('tr', { hasText: 'Ships free' }).first();
            await expect(previewRow.locator('td').first()).toContainText('Ships free');
            await expect(previewRow.locator('td').first()).toHaveAttribute('width', '50%');

            await builder.saveAndWaitClean();

            // The live send path: email_template.template_text holds the
            // email-safe table with the swapped order and 50-50 widths.
            const templateText = await compiledTemplateText(page, templateId);
            await expect(templateText).toHaveValue(new RegExp(esc(
                '<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%"><tr>'
                + '<td data-region="html" width="50%" valign="top" style="padding:0 16px 0 0">',
            )));
            // A trailing space typed before the variable serializes as &nbsp;
            // (standard contenteditable behaviour — the same thing a text block
            // does), hence the alternation.
            await expect(templateText).toHaveValue(new RegExp(
                esc('Ships free') + '(?:&nbsp;| )' + esc('{{var customer.name}}'),
            ));
            await expect(templateText).toHaveValue(new RegExp(esc(
                '<td width="50%" valign="top"><a href="https://example.com">'
                + '<img src="https://example.com/pic.png" alt="Pic" style="display:block;width:100%"></a></td>'
                + '</tr></table>',
            )));

            // Reload: the block round-trips (type + props) and the copy comes
            // back re-tokenized into chips, not raw directive text.
            await builder.goto(templateId);
            const reloaded = builder.blocksByType('imagetext').first();
            await expect(reloaded).toHaveCount(1);
            await expect(builder.layoutRegion(reloaded, 'html').locator('.nebula-etok-var').first()).toBeVisible();
            await expect(builder.layoutRegion(reloaded, 'html')).toContainText('Ships free');
            await builder.openFieldInspectorWithKeyboard(reloaded);
            await expect(builder.inspectorField('src')).toHaveValue('https://example.com/pic.png');
            await expect(builder.inspectorField('side')).toHaveValue('right');
            await expect(builder.inspectorField('split')).toHaveValue('50-50');
            await builder.closeInspector();
            expect(await builder.isDirty()).toBe(false);
        });

        test('columns: BOTH regions edit independently, undo reverts only the last region edit, and Save compiles the positional widths', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-layout-columns-${Date.now()}`,
                subject: 'PW layout columns',
                text: '<p>seed</p>',
            });
            await builder.goto(templateId);

            await builder.insert('columns');
            await expect(builder.inspector).toBeVisible();
            await builder.setField('split', '67-33');
            await builder.closeInspector();

            const card = builder.blocksByType('columns').first();
            await expect(builder.layoutRegion(card, 'left')).toHaveAttribute('width', '67%');
            await expect(builder.layoutRegion(card, 'right')).toHaveAttribute('width', '33%');

            // Edit LEFT, commit; then RIGHT, commit — two separate history steps.
            const left = await builder.openLayoutRegionEdit(card, 'left');
            await left.fill('Opening hours');
            await builder.commitTextEdit();
            const right = await builder.openLayoutRegionEdit(card, 'right');
            await right.fill('Mon-Fri 9-17');
            await builder.commitTextEdit();

            await expect(builder.layoutRegion(card, 'left')).toHaveText('Opening hours');
            await expect(builder.layoutRegion(card, 'right')).toHaveText('Mon-Fri 9-17');

            // Undo reverts ONLY the last region edit (right back to its default
            // copy); the left edit survives. Redo restores it.
            await builder.undoButton.click();
            await expect(builder.layoutRegion(card, 'right')).toHaveText('Right column copy.');
            await expect(builder.layoutRegion(card, 'left')).toHaveText('Opening hours');
            await builder.redoButton.click();
            await expect(builder.layoutRegion(card, 'right')).toHaveText('Mon-Fri 9-17');

            await builder.saveAndWaitClean();
            const templateText = await compiledTemplateText(page, templateId);
            await expect(templateText).toHaveValue(new RegExp(esc(
                '<td data-region="left" width="67%" valign="top" style="padding:0 8px 0 0">Opening hours</td>'
                + '<td data-region="right" width="33%" valign="top" style="padding:0 0 0 8px">Mon-Fri 9-17</td>',
            )));
        });


        test('ghost-region containment: a pasted node carrying another cell\'s data-region never captures that cell\'s edits', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-layout-ghost-${Date.now()}`,
                subject: 'PW layout ghost containment',
                text: '<p>seed</p>',
            });
            await builder.goto(templateId);

            await builder.insert('columns');
            await expect(builder.inspector).toBeVisible();
            await builder.closeInspector();
            const card = builder.blocksByType('columns').first();

            // Plant the ghost through the REAL edit pipeline — the deterministic
            // equivalent of pasting a fragment that spanned both cells into the
            // LEFT one (the clipboard HTML carries the other cell's data-region
            // attribute, and sanitizeBlockHtml deliberately keeps data-*): set
            // the open left session's HTML to copy embedding a
            // data-region="right" node, then commit it like any edit.
            const left = await builder.openLayoutRegionEdit(card, 'left');
            await left.evaluate((el) => {
                el.innerHTML = 'Real left <span data-region="right">GHOST</span>';
            });
            await builder.commitTextEdit();
            // The ghost is now persisted left-cell copy, and in TREE ORDER it
            // precedes the real right cell — exactly the shape that used to win
            // a paper-wide first-match query.
            await expect(builder.layoutRegion(card, 'left')).toContainText('GHOST');

            // The REAL right cell must still be the edit surface for `right`
            // (pre-fix this times out: the ghost captured the wiring and the
            // real cell was silently uneditable) ...
            const right = await builder.openLayoutRegionEdit(card, 'right');
            await right.fill('Real right edited');
            await builder.commitTextEdit();

            // ... and the commit lands in props.right — the real column — while
            // the left cell, ghost included, is untouched.
            await expect(builder.layoutRegion(card, 'right')).toHaveText('Real right edited');
            await expect(builder.layoutRegion(card, 'left')).toContainText('Real left');
            await expect(builder.layoutRegion(card, 'left')).toContainText('GHOST');

            await builder.saveAndWaitClean();
            const templateText = await compiledTemplateText(page, templateId);
            // Compiled output: the ghost stays inert copy INSIDE the left cell;
            // the real right cell carries the edit.
            await expect(templateText).toHaveValue(new RegExp(esc(
                '<td data-region="left" width="50%" valign="top" style="padding:0 8px 0 0">'
                + 'Real left <span data-region="right">GHOST</span></td>'
                + '<td data-region="right" width="50%" valign="top" style="padding:0 0 0 8px">Real right edited</td>',
            )));
        });

        test('hero: heading + copy + CTA compile into ONE table honouring align, and the heading chip survives a reload', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-layout-hero-${Date.now()}`,
                subject: 'PW layout hero',
                text: '<p>seed</p>',
            });
            await builder.goto(templateId);

            await builder.insert('hero');
            await expect(builder.inspector).toBeVisible();
            await builder.setField('src', 'https://example.com/hero.png');
            await builder.setField('alt', 'Hero');
            await builder.setField('buttonLabel', 'Shop now');
            await builder.setField('buttonHref', 'https://example.com/shop');
            await builder.setField('align', 'left');
            await builder.closeInspector();

            const card = builder.blocksByType('hero').first();
            // align lands on every row's cell, live.
            await expect(builder.layoutRegion(card, 'heading')).toHaveAttribute('align', 'left');
            await expect(builder.layoutRegion(card, 'html')).toHaveAttribute('align', 'left');

            const heading = await builder.openLayoutRegionEdit(card, 'heading');
            await heading.fill('Welcome ');
            await builder.insertVariableInText('customer.name');
            await builder.commitTextEdit();
            const body = await builder.openLayoutRegionEdit(card, 'html');
            await body.fill('Your benefits await.');
            await builder.commitTextEdit();

            await builder.saveAndWaitClean();
            const templateText = await compiledTemplateText(page, templateId);
            await expect(templateText).toHaveValue(new RegExp(
                esc(
                    '<tr><td align="left" style="padding:0 0 16px">'
                    + '<img src="https://example.com/hero.png" alt="Hero" style="display:block;width:100%"></td></tr>'
                    + '<tr><td data-region="heading" align="left" '
                    + 'style="padding:0 0 8px;font-size:24px;line-height:32px;font-weight:bold">'
                    + 'Welcome',
                )
                // The trailing fill() space serializes as &nbsp; — see the
                // imagetext test above.
                + '(?:&nbsp;| )'
                + esc(
                    '{{var customer.name}}</td></tr>'
                    + '<tr><td data-region="html" align="left" style="padding:0 0 16px">Your benefits await.</td></tr>'
                    + '<tr><td align="left"><a href="https://example.com/shop" style="display:inline-block;',
                ),
            ));
            await expect(templateText).toHaveValue(new RegExp(esc('Shop now</a></td></tr></table>')));

            await builder.goto(templateId);
            const reloaded = builder.blocksByType('hero').first();
            await expect(reloaded).toHaveCount(1);
            await expect(builder.layoutRegion(reloaded, 'heading').locator('.nebula-etok-var').first()).toBeVisible();
            await expect(builder.layoutRegion(reloaded, 'html')).toHaveText('Your benefits await.');
        });

        test('checks integration: an imagetext with href "#" and no alt raises the existing image-alt and links warns', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-layout-checks-${Date.now()}`,
                subject: 'PW layout checks',
                text: '<p>seed</p>',
            });
            await builder.goto(templateId);

            await builder.insert('imagetext');
            await expect(builder.inspector).toBeVisible();
            await builder.setField('href', '#');
            // alt stays empty — that IS the finding.
            await builder.closeInspector();

            await expect(builder.checksCount).toHaveText('2');
            await builder.openChecks();
            await expect(builder.checkRow('image-alt')).toHaveAttribute('data-level', 'warn');
            await expect(builder.checkRow('links')).toHaveAttribute('data-level', 'warn');
            await builder.closeChecks();

            // Fix both through the inspector: the findings clear, live — the
            // same feedback loop the image/button rules already give.
            await builder.openFieldInspectorWithKeyboard(builder.blocksByType('imagetext').first());
            await builder.setField('alt', 'Team photo');
            await builder.setField('href', 'https://example.com/about');
            await builder.closeInspector();
            await expect(builder.checksCount).toBeHidden();
        });

        test('generic block interactions are unchanged for a layout card: duplicate, undo/redo, delete, and the DnD grip still arms dragging', async ({
            builder,
            page,
        }) => {
            const config = await builder.readConfig();
            const templateId = await makeTemplate(page, config.formKey, {
                code: `pw-eb-layout-generic-${Date.now()}`,
                subject: 'PW layout generic ops',
                text: '<p>seed</p>',
            });
            await builder.goto(templateId);

            await builder.insert('imagetext');
            await expect(builder.inspector).toBeVisible();
            await builder.closeInspector();
            await expect(builder.blocksByType('imagetext')).toHaveCount(1);

            // Duplicate: props copy over (the default copy region included).
            const cards = builder.blocksByType('imagetext');
            await builder.clickBlockTool(cards.first(), 'eb-tool-dup');
            await expect(cards).toHaveCount(2);
            await expect(builder.layoutRegion(cards.nth(1), 'html')).toContainText('Your text here.');

            // Undo/redo walk the duplicate like any other doc edit.
            await builder.undoButton.click();
            await expect(cards).toHaveCount(1);
            await builder.redoButton.click();
            await expect(cards).toHaveCount(2);

            // Delete an editable layout card: immediate (no system confirm).
            await builder.clickBlockTool(cards.nth(1), 'eb-tool-del');
            await expect(cards).toHaveCount(1);

            // DnD contract: the grip is present and a mousedown on it arms the
            // card's native draggable attribute (wireDrag in the shell). The
            // full native drag is deliberately not emulated here — see
            // NebulaEmailBuilderPage.reorder()'s doc comment.
            const card = cards.first();
            await card.hover();
            const grip = card.locator('[data-testid="eb-tool-grip"]');
            await expect(grip).toBeVisible();
            await grip.dispatchEvent('mousedown');
            await expect(card).toHaveAttribute('draggable', 'true');
            await grip.dispatchEvent('mouseup');
            await expect(card).not.toHaveAttribute('draggable', 'true');
        });
    });

});

/**
 * The reachable Mailpit HTTP API base, or null when neither dev host answers.
 * Tries the local port first, then the magebox host, mirroring the ambiguity
 * resolution in the task brief.
 */
async function reachableMailpitBase(page: Page): Promise<string | null> {
    for (const base of ['http://127.0.0.1:8025', 'http://mailpit.magebox.test']) {
        try {
            const res = await page.request.get(`${base}/api/v1/info`, { timeout: 3000 });
            if (res.ok()) {
                return base;
            }
        } catch {
            // Not reachable at this host — try the next.
        }
    }
    return null;
}
