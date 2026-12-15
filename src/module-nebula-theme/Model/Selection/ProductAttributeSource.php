<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\DataObject;

/**
 * Product attributes by label or code, under `catalog_product_attribute`.
 *
 * Only the attributes core's attribute grid lists: invisible system attributes have an edit page
 * nobody should be sent to.
 */
class ProductAttributeSource extends AbstractRecordSource
{
    /** `Magento\Catalog\Controller\Adminhtml\Product\Attribute`, which its Edit action inherits. */
    public function getAclResource(): string
    {
        return 'Magento_Catalog::attributes_attributes';
    }

    protected function getCollectionName(): string
    {
        return Collection::class;
    }

    protected function getIdField(): string
    {
        return 'main_table.attribute_id';
    }

    protected function getSearchFields(): array
    {
        return ['main_table.frontend_label', 'main_table.attribute_code'];
    }

    protected function getSortField(): string
    {
        return 'main_table.attribute_code';
    }

    protected function getRoute(): string
    {
        return 'catalog/product_attribute/edit';
    }

    protected function getRouteParam(): string
    {
        return 'attribute_id';
    }

    protected function prepare(AbstractDb $collection): void
    {
        /** @var Collection $collection */
        $collection->addVisibleFilter();
    }

    protected function describe(DataObject $entity): array
    {
        $code = (string) $entity->getData('attribute_code');
        $label = (string) $entity->getData('frontend_label');

        return [
            'label' => $label !== '' ? $label : $code,
            'meta' => $code,
        ];
    }
}
