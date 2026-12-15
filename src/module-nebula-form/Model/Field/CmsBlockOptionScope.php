<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Field;

use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\DataObject;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Narrows a category's CMS block options to the blocks the category's store views can show.
 *
 * At a store view: blocks assigned to that view or to All Store Views. At the default scope: blocks
 * assigned to All Store Views or to any view whose store group has the category's root category,
 * so a Beauty category does not offer the Luma blocks. Rows that are not blocks ("Use shop
 * setting", the empty row) and the stored value always stay, so opening a form never drops a value.
 */
class CmsBlockOptionScope
{
    public const MATCH_ID = 'block_id';
    public const MATCH_IDENTIFIER = 'identifier';

    /** @var array<string, array<string, true>> allowed values per match field, by store set */
    private array $allowed = [];

    /** @var array<string, array<string, true>>|null every block value per match field */
    private ?array $all = null;

    /**
     * @param CollectionFactory $blockCollectionFactory
     * @param StoreManagerInterface $storeManager
     * @param array<string, string> $sources source model class => which block field its values carry
     */
    public function __construct(
        private readonly CollectionFactory $blockCollectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly array $sources = []
    ) {
    }

    /**
     * Filter a category attribute's options to the blocks valid where the category lives.
     *
     * @param AbstractAttribute $attribute
     * @param array<int, mixed> $options the source's rows
     * @param DataObject|null $category
     * @param int $storeId the form's store view, 0 for the default scope
     * @return array<int, mixed>
     */
    public function filter(AbstractAttribute $attribute, array $options, ?DataObject $category, int $storeId): array
    {
        $match = $this->matchField($attribute);
        $storeIds = $match === null ? null : $this->storeIds($category, $storeId);
        if ($storeIds === null) {
            return $options;
        }

        $allowed = $this->allowedValues($storeIds)[$match] ?? [];
        $blocks = $this->allValues()[$match] ?? [];
        $current = (string) $category?->getData((string) $attribute->getAttributeCode());

        return array_values(array_filter($options, static function (mixed $option) use ($allowed, $blocks, $current): bool {
            $value = (string) (is_array($option) ? ($option['value'] ?? '') : $option);

            return !isset($blocks[$value]) || isset($allowed[$value]) || $value === $current;
        }));
    }

    /**
     * Which block field the attribute's source puts in its option values, or null when it lists no blocks.
     *
     * @param AbstractAttribute $attribute
     * @return string|null
     */
    private function matchField(AbstractAttribute $attribute): ?string
    {
        $sourceModel = (string) $attribute->getSourceModel();
        if ($sourceModel === '') {
            return null;
        }
        foreach ($this->sources as $class => $match) {
            if (is_a($sourceModel, $class, true)) {
                return $match;
            }
        }

        return null;
    }

    /**
     * The store views whose blocks the category may show, or null when its root is unknown.
     *
     * @param DataObject|null $category
     * @param int $storeId
     * @return int[]|null
     */
    private function storeIds(?DataObject $category, int $storeId): ?array
    {
        if ($storeId !== Store::DEFAULT_STORE_ID) {
            return [Store::DEFAULT_STORE_ID, $storeId];
        }

        $path = explode('/', (string) $category?->getData('path'));
        $rootId = (int) ($path[1] ?? 0);
        if ($rootId === 0) {
            return null;
        }

        $storeIds = [Store::DEFAULT_STORE_ID];
        foreach ($this->storeManager->getStores() as $store) {
            if ((int) $this->storeManager->getGroup((string) $store->getStoreGroupId())->getRootCategoryId() === $rootId) {
                $storeIds[] = (int) $store->getId();
            }
        }

        return $storeIds;
    }

    /**
     * @param int[] $storeIds
     * @return array<string, array<string, true>>
     */
    private function allowedValues(array $storeIds): array
    {
        $key = implode(',', $storeIds);
        if (!isset($this->allowed[$key])) {
            $collection = $this->blockCollectionFactory->create();
            $collection->addStoreFilter($storeIds, false);
            $this->allowed[$key] = $this->index($collection);
        }

        return $this->allowed[$key];
    }

    /**
     * @return array<string, array<string, true>>
     */
    private function allValues(): array
    {
        return $this->all ??= $this->index($this->blockCollectionFactory->create());
    }

    /**
     * @param iterable<DataObject> $blocks
     * @return array<string, array<string, true>>
     */
    private function index(iterable $blocks): array
    {
        $index = [self::MATCH_ID => [], self::MATCH_IDENTIFIER => []];
        foreach ($blocks as $block) {
            $index[self::MATCH_ID][(string) $block->getId()] = true;
            $index[self::MATCH_IDENTIFIER][(string) $block->getData('identifier')] = true;
        }

        return $index;
    }
}
