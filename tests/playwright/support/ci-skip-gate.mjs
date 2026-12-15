#!/usr/bin/env node
// Fails a CI run whose Playwright report holds a skip nobody declared. Playwright exits 0 when a
// spec skips, and most skips in this suite mean the install lacks a fixture or setting, so an
// undeclared skip is a check that did not run on a green job.
import { appendFileSync, readFileSync } from 'node:fs';

/**
 * @typedef {{ match: string, why: string }} AllowedSkip
 * @typedef {{ file: string, title: string, status: string, reason: string }} TestRow
 */

/**
 * Flattens the JSON reporter's nested suites into one row per test and project.
 *
 * @param {any[]} suites
 * @param {string[]} titles
 * @param {TestRow[]} rows
 * @returns {TestRow[]}
 */
function collect(suites, titles = [], rows = []) {
    for (const suite of suites ?? []) {
        const path = suite.title && !suite.title.endsWith('.ts') ? [...titles, suite.title] : titles;
        for (const spec of suite.specs ?? []) {
            for (const test of spec.tests ?? []) {
                const skip = (test.annotations ?? []).find((a) => a.type === 'skip');
                rows.push({
                    file: spec.file,
                    title: [...path, spec.title].join(' › ') + ` [${test.projectName}]`,
                    status: test.status,
                    reason: skip?.description ?? '',
                });
            }
        }
        collect(suite.suites, path, rows);
    }
    return rows;
}

const [resultsPath, allowPath] = process.argv.slice(2);
const report = JSON.parse(readFileSync(resultsPath, 'utf8'));
/** @type {AllowedSkip[]} */
const allowed = JSON.parse(readFileSync(allowPath, 'utf8'));
const rows = collect(report.suites);

const count = (status) => rows.filter((r) => r.status === status).length;
console.log(
    `${rows.length} tests: ${count('expected')} passed, ${count('flaky')} flaky, `
    + `${count('unexpected')} failed, ${count('skipped')} skipped`,
);

if (count('expected') + count('flaky') === 0) {
    console.log('::error::No test passed. A suite that ran nothing has not passed.');
    process.exit(1);
}

// A pass on retry is a flake. It does not fail the job, but the spec has stopped being a reliable
// block, so it is logged here and comes off the blocking list in ci-specs.json.
const flaky = rows.filter((r) => r.status === 'flaky');
for (const r of flaky) {
    console.log(`::warning file=tests/playwright/specs/${r.file}::flaky, passed only on retry: ${r.title}. Move ${r.file} to "excluded" in ci-specs.json until fixed.`);
}
if (flaky.length > 0 && process.env.GITHUB_STEP_SUMMARY) {
    appendFileSync(
        process.env.GITHUB_STEP_SUMMARY,
        `### Flaky (passed on retry)\n\n${flaky.map((r) => `- ${r.file}: ${r.title}`).join('\n')}\n`,
    );
}

const used = new Set();
const undeclared = rows.filter((r) => {
    if (r.status !== 'skipped') return false;
    const key = `${r.file} › ${r.title}`;
    const hit = allowed.find((a) => key.includes(a.match));
    if (hit) used.add(hit.match);
    return !hit;
});

for (const a of allowed.filter((a) => !used.has(a.match))) {
    console.log(`::warning::Allowed skip "${a.match}" matched nothing; remove it if the spec runs now.`);
}

if (undeclared.length > 0) {
    for (const r of undeclared) {
        console.log(`::error file=tests/playwright/specs/${r.file}::skipped: ${r.title}: ${r.reason || '(no reason)'}`);
    }
    console.log(`${undeclared.length} undeclared skip(s). Give the shop the fixture, or declare the skip in ci-allowed-skips.json with why this shop cannot run it.`);
    process.exit(1);
}
