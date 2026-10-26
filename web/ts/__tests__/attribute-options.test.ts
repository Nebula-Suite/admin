/**
 * The option editor's order, add and remove, which the template used to carry as a second inline copy
 * (Siteation/Nebula-Admin#428). Position is what core saves as the option order.
 */

import { afterEach, describe, expect, it, vi } from 'vitest';
import { type AttributeOption, createAttributeOptions } from '../components/catalog/attribute-options';

function option(id: number, label: string, order: number): AttributeOption {
    return { id, label, sort_order: order, is_default: false, store_labels: {}, is_new: false, is_delete: false };
}

function editor() {
    return createAttributeOptions({ options: [option(49, 'Black', 1), option(50, 'Blue', 2), option(51, 'Brown', 3)] });
}

/** A tbody with one row per option id, in the given order. */
function rows(ids: Array<string | number>): HTMLElement {
    const tbody = document.createElement('tbody');
    tbody.innerHTML = ids.map((id) => `<tr data-option-id="${id}"></tr>`).join('');
    document.body.appendChild(tbody);

    return tbody;
}

/** The option at `index`, which the test has just put there. */
function nth(e: ReturnType<typeof createAttributeOptions>, index: number): AttributeOption {
    const found = e.options[index];
    if (!found) throw new Error('no option at ' + String(index));

    return found;
}

const order = (e: ReturnType<typeof editor>) => e.options.map((o) => `${o.label}:${o.is_delete ? 'x' : o.sort_order}`);

describe('attribute option editor', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('takes the order of the rows after a drag, and renumbers from 1', () => {
        const e = editor();
        e.applyDomOrder(rows([51, 49, 50]));

        expect(order(e)).toEqual(['Brown:1', 'Black:2', 'Blue:3']);
    });

    it('keeps a removed option out of the numbering and at the end, even though its row stays', () => {
        const e = editor();
        e.removeOption(0);
        e.applyDomOrder(rows([50, 49, 51]));

        expect(order(e)).toEqual(['Blue:1', 'Brown:2', 'Black:x']);
    });

    it('numbers an added option after the rest, and drops it outright when removed', () => {
        const e = editor();
        e.addOption();
        expect(order(e)).toEqual(['Black:1', 'Blue:2', 'Brown:3', ':4']);

        e.removeOption(3);
        expect(e.options).toHaveLength(3);
    });

    it('renumbers across a drag, a removal and an addition in one edit', () => {
        const e = editor();
        e.applyDomOrder(rows([51, 49, 50]));
        e.removeOption(1);
        e.addOption();

        expect(order(e)).toEqual(['Brown:1', 'Black:x', 'Blue:2', ':3']);
    });

    it('does not mutate the stored options it was given', () => {
        const stored = [option(49, 'Black', 1)];
        const e = createAttributeOptions({ options: stored });
        e.addOption();

        expect(stored).toHaveLength(1);
    });

    describe('on a new attribute, following the input type field', () => {
        afterEach(() => {
            delete (window as unknown as { Alpine?: unknown }).Alpine;
        });

        /** A fake Alpine whose effect runs once, reading a frontend_input model holding `value`. */
        function withTypeField(value: string | undefined): void {
            const models: Record<string, { value: string }> = value === undefined ? {} : { 'field:frontend_input': { value } };
            (window as unknown as { Alpine: unknown }).Alpine = {
                store: () => ({ get: (key: string) => models[key], register: () => undefined }),
                effect: (fn: () => void) => fn(),
            };
        }

        it.each([
            ['select', true],
            ['multiselect', true],
            ['text', false],
            ['swatch_visual', true],
            ['swatch_text', true],
        ])('is active for %s: %s', (type, active) => {
            withTypeField(type);
            const e = createAttributeOptions({ inputType: 'text', inputField: 'frontend_input' });
            e.init();

            expect(e.inputType).toBe(type);
            expect(e.active).toBe(active);
        });

        it('keeps the rendered type when told not to follow a field (a saved attribute)', () => {
            withTypeField('text');
            const e = createAttributeOptions({ inputType: 'select' });
            e.init();

            expect(e.active).toBe(true);
        });

        it('keeps the rendered type until the field registers', () => {
            withTypeField(undefined);
            const e = createAttributeOptions({ inputType: 'text', inputField: 'frontend_input' });
            e.init();

            expect(e.active).toBe(false);
        });
    });

    describe('posting, in the names core reads', () => {
        const stores = [{ id: 1, name: 'Default Store View', code: 'default' }];

        /** Each row of `serialized_options`, decoded the way PHP's parse_str reads it. */
        function rows(e: ReturnType<typeof createAttributeOptions>): Array<Array<[string, string]>> {
            const pairs = e.serialize();
            expect(pairs.map((p) => p.name)).toEqual(['serialized_options']);

            return (JSON.parse(String(pairs[0]?.value)) as string[]).map((row) => [...new URLSearchParams(row)]);
        }

        it('posts a dropdown row as option[...] and default[]', () => {
            const e = createAttributeOptions({
                inputType: 'select',
                stores,
                options: [{ ...option(49, 'Black', 1), is_default: true, store_labels: { 1: 'Zwart' } }],
            });

            expect(rows(e)).toEqual([[
                ['option[order][49]', '1'],
                ['default[]', '49'],
                ['option[value][49][0]', 'Black'],
                ['option[value][49][1]', 'Zwart'],
                ['option[delete][49]', ''],
            ]]);
        });

        it('posts a visual swatch row as optionvisual, defaultvisual and swatchvisual, stored swatch included', () => {
            const e = createAttributeOptions({
                inputType: 'swatch_visual',
                stores,
                options: [
                    { ...option(217, 'Red', 1), is_default: true, swatch: '#ff0000' },
                    { ...option(218, 'Stripes', 2), swatch: '/s/t/stripes.png' },
                ],
            });

            expect(rows(e)).toEqual([
                [
                    ['optionvisual[order][217]', '1'],
                    ['defaultvisual[]', '217'],
                    ['swatchvisual[value][217]', '#ff0000'],
                    ['optionvisual[value][217][0]', 'Red'],
                    ['optionvisual[value][217][1]', ''],
                    ['optionvisual[delete][217]', ''],
                ],
                [
                    ['optionvisual[order][218]', '2'],
                    ['swatchvisual[value][218]', '/s/t/stripes.png'],
                    ['optionvisual[value][218][0]', 'Stripes'],
                    ['optionvisual[value][218][1]', ''],
                    ['optionvisual[delete][218]', ''],
                ],
            ]);
        });

        it('posts a text swatch row as optiontext, defaulttext and swatchtext per store, admin first', () => {
            const e = createAttributeOptions({
                inputType: 'swatch_text',
                stores,
                options: [{ ...option(219, 'Small', 1), store_labels: { 1: 'Klein' }, swatch_text: { 0: 'S', 1: 'K' } }],
            });
            e.setDefault(0);

            expect(rows(e)).toEqual([[
                ['optiontext[order][219]', '1'],
                ['defaulttext[]', '219'],
                ['swatchtext[value][219][0]', 'S'],
                ['optiontext[value][219][0]', 'Small'],
                ['swatchtext[value][219][1]', 'K'],
                ['optiontext[value][219][1]', 'Klein'],
                ['optiontext[delete][219]', ''],
            ]]);
        });

        it('gives an added option core\'s option_ prefix and an empty swatch, and flags a removed stored one', () => {
            const e = createAttributeOptions({ inputType: 'swatch_visual', options: [option(217, 'Red', 1)] });
            e.addOption();
            nth(e, 1).label = 'Green';
            e.setColour(nth(e, 1), '#00ff00');
            e.removeOption(0);

            const posted = rows(e).map((row) => Object.fromEntries(row));
            expect(posted[0]?.['optionvisual[delete][217]']).toBe('1');
            expect(posted[1]).toMatchObject({
                'optionvisual[value][option_0][0]': 'Green',
                'swatchvisual[value][option_0]': '#00ff00',
                'optionvisual[delete][option_0]': '',
            });
        });

        it('keeps one default on a swatch attribute, as on a dropdown', () => {
            const e = createAttributeOptions({ inputType: 'swatch_visual', options: [option(1, 'A', 1), option(2, 'B', 2)] });
            e.setDefault(0);
            e.setDefault(1);

            expect(e.options.map((o) => o.is_default)).toEqual([false, true]);
        });

        it('posts nothing while the input type has no options', () => {
            const e = createAttributeOptions({ inputType: 'text', options: [option(1, 'A', 1)] });

            expect(e.serialize()).toEqual([]);
        });
    });

    describe('swatch image upload', () => {
        afterEach(() => {
            vi.unstubAllGlobals();
        });

        function fileEvent(): Event {
            const input = document.createElement('input');
            input.type = 'file';
            Object.defineProperty(input, 'files', { value: [new File(['x'], 'red.png', { type: 'image/png' })] });

            return { target: input } as unknown as Event;
        }

        it('stores the path core\'s upload answers with, and previews it', async () => {
            const fetchMock = vi.fn().mockResolvedValue({
                ok: true,
                json: () => Promise.resolve({ swatch_path: 'https://shop.test/media/attribute/swatch', file_path: '/r/e/red.png' }),
            });
            vi.stubGlobal('fetch', fetchMock);
            const e = createAttributeOptions({ inputType: 'swatch_visual', uploadUrl: '/swatches/iframe/show', formKey: 'fk' });
            e.addOption();

            await e.uploadSwatch(nth(e, 0), fileEvent());

            const body = (fetchMock.mock.calls[0]?.[1] as RequestInit).body as FormData;
            expect(body.get('form_key')).toBe('fk');
            expect(body.get('datafile')).toBeInstanceOf(File);
            expect(nth(e, 0).swatch).toBe('/r/e/red.png');
            expect(nth(e, 0).swatch_url).toBe('https://shop.test/media/attribute/swatch/r/e/red.png');
        });

        it('keeps the swatch and says why when the upload is refused', async () => {
            vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
                ok: true,
                json: () => Promise.resolve({ error: 'Disallowed file type.' }),
            }));
            const e = createAttributeOptions({ inputType: 'swatch_visual', options: [{ ...option(1, 'Red', 1), swatch: '#ff0000' }] });

            await e.uploadSwatch(nth(e, 0), fileEvent());

            expect(nth(e, 0).swatch).toBe('#ff0000');
            expect(nth(e, 0).swatch_error).toBe('Disallowed file type.');
        });
    });
});
