<?php

declare(strict_types=1);

namespace Nebula\Media\Model\Thumbnail;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Image\Factory as ImageFactory;
use Psr\Log\LoggerInterface;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use Throwable;

/**
 * Free's own thumbnail cache: one sharded file per (source, size), generated once.
 *
 * WHY THIS EXISTS AT ALL. Thumbnails were served by `Storage::resizeFile()` through a dedicated
 * admin route, and that had two problems neither of which is about performance. This install uses
 * the MEDIA ROOT as the WYSIWYG storage root, so Magento's own thumbnail path building concatenates
 * without a separator and writes to `.thumbswysiwyg/…` — ugly but self-consistent, and it works
 * only because the read and the write agree on the same wrong name. And the route meant every tile
 * on a page was an authenticated admin request that re-entered Magento, rather than a static file
 * the webserver hands over.
 *
 * The cache key is `sha1(path|mtime|w|h|quality)`, so a replaced file gets a new key and cannot
 * serve a stale thumbnail. That is the whole invalidation strategy: nothing is ever overwritten,
 * so nothing needs purging to be correct. Orphans are a disk-space question for the cleanup cron,
 * not a correctness one.
 *
 * SHARDED TWO LEVELS, because a flat directory of 50,000 thumbnails is slow to stat on ext4 and
 * unpleasant on any filesystem. Same `ab/cd/` shape Nebula Pro's derivative cache already uses,
 * so the two look alike on disk and neither surprises anyone reading `pub/media/nebula/`.
 *
 * FORMATS. Magento's image adapter decodes what GD decodes: JPEG, PNG, GIF. WebP and AVIF are not
 * handled here and are not meant to be — a free install does not accept them on upload, and an
 * install that does has Nebula Pro, whose provider sits in front of free's and renders them with
 * its own engine. Returning null for a format we cannot decode is the honest answer and lets the
 * pool move on.
 */
class ThumbnailCache
{
    /** Where the cache lives, media-relative. Kept beside Pro's derivative cache, not inside it. */
    private const ROOT = 'nebula/thumbs';

    private const WIDTH = 320;
    private const HEIGHT = 240;
    private const QUALITY = 80;

    /** What GD will decode. Anything else is somebody else's job. */
    private const SUPPORTED = ['jpg', 'jpeg', 'png', 'gif'];

    /**
     * `thumb_state` values on the index row. 0 means "not attempted", which is the column default
     * and is never written from here — a row reaches this class only to leave it as 1 or 2.
     */
    private const STATE_GENERATED = 1;
    private const STATE_FAILED = 2;

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly ImageFactory $imageFactory,
        private readonly AssetIndex $assetIndex,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * The media-relative path of this asset's thumbnail, generating it if absent.
     *
     * Returns null when this cache cannot or should not produce one, which the caller treats as
     * "ask the next provider" rather than as an error.
     */
    public function get(string $relativePath, int $mtime): ?string
    {
        $extension = strtolower((string) pathinfo($relativePath, PATHINFO_EXTENSION));

        if (!in_array($extension, self::SUPPORTED, true)) {
            return null;
        }

        // A source that already failed to decode is not going to start decoding. Without this a
        // corrupt or truncated image is re-attempted on every single page load, forever, and the
        // only symptom is a listing that is mysteriously slow.
        if ($this->assetIndex->getThumbState($relativePath) === self::STATE_FAILED) {
            return null;
        }

        $target = $this->pathFor($relativePath, $mtime, $extension);
        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);

        try {
            if ($media->isExist($target)) {
                return $target;
            }
        } catch (Throwable) {
            return null;
        }

        return $this->generate($relativePath, $target) ? $target : null;
    }

    /**
     * `nebula/thumbs/ab/cd/<hash>.<ext>`.
     *
     * The mtime is IN the key, which is what makes a replaced file get a new thumbnail without
     * anything having to notice the replacement and purge.
     */
    private function pathFor(string $relativePath, int $mtime, string $extension): string
    {
        $hash = sha1(sprintf('%s|%d|%d|%d|%d', $relativePath, $mtime, self::WIDTH, self::HEIGHT, self::QUALITY));

        return sprintf('%s/%s/%s/%s.%s', self::ROOT, substr($hash, 0, 2), substr($hash, 2, 2), $hash, $extension);
    }

    private function generate(string $relativePath, string $target): bool
    {
        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);

        try {
            // `Magento\Framework\Image`, not the bare adapter: the four calls below are declared on
            // the wrapper and NOT on `AdapterInterface` (they live on the abstract adapter, so the
            // typed contract does not have them). Going through the factory also opens the file and
            // runs `checkDependencies()`, which is what turns a missing GD extension into an
            // exception here rather than a fatal further down.
            $image = $this->imageFactory->create($media->getAbsolutePath($relativePath));

            // `keepFrame(false)` so a portrait image is not padded into a landscape box: the grid
            // crops with CSS and a letterboxed thumbnail fights it. `constrainOnly(true)` so an
            // image already smaller than the box is copied rather than upscaled into mush.
            $image->keepAspectRatio(true);
            $image->keepFrame(false);
            $image->constrainOnly(true);
            $image->quality(self::QUALITY);
            $image->resize(self::WIDTH, self::HEIGHT);

            $media->create(dirname($target));
            $image->save($media->getAbsolutePath($target));

            $this->assetIndex->setThumbState($relativePath, self::STATE_GENERATED);

            return true;
        } catch (Throwable $exception) {
            // Remembered, so the next page load does not try again. A thumbnail is decoration on a
            // row that is otherwise correct, so this is a warning rather than a failure.
            $this->assetIndex->setThumbState($relativePath, self::STATE_FAILED);
            $this->logger->warning(sprintf(
                'Nebula media could not thumbnail "%s": %s',
                $relativePath,
                $exception->getMessage()
            ));

            return false;
        }
    }
}
