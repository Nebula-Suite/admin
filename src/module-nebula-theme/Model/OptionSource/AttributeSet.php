<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OptionSource;

use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Product attribute sets, for the "Based On" field when creating a new one.
 *
 * Scoped to the product entity type explicitly rather than reading it from the
 * registry the way core's form does. The registry value is set by the controller,
 * and a definition-driven form has no controller of its own to rely on.
 */
class AttributeSet implements OptionSourceInterface
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $entityTypeId = (int) $this->eavConfig
            ->getEntityType(ProductAttributeInterface::ENTITY_TYPE_CODE)
            ->getId();

        $collection = $this->collectionFactory->create()
            ->setEntityTypeFilter($entityTypeId)
            ->setOrder('attribute_set_name', 'ASC');

        $options = [];
        foreach ($collection as $set) {
            $options[] = [
                'value' => (string) $set->getId(),
                'label' => (string) $set->getAttributeSetName(),
            ];
        }

        return $options;
    }
}
