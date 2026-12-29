---
title: "Development"
description: "Which checks block a merge, which only inform, and when a screen is finished."
template: concept
edition: free
related:
  - /admin/developer/operations/quality-gates/
  - /admin/developer/operations/cli/
  - /admin/developer/how-it-works/overview/
---

**Blocking is what CI blocks a pull request on. Everything else informs.**

## Tier 1, blocking. Green before you merge, no exceptions

From the repository root:

```bash
NEBULA_MAGENTO_ROOT=/path/to/magento dev-tools/run-blocking-gates.sh
```

`NEBULA_MAGENTO_ROOT` points to an installed Magento and has no default. The command also needs network and git access, because it installs dependencies and checks out the sibling repositories that CI uses.

It runs the checks that block a pull request in CI, including `phpstan`. CI alone covers the fresh install, the Composer resolution without UI Bridge, the PHP version matrix and the Playwright workflow.

TypeScript runs from the web root, not the repo root. There is no `package.json`
at the repo root and vitest picks up the wrong config from above it.

A red here is your change. Do not merge past it.

**`phpcs` joined this tier on 2026-08-23**, after PR #1 arrived carrying a red CI that
had nothing to do with the PR: four files on `main` had been failing `phpcs` for long
enough that nobody knew, because CI blocked on it and the three-minute gate everyone
actually runs did not. A merge gate weaker than CI teaches people that CI is noise.

Two more are deterministic and expected green, and sit with this tier whenever a
bootstrapped Magento install is at hand. The command above does not run them:

```bash
bin/magento nebula:lint                        # definition schemas
bin/magento nebula:css:check                   # every admin utility a module uses is emitted
```

## Tier 2, informational. Read it, do not gate on it

The Playwright browser suite. Seven to ten minutes, needs a live Magento with seeded
fixtures and five browsers competing for one PHP-FPM, and half of what it reports is
the environment rather than the code. See
`tests/playwright/README.md`, including why the `roles`
project is a documented manual gate.

**That is not a licence for it to stay broken.** Every permanent red is either fixed
or quarantined with a named reason **in the spec's own text**, so a red is always
something a person chose and can name. A spec that cannot pass on this install says
so, in itself, with the command that would make it runnable. And a skip is not a
pass: Playwright counts them separately and prints the reason beside each, so the gap
stays visible.

**Never run the gates and the browser suite at the same time.** That alone caused
three navigation timeouts that came out of the route sweep as uncaught JS errors -
three broken-looking pages that were nothing of the kind.

## When a screen is finished

A screen is **converted** when four things are true, not one:

1. **It renders**, 200, and not chrome around an empty box.
2. **Its primary action completes**, a record saved and found again, not a button that looks right.
3. **Invalid input is rejected, and the screen says so**, "posts and returns the same page with no
   message" is not a pass.
4. **The console is clean**, no uncaught error from this install's own code.

This used to mean clause 1 alone, and that is why nine features shipped **absent rather than
broken**: New Invoice could not be submitted, the Tax Rate save button was inert, Create Order's
Submit Order did nothing. None of them threw, all of them rendered, every gate was green. Every one
was found by completing an action, never by loading a page.

Check it in a browser before you call it done: open it, submit it **empty** and require an answer,
do the real thing once and find the record again, then click every button in the toolbar. If a
button carries `data-nebula-dropped-onclick`, the template threw its handler away and it does
nothing.

## Repository layout

This is a monorepo and the single source of truth. Every module lives here and is
developed here; a change spanning modules is one commit and one gate run.

```sh
python3 dev-tools/check-release.py
```

The PHPUnit suites use `dev-tools/bootstrap.php`. Set `NEBULA_MAGENTO_ROOT` when the checkout is outside the Magento installation. Run PHPUnit 12.5 with `--testsuite unit`; the separate Pro suite requires the optional Pro repositories. Frontend tests and builds require Node 22.12+ and run in `src/theme-adminhtml-nebula/web` with `npm test`, `npm run typecheck` and `npm run build`.
