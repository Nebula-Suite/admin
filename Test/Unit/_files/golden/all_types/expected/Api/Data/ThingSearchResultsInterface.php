<?php

declare(strict_types=1);

namespace Vendor\Module\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface ThingSearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return ThingInterface[]
     */
    public function getItems();

    /**
     * @param ThingInterface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
