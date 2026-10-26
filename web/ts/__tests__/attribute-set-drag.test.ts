/**
 * The two pieces of the attribute-set drag that are worth pinning.
 *
 * The gesture itself cannot be driven here (trap 37: Sortable listens for
 * intermediate `mousemove` events that the automation does not emit), so what
 * is tested is the contract the drop handler works to — the index arithmetic
 * and the DOM revert — with the indices Sortable reports.
 *
 * The revert is the part that is easy to get wrong and impossible to see in a
 * screenshot: `x-for` renders from a `<template>` that stays as the container's
 * first child, so `container.children[oldIndex]` is off by one against the
 * index Sortable counted over draggable items only.
 */

import { describe, expect, it } from 'vitest';
import { __attributeSetDrag } from '../components/catalog/attribute-set-editor';

const { restoreDragged, reorder } = __attributeSetDrag;

/** A group list as `x-for` leaves it: the template first, then the panels. */
function buildGroupList(ids: string[]): HTMLElement {
    const container = document.createElement('div');
    container.setAttribute('data-group-sort-container', '');
    container.appendChild(document.createElement('template'));
    for (const id of ids) {
        const panel = document.createElement('div');
        panel.setAttribute('data-group-id', id);
        container.appendChild(panel);
    }
    return container;
}

function groupIds(container: HTMLElement): string[] {
    return Array.from(container.querySelectorAll<HTMLElement>('[data-group-id]'))
        .map((el) => el.dataset['groupId'] ?? '');
}

describe('reorder', () => {
    it('moves an item down and shifts the ones it passes', () => {
        expect(reorder(['a', 'b', 'c', 'd'], 0, 2)).toEqual(['b', 'c', 'a', 'd']);
    });

    it('moves an item up', () => {
        expect(reorder(['a', 'b', 'c', 'd'], 3, 1)).toEqual(['a', 'd', 'b', 'c']);
    });

    it('returns the same array reference when nothing moves, so Alpine does not re-render', () => {
        const list = ['a', 'b'];
        expect(reorder(list, 1, 1)).toBe(list);
    });

    it('leaves the list alone for an index that is not in it', () => {
        const list = ['a', 'b'];
        expect(reorder(list, 5, 0)).toBe(list);
    });

    it('does not mutate its input', () => {
        const list = ['a', 'b', 'c'];
        reorder(list, 0, 2);
        expect(list).toEqual(['a', 'b', 'c']);
    });
});

describe('restoreDragged', () => {
    it('puts an item dragged downwards back at its original index', () => {
        const container = buildGroupList(['g1', 'g2', 'g3']);
        const moved = container.querySelector<HTMLElement>('[data-group-id="g1"]')!;

        // What Sortable leaves behind for a drag of g1 from index 0 to index 2.
        moved.remove();
        container.appendChild(moved);
        expect(groupIds(container)).toEqual(['g2', 'g3', 'g1']);

        restoreDragged(container, moved, '[data-group-id]', 0);

        expect(groupIds(container)).toEqual(['g1', 'g2', 'g3']);
    });

    it('puts an item dragged upwards back, counting past the x-for template', () => {
        const container = buildGroupList(['g1', 'g2', 'g3']);
        const moved = container.querySelector<HTMLElement>('[data-group-id="g3"]')!;

        moved.remove();
        container.insertBefore(moved, container.querySelector('[data-group-id="g1"]'));
        expect(groupIds(container)).toEqual(['g3', 'g1', 'g2']);

        restoreDragged(container, moved, '[data-group-id]', 2);

        expect(groupIds(container)).toEqual(['g1', 'g2', 'g3']);
        // The template is still the first child; nothing was inserted before it.
        expect(container.firstElementChild?.tagName).toBe('TEMPLATE');
    });

    it('appends when the original index was the end of the list', () => {
        const container = buildGroupList(['g1', 'g2']);
        const moved = container.querySelector<HTMLElement>('[data-group-id="g2"]')!;

        moved.remove();
        container.insertBefore(moved, container.querySelector('[data-group-id="g1"]'));

        restoreDragged(container, moved, '[data-group-id]', 1);

        expect(groupIds(container)).toEqual(['g1', 'g2']);
    });
});
