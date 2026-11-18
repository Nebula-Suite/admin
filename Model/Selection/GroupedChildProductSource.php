<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\ProductTypes\ConfigInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;

/**
 * The grouped children picker, offering what core's grouped picker offers. The types come from configuration so a
 * third-party composable type is offered too; a product with required custom options is left out because a shopper
 * cannot add it to the cart from the group.
 */
class GroupedChildProductSource extends ProductSource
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
        $collection->addFieldToFilter('type_id', ['in' => array_values($this->typeConfig->getComposableTypes())]);
        $collection->addFilterByRequiredOptions();
    }
}
