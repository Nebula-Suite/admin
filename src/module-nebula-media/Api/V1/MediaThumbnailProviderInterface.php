<?php

declare(strict_types=1);

namespace Nebula\Media\Api\V1;

/**
 * Where a listing row gets its thumbnail URL.
 *
 * This seam exists because of what the index changed. The media page used to list a folder through
 * `Storage::getFilesCollection()`, and Nebula Pro rewrote every row's `thumb_url` with a plugin on
 * that method: on a Pro install, every thumbnail on the page came from Pro's engine, including the
 * WebP and AVIF ones that Magento's Gd2 adapter cannot decode at all. Serving the listing from
 * `nebula_media_asset` instead means that collection is never built, so the plugin never fires, and
 * a switch made without this interface would silently take Pro's thumbnails away from the page it
 * was written for.
 *
 * Providers are asked in registration order and the FIRST NON-NULL answer wins, so a provider says
 * "not mine" by returning null rather than by knowing what else is registered. Free registers a
 * last-resort provider pointing at its own route; Pro registers one in front of it.
 *
 * A URL, not bytes. Whoever answers is committing to serve that URL, and is free to generate the
 * file lazily on first request, which is what both current implementations do.
 *
 * @api
 */
interface MediaThumbnailProviderInterface
{
    /**
     * A thumbnail URL for a media-relative path, or null if this provider cannot handle it.
     *
     * Must not throw. A thumbnail is decoration on a row that is otherwise fine, so a provider
     * that fails returns null and lets the next one try; the grid falls back to the full image
     * rather than showing a broken tile.
     */
    public function getThumbnailUrl(string $relativePath): ?string;
}
