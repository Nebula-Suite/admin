import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
// @ts-expect-error — plain ESM build script, no declaration file on purpose
import { generate, OUTPUT } from '../../css-vocabulary.mjs';

/**
 * docs/CSS_VOCABULARY.md is generated from tokens.css, safelist.css, the
 * component sources and the built stylesheet. A hand edit or a forgotten
 * regeneration would leave module authors reading a token or a class that is
 * not there — the same silent failure nebula:css:check exists for, one level
 * up. Regenerate in memory and compare.
 */
describe('docs/CSS_VOCABULARY.md is current', () => {
    it('matches what css-vocabulary.mjs generates from the sources', () => {
        const committed = readFileSync(OUTPUT as string, 'utf8');
        const fresh = generate() as string;

        if (committed !== fresh) {
            const a = committed.split('\n');
            const b = fresh.split('\n');
            const at = a.findIndex((line, i) => line !== b[i]);
            throw new Error(
                `docs/CSS_VOCABULARY.md is stale — run \`npm run docs:css\` and commit.`
                + `\nFirst difference at line ${at + 1}:\n  committed: ${a[at] ?? '<eof>'}\n  fresh:     ${b[at] ?? '<eof>'}`,
            );
        }
        expect(committed).toBe(fresh);
    });
});
