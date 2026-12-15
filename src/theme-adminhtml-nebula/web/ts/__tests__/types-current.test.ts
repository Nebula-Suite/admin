import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
// @ts-expect-error — plain ESM build script, no declaration file on purpose
import { generate, OUTPUT } from '../../build-types.mjs';

/**
 * types/nebula.d.ts is what a third-party module compiles against. It is
 * generated from ts/types.ts; a change to the source without a regeneration
 * would ship types that lie about the runtime. Regenerate in memory, compare.
 */
describe('types/nebula.d.ts is current', () => {
    it('matches what build-types.mjs emits from ts/types.ts', () => {
        const committed = readFileSync(OUTPUT as string, 'utf8');
        const fresh = generate() as string;

        if (committed !== fresh) {
            const a = committed.split('\n');
            const b = fresh.split('\n');
            const at = a.findIndex((line, i) => line !== b[i]);
            throw new Error(
                'types/nebula.d.ts is stale — run `npm run build:types` and commit.'
                + `\nFirst difference at line ${at + 1}:\n  committed: ${a[at] ?? '<eof>'}\n  fresh:     ${b[at] ?? '<eof>'}`,
            );
        }
        expect(committed).toBe(fresh);
    });
});
