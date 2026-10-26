<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Directory\Model\Config\Source\Country as CountrySource;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory as RegionCollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The parts of the tax rate form that change as you use it.
 *
 * Two live dependencies, which is why this is a snippet rather than a field
 * list. The State control is a select for countries that have regions and a
 * free-text box for those that do not, and it has to swap the moment the
 * country changes. The postcode is either one field or a from/to pair,
 * depending on the Zip/Post is Range toggle.
 *
 * Both are decided in the browser, so the region map goes down as JSON and
 * Alpine does the rest. Core solves the same problem with a RequireJS widget
 * in Magento_Tax::rate/js.phtml, which the theme does not load.
 */
class TaxRateLocation implements ArgumentInterface
{
    public function __construct(
        private readonly CountrySource $countrySource,
        private readonly RegionCollectionFactory $regionCollectionFactory,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getCountryOptions(): array
    {
        return $this->countrySource->toOptionArray(false);
    }

    /**
     * Country code => region id => name, as JSON for the Alpine component.
     * Countries missing from the map have no regions, and so get a text box.
     *
     * Built from the region table rather than from Directory's getRegionJson(),
     * which only includes countries configured to require a state on an address.
     * A US tax rate needs California in the list whether or not the storefront
     * makes state mandatory for US customers, and on a default EU install it
     * does not, so that helper returns no US entry at all.
     *
     * @return string
     */
    public function getRegionJson(): string
    {
        $map = [];

        foreach ($this->regionCollectionFactory->create() as $region) {
            $countryId = (string) $region->getCountryId();
            $map[$countryId][(string) $region->getId()] = (string) $region->getDefaultName();
        }

        return (string) json_encode($map);
    }

    public function isSingleStoreMode(): bool
    {
        return $this->storeManager->isSingleStoreMode();
    }

    /**
     * @return array<int, \Magento\Store\Api\Data\StoreInterface>
     */
    public function getStores(): array
    {
        $stores = [];

        foreach ($this->storeManager->getStores() as $store) {
            $stores[(int) $store->getId()] = $store;
        }

        return $stores;
    }
}
