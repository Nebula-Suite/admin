---
title: "Media"
description: "The Nebula media library that replaces the stock Media Gallery: folders, moves, renames and deletes."
template: concept
edition: free
related:
  - /admin/user/using-the-admin/content/
  - /admin/user/using-the-admin/catalog/
---

Content > Media is the store's image library. The same screen appears as a picker when you insert an image into a page, a block or an email.

It replaces the stock Media Gallery, whose menu entry Nebula removes. The permission is unchanged (`Magento_Cms::media_gallery`), so any role that could open the stock gallery can open this one.

![The media library](../images/using-the-admin/media-library-light.png)
![The media library](../images/using-the-admin/media-library-dark.png)

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-layout">The layout</a></h3>
<p class="card-body">Tree, grid and details panel.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#folders">Folders</a></h3>
<p class="card-body">Create, rename and delete.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#uploading">Uploading</a></h3>
<p class="card-body">Press Upload or drag files.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#working-with-several-images-at-once">Working with several images at once</a></h3>
<p class="card-body">Move to and bulk delete.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-details-panel">The details panel</a></h3>
<p class="card-body">Name, alt text and the URL.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#deleting">Deleting</a></h3>
<p class="card-body">What refuses a delete.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## The layout

The folder tree is down the left, the images in the middle, and a details panel opens on the right when you click an image. Use the **Search images** box to narrow the current folder. A line at the foot of the grid says when the library was last indexed.

If the grid says **The media index is empty**, nobody has built the index yet. Ask whoever runs your store to build it, as described in [Index the media library](/admin/developer/getting-started/install/#3-index-the-media-library).

</section>

<section class="panel">

## Folders

Create, rename and delete folders with the plus above the tree and the pencil and bin on each folder (never on the library root). Renaming a folder moves every image inside it. Deleting asks first.

Deleting a folder is refused if any image anywhere inside it is still used on a page, a block or a product. The message names up to three of the places. It is the same check as deleting a single image.

Which folders the library may write into is Magento's own list, `system/media_storage_configuration/allowed_resources/media_gallery_image_folders`, not a field in the admin. Both Magento_Cms and Magento_Catalog contribute to it. Outside that list, images are recorded by `bin/magento nebula:media:index` as not browsable (see [the CLI page](/admin/developer/operations/cli/)).

Eleven folders are refused whatever that list says: `downloadable`, `customer`, `customer_address`, `import`, `export`, `tmp`, `captcha`, `analytics`, `sitemap`, `theme_customization` and `.thumbs`. They hold invoices, purchased files and working data rather than pictures.

The tree also shows folders you cannot write into (the library root, for one) so you can reach the allowed folders inside them. They are not offered as a move destination.

</section>

<section class="panel">

## Uploading

![Dragging images onto the library](../images/using-the-admin/media-upload-dropzone-light.png)
![Dragging images onto the library](../images/using-the-admin/media-upload-dropzone-dark.png)
Press **Upload** or drag files onto the grid. Both upload into the folder you have open. Dragging shows a **Drop images to upload** overlay.

:::caution[Not every folder you can see accepts an upload]
The library root never does, and neither does a folder that only exists as the parent of an allowed one. Nothing greys out beforehand. The upload is sent, Magento refuses it, and the screen shows the refusal. Creating a folder there is refused for the same reason. Open an allowed folder first.
:::

</section>

<section class="panel">

## Working with several images at once

Tick images to get a bar with **Clear**, **Move to** and **Delete selected**. You can also drag images onto a folder in the tree or the breadcrumb trail. Dragging a ticked image moves everything ticked. Dragging an unticked one moves only that image.

**Move to** is all or nothing. If any image in the selection cannot safely be moved, none of them move and the screen says why. That is deliberate: moving an image breaks every page that points at it, and nothing else would tell you it had happened.

A drop is the same operation as **Move to**, so it is refused on the same grounds. The current folder and folders you may not write into never take a drop.

:::caution[A bulk delete is not all or nothing]
The images are deleted one at a time, and the first one that is still used somewhere stops the run. The ones before it are already gone. The message says where the offending image is used, a CMS page and the field inside it for example, but not which image it was. The grid is not refreshed after a failure, so images that have already gone may still be on screen. Reload the folder and look at what is left before you try again.
:::

</section>

<section class="panel">

## The details panel

![The image details panel](../images/using-the-admin/media-details-panel-light.png)
![The image details panel](../images/using-the-admin/media-details-panel-dark.png)
Click an image to open **Details**: the file name (editable, extension kept), dimensions, size, type, the URL with a copy button, **Alternative text** saved with the image, and **Delete**.

:::caution[Renaming is not checked against what uses the image]
Where **Move to** refuses when a picture is used on a page, renaming does not. The file is renamed, anything pointing at the old name is left pointing at nothing, and nothing on screen says so. No reference is rewritten afterwards. Rename a picture before you use it, not after. If you have to rename one that is already in use, fix the pages, blocks and products yourself. Renaming a folder does the same to every image inside it.
:::

As a picker, the panel also asks for **Alternative text for this insert** (overriding the saved one), **Alignment** and **Width, Height**.

</section>

<section class="panel">

## Deleting

Deleting is refused only when a reference is actually found, and the message names up to three places. Remove the references first. If a usage source fails, or Magento's media gallery synchronisation has never indexed the file, the delete goes ahead and the incomplete answer goes to the log. Move is stricter and refuses whenever the answer is incomplete.

There is no trash to restore from. A deleted file is gone.

</section>
