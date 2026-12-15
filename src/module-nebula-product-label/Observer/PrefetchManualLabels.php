<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\ProductLabel\Model\Config;
use Nebula\ProductLabel\Model\SourcePool;

/**
 * Lets every label source read what it needs for a loaded product collection in one go, so the cards
 * rendered from it do not each ask for their own. A source with no enabled label runs no query.
 */
class PrefetchManualLabels implements ObserverInterface
{
    public function __construct(
        private readonly SourcePool $sourcePool,
        private readonly Config $config
    ) {
    }

    public function execute(Observer $observer): void
    {
        $collection = $observer->getEvent()->getData('collection');
        if (
            !$collection instanceof \Magento\Catalog\Model\ResourceModel\Product\Collection
            || !$this->config->isEnabled((int) $collection->getStoreId())
        ) {
            return;
        }

        $productIds = array_map('intval', array_keys($collection->getItems()));
        if ($productIds !== []) {
            $this->sourcePool->prefetch($productIds);
        }
    }
}
