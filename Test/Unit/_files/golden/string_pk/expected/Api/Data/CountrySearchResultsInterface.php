<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface CountrySearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return CountryInterface[]
     */
    public function getItems();

    /**
     * @param CountryInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
