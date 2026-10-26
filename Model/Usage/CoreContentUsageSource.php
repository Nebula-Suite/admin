<?php

declare(strict_types=1);

namespace Nebula\Media\Model\Usage;

use Magento\Framework\App\ResourceConnection;
use Nebula\Media\Api\V1\MediaUsageSourceInterface;

/**
 * Source A: what Magento already knows, read live.
 *
 * `Magento_MediaContent` maintains `media_content_asset` — asset to (entity type, id, field) — and
 * keeps it current through observers on save plus a synchronisation cron. It already covers CMS
 * pages, CMS blocks, categories and product descriptions, which is most of what a merchant means
 * by "where is this image used".
 *
 * READ LIVE, NOT COPIED. Nebula has its own listing index because core had no equivalent, but here
 * core does, and a copy of a table core already maintains is a second thing to keep fresh and a
 * second thing to be wrong. The only cost is a join per question, and the question is asked when a
 * merchant clicks delete or move, not while rendering a grid.
 *
 * WHAT THIS CANNOT SEE, which is why {@see MediaUsagePool} treats its silence carefully: core only
 * tracks assets present in `media_gallery_asset`, and that table is populated by the media gallery
 * synchronisation. A file uploaded outside it, or one uploaded before it last ran, has no asset row
 * at all — so this source finds nothing for it, and "nothing" here means "core has never heard of
 * this file", not "this file is unused". The pool distinguishes the two; a caller must not.
 */
class CoreContentUsageSource implements MediaUsageSourceInterface
{
    private const ASSET_TABLE = 'media_gallery_asset';
    private const CONTENT_TABLE = 'media_content_asset';

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    public function getLabel(): string
    {
        return (string) __('CMS content');
    }

    /**
     * @param string[] $relativePaths
     * @return array<string, MediaUsage[]>
     */
    public function findUsages(array $relativePaths): array
    {
        if ($relativePaths === []) {
            return [];
        }

        $connection = $this->resource->getConnection();

        // `path` is a TEXT column with no index, so this is a scan of the asset table. That is
        // acceptable at the size that table reaches (one row per known asset) and at the frequency
        // this is asked (a merchant action, not a render), and it is not worth an index Magento
        // would not know to maintain.
        $select = $connection->select()
            ->from(['a' => $this->resource->getTableName(self::ASSET_TABLE)], ['path'])
            ->join(
                ['c' => $this->resource->getTableName(self::CONTENT_TABLE)],
                'c.asset_id = a.id',
                ['entity_type', 'entity_id', 'field']
            )
            ->where('a.path IN (?)', $relativePaths);

        $usages = [];

        foreach ($connection->fetchAll($select) as $row) {
            $usages[(string) $row['path']][] = new MediaUsage(
                $this->getLabel(),
                (string) $row['entity_type'],
                (string) $row['entity_id'],
                (string) $row['field']
            );
        }

        return $usages;
    }

    /**
     * Whether core has an asset row for each of these paths.
     *
     * Not part of the interface: it is this source's own admission of what it does and does not
     * cover, and the pool asks for it by concrete type. A source that has no such blind spot has
     * nothing to answer here.
     *
     * @param string[] $relativePaths
     * @return string[] the paths core has never seen
     */
    public function findUnknownPaths(array $relativePaths): array
    {
        if ($relativePaths === []) {
            return [];
        }

        $connection = $this->resource->getConnection();

        $known = $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName(self::ASSET_TABLE), ['path'])
                ->where('path IN (?)', $relativePaths)
        );

        return array_values(array_diff($relativePaths, array_map('strval', $known)));
    }
}
