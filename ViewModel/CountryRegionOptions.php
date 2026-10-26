<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Directory\Model\Config\Source\Country as CountrySource;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory as RegionCollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The two lists every country/region pair needs: the country options, and the
 * country => region map the `nebulaCountryRegion` Alpine component cascades on.
 *
 * Shared rather than copied, because the region map has a trap in it and one
 * copy would eventually lose it (see {@see getRegionMap()}). Consumers:
 * {@see OrderAddressFields} (edit order address) and {@see SourceLocation}
 * (the inventory source form).
 */
class CountryRegionOptions implements ArgumentInterface
{
    public function __construct(
        private readonly CountrySource $countrySource,
        private readonly RegionCollectionFactory $regionCollectionFactory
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
     * Country code => region id => name, for the client-side cascade.
     *
     * Built from the region table rather than from
     * `Directory::getRegionJson()`, which only lists countries configured to
     * *require* a state on an address. On a default EU install that source has
     * no US entry at all, so a form built on it would silently lose California.
     *
     * @return array<string, array<string, string>>
     */
    public function getRegionMap(): array
    {
        $map = [];

        foreach ($this->regionCollectionFactory->create() as $region) {
            $map[(string) $region->getCountryId()][(string) $region->getId()] = (string) $region->getDefaultName();
        }

        return $map;
    }
}
