---
title: "Admin developer guide"
description: "How to install, build on and operate the Nebula admin: grids, forms, theming, extension points and operations."
edition: free
related:
  - /developer/install/
  - /admin/developer/getting-started/install/
  - /admin/developer/how-it-works/overview/
  - /admin/developer/reference/cheat-sheet/
---

Nebula is a replacement admin for Magento 2 and Mage-OS. It renders grids and forms on the server from JSON definitions, adds interactivity with Alpine.js, and styles everything with Tailwind CSS 4. Nothing Nebula renders uses Knockout or the UI Component runtime.

You install one Composer metapackage. It brings 25 modules and one adminhtml theme, and the theme applies itself.

| Section | What it covers |
| --- | --- |
| [Getting started](/admin/developer/getting-started/) | Requirements, install, what changes on your store, upgrade and troubleshooting |
| [How Nebula works](/admin/developer/how-it-works/) | How a core screen is replaced and how a JSON definition becomes HTML |
| [Grids](/admin/developer/grids/) | A working listing in three files, then validated examples |
| [Forms](/admin/developer/forms/) | Edit forms with fieldsets, validation and a data provider |
| [Snippets](/admin/developer/snippets/) | Templates and badge maps shared between grids and forms |
| [Theming](/admin/developer/theming/) | Skins, design tokens, branding and dark mode |
| [Configuration](/admin/developer/configuration/) | Every setting Nebula adds under Stores > Configuration |
| [UI Bridge](/admin/developer/ui-bridge/) | Running UI Component XML screens under Nebula |
| [Extending](/admin/developer/extending/) | Extension points, CSS and JavaScript in your module, generators |
| [Operations](/admin/developer/operations/) | CLI, caching, logs, security and quality gates |
| [Reference](/admin/developer/reference/) | Cheat sheet, ACL resources, events and glossary |
