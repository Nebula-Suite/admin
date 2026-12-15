import { defineConfig, devices } from '@playwright/test';
import * as fs from 'fs';
import * as path from 'path';

// Load .env.playwright with zero dependencies (no dotenv) so the suite runs
// from a bare `npm install` that only pulls @playwright/test.
// `.local` first so it WINS: the tracked .env.playwright is a committed example
// pointing at whichever install it was written for, and a developer's own
// install is almost never that one. .gitignore already expects this file — the
// loader simply never read it, so an override that looked correct did nothing.
// Real environment variables still beat both.
for (const name of ['.env.playwright.local', '.env.playwright']) {
  const envFile = path.resolve(__dirname, name);
  if (!fs.existsSync(envFile)) continue;
  for (const line of fs.readFileSync(envFile, 'utf8').split('\n')) {
    const m = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/);
    if (m && process.env[m[1]] === undefined) {
      process.env[m[1]] = m[2].replace(/^["']|["']$/g, '');
    }
  }
}

// No fallback host, deliberately. A default turns "nobody set BASE_URL" into a run against some
// other install: every request fails to connect, or worse succeeds against a tree that is not the
// one under test, and the report says neither. Three different defaults lived in this suite and no
// developer could create any of the three. Refusing is the only outcome that names the problem.
const BASE_URL = process.env.BASE_URL;

if (!BASE_URL) {
  throw new Error(
    'BASE_URL is not set.\n'
    + 'Copy tests/playwright/.env.playwright to .env.playwright.local and set BASE_URL to your\n'
    + 'install, for example BASE_URL=https://my-install.test (the .local file is gitignored).\n'
    + 'A real environment variable overrides both files.',
  );
}

// Dev/staging Magento usually serves a self-signed cert. Ignore it at both the
// context level and the browser-launch level so navigation never trips on it.
const CHROME_USE = {
  ...devices['Desktop Chrome'],
  ignoreHTTPSErrors: true,
  launchOptions: { args: ['--ignore-certificate-errors', '--no-sandbox'] },
};

/**
 * Playwright config for the Nebula admin theme.
 *
 * `admin-setup` logs into the Magento admin once and saves the session to
 * `auth/admin.json`; the `chromium` project reuses it so every spec starts
 * authenticated. See README.md for the one-time environment setup.
 */
export default defineConfig({
  testDir: './specs',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  workers: process.env.CI ? 1 : undefined,
  reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'html',
  timeout: 60_000,
  expect: { timeout: 10_000 },

  use: {
    baseURL: BASE_URL,
    /*
     * Actions get their own deadline. Without one they retry FOREVER and lean on
     * the test timeout, which turns every actionability failure into the same
     * opaque sentence — "Test timeout of 90000ms exceeded" — with no call log
     * saying which check never passed.
     *
     * Measured 2026-08-23: a click on a button that was present, visible and
     * enabled sat for ninety seconds and reported nothing anyone could act on.
     * With a deadline the same failure prints the actionability check it was
     * waiting for and the element that was in the way. A red that cannot name
     * its own cause is barely better than no red at all, which is the whole
     * subject of the silent-failures work.
     *
     * Fifteen seconds is generous for a local admin: the slowest real action in
     * this suite is a save round trip, and those are awaited explicitly.
     */
    actionTimeout: 15_000,
    /*
     * Navigations get longer, because a Magento admin page under a loaded suite
     * legitimately takes tens of seconds. This only bounds the ones that never
     * arrive; a spec that needs more says so at the call site.
     */
    navigationTimeout: 45_000,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
    ignoreHTTPSErrors: true,
  },

  projects: [
    {
      name: 'admin-setup',
      testMatch: /admin-auth\.setup\.ts/,
      use: CHROME_USE,
    },
    {
      name: 'chromium',
      // The role-template specs sign in as somebody else, so they must not
      // inherit the super-admin session this project reuses.
      testIgnore: /role-templates\.spec\.ts/,
      use: { ...CHROME_USE, storageState: 'auth/admin.json' },
      dependencies: ['admin-setup'],
    },
    {
      // Its own project with NO storageState and no admin-setup dependency:
      // every test here logs in as a demo user, and reusing a stored session
      // would silently test the super-admin's permissions instead of the
      // role's — passing while proving nothing.
      name: 'roles',
      // Both role files: one asks what a template refuses, the other whether it can sign in
      // at all (#287).
      testMatch: /role-(templates|signin)\.spec\.ts/,
      use: CHROME_USE,
    },
  ],
});
