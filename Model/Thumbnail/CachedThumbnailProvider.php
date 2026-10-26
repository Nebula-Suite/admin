<?php

declare(strict_types=1);

namespace Nebula\Media\Model\Thumbnail;

use Magento\Cms\Helper\Wysiwyg\Images;
use Nebula\Media\Api\V1\MediaThumbnailProviderInterface;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use Throwable;

/**
 * Free's thumbnails: a static file from {@see ThumbnailCache}, generated once on first sight.
 *
 * Registered LAST in the pool on purpose. It answers for every format GD can decode, so anything
 * registered in front of it — Nebula Pro's engine, which also handles WebP and AVIF — gets first
 * refusal.
 *
 * This used to point at an admin route (`nebulamedia/browser/thumbnail`) that resized through
 * `Storage::resizeFile()` on each request. The route is gone: it made every tile on the page an
 * authenticated request that re-entered Magento instead of a static file the webserver hands over,
 * and `Storage`'s own thumbnail path building writes to a malformed `.thumbswysiwyg/…` location
 * when the storage root is the media root, which worked only because the read and the write agreed
 * on the same wrong name.
 */
class CachedThumbnailProvider implements MediaThumbnailProviderInterface
{
    public function __construct(
        private readonly Images $imagesHelper,
        private readonly ThumbnailCache $cache,
        private readonly AssetIndex $assetIndex
    ) {
    }

    public function getThumbnailUrl(string $relativePath): ?string
    {
        try {
            // The mtime is part of the cache key, so a replaced file cannot serve a stale
            // thumbnail. Taken from the index rather than the filesystem: the row is already
            // loaded for the listing and a stat per tile would undo the point of the index.
            $row = $this->assetIndex->getByPath($relativePath);
            $mtime = (int) ($row['mtime'] ?? 0);

            $cached = $this->cache->get($relativePath, $mtime);

            if ($cached === null) {
                return null;
            }

            return rtrim($this->imagesHelper->getBaseUrl(), '/') . '/' . ltrim($cached, '/');
        } catch (Throwable) {
            return null;
        }
    }
}
