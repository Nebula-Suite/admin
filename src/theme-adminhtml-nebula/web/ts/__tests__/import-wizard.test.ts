import { describe, expect, it } from 'vitest';
import { createImportWizard, extractResponse, stripCoreImportButton } from '../components/import-wizard';

/**
 * The interesting part is reading core's response. It is not JSON: it is a
 * `<script>` calling `top.varienImport.postToFrameComplete({...})`, and the
 * payload contains rendered HTML — so the braces inside it are why this walks
 * to the matching brace instead of regexing.
 */
describe('extractResponse', () => {
    it('reads the payload out of the script core returns', () => {
        const html = '<script>\n//<![CDATA[\n    top.varienImport.postToFrameComplete('
            + '{"show":["import_validation_container"],"value":{"_import_ids":[7,8]}});\n//]]>\n</script>';

        expect(extractResponse(html)).toEqual({
            show: ['import_validation_container'],
            value: { _import_ids: [7, 8] },
        });
    });

    it('survives braces inside the rendered messages HTML', () => {
        const html = 'postToFrameComplete({"innerHTML":{"import_validation_messages":'
            + '"<div style=\\"a{b}\\">ok</div>"}})';
        const parsed = extractResponse(html) as { innerHTML: Record<string, string> };

        expect(parsed.innerHTML.import_validation_messages).toBe('<div style="a{b}">ok</div>');
    });

    it('returns null for a response it cannot read', () => {
        expect(extractResponse('<html>a session expiry page</html>')).toBeNull();
        expect(extractResponse('postToFrameComplete({not json})')).toBeNull();
    });
});

describe('stripCoreImportButton', () => {
    it('removes the button that calls an object this page does not have', () => {
        const html = 'File is valid!&nbsp;<button onclick="varienImport.startImport(\'/url\', \'import_file\');"'
            + ' class="scalable save" type="button"><span><span><span>Import</span></span></span></button>';

        const stripped = stripCoreImportButton(html);

        expect(stripped).not.toContain('varienImport');
        expect(stripped).not.toContain('<button');
        expect(stripped).toContain('File is valid!');
    });

    it('leaves messages without one alone', () => {
        const html = '<div>Checked rows: 1</div>';
        expect(stripCoreImportButton(html)).toBe(html);
    });
});

describe('createImportWizard', () => {
    const behaviours = {
        catalog_product: {
            options: [{ value: 'append', label: 'Add/Update' }],
            notes: { append: 'Products are added.' },
        },
        customer: { options: [{ value: 'delete', label: 'Delete' }], notes: {} },
    };

    it('swaps the behaviour options when the entity changes', () => {
        const w = createImportWizard({ behaviours, sampleUrlTemplate: '/download/--entity--' });
        w.entity = 'catalog_product';
        w.onEntityChange();

        expect(w.behaviorOptions).toEqual([{ value: 'append', label: 'Add/Update' }]);
        expect(w.behavior).toBe('append');
        expect(w.behaviorNote).toBe('Products are added.');
        expect(w.sampleUrl).toBe('/download/catalog_product');
    });

    /**
     * A check applies to the file that was checked. Changing anything about
     * what would be imported has to take the Import button away again, or the
     * second step imports something the first never validated.
     */
    it('withdraws the import step when the entity changes', () => {
        const w = createImportWizard({ behaviours });
        w.canImport = true;
        w.resultHtml = 'File is valid!';

        w.entity = 'customer';
        w.onEntityChange();

        expect(w.canImport).toBe(false);
        expect(w.resultHtml).toBe('');
    });

    it('withdraws it when only the behaviour changes', () => {
        const w = createImportWizard({ behaviours });
        w.entity = 'catalog_product';
        w.onEntityChange();
        w.canImport = true;

        w.behavior = 'delete';
        w.onBehaviorChange();

        expect(w.canImport).toBe(false);
    });
});
