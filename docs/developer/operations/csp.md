---
title: "Content Security Policy (CSP) in the Nebula admin theme"
description: "Magento's admin CSP ships report-only by default."
template: concept
edition: free
related:
  - /admin/developer/operations/security/
  - /admin/developer/operations/bfcache/
  - /storefront/developer/operations/security-csp/
---

Nebula's inline scripts and styles carry a per request nonce, so the admin keeps working when its Content Security Policy is switched from report only to enforce. This page explains why that matters, how the nonce is added, and what the policy still has to allow.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#why-this-exists">Why this exists</a></h3>
<p class="card-body">Report only versus enforce.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-mechanism-no-viewmodel--objectmanager-needed">The mechanism</a></h3>
<p class="card-body">How the nonce is added.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-transform">The transform</a></h3>
<p class="card-body">Static, interpolated and style.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#scope-note-alpine--unsafe-eval-is-a-standing-requirement-not-a-loose-end">Scope note</a></h3>
<p class="card-body">Alpine needs unsafe-eval.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#status-checklist">Status checklist</a></h3>
<p class="card-body">What is converted.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#testing">Testing</a></h3>
<p class="card-body">Verify under enforced CSP.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>


## Why this exists

Magento's admin CSP ships **report-only** by default. Flipping it to **enforce** (a
standard hardening step, and something merchants with strict security postures do)
blocks every inline `<script>` / `<style>` that lacks a per-request **nonce**. Nebula
authors a lot of inline scripts, Alpine component registrations, snippet bootstraps,
one-off page glue, so under enforced CSP large parts of the admin UI would silently
stop executing. This document tracks making every Nebula-authored inline script/style
CSP-nonce-safe, and is the checklist for that pass.

## The mechanism (no ViewModel / ObjectManager needed)

`$secureRenderer`, `Magento\Framework\View\Helper\SecureHtmlRenderer`, is
**auto-injected into every `.phtml`** by Magento's template engine, exactly like
`$escaper`. It renders a tag carrying the current request's CSP nonce:

```php
<?= /* @noEscape */ $secureRenderer->renderTag('script', [], $js, false) ?>
```

emits `<script nonce="…">$js</script>`. The 2nd arg is extra attributes (`[]`), the
4th (`false`) means "do not HTML-escape the body", it is JS/CSS, not markup.

Add the type hint to each converted template's header:

```php
/** @var \Magento\Framework\View\Helper\SecureHtmlRenderer $secureRenderer */
```

## The transform

### Static inline script (no `<?php` / `<?=` inside the tag)

Wrap the JS in a **NOWDOC** (`<<<'SCRIPT'`) so it is preserved verbatim, then render:

```php
<?php
$myScript = <<<'SCRIPT'
document.addEventListener('alpine:init', () => {
    Alpine.data('nebulaThing', () => ({ open: false }));
});
SCRIPT;
?>
<?= /* @noEscape */ $secureRenderer->renderTag('script', [], $myScript, false) ?>
```

### Interpolated inline script (has `<?= … ?>` inside the tag)

Assemble the body as a PHP string first, escaping **every** dynamic value with
`$escaper->escapeJs()`, using a **HEREDOC** (`<<<SCRIPT`, interpolating):

```php
<?php
$config = $escaper->escapeJs($block->getData('config_json'));
$myScript = <<<SCRIPT
window.NebulaThing = JSON.parse("{$config}");
SCRIPT;
?>
<?= /* @noEscape */ $secureRenderer->renderTag('script', [], $myScript, false) ?>
```

`escapeJs()` on interpolated values is mandatory, the nonce authorises the tag, it
does not sanitise its contents.

### Inline style

Identical, with `renderTag('style', [], $css, false)`.

## Scope note: Alpine + `unsafe-eval` is a standing requirement, not a loose end

Nonces cover **inline scripts**. They do **not** cover Alpine's `x-` directive
evaluator, which compiles each expression with `new AsyncFunction(...)` and therefore
needs `script-src 'unsafe-eval'`. That is a policy-level permission, not a per-tag one,
so declare it once in `csp_whitelist.xml`.

Restated 2026-08-11 so it stops reading as outstanding work: **this allowance is
permanent.** It is a consequence of choosing Alpine, which is the choice that lets a
screen be described in markup and JSON instead of in a component class, 1,113 inline
`x-` expressions across 114 templates, plus everything the JSON form and grid renderers
emit at runtime. Alpine's CSP-safe build (`@alpinejs/csp`) removes the evaluator and with
it the ability to write an expression in an attribute at all, so adopting it would be a
rewrite of the authoring model rather than a build flag, and the JSON renderers would
have nothing left to emit. A strict enforced admin CSP is a stated non-goal; see
[Known limitations](/admin/developer/operations/known-limitations/).

## Status checklist

> ✅ **PASS COMPLETE.** Every un-nonced inline `<script>`/`<style>` across all ~30
> Nebula-authored templates below is now rendered via `$secureRenderer->renderTag(...)`
>, 17 static (nowdoc), 12 interpolated (output-buffered, so every `escapeJs()` value
> is preserved verbatim), plus `root.phtml` (output-buffered; `$secureRenderer` fetched
> via the documented `nebula:allow-object-manager` exception, since root.phtml is
> rendered by `Result\Page`, not the block template engine). Verified: every modified
> `.phtml` passes `php -l`, the phpcs gate stays at **0 errors**, and a re-scan finds
> **0** remaining un-nonced inline tags. The `[ ]` boxes below are the original
> work-list, all are done. **Still needs a human:** browser-verify under *enforced*
> admin CSP (below), with `unsafe-eval` allowed via `csp_whitelist.xml`, that allowance
> is permanent, not a step to remove later. See the scope note above.

### Already nonced (pre-existing, no action)
The module bootstraps already use `renderTag`: `NebulaComponent`, `NebulaForm`,
`NebulaGrid`, `NebulaQuill` `scripts.phtml`, the `vendor-*`
templates, and ~10 NebulaTheme managers (review/rating, tax/rate, creditmemo, …).

### Converted
- [x] `NebulaTheme/.../eav/snippet/stock_fields.phtml`, pattern proof (`b36327e`)

### To convert, static (mechanical nowdoc wrap)
<details>
<summary>Show the static templates</summary>

- [ ] `Nebula/Magento_Backend/templates/page/shopinfo.phtml` (style only)
- [ ] `Nebula/Magento_Backend/templates/admin/login.phtml`
- [ ] `Nebula/Magento_Backend/templates/store/switcher.phtml`
- [ ] `Nebula/Magento_Config/templates/system/config/form/field/array.phtml`
- [ ] `Nebula/Magento_Theme/templates/partials/runtime-bootstrap.phtml`
- [ ] `Nebula/Magento_User/templates/admin/forgotpassword.phtml`
- [ ] `NebulaTheme/.../eav/snippet/category_products.phtml`
- [ ] `NebulaTheme/.../eav/snippet/category_sortby_fields.phtml`
- [ ] `NebulaTheme/.../eav/snippet/media_gallery.phtml`
- [ ] `NebulaTheme/.../eav/snippet/tier_prices.phtml`
- [ ] `NebulaTheme/.../snippet/attribute_options.phtml`
- [ ] `NebulaTheme/.../snippet/bundle_settings.phtml`
- [ ] `NebulaTheme/.../snippet/role_resources_tree.phtml`
- [ ] `NebulaTheme/.../snippet/role_users_grid.phtml`
- [ ] `NebulaTheme/.../snippet/stores_tree.phtml`
- [ ] `NebulaTheme/.../snippet/design_config_tree.phtml` (script + style)
- [ ] `NebulaTheme/.../snippet/coupon_generator.phtml` (2 scripts)

</details>

### To convert, interpolated (careful string assembly + escapeJs)
<details>
<summary>Show the interpolated templates</summary>

- [ ] `Nebula/Magento_Backend/templates/dashboard/chart.phtml`
- [ ] `Nebula/Magento_Backend/templates/widget/grid/massaction.phtml`
- [ ] `Nebula/Magento_Captcha/templates/default.phtml`
- [ ] `Nebula/Magento_Config/templates/system/config/tabs.phtml`
- [ ] `Nebula/Magento_TwoFactorAuth/templates/tfa/provider/google_auth.phtml`
- [ ] `Nebula/Magento_TwoFactorAuth/templates/tfa/provider/google_configure.phtml`
- [ ] `NebulaTheme/.../attribute-set/edit.phtml`
- [ ] `NebulaTheme/.../eav/form-with-drawer.phtml`
- [ ] `NebulaTheme/.../eav/form-with-sidebar-tabbed.phtml` (script + style)
- [ ] `NebulaTheme/.../eav/snippet/category_navigation_tree.phtml` (2 scripts)
- [ ] `NebulaTheme/.../widget/widget-instance-wizard.phtml` (3 scripts)

</details>

### To convert, high blast radius (do last, browser-verify)
- [ ] `Nebula/Magento_Theme/templates/root.phtml` (4 scripts + 2 styles), the admin
  root template; a mistake here breaks every admin page.

## Testing

After the pass, verify under **enforced** admin CSP (not report-only) and watch the
browser console for CSP violations (should be none):

1. Enable enforcement for the admin area (`Magento_Csp`; via `config:set` on the CSP
   mode, or a `csp_whitelist.xml` with `mode="enforce"` for `admin`).
2. Click through: dashboard, a grid, a form (EAV + simple), the login/forgot-password
   pages, the widget wizard.
3. Any remaining violation is either a missed inline tag (convert it) or Alpine's
   `unsafe-eval` (allow via `csp_whitelist.xml`, see the scope note above).

Enforced-with-`unsafe-eval` is as far as this goes. A *strict* enforced policy, nonce
or hash with no `unsafe-eval`, is a stated non-goal, so a violation from Alpine's
evaluator under one of those is the expected result rather than something to chase.

Every `php -l` and `phpcs` must stay clean; these are `.phtml`, in the phpcs gate.
