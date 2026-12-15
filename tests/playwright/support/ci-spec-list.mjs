#!/usr/bin/env node
// Prints the spec files the CI job blocks on, as arguments for `playwright test`. Every file in
// specs/ must be either blocking or excluded with a reason, so a new spec cannot join the suite
// without somebody deciding whether the CI shop can run it. `--all` prints nothing, which makes
// Playwright run every spec: the way to measure a baseline.
import { readdirSync, readFileSync } from 'node:fs';

/**
 * @typedef {{ spec: string, why: string }} ExcludedSpec
 * @typedef {{ blocking: string[], excluded: ExcludedSpec[] }} SpecList
 */

const specsDir = new URL('../specs/', import.meta.url);
/** @type {SpecList} */
const list = JSON.parse(readFileSync(new URL('../ci-specs.json', import.meta.url), 'utf8'));
const onDisk = readdirSync(specsDir).filter((f) => f.endsWith('.spec.ts'));
const declared = new Set([...list.blocking, ...list.excluded.map((e) => e.spec)]);

const problems = [
    ...onDisk.filter((f) => !declared.has(f)).map((f) => `${f} is neither blocking nor excluded`),
    ...[...declared].filter((f) => !onDisk.includes(f)).map((f) => `${f} is declared but not in specs/`),
    ...list.blocking.filter((f) => list.excluded.some((e) => e.spec === f)).map((f) => `${f} is both blocking and excluded`),
    ...list.excluded.filter((e) => !e.why?.trim()).map((e) => `${e.spec} is excluded without a reason`),
];

const all = process.argv.includes('--all');

if (!all && problems.length > 0) {
    for (const p of problems) console.error(`::error file=tests/playwright/ci-specs.json::${p}`);
    process.exit(1);
}

if (!all) {
    console.log(list.blocking.map((f) => `specs/${f}`).join(' '));
}
