<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Import;

use Magento\CatalogImportExport\Model\Import\Product as ImportProduct;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\File\Uploader;
use Nebula\Roles\Model\ValueComparator;

/**
 * Compares the `downloadable_links` column of a product import row with the stored links.
 *
 * Core finds the stored link by its file or URL and that of its sample, and stores an amount that is left
 * out as no price.
 */
class DownloadableLinksColumn
{
    /** Core writes these as they are, so the cell could name a link of another product. */
    private const IDS = ['link_id', 'price_id', 'website_id', 'product_id'];

    private const IDENTITY = ['link_url', 'link_file', 'link_type', 'sample_url', 'sample_file', 'sample_type'];

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Core sets this on every row of a downloadable product, to "separately" when the cell does not say.
     *
     * @param array<string, mixed> $row
     * @param mixed $stored the stored `links_purchased_separately`
     */
    public function changesPurchaseMode(ImportProduct $import, array $row, mixed $stored): bool
    {
        foreach ($this->links($import, $row['downloadable_links'] ?? null) as $link) {
            if (isset($link['purchased_separately'])) {
                return !ValueComparator::same($link['purchased_separately'], $stored ?? 0);
            }
        }

        return !ValueComparator::same(1, $stored ?? 0);
    }

    /**
     * @param array<string, mixed> $row
     * @param int|null $linkId null for a product that does not exist yet
     */
    public function changesPrice(ImportProduct $import, array $row, ?int $linkId): bool
    {
        $links = $this->links($import, $row['downloadable_links'] ?? null);
        $stored = $links === [] || $linkId === null ? [] : $this->stored($linkId);

        foreach ($links as $link) {
            if (array_intersect(self::IDS, array_keys($link)) !== []) {
                return true;
            }

            $identity = $this->identity($link);
            $matches = array_filter($stored, fn (array $candidate): bool => $this->identity($candidate) === $identity);

            foreach ($matches ?: [['price' => 0]] as $match) {
                if (abs((float) ($link['price'] ?? 0) - (float) $match['price']) >= 0.00001) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Files by name only, because core moves an uploaded file into a folder made from its name.
     *
     * @param array<string, mixed> $link
     * @return array<int, string>
     */
    private function identity(array $link): array
    {
        return array_map(static function (string $field) use ($link): string {
            $value = (string) ($link[$field] ?? '');

            return str_ends_with($field, '_file') && $value !== ''
                ? strtolower(Uploader::getCorrectFileName(basename($value)))
                : $value;
        }, self::IDENTITY);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function links(ImportProduct $import, mixed $cell): array
    {
        if (empty($cell)) {
            return [];
        }

        $links = is_array($cell) ? $cell : array_map(
            static function (string $line) use ($import): array {
                $pairs = [];
                foreach (explode($import->getMultipleValueSeparator(), $line) as $pair) {
                    [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, null);
                    if ($value !== null) {
                        $pairs[] = [$key, $value];
                    }
                }

                return $pairs;
            },
            explode(ImportProduct::PSEUDO_MULTI_LINE_SEPARATOR, (string) $cell)
        );

        return array_map(fn (array $link): array => $this->withCoreNames($link), array_values($links));
    }

    /**
     * @param array<int|string, mixed> $link key and value pairs, or values by key
     * @return array<string, mixed>
     */
    private function withCoreNames(array $link): array
    {
        $named = [];

        foreach ($link as $key => $value) {
            [$key, $value] = is_array($value) ? $value : [(string) $key, $value];

            if ($key === 'sample') {
                $type = preg_match('/\bhttps?:\/\//i', (string) $value) ? 'url' : 'file';
                $named['sample_type'] = $type;
                $named['sample_' . $type] = $value;
            } elseif ($key === 'url' || $key === 'file') {
                $named['link_type'] = $key;
                $named['link_' . $key] = $value;
            } else {
                $named[$key] = $value;
            }
        }

        return $named;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function stored(int $linkId): array
    {
        $connection = $this->resource->getConnection();

        return $connection->fetchAll(
            $connection->select()
                ->from(['link' => $this->resource->getTableName('downloadable_link')], self::IDENTITY)
                ->joinLeft(
                    ['price' => $this->resource->getTableName('downloadable_link_price')],
                    'price.link_id = link.link_id AND price.website_id = 0',
                    ['price']
                )
                ->where('link.product_id = ?', $linkId)
        );
    }
}
