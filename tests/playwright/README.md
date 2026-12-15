# Nebula: Playwright E2E tests

End-to-end tests for the Nebula admin theme, running against a real
Magento 2.4.9 / Mage-OS admin. They replace the manual RC1 QA pass with
repeatable checks. Including security regressions for the RC1 hardening fixes
(grid input validation, toast XSS).

Layout mirrors the e2e house style (`specs/`, `auth/`, `.env.playwright`,
`admin-setup` → `chromium` projects).

## This suite is tier 2. It informs; it does not block a merge

**Decided 2026-08-23**.

The blocking tier is `nebula-gates`, `phpunit --testsuite unit`, `npm run typecheck`
and `npm test`: about three minutes, no browser, no live install, the same answer on
any machine. That is the merge gate. This suite needs a live Magento with seeded
fixtures and five browsers competing for one PHP-FPM, so half of what it reports is
the environment rather than the code, and it cannot be made deterministic by trying
harder.

The forcing evidence: on 2026-08-23 this suite had **never once reported green**,
seven consecutive full runs, zero clean, a different file red on almost every one,
while the 21 structural gates were green on all seven, in two and a half minutes.
A report that is never green is not a quality signal. It teaches everyone to ignore
red, and the next genuine regression goes with it.

**That is not a licence for it to stay broken.** Every permanent red is either fixed
or **quarantined with a named reason in the spec's own text**, so a red is always
something a person chose and can name, and a spec that cannot pass on this install
carries the command that would make it runnable. A skip is not a pass: Playwright
counts them separately and prints each reason.

**Never run this suite and `nebula-gates` at the same time.** That alone caused three
navigation timeouts that came out of the route sweep as uncaught JS errors.

## What's covered

| Spec | Proves |
|------|--------|
| `specs/admin-auth.setup.ts` | Logs into the admin once, saves the session (`auth/admin.json`) |
| `specs/smoke.spec.ts` | Admin shell loads under Nebula, no uncaught JS errors |
| `specs/toast-xss.spec.ts` | **Fix #3**. Toast renders messages as text; `<img onerror>` never executes |
| `specs/grid.spec.ts` | Grid loads, renders rows / empty state, search narrows results |
| `specs/grid-security.spec.ts` | **Fixes B1/B2/B3**. Tampered filter/sort/pageSize don't 5xx or leak SQL errors |
| `specs/form.spec.ts` | Form renders, empty-required submit is blocked, valid save toasts |
| `specs/saved-views.spec.ts` | Saved-views lifecycle (save/switch/default/reload/rename/delete), the sticky-default escape hatch (Clear filters), filter preservation across pagination/sort |
| `specs/customer-create-order.spec.ts` | **#139**. The customer screen carries Create Order, pointed at core's `sales/order_create/start` with that customer, and pressing it lands on the Nebula create-order page for them. Reads the customer off the grid rather than hardcoding an id, and answers the store-view question a multi-store install asks. |
| `specs/landing-page-window.spec.ts` | **#610**: a landing page outside its campaign window redirects 302 or 301 to the CMS page it names, and one naming none still answers 404. `fixtures/landing-page-window.php` saves the pages through the repository and deletes them after; `NEBULA_LP_WINDOW_STORE` picks a store view by code when the default one answers on a host that redirects elsewhere. |
| `specs/page-title.spec.ts` | A form page renders exactly one visible `h1` |
| `specs/admin-sync.spec.ts` | Admin theme switching round-trips between Nebula and stock |
| `specs/pro-admin-routes.spec.ts` | One render test per admin route a Pro package adds, plus a live emptiness control on a known-empty route so the detector is proven to still discriminate, plus the form-label runtime half |
| `specs/passkey-*.spec.ts` | WebAuthn enrol and sign-in end to end over a CDP virtual authenticator, admin and storefront, plus the sign-in page's layout at three widths |
| `specs/totp-customer.spec.ts` | Customer two-step enrolment, recovery codes, verification |
| `specs/frontend-after-import.spec.ts` | The storefront still renders after a menu import |
| `specs/merchandiser-rules.spec.ts` | Pro Rules panel: renders clean, an invalid rule is refused with its number and leaves the order alone, a promote rule reorders the grid below the pins. Applying rules rewrites real positions, so `fixtures/merchandiser-snapshot.php` snapshots the positions and rule rows first and restores them after. Skips on Free. `MERCH_CATEGORY_ID` selects the category (default 8). **Not yet run against a live install.** |
| `specs/merchandiser.spec.ts` | Category merchandiser: the category tab carries no writable field, its link lands on the route, reorder saves and survives a reload, undo, the search minimum, the unsaved guard, the live region, and Renumber. Self-restoring, and deliberately never removes a product. `MERCH_CATEGORY_ID` selects the category (default 8). **Not yet run against a live install.** |
| `specs/cms-editor.spec.ts` | The Nebula Content editor: the shell loads with a usable image picker, the Add panel adds, the outline reorders at the root and past a container that refuses the drop, a refused move changes nothing, a draft survives a reload, leaving dirty asks first, and unsaved work is offered back after a reload. Runs against the seeded CMS page (`NEBULA_CMS_PAGE_ID` overrides) and **never publishes**. Every save is a draft, and the original tree is restored afterwards. Regression cover for the three defects of 2026-08-12. |
| `specs/dashboard.spec.ts` | The Pro dashboard: switching view survives a reload, a resized widget's geometry survives a reload, a widget added from the picker appears and fetches its data, the picker search narrows the palette, and a config value outside its declared bounds is clamped server-side. Self-restoring: every test works inside a view it creates and deletes. Carries one `test.fail()` for a known defect (the card shows the unclamped value until a reload). The ACL test needs the role seed and skips without it. **Not yet run against a live install.** |
| `specs/role-templates.spec.ts` | Each role template grants and denies what it claims (14 tests). **Manual gate, see below.** |

## One-time setup

```bash
cd tests/playwright
npm install
npm run install:browsers          # Chromium + OS deps
cp .env.playwright .env.playwright.local
# edit .env.playwright.local: your install's URL + a dedicated test admin
```

`.env.playwright.local` (gitignored, and it wins over the tracked example):

```ini
BASE_URL=https://your-magento.test
ADMIN_URL=https://your-magento.test/admin
ADMIN_USER=qoliber
ADMIN_PASSWORD=qoliber123
NEBULA_GRID_ROUTE=cms/page/
NEBULA_FORM_NEW_ROUTE=cms/page/new/
```

`BASE_URL` is required and has no default. The suite refuses to start without it, by design: a
fallback hostname turns a missing setting into a run against somewhere else, and the report never
says where. `ADMIN_URL` is optional and derives from `BASE_URL` plus `ADMIN_PATH` (default `admin`)
when unset.

### Magento admin notes

- **Admin URL secret keys can stay on**, which is how a real install is configured
  (`admin/security/use_form_key` is `1` by default). The suite derives each route's key from the
  signed-in session's form key, the same way the admin does, and proves one derived key against a
  link the admin rendered before relying on any of them. See "Addressing the admin" below.
  Turning the setting off still works and needs no flag.
- Use a **dedicated test admin**. `auth/*.json` is gitignored; keep real creds in
  `.env.playwright.local` (also gitignored) if you don't want them in the repo.
- Self-signed cert? `ignoreHTTPSErrors` is already on.

## Running

```bash
npm test                # headless, all specs
npm run test:headed     # watch a real browser
npm run test:ui         # Playwright UI mode (best for debugging)
npm run report          # open the HTML report
npm run codegen -- https://your-magento.test/admin   # record selectors
```

## The roles gate refuses to start sometimes, on purpose

`run-roles-gate.sh` writes `twofactorauth/general/force_providers = google` while it runs, because
ten demo users have to answer two-step headlessly and no headless browser can answer a passkey
challenge. **That value is also a lockout**: it removes the passkey option, so every admin login is
trapped in the authenticator setup. On 2026-09-19 the owner met it.

Nothing in read-first, restore-in-a-finally, prove-twice can catch that, because a restore proof
answers "did I put back what I found" and never "was what I found sane". A run that dies between
the write and its trap leaves the lockout behind, the next run adopts it as its baseline in good
faith, and the damage propagates wearing accurate green proofs.

So the gate now refuses to start when a breadcrumb shows another run is inside its window, and when
what it finds is byte-identical to what it writes and an installed module default disagrees (an
older Nebula_Passkey shipped one; current versions set none, so a saved `google` is accepted). A dead run's breadcrumb is restored from rather than
inherited. `GATE_CHECK_ONLY=1` runs every guard and stops before the first write, which answers "is
this install safe for the gate right now".

`run-roles-gate-selftest.sh` drives all of it against a stubbed `mage`, no Magento, no browser,
about a second. And runs in the blocking tier.

## The `roles` project is a manual gate, deliberately

**Decided 2026-08-11.** The 14 assertions in `specs/role-templates.spec.ts` run as their own
Playwright project, `roles`, and **nothing runs them unattended**. That is a stated position
rather than an oversight, and it is written here because the bad option was leaving it
unsaid: a suite nobody runs and nobody has said so about reads as covered.

Run them by hand, from `tests/playwright`:

```bash
export NEBULA_DEMO_PASSWORD="$(openssl rand -base64 18)"
php ../../tests/playwright/fixtures/seed-roles.php     # idempotent, developer mode only
npx playwright test --project=roles                    # same variable must be exported
php ../../tests/playwright/fixtures/teardown-roles.php
```

**Why it cannot simply be wired in.** The rest of the suite needs one thing CI does not have,
a reachable Magento install. This project needs two more on top of it: demo admin users that
exist only after `seed-roles.php` has run against that install, and a password chosen at seed
time rather than stored anywhere. There is no environment today where those three hold at
once, so "wire the variable into whatever runs the suite" has no *whatever* to wire it into.
When one exists, this becomes four lines of workflow and this section should go.

**Why the specs refuse rather than fall back.** The `roles` project carries no `storageState`
and no dependency on `admin-setup`, and nothing here ever guesses a password. Both are
load-bearing. A fallback credential would mean these specs signed in as the super-admin and
asserted a Sales Agent cannot issue a credit memo while holding permission to do exactly
that. Green, and proving the opposite of what it claims. That part must not be "fixed".

**They skip rather than fail when the variable is unset.** Changed 2026-08-23. Refusing to
guess a password is load-bearing; being *red* about it was not. Fourteen failures that mean
"nobody exported a variable" are indistinguishable at a glance from fourteen broken roles, and
a report that is never green is a report nobody reads. `test.skip` at the top of the spec
carries the seed instructions as its reason, and Playwright counts a skip separately from a
pass, so the gap stays visible instead of being smuggled into a green.

The roles gate turns `admin/security/use_form_key` off for its own run, because its specs sign in
as ten different users and a key derived for one session is wrong for the others. That is the one
place the setting still has to move, and `run-roles-gate.sh` restores it and proves the restore.

## Addressing the admin

Every admin URL carries a per-route secret key when `admin/security/use_form_key` is `1`, which is
Magento's default. A constructed deep link without one is **redirected to the Dashboard**, with a
200 and a real page, so a spec that addresses by URL measures the Dashboard and says it passed.
That is why this suite used to require the setting to be turned off, which is a config write on
somebody's install rather than anything this repository can do (#242).

`adminUrl()` now carries the key. The pieces:

| Piece | What it does |
| --- | --- |
| `fixtures/admin-secret-key.php` | derives keys through Magento's own encryptor. The crypt key never leaves PHP |
| `specs/admin-auth.setup.ts` | records the session's form key, and **proves** a derived key against one the admin rendered |
| `support/env.ts` `adminUrl()` | appends the key when this session's pages carry one |

Three things worth knowing before changing any of it:

* **The key is hashed over the route ID, and the URL shows the front name.** The Dashboard is
  `admin/dashboard/index` in a link and `adminhtmldashboardindex` in the hash.
* **The action has to be spelled out.** Magento reads the third path segment as the action, so
  `admin/dashboard` + `/key/…/` asks for an action called `key` and answers 404.
* **A wrong key does not error.** It lands on the Dashboard, fully rendered, 200. The setup's
  cross-check exists because every failure mode here is silent.

`NEBULA_ADMIN_URL_KEYS=off` addresses the admin the old way, which is how the difference was
measured: the route sweep reaches **1 of 140** routes without keys on a stock-configured install,
and **132 of 140** with them.

## Structure

```
tests/playwright/
    playwright.config.ts     # projects: admin-setup -> chromium (reuses auth/admin.json)
    .env.playwright          # BASE_URL / ADMIN_URL / ADMIN_USER / ADMIN_PASSWORD + routes
    auth/                    # saved session (gitignored)
    support/env.ts           # validated env + adminUrl() helper
    pages/                   # page objects
    specs/                   # admin-auth.setup + *.spec.ts
```

## Tuning to your store

Functional grid/form specs default to **stock CMS Pages** (present on every
install). Point them at any Nebula grid/form via `.env.playwright`, and adjust
`pages/NebulaGridPage.ts` selectors for custom grid hooks.

The **security** specs (`grid-security`, `toast-xss`) are install-agnostic and
pin the RC1 hardening fixes, keep them green.

## CI

`playwright.config.ts` switches to `github` + `html` reporters, retries, and a
single worker under `CI=1`. The `CI playwright` workflow runs the suite on a
self hosted runner against `nebula-suite-e2e`, an install that exists for that job only.

`ci-specs.json` declares what the job runs. Every file in `specs/` is either
`blocking` (a red run fails the job) or `excluded` with a one line reason, and
`support/ci-spec-list.mjs` fails the job when a spec is in neither list, so a new spec
cannot join the suite unnoticed. To decide where a new spec goes, run it against the
CI shop first. Printing nothing with `node support/ci-spec-list.mjs --all` runs every
spec, which is how a baseline is measured.

A test that fails and then passes on retry (one retry in CI) is reported as a
`::warning` and in the step summary, so flaky tests stay visible without failing the
job.

That workflow covers the default projects only. The `roles` project needs seeded demo
users and a seed-time password on top of a reachable install, which is why it stays a
manual gate. See the section above. Adding `--project=roles` to a workflow without
also running `seed-roles.php` with the same `NEBULA_DEMO_PASSWORD` now reports 14
**skips** carrying the seed instructions as their reason, rather than 14 failures.
Changed 2026-08-23: the refusal to guess a credential is unchanged and load-bearing,
but a permanent red that means "nobody exported a variable" is noise, and a suite that
is never green trains everyone to ignore it.

## Optional Pro page-title coverage

The base theme suite does not require paid Pro packages. Set `NEBULA_PRO_MENU_MANAGER=1` to exercise the menu-manager title routes, and `NEBULA_PRO_EMAIL_BLOCK_BUILDER=1` to exercise the email-builder/design title routes when those packages are installed. Without these explicit flags, those four cases are reported as skipped. The remaining page-title and Passkey cases still run normally.
