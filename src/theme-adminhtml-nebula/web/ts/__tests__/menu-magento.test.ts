import { afterEach, describe, expect, it, vi } from 'vitest';
import { createNebulaMenuMagento } from '../components/menu';

/**
 * Starts the rail component inside a sidebar.
 * @param wide Whether the viewport fits flyouts beside the rail.
 * @returns The component and the sidebar that scrolls.
 */
function mount(wide: boolean) {
    vi.stubGlobal('matchMedia', () => ({ matches: wide }));
    document.body.innerHTML = '<aside class="nebula-sidebar"><div></div></aside>';
    const sidebar = document.querySelector<HTMLElement>('.nebula-sidebar')!;
    const component = Object.assign(createNebulaMenuMagento(), {
        $root: sidebar.firstElementChild,
        $refs: {},
        $nextTick: (callback: () => void) => callback(),
    });
    component.init();
    component.openId = 'sales';
    return { component, sidebar };
}

describe('nebulaMenuMagento', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('closes a flyout beside the rail when the rail scrolls', () => {
        const { component, sidebar } = mount(true);
        sidebar.dispatchEvent(new Event('scroll'));
        expect(component.isOpen('sales')).toBe(false);
    });

    it('keeps a flyout inside the drawer open when the drawer scrolls or resizes', () => {
        const { component, sidebar } = mount(false);
        sidebar.dispatchEvent(new Event('scroll'));
        window.dispatchEvent(new Event('resize'));
        expect(component.isOpen('sales')).toBe(true);
    });

    it('ignores hover and focus in the drawer, and toggles a section on click', () => {
        vi.useFakeTimers();
        const { component } = mount(false);
        component.scheduleClose();
        vi.runAllTimers();
        for (const type of ['mouseenter', 'focus']) component.open('catalog', new Event(type));
        expect(component.isOpen('sales')).toBe(true);

        component.open('catalog', new Event('click'));
        expect(component.isOpen('catalog')).toBe(true);
        component.open('catalog', new Event('click'));
        expect(component.openId).toBeNull();
        vi.useRealTimers();
    });

    it('opens a section beside the rail on hover', () => {
        const { component } = mount(true);
        component.open('catalog', new Event('mouseenter'));
        expect(component.isOpen('catalog')).toBe(true);
    });
});
