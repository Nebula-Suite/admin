<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\MediaGalleryApi\Api\Data\AssetInterfaceFactory;
use Magento\MediaGalleryApi\Api\GetAssetsByPathsInterface;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;
use Magento\MediaGalleryApi\Api\SaveAssetsInterface;
use Psr\Log\LoggerInterface;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use Throwable;

/**
 * Writes alt text, to core where core will take it and locally where it will not.
 *
 * NEVER RAW SQL INTO `media_gallery_asset`, and the reason is not purity. `Magento_MediaContent`
 * hangs plugins on the media-gallery save and delete interfaces to keep `media_content_asset` in
 * step — the very table the usage seam reads to decide whether a file can be moved or deleted. A
 * direct UPDATE skips those plugins, so the row is right and everything derived from it drifts,
 * and the symptom arrives much later as a move that was wrongly allowed.
 *
 * WHERE A VALUE GOES, and why it is not always the same place. Core refuses whole swathes of the
 * media tree through `IsPathExcludedInterface`, and has no row at all for anything its
 * synchronisation has not yet seen. Both are ordinary on a Nebula install. So:
 *
 *   core has a row, path not excluded  ->  core, through SaveAssetsInterface
 *   otherwise                          ->  `nebula_media_asset.local_title`
 *
 * The two never disagree about the same file, because nothing here copies between them. Core
 * answers where core has an answer; local answers where it does not. That is the same rule the
 * read side already follows, stated from the other end.
 */
class AssetMetadataWriter
{
    public function __construct(
        private readonly IsPathExcludedInterface $isPathExcluded,
        private readonly GetAssetsByPathsInterface $getAssetsByPaths,
        private readonly SaveAssetsInterface $saveAssets,
        private readonly AssetInterfaceFactory $assetFactory,
        private readonly AssetIndex $assetIndex,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Save alt text for one media-relative path.
     *
     * @throws LocalizedException when neither store would take it, because a merchant who typed
     *         something and was told nothing has no way to know it was discarded.
     */
    public function saveAltText(string $relativePath, string $altText): void
    {
        // No leading slash. Core stores and matches paths this way, and passing `/wysiwyg/x.jpg`
        // makes `IsPathExcluded` answer "excluded" for everything — a no-op that looks like it
        // worked. Found the hard way on the read side; the same trap applies here.
        $path = ltrim($relativePath, '/');
        $altText = trim($altText);

        if ($path === '') {
            throw new LocalizedException(__('The requested file is invalid.'));
        }

        if ($this->writeToCore($path, $altText)) {
            // Clear any local override, so the two stores cannot both hold a value and disagree
            // about which the merchant meant.
            $this->assetIndex->setLocalTitle($path, null);

            return;
        }

        $this->assetIndex->setLocalTitle($path, $altText === '' ? null : $altText);
    }

    /**
     * Try core. Returns false when core will not hold this path, which is not an error.
     */
    private function writeToCore(string $path, string $altText): bool
    {
        try {
            if ($this->isPathExcluded->execute($path)) {
                return false;
            }

            $assets = $this->getAssetsByPaths->execute([$path]);
            $asset = $assets[0] ?? null;

            if ($asset === null) {
                // Core has never indexed this file. Creating a row here would be inventing an
                // asset behind the synchroniser's back, with a hash and a source we would have to
                // make up; the local column is the honest place for it.
                return false;
            }

            // `AssetInterface` is read-only, so an edit is a new instance carrying every existing
            // value plus the changed one. Same shape as core's own `UpdateAsset`.
            $this->saveAssets->execute([
                $this->assetFactory->create([
                    'id' => $asset->getId(),
                    'path' => $asset->getPath(),
                    'title' => $altText === '' ? null : $altText,
                    'description' => $asset->getDescription(),
                    'width' => $asset->getWidth(),
                    'height' => $asset->getHeight(),
                    'size' => $asset->getSize(),
                    'hash' => $asset->getHash(),
                    'contentType' => $asset->getContentType(),
                    'source' => $asset->getSource(),
                ]),
            ]);

            return true;
        } catch (Throwable $exception) {
            // Falling back to local rather than failing: the merchant's intent is to label the
            // image, and a core-side problem should not stop that. Logged, because a core write
            // that keeps failing is worth knowing about.
            $this->logger->warning(sprintf(
                'Nebula media could not write alt text to the media gallery for "%s": %s',
                $path,
                $exception->getMessage()
            ));

            return false;
        }
    }
}
