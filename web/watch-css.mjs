#!/usr/bin/env node
/**
 * Tailwind 4 --watch only follows the entry file and misses @import'd partials.
 * This wrapper fs.watches css/source/** and reruns build-css.mjs on any change,
 * debounced 50ms. Arguments are forwarded, so `npm run watch:css -- --project`
 * watches with the project-wide scan on.
 *
 * It watches css/source only. Editing a TEMPLATE does not trigger a rebuild —
 * that was true before this change and still is; rerun the build by hand after
 * adding a class. Watching every scanned template (65k+ files under vendor/ in
 * --project mode) is not something fs.watch should be asked to do.
 */

import { spawn } from 'node:child_process';
import { watch } from 'node:fs';
import { resolve } from 'node:path';

const SOURCE_DIR = resolve('css/source');
// Delegate to build-css.mjs rather than calling tailwindcss directly, so watch
// and build can never disagree about entry, output or --project sources. Every
// flag given to the watcher is forwarded verbatim.
const CMD = process.execPath;
const ARGS = [resolve('build-css.mjs'), ...process.argv.slice(2)];

let pending = null;
let running = false;

function rebuild() {
    if (running) {
        // queue another rebuild after the current one finishes
        pending = setTimeout(rebuild, 50);
        return;
    }
    running = true;
    const start = Date.now();
    const proc = spawn(CMD, ARGS, { stdio: ['ignore', 'inherit', 'inherit'] });
    proc.on('close', (code) => {
        running = false;
        const ms = Date.now() - start;
        if (code === 0) {
            console.log(`[css] rebuilt in ${ms}ms`);
        } else {
            console.error(`[css] tailwindcss exited with ${code}`);
        }
    });
}

function schedule() {
    if (pending) clearTimeout(pending);
    pending = setTimeout(() => {
        pending = null;
        rebuild();
    }, 50);
}

console.log(`[css] watching ${SOURCE_DIR}`);
rebuild(); // initial build

watch(SOURCE_DIR, { recursive: true }, (_event, filename) => {
    if (!filename || !filename.endsWith('.css')) return;
    schedule();
});

process.on('SIGINT', () => {
    console.log('\n[css] stopped');
    process.exit(0);
});
