---
title: "Troubleshooting"
description: "Errors and symptoms in the Nebula admin after an install, an upgrade or a change of your own, with the cause and the fix for each."
template: troubleshooting
edition: free
related:
  - /admin/developer/getting-started/install/
  - /admin/developer/operations/known-limitations/
  - /admin/developer/operations/logs-and-monitoring/
---

Each entry below starts from what you see: an error message quoted as the admin prints it, or a symptom. When your problem is not listed, run `bin/magento nebula:doctor` and send its output to the distributor who issued your licence, along with the Magento or Mage-OS version, PHP version, deploy mode, browser, and the enabled module list.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#binmagento-stops-with-composer-detected-issues-in-your-platform">Composer platform error</a></h3>
<p class="card-body">Autoload error on bin/magento.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#sign-in-stops-at-two-factor-authentication-required">Two-factor required</a></h3>
<p class="card-body">Sign-in stops at setup.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#static-content-deploy-fails-with-a-jshrink-unclosed-string-error">JShrink error</a></h3>
<p class="card-body">Static content deploy fails.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-log-warns-nebula-compiled-manifest-is-missing">Manifest missing</a></h3>
<p class="card-body">A warning in the log.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-grid-renders-with-no-rows">Grid with no rows</a></h3>
<p class="card-body">The grid is empty.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-grid-or-form-shows-access-denied-or-nothing-at-all">Access denied</a></h3>
<p class="card-body">Nothing at all renders.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-form-renders-twice-or-the-core-form-renders-beside-it">Form renders twice</a></h3>
<p class="card-body">Core form beside Nebula.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-definition-change-is-not-visible">Change not visible</a></h3>
<p class="card-body">Definition edits do not show.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-page-renders-but-a-custom-alpine-component-does-nothing">Alpine does nothing</a></h3>
<p class="card-body">A custom component is dead.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#an-admin-ajax-call-fails-with-unexpected-token---is-not-valid-json">AJAX not valid JSON</a></h3>
<p class="card-body">An admin call fails.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-third-party-admin-screen-looks-unstyled">Unstyled screen</a></h3>
<p class="card-body">A third-party screen.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-third-party-ui-component-grid-renders-as-an-empty-shell">Empty UI Component grid</a></h3>
<p class="card-body">A third-party grid.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#i-am-locked-out-after-enabling-two-step">Locked out</a></h3>
<p class="card-body">After enabling two-step.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## `bin/magento` stops with "Composer detected issues in your platform"

The full message reads `Autoload error: Composer detected issues in your platform: Your Composer dependencies require a PHP version ">= 8.5.0". You are running 8.4.26.`, with your own versions.

**Cause:** Composer runs on a different PHP than the shop. Composer picks each dependency for the PHP it runs on, so on a machine where the `composer` command starts PHP 8.5 while the shop runs PHP 8.4, it installs releases that need 8.5. `endroid/qr-code`, which `nebula/module-passkey` requires, is one: its 6.2 and later releases need PHP 8.5, while 6.1.3 runs on 8.4.

**Fix:** Compare the PHP that Composer uses with the shop's:

```bash
php -v
composer diagnose
```

`composer diagnose` prints `PHP version:` and `PHP binary path:`. When they differ from the shop's PHP, make the `composer` command run on the shop's PHP, then update the packages the message names again. For `endroid/qr-code`:

```bash
composer update endroid/qr-code
```

On PHP 8.4 that moves `endroid/qr-code` from 6.3.0 to 6.1.3, and `bin/magento` runs again.

## Sign-in stops at "Two-Factor Authentication Required"

The page reads `You need to configure Two-Factor Authorization in order to proceed to your store's admin area` and `An E-mail was sent to you with further instructions`, with only a **Logout** button.

**Cause:** Magento's forced provider list, `twofactorauth/general/force_providers`, is empty, so the password sign-in is sent to Magento's emailed configuration link. Without working mail the link never arrives. A new install saves `google,nebula_passkey` there, so the list is empty only when someone saved it empty, or on a store that already had administrators when Nebula was installed and had no value saved.

**Fix:** Name the providers, then sign in again. An account still inside its setup grace period reaches the dashboard with the grace banner and a **Set up now** link. The list is cumulative, so every administrator must set up every provider on it.

```bash
bin/magento config:set twofactorauth/general/force_providers google,nebula_passkey
bin/magento cache:clean config
```

See [Two-step verification setup](/admin/developer/getting-started/two-step-verification/).

## Static content deploy fails with a JShrink "Unclosed string" error

**Cause:** The deploy walks the theme's whole `web/` tree, including the build tooling under `web/node_modules`. Nebula ships `dev/js/minify_exclude/nebula_node_modules` and `dev/css/minify_exclude/nebula_node_modules` set to `/node_modules/` so that those files are skipped. A pipeline that resets the `dev/*` configuration removes that exclusion.

**Fix:** Keep both `minify_exclude` values, or set them again after your pipeline resets `dev/*`. The deploy order is on [Caching and production mode](/admin/developer/operations/caching-and-production/).

## The log warns "Nebula compiled manifest is missing"

The full warning in `var/log/system.log` reads `Nebula: Nebula compiled manifest is missing at <path>. Run "bin/magento nebula:compile" before serving admin requests in production mode.`, followed by the definition it served from a live resolve instead.

**Cause:** You are in production mode and `generated/nebula/definitions.php` does not exist or lacks the definition named in the message. A deploy that skips `nebula:compile`, or a `generated/` directory that was cleaned after it ran, is the usual cause. The admin keeps working: the resolver warns once per definition and answers from the cached live path, so the first requests are slower.

**Fix:** Compile the definitions.

```bash
bin/magento nebula:compile
```

See [Caching and production mode](/admin/developer/operations/caching-and-production/).

## A grid renders with no rows

**Cause:** The definition's `dataSource.config.collection` is not a registered alias. It must be an alias, not a class name. Aliases are bound in `di.xml` on the collection registry, and an unknown alias logs a warning in `var/log/system.log`.

**Fix:** Check that log, then bind the alias or correct the name. See [Data providers](/admin/developer/grids/data-providers/).

## A grid or form shows "Access denied" or nothing at all

**Cause:** The definition has no `acl` key. Access control is default deny: a definition with no `acl` is refused for every administrator.

**Fix:** Add the resource id to the definition and grant it to the role.

## A form renders twice, or the core form renders beside it

**Cause:** The route map is memoised per request and the generated layout is cached by handle. Nebula adds the form id to the layout cache key, so two forms on one route stay apart, but a stale entry from before a change to a `route`, `replaces` or `routeWhen` key can survive until it is cleaned.

**Fix:** Flush the layout cache.

```bash
bin/magento cache:clean layout block_html
```

## A definition change is not visible

**Cause:** In default mode the merged definition is cached under the `nebula_definitions` cache type. In production mode the compiled manifest is read instead. In developer mode definitions are read live on every request, so this does not happen there.

**Fix:** In default mode, clean the cache type.

```bash
bin/magento cache:clean nebula_definitions
```

In production mode, run `nebula:compile` again.

## The page renders but a custom Alpine component does nothing

**Cause:** Either the admin Content Security Policy is enforcing without `'unsafe-eval'`, or the page does not load the bundle your component lives in.

**Fix:** Open the browser console. If Alpine reports an expression error, see [Requirements](/admin/developer/getting-started/requirements/). If there is no error, list the scripts the page loads and check that your bundle is among them:

```js
Array.from(document.querySelectorAll('script[src]')).map(s => s.src.split('/').pop())
```

## An admin AJAX call fails with "Unexpected token '<' ... is not valid JSON"

**Cause:** The request never reached your controller, and the body is the admin HTML shell rather than JSON. Read the raw response body in the network tab before you look at the controller: if its first line is the comment `<!-- NEBULA_ROOT_PHTML_MARKER -->`, sitting above the doctype, this is the case. It never means a serialisation bug, because an endpoint that actually ran answers JSON, typically `{"success": true, "data": ...}`. There are three causes: an unresolved route, a missing form key or secret key, and an expired admin session.

**Fix:** Work through the three causes in order.

The first cause is a controller action added since the last cache clean. Outside production mode Magento loads the map of full action names to classes from the `config` cache and rebuilds it from the filesystem only when that cache is empty, so developer mode does not help. The unresolved route falls through to the admin's own 404 handling, which answers with the shell under a 404 status. Clean the cache:

```bash
bin/magento cache:clean config
```

The second cause is a request that carries no admin form key or secret key. Magento validates the form key on every admin POST, and the secret key on other requests when secret keys are enabled. On failure it abandons the dispatch and redirects to the admin startup page. `fetch` follows that redirect, so the client sees a 200 and an HTML page. Put the form key and the `isAjax` flag on the URL, taking the key from `$block->getFormKey()` in the template that renders your script:

```js
const url = endpoint + '?form_key=' + encodeURIComponent(formKey) + '&isAjax=true';
```

Magento answers a key failure with JSON only when `isAjax` is present in the query string. Sending `isAjax` in the POST body does not work.

The third cause is an admin session that has expired. A request from a signed out administrator is forwarded to `adminhtml/auth/login`, which renders the same shell and the same marker, so a call that worked an hour ago can start returning HTML with no code change. Sign in again in another tab and retry. `isAjax` on the query string prevents this too: with it the request is forwarded to `adminhtml/auth/deniedJson`, which answers `{"ajaxExpired": 1, "ajaxRedirect": "..."}` and lets your client detect the timeout.

## A third-party admin screen looks unstyled

**Cause:** Magento's convention is LESS at `view/adminhtml/web/css/source/_module.less`, compiled by the `Magento/backend` theme. Nebula has no parent theme and compiles nobody's LESS, so a module that styles its admin UI that way arrives with markup and no stylesheet.

**Fix:** The fix is on the module's side: a plain CSS file over Nebula's `--nebula-*` tokens, loaded from layout XML. See [CSS and JavaScript in your module](/admin/developer/extending/css-and-js/).

## A third-party UI Component grid renders as an empty shell

**Cause:** There is no Knockout runtime under Nebula. A `<uiComponent>` that Nebula does not replace is still read from layout and its container renders, but the JavaScript that fills it never runs.

**Fix:** Convert the XML with `nebula:ui:transform`, or install the [UI Bridge](/admin/developer/ui-bridge/), which converts at runtime.

## I am locked out after enabling two-step

**Cause:** A forced second factor is required and the administrator cannot complete it, for example because the device holding the passkey or the authenticator app is gone.

**Fix:** Reset the provider for that administrator, then sign in again.

```bash
bin/magento security:tfa:reset <admin username> nebula_passkey
bin/magento security:tfa:reset <admin username> google
```

`nebula:passkey:reset-two-step --user=<admin username>` resets Nebula's own two-step verification instead, and is the command only where `Magento_TwoFactorAuth` is disabled. See [Two-step verification setup](/admin/developer/getting-started/two-step-verification/).
