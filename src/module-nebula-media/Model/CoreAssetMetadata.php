<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;
use Throwable;

/**
 * Per-asset metadata a merchant may have curated in Magento's own media gallery.
 *
 * DECIDED: CORE'S ROW WINS. When `media_gallery_asset.title` holds a value for a path, that is the
 * alt text this library shows. The reasoning is that a merchant who typed something into the
 * native gallery typed it about the asset, not about a Nebula surface, and quietly preferring our
 * own copy would make the two screens disagree about the same file with no way to tell which is
 * authoritative. Core's table is also what the rest of Magento reads, so agreeing with it is what
 * keeps Nebula from becoming a place where metadata goes to be forgotten.
 *
 * WHY THIS IS A JOIN AND NOT A MIGRATION. Copying core's titles into our own table once would
 * freeze them: an edit made in the native gallery afterwards would never reach us. Reading them
 * per page keeps a merchant's existing work visible without claiming ownership of it.
 *
 * THE EXCLUSION GATE IS NOT OPTIONAL. `Magento_MediaGalleryCatalog` excludes `catalog/product`
 * outright and core's synchronisation only ever indexes four extensions, so for most of a real
 * library core has no row and never will. Writing one would be worse than useless: core hangs
 * plugins on its own delete interfaces to clean `media_content_asset`, and its `GetOutdatedRelations`
 * reaper operates on assumptions rows we invented do not satisfy. So an excluded path is never
 * looked up and never written back; those keep a local value instead, which is what Phase 3's
 * per-asset alt text will store.
 *
 * READ ONLY, for now. Writing back through `SaveAssetsInterface` is the other half of the decision
 * and lands with the editing UI, because a write path with no UI is a claim nobody can check.
 */
class CoreAssetMetadata
{
    private const TABLE = 'media_gallery_asset';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly IsPathExcludedInterface $isPathExcluded
    ) {
    }

    /**
     * Titles and descriptions for the paths on one page, keyed by media-relative path.
     *
     * One query for the whole page rather than one per row, and scoped to the paths actually
     * being shown, so it stays bounded by the page size however large the library is.
     *
     * @param string[] $relativePaths
     * @return array<string, array{title: ?string, description: ?string}>
     */
    public function forPaths(array $relativePaths): array
    {
        $wanted = [];
        foreach ($relativePaths as $path) {
            // Core stores media-relative paths with NO leading slash (`wysiwyg/womens/x.jpg`),
            // and `IsExcluded` matches them the same way. Verified against a real install rather
            // than assumed: passing `/wysiwyg/x.jpg` makes core answer "excluded" for everything,
            // which silently turns this whole join into a no-op that still looks like it works.
            $normalised = ltrim($path, '/');

            if (!$this->isExcluded($normalised)) {
                $wanted[$normalised] = $normalised;
            }
        }

        if ($wanted === []) {
            return [];
        }

        try {
            $connection = $this->resource->getConnection();
            $select = $connection->select()
                ->from($this->resource->getTableName(self::TABLE), ['path', 'title', 'description'])
                ->where('path IN (?)', array_keys($wanted));

            $rows = $connection->fetchAll($select);
        } catch (Throwable) {
            // Core's table is absent or unreadable. Metadata is an enhancement on a listing that
            // is otherwise complete, so the page renders without it.
            return [];
        }

        $metadata = [];
        foreach ($rows as $row) {
            $ourPath = ltrim((string) $row['path'], '/');

            $title = $row['title'] === null ? null : trim((string) $row['title']);
            $description = $row['description'] === null ? null : trim((string) $row['description']);

            // A row that exists with an empty title is not a curated value; it is core's
            // synchroniser having created a placeholder. Treated as absent so it cannot beat a
            // local value later.
            if ($title === '' && $description === '') {
                continue;
            }

            $metadata[$ourPath] = [
                'title' => $title === '' ? null : $title,
                'description' => $description === '' ? null : $description,
            ];
        }

        return $metadata;
    }

    /**
     * Is this path outside what core's gallery will ever hold?
     */
    public function isExcluded(string $relativePath): bool
    {
        try {
            return $this->isPathExcluded->execute(ltrim($relativePath, '/'));
        } catch (Throwable) {
            // If core cannot answer, assume excluded: not reading is safe, reading the wrong
            // table is not.
            return true;
        }
    }
}
