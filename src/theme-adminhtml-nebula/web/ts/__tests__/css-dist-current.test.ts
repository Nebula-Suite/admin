import { execFileSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { afterAll, describe, expect, it } from 'vitest';

/**
 * The committed css/dist/app.css must be what the sources build to.
 *
 * Two failures hide behind a stale or drifted stylesheet, and neither errors
 * anywhere else. A dist that lags its sources ships markup whose utilities do
 * not exist. A dist that carries MORE than its sources — the case that
 * prompted this — means Tailwind read something it was not meant to: two
 * example classes in build-css.mjs's docblock landed in the shipped file when
 * automatic source detection still swept the working directory. `source(none)`
 * in app.css closed that door; this test keeps it closed by rebuilding into a
 * temp file and comparing the CLASS SET (not bytes — the Tailwind version in
 * the lockfile decides byte layout, the sources decide the classes).
 *
 * ~0.4 s. If it fails after an intentional change, run `npm run build:css` and
 * commit the result; if it fails and you changed nothing under css/, ts/ or
 * the templates, something outside the declared @source globs is leaking in.
 */
const web = resolve(__dirname, '..', '..');
const committed = join(web, 'css', 'dist', 'app.css');
const scratch = mkdtempSync(join(tmpdir(), 'nebula-css-'));

function classSet(css: string): Set<string> {
    const found = new Set<string>();
    for (const match of css.matchAll(/(?<!\d)\.(?![0-9])((?:[\w-]|\\.)+)/g)) {
        found.add((match[1] ?? '').replace(/\\(.)/g, '$1'));
    }
    return found;
}

afterAll(() => rmSync(scratch, { recursive: true, force: true }));

describe('css/dist/app.css is current', () => {
    it('rebuilds to the same class set as the committed file', () => {
        const fresh = join(scratch, 'app.css');
        execFileSync(process.execPath, ['build-css.mjs', '--out', fresh], { cwd: web, stdio: 'pipe' });

        const wanted = classSet(readFileSync(fresh, 'utf8'));
        const have = classSet(readFileSync(committed, 'utf8'));

        const missing = [...wanted].filter((c) => !have.has(c)).sort();
        const extra = [...have].filter((c) => !wanted.has(c)).sort();

        expect({ missingFromCommittedDist: missing, extraInCommittedDist: extra })
            .toEqual({ missingFromCommittedDist: [], extraInCommittedDist: [] });
    });
});
