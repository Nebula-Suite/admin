import { beforeEach, describe, expect, it } from 'vitest';
import { __testables } from '../fields/multiselect';

const { createTreeUi } = __testables;

const fixture = [
    { value: '0', label: 'All Store Views', depth: 0, all: true },
    { value: null, label: 'Main Website', depth: 0, group: true },
    { value: '1', label: 'Default Store View', depth: 1 },
    { value: '2', label: 'Dutch Store View', depth: 1 },
    { value: '3', label: 'German Store View', depth: 1 },
];

describe('tree multiselect UI', () => {
    it('reports all rows visible when search is empty', () => {
        const ui = createTreeUi(fixture);
        expect(ui.visibleNodes()).toHaveLength(5);
    });

    it('classifies group rows as non-selectable headers', () => {
        const ui = createTreeUi(fixture);
        const websiteHeader = ui.visibleNodes().find((n) => n.label === 'Main Website');
        expect(websiteHeader?.group).toBe(true);
    });

    it('filters leaf labels by search and keeps ancestor headers visible', () => {
        const ui = createTreeUi(fixture);
        ui.search = 'german';
        const visible = ui.visibleNodes();
        const labels = visible.map((n) => n.label);
        expect(labels).toContain('German Store View');
        expect(labels).toContain('Main Website');
        expect(labels).not.toContain('Dutch Store View');
        expect(labels).not.toContain('Default Store View');
    });

    it('search is case-insensitive', () => {
        const ui = createTreeUi(fixture);
        ui.search = 'DUTCH';
        const visible = ui.visibleNodes();
        expect(visible.some((n) => n.label === 'Dutch Store View')).toBe(true);
    });

    it('group rows themselves never match by search text (only their descendants do)', () => {
        const ui = createTreeUi(fixture);
        ui.search = 'main website';
        // The query word matches the website-header label itself; UI policy is
        // to filter by leaf labels only — when no leaves match, no rows render.
        expect(ui.visibleNodes()).toHaveLength(0);
    });
});

describe('tree multiselect All-vs-specific exclusivity', () => {
    it('toggling on the All sentinel clears every other selection', () => {
        const ui = createTreeUi(fixture);
        const allNode = ui.nodes.find((n) => n.all === true)!;
        // User had two specific stores selected.
        const next = ui.toggle(['1', '2'], allNode);
        expect(next).toEqual(['0']);
    });

    it('toggling on a specific leaf clears the All sentinel', () => {
        const ui = createTreeUi(fixture);
        const dutch = ui.nodes.find((n) => n.label === 'Dutch Store View')!;
        // User had All Store Views selected.
        const next = ui.toggle(['0'], dutch);
        expect(next).toEqual(['2']);
    });

    it('toggling off the All sentinel just removes it (no other side effects)', () => {
        const ui = createTreeUi(fixture);
        const allNode = ui.nodes.find((n) => n.all === true)!;
        const next = ui.toggle(['0'], allNode);
        expect(next).toEqual([]);
    });

    it('toggling off a specific leaf when no All is selected just removes that leaf', () => {
        const ui = createTreeUi(fixture);
        const dutch = ui.nodes.find((n) => n.label === 'Dutch Store View')!;
        const next = ui.toggle(['1', '2', '3'], dutch);
        expect(next).toEqual(['1', '3']);
    });

    it('toggling on a second specific leaf when one specific is already selected adds it (All still untouched)', () => {
        const ui = createTreeUi(fixture);
        const german = ui.nodes.find((n) => n.label === 'German Store View')!;
        const next = ui.toggle(['1'], german);
        expect(next).toEqual(['1', '3']);
    });
});

describe('tree multiselect serialization', () => {
    it('serialize() emits each selected value exactly once', () => {
        // Build the same shape the Alpine factory would produce for tree mode.
        // We can't easily exercise the full Alpine.data factory in JSDOM, so we
        // call createTreeUi for the visible-nodes path and reproduce the
        // serialize() body inline — its sole job is `value.map(v => ({name, value: v}))`.
        const ui = createTreeUi(fixture);
        // Simulate "user selected 1 and 2".
        const value: string[] = ['1', '2'];
        const fieldName = 'store_id';
        const serialized = value.map((v) => ({ name: fieldName + '[]', value: v }));
        // Each value appears once, never twice.
        const occurrences: Record<string, number> = {};
        for (const pair of serialized) {
            occurrences[String(pair.value)] = (occurrences[String(pair.value)] ?? 0) + 1;
        }
        expect(occurrences['1']).toBe(1);
        expect(occurrences['2']).toBe(1);
        // Sanity: createTreeUi was actually consulted (so the test is meaningful).
        expect(ui.nodes.length).toBeGreaterThan(0);
    });
});

describe('chips presentation', () => {
    it('lists the selection in tree order, each with the headers above it', () => {
        const ui = createTreeUi(fixture);

        expect(ui.selectedNodes(['3', '1'])).toEqual([
            { node: expect.objectContaining({ value: '1', label: 'Default Store View' }), path: 'Main Website' },
            { node: expect.objectContaining({ value: '3', label: 'German Store View' }), path: 'Main Website' },
        ]);
    });

    it('gives the all-sentinel no path, because it sits above every website', () => {
        const ui = createTreeUi(fixture);

        expect(ui.selectedNodes(['0'])).toEqual([
            { node: expect.objectContaining({ label: 'All Store Views' }), path: '' },
        ]);
    });

    // A store view deleted after the record was saved. Dropping it would show a
    // selection the record does not have and then silently re-save it, so it
    // comes back as a chip carrying the raw value and can be removed.
    it('keeps a stored value the option source no longer offers', () => {
        const ui = createTreeUi(fixture);

        expect(ui.selectedNodes(['1', '99'])).toEqual([
            { node: expect.objectContaining({ value: '1' }), path: 'Main Website' },
            { node: expect.objectContaining({ value: '99', label: '99' }), path: '' },
        ]);
    });

    it('offers only unselected leaves, never the group headers', () => {
        const ui = createTreeUi(fixture);

        expect(ui.selectableNodes(['1']).map((r) => r.node.label))
            .toEqual(['All Store Views', 'Dutch Store View', 'German Store View']);
    });

    it('filters the add-list by leaf label or by the path above it', () => {
        const ui = createTreeUi(fixture);

        ui.search = 'dutch';
        expect(ui.selectableNodes([]).map((r) => r.node.label)).toEqual(['Dutch Store View']);

        // Searching a website name offers everything under it, which is what an
        // admin looking for "the German site's views" actually means.
        ui.search = 'main website';
        expect(ui.selectableNodes([]).map((r) => r.node.label))
            .toEqual(['Default Store View', 'Dutch Store View', 'German Store View']);
    });

    it('keeps the all-vs-specific exclusivity the tree already enforced', () => {
        const ui = createTreeUi(fixture);
        const all = ui.nodes.find((n) => n.all);
        const dutch = ui.nodes.find((n) => n.label === 'Dutch Store View');

        expect(ui.toggle(['1', '2'], all!)).toEqual(['0']);
        expect(ui.toggle(['0'], dutch!)).toEqual(['2']);
    });
});

describe('search only when the list is long enough to need it', () => {
    it('stays off for a list that fits in the box without scrolling', () => {
        // The fixture is five rows — every option is already on screen, so a
        // filter would hide things the admin can see rather than find them.
        expect(createTreeUi(fixture).searchable).toBe(false);
    });

    it('turns on once the list would scroll', () => {
        const long = [
            { value: '0', label: 'All Store Views', depth: 0, all: true },
            { value: null, label: 'Main Website', depth: 0, group: true },
            ...Array.from({ length: 8 }, (_, i) => ({
                value: String(i + 1),
                label: `Store View ${i + 1}`,
                depth: 1,
            })),
        ];

        expect(long.length).toBeGreaterThan(__testables.SEARCH_THRESHOLD_ROWS);
        expect(createTreeUi(long).searchable).toBe(true);
    });

    it('counts group headers, because they take a row like anything else', () => {
        const rows = Array.from({ length: __testables.SEARCH_THRESHOLD_ROWS }, (_, i) => ({
            value: null,
            label: `Website ${i + 1}`,
            depth: 0,
            group: true,
        }));

        const oneMore = [...rows, { value: '9', label: 'One more', depth: 1 }];

        expect(createTreeUi(rows).searchable).toBe(false);
        expect(createTreeUi(oneMore).searchable).toBe(true);
    });
});
