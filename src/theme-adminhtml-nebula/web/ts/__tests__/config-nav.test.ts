import { describe, expect, it } from 'vitest';
import { createConfigNav } from '../components/config-nav';

/**
 * The Configuration page's accordion and search. This behaviour is not new — it
 * ran as an inline `<script>` in tabs.phtml — so these tests pin what the page
 * already did, before the placement question (P5) changes anything around it.
 */

const config = {
    tabs: [
        {
            label: 'General',
            hasActive: true,
            sections: [
                { label: 'General', url: '#general', active: true },
                { label: 'Web', url: '#web', active: false },
                { label: 'Currency Setup', url: '#currency', active: false },
            ],
        },
        {
            label: 'Advanced',
            hasActive: false,
            sections: [
                { label: 'Admin', url: '#admin', active: false },
                { label: 'System', url: '#system', active: false },
            ],
        },
    ],
};

describe('createConfigNav', () => {
    it('opens the group holding the section being edited, and only that one', () => {
        const nav = createConfigNav(config);
        expect(nav.openTabs).toEqual([0]);
        expect(nav.isOpen(0)).toBe(true);
        expect(nav.isOpen(1)).toBe(false);
    });

    it('toggles a group open and shut', () => {
        const nav = createConfigNav(config);
        nav.toggle(1);
        expect(nav.isOpen(1)).toBe(true);
        nav.toggle(1);
        expect(nav.isOpen(1)).toBe(false);
    });

    it('needs more than one character before it counts as searching', () => {
        const nav = createConfigNav(config);
        nav.search = 'w';
        expect(nav.searching).toBe(false);
        nav.search = 'we';
        expect(nav.searching).toBe(true);
    });

    it('opens every group while searching, and closes them again after', () => {
        const nav = createConfigNav(config);
        nav.search = 'admin';
        expect(nav.isOpen(0)).toBe(true);
        expect(nav.isOpen(1)).toBe(true);
        nav.search = '';
        expect(nav.isOpen(1)).toBe(false);
    });

    it('refuses to toggle while searching, so a group cannot be shut over a hit', () => {
        const nav = createConfigNav(config);
        nav.search = 'admin';
        nav.toggle(0);
        expect(nav.openTabs).toEqual([0]);
    });

    it('hides a group whose sections all miss, and the sections that miss', () => {
        const nav = createConfigNav(config);
        nav.search = 'currency';
        expect(nav.isTabVisible(0)).toBe(true);
        expect(nav.isTabVisible(1)).toBe(false);
        expect(nav.isSectionVisible('Currency Setup')).toBe(true);
        expect(nav.isSectionVisible('Web')).toBe(false);
    });

    it('matches case-insensitively', () => {
        const nav = createConfigNav(config);
        nav.search = 'CURR';
        expect(nav.isSectionVisible('Currency Setup')).toBe(true);
    });

    it('shows everything when not searching', () => {
        const nav = createConfigNav(config);
        expect(nav.isTabVisible(1)).toBe(true);
        expect(nav.isSectionVisible('anything at all')).toBe(true);
    });
});
