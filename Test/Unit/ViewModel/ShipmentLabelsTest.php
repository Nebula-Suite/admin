<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Framework\DataObject;
use Magento\Framework\Registry;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\CarrierFactory;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\ViewModel\ShipmentLabels;

/**
 * The one question that decides whether New Shipment loads RequireJS.
 *
 * Answering it wrong in either direction is expensive and silent. False when it should be true
 * hides the packaging dialog on a store that can create labels, and the user gets a checkbox that
 * opens nothing. True when it should be false puts core's whole AMD stack back on a page that has
 * no use for it, which is the debt this phase exists to remove.
 */
class ShipmentLabelsTest extends TestCase
{
    private function viewModel(?Shipment $shipment, ?AbstractCarrier $carrier): ShipmentLabels
    {
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturn($shipment);

        $factory = $this->createStub(CarrierFactory::class);
        $factory->method('create')->willReturn($carrier);

        return new ShipmentLabels($registry, $factory);
    }

    private function shipmentShippedBy(?string $carrierCode): Shipment
    {
        $order = $this->createStub(Order::class);
        $order->method('getShippingMethod')->willReturn(
            $carrierCode === null ? null : new DataObject(['carrier_code' => $carrierCode])
        );

        $shipment = $this->createStub(Shipment::class);
        $shipment->method('getOrder')->willReturn($order);

        return $shipment;
    }

    private function carrier(bool $labels): AbstractCarrier
    {
        $carrier = $this->createStub(AbstractCarrier::class);
        $carrier->method('isShippingLabelsAvailable')->willReturn($labels);

        return $carrier;
    }

    public function testACarrierThatMakesLabelsGetsTheBootstrap(): void
    {
        self::assertTrue(
            $this->viewModel($this->shipmentShippedBy('ups'), $this->carrier(true))
                ->canCreateShippingLabel()
        );
    }

    /**
     * The default install case, and the reason this class exists: flatrate says no, so the page
     * that was paying for the packaging dialog stops paying for it.
     */
    public function testFlatrateDoesNot(): void
    {
        self::assertFalse(
            $this->viewModel($this->shipmentShippedBy('flatrate'), $this->carrier(false))
                ->canCreateShippingLabel()
        );
    }

    /**
     * The carrier is asked, not the configuration.
     *
     * A carrier can be active, tracked and configured and still not make labels, and the answer has
     * to come from the carrier itself so that a third-party carrier answering yes is honoured.
     */
    public function testTheAnswerComesFromTheCarrierNotTheCode(): void
    {
        self::assertTrue(
            $this->viewModel($this->shipmentShippedBy('flatrate'), $this->carrier(true))
                ->canCreateShippingLabel(),
            'the carrier code is not what decides this'
        );
    }

    public function testAnUnknownCarrierIsNotAnError(): void
    {
        self::assertFalse(
            $this->viewModel($this->shipmentShippedBy('gone'), null)->canCreateShippingLabel()
        );
    }

    public function testAnOrderWithNoShippingMethodIsNotAnError(): void
    {
        self::assertFalse(
            $this->viewModel($this->shipmentShippedBy(null), $this->carrier(true))
                ->canCreateShippingLabel()
        );
    }

    /**
     * The observer runs on every admin page load, so "this is not that page" has to be cheap and
     * safe rather than a null dereference.
     */
    public function testNoShipmentInTheRegistryMeansNo(): void
    {
        self::assertFalse($this->viewModel(null, $this->carrier(true))->canCreateShippingLabel());
    }
}
