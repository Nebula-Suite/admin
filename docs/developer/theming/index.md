---
title: "Skins and theming"
description: "Nebula's look is a set of CSS custom properties."
template: concept
edition: free
related:
  - /admin/developer/extending/css-and-js/
  - /admin/developer/configuration/
  - /glossary/
---

Nebula's look is a set of CSS custom properties. A skin is a JSON file that sets them. Six skins ship, a merchant picks one under Stores › Configuration › Nebula › Nebula Admin Theme › Settings › Color Scheme, and any module can add another by dropping a file in `view/adminhtml/nebula/skin/`.

![Two skins side by side](../images/theming/skins-compare.png)

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/theming/skins/">Create your own skin</a></h3>
<p class="card-body">The file, the sections, dark mode, and how to ship it in a module</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/theming/tokens-reference/">Token reference</a></h3>
<p class="card-body">Every token with its default and where it is used</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/theming/branding/">Branding and dark mode</a></h3>
<p class="card-body">Logo, wordmark, favicon, login screen text, and how dark mode is chosen</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/theming/gallery/">Skin gallery</a></h3>
<p class="card-body">Every shipped skin drawn from its JSON file, in light mode and in dark mode</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="/admin/developer/extending/css-and-js/#a-theme-of-your-own">A theme of your own</a></h3>
<p class="card-body">A child theme that declares <code>&lt;parent&gt;Nebula/backend&lt;/parent&gt;</code>: chosen under Settings › Admin Theme, honoured by the resolver and the switcher, and where a project-built stylesheet lands</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

A skin changes values; it never adds a rule. For a module's own CSS and the component classes
the theme guarantees, see [CSS and JavaScript in your module](/admin/developer/extending/css-and-js/).

<section class="panel">

## Shipped skins

| Id | Label |
| --- | --- |
| `indigo` | Indigo |
| `slate` | Slate (Default) |
| `tokio-night` | Tokyo Night |
| `high-contrast` | ⚡ HIGH CONTRAST ⚡ |
| `accessible-deuteranopia` | Accessible (Green-Blind / Deuteranopia) |
| `accessible-protanopia` | Accessible (Red-Blind / Protanopia) |

Thirteen more (Amber, Dracula, Nord, Matrix, Magento Classic and others) are a separate download, [`nebula/module-admin-skins`](https://github.com/Nebula-Suite/nebula-admin-skins), installed with Composer like any module; its README has the steps. A store whose saved skin is no longer installed falls back to Slate.

The labels above are what the Color Scheme dropdown shows; the ids are what `bin/magento config:set nebula/theme/skin <id>` takes.

</section>
