<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Media\Config as MediaConfig;
use Magento\Catalog\Model\Product\Option;
use Magento\Catalog\Model\Product\Option\ValueFactory;
use Magento\Catalog\Model\Product\OptionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Api\Data\StockItemInterfaceFactory;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;

/**
 * Hands the input of a refused save back to the form of a product that does not exist yet.
 *
 * Core parks that input in the DataPersistor and its own form reads it back once (`Modifier\Eav::modifyData()`).
 * It parks the input of an existing product under the same key and names neither product, type nor attribute set in
 * it, so Nebula's form posts CONTEXT_FIELD and only input carrying the same context is taken.
 */
class RefusedNewProduct
{
    /** The type and attribute set a new product form was opened with; posted empty for an existing product. */
    public const CONTEXT_FIELD = 'nebula_new_product';

    /** Set on the product while it carries refused input, so a snippet can tell it from a blank new product. */
    public const FLAG = '_refused_input';
    public const STOCK_ITEM = '_refused_stock_item';
    public const SOURCE_ROWS = '_refused_source_rows';
    public const LINKS = '_refused_links';

    private const PERSISTOR_KEY = 'catalog_product';
    private const LINK_TYPES = ['related', 'upsell', 'crosssell'];
    private const ROLES = ['image', 'small_image', 'thumbnail', 'swatch_image'];

    public function __construct(
        private readonly DataPersistorInterface $dataPersistor,
        private readonly OptionFactory $optionFactory,
        private readonly ValueFactory $optionValueFactory,
        private readonly StockItemInterfaceFactory $stockItemFactory,
        private readonly CollectionFactory $productCollectionFactory,
        private readonly MediaConfig $mediaConfig,
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * What a new product form posts to say which product its input belongs to.
     *
     * @param string $typeId
     * @param string $attributeSetId
     * @return string
     */
    public function context(string $typeId, string $attributeSetId): string
    {
        return $typeId . ':' . $attributeSetId;
    }

    /**
     * Puts the refused input on the unsaved product and forgets it, whether or not it belonged to this form.
     *
     * @param Product $product carrying its type, attribute set and store
     * @return array<string, mixed> the typed field values, empty when there is nothing to restore
     */
    public function restoreTo(Product $product): array
    {
        $input = $this->dataPersistor->get(self::PERSISTOR_KEY);
        $this->dataPersistor->clear(self::PERSISTOR_KEY);

        $context = $this->context((string) $product->getTypeId(), (string) $product->getAttributeSetId());
        if (!is_array($input) || ($input[self::CONTEXT_FIELD] ?? null) !== $context) {
            return [];
        }
        if (!is_array($input['product'] ?? null)) {
            return [];
        }

        // Nothing ticked posts no key at all.
        $fields = $input['product'] + ['website_ids' => [], 'category_ids' => []];
        $fields = array_diff_key($fields, array_flip(['entity_id', 'type_id', 'attribute_set_id', 'store_id']));
        $options = $this->options((array) ($fields['options'] ?? []), $product);
        unset($fields['options']);
        $fields = $this->withPictures($fields);

        $product->addData($fields);
        $product->setData('options', $options);
        $product->setData(self::FLAG, true);
        $product->setData(self::STOCK_ITEM, $this->stockItem($fields));
        $product->setData(self::SOURCE_ROWS, $this->sourceRows($input));
        $product->setData(self::LINKS, $this->links((array) ($input['links'] ?? [])));

        return $fields;
    }

    /**
     * @param array<int|string, mixed> $rows
     * @param Product $product
     * @return list<Option>
     */
    private function options(array $rows, Product $product): array
    {
        $options = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !empty($row['is_delete'])) {
                continue;
            }
            $values = [];
            foreach ((array) ($row['values'] ?? []) as $value) {
                if (is_array($value) && empty($value['is_delete'])) {
                    $values[] = $this->optionValueFactory->create()->setData($value);
                }
            }
            unset($row['values']);
            $option = $this->optionFactory->create()->setData($row);
            $option->setProduct($product);
            $option->setValues($values);
            $options[] = $option;
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $fields
     * @return \Magento\CatalogInventory\Api\Data\StockItemInterface|null
     */
    private function stockItem(array $fields): ?object
    {
        $posted = (array) ($fields['quantity_and_stock_status'] ?? []) + (array) ($fields['stock_data'] ?? []);

        return $posted === [] ? null : $this->stockItemFactory->create(['data' => $posted]);
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array<string, mixed>>|null Null where the form showed no stock per source.
     */
    private function sourceRows(array $input): ?array
    {
        if (!in_array('sources', (array) ($input['nebula_sections'] ?? []), true)) {
            return null;
        }

        return array_values(array_filter((array) ($input['sources']['assigned_sources'] ?? []), is_array(...)));
    }

    /**
     * @param array<string, mixed> $posted
     * @return array<string, list<Product>> per link type, in the posted order
     */
    private function links(array $posted): array
    {
        $links = [];
        foreach (self::LINK_TYPES as $type) {
            $rows = array_filter((array) ($posted[$type] ?? []), is_array(...));
            usort($rows, static fn (array $a, array $b): int => ($a['position'] ?? 0) <=> ($b['position'] ?? 0));
            $ids = array_map('intval', array_column($rows, 'id'));
            if ($ids === []) {
                continue;
            }
            $collection = $this->productCollectionFactory->create();
            $collection->addAttributeToSelect(['name', 'sku', 'price', 'thumbnail', 'small_image']);
            $collection->addIdFilter($ids);
            $links[$type] = [];
            foreach ($ids as $id) {
                $linked = $collection->getItemById($id);
                if ($linked instanceof Product) {
                    $links[$type][] = $linked;
                }
            }
        }

        return $links;
    }

    /**
     * Turns the pictures back into fresh uploads.
     *
     * The refused save had already moved each file out of the upload folder and given it a gallery id, which was
     * rolled back with the product. Posting that id again fails, so each picture is copied back to the upload folder.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function withPictures(array $fields): array
    {
        $images = [];
        $restored = [];
        foreach ((array) ($fields['media_gallery']['images'] ?? []) as $image) {
            $file = is_array($image) && empty($image['removed']) ? (string) ($image['new_file'] ?? '') : '';
            if ($file === '' || !$this->copyToUploads($file)) {
                continue;
            }
            $restored[$file] = $file . '.tmp';
            $images[] = ['value_id' => null, 'file' => $restored[$file]] + $image;
        }

        $fields['media_gallery'] = ['images' => $images];
        foreach (self::ROLES as $role) {
            $fields[$role] = $restored[(string) ($fields[$role] ?? '')] ?? null;
        }

        return $fields;
    }

    /**
     * @param string $file path below the product media folder
     * @return bool
     */
    private function copyToUploads(string $file): bool
    {
        try {
            $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);

            return $media->copyFile($this->mediaConfig->getMediaPath($file), $this->mediaConfig->getTmpMediaPath($file));
        } catch (FileSystemException) {
            return false;
        }
    }
}
