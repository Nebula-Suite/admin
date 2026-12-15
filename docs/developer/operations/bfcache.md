---
title: "Back/forward cache"
description: "Why storefront pages may not enter the browser back/forward cache, how the admin notice and nebula:bfcache:check detect it, and how to fix it."
template: concept
edition: free
related:
  - /admin/developer/operations/caching-and-production/
  - /admin/developer/operations/csp/
  - /storefront/developer/operations/bfcache/
  - /guides/back-forward-cache-developer/
---

The back/forward cache (bfcache) keeps a whole page alive in the browser, so Back and Forward restore it instantly instead of reloading it. A page whose main document is sent with `Cache-Control: no-store` is not eligible.

## What the check does

`bin/magento nebula:bfcache:check` requests the home page, the first active category, the first visible product and the cart of the default store view, once as a logged out visitor and once with a session cookie. It prints the HTTP status, the `X-Magento-Cache-Debug` value and the `Cache-Control` header per request, and names the blocker. It exits 1 when a page blocks.

The cart is listed but does not count: Magento marks it uncacheable on its own. A page that does not answer HTTP 200 does not count either.

A daily cron job runs the same check. While it finds a blocker the admin shows a notice in the system messages that links to this page. No notice shows before the first check has run, or while every counted page is eligible. A stock install on the built-in full page cache is blocked (see below), so it gets the notice after the first check.

## The usual blocker: built-in full page cache

With Magento's built-in full page cache (Stores > Configuration > Advanced > System > Full Page Cache > Caching Application: Built-in), core sends every cached page with `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`. `Magento\Framework\App\PageCache\Kernel::process()` calls `setNoCacheHeaders()` on the response after it stores the page. The header is stock behaviour and appears on a cache HIT.

## Fix

Either run Varnish as the caching application (the VCL Magento generates sends `no-cache, must-revalidate, max-age=0` without `no-store` for cacheable pages), or let the web server replace the header on public HTML pages. With nginx and its `headers-more` module:

```nginx
more_clear_headers 'Pragma' 'Expires';
more_set_headers 'Cache-Control: no-cache, must-revalidate';
```

`no-cache` keeps the page revalidated on a normal visit and is eligible for bfcache. Apply it to storefront locations only, never to the cart, checkout or account.

Run `bin/magento nebula:bfcache:check` again afterwards. The notice clears on the next run of the command or the daily cron job.

## Other blockers

Browser only blockers (unload handlers, open connections) are not visible in headers. In the browser, `performance.getEntriesByType('navigation')[0].notRestoredReasons` lists them where supported.
