<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\LandingPage\Model\UrlRewrite\StoreViewRewrites;

/**
 * A store view created after a page was saved gets that page's rewrite.
 */
class WriteRewritesForNewStoreView implements ObserverInterface
{
    public function __construct(private readonly StoreViewRewrites $storeViewRewrites)
    {
    }

    public function execute(Observer $observer): void
    {
        $this->storeViewRewrites->write((int) $observer->getEvent()->getData('store')->getId());
    }
}
