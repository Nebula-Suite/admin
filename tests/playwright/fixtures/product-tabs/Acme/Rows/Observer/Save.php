<?php

declare(strict_types=1);

namespace Acme\Rows\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;

/** Says so when any of its data was posted. A module like this deletes the stored rows missing from that post. */
class Save implements ObserverInterface
{
    public function __construct(private readonly ManagerInterface $messages)
    {
    }

    public function execute(Observer $observer): void
    {
        $product = $observer->getEvent()->getController()->getRequest()->getPostValue('product');
        if (isset($product['acme_rows'])) {
            $this->messages->addErrorMessage('Acme rows were posted.');
        }
    }
}
