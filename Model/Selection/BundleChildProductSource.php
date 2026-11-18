<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\ProductTypes\ConfigInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;

/**
 * The bundle selection picker, offering what core's bundle picker offers. The types come from the bundle type's
 * configured selection types; a product with required custom options is left out because core's option collection
 * hides it, so it would vanish from the builder after the save.
 */
class BundleChildProductSource extends ProductSource
{
    /**
     * @param \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $collectionFactory
     * @param \Magento\Catalog\Helper\Image $imageHelper
     * @param \Magento\Backend\Model\UrlInterface $urlBuilder
     * @param \Magento\Catalog\Model\ProductTypes\ConfigInterface $typeConfig
     */
    public function __construct(
        CollectionFactory $collectionFactory,
        ImageHelper $imageHelper,
        UrlInterface $urlBuilder,
        private readonly ConfigInterface $typeConfig
    ) {
        parent::__construct($collectionFactory, $imageHelper, $urlBuilder);
    }

    /**
     * @param \Magento\Catalog\Model\ResourceModel\Product\Collection $collection
     * @return void
     */
    protected function narrow(Collection $collection): void
    {
        $types = $this->typeConfig->getType('bundle')['allowed_selection_types'] ?? [];
        $collection->addFieldToFilter('type_id', ['in' => array_values($types)]);
        $collection->addFilterByRequiredOptions();
    }
}
