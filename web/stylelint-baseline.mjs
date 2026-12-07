/**
 * Runs Stylelint over css/source. Fails on any error, and on any counted
 * warning rule whose total rises above its baseline, so the backlog can only
 * shrink. A total below the baseline passes with a notice to lower it.
 */
import stylelint from 'stylelint';

/** @type {Record<string, number>} */
const BASELINE = {
    'declaration-no-important': 215,
    'color-no-hex': 54,
};

const { results } = await stylelint.lint({ files: 'css/source/**/*.css' });

/** @type {Record<string, number>} */
const counts = Object.fromEntries(Object.keys(BASELINE).map((rule) => [rule, 0]));
let failed = false;

for (const result of results) {
    for (const warning of result.warnings) {
        if (warning.severity === 'error') {
            console.error(`${result.source}:${warning.line}:${warning.column} ${warning.text}`);
            failed = true;
        } else if (warning.rule in counts) {
            counts[warning.rule]++;
        }
    }
    for (const parseError of result.parseErrors ?? []) {
        console.error(`${result.source}: ${parseError.text}`);
        failed = true;
    }
}

for (const [rule, count] of Object.entries(counts)) {
    const limit = BASELINE[rule];
    if (count > limit) {
        console.error(`${rule}: ${count}, above the baseline of ${limit}. Remove the new ones.`);
        failed = true;
    } else if (count < limit) {
        console.warn(`${rule}: ${count}, below the baseline of ${limit}. Lower baseline to ${count} in stylelint-baseline.mjs.`);
    } else {
        console.log(`${rule}: ${count} (baseline ${limit})`);
    }
}

process.exit(failed ? 1 : 0);
