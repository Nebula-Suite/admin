<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Psr\Log\LoggerInterface;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use Throwable;

/**
 * Whether a file already exists in the library, byte for byte.
 *
 * One indexed lookup on `content_hash`, which is the cheapest useful answer available: the bytes
 * are already on disk at upload time, sha1 over them costs a read that has just happened anyway,
 * and the column is indexed. This is not the retrospective dedupe report — that needs perceptual
 * hashing, because a re-encoded JPEG is a duplicate to a merchant and a different file to sha1.
 * This is the thing that stops the library getting WORSE while that report is being built.
 *
 * THE HONESTY PROBLEM, which is the whole reason this class exists rather than a query inline.
 * `content_hash` is written on the upload path only: the CLI walk deliberately does not hash
 * 50,000 files to fill it. So most rows are NULL, and "no row matched" means one of two very
 * different things:
 *
 *   the folder is fully hashed  ->  there is genuinely no duplicate
 *   the folder is not           ->  we have no idea, and must not imply otherwise
 *
 * Reporting the second as the first is exactly the failure this estate keeps finding — a component
 * that looks configured-but-empty rather than unable to answer. {@see DuplicateVerdict} carries
 * the difference so a caller cannot accidentally collapse it, and the UI can say "no duplicate in
 * this folder" or "cannot check yet" rather than a confident silence that is sometimes a lie.
 */
class DuplicateFinder
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly AssetIndex $assetIndex,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * The sha1 of a media-relative file, or null when it cannot be read.
     */
    public function hash(string $relativePath): ?string
    {
        try {
            $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            $absolute = $media->getAbsolutePath($relativePath);

            $hash = @sha1_file($absolute);

            return $hash === false ? null : $hash;
        } catch (Throwable $exception) {
            $this->logger->warning(sprintf(
                'Nebula media could not hash "%s": %s',
                $relativePath,
                $exception->getMessage()
            ));

            return null;
        }
    }

    /**
     * Look for an identical file already in the library, excluding the path given.
     *
     * `$excludePath` is the file just uploaded: it is already indexed and hashed by the time this
     * runs, so without excluding it every upload would report itself as its own duplicate.
     */
    public function find(string $contentHash, string $directory, string $excludePath): DuplicateVerdict
    {
        if ($contentHash === '') {
            return DuplicateVerdict::unknown();
        }

        try {
            $matches = $this->assetIndex->findByContentHash($contentHash, $excludePath);
        } catch (Throwable $exception) {
            $this->logger->warning('Nebula media duplicate lookup failed: ' . $exception->getMessage());

            return DuplicateVerdict::unknown();
        }

        if ($matches !== []) {
            return DuplicateVerdict::duplicate($matches);
        }

        // Nothing matched. Whether that is an answer depends on how much of this folder has ever
        // been hashed, and a folder indexed by the CLI walk has been hashed not at all.
        $coverage = $this->assetIndex->hashCoverage($directory);

        if ($coverage['total'] > 0 && $coverage['hashed'] < $coverage['total']) {
            return DuplicateVerdict::unknown($coverage['total'] - $coverage['hashed']);
        }

        return DuplicateVerdict::none();
    }
}
