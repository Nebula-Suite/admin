<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Setup\Patch\Data;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\ProductLabel\Model\Cache\LabelCacheCleaner;
use Nebula\ProductLabel\Model\Tone;

/**
 * Labels saved before the palette carry a free background hex. Each gets the tone whose fill is
 * nearest to it; the text colour is dropped, since every tone brings its own legible pair.
 *
 * The table comes from the declarative schema, which no patch dependency can express, and
 * describing a missing table throws. Without the table there is nothing to map. A missing column is
 * not guarded, so a broken schema fails loudly instead of recording the patch as applied.
 */
class MapColoursToTones implements DataPatchInterface
{
    private const TABLE = 'nebula_product_label';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly LabelCacheCleaner $cacheCleaner
    ) {
    }

    public function apply(): self
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        if (!$connection->isTableExists($table)) {
            return $this;
        }

        $rows = $connection->fetchPairs($connection->select()->from($table, ['label_id', 'bg_color']));
        foreach ($rows as $labelId => $background) {
            $connection->update(
                $table,
                ['tone' => Tone::nearest((string) $background)],
                ['label_id = ?' => (int) $labelId]
            );
        }
        if ($rows !== []) {
            $this->cacheCleaner->clean(true, []);
        }

        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
