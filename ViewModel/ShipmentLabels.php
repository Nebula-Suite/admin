<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\Registry;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order\Shipment;
use Magento\Shipping\Model\CarrierFactory;

/**
 * Does the order behind New Shipment support carrier label creation?
 *
 * This is the one question that decides whether that screen loads RequireJS at all. Core's
 * packaging popup (`Magento_Shipping::order/packaging/popup.phtml`, driving 919 lines of
 * `order/packaging.js`) is the last genuine AMD dependency in the admin, and it is only reachable
 * through the "Create Shipping Label" checkbox, which core itself renders only when
 * {@see \Magento\Shipping\Block\Adminhtml\Create\Items::canCreateShippingLabel()} is true.
 *
 * On a store whose active carriers are flatrate, tablerate, freeshipping or instore, that is never
 * true, so the popup, its JavaScript and the whole RequireJS bootstrap were being paid for by every
 * shipment on every such install. Same shape as the gift options finding in phase 4: the page was
 * paying for a feature that was switched off.
 *
 * The answer deliberately mirrors core's, by asking the same carrier the same question, rather than
 * reading configuration directly. A carrier decides for itself whether it can make labels.
 */
class ShipmentLabels implements ArgumentInterface
{
    private ?bool $canCreate = null;

    public function __construct(
        private readonly Registry $registry,
        private readonly CarrierFactory $carrierFactory
    ) {
    }

    /**
     * True when the order's own shipping carrier can create labels.
     */
    public function canCreateShippingLabel(): bool
    {
        if ($this->canCreate !== null) {
            return $this->canCreate;
        }

        $this->canCreate = false;

        $shipment = $this->getShipment();
        if ($shipment === null) {
            return false;
        }

        $order = $shipment->getOrder();
        $method = $order->getShippingMethod(true);
        if ($method === null || !$method->getData('carrier_code')) {
            return false;
        }

        $carrier = $this->carrierFactory->create((string) $method->getData('carrier_code'));
        $this->canCreate = $carrier && $carrier->isShippingLabelsAvailable();

        return $this->canCreate;
    }

    /**
     * The shipment the controller put in the registry, or null when this is not that page.
     */
    private function getShipment(): ?Shipment
    {
        $shipment = $this->registry->registry('current_shipment');

        return $shipment instanceof Shipment ? $shipment : null;
    }
}
