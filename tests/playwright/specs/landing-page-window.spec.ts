import { test, expect, APIRequestContext } from '@playwright/test';
import { execFileSync } from 'child_process';
import * as path from 'path';

/**
 * A landing page outside its campaign window (#610).
 *
 * An ended or not yet live page that names a destination sends shoppers there with the status the
 * merchant chose, and one that names none still answers not found. Asserted on the raw response
 * with redirects off, because a followed redirect would turn a wrong status into a 200 and hide it.
 *
 * `fixtures/landing-page-window.php` saves the three pages through the repository, so their
 * url_rewrite rows exist exactly as an admin save writes them, and deletes them afterwards.
 */
const FIXTURE = path.resolve(__dirname, '../fixtures/landing-page-window.php');

type WindowPage = { id: number; url: string };
type Fixture = { pages: Record<'ended' | 'upcoming' | 'ended_plain', WindowPage>; target: string };

let fixture: Fixture | undefined;

/**
 * Runs the fixture script and returns its last line of output.
 *
 * @param {string[]} args
 * @returns {string}
 */
function runFixture(args: string[]): string {
    try {
        return execFileSync('php', [FIXTURE, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
    } catch (error) {
        const stderr = (error as { stderr?: string }).stderr ?? '';
        const stdout = (error as { stdout?: string }).stdout ?? '';
        throw new Error(`fixtures/landing-page-window.php ${args[0]} failed.\n${stdout}${stderr}`);
    }
}

/**
 * GETs a storefront URL without following redirects.
 *
 * @param {APIRequestContext} request
 * @param {string} url
 * @returns {Promise<{status: number, location: string}>}
 */
async function visit(request: APIRequestContext, url: string): Promise<{ status: number; location: string }> {
    const response = await request.get(url, { maxRedirects: 0 });

    return { status: response.status(), location: response.headers()['location'] ?? '' };
}

test.describe('landing page outside its campaign window', () => {
    test.describe.configure({ mode: 'serial' });

    test.beforeAll(() => {
        fixture = JSON.parse(runFixture(['create']).trim().split('\n').pop() ?? '') as Fixture;
    });

    test.afterAll(() => {
        if (fixture) {
            runFixture(['delete', ...Object.values(fixture.pages).map((page) => String(page.id))]);
        }
    });

    test('an ended page redirects temporarily to its destination', async ({ request }) => {
        const { status, location } = await visit(request, fixture!.pages.ended.url);

        expect(status).toBe(302);
        expect(location).toBe(fixture!.target);
    });

    test('a page that is not live yet redirects permanently to its destination', async ({ request }) => {
        const { status, location } = await visit(request, fixture!.pages.upcoming.url);

        expect(status).toBe(301);
        expect(location).toBe(fixture!.target);
    });

    test('an ended page without a destination is not found', async ({ request }) => {
        const { status } = await visit(request, fixture!.pages.ended_plain.url);

        expect(status).toBe(404);
    });
});
