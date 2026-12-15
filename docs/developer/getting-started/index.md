---
title: "Getting started"
description: "This section takes you from an empty composer require to a signed-in administrator on a Nebula admin."
template: concept
edition: free
related:
  - /developer/install/
  - /first-hour/
  - /admin/developer/getting-started/troubleshooting/
  - /admin/developer/how-it-works/overview/
---

This section takes you from an empty `composer require` to a signed-in administrator on a Nebula admin.

| Step | Page | Time |
| --- | --- | --- |
| 1 | [Requirements](/admin/developer/getting-started/requirements/) | 2 minutes |
| 2 | [Install](/admin/developer/getting-started/install/) | 10 minutes |
| 3 | [What changes on install](/admin/developer/getting-started/what-changes/) | read once |
| 4 | [Two-step verification setup](/admin/developer/getting-started/two-step-verification/), then [First sign-in](/admin/user/getting-started/first-sign-in/) | 5 minutes |
| 5 | [Upgrade, opt out, remove](/admin/developer/getting-started/upgrade-and-opt-out/) | when needed |
| 6 | [Release notes](/admin/developer/getting-started/release-notes/) | before every upgrade |
| 7 | [Troubleshooting](/admin/developer/getting-started/troubleshooting/) | when needed |

:::tip[Install on staging first]
Nebula replaces core admin blocks through DI preferences and suppresses core UI Components wherever it ships a replacement definition. It is spot-checked against common extensions, not validated against every third-party admin module. Run your extension set on a staging instance before production.
:::
