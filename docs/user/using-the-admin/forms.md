---
title: "Working with forms"
description: "What Nebula adds to admin edit screens: the sticky action bar, tabbed layouts, validation, unsaved-work guards and the text editor."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/grids/
  - /admin/user/using-the-admin/product-form-layout/
  - /admin/user/using-the-admin/navigation/
---

Edit screens in the admin share one shape, and fields behave as described in the [Magento admin user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home). This page covers what Nebula changes.

![The form action bar](../images/using-the-admin/form-action-bar-light.png)
![The form action bar](../images/using-the-admin/form-action-bar-dark.png)

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-action-bar">The action bar</a></h3>
<p class="card-body">Back, Delete, Save and friends.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#tabs">Tabs</a></h3>
<p class="card-body">Panels across the top.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#validation">Validation</a></h3>
<p class="card-body">What happens when you press Save.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#unsaved-work">Unsaved work</a></h3>
<p class="card-body">The four places that warn you.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-text-editor">The text editor</a></h3>
<p class="card-body">Toolbar and HTML view.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## The action bar

The bar carries the record's name, a status chip where the record has one, and the buttons. It stays at the top while you scroll, so Save is always one click away.

| Button | What it does |
| --- | --- |
| Back | Returns to the list. It does not save |
| Delete | Asks before deleting. Absent on a new record and on view-only screens |
| Save and Continue | Saves and keeps you on the record |
| Save | Saves and returns to the list |

<kbd>Cmd</kbd> + <kbd>S</kbd> or <kbd>Ctrl</kbd> + <kbd>S</kbd> saves. Where the form has **Save and Continue**, that is the button it presses. Where **Save** is the only button, it returns you to the list.

Screens that step through records, such as reviews, add **Previous**, **Next**, **Save and Previous** and **Save and Next**. Screens whose values differ per store view add a scope switcher reading **Scope:**. Choosing a scope reloads the screen with that scope's values, and Save writes that scope.

</section>

<section class="panel">

## Tabs

![A form split into tabs, with the scope switcher](../images/using-the-admin/form-tabs-scope-light.png)
![A form split into tabs, with the scope switcher](../images/using-the-admin/form-tabs-scope-dark.png)

**Use tabbed edit layouts** turns the panels of the product, CMS page, CMS block and landing page edit screens into tabs across the top. Find it in [Configuration](/admin/developer/configuration/) under Nebula, Nebula Admin Theme, Settings. Category edit has its own layout choice, **Category View Type** in the same place. The shot above shows a category, which is tabbed by that setting.

</section>

<section class="panel">

## Validation

Press Save and the form checks itself first. If something is wrong nothing is submitted: the page scrolls to the first problem, marks the field, writes the reason beneath it, and shows how many problems were found. A problem inside a collapsed section opens that section.

</section>

<section class="panel">

## Unsaved work

Most forms do not warn you when you leave with unsaved changes. Four places do:

- the category tree, after dragging without saving the order;
- the category merchandiser;
- the email partial editor;
- the permission tree on the role screen.

</section>

<section class="panel">

## The text editor

Rich text fields use Nebula's own editor. Its toolbar covers headings, bold, italic, underline, strikethrough, quote, code block, lists, link, image, table, alignment, **Insert Variable**, **Insert Widget**, undo, redo and clear formatting. **Insert Image** opens the media library, with alternative text, alignment, width and height. Clicking an inserted picture, or double-clicking an inserted variable or widget, reopens its dialog.

### The HTML view

![The editor switched to its HTML view](../images/using-the-admin/wysiwyg-html-view-light.png)
![The editor switched to its HTML view](../images/using-the-admin/wysiwyg-html-view-dark.png)

**Show HTML** swaps the editor for the raw markup, and **Show Editor** swaps back. In HTML view, **Insert Widget…**, **Insert Image…** and **Insert Variable…** insert at the cursor. Your choice of view is remembered per field.

Content that the visual editor would change (a wrapper element, a class on a paragraph) opens in HTML view on its own, so it can be edited exactly. If you switch to **Show Editor**, the first edit you make there settles the markup. Opening a record and saving it never rewrites its content.

</section>
