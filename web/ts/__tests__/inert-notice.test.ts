import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { groupInertCalls, installInertNotice } from '../components/inert-notice';

describe('installInertNotice — the per-user pill for swallowed legacy calls', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        window.NebulaInertCalls = [];
        window.Nebula = { developerMode: true, inertNotice: true };
    });

    afterEach(() => {
        delete window.NebulaInertCalls;
        delete window.Nebula;
        vi.restoreAllMocks();
    });

    it('renders nothing when no call was swallowed', () => {
        installInertNotice();
        expect(document.getElementById('nebula-inert-notice')).toBeNull();
    });

    it('summarises calls recorded before the bundle loaded and the ones that follow', () => {
        window.NebulaInertCalls = [{ shim: 'Fieldset.toggleCollapse()', caller: 'x' }];
        installInertNotice();

        const pill = document.getElementById('nebula-inert-notice');
        expect(pill?.textContent).toContain('1 legacy call(s)');
        expect(pill?.textContent).toContain('Fieldset.toggleCollapse()');

        window.NebulaInertCalls.push({ shim: 'fireEvent()', caller: 'y' });
        document.dispatchEvent(new CustomEvent('nebula:inert-shim'));

        expect(document.getElementById('nebula-inert-notice')?.textContent).toContain('2 legacy call(s)');
        expect(document.getElementById('nebula-inert-notice')?.textContent).toContain('fireEvent()');
        expect(document.querySelectorAll('#nebula-inert-notice')).toHaveLength(1);
    });

    // #325. Both directions are asserted, because a gate that only ever says no
    // passes every "is it hidden" test while being broken.
    it('stays silent when this administrator switched the pill off, even in developer mode', () => {
        window.Nebula = { developerMode: true, inertNotice: false };
        window.NebulaInertCalls = [{ shim: 'require()', caller: 'x' }];

        installInertNotice();
        document.dispatchEvent(new CustomEvent('nebula:inert-shim'));

        expect(document.getElementById('nebula-inert-notice')).toBeNull();
    });

    it('renders when this administrator switched the pill on outside developer mode', () => {
        window.Nebula = { developerMode: false, inertNotice: true };
        window.NebulaInertCalls = [{ shim: 'require()', caller: 'x' }];

        installInertNotice();

        expect(document.getElementById('nebula-inert-notice')?.textContent).toContain('1 legacy call(s)');
    });

    it('falls back to developer mode when the page emits no preference', () => {
        window.Nebula = { developerMode: false };
        window.NebulaInertCalls = [{ shim: 'require()', caller: 'x' }];
        installInertNotice();
        expect(document.getElementById('nebula-inert-notice')).toBeNull();

        document.body.innerHTML = '';
        window.Nebula = { developerMode: true };
        installInertNotice();
        expect(document.getElementById('nebula-inert-notice')).not.toBeNull();
    });

    it('counts repeats per shim instead of listing one name many times', () => {
        window.NebulaInertCalls = [
            { shim: 'toggleValueElements()', caller: 'a' },
            { shim: 'toggleValueElements()', caller: 'a' },
            { shim: 'toggleValueElements()', caller: 'a' },
            { shim: 'require()', caller: 'b' },
        ];

        installInertNotice();

        const text = document.getElementById('nebula-inert-notice')?.textContent ?? '';
        expect(text).toContain('4 legacy call(s)');
        expect(text).toContain('toggleValueElements() x3');
        expect(text).toContain('require()');
        expect(text).not.toContain('require() x');
    });

    it('dumps the grouped breakdown, not the raw ledger, when the pill is clicked', () => {
        const table = vi.spyOn(console, 'table').mockImplementation(() => {});
        window.NebulaInertCalls = [
            { shim: 'fireEvent()', caller: 'a' },
            { shim: 'fireEvent()', caller: 'a' },
        ];

        installInertNotice();
        document.getElementById('nebula-inert-notice')?.dispatchEvent(new MouseEvent('click'));

        expect(table).toHaveBeenCalledWith([{ shim: 'fireEvent()', caller: 'a', count: 2 }]);
    });
});

describe('groupInertCalls', () => {
    it('groups by shim and call site and orders by count', () => {
        expect(
            groupInertCalls([
                { shim: 'require()', caller: 'one' },
                { shim: 'require()', caller: 'two' },
                { shim: 'require()', caller: 'two' },
            ]),
        ).toEqual([
            { shim: 'require()', caller: 'two', count: 2 },
            { shim: 'require()', caller: 'one', count: 1 },
        ]);
    });
});
