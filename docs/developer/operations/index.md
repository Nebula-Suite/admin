---
title: "Operations"
description: "nebula:compile is the one Nebula-specific step."
template: concept
edition: free
related:
  - /admin/developer/getting-started/troubleshooting/
  - /admin/developer/reference/cheat-sheet/
  - /known-limitations/
---

Running the Nebula admin in production: commands, caching, logs, security, and the checks every release passes.

| Page | What it covers |
| --- | --- |
| [CLI reference](/admin/developer/operations/cli/) | Every `bin/magento nebula:*` command with its options |
| [Caching and production mode](/admin/developer/operations/caching-and-production/) | What is cached where, and the deploy sequence |
| [Back/forward cache](/admin/developer/operations/bfcache/) | Why Back reloads storefront pages, the admin notice and the check command |
| [Logs and monitoring](/admin/developer/operations/logs-and-monitoring/) | The messages Nebula writes, where they land, and which ones to alert on |
| [Bulk attribute updates](/admin/developer/operations/bulk-attribute-updates/) | When Update Attributes queues, the consumers it needs, and the cutoff |
| [Security](/admin/developer/operations/security/) | Sign-in and two factors, ACL enforcement, request protection, CSP, and the checklist to run before going live |
| [Quality gates](/admin/developer/operations/quality-gates/) | The checks the project runs, and which of them block a merge |
| [Known limitations](/admin/developer/operations/known-limitations/) | What is parked, deferred, or done differently from stock |

## The deploy sequence

```bash
composer install --no-dev
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy -f
bin/magento nebula:compile
bin/magento cache:flush
cachetool opcache:reset                  # or reload PHP-FPM
```

`nebula:compile` is the one Nebula-specific step. `setup:di:compile` runs it for you at the end, so the explicit call is a safety net for pipelines that clean `generated/` afterwards or skip `di:compile`. In production mode the manifest it writes is the only definition source, and because it is a plain PHP file that `cache:flush` does not touch, reset the opcache or reload PHP-FPM after it.
