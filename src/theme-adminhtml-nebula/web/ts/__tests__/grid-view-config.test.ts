import { afterEach, describe, expect, it } from 'vitest';
import { buildViewConfig, gridUrlParam } from '../grid';

/**
 * Saved views capture sort and page size from the URL, and the grid puts them in TWO places.
 *
 * Anything the client sets rides the query string, because nested filter arrays cannot survive
 * Magento's path style. Anything the SERVER builds — every sort header, every pagination link, the
 * page-size select — is a `getUrl()` with a params array, which emits `/sort/title/dir/desc/`.
 *
 * Reading only `location.search` therefore saw nothing after any server-rendered navigation, which
 * is every way a person actually sorts a grid. A view saved after sorting captured no sort at all:
 * the merchant sorted, saved, re-applied, and the grid came back unsorted with nothing to say it
 * had dropped anything. These tests are about that path, which is why every one of them puts the
 * value where the server puts it.
 */

function at(url: string): void {
    window.history.replaceState({}, '', url);
}

afterEach(() => {
    at('/');
});

describe('gridUrlParam', () => {
    it('reads a value the client put in the query string', () => {
        at('/admin/cms/page/?sort=title&dir=desc');

        expect(gridUrlParam('sort')).toBe('title');
        expect(gridUrlParam('dir')).toBe('desc');
    });

    it('reads a value the server put in the route path', () => {
        at('/admin/cms/page/index/sort/title/dir/desc/page/1/pageSize/20/');

        expect(gridUrlParam('sort')).toBe('title');
        expect(gridUrlParam('dir')).toBe('desc');
        expect(gridUrlParam('pageSize')).toBe('20');
    });

    it('prefers the query string, which is what the client just set', () => {
        at('/admin/cms/page/index/dir/asc/?dir=desc');

        expect(gridUrlParam('dir')).toBe('desc');
    });

    it('answers null for a parameter that is in neither', () => {
        at('/admin/cms/page/index/sort/title/');

        expect(gridUrlParam('pageSize')).toBeNull();
    });

    it('does not mistake a route segment for a value', () => {
        // `page` is both a state key and, here, the controller name. A trailing-pair reader that
        // matched the first `page` it found would answer "index".
        at('/admin/cms/page/index/page/3/');

        expect(gridUrlParam('page')).toBe('3');
    });
});

describe('buildViewConfig', () => {
    it('captures a sort the server put in the path', () => {
        at('/admin/cms/page/index/sort/title/dir/desc/page/1/pageSize/20/');

        const cfg = buildViewConfig({}, []);

        expect(cfg.sort).toEqual({ field: 'title', direction: 'desc' });
        expect(cfg.pageSize).toBe(20);
    });

    it('captures a sort the client put in the query', () => {
        at('/admin/cms/page/?sort=identifier&dir=asc&pageSize=50');

        const cfg = buildViewConfig({}, []);

        expect(cfg.sort).toEqual({ field: 'identifier', direction: 'asc' });
        expect(cfg.pageSize).toBe(50);
    });

    it('omits sort entirely on an unsorted grid rather than emitting an empty one', () => {
        at('/admin/cms/page/');

        expect(buildViewConfig({ title: 'e' }, []).sort).toBeUndefined();
    });

    it('treats any direction that is not desc as ascending', () => {
        at('/admin/cms/page/index/sort/title/dir/sideways/');

        expect(buildViewConfig({}, []).sort).toEqual({ field: 'title', direction: 'asc' });
    });
});
