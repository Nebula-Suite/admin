---
title: "Content"
description: "What Nebula adds to content screens: edit screens for pages and blocks, landing pages and the email header, footer and template editor."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/media/
  - /admin/user/using-the-admin/marketing/
  - /admin/user/using-the-admin/forms/
---

CMS pages and blocks, widgets and design configuration work as described in the [Magento admin user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home), apart from what is listed here.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#cms-pages-and-blocks">CMS pages and blocks</a></h3>
<p class="card-body">Edit screens and the text editor.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#landing-pages">Landing pages</a></h3>
<p class="card-body">Campaign pages with their own address and window.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#email-header-and-footer">Email header and footer</a></h3>
<p class="card-body">The shared email pieces and live preview.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#email-templates">Email templates</a></h3>
<p class="card-body">The split editor in template mode.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## CMS pages and blocks

Content, Pages and Content, Blocks are ordinary [lists](/admin/user/using-the-admin/grids/): clicking a row opens the full edit screen. The edit screens can be tabs or one long form, set by **Use tabbed edit layouts** (see [Working with forms](/admin/user/using-the-admin/forms/)). The content field is Nebula's [text editor](/admin/user/using-the-admin/forms/#the-text-editor).

![A CMS page edit screen in tabbed layout](../images/using-the-admin/cms-page-tabs-light.png)
![A CMS page edit screen in tabbed layout](../images/using-the-admin/cms-page-tabs-dark.png)

</section>

<section class="panel">

## Landing pages

Content, Landing Pages holds campaign pages with their own address, content and store scope, separate from CMS pages. **New Landing Page** creates one. The fields are panels or tabs, depending on **Use tabbed edit layouts**.

<details>
<summary>What each group holds</summary>

| Group | What it holds |
| --- | --- |
| General | Title, URL Key, Enabled, Store View. **Store View** takes more than one store view |
| Content | The page content, in the text editor |
| Products | **This page shows** chooses content only, products only, or both. Products are listed in the order you added them. To move one, remove it and add it again |
| Hub | A **List Heading** and a list of other landing pages, turning this page into an index of them. Left empty, the heading reads *Explore these pages* |
| Search Engine Optimization | Meta Title, Meta Description, Meta Keywords, Robots and the canonical address |
| Google Preview | How the meta title, URL and description would read in a search result |
| Campaign Window | Live From and Live Until, and where shoppers go outside that window |
| Design | The page layout |

</details>

**URL Key** is the address the page answers on. Two pages in different store views may share a key. A key that clashes with a category, product or CMS page in the same store is refused on save. **Canonical** can point at this page, at another address you type, or be left off.

**Live From** and **Live Until** use the store's timezone. Empty Live From means live as soon as it is enabled, empty Live Until means no end. Outside the window the page shows *page not found*, unless **Outside the Window** says to redirect: a temporary redirect (302) for a campaign that comes back, a permanent one (301) for a campaign that is over, to a CMS page or category chosen under **Send Shoppers To**. A destination that is disabled, deleted or not in the shopper's store view falls back to page not found. A disabled page never redirects. With the page cache on, the change shows within about five minutes of the time you set, as long as Magento's cron runs.

The list's **View** button opens the page on the storefront. Shows, Source and Live From are hidden at first; turn them on under **Columns**.

### Acting on several pages at once

Tick rows and the toolbar offers **Enable**, **Disable**, **Duplicate** and **Delete**, all needing the **Landing Pages** privilege (`Nebula_LandingPage::manage`, see [ACL and events](/admin/developer/reference/acl-and-events/)). **Duplicate** writes one copy per page, switched off, with *(copy)* added to the title and `-copy-` plus the original ID added to the URL key. Rename the copy and its key before you enable it. **Delete** warns that the URLs stop resolving immediately. A row that cannot be processed is skipped and counted. See [Working with lists](/admin/user/using-the-admin/grids/#mass-actions).

### The setup drawer

![The landing page setup drawer](../images/using-the-admin/landing-page-workflow-light.png)
![The landing page setup drawer](../images/using-the-admin/landing-page-workflow-dark.png)
**How to build this page** opens a drawer listing the build steps in order, with a count of essentials done and optional steps marked. Click a step to jump to its tab. Nothing is lost by saving before every step is finished.

</section>

<section class="panel">

## Email header and footer

![The email partial editor](../images/using-the-admin/email-partial-editor-light.png)
![The email partial editor](../images/using-the-admin/email-partial-editor-dark.png)
Marketing, Email Header and Footer edits the pieces shared by every transactional email, with the markup on the left and a live preview on the right.

| Control | What it does |
| --- | --- |
| Source, Styles, Custom CSS, Visual | The template markup, its styles, extra styles, and editing of the texts with the layout locked |
| Insert variable, widget, image | Insert at the cursor |
| Store view | The header and footer are stored per store view. Choose it before you start typing. Switching asks first if you have unsaved changes |
| Force theme, Base CSS | Which theme and styles the preview uses (*Theme email.css* or *Theme + Custom*) |
| Preview data | Sample data, or a real record you choose |
| Send test | Emails the current draft to an address you type. A test email always uses sample data, also when the preview shows a real record |
| Desktop, Mobile | The preview width |
| Save | Writes your changes |

An **Unsaved changes** chip appears as soon as you edit, and leaving the page raises the browser's own warning. There is no Delete: a partial is reverted, not removed.

:::caution[Reset to default does not work in this build]
The **Reset to default** button posts to a route that has no controller, so it raises an error toast and changes nothing. To get the shipped header or footer back for a store view, clear that store view's **Email Header Template** or **Email Footer Template** choice in the design configuration. Nebula saves your edits as a store-scoped override behind those two settings.
:::

:::note[Custom CSS is a working pane, not a second stylesheet]
Set **Base CSS** to *Theme + Custom* before typing in it. On save, the pane's contents are appended to **Styles** and the pane is emptied. With Base CSS left at *Theme email.css*, what you typed into Custom CSS is not saved.
:::

The preview simulates variables, layout blocks and sender data, so send a real test before a campaign. **Visual** edits the words and locks the layout. Each text has its own field, and the tables, styles, variables and links between the texts show as locked bars or labels. A changed sentence shows as typed in every store view that uses this template. Use **Source** to change formatting, move or remove a variable, or insert one. A template with a tag, comment or directive that is not closed can only be edited in **Source**.

</section>

<section class="panel">

## Email templates

Marketing, Email Templates is a [list](/admin/user/using-the-admin/grids/). Clicking a row or **Edit** opens the same split editor in template mode, adding **Template Name** and **Subject**. A template body is the same for every store view, so the store view picker only changes what the preview is rendered against.

![The transactional email template editor](../images/using-the-admin/email-template-editor-light.png)
![The transactional email template editor](../images/using-the-admin/email-template-editor-dark.png)
Set **Preview data** to **Real record** to render the template against an actual order or customer. You only get records your role may see, so a role without order access gets an empty picker. **Delete** asks first and returns you to the list.

Newsletters work as in Magento. See the [Magento admin user guide](https://experienceleague.adobe.com/en/docs/commerce-admin/user-guides/home).

</section>
