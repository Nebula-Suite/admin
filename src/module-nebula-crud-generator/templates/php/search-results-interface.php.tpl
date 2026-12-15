<?php

declare(strict_types=1);

namespace {{namespace}}\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

interface {{entity}}SearchResultsInterface extends SearchResultsInterface
{
    /**
     * @return {{entity}}Interface[]
     */
    public function getItems();

    /**
     * @param {{entity}}Interface[] $items
     * @return $this
     */
    public function setItems(array $items);
}
