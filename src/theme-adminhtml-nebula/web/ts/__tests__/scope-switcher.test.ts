import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const TEMPLATE = resolve(__dirname, '../../../Magento_Backend/templates/store/switcher.phtml');

interface ScopeSwitcher {
    switchScope(param: string, value: string, baseUrl: string): void;
}

/** Runs the inline script of the template and returns the query after one choice. */
function choose(current: string, param: string, value: string): Record<string, string> {
    const script = /<<<'SCRIPT'\n([\s\S]*?)\nSCRIPT;/.exec(readFileSync(TEMPLATE, 'utf8'))?.[1];
    if (!script) throw new Error('No inline script in store/switcher.phtml');

    const fakeWindow = { location: { href: '' } };
    const create = new Function('window', `${script}\nreturn nebulaScopeSwitcher;`)(fakeWindow) as (
        params: string[],
    ) => ScopeSwitcher;
    create(['store', 'group', 'website']).switchScope(
        param,
        value,
        `https://shop.test/admin/dashboard/index/key/abc/?dashboard_period=90${current}`,
    );

    return Object.fromEntries(new URL(fakeWindow.location.href).searchParams);
}

describe('store/switcher.phtml', () => {
    const scopes = ['store', 'group', 'website'];

    it.each(scopes.flatMap((from) => scopes.map((to) => [from, to])))(
        'a %s followed by a %s leaves only the last choice',
        (from, to) => {
            expect(choose(`&${from}=2`, to, '1')).toEqual({ dashboard_period: '90', [to]: '1' });
        },
    );

    it.each(scopes)('a %s followed by All Store Views leaves no choice', (from) => {
        expect(choose(`&${from}=2`, 'store', '')).toEqual({ dashboard_period: '90', store: '' });
    });

    it('cleans a URL that already carries several choices', () => {
        expect(choose('&store=2&group=3&website=1', 'website', '4')).toEqual({
            dashboard_period: '90',
            website: '4',
        });
    });
});
