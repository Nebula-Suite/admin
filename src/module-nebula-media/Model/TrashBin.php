<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Psr\Log\LoggerInterface;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use Nebula\Media\Model\ResourceModel\PathAlias;
use Nebula\Media\Model\ResourceModel\Trash;
use Throwable;

/**
 * Deleting a file by moving it somewhere it can be got back from.
 *
 * Bulk delete was irreversible, and core's folder delete has a confirmed data-loss defect
 * (magento2#38015), so an "are you sure?" dialog was the entire safety net. A dialog is not a
 * safety net — it is a speed bump in front of one that does not exist.
 *
 * THE BATCH IS THE UNIT, not the file. What a merchant regrets is the ACTION: deleting forty
 * images and wanting them back means wanting all forty, and a restore that works one row at a time
 * turns one mistake into forty corrections.
 *
 * FILES KEEP THEIR SHAPE UNDER `nebula/trash/<batch>/`. The trashed copy of `wysiwyg/womens/a.jpg`
 * is `nebula/trash/<batch>/wysiwyg/womens/a.jpg`, so a restore is a move back to a path that can
 * be derived from where the file is sitting rather than only from a database row. If this table is
 * ever lost, a human can still put the library back with `mv`.
 */
class TrashBin
{
    /** Media-relative root. Excluded from the index walk; see `MediaIndexer::SKIP_DIRECTORIES`. */
    public const ROOT = 'nebula/trash';

    /** Days a batch survives. Stored per row at deletion time, so shortening this is not retroactive. */
    private const RETENTION_DAYS = 30;

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly Trash $trash,
        private readonly AssetIndex $assetIndex,
        private readonly PathAlias $pathAlias,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Move files into the trash. Returns the batch id, which is how they come back.
     *
     * @param string[] $relativePaths
     * @throws LocalizedException
     */
    public function trash(array $relativePaths, string $batchId): int
    {
        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $now = time();
        $rows = [];

        foreach ($relativePaths as $relativePath) {
            $relativePath = ltrim($relativePath, '/');
            $trashPath = self::ROOT . '/' . $batchId . '/' . $relativePath;

            try {
                $size = (int) ($media->stat($relativePath)['size'] ?? 0);

                $media->create(dirname($trashPath));
                $media->renameFile($relativePath, $trashPath);
            } catch (Throwable $exception) {
                // One file failing must not strand the ones already moved: they are recorded
                // below and remain restorable. Reported so the caller can tell the merchant the
                // delete was partial rather than silently losing the difference.
                $this->logger->warning(sprintf(
                    'Nebula media could not trash "%s": %s',
                    $relativePath,
                    $exception->getMessage()
                ));

                continue;
            }

            $rows[] = [
                'batch_id' => $batchId,
                'original_path_hash' => hash('sha256', $relativePath),
                'original_path' => $relativePath,
                'trash_path' => $trashPath,
                'size' => $size,
                'deleted_at' => $now,
                'retention_days' => self::RETENTION_DAYS,
            ];
        }

        // The ledger is written AFTER the bytes have moved and before anything is announced. A row
        // for a file still at its original path would offer a restore that does nothing; bytes in
        // the trash with no row are unreachable except by hand.
        $this->trash->record($rows);

        foreach ($rows as $row) {
            $this->assetIndex->forgetPath($row['original_path']);
        }

        return count($rows);
    }

    /**
     * Put a whole batch back.
     *
     * @return array{restored: int, blocked: string[]}
     * @throws LocalizedException
     */
    public function restore(string $batchId): array
    {
        $entries = $this->trash->getBatch($batchId);

        if ($entries === []) {
            throw new LocalizedException(__('That deletion is no longer available to restore.'));
        }

        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $restored = [];
        $blocked = [];

        foreach ($entries as $entry) {
            $original = (string) $entry['original_path'];
            $trashPath = (string) $entry['trash_path'];

            try {
                // Something new may occupy the old path — an upload, or a file moved there since.
                // Overwriting it would make a restore destructive, which defeats the point.
                if ($media->isExist($original)) {
                    $blocked[] = $original;

                    continue;
                }

                if (!$media->isExist($trashPath)) {
                    // Purged, or removed by hand. The row is the only thing left and it is a lie.
                    $blocked[] = $original;

                    continue;
                }

                $media->create(dirname($original));
                $media->renameFile($trashPath, $original);

                $restored[] = (int) $entry['entity_id'];
            } catch (Throwable $exception) {
                $blocked[] = $original;
                $this->logger->warning(sprintf(
                    'Nebula media could not restore "%s": %s',
                    $original,
                    $exception->getMessage()
                ));
            }
        }

        // Only the rows whose bytes actually moved back. A blocked entry stays in the trash, so a
        // merchant can free the path and try again rather than losing the file to a failed restore.
        $this->trash->forget($restored);

        return ['restored' => count($restored), 'blocked' => $blocked];
    }

    /**
     * Delete expired batches for real. Returns how many files were destroyed.
     */
    public function purgeExpired(?int $now = null): int
    {
        $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $expired = $this->trash->getExpired($now ?? time());
        $purged = [];

        foreach ($expired as $entry) {
            try {
                if ($media->isExist((string) $entry['trash_path'])) {
                    $media->delete((string) $entry['trash_path']);
                }

                $purged[] = $entry;
            } catch (Throwable $exception) {
                // Left in the ledger deliberately: a row whose bytes could not be deleted is a
                // file still taking up disk, and dropping the row would make it invisible.
                $this->logger->warning(sprintf(
                    'Nebula media could not purge "%s": %s',
                    $entry['trash_path'],
                    $exception->getMessage()
                ));
            }
        }

        $this->trash->forget(array_map(static fn (array $entry): int => (int) $entry['entity_id'], $purged));

        // After the ledger, so a purged entry no longer protects its own aliases.
        foreach ($purged as $entry) {
            $this->pathAlias->forget([(string) $entry['original_path']], (int) $entry['deleted_at']);
        }

        return count($purged);
    }
}
