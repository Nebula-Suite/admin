<?php

declare(strict_types=1);

namespace Acme\Tabs\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\Stdlib\DateTime\Filter\Date;

/** Replaces everything stored with what was posted, so a value missing from the post is lost. */
class Save implements ObserverInterface
{
    public function __construct(
        private readonly FlagManager $flags,
        private readonly Date $dateFilter
    ) {
    }

    public function execute(Observer $observer): void
    {
        $post = $observer->getEvent()->getController()->getRequest()->getPostValue();
        $shipping = $post['product']['acme'] ?? [];
        if (!empty($shipping['until'])) {
            $shipping['until'] = $this->dateFilter->filter($shipping['until']);
        }
        $this->flags->saveFlag(
            'acme_tabs_' . $observer->getEvent()->getProduct()->getId(),
            ['notes' => $post['acme_notes'] ?? [], 'shipping' => $shipping]
        );
    }
}
